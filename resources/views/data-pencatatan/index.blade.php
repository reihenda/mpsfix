@extends('layouts.app')

@section('title', 'Data Pencatatan Customers')

@section('page-title', 'Daftar Customer')

@section('content')
    <div class="row">
        <div class="col-md-12">
            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle mr-1"></i> {{ session('success') }}
                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                </div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-times-circle mr-1"></i> {{ session('error') }}
                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger">
                    @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                </div>
            @endif

            {{-- Ringkasan peringatan saldo --}}
            @if ($diBawahMinimum->count())
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle mr-1"></i>
                    <strong>{{ $diBawahMinimum->count() }} customer saldonya di bawah minimum:</strong>
                    @foreach ($diBawahMinimum as $c)
                        @php $s = $saldo[$c->id]; @endphp
                        <a href="{{ route('data-pencatatan.customer-detail', $c->id) }}" class="badge badge-light ml-1 text-danger">
                            {{ $c->name }} ({{ $s['mata_uang'] }} {{ number_format($s['saldo'], $s['mata_uang'] === '$' ? 2 : 0, ',', '.') }})
                        </a>
                    @endforeach
                </div>
            @endif
            @if ($belumDiatur->count())
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle mr-1"></i>
                    <strong>{{ $belumDiatur->count() }} customer belum diatur minimum saldonya:</strong>
                    {{ $belumDiatur->pluck('name')->implode(', ') }}.
                    @if ($bolehAturMinimum)
                        Klik tombol <strong>Atur</strong> di kolom Minimum Saldo.
                    @endif
                </div>
            @endif

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Daftar Customer</h3>
                    <div class="card-tools">
                        @php $jumlahNonaktif = $customers->where('is_active', false)->count(); @endphp
                        <button type="button" class="btn btn-light btn-sm mr-1 btn-toggle-nonaktif" data-tabel="customersTable"
                                {{ $jumlahNonaktif ? '' : 'disabled' }} title="Customer non aktif disembunyikan dari daftar">
                            <i class="fas fa-eye mr-1"></i> <span class="label-toggle">Tampilkan non aktif</span>
                            <span class="badge badge-secondary ml-1">{{ $jumlahNonaktif }}</span>
                        </button>
                        @if ($bolehAturMinimum)
                            <button type="button" class="btn btn-light btn-sm mr-1" data-toggle="modal" data-target="#modalNotifikasiSaldo"
                                    title="Email harian 09.00 WIB untuk customer di bawah minimum saldo">
                                <i class="fas fa-envelope mr-1"></i> Notifikasi Email
                                <span class="badge badge-{{ $notifAktif ? 'success' : 'secondary' }} ml-1">{{ $notifAktif ? 'Aktif' : 'Nonaktif' }}</span>
                            </button>
                        @endif
                        @if (Auth::user()->isAdmin() || Auth::user()->isSuperAdmin() || Auth::user()->isStaff())
                            <a href="{{ route('data-pencatatan.create') }}" class="btn btn-primary btn-sm">
                                <i class="fas fa-plus"></i> Tambah Data Pencatatan
                            </a>
                        @endif
                    </div>
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-bordered table-striped" id="customersTable">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama Customer</th>
                                <th class="text-right">Sisa Saldo</th>
                                <th class="text-right">Minimum Saldo</th>
                                <th>Status Saldo</th>
                                <th>Status Customer</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $no = 1; @endphp
                            @foreach ($customers as $customer)
                                @php
                                    $s = $saldo[$customer->id];
                                    $desimal = $s['mata_uang'] === '$' ? 2 : 0;
                                    $urutanStatus = ['di_bawah' => 0, 'belum_diatur' => 1, 'aman' => 2, 'tanpa_deposit' => 3, 'tidak_berlaku' => 4][$s['status']];
                                @endphp
                                <tr class="{{ !$customer->is_active ? 'baris-nonaktif' : ($s['status'] === 'di_bawah' ? 'table-danger' : '') }}"
                                    data-aktif="{{ $customer->is_active ? 1 : 0 }}">
                                    <td>{{ $no++ }}</td>
                                    <td>
                                        {{ $customer->name }}
                                        @if($customer->isMmbtu())
                                            <span class="badge badge-primary ml-1">MMBTU</span>
                                        @endif
                                    </td>
                                    <td class="text-right text-nowrap {{ ($s['saldo'] < 0 || $s['status'] === 'di_bawah') ? 'text-danger font-weight-bold' : '' }}" data-order="{{ $s['saldo'] }}">
                                        {{ $s['saldo'] < 0 ? '-' : '' }}{{ $s['mata_uang'] }} {{ number_format(abs($s['saldo']), $desimal, ',', '.') }}
                                        @if ($s['saldo_mmbtu'] !== null)
                                            <small class="d-block text-muted">{{ number_format($s['saldo_mmbtu'], 2, ',', '.') }} MMBTU</small>
                                        @endif
                                    </td>
                                    <td class="text-right text-nowrap" data-order="{{ $s['status'] === 'tidak_berlaku' ? -1e17 : ($s['status'] === 'tanpa_deposit' ? -1e15 : ($s['minimum'] ?? -1e16)) }}">
                                        @if ($s['status'] === 'tidak_berlaku')
                                            <span class="text-muted" title="Minimum saldo hanya untuk customer Rupiah">Tidak berlaku</span>
                                        @elseif ($s['status'] === 'tanpa_deposit')
                                            <span class="text-muted">Tidak ada deposit</span>
                                        @elseif ($s['minimum'] === null)
                                            <span class="text-muted">-</span>
                                        @else
                                            {{ $s['mata_uang'] }} {{ number_format($s['minimum'], $desimal, ',', '.') }}
                                        @endif
                                        @if ($bolehAturMinimum && $s['status'] !== 'tidak_berlaku')
                                            <button type="button" class="btn btn-outline-secondary btn-xs ml-1 btn-atur-minimum"
                                                    title="Atur minimum saldo" style="padding: .05rem .4rem; font-size: .75rem;"
                                                    data-url="{{ route('data-pencatatan.saldo-minimum', $customer->id) }}"
                                                    data-nama="{{ $customer->name }}"
                                                    data-minimum="{{ $s['minimum'] ?? '' }}"
                                                    data-tanpa-deposit="{{ $s['status'] === 'tanpa_deposit' ? 1 : 0 }}">
                                                <i class="fas fa-edit"></i> Atur
                                            </button>
                                        @endif
                                    </td>
                                    <td data-order="{{ $urutanStatus }}">
                                        @switch($s['status'])
                                            @case('di_bawah')
                                                <span class="badge badge-danger"><i class="fas fa-exclamation-circle mr-1"></i>Di bawah minimum</span>
                                                <small class="d-block text-danger">kurang {{ $s['mata_uang'] }} {{ number_format(abs($s['selisih']), $desimal, ',', '.') }}</small>
                                                @break
                                            @case('belum_diatur')
                                                <span class="badge badge-warning"><i class="fas fa-exclamation-triangle mr-1"></i>Belum diatur</span>
                                                @break
                                            @case('tanpa_deposit')
                                                <span class="badge badge-secondary">Tanpa deposit</span>
                                                @break
                                            @case('tidak_berlaku')
                                                <span class="badge badge-light border" title="Minimum saldo hanya untuk customer Rupiah">MMBTU · tidak dipantau</span>
                                                @break
                                            @default
                                                <span class="badge badge-success"><i class="fas fa-check mr-1"></i>Aman</span>
                                        @endswitch
                                    </td>
                                    @include('data-pencatatan.partials.status-customer-cell', ['akun' => $customer])
                                    <td>
                                        <div class="btn-group">
                                            <a href="{{ route('data-pencatatan.customer-detail', $customer->id) }}"
                                                class="btn btn-primary btn-sm">
                                                <i class="fas fa-list"></i> Lihat Data Pencatatan
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @if ($bolehAturMinimum)
        {{-- Modal pengaturan notifikasi email saldo --}}
        <div class="modal fade" id="modalNotifikasiSaldo" tabindex="-1" role="dialog" aria-labelledby="judulNotifikasiSaldo">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    <form method="POST" action="{{ route('data-pencatatan.notifikasi-saldo') }}">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title" id="judulNotifikasiSaldo"><i class="fas fa-envelope mr-2"></i>Notifikasi Email Saldo</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
                        </div>
                        <div class="modal-body">
                            <p class="text-muted small">
                                Setiap hari pukul <strong>09.00 WIB</strong>, sistem mengirim email berisi customer Rupiah yang saldonya
                                <strong>di bawah minimum</strong>. Email hanya dikirim bila ada customer yang di bawah minimum.
                            </p>
                            <div class="form-group">
                                <label for="penerimaNotif">Email penerima</label>
                                <textarea class="form-control" id="penerimaNotif" name="penerima" rows="3"
                                          placeholder="mis. keuangan@mosafaprimasinergi.co.id, direktur@mosafaprimasinergi.co.id">{{ old('penerima', $notifPenerima) }}</textarea>
                                <small class="text-muted">Pisahkan beberapa email dengan koma atau baris baru.</small>
                            </div>
                            <div class="custom-control custom-switch">
                                <input type="hidden" name="aktif" value="0">
                                <input type="checkbox" class="custom-control-input" id="aktifNotif" name="aktif" value="1" {{ old('aktif', $notifAktif) ? 'checked' : '' }}>
                                <label class="custom-control-label" for="aktifNotif">Aktifkan notifikasi harian</label>
                            </div>
                        </div>
                        <div class="modal-footer d-flex justify-content-between">
                            <button type="submit" form="formTesNotif" class="btn btn-outline-info" {{ $notifPenerima ? '' : 'disabled' }}
                                    title="{{ $notifPenerima ? 'Kirim email sekarang ke penerima yang sudah tersimpan' : 'Simpan penerima dulu' }}">
                                <i class="fas fa-paper-plane mr-1"></i> Kirim tes sekarang
                            </button>
                            <div>
                                <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Simpan</button>
                            </div>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('data-pencatatan.notifikasi-saldo.tes') }}" id="formTesNotif">@csrf</form>
                </div>
            </div>
        </div>

        {{-- Modal atur minimum saldo --}}
        <div class="modal fade" id="modalMinimumSaldo" tabindex="-1" role="dialog" aria-labelledby="judulMinimumSaldo">
            <div class="modal-dialog" role="document">
                <form method="POST" id="formMinimumSaldo" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="judulMinimumSaldo"><i class="fas fa-sliders-h mr-2"></i>Atur Minimum Saldo</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-3"><strong id="namaMinimumSaldo"></strong></p>
                        <div class="custom-control custom-radio mb-2">
                            <input type="radio" id="modeNominal" name="mode" value="nominal" class="custom-control-input" checked>
                            <label class="custom-control-label" for="modeNominal">Minimum saldo</label>
                        </div>
                        <div class="input-group mb-3 pl-4" id="grupNominal">
                            <div class="input-group-prepend"><span class="input-group-text">Rp</span></div>
                            <input type="number" step="1" min="0" name="saldo_minimum" id="inputMinimumSaldo" class="form-control" placeholder="mis. 10000000">
                        </div>
                        <div class="custom-control custom-radio">
                            <input type="radio" id="modeTanpaDeposit" name="mode" value="tanpa_deposit" class="custom-control-input">
                            <label class="custom-control-label" for="modeTanpaDeposit">Tidak ada deposit</label>
                        </div>
                        <small class="text-muted d-block pl-4">Untuk customer yang memang tidak memakai deposit sehingga saldonya minus. Tidak akan muncul peringatan.</small>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i> Simpan</button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        <!-- Daftar FOB Section -->
        <div class="col-md-12 mt-4">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Daftar FOB</h3>
                    <div class="card-tools">
                        @php $jumlahFobNonaktif = $fobs->where('is_active', false)->count(); @endphp
                        <button type="button" class="btn btn-light btn-sm mr-1 btn-toggle-nonaktif" data-tabel="fobsTable"
                                {{ $jumlahFobNonaktif ? '' : 'disabled' }} title="FOB non aktif disembunyikan dari daftar">
                            <i class="fas fa-eye mr-1"></i> <span class="label-toggle">Tampilkan non aktif</span>
                            <span class="badge badge-secondary ml-1">{{ $jumlahFobNonaktif }}</span>
                        </button>
                        @if (Auth::user()->isAdmin() || Auth::user()->isSuperAdmin() || Auth::user()->isStaff())
                            <a href="{{ route('data-pencatatan.fob.create') }}" class="btn btn-primary btn-sm">
                                <i class="fas fa-plus"></i> Tambah Data FOB
                            </a>
                        @endif
                    </div>
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-bordered table-striped" id="fobsTable">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama FOB</th>
                                <th>Email</th>
                                <th>Status Customer</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $no = 1; @endphp
                            @foreach ($fobs as $fob)
                                <tr class="{{ $fob->is_active ? '' : 'baris-nonaktif' }}" data-aktif="{{ $fob->is_active ? 1 : 0 }}">
                                    <td>{{ $no++ }}</td>
                                    <td>{{ $fob->name }}</td>
                                    <td>{{ $fob->email }}</td>
                                    @include('data-pencatatan.partials.status-customer-cell', ['akun' => $fob])
                                    <td>
                                        <div class="btn-group">
                                            <a href="{{ route('data-pencatatan.fob-detail', $fob->id) }}"
                                                class="btn btn-primary btn-sm">
                                                <i class="fas fa-list"></i> Lihat Data Pencatatan
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('js')
    <script>
        $(function() {
            $("#customersTable").DataTable({
                "responsive": true,
                "lengthChange": false,
                "autoWidth": false,
                "pageLength": 25,
                // Yang perlu perhatian di atas: di bawah minimum, lalu belum diatur
                "order": [[4, 'asc'], [2, 'asc']],
            });

            // Modal atur minimum saldo
            function aturModeMinimum() {
                var nominal = $('#modeNominal').is(':checked');
                $('#inputMinimumSaldo').prop('disabled', !nominal).prop('required', nominal);
                $('#grupNominal').css('opacity', nominal ? 1 : .5);
            }
            $('input[name="mode"]').on('change', aturModeMinimum);
            $(document).on('click', '.btn-atur-minimum', function () {
                var b = $(this);
                $('#formMinimumSaldo').attr('action', b.data('url'));
                $('#namaMinimumSaldo').text(b.data('nama'));
                $('#inputMinimumSaldo').val(b.data('minimum') !== '' ? Math.round(b.data('minimum')) : '');
                $(b.data('tanpa-deposit') == 1 ? '#modeTanpaDeposit' : '#modeNominal').prop('checked', true);
                aturModeMinimum();
                $('#modalMinimumSaldo').modal('show');
            });

            $("#fobsTable").DataTable({
                "responsive": true,
                "lengthChange": false,
                "autoWidth": false,
            });

            // ===== Customer / FOB non aktif: disembunyikan, bisa ditampilkan lewat tombol =====
            var tampilNonaktif = { customersTable: false, fobsTable: false };
            $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
                var id = settings.nTable.id;
                if (!(id in tampilNonaktif) || tampilNonaktif[id]) return true;
                var tr = settings.aoData[dataIndex].nTr;
                return !tr || tr.getAttribute('data-aktif') !== '0';
            });
            // Nomor urut mengikuti baris yang tampil
            ['customersTable', 'fobsTable'].forEach(function (id) {
                var t = $('#' + id).DataTable();
                t.on('draw.nomor', function () {
                    t.column(0, { search: 'applied', order: 'applied', page: 'applied' }).nodes().each(function (cell, i) {
                        cell.innerHTML = t.page.info().start + i + 1;
                    });
                });
                t.draw(false);
            });
            $('.btn-toggle-nonaktif').on('click', function () {
                var b = $(this), id = b.data('tabel');
                tampilNonaktif[id] = !tampilNonaktif[id];
                b.toggleClass('btn-light', !tampilNonaktif[id]).toggleClass('btn-secondary', tampilNonaktif[id]);
                b.find('.label-toggle').text(tampilNonaktif[id] ? 'Sembunyikan non aktif' : 'Tampilkan non aktif');
                b.find('i').toggleClass('fa-eye', !tampilNonaktif[id]).toggleClass('fa-eye-slash', tampilNonaktif[id]);
                $('#' + id).DataTable().draw();
            });

            // Konfirmasi ubah status
            $(document).on('submit', '.form-status-customer', function (e) {
                var f = this, aktifkan = $(f).find('input[name="is_active"]').val() === '1';
                e.preventDefault();
                Swal.fire({
                    title: aktifkan ? 'Aktifkan kembali?' : 'Nonaktifkan customer?',
                    html: '<strong>' + $('<div>').text($(f).data('nama')).html() + '</strong><br>' + (aktifkan
                        ? 'Customer akan tampil lagi di daftar.'
                        : 'Customer disembunyikan dari daftar dan peringatan saldo. Semua datanya tetap tersimpan dan bisa diaktifkan kembali.'),
                    icon: aktifkan ? 'question' : 'warning',
                    showCancelButton: true,
                    confirmButtonText: aktifkan ? 'Ya, aktifkan' : 'Ya, nonaktifkan',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: aktifkan ? '#28a745' : '#6c757d',
                }).then(function (r) { if (r.isConfirmed) f.submit(); });
            });
        });
    </script>
    <style>
        tr.baris-nonaktif td { color: #8a8f95; background-color: #f1f2f4 !important; }
        tr.baris-nonaktif td .badge-danger, tr.baris-nonaktif td .badge-warning { opacity: .6; }
    </style>
@endsection
