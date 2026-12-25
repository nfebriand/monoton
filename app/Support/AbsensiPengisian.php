<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Logika "Absensi Pengisian Data" operator pemancar.
 *
 * Murni PHP (tanpa query) agar mudah diuji. Controller menyiapkan data jadwal & log,
 * kelas ini yang memutuskan: satu jadwal shift sudah diisi atau belum.
 *
 * Aturan:
 *  - Jendela shift = [tanggal + jam_mulai, tanggal + jam_selesai], dan bila jam_selesai <= jam_mulai
 *    (mis. 22:00-06:00) jendela berakhir keesokan harinya.
 *  - Log dihitung ke sebuah shift bila jadwal_shift_id-nya sama, atau dicatat_pada jatuh di jendela
 *    shift (diberi toleransi GRACE_MENIT sebelum mulai & sesudah selesai, karena operator kadang
 *    mengisi sedikit lebih awal/lambat).
 *  - "Satu pengisian" = satu waktu checkpoint (dicatat_pada dibulatkan ke menit); satu checkpoint
 *    bisa berisi beberapa pemancar sekaligus.
 */
class AbsensiPengisian
{
    /** Minimal checkpoint per shift agar dianggap sudah mengisi (ubah di sini bila kebijakan berubah). */
    public const MIN_CHECKPOINT = 2;

    /** Toleransi menit di luar jam shift. */
    public const GRACE_MENIT = 60;

    public const OK       = 'ok';        // sudah mengisi  (centang hijau)
    public const KOSONG   = 'kosong';    // shift selesai, tidak ada isian (silang merah)
    public const BERJALAN = 'berjalan';  // shift sedang berjalan, belum ada isian
    public const BELUM    = 'belum';     // shift belum mulai

    /** [Carbon $mulai, Carbon $selesai] jendela shift untuk tanggal jadwal tertentu. */
    public static function jendela(string $tanggal, string $jamMulai, string $jamSelesai): array
    {
        $jamMulai   = substr($jamMulai, 0, 5);
        $jamSelesai = substr($jamSelesai, 0, 5);
        $mulai   = Carbon::parse("$tanggal $jamMulai");
        $selesai = Carbon::parse("$tanggal $jamSelesai");
        if ($selesai->lessThanOrEqualTo($mulai)) $selesai->addDay();
        return [$mulai, $selesai];
    }

    /**
     * Bagikan log milik SATU operator ke jadwal-jadwalnya, tiap log hanya masuk ke satu shift.
     *
     * @param  array $jadwals  list ['id','tanggal'(Y-m-d),'jam_mulai','jam_selesai']
     * @param  array $logs     list ['dicatat_pada'(Y-m-d H:i:s),'jadwal_shift_id'(?int),'is_backfill'(bool)]
     * @return array  [jadwal_id => list log]
     */
    public static function bagiLog(array $jadwals, array $logs): array
    {
        $hasil = [];
        $jend  = [];
        foreach ($jadwals as $j) {
            $hasil[$j['id']] = [];
            $jend[$j['id']]  = self::jendela($j['tanggal'], $j['jam_mulai'], $j['jam_selesai']);
        }

        foreach ($logs as $log) {
            $t = Carbon::parse($log['dicatat_pada']);

            // 1) tertaut langsung ke jadwal
            $id = $log['jadwal_shift_id'] ?? null;
            if ($id && isset($hasil[$id])) { $hasil[$id][] = $log; continue; }

            // 2) jatuh tepat di jendela shift; 3) jatuh di jendela + toleransi (ambil yang mulainya terdekat)
            $terbaik = null; $skorTerbaik = null;
            foreach ($jend as $jid => [$m, $s]) {
                $dalam = $t->greaterThanOrEqualTo($m) && $t->lessThanOrEqualTo($s);
                $toleransi = $t->greaterThanOrEqualTo($m->copy()->subMinutes(self::GRACE_MENIT))
                          && $t->lessThanOrEqualTo($s->copy()->addMinutes(self::GRACE_MENIT));
                if (!$dalam && !$toleransi) continue;
                // skor: jendela tegas (0) mengalahkan toleransi (1); sama-sama itu, mulai terdekat menang
                $skor = [$dalam ? 0 : 1, abs($t->getTimestamp() - $m->getTimestamp())];
                if ($skorTerbaik === null || $skor < $skorTerbaik) { $skorTerbaik = $skor; $terbaik = $jid; }
            }
            if ($terbaik !== null) $hasil[$terbaik][] = $log;
        }

        return $hasil;
    }

    /**
     * Status satu shift.
     *
     * @param  array  $logs  log yang sudah dibagi untuk shift ini
     * @param  Carbon $now
     * @return array ['status','jumlah_checkpoint','terakhir'(?string H:i),'susulan'(bool)]
     */
    public static function status(array $jadwal, array $logs, Carbon $now): array
    {
        $cp = [];
        $semuaSusulan = !empty($logs);
        $terakhir = null;
        foreach ($logs as $l) {
            $t = Carbon::parse($l['dicatat_pada']);
            $cp[$t->format('Y-m-d H:i')] = true;
            if (empty($l['is_backfill'])) $semuaSusulan = false;
            if ($terakhir === null || $t->greaterThan($terakhir)) $terakhir = $t;
        }
        $jumlah = count($cp);

        [$mulai, $selesai] = self::jendela($jadwal['tanggal'], $jadwal['jam_mulai'], $jadwal['jam_selesai']);

        if ($jumlah >= self::MIN_CHECKPOINT) $status = self::OK;
        elseif ($now->lessThan($mulai))      $status = self::BELUM;
        elseif ($now->lessThanOrEqualTo($selesai)) $status = self::BERJALAN;
        else                                 $status = self::KOSONG;

        return [
            'status'            => $status,
            'jumlah_checkpoint' => $jumlah,
            'terakhir'          => $terakhir ? $terakhir->format('H:i') : null,
            'susulan'           => $jumlah > 0 && $semuaSusulan,
        ];
    }

    /** Ringkasan per operator: dihitung hanya dari shift yang sudah jatuh tempo (OK atau KOSONG). */
    public static function ringkas(array $statusList): array
    {
        $ok = $kosong = 0;
        foreach ($statusList as $s) {
            if ($s === self::OK) $ok++;
            elseif ($s === self::KOSONG) $kosong++;
        }
        $total = $ok + $kosong;
        return ['ok' => $ok, 'kosong' => $kosong, 'persen' => $total ? (int) round($ok / $total * 100) : null];
    }
}
