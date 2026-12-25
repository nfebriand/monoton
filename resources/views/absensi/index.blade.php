@extends('layouts.app')
@section('title','Absensi Pengisian Data')
@section('page-title','Absensi Pengisian Data Operator Pemancar')

@push('styles')
<style>
.abs-ok{color:#198754}.abs-no{color:#dc3545}.abs-run{color:#e0a800}.abs-na{color:#adb5bd}
.abs-ic{font-size:1.25rem;line-height:1}
.abs-stat{border-radius:10px;padding:.7rem 1rem;color:#fff}
.abs-wrap{overflow:auto;max-height:72vh}
.abs-mx{border-collapse:separate;border-spacing:0;font-size:.78rem}
.abs-mx th,.abs-mx td{border-bottom:1px solid #e9ecef;border-right:1px solid #f1f3f5;padding:.25rem .3rem;text-align:center;white-space:nowrap;background:#fff}
.abs-mx thead th{position:sticky;top:0;background:#f8f9fa;z-index:2}
.abs-mx .nm{position:sticky;left:0;text-align:left;min-width:170px;background:#fff;z-index:1;border-right:2px solid #dee2e6}
.abs-mx thead .nm{z-index:3;background:#f8f9fa}
.abs-mx td.we,.abs-mx th.we{background:#fff5f5}
.abs-mx td.today,.abs-mx th.today{outline:2px solid #0d6efd;outline-offset:-2px}
.abs-sh{display:block;font-size:.62rem;color:#6c757d;margin-top:1px}
.abs-chip{display:inline-block;font-size:.65rem;padding:1px 5px;border-radius:8px;background:#e9ecef;color:#495057}
.abs-sus{font-size:.6rem;color:#fd7e14;font-weight:600}
</style>
@endpush

@section('content')
@php
    $q = fn(array $o = []) => array_filter(array_merge(['mode'=>$mode,'lokasi'=>$lokasi], $o), fn($v) => $v !== '' && $v !== null);
    $hariId = ['Min','Sen','Sel','Rab','Kam','Jum','Sab'];
    $ikon = [
        'ok'       => ['bi-check-circle-fill','abs-ok','Sudah mengisi'],
        'kosong'   => ['bi-x-circle-fill','abs-no','Belum mengisi'],
        'berjalan' => ['bi-hourglass-split','abs-run','Shift berjalan, belum ada isian'],
        'belum'    => ['bi-dash-circle','abs-na','Shift belum mulai'],
    ];
    $judul = $mode === 'harian' ? $tanggal->translatedFormat('l, d F Y') : \Carbon\Carbon::create($tahun,$bulan,1)->translatedFormat('F Y');
@endphp

{{-- Filter & navigasi --}}
<div class="card mb-3"><div class="card-body py-2">
  <form method="GET" class="row g-2 align-items-end">
    <input type="hidden" name="mode" value="{{ $mode }}">
    <div class="col-auto">
      <div class="btn-group btn-group-sm" role="group">
        <a class="btn {{ $mode==='harian'?'btn-primary':'btn-outline-primary' }}" href="{{ route('absensi.index', $q(['mode'=>'harian','tanggal'=>$mode==='harian'?$tanggal->toDateString():now()->toDateString()])) }}"><i class="bi bi-calendar-day"></i> Harian</a>
        <a class="btn {{ $mode==='bulanan'?'btn-primary':'btn-outline-primary' }}" href="{{ route('absensi.index', $q(['mode'=>'bulanan','bulan'=>$bulan,'tahun'=>$tahun])) }}"><i class="bi bi-calendar-month"></i> Bulanan</a>
      </div>
    </div>
    @if($mode==='harian')
      <div class="col-auto"><label class="form-label small mb-0">Tanggal</label>
        <input type="date" name="tanggal" value="{{ $tanggal->toDateString() }}" class="form-control form-control-sm" onchange="this.form.submit()"></div>
    @else
      <div class="col-auto"><label class="form-label small mb-0">Bulan</label>
        <select name="bulan" class="form-select form-select-sm" onchange="this.form.submit()">
          @for($m=1;$m<=12;$m++)<option value="{{ $m }}" @selected($m==$bulan)>{{ \Carbon\Carbon::create(2000,$m,1)->translatedFormat('F') }}</option>@endfor
        </select></div>
      <div class="col-auto"><label class="form-label small mb-0">Tahun</label>
        <select name="tahun" class="form-select form-select-sm" onchange="this.form.submit()">
          @for($y=now()->year-2;$y<=now()->year+1;$y++)<option value="{{ $y }}" @selected($y==$tahun)>{{ $y }}</option>@endfor
        </select></div>
    @endif
    <div class="col-auto"><label class="form-label small mb-0">Lokasi Dinas</label>
      <select name="lokasi" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="">Semua Lokasi</option>
        @foreach($semuaLokasi as $l)<option value="{{ $l }}" @selected($l===$lokasi)>{{ $l }}</option>@endforeach
      </select></div>
    <div class="col-auto ms-auto d-flex align-items-center gap-1">
      <a class="btn btn-sm btn-outline-secondary" href="{{ route('absensi.index', $q($mode==='harian'?['tanggal'=>$prev->toDateString()]:['bulan'=>$prev->month,'tahun'=>$prev->year])) }}"><i class="bi bi-chevron-left"></i></a>
      <strong class="px-2">{{ $judul }}</strong>
      <a class="btn btn-sm btn-outline-secondary" href="{{ route('absensi.index', $q($mode==='harian'?['tanggal'=>$next->toDateString()]:['bulan'=>$next->month,'tahun'=>$next->year])) }}"><i class="bi bi-chevron-right"></i></a>
    </div>
  </form>
</div></div>

{{-- Ringkasan --}}
<div class="row g-2 mb-3">
  <div class="col-6 col-md-3"><div class="abs-stat" style="background:#198754"><div class="small">Sudah mengisi</div><div class="fs-4 fw-bold">{{ $total['ok'] }}</div></div></div>
  <div class="col-6 col-md-3"><div class="abs-stat" style="background:#dc3545"><div class="small">Belum mengisi</div><div class="fs-4 fw-bold">{{ $total['kosong'] }}</div></div></div>
  <div class="col-6 col-md-3"><div class="abs-stat" style="background:#e0a800"><div class="small">Shift berjalan</div><div class="fs-4 fw-bold">{{ $total['berjalan'] }}</div></div></div>
  <div class="col-6 col-md-3"><div class="abs-stat" style="background:#6c757d"><div class="small">Belum mulai</div><div class="fs-4 fw-bold">{{ $total['belum'] }}</div></div></div>
</div>

<div class="card">
<div class="card-body">

@if($mode==='harian')
  <div class="table-responsive">
  <table class="table table-sm table-hover align-middle mb-0">
    <thead class="table-light"><tr>
      <th style="width:44px">No</th><th>Nama Operator</th><th>Lokasi Dinas</th><th>Shift</th><th>Jam Shift</th>
      <th class="text-center">Status Pengisian</th><th class="text-center">Checkpoint</th><th class="text-center">Terakhir Isi</th>
    </tr></thead>
    <tbody>
    @forelse($daftarHarian as $i => $r)
      <tr>
        <td>{{ $i+1 }}</td>
        <td><strong>{{ $r['user']->name }}</strong>@if(trim((string)$r['user']->alias)!=='') <span class="text-muted small">({{ $r['user']->alias }})</span>@endif</td>
        <td>{{ $r['user']->lokasi_dinas ?: '-' }}</td>
        <td>@if($r['status']==='cuti')<span class="abs-chip">{{ $r['cuti'] }}</span>@else<span class="badge bg-secondary">{{ $r['shift_label'] }}</span>@endif</td>
        <td>{{ $r['jam'] }}</td>
        <td class="text-center">
          @if($r['status']==='cuti')
            <span class="abs-na">—</span>
          @else
            @php [$ic,$cl,$tt] = $ikon[$r['status']]; @endphp
            <i class="bi {{ $ic }} abs-ic {{ $cl }}" title="{{ $tt }}"></i>
            @if($r['susulan'])<div class="abs-sus">SUSULAN</div>@endif
          @endif
        </td>
        <td class="text-center">{{ $r['status']==='cuti' ? '-' : $r['jumlah_checkpoint'] }}</td>
        <td class="text-center">{{ $r['terakhir'] ?? '-' }}</td>
      </tr>
    @empty
      <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada operator yang dijadwalkan pada tanggal ini.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
@else
  <div class="abs-wrap">
  <table class="abs-mx w-100">
    <thead><tr>
      <th class="nm">Nama Operator</th>
      @foreach($hariKalender as $d)
        <th class="{{ $d->isWeekend()?'we':'' }} {{ $d->isToday()?'today':'' }}">{{ $d->day }}<span class="abs-sh">{{ $hariId[$d->dayOfWeek] }}</span></th>
      @endforeach
      <th style="background:#f8f9fa">✔</th><th style="background:#f8f9fa">✘</th><th style="background:#f8f9fa">%</th>
    </tr></thead>
    <tbody>
    @forelse($baris as $uid => $b)
      <tr>
        <td class="nm"><strong>{{ $b['user']->name }}</strong><span class="abs-sh">{{ $b['user']->lokasi_dinas ?: '-' }}</span></td>
        @foreach($hariKalender as $d)
          @php $tg=$d->toDateString(); $h=$b['hari'][$tg] ?? null; @endphp
          <td class="{{ $d->isWeekend()?'we':'' }} {{ $d->isToday()?'today':'' }}">
            @if($h)
              @php [$ic,$cl,$tt] = $ikon[$h['status']]; @endphp
              <i class="bi {{ $ic }} abs-ic {{ $cl }}" title="{{ $b['user']->name }} · {{ $h['shift_label'] }} ({{ $h['jam'] }}) · {{ $tt }}{{ $h['jumlah_checkpoint'] ? ' · '.$h['jumlah_checkpoint'].' checkpoint' : '' }}{{ $h['susulan'] ? ' · susulan' : '' }}"></i>
              <span class="abs-sh">{{ $h['shift_label'] }}@if($h['susulan']) <span class="abs-sus">S</span>@endif</span>
            @elseif(isset($cutiMap[$uid][$tg]))
              <span class="abs-chip" title="{{ $cutiMap[$uid][$tg] }}">{{ mb_strtoupper(mb_substr($cutiMap[$uid][$tg],0,1)) }}</span>
            @else
              <span class="abs-na">·</span>
            @endif
          </td>
        @endforeach
        <td class="abs-ok fw-bold">{{ $b['ringkas']['ok'] }}</td>
        <td class="abs-no fw-bold">{{ $b['ringkas']['kosong'] }}</td>
        <td class="fw-bold">{{ $b['ringkas']['persen'] === null ? '-' : $b['ringkas']['persen'].'%' }}</td>
      </tr>
    @empty
      <tr><td colspan="{{ count($hariKalender)+4 }}" class="text-center text-muted py-4">Belum ada jadwal shift operator pemancar pada bulan ini.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
@endif

<div class="small text-muted mt-3 d-flex flex-wrap gap-3">
  <span><i class="bi bi-check-circle-fill abs-ok"></i> Sudah mengisi</span>
  <span><i class="bi bi-x-circle-fill abs-no"></i> Belum mengisi (shift sudah selesai)</span>
  <span><i class="bi bi-hourglass-split abs-run"></i> Shift berjalan</span>
  <span><i class="bi bi-dash-circle abs-na"></i> Belum mulai</span>
  <span><span class="abs-chip">C/I/S/D</span> Cuti / Izin / Sakit / Dinas luar</span>
  <span><span class="abs-sus">S</span> = seluruh isian berstatus susulan</span>
  <span>· = tidak dijadwalkan</span>
</div>
<div class="small text-muted mt-1">Dianggap mengisi bila ada minimal {{ \App\Support\AbsensiPengisian::MIN_CHECKPOINT }} checkpoint Catat Log pada jam shift (toleransi {{ \App\Support\AbsensiPengisian::GRACE_MENIT }} menit sebelum/sesudah).</div>

</div></div>
@endsection
