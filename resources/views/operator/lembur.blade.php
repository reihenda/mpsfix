@extends('layouts.operator')

@section('title', 'Lembur Saya')
@section('page-title', 'Lembur Saya')

@php
    $fmtMenit = fn ($m) => intdiv((int) $m, 60).' jam'.((int) $m % 60 ? ' '.((int) $m % 60).' mnt' : '');
    $fmtDetik = fn ($d) => $fmtMenit(intdiv((int) $d, 60));
@endphp

@section('css')
<style>
    .ringkas .angka { font-size: 1.15rem; font-weight: 600; font-variant-numeric: tabular-nums; }
    .ringkas .label { font-size: .75rem; color: #6c757d; }
    .hari-kartu .card-header { padding: .6rem .9rem; }
    .hari-kartu .card-body { padding: .75rem .9rem; }
    .sesi-pill { display: inline-block; background: #e9f7ef; color: #1e7e34; border-radius: 4px; padding: .1rem .45rem; margin: 0 .25rem .25rem 0; font-variant-numeric: tabular-nums; font-size: .85rem; }
    .trip-baris { font-size: .8rem; border-left: 3px solid #dee2e6; padding: .15rem 0 .15rem .5rem; margin-bottom: .35rem; }
    .potong { background: #fdecec; color: #8a1c1c; border-radius: 6px; padding: .5rem .6rem; margin-top: .5rem; font-size: .82rem; }
    .potong img { width: 84px; height: 64px; object-fit: cover; border-radius: 4px; border: 1px solid #f1b0b7; }
    .info-gps { font-size: .85rem; }
    .info-gps li { margin-bottom: .3rem; }
</style>
@endsection

@section('content')
<a href="{{ route('operator.dashboard') }}" class="d-inline-block mb-2 small"><i class="fas fa-arrow-left mr-1"></i> Kembali</a>

<form method="GET" class="mb-3">
    <label class="small text-muted mb-1">Periode lembur (tanggal 26 – 25)</label>
    <select name="bulan" class="form-control" onchange="this.form.submit()">
        @foreach ($pilihanBulan as $kode => $label)
            <option value="{{ $kode }}" @selected($kode === $bulan)>{{ $label }}</option>
        @endforeach
        @unless (isset($pilihanBulan[$bulan]))
            <option value="{{ $bulan }}" selected>{{ $periodeLabel }}</option>
        @endunless
    </select>
</form>

<div class="card ringkas">
    <div class="card-body py-3">
        <div class="small text-muted mb-2">{{ $operator->nama }} · {{ $periodeLabel }}</div>
        <div class="row text-center">
            <div class="col-4">
                <div class="angka">{{ $total['hari'] }}</div>
                <div class="label">hari kerja</div>
            </div>
            <div class="col-4">
                <div class="angka">{{ intdiv($total['jam_lembur'], 60) }}<small>j</small> {{ $total['jam_lembur'] % 60 }}<small>m</small></div>
                <div class="label">jam lembur</div>
            </div>
            <div class="col-4">
                <div class="angka" style="font-size:1rem;">Rp {{ number_format($total['upah_lembur'], 0, ',', '.') }}</div>
                <div class="label">upah lembur</div>
            </div>
        </div>
        @if ($total['potongan_kali'] > 0)
            <div class="text-center small mt-2" style="color:#8a1c1c;">
                <i class="fas fa-cut mr-1"></i>{{ $total['potongan_kali'] }}× berhenti lama, jam kerja dipotong {{ $fmtDetik($total['potongan_detik']) }} (lihat foto bukti di bawah)
            </div>
        @endif
    </div>
</div>

<div class="card card-outline card-info">
    <div class="card-header py-2">
        <a href="#info-gps" data-toggle="collapse" class="text-dark d-block">
            <i class="fas fa-satellite-dish mr-1 text-info"></i> <strong>Dari mana data ini?</strong>
            <i class="fas fa-chevron-down float-right mt-1 small"></i>
        </a>
    </div>
    <div id="info-gps" class="collapse show">
        <div class="card-body info-gps">
            <ul class="pl-3 mb-0">
                <li>Semua jam kerja di halaman ini <strong>diambil otomatis dari GPS (Cartrack) yang terpasang di mobil</strong>, bukan diisi manual.</li>
                <li>Jam kerja <strong>mulai dihitung saat mobil meninggalkan customer</strong> dan <strong>berhenti saat mobil sampai di customer</strong>. Waktu antre atau menunggu di SPBG tetap dihitung jam kerja.</li>
                <li>Bila mobil <strong>berhenti lebih dari 1 jam di titik yang sama di luar lokasi kerja</strong> (bukan customer, bukan SPBG), waktu berhenti itu <strong>dipotong dari jam kerja</strong>. Potongan hanya berlaku bila admin sudah menyimpan <strong>foto bukti</strong> dari sistem GPS, dan fotonya bisa kamu lihat di hari yang bersangkutan.</li>
                <li>Perjalanan yang melewati jam 00.00 dibagi dua: sampai 00.00 masuk hari pertama, sisanya masuk hari berikutnya.</li>
                <li>Jam lembur = jam kerja di atas jam kerja normal ({{ $operator->jam_kerja ?: 8 }} jam per hari).</li>
                <li>Kalau ada data yang menurutmu salah, hubungi admin dengan menyebut tanggal dan jamnya.</li>
            </ul>
        </div>
    </div>
</div>

@forelse ($hari as $h)
    @php $r = $h['record']; @endphp
    <div class="card hari-kartu">
        <div class="card-header d-flex align-items-center">
            <div>
                <strong>{{ $h['tanggal']->locale('id')->translatedFormat('l, j M Y') }}</strong>
                @if ($h['dari_gps'])
                    <span class="badge badge-info ml-1" title="Dihitung dari data GPS mobil"><i class="fas fa-satellite-dish"></i> GPS</span>
                @else
                    <span class="badge badge-secondary ml-1" title="Diisi manual oleh admin">input admin</span>
                @endif
            </div>
        </div>
        <div class="card-body">
            <div class="mb-1">
                @foreach ($h['sesi'] as [$masuk, $keluar])
                    <span class="sesi-pill">{{ $masuk }}–{{ $keluar }}</span>
                @endforeach
            </div>
            <div class="d-flex justify-content-between small">
                <span>Jam kerja <strong>{{ $fmtMenit($r->total_jam_kerja) }}</strong></span>
                <span>Lembur <strong>{{ $fmtMenit($r->total_jam_lembur) }}</strong></span>
                <span><strong>Rp {{ number_format($r->upah_lembur, 0, ',', '.') }}</strong></span>
            </div>

            @foreach ($h['potongan'] as $p)
                <div class="potong">
                    <div><i class="fas fa-cut mr-1"></i><strong>Dipotong {{ $fmtDetik($p['durasi']) }}</strong>: berhenti {{ date('d/m', $p['mulai']) }} {{ $p['jam_mulai'] }}–{{ $p['jam_selesai'] }} ({{ $p['nopol'] }})</div>
                    <div class="mt-1">
                        Lokasi: {{ $p['lokasi'] !== '' ? $p['lokasi'] : 'di luar lokasi kerja' }}
                        @if (!empty($p['peta']))
                            · <a href="{{ $p['peta'] }}" target="_blank" rel="noopener">lihat di peta</a>
                        @endif
                    </div>
                    @if (!empty($p['foto']))
                        <div class="mt-2">Foto bukti (ketuk untuk memperbesar):</div>
                        <div class="d-flex flex-wrap mt-1">
                            @foreach ($p['foto'] as $f)
                                <a href="{{ $f['url'] }}" target="_blank" rel="noopener" class="mr-2 mb-1"><img src="{{ $f['url'] }}" alt="Foto bukti berhenti {{ $p['jam_mulai'] }}–{{ $p['jam_selesai'] }}" loading="lazy"></a>
                            @endforeach
                        </div>
                        @foreach (collect($p['foto'])->pluck('catatan')->filter()->unique() as $catatan)
                            <div class="small mt-1">Catatan admin: {{ $catatan }}</div>
                        @endforeach
                    @endif
                </div>
            @endforeach

            @if ($h['trips']->isNotEmpty())
                <a href="#trip-{{ $r->id }}" data-toggle="collapse" class="d-inline-block small mt-2">
                    <i class="fas fa-route mr-1"></i>Lihat {{ $h['trips']->count() }} perjalanan GPS
                </a>
                <div id="trip-{{ $r->id }}" class="collapse mt-2">
                    @foreach ($h['trips'] as $t)
                        <div class="trip-baris">
                            <strong>{{ $t->waktu_mulai->format('H:i') }}–{{ $t->waktu_selesai?->format('H:i') ?? '…' }}</strong>
                            @if ($t->waktu_selesai && $t->waktu_selesai->toDateString() !== $t->waktu_mulai->toDateString())
                                <small class="text-muted">({{ $t->waktu_selesai->format('d/m') }})</small>
                            @endif
                            · {{ $t->nopol }}
                            <br>
                            {{ $t->geofence_mulai ?: 'luar lokasi' }} <i class="fas fa-long-arrow-alt-right mx-1 text-muted"></i> {{ $t->geofence_selesai ?: 'luar lokasi' }}
                            @if ($t->jarak_km)
                                <span class="text-muted">· {{ number_format($t->jarak_km, 1, ',', '.') }} km</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@empty
    <div class="card">
        <div class="card-body text-center text-muted py-4">
            <i class="fas fa-calendar-times fa-2x mb-2 d-block"></i>
            Belum ada data lembur di periode {{ $periodeLabel }}.
        </div>
    </div>
@endforelse
@endsection
