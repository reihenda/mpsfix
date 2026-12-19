<?php

namespace App\Http\Controllers;

use App\Models\DataPencatatan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class DataPencatatanController extends Controller
{
    // Helper function to ensure data is always an array
    private function ensureArray($data)
    {
        if (is_string($data)) {
            return json_decode($data, true) ?? [];
        }

        if (is_array($data)) {
            return $data;
        }

        return [];
    }
    // Menampilkan data pencatatan untuk customer yang sedang login
    public function indexCustomer(Request $request)
    {
        // Dapatkan user yang sedang login (customer)
        $customer = Auth::user();

        // Get filter parameters
        $bulan = $request->input('bulan');
        $tahun = $request->input('tahun');

        // Default to current month and year if not specified
        if (!$bulan) {
            $bulan = date('m');
        }
        if (!$tahun) {
            $tahun = date('Y');
        }

        // Format filter untuk query
        $yearMonth = $tahun . '-' . str_pad($bulan, 2, '0', STR_PAD_LEFT);

        // Base query
        $query = $customer->dataPencatatan();

        // Ambil semua data dulu
        $dataPencatatan = $query->get();

        // Filter data berdasarkan bulan dan tahun dari pembacaan awal
        $dataPencatatan = $dataPencatatan->filter(function ($item) use ($yearMonth) {
            $dataInput = $this->ensureArray($item->data_input);

            // Jika data input kosong atau tidak ada waktu awal, skip
            if (empty($dataInput) || empty($dataInput['pembacaan_awal']['waktu'])) {
                return false;
            }

            // Convert the timestamp to year-month format for comparison
            $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu'])->format('Y-m');

            // Filter by year-month
            return $waktuAwal === $yearMonth;
        });

        // Urutkan data berdasarkan tanggal pembacaan awal
        $dataPencatatan = $dataPencatatan->sortBy(function ($item) {
            $dataInput = $this->ensureArray($item->data_input);
            return isset($dataInput['pembacaan_awal']['waktu']) ?
                Carbon::parse($dataInput['pembacaan_awal']['waktu'])->timestamp : 0;
        });

        // Calculate total volume SM3 for all time
        $totalVolumeSm3 = $customer->getTotalVolumeSm3();

        // Calculate total volume SM3 for filtered period
        $filteredVolumeSm3 = 0;
        foreach ($dataPencatatan as $item) {
            $dataInput = $this->ensureArray($item->data_input);
            $volumeFlowMeter = floatval($dataInput['volume_flow_meter'] ?? 0);
            
            // Ambil pricing yang sesuai untuk periode item ini
            if (!empty($dataInput['pembacaan_awal']['waktu'])) {
                $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu']);
                $waktuAwalYearMonth = $waktuAwal->format('Y-m');
                $pricingInfo = $customer->getPricingForYearMonth($waktuAwalYearMonth, $waktuAwal);
                $koreksiMeter = floatval($pricingInfo['koreksi_meter'] ?? $customer->koreksi_meter);
            } else {
                $koreksiMeter = floatval($customer->koreksi_meter);
            }
            
            $volumeSm3 = $volumeFlowMeter * $koreksiMeter;
            $filteredVolumeSm3 += $volumeSm3;
        }

        // Calculate total purchases for the filtered period
        $filteredTotalPurchases = 0;
        foreach ($dataPencatatan as $item) {
            $dataInput = $this->ensureArray($item->data_input);
            $volumeFlowMeter = floatval($dataInput['volume_flow_meter'] ?? 0);
            
            // Ambil pricing yang sesuai untuk periode item ini
            if (!empty($dataInput['pembacaan_awal']['waktu'])) {
                $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu']);
                $waktuAwalYearMonth = $waktuAwal->format('Y-m');
                $pricingInfo = $customer->getPricingForYearMonth($waktuAwalYearMonth, $waktuAwal);
                $koreksiMeter = floatval($pricingInfo['koreksi_meter'] ?? $customer->koreksi_meter);
                $hargaPerM3 = floatval($pricingInfo['harga_per_meter_kubik'] ?? $customer->harga_per_meter_kubik);
            } else {
                $koreksiMeter = floatval($customer->koreksi_meter);
                $hargaPerM3 = floatval($customer->harga_per_meter_kubik);
            }
            
            $volumeSm3 = $volumeFlowMeter * $koreksiMeter;
            $filteredTotalPurchases += $volumeSm3 * $hargaPerM3;
        }

        // Hitung berapa data yang belum lunas
        $belumLunas = $customer->dataPencatatan()->where('status_pembayaran', 'belum_lunas')->count();

        // Get pricing info for selected month
        $pricingInfo = $customer->getPricingForYearMonth($yearMonth);

        // Calculate total deposits for the filtered period
        $filteredTotalDeposits = 0;
        $depositHistory = is_string($customer->deposit_history)
            ? json_decode($customer->deposit_history, true)
            : ($customer->deposit_history ?? []);

        foreach ($depositHistory as $deposit) {
            if (isset($deposit['date'])) {
                $depositDate = Carbon::parse($deposit['date']);
                if ($depositDate->format('Y-m') === $yearMonth) {
                    $amount = floatval($deposit['amount'] ?? 0);
                    $keterangan = $deposit['keterangan'] ?? 'penambahan';
                    
                    if ($keterangan === 'pengurangan') {
                        $filteredTotalDeposits -= abs($amount);
                    } else {
                        $filteredTotalDeposits += $amount;
                    }
                }
            }
        }

        // Calculate realtime balances (simplified version for customer dashboard)
        $prevDate = Carbon::createFromDate($tahun, $bulan, 1)->subMonth();
        $prevYearMonth = $prevDate->format('Y-m');
        
        // Get previous month balance
        $realTimePrevMonthBalance = 0;
        foreach ($depositHistory as $deposit) {
            if (isset($deposit['date'])) {
                $depositDate = Carbon::parse($deposit['date']);
                if ($depositDate->format('Y-m') <= $prevYearMonth) {
                    $amount = floatval($deposit['amount'] ?? 0);
                    $keterangan = $deposit['keterangan'] ?? 'penambahan';
                    
                    if ($keterangan === 'pengurangan') {
                        $realTimePrevMonthBalance -= abs($amount);
                    } else {
                        $realTimePrevMonthBalance += $amount;
                    }
                }
            }
        }

        // Subtract all purchases up to previous month
        $allDataPencatatan = $customer->dataPencatatan()->get();
        foreach ($allDataPencatatan as $purchaseItem) {
            $itemDataInput = is_string($purchaseItem->data_input)
                ? json_decode($purchaseItem->data_input, true)
                : ($purchaseItem->data_input ?? []);
                
            if (empty($itemDataInput) || empty($itemDataInput['pembacaan_awal']['waktu'])) {
                continue;
            }

            $itemWaktuAwal = Carbon::parse($itemDataInput['pembacaan_awal']['waktu']);
            
            if ($itemWaktuAwal->format('Y-m') <= $prevYearMonth) {
                $volumeFlowMeter = floatval($itemDataInput['volume_flow_meter'] ?? 0);
                $itemYearMonth = $itemWaktuAwal->format('Y-m');
                $itemPricingInfo = $customer->getPricingForYearMonth($itemYearMonth, $itemWaktuAwal);
                $itemKoreksiMeter = floatval($itemPricingInfo['koreksi_meter'] ?? $customer->koreksi_meter);
                $itemHargaPerM3 = floatval($itemPricingInfo['harga_per_meter_kubik'] ?? $customer->harga_per_meter_kubik);
                $itemVolumeSm3 = $volumeFlowMeter * $itemKoreksiMeter;
                $itemHarga = $itemVolumeSm3 * $itemHargaPerM3;

                $realTimePrevMonthBalance -= $itemHarga;
            }
        }

        // Calculate current month balance
        $realTimeCurrentMonthBalance = $realTimePrevMonthBalance + $filteredTotalDeposits - $filteredTotalPurchases;

        return view('dashboard.customer', [
            'dataPencatatan' => $dataPencatatan,
            'selectedBulan' => $bulan,
            'selectedTahun' => $tahun,
            'totalVolumeSm3' => $totalVolumeSm3,
            'filteredVolumeSm3' => $filteredVolumeSm3,
            'filteredTotalPurchases' => $filteredTotalPurchases,
            'filteredTotalDeposits' => $filteredTotalDeposits,
            'pricingInfo' => $pricingInfo,
            'realTimePrevMonthBalance' => $realTimePrevMonthBalance,
            'realTimeCurrentMonthBalance' => $realTimeCurrentMonthBalance,
            'belumLunas' => $belumLunas,
            'totalTagihan' => $customer->dataPencatatan()->where('status_pembayaran', 'belum_lunas')->sum('harga_final')
        ]);
    }

    /**
     * Download template Excel untuk import data pencatatan
     *
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function downloadTemplateExcel()
    {
        try {
            // Buat spreadsheet baru
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();

            // Set judul sheet
            $sheet->setTitle('Template Pencatatan');

            // Header row 1
            $sheet->setCellValue('A1', 'No');
            $sheet->setCellValue('B1', 'Pembacaan Awal');
            $sheet->setCellValue('E1', 'Pembacaan Akhir');
            $sheet->mergeCells('B1:D1');
            $sheet->mergeCells('E1:G1');

            // Header row 2
            $sheet->setCellValue('A2', '');
            $sheet->setCellValue('B2', 'Tanggal');
            $sheet->setCellValue('C2', 'Jam');
            $sheet->setCellValue('D2', 'Meter');
            $sheet->setCellValue('E2', 'Tanggal');
            $sheet->setCellValue('F2', 'Jam');
            $sheet->setCellValue('G2', 'Meter');

            // Contoh data
            $sheet->setCellValue('A3', '1');
            $sheet->setCellValue('B3', '1-May-24');
            $sheet->setCellValue('C3', '7:00');
            $sheet->setCellValue('D3', '1928.20');
            $sheet->setCellValue('E3', '1-May-24');
            $sheet->setCellValue('F3', '18:00');
            $sheet->setCellValue('G3', '1928.20');

            $sheet->setCellValue('A4', '2');
            $sheet->setCellValue('B4', '2-May-24');
            $sheet->setCellValue('C4', '7:00');
            $sheet->setCellValue('D4', '1928.20');
            $sheet->setCellValue('E4', '2-May-24');
            $sheet->setCellValue('F4', '18:00');
            $sheet->setCellValue('G4', '2057.98');

            // Style untuk header
            $headerStyle = [
                'font' => [
                    'bold' => true,
                ],
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    ],
                ],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => [
                        'rgb' => 'D9EAD3',
                    ],
                ],
            ];

            // Style untuk baris data
            $dataStyle = [
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    ],
                ],
            ];

            // Style untuk header row 1
            $sheet->getStyle('A1:G1')->applyFromArray($headerStyle);

            // Style untuk header row 2
            $sheet->getStyle('A2:G2')->applyFromArray($headerStyle);

            // Style untuk contoh data
            $sheet->getStyle('A3:G4')->applyFromArray($dataStyle);

            // Set lebar kolom
            $sheet->getColumnDimension('A')->setWidth(5);
            $sheet->getColumnDimension('B')->setWidth(12);
            $sheet->getColumnDimension('C')->setWidth(8);
            $sheet->getColumnDimension('D')->setWidth(12);
            $sheet->getColumnDimension('E')->setWidth(12);
            $sheet->getColumnDimension('F')->setWidth(8);
            $sheet->getColumnDimension('G')->setWidth(12);

            // Set format angka untuk kolom meter
            $sheet->getStyle('D3:D1000')->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle('G3:G1000')->getNumberFormat()->setFormatCode('#,##0.00');

            // Tulis file ke tmp dan kirim ke browser
            $writer = new Xlsx($spreadsheet);
            $filename = 'template_data_pencatatan_' . date('Ymd') . '.xlsx';
            $temp_file = tempnam(sys_get_temp_dir(), $filename);
            $writer->save($temp_file);

            return response()->download($temp_file, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        } catch (\Exception $e) {
            Log::error('Error creating Excel template: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);

            return redirect()->back()->with('error', 'Gagal membuat template Excel: ' . $e->getMessage());
        }
    }
    // Menampilkan daftar customer dan FOB
    public function index()
    {
        // Fetch only customers (not admin or superadmin)
        $customers = User::whereIn('role', [User::ROLE_CUSTOMER, User::ROLE_MMBTU])
            ->orderBy('name')
            ->get();

        // Sisa saldo & status terhadap minimum saldo per customer
        $saldo = $customers->mapWithKeys(fn ($c) => [$c->id => $c->statusSaldoMinimum()]);
        $bolehUbahStatus = Auth::user()->isAdmin() || Auth::user()->isSuperAdmin() || Auth::user()->isStaff();
        $bolehAturMinimum = Auth::user()->isAdmin() || Auth::user()->isSuperAdmin() || Auth::user()->isKeuangan();
        $notifPenerima = implode(', ', \App\Models\PengaturanSistem::penerimaNotifSaldo());
        $notifAktif = \App\Models\PengaturanSistem::notifSaldoAktif();

        // Fetch FOB users (minimum saldo dalam Rupiah, sama seperti customer biasa)
        $fobs = User::where('role', User::ROLE_FOB)->orderBy('name')->get();
        $saldo = $saldo->union($fobs->mapWithKeys(fn ($f) => [$f->id => $f->statusSaldoMinimum()]));
        // Peringatan saldo hanya untuk customer & FOB aktif; yang non aktif disembunyikan di daftar
        $semuaAkun = $customers->concat($fobs);
        $diBawahMinimum = $semuaAkun->filter(fn ($c) => $c->is_active && $saldo[$c->id]['status'] === 'di_bawah')->values();
        $belumDiatur = $semuaAkun->filter(fn ($c) => $c->is_active && $saldo[$c->id]['status'] === 'belum_diatur')->values();
        return view('data-pencatatan.index', compact('customers', 'fobs', 'saldo', 'diBawahMinimum', 'belumDiatur', 'bolehAturMinimum', 'bolehUbahStatus', 'notifPenerima', 'notifAktif'));
    }

    /** Aktifkan / non aktifkan customer atau FOB. Hanya menandai; semua data tetap tersimpan. */
    public function ubahStatusCustomer(Request $request, User $customer)
    {
        abort_unless(Auth::user()->isAdmin() || Auth::user()->isSuperAdmin() || Auth::user()->isStaff(), 403);
        abort_unless($customer->isCustomer() || $customer->isMmbtu() || $customer->isFOB(), 404);

        $data = $request->validate(['is_active' => 'required|boolean']);
        $customer->forceFill(['is_active' => (bool) $data['is_active']])->saveQuietly();

        $pesan = $customer->is_active
            ? "{$customer->name} diaktifkan kembali."
            : "{$customer->name} dinonaktifkan dan disembunyikan dari daftar. Datanya tetap tersimpan.";

        // Kembali ke halaman asal (Pencatatan Data Customer atau Kelola User)
        return redirect()->back(fallback: route('data-pencatatan.index'))->with('success', $pesan);
    }

    /** Simpan penerima & status notifikasi email saldo di bawah minimum (09.00 WIB). */
    public function simpanNotifikasiSaldo(Request $request)
    {
        abort_unless(Auth::user()->isAdmin() || Auth::user()->isSuperAdmin() || Auth::user()->isKeuangan(), 403);

        $data = $request->validate([
            'penerima' => 'nullable|string|max:1000',
            'aktif' => 'nullable|boolean',
        ]);

        $daftar = preg_split('/[\s,;]+/', (string) ($data['penerima'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $salah = array_values(array_filter($daftar, fn ($e) => !filter_var($e, FILTER_VALIDATE_EMAIL)));
        if ($salah) {
            return back()->withErrors(['penerima' => 'Alamat email tidak valid: ' . implode(', ', $salah)])->withInput();
        }
        $aktif = (bool) ($data['aktif'] ?? false);
        if ($aktif && !$daftar) {
            return back()->withErrors(['penerima' => 'Isi minimal satu email penerima untuk mengaktifkan notifikasi.'])->withInput();
        }

        \App\Models\PengaturanSistem::simpan(\App\Models\PengaturanSistem::NOTIF_SALDO_PENERIMA, implode(',', array_unique($daftar)));
        \App\Models\PengaturanSistem::simpan(\App\Models\PengaturanSistem::NOTIF_SALDO_AKTIF, $aktif ? '1' : '0');

        return redirect()->route('data-pencatatan.index')->with('success', $aktif
            ? 'Notifikasi email aktif: dikirim setiap hari 09.00 WIB bila ada customer di bawah minimum.'
            : 'Pengaturan notifikasi email disimpan (nonaktif).');
    }

    /** Kirim email notifikasi saldo sekarang (tes) ke penerima yang tersimpan. */
    public function tesNotifikasiSaldo(\App\Services\NotifikasiSaldoService $notifikasi)
    {
        abort_unless(Auth::user()->isAdmin() || Auth::user()->isSuperAdmin() || Auth::user()->isKeuangan(), 403);

        $hasil = $notifikasi->kirim(true);
        return redirect()->route('data-pencatatan.index')->with($hasil['terkirim'] ? 'success' : 'error', $hasil['pesan']);
    }

    /**
     * Atur minimum saldo customer (atau tandai "tidak ada deposit").
     */
    public function updateSaldoMinimum(Request $request, User $customer)
    {
        abort_unless(Auth::user()->isAdmin() || Auth::user()->isSuperAdmin() || Auth::user()->isKeuangan(), 403);
        // Customer biasa & FOB: Rupiah; customer MMBTU: MMBTU
        abort_unless($customer->isCustomer() || $customer->isMmbtu() || $customer->isFOB(), 404);
        $satuan = $customer->isMmbtu() ? 'MMBTU' : 'Rp';

        $data = $request->validate([
            'mode' => 'required|in:nominal,tanpa_deposit',
            'saldo_minimum' => 'required_if:mode,nominal|nullable|min:0|max:999999999999|' . ($satuan === 'MMBTU' ? 'numeric|decimal:0,2' : 'integer'),
        ], [
            'saldo_minimum.required_if' => 'Minimum saldo harus diisi.',
            'saldo_minimum.decimal' => 'Minimum saldo MMBTU maksimal 2 angka desimal.',
            'saldo_minimum.*' => 'Minimum saldo tidak valid.',
        ]);

        if ($data['mode'] === 'tanpa_deposit') {
            $customer->forceFill(['saldo_minimum' => null, 'saldo_minimum_tanpa_deposit' => true])->saveQuietly();
            $pesan = "{$customer->name} ditandai tidak ada deposit (tanpa peringatan saldo).";
        } else {
            $customer->forceFill(['saldo_minimum' => $data['saldo_minimum'], 'saldo_minimum_tanpa_deposit' => false])->saveQuietly();
            $pesan = "Minimum saldo {$customer->name} diatur: " . User::formatSaldo((float) $data['saldo_minimum'], $satuan) . '.';
        }

        return redirect()->route('data-pencatatan.index')->with('success', $pesan);
    }

    // Menampilkan detail pencatatan untuk customer tertentu
    public function customerDetail(User $customer, Request $request)
    {
        // ===== AUTO-INITIALIZE REAL-TIME SYSTEM =====
        try {
            // Cek apakah customer sudah di-initialize untuk sistem real-time
            $monthlyBalancesCount = is_array($customer->monthly_balances) ? count($customer->monthly_balances) : 0;
            $needsInitialization = !$customer->use_realtime_calculation ||
                                 !$customer->balance_last_updated_at ||
                                 $monthlyBalancesCount === 0;

            if ($needsInitialization) {
                \Log::info('Auto-initializing real-time system for customer', [
                    'customer_id' => $customer->id,
                    'customer_name' => $customer->name,
                    'reason' => 'Page accessed without initialization'
                ]);

                // Initialize sistem real-time
                $realtimeService = app(\App\Services\RealtimeBalanceService::class);
                $initResult = $realtimeService->initializeCustomer($customer->id);

                if ($initResult) {
                    // Reload customer untuk mendapatkan data terbaru
                    $customer = User::findOrFail($customer->id);
                    
                    // Set flash message untuk memberitahu user
                    \Session::flash('info', '✅ Sistem real-time balance telah diaktifkan untuk customer ini.');
                    
                    \Log::info('Auto-initialization successful', [
                        'customer_id' => $customer->id,
                        'monthly_balances_count' => is_array($customer->monthly_balances) ? count($customer->monthly_balances) : 0,
                    ]);
                } else {
                    \Log::warning('Auto-initialization failed', [
                        'customer_id' => $customer->id,
                        'customer_name' => $customer->name
                    ]);
                }
            }
        } catch (\Exception $e) {
            \Log::error('Error during auto-initialization', [
                'customer_id' => $customer->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            // Continue with normal flow even if initialization fails
        }
        // ===== END AUTO-INITIALIZE =====

        // Get filter parameters
        $bulan = $request->input('bulan');
        $tahun = $request->input('tahun');

        // Default to current month and year if not specified
        if (!$bulan) {
            $bulan = date('m');
        }
        if (!$tahun) {
            $tahun = date('Y');
        }

        // Cek apakah perlu refresh data
        $refresh = $request->has('refresh');

        // Jika ada request refresh, rekalkulasi total_purchases dan update saldo bulanan
        if ($refresh) {
            \Log::info('Melakukan rekalkulasi data karena parameter refresh', [
                'customer_id' => $customer->id,
                'bulan' => $bulan,
                'tahun' => $tahun
            ]);
            
            // Rekalkulasi total_purchases
            $newTotal = app(UserController::class)->rekalkulasiTotalPembelian($customer);
            
            \Log::info('Hasil rekalkulasi total_purchases', [
                'customer_id' => $customer->id,
                'total_purchases' => $newTotal
            ]);
            
            // Update saldo bulanan
            $updateResult = $customer->updateMonthlyBalances();
            
            \Log::info('Hasil update bulanan', [
                'customer_id' => $customer->id,
                'success' => $updateResult
            ]);
            
            // Reload customer untuk mendapatkan data terbaru
            $customer = User::findOrFail($customer->id);
            
            // Tambahkan pesan sukses jika refresh dilakukan
            if (!$request->has('skip_flash')) {
                \Session::flash('success', 'Data berhasil diselaraskan');
            }
        }

        // Selalu refresh data jika ada perubahan harga atau deposit
        $customer->updateMonthlyBalances();

        // Format filter untuk query
        $yearMonth = $tahun . '-' . str_pad($bulan, 2, '0', STR_PAD_LEFT);

        // Pra-filter di database: hanya ambil baris bulan terpilih. Baris yang formatnya tidak
        // biasa (bukan objek JSON, waktu kosong, atau tidak diawali YYYY-MM) tetap ikut diambil
        // supaya filter PHP di bawah yang menentukan, sama seperti sebelumnya.
        $waktuAwalSql = "JSON_UNQUOTE(JSON_EXTRACT(data_input, '$.pembacaan_awal.waktu'))";
        $dataPencatatan = $customer->dataPencatatan()
            ->where(function ($q) use ($waktuAwalSql, $yearMonth) {
                $q->whereRaw("JSON_TYPE(data_input) <> 'OBJECT'")
                    ->orWhereRaw("{$waktuAwalSql} IS NULL")
                    ->orWhereRaw("{$waktuAwalSql} LIKE ?", [$yearMonth . '%'])
                    ->orWhereRaw("{$waktuAwalSql} NOT REGEXP '^[0-9]{4}-[0-9]{2}'");
            })
            ->get();

        // Filter data berdasarkan bulan dan tahun dari pembacaan awal
        $dataPencatatan = $dataPencatatan->filter(function ($item) use ($yearMonth) {
            $dataInput = $this->ensureArray($item->data_input);

            // Jika data input kosong atau tidak ada waktu awal, skip
            if (empty($dataInput) || empty($dataInput['pembacaan_awal']['waktu'])) {
                return false;
            }

            // Convert the timestamp to year-month format for comparison
            $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu'])->format('Y-m');

            // Filter by year-month
            return $waktuAwal === $yearMonth;
        });
        // Urutkan data berdasarkan tanggal pembacaan awal (ascending - dari awal ke akhir)
        $dataPencatatan = $dataPencatatan->sortBy(function ($item) {
            $dataInput = $this->ensureArray($item->data_input);
            return isset($dataInput['pembacaan_awal']['waktu']) ?
                Carbon::parse($dataInput['pembacaan_awal']['waktu'])->timestamp : 0;
        });


        // Get pricing info for selected month (harga bulanan). Jangan ditimpa di loop per data di bawah:
        // dulu variabel ini ikut tertimpa pricing data terakhir bulan itu, jadi Informasi Periode
        // menampilkan nilai periode khusus (mis. 1-2 Des) alih-alih harga bulanan.
        $pricingInfo = $customer->getPricingForYearMonth($yearMonth);

        // Calculate total volume SM3 for all time
        $totalVolumeSm3 = $customer->getTotalVolumeSm3();

        // Calculate total volume SM3 for filtered period
        $filteredVolumeSm3 = 0;
        foreach ($dataPencatatan as $item) {
            $dataInput = $this->ensureArray($item->data_input);

            // Ambil waktu untuk mendapatkan pricing yang tepat
            $waktuAwalYearMonth = Carbon::parse($dataInput['pembacaan_awal']['waktu'])->format('Y-m');
            $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu']);
            $itemPricing = $customer->getPricingForYearMonth($waktuAwalYearMonth, $waktuAwal);

            $volumeFlowMeter = floatval($dataInput['volume_flow_meter'] ?? 0);
            $volumeSm3 = $volumeFlowMeter * floatval($itemPricing['koreksi_meter'] ?? $customer->koreksi_meter);
            $filteredVolumeSm3 += $volumeSm3;
        }

        // Calculate total purchases for the filtered period
        $filteredTotalPurchases = 0;
        foreach ($dataPencatatan as $item) {
            $dataInput = $this->ensureArray($item->data_input);

            // Ambil waktu untuk mendapatkan pricing yang tepat
            $waktuAwalYearMonth = Carbon::parse($dataInput['pembacaan_awal']['waktu'])->format('Y-m');
            $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu']);
            $itemPricing = $customer->getPricingForYearMonth($waktuAwalYearMonth, $waktuAwal);

            $volumeFlowMeter = floatval($dataInput['volume_flow_meter'] ?? 0);
            $volumeSm3 = $volumeFlowMeter * floatval($itemPricing['koreksi_meter'] ?? $customer->koreksi_meter);
            $filteredTotalPurchases += $volumeSm3 * floatval($itemPricing['harga_per_meter_kubik'] ?? $customer->harga_per_meter_kubik);
        }

        // Calculate total deposits for the filtered period (current month only)
        $filteredTotalDeposits = 0;
        $depositHistory = $this->ensureArray($customer->deposit_history);

        // Format bulan saat ini untuk perbandingan konsisten
        $currentYearMonth = $tahun . '-' . str_pad($bulan, 2, '0', STR_PAD_LEFT);

        foreach ($depositHistory as $deposit) {
            if (isset($deposit['date'])) {
                $depositDate = Carbon::parse($deposit['date']);
                // Pastikan hanya deposit pada bulan dan tahun yang dipilih menggunakan format yang konsisten
                if ($depositDate->format('Y-m') === $currentYearMonth) {
                    $amount = floatval($deposit['amount'] ?? 0);
                    $keterangan = $deposit['keterangan'] ?? 'penambahan';
                    
                    // PERBAIKAN: Handle deposit dan pengurangan dengan benar
                    if ($keterangan === 'pengurangan') {
                        // Jika keterangan pengurangan, kurangi dari total deposit
                        $filteredTotalDeposits -= abs($amount);
                    } else {
                        // Jika keterangan penambahan, tambahkan
                        $filteredTotalDeposits += $amount;
                    }
                }
            }
        }

        // Menggunakan saldo bulanan dari database
        // Mendapatkan bulan sebelumnya
        $prevDate = Carbon::createFromDate($tahun, $bulan, 1)->subMonth();
        $prevYearMonth = $prevDate->format('Y-m');
        $currentYearMonth = $tahun . '-' . str_pad($bulan, 2, '0', STR_PAD_LEFT);

        // PERBAIKAN: Hitung saldo bulan sebelumnya secara real-time
        $realTimePrevMonthBalance = 0;
        
        // 1. Hitung semua deposit dan pengurangan sampai akhir bulan sebelumnya
        $deposits = $this->ensureArray($customer->deposit_history);
        foreach ($deposits as $deposit) {
            if (isset($deposit['date'])) {
                $depositDate = Carbon::parse($deposit['date']);
                // Ambil deposit sampai akhir bulan sebelumnya
                if ($depositDate->format('Y-m') <= $prevYearMonth) {
                    $amount = floatval($deposit['amount'] ?? 0);
                    $keterangan = $deposit['keterangan'] ?? 'penambahan';
                    
                    // PERBAIKAN: Handle deposit dan pengurangan dengan benar
                    if ($keterangan === 'pengurangan') {
                        // Jika keterangan pengurangan, pastikan amount negatif
                        $realTimePrevMonthBalance -= abs($amount);
                    } else {
                        // Jika keterangan penambahan, tambahkan (bisa positif atau negatif)
                        $realTimePrevMonthBalance += $amount;
                    }
                }
            }
        }
        
        // 2. Kurangi semua pembelian sampai akhir bulan sebelumnya
        $allDataPencatatan = $customer->dataPencatatan()->get();
        foreach ($allDataPencatatan as $purchaseItem) {
            $itemDataInput = $this->ensureArray($purchaseItem->data_input);
            if (empty($itemDataInput) || empty($itemDataInput['pembacaan_awal']['waktu'])) {
                continue;
            }

            $itemWaktuAwal = Carbon::parse($itemDataInput['pembacaan_awal']['waktu']);
            
            // Ambil pembelian sampai akhir bulan sebelumnya
            if ($itemWaktuAwal->format('Y-m') <= $prevYearMonth) {
                $volumeFlowMeter = floatval($itemDataInput['volume_flow_meter'] ?? 0);

                // Ambil pricing yang sesuai (bulanan atau periode khusus)
                $itemYearMonth = $itemWaktuAwal->format('Y-m');
                $itemPricingInfo = $customer->getPricingForYearMonth($itemYearMonth, $itemWaktuAwal);

                // Hitung volume dan harga
                $itemKoreksiMeter = floatval($itemPricingInfo['koreksi_meter'] ?? $customer->koreksi_meter);
                $itemHargaPerM3 = floatval($itemPricingInfo['harga_per_meter_kubik'] ?? $customer->harga_per_meter_kubik);
                $itemVolumeSm3 = $volumeFlowMeter * $itemKoreksiMeter;
                $itemHarga = $itemVolumeSm3 * $itemHargaPerM3;

                $realTimePrevMonthBalance -= $itemHarga;
            }
        }

        // Pastikan saldo bulanan sudah terupdate
        if (!isset($customer->monthly_balances[$currentYearMonth])) {
            $customer->updateMonthlyBalances($prevYearMonth);
            // Reload customer untuk mendapatkan data terbaru
            $customer = User::findOrFail($customer->id);
        }

        // Ambil saldo bulanan
        $monthlyBalances = $customer->monthly_balances ?: [];

        // Ambil saldo bulan sebelumnya dan bulan ini
        $prevMonthBalance = isset($monthlyBalances[$prevYearMonth]) ?
            floatval($monthlyBalances[$prevYearMonth]) : 0;
        
        // Ambil saldo database untuk perbandingan (fallback calculation)
        $currentMonthBalanceDb = isset($monthlyBalances[$currentYearMonth]) ?
            floatval($monthlyBalances[$currentYearMonth]) : ($prevMonthBalance + $filteredTotalDeposits - $filteredTotalPurchases);

        // PERBAIKAN: Hitung saldo real-time untuk semua komponen
        // Ini akan digunakan untuk card "Saldo Periode Bulan Ini" dan tabel
        $realTimeCurrentMonthBalance = $realTimePrevMonthBalance + $filteredTotalDeposits - $filteredTotalPurchases;
        
        // Logging untuk debug dan monitoring
        if ((Auth::user()->isAdmin() || Auth::user()->isSuperAdmin()) && abs($realTimePrevMonthBalance - $prevMonthBalance) > 0.01) {
            \Log::info('Perbedaan saldo bulan sebelumnya ditemukan', [
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'period' => $currentYearMonth,
                'prev_month' => $prevYearMonth,
                'real_time_prev_balance' => $realTimePrevMonthBalance,
                'database_prev_balance' => $prevMonthBalance,
                'difference' => $realTimePrevMonthBalance - $prevMonthBalance,
                'real_time_current_balance' => $realTimeCurrentMonthBalance,
                'old_calculation' => $filteredTotalDeposits - $filteredTotalPurchases + $prevMonthBalance
            ]);
        }

        $yearlyData = $this->calculateYearlyData($customer, $tahun);

        // Ambil bulan-bulan yang belum diinput harganya
        $monthsWithoutPricing = $customer->getMonthsWithoutPricing();
        $recordsWithInvalidDate = $customer->getRecordsWithInvalidDate();

        // ===== MMBTU-SPECIFIC CALCULATIONS =====
        $isMmbtu = $customer->isMmbtu();
        $filteredVolumeMmbtu = 0;
        $filteredTotalPurchasesUsd = 0;
        $totalDepositMmbtu = 0;
        $totalConsumedMmbtu = 0;
        $filteredTotalDepositsMmbtu = 0;
        $prevMonthBalanceMmbtu = 0;
        $currentMonthBalanceMmbtu = 0;

        if ($isMmbtu) {
            // Hitung MMBTU consumed untuk filtered period
            foreach ($dataPencatatan as $item) {
                $dataInput = $this->ensureArray($item->data_input);
                $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu']);
                $itemYM = $waktuAwal->format('Y-m');
                $itemPricingInfo = $customer->getPricingForYearMonth($itemYM, $waktuAwal);

                $volumeFlowMeter = floatval($dataInput['volume_flow_meter'] ?? 0);
                $koreksiMeter = floatval($itemPricingInfo['koreksi_meter'] ?? $customer->koreksi_meter ?? 1);
                $pembajangSm3Mmbtu = floatval($itemPricingInfo['pembaji_sm3_ke_mmbtu'] ?? $itemPricingInfo['pembagi_sm3_ke_mmbtu'] ?? 1);
                $hargaPerMmbtuUsd = floatval($itemPricingInfo['harga_per_mmbtu_usd'] ?? 0);

                $volumeSm3 = $volumeFlowMeter * $koreksiMeter;
                $volumeMmbtu = $pembajangSm3Mmbtu > 0 ? $volumeSm3 / $pembajangSm3Mmbtu : 0;
                $biayaUsd = $volumeMmbtu * $hargaPerMmbtuUsd;

                $filteredVolumeMmbtu += $volumeMmbtu;
                $filteredTotalPurchasesUsd += $biayaUsd;
            }

            // Hitung total deposit MMBTU & USD (semua waktu)
            $depositHistoryArr = $this->ensureArray($customer->deposit_history);
            $totalDepositUsd = 0;
            foreach ($depositHistoryArr as $deposit) {
                if (isset($deposit['is_mmbtu']) && $deposit['is_mmbtu']) {
                    $mmbtuAmt = floatval($deposit['mmbtu_amount'] ?? 0);
                    $hargaSatuanUsd = floatval($deposit['harga_satuan_usd'] ?? 0);
                    $keterangan = $deposit['keterangan'] ?? 'penambahan';
                    if ($keterangan === 'pengurangan') {
                        $totalDepositMmbtu -= $mmbtuAmt;
                        $totalDepositUsd -= $mmbtuAmt * $hargaSatuanUsd;
                    } else {
                        $totalDepositMmbtu += $mmbtuAmt;
                        $totalDepositUsd += $mmbtuAmt * $hargaSatuanUsd;
                    }
                }
            }

            // Hitung deposit MMBTU & USD filtered (bulan ini)
            $filteredTotalDepositsUsd = 0;
            foreach ($depositHistoryArr as $deposit) {
                if (isset($deposit['is_mmbtu']) && $deposit['is_mmbtu'] && isset($deposit['date'])) {
                    if (Carbon::parse($deposit['date'])->format('Y-m') === $currentYearMonth) {
                        $mmbtuAmt = floatval($deposit['mmbtu_amount'] ?? 0);
                        $hargaSatuanUsd = floatval($deposit['harga_satuan_usd'] ?? 0);
                        $keterangan = $deposit['keterangan'] ?? 'penambahan';
                        if ($keterangan === 'pengurangan') {
                            $filteredTotalDepositsMmbtu -= $mmbtuAmt;
                            $filteredTotalDepositsUsd   -= $mmbtuAmt * $hargaSatuanUsd;
                        } else {
                            $filteredTotalDepositsMmbtu += $mmbtuAmt;
                            $filteredTotalDepositsUsd   += $mmbtuAmt * $hargaSatuanUsd;
                        }
                    }
                }
            }

            // Hitung total MMBTU consumed (semua waktu)
            $allDataPencatatanMmbtu = $customer->dataPencatatan()->get();
            foreach ($allDataPencatatanMmbtu as $item) {
                $dataInput = $this->ensureArray($item->data_input);
                if (empty($dataInput) || empty($dataInput['pembacaan_awal']['waktu'])) continue;

                $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu']);
                $itemYM = $waktuAwal->format('Y-m');
                $itemPricingInfo = $customer->getPricingForYearMonth($itemYM, $waktuAwal);

                $volumeFlowMeter = floatval($dataInput['volume_flow_meter'] ?? 0);
                $koreksiMeter = floatval($itemPricingInfo['koreksi_meter'] ?? $customer->koreksi_meter ?? 1);
                $pembajangSm3Mmbtu = floatval($itemPricingInfo['pembaji_sm3_ke_mmbtu'] ?? $itemPricingInfo['pembagi_sm3_ke_mmbtu'] ?? 1);

                $volumeSm3 = $volumeFlowMeter * $koreksiMeter;
                $volumeMmbtu = $pembajangSm3Mmbtu > 0 ? $volumeSm3 / $pembajangSm3Mmbtu : 0;
                $totalConsumedMmbtu += $volumeMmbtu;
            }

            // Hitung saldo MMBTU & USD bulan sebelumnya
            $totalDepositMmbtuUntilPrev = 0;
            $totalDepositUsdUntilPrev   = 0;
            $totalConsumedMmbtuUntilPrev = 0;
            $totalConsumedUsdUntilPrev  = 0;
            foreach ($depositHistoryArr as $deposit) {
                if (isset($deposit['is_mmbtu']) && $deposit['is_mmbtu'] && isset($deposit['date'])) {
                    if (Carbon::parse($deposit['date'])->format('Y-m') <= $prevYearMonth) {
                        $mmbtuAmt = floatval($deposit['mmbtu_amount'] ?? 0);
                        $hargaSatuanUsd = floatval($deposit['harga_satuan_usd'] ?? 0);
                        $keterangan = $deposit['keterangan'] ?? 'penambahan';
                        if ($keterangan === 'pengurangan') {
                            $totalDepositMmbtuUntilPrev -= $mmbtuAmt;
                            $totalDepositUsdUntilPrev   -= $mmbtuAmt * $hargaSatuanUsd;
                        } else {
                            $totalDepositMmbtuUntilPrev += $mmbtuAmt;
                            $totalDepositUsdUntilPrev   += $mmbtuAmt * $hargaSatuanUsd;
                        }
                    }
                }
            }
            foreach ($allDataPencatatanMmbtu as $item) {
                $dataInput = $this->ensureArray($item->data_input);
                if (empty($dataInput) || empty($dataInput['pembacaan_awal']['waktu'])) continue;

                $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu']);
                if ($waktuAwal->format('Y-m') > $prevYearMonth) continue;

                $itemYM = $waktuAwal->format('Y-m');
                $itemPricingInfo = $customer->getPricingForYearMonth($itemYM, $waktuAwal);

                $volumeFlowMeter = floatval($dataInput['volume_flow_meter'] ?? 0);
                $koreksiMeter = floatval($itemPricingInfo['koreksi_meter'] ?? $customer->koreksi_meter ?? 1);
                $pembajangSm3Mmbtu = floatval($itemPricingInfo['pembaji_sm3_ke_mmbtu'] ?? $itemPricingInfo['pembagi_sm3_ke_mmbtu'] ?? 1);

                $volumeSm3 = $volumeFlowMeter * $koreksiMeter;
                $volumeMmbtu = $pembajangSm3Mmbtu > 0 ? $volumeSm3 / $pembajangSm3Mmbtu : 0;
                $hargaPerMmbtuUsdPrev = floatval($itemPricingInfo['harga_per_mmbtu_usd'] ?? 0);
                $totalConsumedMmbtuUntilPrev += $volumeMmbtu;
                $totalConsumedUsdUntilPrev   += $volumeMmbtu * $hargaPerMmbtuUsdPrev;
            }

            $prevMonthBalanceMmbtu = $totalDepositMmbtuUntilPrev - $totalConsumedMmbtuUntilPrev;
            $prevMonthBalanceUsd   = $totalDepositUsdUntilPrev - $totalConsumedUsdUntilPrev;
            $currentMonthBalanceMmbtu = $prevMonthBalanceMmbtu + $filteredTotalDepositsMmbtu - $filteredVolumeMmbtu;
            $currentMonthBalanceUsd   = $prevMonthBalanceUsd + $filteredTotalDepositsUsd - $filteredTotalPurchasesUsd;
        }
        // ===== END MMBTU CALCULATIONS =====

        return view('data-pencatatan.customer-detail', [
            'customer' => $customer,
            'dataPencatatan' => $dataPencatatan,
            'depositHistory' => $customer->deposit_history ?? [],
            'totalDeposit' => $customer->total_deposit,
            'totalPurchases' => $customer->total_purchases,
            'currentBalance' => $customer->getCurrentBalance(),
            'selectedBulan' => $bulan,
            'selectedTahun' => $tahun,
            'pricingInfo' => $pricingInfo,
            'totalVolumeSm3' => $totalVolumeSm3,
            'filteredVolumeSm3' => $filteredVolumeSm3,
            'filteredTotalPurchases' => $filteredTotalPurchases,
            'filteredTotalDeposits' => $filteredTotalDeposits,
            'totalPemakaianTahunan' => $yearlyData['totalPemakaianTahunan'],
            'totalPembelianTahunan' => $yearlyData['totalPembelianTahunan'],
            'prevMonthBalance' => $prevMonthBalance,
            'currentMonthBalance' => $realTimeCurrentMonthBalance, // PERBAIKAN: Gunakan real-time
            'currentMonthBalanceDb' => $currentMonthBalanceDb, // Database comparison
            'realTimePrevMonthBalance' => $realTimePrevMonthBalance,
            'realTimeCurrentMonthBalance' => $realTimeCurrentMonthBalance, // PERBAIKAN: Tambahan untuk konsistensi
            'monthsWithoutPricing' => $monthsWithoutPricing, // Notifikasi bulan tanpa harga
            'recordsWithInvalidDate' => $recordsWithInvalidDate, // Data dengan tanggal salah input
            // MMBTU-specific variables
            'isMmbtu' => $isMmbtu,
            'filteredVolumeMmbtu' => $filteredVolumeMmbtu,
            'filteredTotalPurchasesUsd' => $filteredTotalPurchasesUsd,
            'totalDepositMmbtu' => $totalDepositMmbtu,
            'totalDepositUsd' => $totalDepositUsd ?? 0,
            'totalConsumedMmbtu' => $totalConsumedMmbtu,
            'filteredTotalDepositsMmbtu' => $filteredTotalDepositsMmbtu,
            'filteredTotalDepositsUsd' => $filteredTotalDepositsUsd ?? 0,
            'prevMonthBalanceMmbtu' => $prevMonthBalanceMmbtu,
            'prevMonthBalanceUsd' => $prevMonthBalanceUsd ?? 0,
            'currentMonthBalanceMmbtu' => $currentMonthBalanceMmbtu,
            'currentMonthBalanceUsd' => $currentMonthBalanceUsd ?? 0,
            // Rupiah internal customer MMBTU (kurs historis) — hanya untuk halaman internal
            'mmRp' => $isMmbtu ? $this->ringkasanRupiahMmbtu($customer, (int) $tahun, (int) $bulan) : null,
        ]);
    }

    /**
     * Ringkasan MMBTU/USD/Rupiah customer MMBTU untuk halaman internal:
     * semua waktu, tahun & bulan terpilih, dan saldo s.d. akhir bulan sebelumnya.
     */
    private function ringkasanRupiahMmbtu(User $customer, int $tahun, int $bulan): array
    {
        $awalBulan = Carbon::createFromDate($tahun, $bulan, 1)->startOfDay();
        $awalTahun = Carbon::createFromDate($tahun, 1, 1)->startOfDay();

        return [
            'semua' => $customer->ringkasanMmbtu(),
            'tahun' => $customer->ringkasanMmbtu($awalTahun, $awalTahun->copy()->endOfYear()),
            'periode' => $customer->ringkasanMmbtu($awalBulan, $awalBulan->copy()->endOfMonth()),
            'lalu' => $customer->ringkasanMmbtu(null, $awalBulan->copy()->subDay()->endOfDay()),
            's_d_bulan' => $customer->ringkasanMmbtu(null, $awalBulan->copy()->endOfMonth()),
        ];
    }
    // Fungsi untuk menghitung informasi tahunan
    // Fungsi untuk menghitung informasi tahunan
    private function calculateYearlyData(User $customer, $tahun)
    {
        // Ambil semua data pencatatan
        $allData = $customer->dataPencatatan()->get();

        // Filter hanya data dari tahun yang dipilih
        $yearlyData = $allData->filter(function ($item) use ($tahun) {
            $dataInput = $this->ensureArray($item->data_input);

            // Jika data input kosong atau tidak ada waktu awal, skip
            if (empty($dataInput) || empty($dataInput['pembacaan_awal']['waktu'])) {
                return false;
            }

            // Ambil tahun dari pembacaan awal
            $waktuAwalTahun = Carbon::parse($dataInput['pembacaan_awal']['waktu'])->format('Y');

            // Filter by year
            return $waktuAwalTahun === $tahun;
        });

        $isMmbtu = $customer->isMmbtu();

        // Hitung total pemakaian & pembelian tahunan
        $totalPemakaianTahunan = 0;
        $totalPembelianTahunan = 0;

        foreach ($yearlyData as $item) {
            $dataInput = $this->ensureArray($item->data_input);
            $volumeFlowMeter = floatval($dataInput['volume_flow_meter'] ?? 0);

            $waktuAwalYearMonth = Carbon::parse($dataInput['pembacaan_awal']['waktu'])->format('Y-m');
            $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu']);
            $pricingInfo = $customer->getPricingForYearMonth($waktuAwalYearMonth, $waktuAwal);

            $koreksiMeter = floatval($pricingInfo['koreksi_meter'] ?? $customer->koreksi_meter);
            $volumeSm3 = $volumeFlowMeter * $koreksiMeter;

            if ($isMmbtu) {
                $pembagi = floatval($pricingInfo['pembaji_sm3_ke_mmbtu'] ?? $pricingInfo['pembagi_sm3_ke_mmbtu'] ?? 1);
                $hargaMmbtu = floatval($pricingInfo['harga_per_mmbtu_usd'] ?? 0);
                $volumeMmbtu = $pembagi > 0 ? $volumeSm3 / $pembagi : 0;
                $totalPemakaianTahunan += $volumeMmbtu;
                $totalPembelianTahunan += $volumeMmbtu * $hargaMmbtu;
            } else {
                $hargaPerMeterKubik = floatval($pricingInfo['harga_per_meter_kubik'] ?? $customer->harga_per_meter_kubik);
                $totalPemakaianTahunan += $volumeSm3;
                $totalPembelianTahunan += $volumeSm3 * $hargaPerMeterKubik;
            }
        }

        return [
            'totalPemakaianTahunan' => round($totalPemakaianTahunan, $isMmbtu ? 4 : 2),
            'totalPembelianTahunan' => round($totalPembelianTahunan, $isMmbtu ? 4 : 0),
        ];
    }

    // Fungsi untuk menghitung data bulanan
    private function calculateMonthlyData(User $customer, $yearMonth)
    {
        // Ambil semua data dulu
        $allData = $customer->dataPencatatan()->get();

        // Filter data berdasarkan bulan dan tahun dari pembacaan awal
        $filteredData = $allData->filter(function ($item) use ($yearMonth) {
            $dataInput = $this->ensureArray($item->data_input);

            // Jika data input kosong atau tidak ada waktu awal, skip
            if (empty($dataInput) || empty($dataInput['pembacaan_awal']['waktu'])) {
                return false;
            }

            // Convert the timestamp to year-month format for comparison
            $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu'])->format('Y-m');

            // Filter by year-month
            return $waktuAwal === $yearMonth;
        });

        // Calculate total volume SM3 for filtered period
        $filteredVolumeSm3 = 0;
        foreach ($filteredData as $item) {
            $dataInput = $this->ensureArray($item->data_input);
            $volumeFlowMeter = floatval($dataInput['volume_flow_meter'] ?? 0);

            // Get pricing info for this period
            $pricingInfo = $customer->getPricingForYearMonth($yearMonth);
            $koreksiMeter = floatval($pricingInfo['koreksi_meter'] ?? $customer->koreksi_meter);

            $volumeSm3 = $volumeFlowMeter * $koreksiMeter;
            $filteredVolumeSm3 += $volumeSm3;
        }

        // Calculate total purchases for the filtered period
        $filteredTotalPurchases = $filteredData->sum('harga_final');

        return [
            'filteredVolumeSm3' => $filteredVolumeSm3,
            'filteredTotalPurchases' => $filteredTotalPurchases
        ];
    }

    public function filterByMonthYear(Request $request, User $customer)
    {
        $validatedData = $request->validate([
            'bulan' => 'required|numeric|between:1,12',
            'tahun' => 'required|numeric|between:2000,2100'
        ]);

        return redirect()->route('data-pencatatan.customer-detail', [
            'customer' => $customer->id,
            'bulan' => $validatedData['bulan'],
            'tahun' => $validatedData['tahun']
        ]);
    }

    // Filter data by date range
    public function filterByDateRange(Request $request, User $customer)
    {
        $validatedData = $request->validate([
            'tanggal_mulai' => 'nullable|date',
            'tanggal_akhir' => 'nullable|date|after_or_equal:tanggal_mulai'
        ]);

        return redirect()->route('data-pencatatan.customer-detail', [
            'customer' => $customer->id,
            'tanggal_mulai' => $validatedData['tanggal_mulai'] ?? null,
            'tanggal_akhir' => $validatedData['tanggal_akhir'] ?? null
        ]);
    }

    // Menampilkan form input data (hanya admin/superadmin)
    public function create(Request $request)
    {
        // Ambil daftar customer untuk dipilih
        $customers = User::whereIn('role', [User::ROLE_CUSTOMER, User::ROLE_MMBTU])->get();

        // Check if a customer_id was passed from the customer detail page
        $selectedCustomerId = $request->query('customer_id');
        $selectedCustomer = null;

        if ($selectedCustomerId) {
            $selectedCustomer = User::find($selectedCustomerId);
        }

        return view('data-pencatatan.create', compact('customers', 'selectedCustomer'));
    }

    // Proses penyimpanan data
    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'customer_id' => 'required|exists:users,id',
            'data_input' => 'required|array'
        ]);

        // Flatten and sanitize data input
        $sanitizedDataInput = $this->sanitizeDataInput($validatedData['data_input']);

        // Validate specific input requirements
        $this->validateDataInput($sanitizedDataInput);

        $customer = User::findOrFail($validatedData['customer_id']);

        // Process skipped dates
        $this->processSkippedDates($customer, $sanitizedDataInput);

        // Konversi data input ke JSON
        $dataInput = json_encode($sanitizedDataInput);

        // Buat data pencatatan baru
        $dataPencatatan = new DataPencatatan();
        $dataPencatatan->customer_id = $validatedData['customer_id'];
        $dataPencatatan->data_input = $dataInput;
        $dataPencatatan->nama_customer = $customer->name;
        $dataPencatatan->status_pembayaran = 'belum_lunas'; // Default status

        // Hitung harga otomatis
        $dataPencatatan->hitungHarga();

        $dataPencatatan->save();

        // MANUAL TRIGGER: Update customer balance (since Model Events are disabled)
        try {
            $customer->refreshTotalBalances();
            \Log::info('Balance updated after data created', [
                'customer_id' => $customer->id,
                'data_id' => $dataPencatatan->id
            ]);
        } catch (\Exception $e) {
            \Log::error('Error updating balance after data created', [
                'customer_id' => $customer->id,
                'error' => $e->getMessage()
            ]);
        }
        
        // Logging untuk debug
        \Log::info('Data pencatatan berhasil disimpan', [
            'record_id' => $dataPencatatan->id,
            'customer_id' => $customer->id,
            'harga_final' => $dataPencatatan->harga_final
        ]);

        return redirect()->route('data-pencatatan.customer-detail', [
            'customer' => $validatedData['customer_id'],
            'refresh' => true
        ])->with('success', 'Data berhasil disimpan');
    }

    // Process skipped dates and create entries for them
    private function processSkippedDates(User $customer, array $currentData)
    {
        // Mendapatkan data pencatatan terakhir sebelum data saat ini
        $latestEntry = $customer->dataPencatatan()
            ->get()
            ->filter(function ($item) use ($currentData) {
                $dataInput = $this->ensureArray($item->data_input);

                // Skip jika data tidak lengkap
                if (empty($dataInput) || empty($dataInput['pembacaan_akhir']['waktu'])) {
                    return false;
                }

                // Cek apakah tanggal akhir dari data sebelumnya berada sebelum tanggal awal data saat ini
                $waktuAkhir = Carbon::parse($dataInput['pembacaan_akhir']['waktu']);
                $currentWaktuAwal = Carbon::parse($currentData['pembacaan_awal']['waktu']);

                return $waktuAkhir->lt($currentWaktuAwal);
            })
            ->sortByDesc(function ($item) {
                $dataInput = $this->ensureArray($item->data_input);
                return isset($dataInput['pembacaan_akhir']['waktu']) ?
                    Carbon::parse($dataInput['pembacaan_akhir']['waktu'])->timestamp : 0;
            })
            ->first();

        // Jika tidak ada data sebelumnya, tidak ada yang perlu diproses
        if (!$latestEntry) {
            return;
        }

        $latestData = $this->ensureArray($latestEntry->data_input);

        // Cek apakah ada gap antara data terakhir dan data saat ini
        $latestEndDate = Carbon::parse($latestData['pembacaan_akhir']['waktu']);
        $currentStartDate = Carbon::parse($currentData['pembacaan_awal']['waktu']);

        // Jika gap kurang dari 1 hari, tidak perlu diproses
        if ($latestEndDate->diffInDays($currentStartDate) < 1) {
            return;
        }

        // MODIFIKASI: Hanya buat data untuk tanggal yang sepenuhnya terlewat
        // Ambil tanggal dari waktu pembacaan awal saat ini (tanpa jam)
        $currentStartDay = $currentStartDate->copy()->startOfDay();

        // Membuat array tanggal untuk setiap hari yang terlewat
        $dates = [];
        $date = $latestEndDate->copy()->addDay()->startOfDay();

        // Hanya proses tanggal hingga sehari sebelum tanggal awal data baru
        while ($date->lt($currentStartDay)) {
            $dates[] = $date->copy();
            $date->addDay();
        }

        // Membuat entri data untuk setiap tanggal yang terlewat
        foreach ($dates as $date) {
            // Buat entri dengan nilai pembacaan awal dan akhir yang sama
            $skippedData = [
                'pembacaan_awal' => [
                    'waktu' => $date->format('Y-m-d 00:00'),
                    'volume' => $latestData['pembacaan_akhir']['volume']
                ],
                'pembacaan_akhir' => [
                    'waktu' => $date->copy()->format('Y-m-d 23:59'),
                    'volume' => $latestData['pembacaan_akhir']['volume']
                ],
                'volume_flow_meter' => 0
            ];

            // Konversi ke JSON
            $dataInput = json_encode($skippedData);

            // Buat entri baru
            $dataPencatatan = new DataPencatatan();
            $dataPencatatan->customer_id = $customer->id;
            $dataPencatatan->data_input = $dataInput;
            $dataPencatatan->nama_customer = $customer->name;
            $dataPencatatan->status_pembayaran = 'lunas'; // Otomatis dianggap lunas karena tidak ada perubahan volume
            $dataPencatatan->harga_final = 0; // Harga nol karena tidak ada konsumsi

            $dataPencatatan->save();
        }
    }

    // Menampilkan detail data
    public function show(DataPencatatan $dataPencatatan)
    {
        // Cek otorisasi
        $user = Auth::user();
        if (!$user->isAdmin() && !$user->isSuperAdmin() && !$user->isStaff() && $dataPencatatan->customer_id !== $user->id) {
            abort(403, 'Unauthorized access');
        }

        return view('data-pencatatan.show', compact('dataPencatatan'));
    }

    // Edit data
    public function edit(DataPencatatan $dataPencatatan)
    {
        $customers = User::whereIn('role', [User::ROLE_CUSTOMER, User::ROLE_MMBTU])->get();
        return view('data-pencatatan.edit', compact('dataPencatatan', 'customers'));
    }

    // Update data
    public function update(Request $request, DataPencatatan $dataPencatatan)
    {
        $validatedData = $request->validate([
            'customer_id' => 'required|exists:users,id',
            'data_input' => 'required|array'
        ]);

        // Flatten and sanitize data input
        $sanitizedDataInput = $this->sanitizeDataInput($validatedData['data_input']);

        // Validate specific input requirements
        $this->validateDataInput($sanitizedDataInput);

        // Simpan data lama untuk perbandingan
        $oldData = $this->ensureArray($dataPencatatan->data_input);
        $oldMonth = !empty($oldData['pembacaan_awal']['waktu'])
            ? Carbon::parse($oldData['pembacaan_awal']['waktu'])->format('Y-m')
            : null;

        // Logging data lama untuk debugging
        \Log::debug('Data lama sebelum update', [
            'record_id' => $dataPencatatan->id,
            'old_data' => $oldData,
            'old_volume_flow_meter' => floatval($oldData['volume_flow_meter'] ?? 0),
            'old_harga_final' => $dataPencatatan->harga_final,
            'old_month' => $oldMonth
        ]);
        
        // Konversi data input ke JSON
        $dataInput = json_encode($sanitizedDataInput);

        $customer = User::findOrFail($validatedData['customer_id']);
        $dataPencatatan->customer_id = $validatedData['customer_id'];
        $dataPencatatan->data_input = $dataInput;
        $dataPencatatan->nama_customer = $customer->name;

        // Simpan harga lama sebelum dihitung ulang
        $oldHarga = $dataPencatatan->harga_final;

        // Hitung ulang harga
        $dataPencatatan->hitungHarga();

        $dataPencatatan->save();

        // Logging data baru untuk debugging
        \Log::debug('Data baru setelah update', [
            'record_id' => $dataPencatatan->id,
            'new_volume_flow_meter' => floatval($sanitizedDataInput['volume_flow_meter'] ?? 0),
            'new_harga_final' => $dataPencatatan->harga_final,
            'harga_difference' => $dataPencatatan->harga_final - $oldHarga
        ]);

        // NOTE: Customer balance will be updated automatically via DataPencatatan Model Events
        // No manual balance update needed here (Pure MVC approach)
        
        // MANUAL TRIGGER: Update customer balance (since Model Events are disabled)
        try {
            $customer->refreshTotalBalances();
            \Log::info('Balance updated after data updated', [
                'customer_id' => $customer->id,
                'data_id' => $dataPencatatan->id
            ]);
        } catch (\Exception $e) {
            \Log::error('Error updating balance after data updated', [
                'customer_id' => $customer->id,
                'error' => $e->getMessage()
            ]);
        }
        
        // Ambil waktu pencatatan dari data yang baru untuk logging
        $waktuPencatatan = null;
        if (!empty($sanitizedDataInput['pembacaan_awal']['waktu'])) {
            $waktuPencatatan = Carbon::parse($sanitizedDataInput['pembacaan_awal']['waktu']);
        }
        
        // Logging untuk debug
        \Log::info('Data pencatatan berhasil diupdate', [
            'record_id' => $dataPencatatan->id,
            'customer_id' => $customer->id,
            'new_date' => $waktuPencatatan ? $waktuPencatatan->format('Y-m-d H:i:s') : 'N/A',
            'customer_total_purchases' => $customer->total_purchases,
            'customer_total_deposit' => $customer->total_deposit,
            'customer_saldo' => $customer->total_deposit - $customer->total_purchases
        ]);

        return redirect()->route('data-pencatatan.customer-detail', [
            'customer' => $validatedData['customer_id'],
            'refresh' => true
        ])->with('success', 'Data berhasil diupdate');
    }

    public function updateCustomerPricing(Request $request, User $customer)
    {
        $validatedData = $request->validate([
            'harga_per_meter_kubik' => 'required|numeric|min:0',
            'tekanan_keluar' => 'required|numeric',
            'suhu' => 'required|numeric',
            'koreksi_meter' => 'required|numeric'
        ]);

        // Perform koreksi meter calculation to verify
        $A = (floatval($validatedData['tekanan_keluar']) + 1.01325) / 1.01325;
        $B = 300 / (floatval($validatedData['suhu']) + 273);
        $C = 1 + 0.002 * floatval($validatedData['tekanan_keluar']);
        $calculatedKoreksiMeter = $A * $B * $C;

        // Check if calculated result matches the provided result (with small tolerance)
        if (abs($calculatedKoreksiMeter - floatval($validatedData['koreksi_meter'])) > 0.0001) {
            return back()->with('error', 'Perhitungan koreksi meter tidak sesuai');
        }

        // Update customer pricing information
        $customer->harga_per_meter_kubik = floatval($validatedData['harga_per_meter_kubik']);
        $customer->tekanan_keluar = floatval($validatedData['tekanan_keluar']);
        $customer->suhu = floatval($validatedData['suhu']);
        $customer->koreksi_meter = floatval($validatedData['koreksi_meter']);
        $customer->save();

        // MANUAL TRIGGER: Update balance after pricing changes (since Model Events are disabled)
        try {
            $customer->refreshTotalBalances();
            \Log::info('Balance updated after pricing change', [
                'customer_id' => $customer->id,
                'new_price' => $validatedData['harga_per_meter_kubik']
            ]);
        } catch (\Exception $e) {
            \Log::error('Error updating balance after pricing change', [
                'customer_id' => $customer->id,
                'error' => $e->getMessage()
            ]);
            // Continue execution even if balance update fails
        }

        return back()->with('success', 'Harga dan koreksi meter berhasil diperbarui');
    }

    // Optional: Method to get customer details
    public function getCustomerDetails(User $customer)
    {
        return response()->json([
            'name' => $customer->name,
            'email' => $customer->email,
            'harga_per_meter_kubik' => $customer->harga_per_meter_kubik ?? 0,
            'tekanan_keluar' => $customer->tekanan_keluar ?? 0,
            'suhu' => $customer->suhu ?? 0,
            'koreksi_meter' => $customer->koreksi_meter ?? 1
        ]);
    }
    // Get the latest reading data for a customer
    public function getLatestReading(Request $request)
    {
        $customerId = $request->input('customer_id');

        if (!$customerId) {
            return response()->json(['error' => 'Missing customer ID', 'success' => false], 400);
        }

        // Find the customer
        $customer = User::find($customerId);
        if (!$customer) {
            return response()->json(['error' => 'Customer not found', 'success' => false], 404);
        }

        try {
            // Get the most recent entry for this customer
            $latestEntry = $customer->dataPencatatan()
                ->get()
                ->filter(function ($item) {
                    $dataInput = $this->ensureArray($item->data_input);
                    return !empty($dataInput) && !empty($dataInput['pembacaan_akhir']['waktu']) && isset($dataInput['pembacaan_akhir']['volume']);
                })
                ->sortByDesc(function ($item) {
                    $dataInput = $this->ensureArray($item->data_input);
                    return Carbon::parse($dataInput['pembacaan_akhir']['waktu'])->timestamp;
                })
                ->first();

            if ($latestEntry) {
                $dataInput = $this->ensureArray($latestEntry->data_input);
                $latestDate = Carbon::parse($dataInput['pembacaan_akhir']['waktu'])->format('d-m-Y H:i');

                return response()->json([
                    'success' => true,
                    'data' => [
                        'volume' => floatval($dataInput['pembacaan_akhir']['volume'] ?? 0),
                        'date' => $latestDate,
                        'message' => 'Menggunakan data pembacaan terakhir'
                    ]
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Tidak ada data pembacaan sebelumnya'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Error: ' . $e->getMessage(),
                'message' => 'Terjadi kesalahan saat memproses data'
            ]);
        }
    }
    // Di DataPencatatanController.php, tambahkan method baru:
    public function createWithCustomer(Request $request, $customerId)
    {
        // Ambil daftar customer untuk dipilih
        $customers = User::whereIn('role', [User::ROLE_CUSTOMER, User::ROLE_MMBTU])->get();

        // Get the selected customer
        $selectedCustomer = User::findOrFail($customerId);

        // Get tanggal parameter jika ada
        $selectedDate = $request->query('tanggal');
        $prefilledDate = null;
        $prefilledTime = null;
        $prefilledEndTime = null;
        
        if ($selectedDate) {
            // Jika ada tanggal yang dipilih, set sebagai default untuk pembacaan awal dan akhir
            $prefilledDate = $selectedDate;
            $prefilledTime = Carbon::parse($selectedDate)->format('Y-m-d\T07:00'); // Default jam 07:00
            $prefilledEndTime = Carbon::parse($selectedDate)->format('Y-m-d\T18:00'); // Default jam 18:00
        }

        // Get the latest reading data for this customer
        $latestData = null;
        $latestVolume = null;
        $latestDate = null;

        // Find the latest entry
        $latestEntry = $selectedCustomer->dataPencatatan()
            ->get()
            ->filter(function ($item) {
                $dataInput = $this->ensureArray($item->data_input);
                return !empty($dataInput) && !empty($dataInput['pembacaan_akhir']['waktu']) && isset($dataInput['pembacaan_akhir']['volume']);
            })
            ->sortByDesc(function ($item) {
                $dataInput = $this->ensureArray($item->data_input);
                return Carbon::parse($dataInput['pembacaan_akhir']['waktu'])->timestamp;
            })
            ->first();

        if ($latestEntry) {
            $dataInput = $this->ensureArray($latestEntry->data_input);
            $latestVolume = floatval($dataInput['pembacaan_akhir']['volume'] ?? 0);
            $latestDate = Carbon::parse($dataInput['pembacaan_akhir']['waktu'])->format('d-m-Y H:i');
            session()->flash('success', 'Data pembacaan terakhir berhasil diambil');
        }

        return view('data-pencatatan.create', compact(
            'customers', 
            'selectedCustomer', 
            'latestVolume', 
            'latestDate', 
            'prefilledDate', 
            'prefilledTime',
            'prefilledEndTime'
        ));
    }

    // Sanitize and flatten nested input data
    private function sanitizeDataInput(array $dataInput)
    {
        $sanitized = [];

        // Sanitize pembacaan awal
        if (isset($dataInput['pembacaan_awal'])) {
            $sanitized['pembacaan_awal'] = [
                'waktu' => is_array($dataInput['pembacaan_awal']['waktu'] ?? null)
                    ? ''
                    : ($dataInput['pembacaan_awal']['waktu'] ?? ''),
                'volume' => is_array($dataInput['pembacaan_awal']['volume'] ?? null)
                    ? 0
                    : floatval($dataInput['pembacaan_awal']['volume'] ?? 0)
            ];
        }

        // Sanitize pembacaan akhir
        if (isset($dataInput['pembacaan_akhir'])) {
            $sanitized['pembacaan_akhir'] = [
                'waktu' => is_array($dataInput['pembacaan_akhir']['waktu'] ?? null)
                    ? ''
                    : ($dataInput['pembacaan_akhir']['waktu'] ?? ''),
                'volume' => is_array($dataInput['pembacaan_akhir']['volume'] ?? null)
                    ? 0
                    : floatval($dataInput['pembacaan_akhir']['volume'] ?? 0)
            ];
        }

        // Sanitize volume flow meter
        $sanitized['volume_flow_meter'] = isset($dataInput['volume_flow_meter'])
            ? (is_array($dataInput['volume_flow_meter'])
                ? 0
                : floatval($dataInput['volume_flow_meter']))
            : 0;

        return $sanitized;
    }

    // Validasi khusus untuk input data
    private function validateDataInput(array $dataInput)
    {
        // Validasi pembacaan awal
        if (!isset($dataInput['pembacaan_awal']['waktu']) || !isset($dataInput['pembacaan_awal']['volume'])) {
            throw new \InvalidArgumentException('Data pembacaan awal tidak lengkap');
        }

        // Validasi pembacaan akhir
        if (!isset($dataInput['pembacaan_akhir']['waktu']) || !isset($dataInput['pembacaan_akhir']['volume'])) {
            throw new \InvalidArgumentException('Data pembacaan akhir tidak lengkap');
        }

        // Validasi volume
        $volumeAwal = floatval($dataInput['pembacaan_awal']['volume']);
        $volumeAkhir = floatval($dataInput['pembacaan_akhir']['volume']);

        if ($volumeAkhir < $volumeAwal) {
            throw new \InvalidArgumentException('Volume akhir tidak boleh kurang dari volume awal');
        }

        // Validasi waktu
        $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu']);
        $waktuAkhir = Carbon::parse($dataInput['pembacaan_akhir']['waktu']);

        if (!User::isValidRecordYear($waktuAwal->year) || !User::isValidRecordYear($waktuAkhir->year)) {
            throw new \InvalidArgumentException('Tahun pada waktu pembacaan tidak valid (harus antara 2000-2100). Periksa kembali tanggal yang diinput');
        }

        if ($waktuAkhir <= $waktuAwal) {
            throw new \InvalidArgumentException('Waktu pembacaan akhir harus lebih besar dari waktu pembacaan awal');
        }

        // Validasi volume flow meter
        $volumeFlowMeter = $volumeAkhir - $volumeAwal;

        // Pastikan perhitungan volume flow meter sesuai
        if (abs($volumeFlowMeter - floatval($dataInput['volume_flow_meter'])) > 0.001) {
            throw new \InvalidArgumentException('Perhitungan volume flow meter tidak sesuai');
        }
    }

    // Proses pembayaran (optional)
    public function prosesPembayaran(DataPencatatan $dataPencatatan)
    {
        // Validasi apakah user yang sedang login adalah customer dari data ini
        $user = Auth::user();
        if (!$user->isCustomer() || $dataPencatatan->customer_id !== $user->id) {
            abort(403, 'Unauthorized access');
        }

        $dataPencatatan->status_pembayaran = 'lunas';
        $dataPencatatan->save();

        return redirect()->back()->with('success', 'Pembayaran berhasil diproses');
    }

    // Hapus data
    public function destroy(Request $request, DataPencatatan $dataPencatatan)
    {
        // Ambil informasi tanggal sebelum data dihapus
        $dataInput = $this->ensureArray($dataPencatatan->data_input);
        $customer_id = $dataPencatatan->customer_id;
        $customer = User::findOrFail($customer_id);
        
        // Logging data yang akan dihapus
        \Log::info('Menghapus data pencatatan', [
            'record_id' => $dataPencatatan->id,
            'customer_id' => $customer_id,
            'harga_final' => $dataPencatatan->harga_final,
            'data_input' => $dataInput
        ]);

        // Ambil waktu pembacaan awal untuk menentukan bulan mulai update saldo
        $startMonth = null;
        $tanggalSearch = null;
        if (!empty($dataInput['pembacaan_awal']['waktu'])) {
            $waktuPencatatan = Carbon::parse($dataInput['pembacaan_awal']['waktu']);
            $startMonth = $waktuPencatatan->format('Y-m');
        }
        
        // Jika waktu di pembacaan_awal tidak ditemukan, cek apakah ini data FOB
        if (!empty($dataInput['waktu'])) {
            $waktuPencatatan = Carbon::parse($dataInput['waktu']);
            $startMonth = $waktuPencatatan->format('Y-m');
            $tanggalSearch = $waktuPencatatan->format('Y-m-d');
            
            // Jika customer adalah FOB, hapus juga data rekap pengambilan yang terkait
            if ($customer->isFOB()) {
                \App\Models\RekapPengambilan::where('customer_id', $customer_id)
                    ->whereDate('tanggal', $tanggalSearch)
                    ->delete();
                    
                \Illuminate\Support\Facades\Log::info('Menghapus data rekap pengambilan FOB', [
                    'customer_id' => $customer_id,
                    'tanggal' => $tanggalSearch
                ]);
            }
        }
        
        // Ambil nilai total sebelum penghapusan untuk perbandingan
        $oldTotalPurchases = $customer->total_purchases;

        // Hapus data pencatatan
        $dataPencatatan->delete();

        // MANUAL TRIGGER: Update customer balance (since Model Events are disabled)
        try {
            $customer->refreshTotalBalances();
            \Log::info('Balance updated after data deleted', [
                'customer_id' => $customer_id,
                'data_id' => $dataPencatatan->id
            ]);
        } catch (\Exception $e) {
            \Log::error('Error updating balance after data deleted', [
                'customer_id' => $customer_id,
                'error' => $e->getMessage()
            ]);
        }

        // NOTE: Customer balance will be updated automatically via DataPencatatan Model Events
        // No manual balance update needed here (Pure MVC approach)

        // Ambil bulan dan tahun dari request jika ada
        $bulan = $request->input('bulan', date('m'));
        $tahun = $request->input('tahun', date('Y'));
        $isFob = $request->input('fob', 0);

        if ($isFob) {
            return redirect()->route('data-pencatatan.fob-detail', [
                'customer' => $customer_id,
                'bulan' => $bulan,
                'tahun' => $tahun,
                'refresh' => true
            ])->with('success', 'Data berhasil dihapus');
        } else {
            return redirect()->route('data-pencatatan.customer-detail', [
                'customer' => $customer_id,
                'bulan' => $bulan,
                'tahun' => $tahun,
                'refresh' => true
            ])->with('success', 'Data berhasil dihapus');
        }
    }
    // Method untuk mencetak billing dalam bentuk HTML (dapat diprint oleh browser)
    public function printBilling(Request $request, User $customer)
    {
        // Get filter parameters
        $bulan = $request->input('bulan', now()->month);
        $tahun = $request->input('tahun', now()->year);

        // Format filter untuk query
        $yearMonth = $tahun . '-' . str_pad($bulan, 2, '0', STR_PAD_LEFT);

        // Get pricing info for selected month
        $pricingInfo = $customer->getPricingForYearMonth($yearMonth);

        // Base query
        $query = $customer->dataPencatatan();

        // Ambil semua data dulu
        $dataPencatatan = $query->get();

        // Filter data berdasarkan bulan dan tahun dari pembacaan awal
        $dataPencatatan = $dataPencatatan->filter(function ($item) use ($yearMonth) {
            $dataInput = $this->ensureArray($item->data_input);

            // Jika data input kosong atau tidak ada waktu awal, skip
            if (empty($dataInput) || empty($dataInput['pembacaan_awal']['waktu'])) {
                return false;
            }

            // Convert the timestamp to year-month format for comparison
            $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu'])->format('Y-m');

            // Filter by year-month
            return $waktuAwal === $yearMonth;
        });

        // Perhitungan untuk volume dan biaya pemakaian gas
        $pemakaianGas = [];
        $totalVolume = 0;
        $totalBiaya = 0;

        $i = 1;
        foreach ($dataPencatatan as $item) {
            $dataInput = $this->ensureArray($item->data_input);
            $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu']);
            $volumeFlowMeter = floatval($dataInput['volume_flow_meter'] ?? 0);

            // Ambil pricing info berdasarkan tanggal spesifik
            $waktuAwalYearMonth = $waktuAwal->format('Y-m');
            $pricingInfoItem = $customer->getPricingForYearMonth($waktuAwalYearMonth, $waktuAwal);

            $volumeSm3 = $volumeFlowMeter * floatval($pricingInfoItem['koreksi_meter'] ?? $customer->koreksi_meter);
            $hargaGas = floatval($pricingInfoItem['harga_per_meter_kubik'] ?? $customer->harga_per_meter_kubik);
            $biayaPemakaian = $volumeSm3 * $hargaGas;

            $periodeMulai = isset($dataInput['pembacaan_awal']['waktu']) ?
                Carbon::parse($dataInput['pembacaan_awal']['waktu'])->format('d/m/Y') : '';
            $periodeSelesai = isset($dataInput['pembacaan_akhir']['waktu']) ?
                Carbon::parse($dataInput['pembacaan_akhir']['waktu'])->format('d/m/Y') : '';
            $periodePemakaian = $periodeMulai . ' - ' . $periodeSelesai;

            $pemakaianGas[] = [
                'no' => $i++,
                'periode_pemakaian' => $periodePemakaian,
                'volume_sm3' => $volumeSm3,
                'harga_gas' => $hargaGas,
                'biaya_pemakaian' => $biayaPemakaian
            ];

            $totalVolume += $volumeSm3;
            $totalBiaya += $biayaPemakaian;
        }

        // Perhitungan untuk penerimaan deposit
        $penerimaanDeposit = [];
        $totalDeposit = 0;

        $depositHistory = $this->ensureArray($customer->deposit_history);
        $j = 1;
        foreach ($depositHistory as $deposit) {
            if (isset($deposit['date'])) {
                $depositDate = Carbon::parse($deposit['date']);
                if ($depositDate->month == $bulan && $depositDate->year == $tahun) {
                    $jumlahDeposit = floatval($deposit['amount'] ?? 0);
                    $penerimaanDeposit[] = [
                        'no' => $j++,
                        'tanggal_deposit' => $depositDate->format('d/m/Y'),
                        'jumlah_penerimaan' => $jumlahDeposit
                    ];
                    $totalDeposit += $jumlahDeposit;
                }
            }
        }

        // Menghitung saldo bulan sebelumnya
        $prevDate = Carbon::createFromDate($tahun, $bulan, 1)->subMonth();
        $prevMonthYear = $prevDate->format('Y-m');

        // Mendapatkan deposit dan pembelian pada semua periode sebelumnya
        $prevTotalDeposits = 0;
        $prevTotalPurchases = 0;

        // Menghitung deposit seluruh periode sebelumnya
        foreach ($depositHistory as $deposit) {
            if (isset($deposit['date'])) {
                $depositDate = Carbon::parse($deposit['date']);
                if ($depositDate < Carbon::createFromDate($tahun, $bulan, 1)) {
                    $prevTotalDeposits += floatval($deposit['amount'] ?? 0);
                }
            }
        }

        // Menghitung pembelian seluruh periode sebelumnya
        $allData = $customer->dataPencatatan()->get();
        foreach ($allData as $item) {
            $dataInput = $this->ensureArray($item->data_input);

            // Jika data input kosong atau tidak ada waktu awal, skip
            if (empty($dataInput) || empty($dataInput['pembacaan_awal']['waktu'])) {
                continue;
            }

            $itemDate = Carbon::parse($dataInput['pembacaan_awal']['waktu']);
            if ($itemDate < Carbon::createFromDate($tahun, $bulan, 1)) {
                $volumeFlowMeter = floatval($dataInput['volume_flow_meter'] ?? 0);
                $itemYearMonth = $itemDate->format('Y-m');
                $itemPricingInfo = $customer->getPricingForYearMonth($itemYearMonth);
                $volumeSm3 = $volumeFlowMeter * floatval($itemPricingInfo['koreksi_meter'] ?? $customer->koreksi_meter);
                $prevTotalPurchases += $volumeSm3 * floatval($itemPricingInfo['harga_per_meter_kubik'] ?? $customer->harga_per_meter_kubik);
            }
        }

        // Menghitung saldo bulan sebelumnya
        $prevMonthBalance = $prevTotalDeposits - $prevTotalPurchases;

        // Menghitung saldo bulan ini
        $currentMonthBalance = $prevMonthBalance + $totalDeposit - $totalBiaya;

        // Menghitung biaya yang harus dibayar (jika saldo negatif)
        $biayaYangHarusDibayar = $currentMonthBalance < 0 ? abs($currentMonthBalance) : 0;

        // Setup data untuk HTML Billing
        $data = [
            'customer' => $customer,
            'periode_bulan' => Carbon::createFromDate($tahun, $bulan, 1)->format('F Y'),
            'pemakaian_gas' => $pemakaianGas,
            'total_volume' => $totalVolume,
            'total_biaya' => $totalBiaya,
            'penerimaan_deposit' => $penerimaanDeposit,
            'total_deposit' => $totalDeposit,
            'saldo_bulan_lalu' => $prevMonthBalance,
            'sisa_saldo' => $currentMonthBalance,
            'biaya_yang_harus_dibayar' => $biayaYangHarusDibayar
        ];

        // Return view HTML yang dapat dicetak
        return view('pdf.billing', $data);
    }    // Method untuk mencetak billing dalam bentuk PDF
    // Method untuk mencetak invoice dalam bentuk HTML (dapat diprint oleh browser)
    public function printInvoice(Request $request, User $customer)
    {
        // Get filter parameters
        $bulan = $request->input('bulan', now()->month);
        $tahun = $request->input('tahun', now()->year);

        // Format filter untuk query
        $yearMonth = $tahun . '-' . str_pad($bulan, 2, '0', STR_PAD_LEFT);

        // Get pricing info for selected month
        $pricingInfo = $customer->getPricingForYearMonth($yearMonth);

        // Base query
        $query = $customer->dataPencatatan();

        // Ambil semua data dulu
        $dataPencatatan = $query->get();

        // Filter data berdasarkan bulan dan tahun dari pembacaan awal
        $dataPencatatan = $dataPencatatan->filter(function ($item) use ($yearMonth) {
            $dataInput = $this->ensureArray($item->data_input);

            // Jika data input kosong atau tidak ada waktu awal, skip
            if (empty($dataInput) || empty($dataInput['pembacaan_awal']['waktu'])) {
                return false;
            }

            // Convert the timestamp to year-month format for comparison
            $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu'])->format('Y-m');

            // Filter by year-month
            return $waktuAwal === $yearMonth;
        });

        // Perhitungan untuk volume dan biaya pemakaian gas
        $pemakaianGas = [];
        $totalVolume = 0;
        $totalBiaya = 0;

        $i = 1;
        foreach ($dataPencatatan as $item) {
            $dataInput = $this->ensureArray($item->data_input);
            $waktuAwal = Carbon::parse($dataInput['pembacaan_awal']['waktu']);
            $volumeFlowMeter = floatval($dataInput['volume_flow_meter'] ?? 0);

            // Ambil pricing info berdasarkan tanggal spesifik
            $waktuAwalYearMonth = $waktuAwal->format('Y-m');
            $pricingInfoItem = $customer->getPricingForYearMonth($waktuAwalYearMonth, $waktuAwal);

            $volumeSm3 = $volumeFlowMeter * floatval($pricingInfoItem['koreksi_meter'] ?? $customer->koreksi_meter);
            $hargaGas = floatval($pricingInfoItem['harga_per_meter_kubik'] ?? $customer->harga_per_meter_kubik);
            $biayaPemakaian = $volumeSm3 * $hargaGas;

            // Format periode pemakaian
            $periode = Carbon::parse($dataInput['pembacaan_awal']['waktu'] ?? now())->format('d/m/Y');
            $periodePemakaian = Carbon::parse($dataInput['pembacaan_awal']['waktu'] ?? now())->format('1 F') . " - " .
                Carbon::parse($dataInput['pembacaan_awal']['waktu'] ?? now())->endOfMonth()->format('d F Y');

            $pemakaianGas[] = [
                'no' => $i++,
                'periode_pemakaian' => $periodePemakaian,
                'volume_sm3' => $volumeSm3,
                'harga_gas' => $hargaGas,
                'biaya_pemakaian' => $biayaPemakaian
            ];

            $totalVolume += $volumeSm3;
            $totalBiaya += $biayaPemakaian;
        }

        // Generate nomor invoice
        $nomorInvoice = sprintf('%03d/MPS/INV-NOMI/II/%s', $i, date('Y'));

        // Generate tanggal jatuh tempo (10 hari dari tanggal cetak)
        $tanggalCetak = Carbon::now()->format('d-M-Y');
        $tanggalJatuhTempo = Carbon::now()->addDays(10)->format('d-M-Y');

        // Generate nomor kontrak
        $noKontrak = sprintf('001/PJBG-MPS/I/%s', date('Y'));

        // Generate ID Pelanggan (contoh format)
        $idPelanggan = sprintf('03C%04d', $customer->id);

        // Terbilang untuk total tagihan
        $terbilang = $this->terbilang($totalBiaya);

        // Setup data untuk HTML Invoice
        $data = [
            'customer' => $customer,
            'periode_bulan' => Carbon::createFromDate($tahun, $bulan, 1)->format('F Y'),
            'pemakaian_gas' => $pemakaianGas,
            'total_volume' => $totalVolume,
            'total_biaya' => $totalBiaya,
            'nomor_invoice' => $nomorInvoice,
            'tanggal_cetak' => $tanggalCetak,
            'tanggal_jatuh_tempo' => $tanggalJatuhTempo,
            'no_kontrak' => $noKontrak,
            'id_pelanggan' => $idPelanggan,
            'terbilang' => $terbilang
        ];

        // Return view HTML yang dapat dicetak
        return view('pdf.invoice', $data);
    }

    // Helper function untuk mengubah angka menjadi kata-kata dalam bahasa Indonesia
    private function terbilang($angka)
    {
        $angka = abs($angka);
        $baca = array('', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas');
        $terbilang = '';

        if ($angka < 12) {
            $terbilang = ' ' . $baca[$angka];
        } elseif ($angka < 20) {
            $terbilang = $this->terbilang($angka - 10) . ' belas';
        } elseif ($angka < 100) {
            $terbilang = $this->terbilang((int)($angka / 10)) . ' puluh' . $this->terbilang($angka % 10);
        } elseif ($angka < 200) {
            $terbilang = ' seratus' . $this->terbilang($angka - 100);
        } elseif ($angka < 1000) {
            $terbilang = $this->terbilang((int)($angka / 100)) . ' ratus' . $this->terbilang($angka % 100);
        } elseif ($angka < 2000) {
            $terbilang = ' seribu' . $this->terbilang($angka - 1000);
        } elseif ($angka < 1000000) {
            $terbilang = $this->terbilang((int)($angka / 1000)) . ' ribu' . $this->terbilang($angka % 1000);
        } elseif ($angka < 1000000000) {
            $terbilang = $this->terbilang((int)($angka / 1000000)) . ' juta' . $this->terbilang($angka % 1000000);
        } elseif ($angka < 1000000000000) {
            $terbilang = $this->terbilang((int)($angka / 1000000000)) . ' milyar' . $this->terbilang($angka % 1000000000);
        } elseif ($angka < 1000000000000000) {
            $terbilang = $this->terbilang((int)($angka / 1000000000000)) . ' trilyun' . $this->terbilang($angka % 1000000000000);
        }

        return $terbilang;
    }

    /**
     * Print Deposit History for Customer
     * 
     * @param Request $request
     * @param User $customer
     * @return \Illuminate\View\View
     */
    public function printDepositHistory(Request $request, User $customer)
    {
        // Get filter parameters
        $tanggalMulai = $request->input('tanggal_mulai');
        $tanggalAkhir = $request->input('tanggal_akhir');

        // Validate dates
        if (!$tanggalMulai || !$tanggalAkhir) {
            return redirect()->back()->with('error', 'Tanggal mulai dan tanggal akhir harus diisi');
        }

        // Parse dates
        $startDate = Carbon::parse($tanggalMulai)->startOfDay();
        $endDate = Carbon::parse($tanggalAkhir)->endOfDay();

        // Get deposit history
        $depositHistory = $customer->getDepositHistoryWithKeterangan();

        // Filter deposit by date range
        $filteredDeposits = collect($depositHistory)->filter(function($deposit) use ($startDate, $endDate) {
            if (empty($deposit['date'])) {
                return false;
            }
            
            $depositDate = Carbon::parse($deposit['date']);
            return $depositDate->between($startDate, $endDate);
        })->sortBy('date')->values();

        // Calculate totals within date range
        $totalDepositInRange = 0;
        $totalPurchaseInRange = 0;
        
        foreach ($filteredDeposits as $deposit) {
            $amount = floatval($deposit['amount'] ?? 0);
            if ($deposit['keterangan'] === 'penambahan') {
                $totalDepositInRange += $amount;
            } else {
                $totalPurchaseInRange += abs($amount);
            }
        }

        // Calculate balance
        $saldoTersisa = $customer->total_deposit - $customer->total_purchases;
        $totalDepositOverall = $customer->total_deposit;
        $totalPurchaseOverall = $customer->total_purchases;
        $isMmbtu = $customer->isMmbtu();

        // Customer MMBTU: semua nilai dalam USD (MMBTU x harga satuan), hanya entri MMBTU
        if ($isMmbtu) {
            $filteredDeposits = $filteredDeposits
                ->filter(fn ($d) => !empty($d['is_mmbtu']))
                ->map(function ($d) {
                    $d['mmbtu_amount'] = abs(floatval($d['mmbtu_amount'] ?? 0));
                    $d['amount'] = $d['mmbtu_amount'] * floatval($d['harga_satuan_usd'] ?? 0);
                    return $d;
                })->values();
            $ringkasan = $customer->ringkasanMmbtu();
            $totalDepositOverall = $ringkasan['deposit_usd'];
            $totalPurchaseOverall = $ringkasan['pakai_usd'];
            $saldoTersisa = $ringkasan['saldo_usd'];
        }

        // Prepare data for view
        $data = [
            'customer' => $customer,
            'isMmbtu' => $isMmbtu,
            'mataUang' => $isMmbtu ? '$' : 'Rp',
            'saldoMmbtu' => $isMmbtu ? $ringkasan['saldo_mmbtu'] : null,
            'depositHistory' => $filteredDeposits,
            'tanggalMulai' => $startDate->format('d F Y'),
            'tanggalAkhir' => $endDate->format('d F Y'),
            'totalDepositOverall' => $totalDepositOverall,
            'totalPurchaseOverall' => $totalPurchaseOverall,
            'saldoTersisa' => $saldoTersisa,
            'totalDepositInRange' => $totalDepositInRange,
            'tanggalCetak' => Carbon::now()->format('d F Y H:i'),
        ];

        // Return print view
        return view('data-pencatatan.print-deposit-history', $data);
    }
}
