@extends('layouts.app')

@section('title', 'Trip GPS')

@section('page-title', 'Trip GPS')

@push('styles')
<style>
    .gps-trip-table { min-width: 980px; }
    .gps-trip-table td { vertical-align: middle; }
    .gps-trip-table .kolom-rute { min-width: 240px; }
    /* Rute: deret titik terhubung garis tipis; nama di BAWAH tiap titik, kecil, dipotong "…" (lengkap di tooltip) */
    .rute-titik { display: flex; align-items: flex-start; color: inherit; padding: 2px 0; }
    .rute-titik .titik { position: relative; flex: 0 0 80px; min-width: 0; padding-right: 6px; }
    .rute-titik .titik-lebih { flex: 0 0 28px; padding-right: 0; }
    .rute-titik .titik-dot {
        display: block; width: 7px; height: 7px; border-radius: 50%;
        background: #495057; border: 1.5px solid #495057; position: relative; z-index: 1;
    }
    /* garis dari titik ini ke titik berikutnya (berhenti di tepi titik berikutnya) */
    .rute-titik .titik:not(:last-child)::before {
        content: ''; position: absolute; top: 3px; left: 9px; right: 2px; height: 1px; background: #ced4da;
    }
    .rute-titik .titik-lebih::before { left: 17px; right: 0; }
    .rute-titik .titik-nama {
        display: block; margin-top: 3px; font-size: .7rem; line-height: 1.2; color: #495057;
        overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
    }
    .rute-titik .titik-singgah .titik-dot { background: #fff; border-color: #868e96; }
    .rute-titik .titik-singgah .titik-nama { color: #868e96; }
    /* "+N" menggantikan titik: sejajar dengan garis */
    .rute-titik .titik-lebih .titik-nama { margin-top: -4px; color: #868e96; font-size: .68rem; overflow: visible; }
    .rute-titik .titik-kosong .titik-dot { background: transparent; border: 1.5px dashed #adb5bd; }
    .rute-titik .titik-kosong .titik-nama { font-style: italic; color: #adb5bd; }
    .gps-trip-table .baris-abaikan .rute-titik .titik-dot { background: #adb5bd; border-color: #adb5bd; }
    .gps-trip-table .baris-abaikan .rute-titik .titik-singgah .titik-dot { background: #fff; }
    .gps-trip-table .baris-abaikan .rute-titik .titik-nama { color: #adb5bd; }
    .header-sekunder { opacity: .8; font-size: .85rem; }
    .gps-trip-table .baris-tanggal td {
        background: #f4f6f9;
        font-weight: 600;
        font-size: .85rem;
        padding-top: .35rem;
        padding-bottom: .35rem;
    }
    .gps-trip-table .baris-abaikan { color: #8a8f98; background: #fcfcfd; }
    .gps-trip-table .baris-abaikan .rute-utama { text-decoration: none; }
    .rute-utama { font-weight: 600; }
    .rute-singgah { font-size: .78rem; color: #6c757d; }
    .nomor-trip {
        display: inline-block; min-width: 1.9rem; text-align: center;
        background: #007bff; color: #fff; border-radius: 1rem; font-size: .78rem; font-weight: 600; padding: .1rem .45rem;
    }
    .driver-select.tersimpan { border-color: #28a745; box-shadow: 0 0 0 .15rem rgba(40,167,69,.2); }
    .driver-select.gagal { border-color: #dc3545; box-shadow: 0 0 0 .15rem rgba(220,53,69,.2); }
    .driver-select.kosong { border-color: #ffc107; }
    .bulk-bar { position: sticky; top: 0; z-index: 10; }
    @media (max-width: 768px) { .gps-trip-table { font-size: .82rem; } }
</style>
@endpush

@section('content')
@php
    use App\Models\GpsTrip;
    use App\Services\GpsTrip\GpsTripImporter;
    use App\Services\GpsTrip\GpsTripParser;
    $tanggalIndo = fn ($d) => $d->locale('id')->translatedFormat('l, d F Y');
@endphp

<div class="row">
    <div class="col-12">
        @include('gps-trip._lembur_manual')
        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('success') }}
                <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span>&times;</span></button>
            </div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                {{ session('error') }}
                <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span>&times;</span></button>
            </div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        {{-- Filter --}}
        <div class="card">
            <div class="card-body py-2">
                <form action="{{ route('gps-trip.index') }}" method="GET" class="form-inline">
                    <label class="mr-2 small text-muted">Periode</label>
                    <input type="month" name="bulan" value="{{ $bulan }}" class="form-control form-control-sm mr-2 mb-1" title="Periode lembur diberi nama menurut bulan tanggal 25">
                    <span class="small text-muted mr-3 mb-1">{{ $periodeLabel }}</span>

                    <label class="mr-2 small text-muted">Kendaraan</label>
                    <select name="nopol" class="form-control form-control-sm mr-3 mb-1">
                        <option value="">Semua</option>
                        @foreach ($daftarNopol as $n)
                            <option value="{{ $n }}" @selected($nopolDipilih === $n)>{{ $n }}</option>
                        @endforeach
                    </select>

                    <label class="mr-2 small text-muted">Driver</label>
                    <select name="driver" class="form-control form-control-sm mr-3 mb-1">
                        <option value="">Semua</option>
                        <option value="kosong" @selected($driver === 'kosong')>Belum ditentukan</option>
                        @foreach ($operators as $op)
                            <option value="{{ $op->id }}" @selected((string) $driver === (string) $op->id)>{{ $op->nama }}</option>
                        @endforeach
                    </select>

                    <label class="mr-2 small text-muted">Tampilkan</label>
                    <select name="tampil" class="form-control form-control-sm mr-3 mb-1">
                        <option value="semua" @selected($tampil === 'semua')>Semua</option>
                        <option value="dihitung" @selected($tampil === 'dihitung')>Yang dihitung saja</option>
                        <option value="perlu_dicek" @selected($tampil === 'perlu_dicek')>Perlu dicek</option>
                    </select>

                    <label class="mr-2 small text-muted">Validasi</label>
                    <select name="validasi" class="form-control form-control-sm mr-3 mb-1">
                        <option value="">Semua</option>
                        <option value="belum" @selected($validasi === 'belum')>Belum divalidasi</option>
                        <option value="sudah" @selected($validasi === 'sudah')>Sudah divalidasi</option>
                    </select>

                    <button type="submit" class="btn btn-primary btn-sm mb-1 mr-2"><i class="fas fa-filter mr-1"></i> Terapkan</button>

                    <div class="ml-auto mb-1">
                    </div>
                </form>
            </div>
        </div>

        {{-- Sinkron Cartrack: semua trip kendaraan Cartrack masuk ke sini, dengan atau tanpa jadwal perjalanan --}}
        @php
            $waktuSinkron = $sinkronTerakhir ? \Carbon\Carbon::parse($sinkronTerakhir['waktu']) : null;
            $menitSinkron = $waktuSinkron ? (int) $waktuSinkron->diffInMinutes(now()) : null;
            $sinkronHidup = $menitSinkron !== null && $menitSinkron <= 30;
        @endphp
        <div class="card">
            <div class="card-body py-2 d-flex flex-wrap align-items-center">
                <span class="badge {{ $sinkronHidup ? 'badge-success' : 'badge-danger' }} mr-2">{{ $sinkronHidup ? 'Sinkron Cartrack aktif' : 'Sinkron Cartrack tidak jalan' }}</span>
                <span class="small text-muted mr-3">
                    @if ($waktuSinkron)
                        Terakhir {{ $menitSinkron < 1 ? 'baru saja' : $menitSinkron.' menit lalu' }}
                        · {{ $sinkronTerakhir['kendaraan'] }} kendaraan
                        @if ($sinkronTerakhir['baru']) · {{ $sinkronTerakhir['baru'] }} trip baru @endif
                    @else
                        Belum pernah jalan.
                    @endif
                    · otomatis tiap 15 menit untuk semua kendaraan; periode berjalan ditarik penuh sekali sehari
                </span>
                @if (!empty($sinkronTerakhir['galat']))
                    <span class="small text-danger mr-3" title="{{ implode(' | ', array_map(fn ($k, $v) => $k.': '.$v, array_keys($sinkronTerakhir['galat']), $sinkronTerakhir['galat'])) }}">
                        <i class="fas fa-exclamation-triangle"></i> {{ count($sinkronTerakhir['galat']) }} kendaraan gagal ditarik
                    </span>
                @endif
                @if ($belumValidasi)
                    <a href="{{ route('gps-trip.index', ['bulan' => $bulan, 'validasi' => 'belum']) }}" class="small mr-3">
                        <i class="fas fa-clipboard-check"></i> {{ $belumValidasi }} trip periode ini belum divalidasi
                    </a>
                @endif
                @if ($sinkronMenunggu)
                    <span class="small text-info ml-auto mr-2"><i class="fas fa-hourglass-half"></i> Sinkron periode {{ \App\Services\GpsTrip\PeriodeLembur::label($sinkronMenunggu) }} diminta, menunggu penjadwal (±1 menit)</span>
                @endif
                <form action="{{ route('gps-trip.sinkron') }}" method="POST" class="form-inline {{ $sinkronMenunggu ? '' : 'ml-auto' }}">
                    @csrf
                    <input type="hidden" name="bulan" value="{{ $bulan }}">
                    <button type="submit" class="btn btn-success btn-sm" title="Tarik ulang seluruh trip periode {{ $periodeLabel }} dari Cartrack"><i class="fas fa-sync-alt mr-1"></i> Sinkron periode ini</button>
                </form>
            </div>
        </div>

        {{-- Periode yang dipilih belum pernah ditarik penuh dari Cartrack --}}
        @unless ($periodeSinkron)
            <div class="alert alert-warning d-flex flex-wrap align-items-center">
                <div class="mr-3">
                    <i class="fas fa-exclamation-circle mr-1"></i>
                    @if ($periodeBerjalan)
                        Periode <strong>{{ $periodeLabel }}</strong> belum ditarik penuh dari Cartrack. Penjadwal akan menariknya otomatis dalam beberapa menit.
                    @else
                        Periode <strong>{{ $periodeLabel }}</strong> belum pernah ditarik dari Cartrack, jadi datanya mungkin kosong atau belum lengkap.
                        Sinkronkan dulu sebelum dipakai.
                    @endif
                </div>
                @unless ($sinkronMenunggu)
                    <form action="{{ route('gps-trip.sinkron') }}" method="POST" class="ml-auto">
                        @csrf
                        <input type="hidden" name="bulan" value="{{ $bulan }}">
                        <button type="submit" class="btn btn-warning btn-sm"><i class="fas fa-sync-alt mr-1"></i> Sinkronkan periode ini</button>
                    </form>
                @endunless
            </div>
        @endunless

        {{-- Ringkasan --}}
        <div class="row">
            <div class="col-6 col-md-3">
                <div class="info-box">
                    <span class="info-box-icon bg-primary"><i class="fas fa-route"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">Trip dihitung</span>
                        <span class="info-box-number">{{ $ringkasan['trip_dihitung'] }}</span>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="info-box">
                    <span class="info-box-icon bg-info"><i class="fas fa-truck"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">Kendaraan</span>
                        <span class="info-box-number">{{ $ringkasan['kendaraan'] }}</span>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="info-box">
                    <span class="info-box-icon bg-warning"><i class="fas fa-user-slash"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">Tanpa driver</span>
                        <span class="info-box-number">{{ $ringkasan['tanpa_driver'] }}</span>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="info-box">
                    <span class="info-box-icon bg-secondary"><i class="fas fa-exclamation-triangle"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">Perlu dicek / tidak dihitung</span>
                        <span class="info-box-number">{{ $ringkasan['perlu_dicek'] }} / {{ $ringkasan['tidak_dihitung'] }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Panel noise: trip < 5 menit dari sistem GPS --}}
        @if ($noise->isNotEmpty())
            <form id="form-noise" action="{{ route('gps-trip.noise') }}" method="POST">
                @csrf
                <div class="card card-warning card-outline" id="panel-noise">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="fas fa-broom mr-1"></i>
                            <strong class="mr-1">{{ $noise->count() }}</strong>trip noise terdeteksi
                            <small class="header-sekunder ml-1">kurang dari 5 menit, hanya bergeser di area customer, atau kembali ke tempat yang sama</small>
                        </h3>
                    </div>
                    <div class="card-body p-0">
                        <div class="px-3 py-2 small border-bottom">
                            Trip sependek ini biasanya hanya pembacaan sistem GPS (mis. PT → PT yang sama selama beberapa detik),
                            mobil yang cuma bergeser di dalam area customer (kurang dari 1 km), atau mobil yang berputar lalu kembali
                            ke tempat yang sama tanpa singgah di mana pun (kurang dari 10 km).
                            Semua sudah <strong>dicentang untuk dihapus</strong>. Hilangkan centang pada trip yang ingin dipertahankan.
                            Trip yang tidak dicentang akan tetap menjadi trip biasa dan tidak ditanyakan lagi.
                        </div>
                        <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                            <table class="table table-sm table-hover mb-0" style="min-width: 760px;">
                                <thead>
                                    <tr>
                                        <th style="width: 32px;"><input type="checkbox" id="noise-pilih-semua" checked title="Pilih / hilangkan semua"></th>
                                        <th>Kendaraan</th>
                                        <th>Waktu</th>
                                        <th class="text-right">Durasi</th>
                                        <th>Rute</th>
                                        <th class="text-right">Jarak (km)</th>
                                        <th>Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($noise as $n)
                                        <tr>
                                            <td>
                                                <input type="hidden" name="semua[]" value="{{ $n->id }}">
                                                <input type="checkbox" name="hapus[]" value="{{ $n->id }}" class="js-noise-hapus" checked>
                                            </td>
                                            <td class="text-nowrap">{{ $n->nopol }}</td>
                                            <td class="text-nowrap">
                                                {{ $n->waktu_mulai->format('d/m H:i:s') }} – {{ $n->waktu_selesai->format('H:i:s') }}
                                            </td>
                                            <td class="text-right text-nowrap" title="menit:detik">{{ GpsTrip::formatMenitDetik($n->durasi_trip_detik) }}</td>
                                            <td>{{ $n->geofence_mulai ?? '(tidak terbaca)' }} <i class="fas fa-long-arrow-alt-right text-muted mx-1"></i> {{ $n->geofence_selesai ?? '(tidak terbaca)' }}</td>
                                            <td class="text-right text-nowrap">{{ number_format($n->jarak_km, 1, ',', '.') }}</td>
                                            <td>
                                                @if ($n->noise_mikro)
                                                    @if ((float) $n->jarak_km < \App\Services\GpsTrip\GpsTripBuilder::JARAK_MIN_KM)
                                                        <span class="badge badge-light border" title="Durasi 5 menit atau lebih, tapi hanya bergeser di dalam area customer (kurang dari 1 km)">dalam area customer</span>
                                                    @else
                                                        <span class="badge badge-light border" title="Mulai dan berakhir di tempat yang sama tanpa singgah di mana pun (kurang dari 10 km)">kembali ke tempat sama</span>
                                                    @endif
                                                @endif
                                                @if ($n->operator)
                                                    <span class="badge badge-info" title="Trip ini sudah diberi driver">driver: {{ $n->operator->nama }}</span>
                                                @endif
                                                @if ($n->operator_gtm_lembur_id)
                                                    <span class="badge badge-warning" title="Sudah dipakai di data lembur; menghapusnya tidak mengubah data lembur itu">sudah di lembur</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer d-flex align-items-center">
                        <button type="submit" class="btn btn-danger" id="btn-hapus-noise"><i class="fas fa-trash mr-1"></i> Hapus yang dicentang (<span id="jumlah-noise-hapus">{{ $noise->count() }}</span>)</button>
                        <small class="text-muted ml-3">Trip noise yang dihapus tidak akan muncul lagi saat sinkron berikutnya.</small>
                    </div>
                </div>
            </form>
        @endif

        {{-- Panel berhenti lama: jam kerja yang dipotong (berhenti > 1 jam di titik yang sama di luar geofence) --}}
        @if (!empty($hentiLama))
            <div class="card card-danger card-outline" id="panel-henti">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-cut mr-1"></i>
                        <strong class="mr-1">{{ count($hentiLama) }}</strong>berhenti lama di luar geofence
                        <small class="header-sekunder ml-1">
                            {{ collect($hentiLama)->pluck('nopol')->unique()->count() }} kendaraan ·
                            {{ collect($hentiLama)->where('terbukti', true)->count() }} dipotong ({{ GpsTrip::formatDurasi(collect($hentiLama)->where('terbukti', true)->sum('durasi')) }} jam) ·
                            {{ collect($hentiLama)->where('terbukti', false)->where('diabaikan', false)->count() }} menunggu bukti
                            @if (collect($hentiLama)->where('diabaikan', true)->isNotEmpty())
                                · {{ collect($hentiLama)->where('diabaikan', true)->count() }} tetap dihitung
                            @endif
                        </small>
                    </h3>
                </div>
                <div class="card-body p-0">
                    <div class="px-3 py-2 small border-bottom">
                        Mobil berhenti lebih dari 1 jam di titik yang sama di luar geofence mana pun (mogok / berhenti di tengah jalan).
                        Jam kerja <strong>baru dipotong setelah ada foto bukti</strong>; tanpa foto, jam tetap dihitung penuh.
                        Antre di SPBG atau di dalam geofence tidak masuk daftar ini.
                        Bila sebenarnya mobil sedang di customer tapi geofencenya belum akurat, klik <strong>Tetap dihitung</strong>.
                    </div>
                    <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                        <table class="table table-sm table-hover table-bordered mb-0" style="min-width: 720px;">
                            <thead>
                                <tr>
                                    <th>Kendaraan</th>
                                    <th>Driver</th>
                                    <th>Waktu berhenti</th>
                                    <th class="text-right">Durasi</th>
                                    <th>Lokasi</th>
                                    <th>Status</th>
                                    <th>Bukti foto</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($hentiLama as $h)
                                    <tr class="{{ $h['diabaikan'] ? 'text-muted' : '' }}">
                                        <td class="text-nowrap"><a href="{{ route('gps-trip.index', ['bulan' => $bulan, 'nopol' => $h['nopol']]) }}" title="Lihat trip kendaraan ini">{{ $h['nopol'] }}</a></td>
                                        <td>{{ $h['driver'] ?? '—' }}</td>
                                        <td class="text-nowrap">{{ \Carbon\Carbon::parse($h['tanggal'])->format('d/m') }} {{ $h['jam_mulai'] }}–{{ $h['jam_selesai'] }}@if (date('Y-m-d', $h['selesai']) !== $h['tanggal']) <small class="text-muted">(+{{ \Carbon\Carbon::parse($h['tanggal'])->diffInDays(\Carbon\Carbon::parse(date('Y-m-d', $h['selesai']))) }} hari)</small>@endif</td>
                                        <td class="text-right text-nowrap">{{ GpsTrip::formatDurasi($h['durasi']) }} j</td>
                                        @php
                                            // Alamat Cartrack panjang ("Jalan X, Kecamatan, Kabupaten, 17215, Provinsi, Indonesia"):
                                            // tampilkan dua bagian pertama saja; alamat lengkap muncul saat di-hover.
                                            $bagianAlamat = array_values(array_filter(array_map('trim', explode(',', $h['lokasi'])), fn ($b) => $b !== '' && !ctype_digit($b)));
                                            $alamatSingkat = $bagianAlamat ? implode(', ', array_slice($bagianAlamat, 0, 2)) : '(alamat tidak terbaca)';
                                        @endphp
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <span title="{{ $h['lokasi'] }}" style="max-width: 190px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: inline-block;">{{ $alamatSingkat }}</span>
                                                @if (!empty($h['peta']))
                                                    <a href="{{ $h['peta'] }}" target="_blank" rel="noopener" class="ml-2 text-nowrap" title="Buka di peta"><i class="fas fa-map-marker-alt"></i></a>
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            @if ($h['terbukti'])
                                                <span class="badge badge-danger" title="Ada foto bukti, jam kerja dipotong">dipotong</span>
                                            @elseif ($h['diabaikan'])
                                                <span class="badge badge-success" title="Ditandai tetap dihitung{{ $h['abaikan']['oleh'] ? ' oleh '.$h['abaikan']['oleh'] : '' }}{{ $h['abaikan']['waktu'] ? ' ('.$h['abaikan']['waktu'].')' : '' }}{{ $h['abaikan']['alasan'] ? ': '.$h['abaikan']['alasan'] : '' }}">tetap dihitung</span>
                                                @if ($h['abaikan']['alasan'])
                                                    <div class="small">{{ \Illuminate\Support\Str::limit($h['abaikan']['alasan'], 60) }}</div>
                                                @endif
                                            @else
                                                <span class="badge badge-warning" title="Belum ada foto bukti, jam kerja belum dipotong">menunggu bukti</span>
                                            @endif
                                            @if (!$h['divalidasi'])
                                                <span class="badge badge-light border" title="Trip belum divalidasi, belum ikut hitungan lembur">belum valid</span>
                                            @endif
                                            @if ($h['di_lembur'])
                                                <span class="badge badge-secondary" title="Trip sudah masuk data lembur; data lembur dihitung ulang otomatis saat bukti berubah">sudah di lembur</span>
                                            @endif
                                        </td>
                                        <td class="text-nowrap">
                                            @if ($h['diabaikan'])
                                                <form method="POST" action="{{ route('gps-trip.henti-abaikan.hapus', $h['abaikan']['id']) }}" class="d-inline"
                                                      onsubmit="return confirm('Batalkan tanda tetap dihitung? Kejadian ini kembali menunggu foto bukti.');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-xs btn-outline-secondary"><i class="fas fa-undo mr-1"></i>Batalkan</button>
                                                </form>
                                            @else
                                            <button type="button" class="btn btn-xs {{ $h['terbukti'] ? 'btn-outline-danger' : 'btn-warning' }} js-bukti"
                                                    data-nopol="{{ $h['nopol'] }}"
                                                    data-mulai="{{ $h['mulai_teks'] }}"
                                                    data-judul="{{ $h['nopol'] }} · {{ \Carbon\Carbon::parse($h['tanggal'])->format('d/m') }} {{ $h['jam_mulai'] }}–{{ $h['jam_selesai'] }} ({{ GpsTrip::formatDurasi($h['durasi']) }} j)"
                                                    data-lokasi="{{ $h['lokasi'] }}"
                                                    data-foto='@json($h['foto'])'>
                                                <i class="fas fa-camera mr-1"></i>{{ $h['terbukti'] ? count($h['foto']).' foto' : 'Unggah bukti' }}
                                            </button>
                                            @unless ($h['terbukti'])
                                                <button type="button" class="btn btn-xs btn-outline-success js-abaikan ml-1"
                                                        data-nopol="{{ $h['nopol'] }}"
                                                        data-mulai="{{ $h['mulai_teks'] }}"
                                                        data-judul="{{ $h['nopol'] }} · {{ \Carbon\Carbon::parse($h['tanggal'])->format('d/m') }} {{ $h['jam_mulai'] }}–{{ $h['jam_selesai'] }}"
                                                        title="Bukan berhenti sungguhan (mis. geofence customer belum akurat): jam kerja tetap dihitung penuh, tidak perlu bukti">
                                                    <i class="fas fa-check mr-1"></i>Tetap dihitung
                                                </button>
                                            @endunless
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        @if ($perKendaraan->isEmpty())
            <div class="card">
                <div class="card-body text-center text-muted py-5">
                    <i class="fas fa-satellite-dish fa-2x mb-3"></i>
                    <p class="mb-3">Belum ada data trip untuk filter ini. Trip dari Cartrack masuk otomatis tiap 15 menit.</p>
                </div>
            </div>
        @else
            {{-- Rekap per driver --}}
            <div class="card collapsed-card">
                <div class="card-header">
                    <h3 class="card-title">Rekap per Driver (trip yang dihitung)</h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-plus"></i></button>
                    </div>
                </div>
                <div class="card-body table-responsive p-0">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th>Driver</th>
                                <th class="text-right">Hari kerja</th>
                                <th class="text-right">Trip</th>
                                <th class="text-right">Jarak (km)</th>
                                <th class="text-right">Waktu jalan (jam:menit)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rekapDriver as $id => $r)
                                <tr>
                                    <td>{!! $id === 0 ? '<span class="text-warning">Belum ditentukan</span>' : e($r['nama']) !!}</td>
                                    <td class="text-right">{{ $r['hari'] }}</td>
                                    <td class="text-right">{{ $r['trip'] }}</td>
                                    <td class="text-right">{{ number_format($r['jarak'], 1, ',', '.') }}</td>
                                    <td class="text-right">{{ GpsTrip::formatDurasi($r['durasi_jalan']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Validasi semua trip yang tampil sekaligus --}}
            @if ($calonValidasi->isNotEmpty())
                <form id="form-validasi-semua" action="{{ route('gps-trip.validasi-semua') }}" method="POST" data-siap="{{ count($pilahValidasi['siap']) }}">
                    @csrf
                    <input type="hidden" name="ids" value="{{ $calonValidasi->pluck('id')->implode(',') }}">
                    <div class="card">
                        <div class="card-body py-2 d-flex flex-wrap align-items-center">
                            <span class="mr-3 small">
                                <strong>{{ count($pilahValidasi['siap']) }}</strong> trip siap divalidasi sesuai filter di atas.
                                @if ($pilahValidasi['tahan'])
                                    <span class="text-muted">Tidak ikut: {{ \App\Http\Controllers\GpsTripController::teksTahan($pilahValidasi['tahan']) }}.</span>
                                @endif
                            </span>
                            <button type="submit" class="btn btn-success btn-sm ml-auto" title="Memvalidasi semua trip siap yang tampil dan langsung memasukkannya ke data lembur driver"><i class="fas fa-check-double mr-1"></i> Validasi semua ({{ count($pilahValidasi['siap']) }})</button>
                        </div>
                    </div>
                </form>
            @endif

            {{-- Aksi massal --}}
            <form id="form-aksi" action="{{ route('gps-trip.aksi') }}" method="POST">
                @csrf
                <div class="card bulk-bar">
                    <div class="card-body py-2 d-flex flex-wrap align-items-center">
                        <span class="mr-3 small text-muted"><strong id="jumlah-terpilih">0</strong> trip dipilih</span>
                        <select name="operator_gtm_id" class="form-control form-control-sm mr-2" style="width: 190px;">
                            <option value="">— kosongkan driver —</option>
                            @foreach ($operators as $op)
                                <option value="{{ $op->id }}">{{ $op->nama }}</option>
                            @endforeach
                        </select>
                        {{-- Nilai aksi dibawa lewat input hidden, BUKAN name/value pada tombol: script global
                             (js/responsive.js) menonaktifkan tombol submit saat submit, sehingga nilainya tidak terkirim. --}}
                        <input type="hidden" name="aksi" id="aksi-nilai" value="">
                        <button type="submit" data-aksi="driver" class="btn btn-primary btn-sm mr-3"><i class="fas fa-user-check mr-1"></i> Set Driver</button>
                        <button type="submit" data-aksi="validasi" class="btn btn-outline-primary btn-sm mr-1" title="Menyetujui trip: langsung masuk data lembur driver di hari itu. Hanya trip yang sudah punya driver."><i class="fas fa-check-double mr-1"></i> Validasi</button>
                        <button type="submit" data-aksi="batal_validasi" class="btn btn-outline-secondary btn-sm mr-3" title="Mengeluarkan trip dari data lembur; hari itu dihitung ulang">Batal validasi</button>
                        <button type="submit" data-aksi="hapus" class="btn btn-outline-danger btn-sm"><i class="fas fa-trash mr-1"></i> Hapus</button>
                    </div>
                </div>
            </form>

            {{-- Per kendaraan: tertutup sebagai default (daftar trip panjang); terbuka bila hanya satu kendaraan / difilter nopol --}}
            @php
                $bukaAwal = $perKendaraan->count() === 1 || !empty($nopolDipilih);
                $hentiPerNopol = collect($hentiLama)->where('diabaikan', false)->groupBy('nopol')->map->count();
            @endphp
            @if ($perKendaraan->count() > 1)
                <div class="d-flex align-items-center mb-2">
                    <span class="small text-muted mr-3">{{ $perKendaraan->count() }} kendaraan. Klik nama kendaraan untuk membuka daftar tripnya.</span>
                    <button type="button" class="btn btn-outline-secondary btn-sm mr-1" id="buka-semua"><i class="fas fa-plus mr-1"></i> Buka semua</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="tutup-semua"><i class="fas fa-minus mr-1"></i> Tutup semua</button>
                </div>
            @endif
            @foreach ($perKendaraan as $nopol => $daftar)
                @php
                    $dihitung = $daftar->where('dihitung', true);
                    $terdaftar = isset($kunciTerdaftar[GpsTripImporter::kunciNopol($nopol)]);
                    $perTanggal = $daftar->groupBy(fn ($t) => $t->waktu_mulai->toDateString());
                    $nBelumValid = $dihitung->where('divalidasi', false)->count();
                    $nTanpaDriver = $dihitung->whereNull('operator_gtm_id')->count();
                    $nHenti = $hentiPerNopol[$nopol] ?? 0;
                @endphp
                <div class="card card-outline card-primary card-kendaraan {{ $bukaAwal ? '' : 'collapsed-card' }}" data-nopol="{{ $nopol }}">
                    <div class="card-header" style="cursor: pointer;">
                        <h3 class="card-title">
                            <i class="fas fa-truck mr-1"></i> <strong>{{ $nopol }}</strong>
                            <small class="header-sekunder ml-1">{{ $daftar->first()->model_kendaraan }}</small>
                            @unless ($terdaftar)
                                <span class="badge badge-warning ml-2" title="Nopol ini belum ada di Kelola Mobil/NOPOL">belum terdaftar di NOPOL</span>
                            @endunless
                            @if (GpsTrip::semuaTervalidasi($daftar))
                                <span class="badge badge-success ml-1" title="Semua trip yang dihitung sudah divalidasi"><i class="fas fa-check-double mr-1"></i>All Trip Validated</span>
                            @endif
                            @if ($nBelumValid > 0)
                                <span class="badge badge-warning ml-1" title="Trip dihitung yang belum divalidasi">{{ $nBelumValid }} belum valid</span>
                            @endif
                            @if ($nTanpaDriver > 0)
                                <span class="badge badge-light border ml-1" title="Trip dihitung yang belum punya driver">{{ $nTanpaDriver }} tanpa driver</span>
                            @endif
                            @if ($nHenti > 0)
                                <span class="badge badge-danger ml-1" title="Berhenti lama di luar geofence, jam kerja dipotong">{{ $nHenti }} berhenti lama</span>
                            @endif
                        </h3>
                        <div class="card-tools header-sekunder mr-2">
                            <strong>{{ $dihitung->count() }}</strong> trip ·
                            {{ number_format($dihitung->sum('jarak_km'), 1, ',', '.') }} km ·
                            jalan {{ GpsTrip::formatDurasi($dihitung->sum('durasi_jalan_detik')) }} jam
                            <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas {{ $bukaAwal ? 'fa-minus' : 'fa-plus' }}"></i></button>
                        </div>
                    </div>
                    <div class="card-body table-responsive p-0">
                        <table class="table table-sm gps-trip-table mb-0">
                            <thead>
                                <tr>
                                    <th style="width: 32px;"><input type="checkbox" class="js-pilih-kendaraan" title="Pilih semua trip kendaraan ini"></th>
                                    <th style="width: 50px;">Trip</th>
                                    <th style="width: 120px;">Waktu</th>
                                    <th class="kolom-rute">Rute</th>
                                    <th class="text-right" style="width: 110px;">Durasi</th>
                                    <th class="text-right" style="width: 80px;">Jarak</th>
                                    <th style="width: 190px;">Driver</th>
                                    <th style="width: 120px;">Status</th>
                                    <th style="width: 50px;"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($perTanggal as $tanggal => $trips)
                                    @php $hitungHari = $trips->where('dihitung', true)->count(); @endphp
                                    <tr class="baris-tanggal">
                                        <td colspan="9">
                                            {{ $tanggalIndo(\Carbon\Carbon::parse($tanggal)) }}
                                            <span class="text-muted font-weight-normal">— {{ $hitungHari }} trip</span>
                                        </td>
                                    </tr>
                                    @foreach ($trips as $t)
                                        @php
                                            $namaCustMulai = $t->geofence_mulai ? ($geofenceCustomer[GpsTripParser::normalisasiNama($t->geofence_mulai)] ?? null) : null;
                                            $namaCustSelesai = $t->geofence_selesai ? ($geofenceCustomer[GpsTripParser::normalisasiNama($t->geofence_selesai)] ?? null) : null;
                                            $lewatTengahMalam = $t->waktu_selesai && !$t->waktu_selesai->isSameDay($t->waktu_mulai);
                                        @endphp
                                        <tr class="{{ $t->dihitung ? '' : 'baris-abaikan' }}">
                                            <td><input type="checkbox" name="ids[]" value="{{ $t->id }}" form="form-aksi" class="js-pilih-trip"></td>
                                            <td>
                                                @if ($t->dihitung)
                                                    <span class="nomor-trip">{{ $nomorTrip[$t->id] ?? '' }}</span>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td class="text-nowrap">
                                                {{ $t->waktu_mulai->format('H:i') }}
                                                –
                                                @if ($t->waktu_selesai)
                                                    {{ $t->waktu_selesai->format('H:i') }}
                                                    @if ($lewatTengahMalam)<sup class="text-muted">+{{ (int) $t->waktu_mulai->copy()->startOfDay()->diffInDays($t->waktu_selesai->copy()->startOfDay()) }}hr</sup>@endif
                                                @else
                                                    ?
                                                @endif
                                            </td>
                                            <td class="kolom-rute">
                                                {{-- Rute sebagai deret titik terhubung: awal, 1 singgah (sisanya "+N"), akhir.
                                                     Nama di bawah tiap titik, dipotong "…"; nama lengkap & customer ada di tooltip. --}}
                                                @php
                                                    $namaCust = fn ($g) => $g ? ($geofenceCustomer[GpsTripParser::normalisasiNama($g)] ?? null) : null;
                                                    $singgah = $t->perhentian;
                                                    $titik = [['awal', $t->geofence_mulai, $namaCustMulai]];
                                                    foreach (array_slice($singgah, 0, 1) as $s) {
                                                        $titik[] = ['singgah', $s, $namaCust($s)];
                                                    }
                                                    if (count($singgah) > 1) {
                                                        $titik[] = ['lebih', '+' . (count($singgah) - 1), implode(', ', array_slice($singgah, 1))];
                                                    }
                                                    $titik[] = ['akhir', $t->geofence_selesai, $namaCustSelesai];
                                                @endphp
                                                <div class="rute-titik">
                                                    @foreach ($titik as [$jenis, $nama, $cust])
                                                        @if ($jenis === 'lebih')
                                                            <span class="titik titik-lebih" title="Singgah lainnya: {{ $cust }}"><span class="titik-nama">{{ $nama }}</span></span>
                                                        @else
                                                            <span class="titik titik-{{ $jenis }} {{ $nama ? '' : 'titik-kosong' }}"
                                                                  title="{{ ['awal' => 'Mulai', 'singgah' => 'Singgah', 'akhir' => 'Selesai'][$jenis] }}: {{ $nama ?? 'tidak terbaca' }}{{ $cust ? ' · Customer: ' . $cust : '' }}">
                                                                <i class="titik-dot"></i><span class="titik-nama">{{ $nama ?? 'tidak terbaca' }}</span>
                                                            </span>
                                                        @endif
                                                    @endforeach
                                                </div>
                                                @if ($t->catatan)
                                                    <div class="rute-singgah"><i class="far fa-sticky-note"></i> {{ $t->catatan }}</div>
                                                @endif
                                            </td>
                                            <td class="text-right text-nowrap">
                                                {{ GpsTrip::formatDurasi($t->durasi_trip_detik) }}
                                                <div class="rute-singgah" title="Total waktu mesin menyala">jalan {{ GpsTrip::formatDurasi($t->durasi_jalan_detik) }}</div>
                                            </td>
                                            <td class="text-right text-nowrap">{{ number_format($t->jarak_km, 1, ',', '.') }}</td>
                                            <td>
                                                <select class="form-control form-control-sm driver-select {{ $t->operator_gtm_id ? '' : 'kosong' }}"
                                                        data-id="{{ $t->id }}"
                                                        @if ($t->driver_gps) title="Driver di GPS: {{ $t->driver_gps }}" @endif>
                                                    <option value="">— pilih driver —</option>
                                                    @foreach ($operators as $op)
                                                        <option value="{{ $op->id }}" @selected($t->operator_gtm_id === $op->id)>{{ $op->nama }}</option>
                                                    @endforeach
                                                </select>
                                                @if ($t->driver_gps && !$t->operator_gtm_id)
                                                    <div class="rute-singgah">GPS: {{ $t->driver_gps }}</div>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($t->status === 'tidak_lengkap')
                                                    <span class="badge badge-warning" title="Akhir trip tidak terbaca di geofence customer atau trip belum selesai di akhir laporan">tidak lengkap</span>
                                                @endif
                                                @php
                                                    $hentiSemua = $t->hentiDenganBukti($buktiSet, $abaikanSet);
                                                    $hentiTrip = array_values(array_filter($hentiSemua, fn ($h) => !$h['diabaikan']));
                                                    $nAbaikan = count($hentiSemua) - count($hentiTrip);
                                                @endphp
                                                @if ($nAbaikan > 0)
                                                    <span class="badge badge-light border" title="Berhenti lama yang ditandai tetap dihitung (mis. geofence belum akurat). Jam kerja tidak dipotong.">{{ $nAbaikan }} berhenti tetap dihitung</span>
                                                @endif
                                                @if (count($hentiTrip) > 0)
                                                    @php
                                                        $detikTerpotong = collect($hentiTrip)->where('terbukti', true)->sum('durasi');
                                                        $detikMenunggu = collect($hentiTrip)->where('terbukti', false)->sum('durasi');
                                                    @endphp
                                                    @if ($detikTerpotong > 0)
                                                        <span class="badge badge-danger" title="Berhenti lama di luar geofence dengan foto bukti. Waktu ini dikurangi dari jam kerja.">dipotong {{ GpsTrip::formatDurasi($detikTerpotong) }}j</span>
                                                    @endif
                                                    @if ($detikMenunggu > 0)
                                                        <span class="badge badge-warning" title="Berhenti lama di luar geofence, belum ada foto bukti. Jam kerja belum dipotong; unggah bukti di panel berhenti lama.">butuh bukti {{ GpsTrip::formatDurasi($detikMenunggu) }}j</span>
                                                    @endif
                                                @elseif ($t->jeda_terpanjang_detik > GpsTrip::AMBANG_JEDA_DETIK)
                                                    <span class="badge badge-light border" title="Kendaraan diam {{ GpsTrip::formatDurasi($t->jeda_terpanjang_detik) }} jam di tengah perjalanan (misalnya menunggu antrean gas). Tetap dihitung sebagai jam kerja.">diam {{ GpsTrip::formatDurasi($t->jeda_terpanjang_detik) }}j</span>
                                                @endif
                                                @if (count($hentiTrip) > 0)
                                                    @include('gps-trip._potongan', ['henti' => $hentiTrip, 'nopol' => $t->nopol])
                                                @endif
                                                @if (!$t->dihitung)
                                                    <span class="badge badge-secondary">tidak dihitung</span>
                                                @endif
                                                @if ($t->divalidasi)
                                                    <span class="badge badge-success" title="Sudah divalidasi: masuk data lembur driver">valid</span>
                                                @else
                                                    <span class="badge badge-warning" title="Belum divalidasi: belum ikut hitungan lembur">belum valid</span>
                                                @endif
                                                @if ($t->sumber === GpsTrip::SUMBER_CARTRACK)
                                                    @if ($t->jadwal_perjalanan_id)
                                                        <a href="{{ route('jadwal-perjalanan.show', $t->jadwal_perjalanan_id) }}" class="badge badge-info" title="Trip ini bagian dari jadwal perjalanan">jadwal #{{ $t->jadwal_perjalanan_id }}</a>
                                                    @else
                                                        <span class="badge badge-light border" title="Terbaca dari Cartrack tanpa jadwal perjalanan: isi driver lalu validasi di sini">tanpa jadwal</span>
                                                    @endif
                                                @endif
                                                @if ($t->operator_gtm_lembur_id)
                                                    <span class="badge badge-success" title="Sudah dipakai untuk data lembur operator">lembur</span>
                                                @endif
                                                @if ($t->diedit)
                                                    <span class="badge badge-light border" title="Sudah disesuaikan manual, tidak ditimpa saat sinkron ulang">diedit</span>
                                                @endif
                                            </td>
                                            <td class="text-right">
                                                <button type="button" class="btn btn-outline-primary btn-xs js-edit"
                                                        data-id="{{ $t->id }}"
                                                        data-nopol="{{ $t->nopol }}"
                                                        data-mulai="{{ $t->waktu_mulai->format('Y-m-d\TH:i:s') }}"
                                                        data-selesai="{{ $t->waktu_selesai ? $t->waktu_selesai->format('Y-m-d\TH:i:s') : '' }}"
                                                        data-geo-mulai="{{ $t->geofence_mulai }}"
                                                        data-geo-selesai="{{ $t->geofence_selesai }}"
                                                        data-operator="{{ $t->operator_gtm_id }}"
                                                        data-dihitung="{{ $t->dihitung ? 1 : 0 }}"
                                                        data-catatan="{{ $t->catatan }}"
                                                        data-segmen='@json($t->segmen)'
                                                        title="Edit / lihat detail">
                                                    <i class="fas fa-pen"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        @endif

    </div>
</div>

{{-- Modal edit trip --}}
<div class="modal fade" id="modalBukti" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Bukti berhenti lama<div id="bukti-judul" class="text-primary small mt-1"></div></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2" id="bukti-lokasi"></div>
                <div id="bukti-daftar" class="mb-3"></div>
                <form id="form-bukti" action="{{ route('gps-trip.henti-bukti.simpan') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="nopol" id="bukti-nopol">
                    <input type="hidden" name="mulai" id="bukti-mulai">
                    <div class="form-group mb-2">
                        <label class="small mb-1">Tambah foto bukti <span class="text-muted">(JPG/PNG/WEBP, maks. 5 foto, 8 MB per foto)</span></label>
                        <div id="bukti-tempel" tabindex="0" class="border rounded text-center text-muted small p-3 mb-2" style="border-style:dashed !important;border-width:2px !important;cursor:text;outline:none;">
                            <i class="fas fa-paste mr-1"></i> Tempel screenshot di sini (<kbd>Cmd</kbd>/<kbd>Ctrl</kbd>+<kbd>V</kbd>) atau seret foto ke kotak ini
                        </div>
                        <div id="bukti-pratinjau" class="d-flex flex-wrap"></div>
                        <input type="file" name="foto[]" id="bukti-foto" class="form-control-file" accept="image/jpeg,image/png,image/webp" multiple required>
                        <div id="bukti-galat" class="text-danger small mt-1"></div>
                    </div>
                    <div class="form-group mb-2">
                        <label class="small mb-1">Catatan <span class="text-muted">(opsional, mis. alasan atau penjelasan driver)</span></label>
                        <textarea name="catatan" class="form-control form-control-sm" rows="2" maxlength="500"></textarea>
                    </div>
                    <div class="small text-muted mb-2">Begitu ada foto, jam kerja untuk kejadian ini dipotong. Hapus semua foto untuk membatalkan potongan.</div>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-upload mr-1"></i> Unggah &amp; potong jam kerja</button>
                </form>
            </div>
        </div>
    </div>
</div>

<form id="form-abaikan" action="{{ route('gps-trip.henti-abaikan.simpan') }}" method="POST" class="d-none">
    @csrf
    <input type="hidden" name="nopol">
    <input type="hidden" name="mulai">
    <input type="hidden" name="alasan">
</form>

<div class="modal fade" id="modalEdit" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <form id="form-edit" method="POST" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title">Edit Trip <span id="edit-nopol" class="text-primary"></span></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Waktu mulai</label>
                        <input type="datetime-local" step="1" name="waktu_mulai" id="edit-mulai" class="form-control" required>
                    </div>
                    <div class="form-group col-md-6">
                        <label>Waktu selesai</label>
                        <input type="datetime-local" step="1" name="waktu_selesai" id="edit-selesai" class="form-control">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Geofence awal</label>
                        <input type="text" name="geofence_mulai" id="edit-geo-mulai" class="form-control" maxlength="255">
                    </div>
                    <div class="form-group col-md-6">
                        <label>Geofence akhir</label>
                        <input type="text" name="geofence_selesai" id="edit-geo-selesai" class="form-control" maxlength="255">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Driver</label>
                        <select name="operator_gtm_id" id="edit-operator" class="form-control">
                            <option value="">— belum ditentukan —</option>
                            @foreach ($operators as $op)
                                <option value="{{ $op->id }}">{{ $op->nama }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-6 d-flex align-items-end">
                        <div class="custom-control custom-checkbox mb-2">
                            <input type="checkbox" class="custom-control-input" id="edit-dihitung" name="dihitung" value="1">
                            <label class="custom-control-label" for="edit-dihitung">Hitung sebagai trip</label>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label>Catatan</label>
                    <textarea name="catatan" id="edit-catatan" rows="2" class="form-control" maxlength="1000"></textarea>
                </div>

                <h6 class="mt-3">Detail perjalanan dari GPS</h6>
                <div class="table-responsive" style="max-height: 220px; overflow:auto;">
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="thead-light">
                            <tr><th>Mulai</th><th>Selesai</th><th>Dari</th><th>Ke</th><th class="text-right">km</th></tr>
                        </thead>
                        <tbody id="edit-segmen"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var urlAksi = @json(route('gps-trip.aksi'));
    var urlUpdate = @json(route('gps-trip.update', ':id'));
    var csrf = document.querySelector('meta[name="csrf-token"]').content;

    // --- Kartu per kendaraan: klik judul untuk buka/tutup, ingat yang terbuka (sessionStorage)
    var kartuKend = document.querySelectorAll('.card-kendaraan');
    var multiKend = kartuKend.length > 1;
    var kunciSimpan = 'gps-trip-terbuka';
    function simpanTerbuka() {
        if (!multiKend) { return; }
        try {
            var buka = [];
            kartuKend.forEach(function (k) { if (!k.classList.contains('collapsed-card')) { buka.push(k.dataset.nopol); } });
            sessionStorage.setItem(kunciSimpan, JSON.stringify(buka));
        } catch (e) {}
    }
    function aturKartu(k, buka) {
        k.classList.toggle('collapsed-card', !buka);
        var ikon = k.querySelector('[data-card-widget="collapse"] i');
        if (ikon) { ikon.className = 'fas ' + (buka ? 'fa-minus' : 'fa-plus'); }
        var badan = k.querySelector('.card-body');
        if (badan) { badan.style.display = buka ? '' : 'none'; }
    }
    if (multiKend) {
        try {
            var tersimpan = JSON.parse(sessionStorage.getItem(kunciSimpan) || 'null');
            if (Array.isArray(tersimpan)) {
                kartuKend.forEach(function (k) { aturKartu(k, tersimpan.indexOf(k.dataset.nopol) !== -1); });
            }
        } catch (e) {}
    }
    kartuKend.forEach(function (k) {
        var judul = k.querySelector('.card-header');
        if (judul) {
            judul.addEventListener('click', function (e) {
                if (e.target.closest('a, button, input, select, label')) { return; }
                aturKartu(k, k.classList.contains('collapsed-card'));
                simpanTerbuka();
            });
        }
        // Tombol +/- ditangani di sini (bukan oleh AdminLTE) supaya status buka/tutup konsisten dan bisa diingat
        var tombol = k.querySelector('[data-card-widget="collapse"]');
        if (tombol) {
            tombol.addEventListener('click', function (e) {
                e.stopPropagation();
                aturKartu(k, k.classList.contains('collapsed-card'));
                simpanTerbuka();
            });
        }
    });
    var bukaSemua = document.getElementById('buka-semua');
    var tutupSemua = document.getElementById('tutup-semua');
    if (bukaSemua) { bukaSemua.addEventListener('click', function () { kartuKend.forEach(function (k) { aturKartu(k, true); }); simpanTerbuka(); }); }
    if (tutupSemua) { tutupSemua.addEventListener('click', function () { kartuKend.forEach(function (k) { aturKartu(k, false); }); simpanTerbuka(); }); }

    // --- Pilih trip & penghitung
    var jumlahEl = document.getElementById('jumlah-terpilih');
    function hitungTerpilih() {
        jumlahEl.textContent = document.querySelectorAll('.js-pilih-trip:checked').length;
    }
    document.querySelectorAll('.js-pilih-trip').forEach(function (cb) { cb.addEventListener('change', hitungTerpilih); });
    document.querySelectorAll('.js-pilih-kendaraan').forEach(function (cb) {
        cb.addEventListener('change', function () {
            cb.closest('table').querySelectorAll('.js-pilih-trip').forEach(function (x) { x.checked = cb.checked; });
            hitungTerpilih();
        });
    });

    var formSemua = document.getElementById('form-validasi-semua');
    if (formSemua) {
        // Driver yang baru diisi lewat pilihan di baris ikut divalidasi: syarat diperiksa ulang di server
        formSemua.addEventListener('submit', function (e) {
            if (!confirm('Validasi semua trip yang siap? Saat halaman ini dibuka ada ' + formSemua.dataset.siap + ' trip.\n\nTrip langsung masuk data lembur driver. Pastikan drivernya sudah benar.')) {
                e.preventDefault();
                e.stopImmediatePropagation();
            }
        });
    }

    var formAksi = document.getElementById('form-aksi');
    if (formAksi) {
        var aksiNilai = document.getElementById('aksi-nilai');
        // Klik tombol terjadi sebelum submit: catat aksinya di input hidden
        formAksi.querySelectorAll('button[data-aksi]').forEach(function (btn) {
            btn.addEventListener('click', function () { aksiNilai.value = btn.dataset.aksi; });
        });

        formAksi.addEventListener('submit', function (e) {
            var aksi = aksiNilai.value;
            var n = document.querySelectorAll('.js-pilih-trip:checked').length;
            // stopImmediatePropagation: batalkan juga handler global responsive.js yang akan
            // mengubah tombol jadi "Memproses..." walau submit dibatalkan
            if (!aksi) {
                e.preventDefault();
                e.stopImmediatePropagation();
                return;
            }
            if (n === 0) {
                e.preventDefault();
                e.stopImmediatePropagation();
                alert('Pilih minimal satu trip terlebih dahulu.');
                return;
            }
            if (aksi === 'hapus' && !confirm('Hapus ' + n + ' trip terpilih? Trip yang dihapus tidak akan dibuat lagi saat sinkron Cartrack berikutnya.')) {
                e.preventDefault();
                e.stopImmediatePropagation();
            }
        });
    }

    // --- Bukti foto berhenti lama: tempel (paste) / seret / pilih file
    var inputFoto = document.getElementById('bukti-foto');
    var zonaTempel = document.getElementById('bukti-tempel');
    var MAKS_FOTO = 5, MAKS_BYTE = 8 * 1024 * 1024, TIPE_OK = ['image/jpeg', 'image/png', 'image/webp'];
    function tampilkanPratinjau() {
        var wadah = document.getElementById('bukti-pratinjau');
        wadah.innerHTML = '';
        Array.prototype.forEach.call(inputFoto.files, function (f, i) {
            var kotak = document.createElement('div');
            kotak.className = 'position-relative mr-2 mb-2';
            var img = document.createElement('img');
            img.src = URL.createObjectURL(f);
            img.style.cssText = 'width:96px;height:72px;object-fit:cover;border-radius:4px;border:1px solid #dee2e6;';
            img.onload = function () { URL.revokeObjectURL(img.src); };
            var x = document.createElement('button');
            x.type = 'button'; x.className = 'btn btn-danger btn-xs position-absolute'; x.style.cssText = 'top:2px;right:2px;padding:0 5px;line-height:1.3;';
            x.title = 'Batal pilih foto ini'; x.innerHTML = '&times;';
            x.addEventListener('click', function () {
                var dt = new DataTransfer();
                Array.prototype.forEach.call(inputFoto.files, function (g, j) { if (j !== i) dt.items.add(g); });
                inputFoto.files = dt.files;
                tampilkanPratinjau();
            });
            kotak.appendChild(img); kotak.appendChild(x);
            wadah.appendChild(kotak);
        });
    }
    function tambahFoto(daftar) {
        var galat = document.getElementById('bukti-galat');
        galat.textContent = '';
        var dt = new DataTransfer();
        Array.prototype.forEach.call(inputFoto.files, function (f) { dt.items.add(f); });
        var pesan = [];
        Array.prototype.forEach.call(daftar, function (f, i) {
            if (TIPE_OK.indexOf(f.type) === -1) { pesan.push('Hanya JPG/PNG/WEBP.'); return; }
            if (f.size > MAKS_BYTE) { pesan.push('Foto lebih dari 8 MB dilewati.'); return; }
            if (dt.files.length >= MAKS_FOTO) { pesan.push('Maksimal ' + MAKS_FOTO + ' foto.'); return; }
            if (!f.name || f.name === 'image.png') {
                var cap = new Date().toISOString().slice(0, 19).replace(/[:T]/g, '-');
                f = new File([f], 'screenshot-' + cap + '-' + (dt.files.length + 1) + '.' + f.type.split('/')[1], { type: f.type });
            }
            dt.items.add(f);
        });
        inputFoto.files = dt.files;
        galat.textContent = pesan.filter(function (v, i, a) { return a.indexOf(v) === i; }).join(' ');
        tampilkanPratinjau();
    }
    inputFoto.addEventListener('change', tampilkanPratinjau);
    document.addEventListener('paste', function (e) {
        if (!$('#modalBukti').hasClass('show')) return;
        var items = (e.clipboardData || {}).files || [];
        if (!items.length) return;
        e.preventDefault();
        tambahFoto(items);
    });
    ['dragenter', 'dragover'].forEach(function (ev) {
        zonaTempel.addEventListener(ev, function (e) { e.preventDefault(); zonaTempel.classList.add('bg-light', 'border-primary'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
        zonaTempel.addEventListener(ev, function () { zonaTempel.classList.remove('bg-light', 'border-primary'); });
    });
    zonaTempel.addEventListener('drop', function (e) { e.preventDefault(); tambahFoto(e.dataTransfer.files); });
    $('#modalBukti').on('shown.bs.modal', function () { zonaTempel.focus(); });

    // --- Berhenti lama: tandai tetap dihitung
    document.querySelectorAll('.js-abaikan').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var alasan = prompt('Tandai ' + btn.dataset.judul + ' sebagai TETAP DIHITUNG (jam kerja tidak dipotong)?\n\nAlasan (opsional), mis. "geofence customer X belum akurat":', '');
            if (alasan === null) return;
            var f = document.getElementById('form-abaikan');
            f.elements.nopol.value = btn.dataset.nopol;
            f.elements.mulai.value = btn.dataset.mulai;
            f.elements.alasan.value = alasan.trim();
            f.submit();
        });
    });

    // --- Bukti foto berhenti lama
    document.querySelectorAll('.js-bukti').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var d = btn.dataset;
            var foto = [];
            try { foto = JSON.parse(d.foto) || []; } catch (e) {}
            document.getElementById('bukti-judul').textContent = d.judul;
            document.getElementById('bukti-lokasi').textContent = d.lokasi ? 'Berhenti di ' + d.lokasi : '';
            document.getElementById('bukti-nopol').value = d.nopol;
            document.getElementById('bukti-mulai').value = d.mulai;
            document.getElementById('bukti-foto').value = '';
            document.getElementById('bukti-galat').textContent = '';
            tampilkanPratinjau();
            var daftar = document.getElementById('bukti-daftar');
            daftar.innerHTML = '';
            foto.forEach(function (f) {
                var kartu = document.createElement('div');
                kartu.className = 'd-flex align-items-start border rounded p-2 mb-2';
                var a = document.createElement('a');
                a.href = f.url; a.target = '_blank'; a.rel = 'noopener';
                var img = document.createElement('img');
                img.src = f.url; img.style.cssText = 'width:96px;height:72px;object-fit:cover;border-radius:4px;';
                a.appendChild(img);
                var info = document.createElement('div');
                info.className = 'ml-2 small flex-grow-1';
                info.textContent = (f.oleh || '—') + ' · ' + (f.waktu || '') + (f.catatan ? ' — ' + f.catatan : '');
                var form = document.createElement('form');
                form.method = 'POST'; form.action = f.hapus;
                form.innerHTML = '<input type="hidden" name="_token" value="' + csrf + '"><input type="hidden" name="_method" value="DELETE">'
                    + '<button type="submit" class="btn btn-outline-danger btn-xs" title="Hapus foto"><i class="fas fa-trash"></i></button>';
                form.addEventListener('submit', function (e) {
                    if (!confirm('Hapus foto ini?' + (foto.length === 1 ? ' Ini foto terakhir: jam kerja untuk kejadian ini tidak lagi dipotong.' : ''))) { e.preventDefault(); e.stopImmediatePropagation(); }
                });
                kartu.appendChild(a); kartu.appendChild(info); kartu.appendChild(form);
                daftar.appendChild(kartu);
            });
            $('#modalBukti').modal('show');
        });
    });

    // --- Panel noise
    var formNoise = document.getElementById('form-noise');
    if (formNoise) {
        var cekNoise = formNoise.querySelectorAll('.js-noise-hapus');
        var jumlahNoiseEl = document.getElementById('jumlah-noise-hapus');
        var semuaNoise = document.getElementById('noise-pilih-semua');
        function hitungNoise() {
            var n = formNoise.querySelectorAll('.js-noise-hapus:checked').length;
            jumlahNoiseEl.textContent = n;
            semuaNoise.checked = n === cekNoise.length;
        }
        cekNoise.forEach(function (cb) { cb.addEventListener('change', hitungNoise); });
        semuaNoise.addEventListener('change', function () {
            cekNoise.forEach(function (cb) { cb.checked = semuaNoise.checked; });
            hitungNoise();
        });
        formNoise.addEventListener('submit', function (e) {
            var hapus = formNoise.querySelectorAll('.js-noise-hapus:checked').length;
            var sisa = cekNoise.length - hapus;
            var pesan = hapus === 0
                ? 'Tidak ada yang dicentang. Semua ' + sisa + ' trip noise akan DIPERTAHANKAN sebagai trip biasa dan tidak ditanyakan lagi. Lanjutkan?'
                : 'Hapus ' + hapus + ' trip noise' + (sisa ? ' dan pertahankan ' + sisa + ' lainnya sebagai trip biasa' : '') + '?';
            if (!confirm(pesan)) { e.preventDefault(); e.stopImmediatePropagation(); }
        });
    }

    // --- Ubah driver langsung dari baris (simpan otomatis)
    document.querySelectorAll('.driver-select').forEach(function (sel) {
        sel.addEventListener('change', function () {
            var body = new FormData();
            body.append('ids[]', sel.dataset.id);
            body.append('aksi', 'driver');
            body.append('operator_gtm_id', sel.value);
            sel.classList.remove('tersimpan', 'gagal');
            fetch(urlAksi, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                body: body
            }).then(function (r) {
                if (!r.ok) { throw new Error(r.status); }
                sel.classList.add('tersimpan');
                sel.classList.toggle('kosong', sel.value === '');
                setTimeout(function () { sel.classList.remove('tersimpan'); }, 1200);
            }).catch(function () {
                sel.classList.add('gagal');
                alert('Driver gagal disimpan. Muat ulang halaman lalu coba lagi.');
            });
        });
    });

    // --- Modal edit
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); }
    document.querySelectorAll('.js-edit').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var d = btn.dataset;
            document.getElementById('form-edit').action = urlUpdate.replace(':id', d.id);
            document.getElementById('edit-nopol').textContent = d.nopol;
            document.getElementById('edit-mulai').value = d.mulai;
            document.getElementById('edit-selesai').value = d.selesai;
            document.getElementById('edit-geo-mulai').value = d.geoMulai;
            document.getElementById('edit-geo-selesai').value = d.geoSelesai;
            document.getElementById('edit-operator').value = d.operator;
            document.getElementById('edit-dihitung').checked = d.dihitung === '1';
            document.getElementById('edit-catatan').value = d.catatan;

            var segmen = [];
            try { segmen = JSON.parse(d.segmen) || []; } catch (e) {}
            document.getElementById('edit-segmen').innerHTML = segmen.map(function (s) {
                return '<tr><td class="text-nowrap">' + esc(s.mulai.substring(5, 16)) + '</td>' +
                    '<td class="text-nowrap">' + esc(s.selesai.substring(5, 16)) + '</td>' +
                    '<td>' + esc(s.geofence_mulai || s.lokasi_mulai) + '</td>' +
                    '<td>' + esc(s.geofence_selesai || s.lokasi_selesai) + '</td>' +
                    '<td class="text-right">' + Number(s.jarak_km).toFixed(1) + '</td></tr>';
            }).join('');

            $('#modalEdit').modal('show');
        });
    });
})();
</script>
@endpush
