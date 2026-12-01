<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\GpsHentiAbaikan;
use App\Models\GpsHentiBukti;
use App\Models\GpsTrip;
use App\Models\OperatorGtmLembur;
use App\Services\GpsTrip\PeriodeLembur;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Halaman "Lembur Saya" untuk driver (role operator): data lembur per periode (26–25), trip GPS yang
 * membentuknya, dan jam kerja yang dipotong karena berhenti lama beserta foto buktinya. Hanya baca.
 */
class OperatorLemburController extends Controller
{
    public function index(Request $request)
    {
        $operator = Auth::user()->operatorGtm;
        abort_unless($operator, 403, 'Akun ini belum terhubung ke data driver. Hubungi admin.');

        $bulan = $request->query('bulan');
        if (!PeriodeLembur::valid($bulan)) {
            $bulan = PeriodeLembur::bulanUntuk(now());
        }
        [$awal, $akhir] = PeriodeLembur::rentang($bulan);

        $records = OperatorGtmLembur::where('operator_gtm_id', $operator->id)
            ->whereBetween('tanggal', [$awal->toDateString(), $akhir->toDateString()])
            ->orderBy('tanggal')
            ->get();

        $trips = GpsTrip::whereIn('operator_gtm_lembur_id', $records->pluck('id'))
            ->orderBy('waktu_mulai')
            ->get()
            ->groupBy('operator_gtm_lembur_id');

        $buktiSet = GpsHentiBukti::himpunan($awal->copy()->subDay(), $akhir->copy()->addDay());
        $abaikanSet = GpsHentiAbaikan::himpunan($awal->copy()->subDay(), $akhir->copy()->addDay());
        $fotoPerKunci = GpsHentiBukti::whereBetween('waktu_mulai', [$awal->copy()->subDay(), $akhir->copy()->addDay()])
            ->orderBy('id')
            ->get()
            ->groupBy(fn ($b) => GpsHentiBukti::kunci($b->nopol, $b->waktu_mulai->format('Y-m-d H:i:s')));

        $hari = $records->map(function (OperatorGtmLembur $r) use ($trips, $buktiSet, $abaikanSet, $fotoPerKunci) {
            $sesi = [];
            for ($i = 1; $i <= 5; $i++) {
                $masuk = $r->{"jam_masuk_sesi_{$i}"};
                $keluar = $r->{"jam_keluar_sesi_{$i}"};
                if ($masuk && $keluar) {
                    $sesi[] = [substr($masuk, 0, 5), substr($keluar, 0, 5)];
                }
            }

            $tripHari = $trips[$r->id] ?? collect();
            $potongan = [];
            foreach ($tripHari as $trip) {
                foreach ($trip->hentiDenganBukti($buktiSet, $abaikanSet) as $h) {
                    if (!$h['terbukti']) {
                        continue; // tanpa foto bukti tidak dipotong, jadi tidak ditampilkan ke driver
                    }
                    $potongan[] = $h + [
                        'nopol' => $trip->nopol,
                        'foto' => ($fotoPerKunci[$h['kunci']] ?? collect())->map(fn ($b) => [
                            'url' => route('operator.lembur.foto', $b->id),
                            'catatan' => $b->catatan,
                        ])->values()->all(),
                    ];
                }
            }

            return [
                'record' => $r,
                'tanggal' => Carbon::parse($r->tanggal),
                'sesi' => $sesi,
                'trips' => $tripHari,
                'potongan' => $potongan,
                'dari_gps' => (bool) $r->sumber_gps || $tripHari->isNotEmpty(),
            ];
        });

        $total = [
            'hari' => $records->count(),
            'jam_kerja' => (int) $records->sum('total_jam_kerja'),
            'jam_lembur' => (int) $records->sum('total_jam_lembur'),
            'upah_lembur' => (float) $records->sum('upah_lembur'),
            'potongan_detik' => (int) $hari->sum(fn ($h) => array_sum(array_column($h['potongan'], 'durasi'))),
            'potongan_kali' => (int) $hari->sum(fn ($h) => count($h['potongan'])),
        ];

        // Pilihan periode: 12 periode terakhir
        $pilihanBulan = [];
        $b = Carbon::createFromFormat('!Y-m', PeriodeLembur::bulanUntuk(now()));
        for ($i = 0; $i < 12; $i++) {
            $kode = $b->format('Y-m');
            $pilihanBulan[$kode] = PeriodeLembur::label($kode);
            $b->subMonthNoOverflow();
        }

        return view('operator.lembur', [
            'operator' => $operator,
            'bulan' => $bulan,
            'periodeLabel' => PeriodeLembur::label($bulan),
            'pilihanBulan' => $pilihanBulan,
            'hari' => $hari,
            'total' => $total,
        ]);
    }

    /**
     * Foto bukti berhenti lama, hanya untuk kejadian di trip milik driver yang sedang login.
     */
    public function foto(GpsHentiBukti $bukti)
    {
        $operator = Auth::user()->operatorGtm;
        abort_unless($operator, 403);

        $milikSendiri = GpsTrip::where('operator_gtm_id', $operator->id)
            ->where('nopol', $bukti->nopol)
            ->where('waktu_mulai', '<=', $bukti->waktu_mulai)
            ->where('waktu_selesai', '>=', $bukti->waktu_mulai)
            ->exists();
        abort_unless($milikSendiri, 403);
        abort_unless(Storage::disk(GpsHentiBukti::DISK)->exists($bukti->path), 404);

        return Storage::disk(GpsHentiBukti::DISK)->response($bukti->path);
    }
}
