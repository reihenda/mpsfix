<?php

use App\Services\GpsTrip\GpsTripBuilder;

function segmenNoiseUji(string $dari, string $ke, float $km, string $mulai = '2026-11-28 22:30:45', string $selesai = '2026-11-28 23:10:32'): array
{
    return ['mulai' => $mulai, 'selesai' => $selesai, 'geofence_mulai' => $dari, 'geofence_selesai' => $ke,
        'lokasi_mulai' => '', 'lokasi_selesai' => '', 'driver' => '', 'jarak_km' => $km];
}

function dihitungNoiseUji(array $segmen): array
{
    return array_column((new GpsTripBuilder())->bangun($segmen, fn ($n) => str_starts_with($n, 'PT')), 'dihitung');
}

it('tidak menghitung trip yang berputar lalu kembali ke tempat yang sama di bawah 10 km', function () {
    expect(dihitungNoiseUji([segmenNoiseUji('PT NOMI', 'PT NOMI', 6.1)]))->toBe([false])
        ->and(dihitungNoiseUji([segmenNoiseUji('PT NOMI', 'PT NOMI', 10.0)]))->toBe([true]);
});

it('tetap menghitung trip antar customer dan trip pulang-pergi lewat SPBG', function () {
    expect(dihitungNoiseUji([segmenNoiseUji('PT NOMI', 'PT CRF', 6.1)]))->toBe([true])
        ->and(dihitungNoiseUji([segmenNoiseUji('PT NOMI', 'PT CRF', 0.5)]))->toBe([false])
        ->and(dihitungNoiseUji([
            segmenNoiseUji('PT NOMI', 'SPBG BITUNG', 3.0, '2026-11-28 08:00:00', '2026-11-28 08:20:00'),
            segmenNoiseUji('SPBG BITUNG', 'PT NOMI', 3.0, '2026-11-28 09:00:00', '2026-11-28 09:20:00'),
        ]))->toBe([true]);
});
