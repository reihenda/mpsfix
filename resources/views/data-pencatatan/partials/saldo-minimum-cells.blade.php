{{-- Kolom Sisa Saldo, Minimum Saldo, Status Saldo (daftar customer & FOB). Butuh: $akun (User), $s (statusSaldoMinimum), $bolehAturMinimum. --}}
@php $urutanStatus = ['di_bawah' => 0, 'belum_diatur' => 1, 'aman' => 2, 'tanpa_deposit' => 3][$s['status']]; @endphp
<td class="text-right text-nowrap {{ ($s['saldo'] < 0 || $s['status'] === 'di_bawah') ? 'text-danger font-weight-bold' : '' }}" data-order="{{ $s['saldo'] }}">
    {{ \App\Models\User::formatSaldo($s['saldo'], $s['satuan']) }}
    @if ($s['saldo_usd'] !== null)
        <small class="d-block text-muted">{{ $s['saldo_usd'] < 0 ? '-' : '' }}$ {{ number_format(abs($s['saldo_usd']), 2, ',', '.') }}</small>
    @endif
</td>
<td class="text-right text-nowrap" data-order="{{ $s['status'] === 'tanpa_deposit' ? -1e15 : ($s['minimum'] ?? -1e16) }}">
    @if ($s['status'] === 'tanpa_deposit')
        <span class="text-muted">Tidak ada deposit</span>
    @elseif ($s['minimum'] === null)
        <span class="text-muted">-</span>
    @else
        {{ \App\Models\User::formatSaldo($s['minimum'], $s['satuan']) }}
    @endif
    @if ($bolehAturMinimum)
        <button type="button" class="btn btn-outline-secondary btn-xs ml-1 btn-atur-minimum"
                title="Atur minimum saldo" style="padding: .05rem .4rem; font-size: .75rem;"
                data-url="{{ route('data-pencatatan.saldo-minimum', $akun->id) }}"
                data-nama="{{ $akun->name }}"
                data-satuan="{{ $s['satuan'] }}"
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
            <small class="d-block text-danger">kurang {{ \App\Models\User::formatSaldo(abs($s['selisih']), $s['satuan']) }}</small>
            @break
        @case('belum_diatur')
            <span class="badge badge-warning"><i class="fas fa-exclamation-triangle mr-1"></i>Belum diatur</span>
            @break
        @case('tanpa_deposit')
            <span class="badge badge-secondary">Tanpa deposit</span>
            @break
        @default
            <span class="badge badge-success"><i class="fas fa-check mr-1"></i>Aman</span>
    @endswitch
</td>
