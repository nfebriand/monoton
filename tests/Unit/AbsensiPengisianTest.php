<?php

namespace Tests\Unit;

use App\Support\Akses;
use App\Support\AbsensiPengisian as A;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

/** Logika absensi pengisian data operator pemancar (tanpa database). */
class AbsensiPengisianTest extends TestCase
{
    private function jadwal(): array
    {
        return [
            ['id' => 1, 'tanggal' => '2026-12-01', 'jam_mulai' => '22:00:00', 'jam_selesai' => '06:00:00'],
            ['id' => 2, 'tanggal' => '2026-12-02', 'jam_mulai' => '06:00:00', 'jam_selesai' => '14:00:00'],
            ['id' => 3, 'tanggal' => '2026-12-03', 'jam_mulai' => '14:00:00', 'jam_selesai' => '22:00:00'],
        ];
    }

    public function test_log_dibagi_ke_satu_shift_termasuk_shift_malam_melewati_tengah_malam(): void
    {
        $logs = [
            ['dicatat_pada' => '2026-12-02 01:00:00', 'jadwal_shift_id' => 1,    'is_backfill' => false],
            ['dicatat_pada' => '2026-12-02 03:00:00', 'jadwal_shift_id' => null, 'is_backfill' => true],
            ['dicatat_pada' => '2026-12-02 06:30:00', 'jadwal_shift_id' => null, 'is_backfill' => false],
            ['dicatat_pada' => '2026-12-02 05:30:00', 'jadwal_shift_id' => null, 'is_backfill' => false],
        ];
        $b = A::bagiLog($this->jadwal(), $logs);
        $this->assertCount(3, $b[1]);
        $this->assertCount(1, $b[2]);
        $this->assertCount(0, $b[3]);
    }

    public function test_status_ok_kosong_berjalan_belum(): void
    {
        $j = $this->jadwal();
        $this->assertSame(A::OK, A::status($j[1], [['dicatat_pada' => '2026-12-02 07:00:00', 'is_backfill' => false]], Carbon::parse('2026-12-03 15:00:00'))['status']);
        $this->assertSame(A::BERJALAN, A::status($j[2], [], Carbon::parse('2026-12-03 15:00:00'))['status']);
        $this->assertSame(A::BELUM, A::status($j[2], [], Carbon::parse('2026-12-03 10:00:00'))['status']);
        $this->assertSame(A::KOSONG, A::status($j[2], [], Carbon::parse('2026-12-03 22:30:00'))['status']);
    }

    public function test_isian_susulan_ditandai_dan_checkpoint_dihitung_unik(): void
    {
        $j = $this->jadwal();
        $s = A::status($j[1], [
            ['dicatat_pada' => '2026-12-02 07:00:10', 'is_backfill' => true],
            ['dicatat_pada' => '2026-12-02 07:00:40', 'is_backfill' => true], // pemancar lain, menit yang sama
        ], Carbon::parse('2026-12-03 15:00:00'));
        $this->assertTrue($s['susulan']);
        $this->assertSame(1, $s['jumlah_checkpoint']);
    }

    public function test_ringkasan_hanya_menghitung_shift_yang_jatuh_tempo(): void
    {
        $r = A::ringkas([A::OK, A::OK, A::KOSONG, A::BERJALAN, A::BELUM]);
        $this->assertSame([2, 1, 67], [$r['ok'], $r['kosong'], $r['persen']]);
        $this->assertNull(A::ringkas([])['persen']);
    }

    public function test_akses_hanya_admin_dan_admin_divisi_transmisi(): void
    {
        $u = fn(string $role, ?string $divisi) => new class($role, $divisi) {
            public function __construct(public string $role, public ?string $divisi) {}
            public function isAdmin(): bool { return $this->role === 'admin'; }
            public function isAdminDivisi(): bool { return $this->role === 'admin_divisi'; }
            public function isDivisi(string $d): bool { return $this->divisi === $d; }
        };
        $this->assertTrue(Akses::absensiPengisian($u('admin', null)));
        $this->assertTrue(Akses::absensiPengisian($u('admin_divisi', 'transmisi')));
        $this->assertFalse(Akses::absensiPengisian($u('admin_divisi', 'studio')));
        $this->assertFalse(Akses::absensiPengisian($u('operator', 'transmisi')));
    }
}
