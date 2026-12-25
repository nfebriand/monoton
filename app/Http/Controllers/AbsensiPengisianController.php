<?php

namespace App\Http\Controllers;

use App\Models\JadwalCuti;
use App\Models\JadwalShift;
use App\Models\OperasionalLog;
use App\Models\SkemaShift;
use App\Models\User;
use App\Support\Akses;
use App\Support\AbsensiPengisian;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Absensi pengisian data operator pemancar (divisi Transmisi):
 * mencocokkan jadwal shift dengan log operasional, lalu menampilkan centang hijau / silang merah.
 */
class AbsensiPengisianController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Akses::absensiPengisian(auth()->user()), 403, 'Hanya Administrator atau Admin Divisi Transmisi.');

        $now  = now();
        $mode = $request->get('mode') === 'bulanan' ? 'bulanan' : 'harian';

        // Tanggal (harian) & bulan/tahun (bulanan)
        try { $tanggal = Carbon::parse($request->get('tanggal', $now->toDateString()))->startOfDay(); }
        catch (\Throwable $e) { $tanggal = $now->copy()->startOfDay(); }
        $bulan = max(1, min(12, (int) $request->get('bulan', $now->month)));
        $tahun = (int) $request->get('tahun', $now->year);
        if ($tahun < 2020 || $tahun > 2100) $tahun = $now->year;

        if ($mode === 'harian') { $dari = $tanggal->copy(); $sampai = $tanggal->copy(); }
        else { $dari = Carbon::create($tahun, $bulan, 1)->startOfDay(); $sampai = $dari->copy()->endOfMonth()->startOfDay(); }

        $lokasi = trim((string) $request->get('lokasi', ''));

        // Daftar lokasi dinas operator Transmisi (untuk filter)
        $semuaLokasi = User::where('divisi', User::DIVISI_TRANSMISI)
            ->whereNotNull('lokasi_dinas')->where('lokasi_dinas', '!=', '')
            ->distinct()->orderBy('lokasi_dinas')->pluck('lokasi_dinas');

        // Jadwal shift operator Transmisi pada rentang
        $jadwalQ = JadwalShift::with('user:id,name,alias,lokasi_dinas,role')
            ->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->whereHas('user', function ($q) use ($lokasi) {
                $q->where('divisi', User::DIVISI_TRANSMISI);
                if ($lokasi !== '') $q->where('lokasi_dinas', $lokasi);
            })
            ->orderBy('tanggal')->orderBy('shift');
        $jadwals = $jadwalQ->get();

        // Log operasional pemancar (rentang diperlebar: shift malam melewati tengah malam + toleransi)
        $userIds = $jadwals->pluck('user_id')->unique()->values();
        $logsByUser = collect();
        if ($userIds->isNotEmpty()) {
            $logsByUser = OperasionalLog::whereIn('user_id', $userIds)
                ->whereBetween('dicatat_pada', [
                    $dari->copy()->subDay()->startOfDay()->toDateTimeString(),
                    $sampai->copy()->addDays(2)->startOfDay()->toDateTimeString(),
                ])
                ->get(['user_id', 'dicatat_pada', 'jadwal_shift_id', 'is_backfill'])
                ->map(fn($l) => [
                    'user_id'         => $l->user_id,
                    'dicatat_pada'    => $l->dicatat_pada->format('Y-m-d H:i:s'),
                    'jadwal_shift_id' => $l->jadwal_shift_id,
                    'is_backfill'     => (bool) $l->is_backfill,
                ])->groupBy('user_id');
        }

        // Cuti / izin / sakit (jadwal shift hari itu sudah dihapus saat cuti disimpan)
        $cutiMap = []; // [user_id][Y-m-d] => label
        if (Schema::hasTable('jadwal_cuti')) {
            $cutiQ = JadwalCuti::whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])
                ->whereHas('user', function ($q) use ($lokasi) {
                    $q->where('divisi', User::DIVISI_TRANSMISI);
                    if ($lokasi !== '') $q->where('lokasi_dinas', $lokasi);
                });
            foreach ($cutiQ->get() as $c) {
                $cutiMap[$c->user_id][Carbon::parse($c->tanggal)->toDateString()] = $c->jenis_label;
            }
        }

        // Hitung status tiap jadwal
        $labelShift = []; // cache label per skema
        $baris = [];      // [user_id => ['user'=>User, 'hari'=>[Y-m-d => info], 'ringkas'=>...]]
        foreach ($jadwals->groupBy('user_id') as $uid => $items) {
            $arrJadwal = $items->map(fn($j) => [
                'id'          => $j->id,
                'tanggal'     => Carbon::parse($j->tanggal)->toDateString(),
                'jam_mulai'   => (string) $j->jam_mulai,
                'jam_selesai' => (string) $j->jam_selesai,
            ])->values()->all();
            $dibagi = AbsensiPengisian::bagiLog($arrJadwal, ($logsByUser[$uid] ?? collect())->all());

            $hari = []; $statusList = [];
            foreach ($items as $j) {
                $skema = $j->skema ?: 'transmisi';
                if (!isset($labelShift[$skema])) $labelShift[$skema] = SkemaShift::getShiftsForKode($skema);
                $lbl = $labelShift[$skema][(int) $j->shift]['label'] ?? ('Shift ' . $j->shift);

                $tgl = Carbon::parse($j->tanggal)->toDateString();
                $info = AbsensiPengisian::status([
                    'tanggal' => $tgl, 'jam_mulai' => (string) $j->jam_mulai, 'jam_selesai' => (string) $j->jam_selesai,
                ], $dibagi[$j->id] ?? [], $now);
                $info += [
                    'shift'       => (int) $j->shift,
                    'shift_label' => $lbl,
                    'jam'         => substr((string) $j->jam_mulai, 0, 5) . '–' . substr((string) $j->jam_selesai, 0, 5),
                ];
                $hari[$tgl] = $info;
                $statusList[] = $info['status'];
            }
            $baris[$uid] = [
                'user'    => $items->first()->user,
                'hari'    => $hari,
                'ringkas' => AbsensiPengisian::ringkas($statusList),
            ];
        }

        // Operator yang hanya cuti pada rentang tetap ditampilkan
        foreach ($cutiMap as $uid => $_) {
            if (!isset($baris[$uid])) {
                $u = User::find($uid, ['id', 'name', 'alias', 'lokasi_dinas', 'role']);
                if ($u) $baris[$uid] = ['user' => $u, 'hari' => [], 'ringkas' => AbsensiPengisian::ringkas([])];
            }
        }

        // Urutkan: lokasi dinas lalu nama
        uasort($baris, fn($a, $b) => [(string) $a['user']->lokasi_dinas, (string) $a['user']->name]
                                 <=> [(string) $b['user']->lokasi_dinas, (string) $b['user']->name]);

        // Ringkasan keseluruhan
        $total = ['ok' => 0, 'kosong' => 0, 'berjalan' => 0, 'belum' => 0];
        foreach ($baris as $b) foreach ($b['hari'] as $h) $total[$h['status']]++;

        // Harian: satu baris per shift (urut shift lalu nama)
        $daftarHarian = [];
        if ($mode === 'harian') {
            $tgl = $tanggal->toDateString();
            foreach ($baris as $uid => $b) {
                if (isset($b['hari'][$tgl])) {
                    $daftarHarian[] = ['user' => $b['user']] + $b['hari'][$tgl];
                } elseif (isset($cutiMap[$uid][$tgl])) {
                    $daftarHarian[] = ['user' => $b['user'], 'status' => 'cuti', 'cuti' => $cutiMap[$uid][$tgl],
                        'shift' => 99, 'shift_label' => '-', 'jam' => '-', 'jumlah_checkpoint' => 0, 'terakhir' => null, 'susulan' => false];
                }
            }
            usort($daftarHarian, fn($a, $b) => [$a['shift'], $a['user']->name] <=> [$b['shift'], $b['user']->name]);
        }

        // Kolom tanggal (bulanan)
        $hariKalender = [];
        for ($d = $dari->copy(); $d <= $sampai; $d->addDay()) $hariKalender[] = $d->copy();

        $prev = $mode === 'harian' ? $tanggal->copy()->subDay() : $dari->copy()->subMonth();
        $next = $mode === 'harian' ? $tanggal->copy()->addDay()  : $dari->copy()->addMonth();

        return view('absensi.index', compact(
            'mode', 'tanggal', 'bulan', 'tahun', 'lokasi', 'semuaLokasi',
            'baris', 'cutiMap', 'total', 'daftarHarian', 'hariKalender', 'prev', 'next', 'now'
        ));
    }
}
