{{-- Modal Riwayat Harga & Koreksi Meter. Butuh: $customer (User), $isMmbtu (bool). Dipakai halaman internal & dashboard customer. --}}
    <div class="modal fade" id="pricingHistoryModal" tabindex="-1" role="dialog"
        aria-labelledby="pricingHistoryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title" id="pricingHistoryModalLabel">
                        <i class="fas fa-history mr-2"></i>Riwayat Harga & Koreksi Meter
                    </h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                    <table class="table table-bordered table-striped" id="pricingHistoryTable">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Tipe</th>
                                <th>Periode</th>
                                @if($isMmbtu)
                                <th>Harga/MMBTU (USD)</th>
                                <th>Pembagi SM3→MMBTU</th>
                                @else
                                <th>Harga per m³</th>
                                @endif
                                <th>Tekanan (Bar)</th>
                                <th>Suhu (°C)</th>
                                <th>Koreksi Meter</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                // Ensure pricing_history is an array before looping
                                $pricingHistory = $customer->pricing_history;
                                if (is_string($pricingHistory)) {
                                    $pricingHistory = json_decode($pricingHistory, true) ?? [];
                                }
                                // If it's still not an array (could be null), make it an empty array
                                if (!is_array($pricingHistory)) {
                                    $pricingHistory = [];
                                }

                                // Urutkan dari yang paling recent ke yang paling lama
                                usort($pricingHistory, function($a, $b) {
                                    // Untuk periode khusus, gunakan start_date
                                    // Untuk bulanan, gunakan date atau year_month
                                    $dateA = null;
                                    $dateB = null;

                                    if (isset($a['type']) && $a['type'] === 'custom_period') {
                                        $dateA = $a['start_date'] ?? ($a['date'] ?? null);
                                    } else {
                                        $dateA = $a['date'] ?? ($a['year_month'] ?? null);
                                    }

                                    if (isset($b['type']) && $b['type'] === 'custom_period') {
                                        $dateB = $b['start_date'] ?? ($b['date'] ?? null);
                                    } else {
                                        $dateB = $b['date'] ?? ($b['year_month'] ?? null);
                                    }

                                    // Konversi ke timestamp untuk perbandingan
                                    $timestampA = $dateA ? strtotime($dateA) : 0;
                                    $timestampB = $dateB ? strtotime($dateB) : 0;

                                    // Descending (terbaru dulu)
                                    return $timestampB - $timestampA;
                                });

                                $no = 1;
                            @endphp

                            @foreach ($pricingHistory as $pricing)
                                @php
                                    if ($isMmbtu && ($pricing['type'] ?? null) === 'custom_period' && !empty($pricing['start_date'])) {
                                        $pricing = $customer->lengkapiPeriodeKhususMmbtu($pricing, \Carbon\Carbon::parse($pricing['start_date'])->format('Y-m'));
                                    }
                                @endphp
                                <tr>
                                    <td>{{ $no++ }}</td>
                                    <td>
                                        @if (isset($pricing['type']) && $pricing['type'] === 'custom_period')
                                            <span class="badge badge-info">Periode Khusus</span>
                                        @else
                                            <span class="badge badge-primary">Bulanan</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if (isset($pricing['type']) && $pricing['type'] === 'custom_period')
                                            @if (isset($pricing['start_date']) && isset($pricing['end_date']))
                                                {{ \Carbon\Carbon::parse($pricing['start_date'])->format('d M Y') }} -
                                                {{ \Carbon\Carbon::parse($pricing['end_date'])->format('d M Y') }}
                                            @else
                                                Periode khusus tidak tersedia
                                            @endif
                                        @else
                                            @if (isset($pricing['date']))
                                                {{ \Carbon\Carbon::parse($pricing['date'])->format('F Y') }}
                                            @else
                                                Periode tidak tersedia
                                            @endif
                                        @endif
                                    </td>
                                    @if($isMmbtu)
                                    <td>$ {{ number_format($pricing['harga_per_mmbtu_usd'] ?? 0, 2) }}</td>
                                    <td>{{ number_format($pricing['pembagi_sm3_ke_mmbtu'] ?? $pricing['pembaji_sm3_ke_mmbtu'] ?? 1, 2) }}</td>
                                    @else
                                    <td>Rp {{ number_format($pricing['harga_per_meter_kubik'] ?? 0, 2) }}</td>
                                    @endif
                                    <td>{{ number_format($pricing['tekanan_keluar'] ?? 0, 2) }} Bar</td>
                                    <td>{{ number_format($pricing['suhu'] ?? 0, 2) }} °C</td>
                                    <td>{{ number_format($pricing['koreksi_meter'] ?? 1, 8) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
