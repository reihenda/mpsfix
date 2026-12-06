{{-- Kolom "Status Customer" di daftar Pencatatan Data Customer / FOB. Butuh: $akun (User), $bolehUbahStatus (bool). --}}
<td data-order="{{ $akun->is_active ? 0 : 1 }}" class="text-nowrap">
    @if ($akun->is_active)
        <span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i>Aktif</span>
    @else
        <span class="badge badge-secondary"><i class="fas fa-pause-circle mr-1"></i>Non Aktif</span>
    @endif
    @if ($bolehUbahStatus)
        <form method="POST" action="{{ route('data-pencatatan.status-customer', $akun->id) }}"
              class="d-inline form-status-customer" data-nama="{{ $akun->name }}">
            @csrf
            <input type="hidden" name="is_active" value="{{ $akun->is_active ? 0 : 1 }}">
            <button type="submit" class="btn btn-xs ml-1 {{ $akun->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}"
                    style="padding: .05rem .4rem; font-size: .75rem;"
                    title="{{ $akun->is_active ? 'Nonaktifkan (sembunyikan dari daftar, data tetap tersimpan)' : 'Aktifkan kembali' }}">
                <i class="fas {{ $akun->is_active ? 'fa-toggle-off' : 'fa-toggle-on' }}"></i>
                {{ $akun->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
            </button>
        </form>
    @endif
</td>
