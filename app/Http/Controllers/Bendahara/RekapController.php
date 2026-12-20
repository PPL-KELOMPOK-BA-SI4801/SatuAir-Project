<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\MeterReading;
use App\Models\BillingPeriod;
use App\Models\Payment;
use App\Models\WaterBill;
use App\Models\WaterMeter;
use App\Models\YearlySnapshot;
use App\Services\BillingService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class RekapController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeBendahara();

        // ===== PBI-23: Validasi filter periode (E-04) =====
        $validator = $this->periodFilterValidator($request);
        if ($validator->fails()) {
            return redirect()->route('bendahara.rekap.index')->withErrors($validator)->withInput();
        }

        $filter = $this->periodFilter($request);

        // ===== PBI-23: Ambil transaksi & hitung ringkasan (E-05 ditangani di sini) =====
        $rekap = null;
        $loadError = false;
        try {
            $rekap = $this->buildRekapPeriode($filter, $request);
        } catch (QueryException $e) {
            report($e);
            $loadError = true;
        }

        return view('bendahara.rekap.index', array_merge($this->arsipTahunan(), [
            'filter' => $filter,
            'isFiltered' => (bool) array_filter($filter),
            'rekap' => $rekap,
            'loadError' => $loadError,
        ]));
    }

    /**
     * PBI-23: Aturan filter periode. Filter boleh dipakai sendiri-sendiri
     * (tanggal saja / bulan saja / tahun saja) atau dikombinasikan.
     */
    private function periodFilterValidator(Request $request): \Illuminate\Validation\Validator
    {
        $validator = Validator::make($request->only(['tanggal', 'bulan', 'tahun']), [
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
        ], [
            'tanggal.date_format' => 'Format tanggal tidak valid.',
            'bulan.integer' => 'Bulan tidak valid.',
            'bulan.between' => 'Bulan harus antara 1 sampai 12.',
            'tahun.integer' => 'Tahun tidak valid.',
            'tahun.between' => 'Tahun harus antara 2000 sampai 2100.',
        ]);

        $validator->after(fn ($validator) => $this->validateTanggalSesuaiBulanTahun($validator, $request));

        return $validator;
    }

    /**
     * Kombinasi ditolak hanya jika saling bertentangan,
     * misalnya tanggal 11-06-2026 tetapi bulan yang dipilih Agustus.
     */
    private function validateTanggalSesuaiBulanTahun($validator, Request $request): void
    {
        $tanggal = \DateTime::createFromFormat('!Y-m-d', (string) $request->input('tanggal'));
        if (!$request->filled('tanggal') || !$tanggal || $validator->errors()->isNotEmpty()) {
            return;
        }

        $checks = [
            'bulan' => ['n', 'Tanggal yang dipilih tidak berada pada bulan yang dipilih.'],
            'tahun' => ['Y', 'Tanggal yang dipilih tidak berada pada tahun yang dipilih.'],
        ];
        foreach ($checks as $field => [$format, $message]) {
            if ($request->filled($field) && (int) $tanggal->format($format) !== (int) $request->input($field)) {
                $validator->errors()->add($field, $message);
            }
        }
    }

    private function periodFilter(Request $request): array
    {
        return [
            'tanggal' => $request->input('tanggal'),
            'bulan' => $request->filled('bulan') ? (int) $request->input('bulan') : null,
            'tahun' => $request->filled('tahun') ? (int) $request->input('tahun') : null,
        ];
    }

    /**
     * Data arsip pendapatan tahunan dan kunci buku (fitur sebelumnya, tidak diubah).
     */
    private function arsipTahunan(): array
    {
        $currentYear = (int) now()->year;
        $previousYear = $currentYear - 1;
        $activePeriod = BillingPeriod::query()->where('status', 'active')->first();
        $activeMonth = null;
        if ($activePeriod && (int) $activePeriod->year === $currentYear) {
            $activeMonth = (int) $activePeriod->month;
        }

        return [
            'currentYear' => $currentYear,
            'previousYear' => $previousYear,
            'currentLocked' => YearlySnapshot::query()->where('year', $currentYear)->where('is_locked', true)->first(),
            'previousLocked' => YearlySnapshot::query()->where('year', $previousYear)->where('is_locked', true)->first(),
            'revenueThisYear' => YearlySnapshot::revenueForYear($currentYear),
            'revenuePreviousYear' => YearlySnapshot::revenueForYear($previousYear),
            'monthlyThisYear' => YearlySnapshot::monthlyRevenueForYear($currentYear),
            'monthlyPreviousYear' => YearlySnapshot::monthlyRevenueForYear($previousYear),
            'arrears' => WaterBill::query()->with('user')->where('status', 'unpaid')
                ->orderBy('year')->orderBy('billing_period')->get(),
            'activeMonth' => $activeMonth,
            'lastClosedMonth' => (int) (BillingPeriod::query()->where('year', $currentYear)->where('status', 'closed')->max('month') ?? 0),
            'namaBulan' => [
                1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
            ],
        ];
    }

    /**
     * PBI-23: Rekap pendapatan (pembayaran terverifikasi) dan pengeluaran berdasarkan periode.
     * Hanya membaca data, tidak mengubah atau menghapus transaksi.
     */
    private function buildRekapPeriode(array $filter, Request $request): array
    {
        // Pendapatan: pembayaran warga yang sudah diverifikasi.
        // Tanggal transaksi = paid_at, jika kosong pakai verified_at (sama seperti YearlySnapshot).
        $payments = Payment::query()
            ->with(['user', 'waterBill'])
            ->where('status', 'verified')
            ->where(function ($query) use ($filter) {
                $query->where(function ($paid) use ($filter) {
                    $paid->whereNotNull('paid_at');
                    $this->applyPeriodFilter($paid, 'paid_at', $filter);
                })->orWhere(function ($fallback) use ($filter) {
                    $fallback->whereNull('paid_at');
                    $this->applyPeriodFilter($fallback, 'verified_at', $filter);
                });
            })
            ->get();

        $expensesQuery = Expense::query();
        $this->applyPeriodFilter($expensesQuery, 'expense_date', $filter);
        $expenses = $expensesQuery->get();

        $pendapatan = $payments->map(function (Payment $payment) {
            $periode = $payment->waterBill?->billing_period;
            $nama = $payment->user?->name ?? 'Pelanggan';
            $idPelanggan = $payment->user?->customer_id;

            return (object) [
                'id' => 'PAY-' . $payment->id,
                'tanggal' => Carbon::parse($payment->paid_at ?? $payment->verified_at),
                'jenis' => 'pendapatan',
                'keterangan' => 'Pembayaran tagihan air' . ($periode ? " periode {$periode}" : '')
                    . " — {$nama}" . ($idPelanggan ? " ({$idPelanggan})" : ''),
                'nominal' => (float) $payment->amount,
            ];
        });

        $pengeluaran = $expenses->map(fn (Expense $expense) => (object) [
            'id' => 'EXP-' . $expense->id,
            'tanggal' => Carbon::parse($expense->expense_date),
            'jenis' => 'pengeluaran',
            'keterangan' => $expense->description,
            'nominal' => (float) $expense->amount,
        ]);

        $transaksi = $pendapatan->concat($pengeluaran)
            ->sortByDesc(fn ($row) => $row->tanggal->timestamp)
            ->values();

        $totalPendapatan = (float) $pendapatan->sum('nominal');
        $totalPengeluaran = (float) $pengeluaran->sum('nominal');

        // Paginasi manual karena data gabungan dari dua tabel
        $perPage = 15;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginated = new LengthAwarePaginator(
            $transaksi->forPage($page, $perPage)->values(),
            $transaksi->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // Pilihan tahun untuk filter, diambil dari data transaksi yang ada
        $paymentYears = Payment::query()->where('status', 'verified')->get(['paid_at', 'verified_at'])
            ->toBase()->map(fn ($p) => $p->paid_at ?? $p->verified_at)->filter()
            ->map(fn ($date) => (int) Carbon::parse($date)->year);
        $expenseYears = Expense::query()->pluck('expense_date')->map(fn ($date) => (int) Carbon::parse($date)->year);
        $years = $paymentYears->merge($expenseYears)->push((int) now()->year)
            ->when($filter['tahun'], fn ($c) => $c->push($filter['tahun']))
            ->unique()->sortDesc()->values();

        return [
            'transaksi' => $paginated,
            'jumlahTransaksi' => $transaksi->count(),
            'totalPendapatan' => $totalPendapatan,
            'totalPengeluaran' => $totalPengeluaran,
            'selisih' => $totalPendapatan - $totalPengeluaran,
            'years' => $years,
            'label' => $this->periodLabel($filter),
        ];
    }

    private function applyPeriodFilter($query, string $column, array $filter): void
    {
        // Semua filter yang diisi diterapkan bersamaan (AND)
        if ($filter['tanggal']) {
            $query->whereDate($column, $filter['tanggal']);
        }
        if ($filter['tahun']) {
            $query->whereYear($column, $filter['tahun']);
        }
        if ($filter['bulan']) {
            $query->whereMonth($column, $filter['bulan']);
        }
    }

    private function periodLabel(array $filter): string
    {
        $namaBulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        if ($filter['tanggal']) {
            $date = Carbon::parse($filter['tanggal']);
            return $date->day . ' ' . $namaBulan[$date->month] . ' ' . $date->year;
        }
        if ($filter['bulan'] && $filter['tahun']) {
            return $namaBulan[$filter['bulan']] . ' ' . $filter['tahun'];
        }
        if ($filter['bulan']) {
            return 'Bulan ' . $namaBulan[$filter['bulan']] . ' (semua tahun)';
        }
        if ($filter['tahun']) {
            return 'Tahun ' . $filter['tahun'];
        }

        return 'Semua periode';
    }

    public function lock(Request $request)
    {
        $this->authorizeBendahara();
        $validated = $request->validate(['year' => 'required|integer|min:2000|max:2100']);
        $year = (int) $validated['year'];
        $existing = YearlySnapshot::query()->where('year', $year)->where('is_locked', true)->first();
        if ($existing) {
            return back()->with('warning', "Tahun {$year} sudah dikunci. Angka tidak diubah.");
        }
        YearlySnapshot::capture($year, Auth::user(), true);
        return back()->with('success', "Pembukuan tahun {$year} dikunci. Pembayaran di tahun berikutnya tidak mengubah angka ini.");
    }

    public function pembayaran(Request $request)
    {
        $this->authorizeBendahara();
        $activePeriod = BillingPeriod::query()->where('status', 'active')->first();
        $latestUnpaidPeriod = WaterBill::query()->where('status', 'unpaid')->max('billing_period');
        $defaultDate = $activePeriod
            ? Carbon::createFromFormat('Y-m', $activePeriod->billing_period)
            : ($latestUnpaidPeriod ? Carbon::createFromFormat('Y-m', $latestUnpaidPeriod) : now());
        $tahun = (int) $request->input('tahun', $defaultDate->year);
        $bulan = (int) $request->input('bulan', $defaultDate->month);
        abort_if($tahun < 2020 || $tahun > 2100 || $bulan < 1 || $bulan > 12, 422);
        $periode = sprintf('%04d-%02d', $tahun, $bulan);
        $billingPeriod = BillingPeriod::query()->where('billing_period', $periode)->first();
        $paymentId = $request->integer('payment_id') ?: null;
        $selectedPayment = $paymentId
            ? Payment::query()->whereKey($paymentId)->whereHas('waterBill', fn ($query) => $query->where('billing_period', $periode))->first()
            : null;
        $periodBillCount = WaterBill::query()->where('billing_period', $periode)->count();
        $activeMeterCount = WaterMeter::query()->where('status', 'active')->whereHas('user', fn ($query) => $query->where('role', 'masyarakat'))->count();
        $allBillsPaid = $activeMeterCount > 0 && $periodBillCount >= $activeMeterCount
            && !WaterBill::query()->where('billing_period', $periode)->where('status', '!=', 'paid')->exists();
        $lastPeriod = BillingPeriod::query()->orderByDesc('year')->orderByDesc('month')->first();
        $expectedPeriod = $lastPeriod
            ? Carbon::create((int) $lastPeriod->year, (int) $lastPeriod->month, 1)->addMonth()->format('Y-m')
            : '2026-09';
        $canActivate = !$activePeriod && $expectedPeriod === $periode;

        $years = WaterBill::query()->select('year')->distinct()->pluck('year')->map(fn ($year) => (int) $year);
        $readingYears = MeterReading::query()->pluck('reading_date')->map(fn ($date) => (int) Carbon::parse($date)->year)->unique();
        $years = $years->merge($readingYears)->push($tahun)->unique()->sortDesc()->values();
        $meters = WaterMeter::query()->with(['user', 'latestReading'])->where('status', 'active')
            ->whereHas('user', fn ($query) => $query->where('role', 'masyarakat'))
            ->orderBy('meter_number')->get();

        $warga = $meters->map(function (WaterMeter $meter) use ($periode, $tahun, $bulan) {
            $bill = WaterBill::query()->with('payment')->where('water_meter_id', $meter->id)
                ->where('billing_period', $periode)->first();
            $reading = MeterReading::query()->where('water_meter_id', $meter->id)
                ->whereYear('reading_date', $tahun)->whereMonth('reading_date', $bulan)
                ->where(fn ($query) => $query->whereNull('notes')->orWhere('notes', 'not like', 'Diupdate oleh bendahara via Manajemen Pengguna%'))
                ->latest('reading_date')->first();

            if (!$bill && !$reading) {
                return (object) [
                    'meter' => $meter, 'bill' => null, 'reading' => null,
                    'latestReading' => $meter->latestReading, 'usage' => null, 'amount' => null,
                    'rate' => BillingService::DEFAULT_RATE_PER_M3, 'adminFee' => BillingService::DEFAULT_ADMIN_FEE,
                ];
            }

            $usage = (float) ($bill?->usage_m3 ?? max(0, (float) $reading->reading_value - (float) $reading->previous_value));
            $rate = (float) ($bill?->rate_per_m3 ?? BillingService::DEFAULT_RATE_PER_M3);
            $adminFee = (float) ($bill?->admin_fee ?? BillingService::DEFAULT_ADMIN_FEE);
            return (object) [
                'meter' => $meter, 'bill' => $bill, 'reading' => $reading,
                'latestReading' => $meter->latestReading,
                'previous' => $bill?->previous_reading ?? $reading?->previous_value,
                'current' => $bill?->current_reading ?? $reading?->reading_value,
                'usage' => $usage, 'rate' => $rate, 'adminFee' => $adminFee,
                // Nilai rupiah baru menjadi tagihan setelah persetujuan PBI-10.
                'amount' => $bill ? (float) $bill->total_amount : null,
            ];
        });

        // Tampilkan juga warga terdaftar yang belum memiliki meter aktif.
        // Mereka belum mempunyai tagihan, sehingga tidak diberi nominal buatan.
        $wargaTanpaMeter = \App\Models\User::query()
            ->where('role', 'masyarakat')
            ->whereDoesntHave('waterMeters', fn ($query) => $query->where('status', 'active'))
            ->orderBy('name')
            ->get()
            ->map(fn ($user) => (object) [
                'meter' => (object) ['user' => $user, 'meter_number' => null],
                'bill' => null,
                'reading' => null,
                'latestReading' => null,
                'previous' => null,
                'current' => null,
                'usage' => null,
                'amount' => null,
                'rate' => BillingService::DEFAULT_RATE_PER_M3,
                'adminFee' => BillingService::DEFAULT_ADMIN_FEE,
            ]);
        $warga = $warga->concat($wargaTanpaMeter)->values();

        return view('bendahara.pembayaran', compact('warga', 'tahun', 'bulan', 'periode', 'years', 'activePeriod', 'billingPeriod', 'paymentId', 'selectedPayment', 'periodBillCount', 'allBillsPaid', 'canActivate', 'activeMeterCount'));
    }

    public function storePembayaran(Request $request)
    {
        $this->authorizeBendahara();
        $validated = $request->validate([
            'tahun' => ['required', 'integer', 'min:2020', 'max:2100'],
            'bulan' => ['required', 'integer', 'min:1', 'max:12'],
            'action' => ['required', 'in:activate,close,confirm,cash,reject'],
            'payment_id' => ['nullable', 'integer'],
            'bill_id' => ['nullable', 'integer', 'exists:water_bills,id'],
            'rejection_reason' => ['required_if:action,reject', 'nullable', 'string', 'max:1000'],
        ]);
        $bendahara = Auth::user();
        $tahun = (int) $validated['tahun'];
        $bulan = (int) $validated['bulan'];
        $periode = sprintf('%04d-%02d', $tahun, $bulan);
        $action = $validated['action'];

        if ($action === 'confirm') {
            $payment = Payment::query()->with('waterBill')->findOrFail($validated['payment_id'] ?? 0);
            abort_unless($payment->waterBill?->billing_period === $periode, 422, 'Pembayaran tidak sesuai periode yang dipilih.');
            abort_unless(BillingPeriod::query()->where('billing_period', $periode)->where('status', 'active')->exists(), 422, 'Periode pembayaran ini tidak aktif.');
            abort_unless($payment->status === 'pending' && $payment->paid_at, 422, 'Pembayaran belum menunggu konfirmasi.');
            DB::transaction(function () use ($payment, $bendahara) {
                $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
                abort_unless($lockedPayment->status === 'pending' && $lockedPayment->paid_at, 422, 'Pembayaran sudah diproses.');
                $lockedPayment->update(['status' => 'verified', 'verified_by' => $bendahara->id, 'verified_at' => now()]);
                $lockedPayment->waterBill()->update(['status' => 'paid']);
                $bendahara->unreadNotifications()->where('data->payment_id', $lockedPayment->id)->update(['read_at' => now()]);
            });
            return redirect()->route('bendahara.pembayaran', ['tahun' => $tahun, 'bulan' => $bulan])
                ->with('success', 'Pembayaran warga berhasil dikonfirmasi.');
        }

        if ($action === 'reject') {
            $payment = Payment::query()->with('waterBill')->findOrFail($validated['payment_id'] ?? 0);
            abort_unless($payment->waterBill?->billing_period === $periode, 422, 'Pembayaran tidak sesuai periode yang dipilih.');
            abort_unless($payment->status === 'pending' && $payment->paid_at, 422, 'Hanya pembayaran yang menunggu konfirmasi dapat ditolak.');

            DB::transaction(function () use ($payment, $bendahara, $validated) {
                $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
                abort_unless($lockedPayment->status === 'pending' && $lockedPayment->paid_at, 422, 'Pembayaran sudah diproses.');
                $lockedPayment->update([
                    'status' => 'rejected',
                    'verified_by' => $bendahara->id,
                    'verified_at' => now(),
                    'notes' => $validated['rejection_reason'],
                ]);
            });

            return redirect()->route('bendahara.pembayaran', ['tahun' => $tahun, 'bulan' => $bulan])
                ->with('success', 'Pembayaran ditolak dan alasan penolakan tersimpan.');
        }

        if ($action === 'cash') {
            $bill = WaterBill::query()->findOrFail($validated['bill_id'] ?? 0);
            abort_unless($bill->billing_period === $periode, 422, 'Tagihan tidak sesuai periode yang dipilih.');
            abort_unless($bill->status === 'unpaid', 422, 'Tagihan ini sudah lunas.');
            abort_unless(BillingPeriod::query()->where('billing_period', $periode)->where('status', 'active')->exists(), 422, 'Periode pembayaran ini tidak aktif.');

            DB::transaction(function () use ($bill, $bendahara) {
                $lockedBill = WaterBill::query()->lockForUpdate()->findOrFail($bill->id);
                abort_unless($lockedBill->status === 'unpaid', 422, 'Tagihan ini sudah diproses.');
                $payments = Payment::query()->where('water_bill_id', $lockedBill->id)->lockForUpdate()->get();
                abort_unless(!$payments->contains(fn (Payment $payment) => $payment->status === 'verified' || ($payment->status === 'pending' && $payment->paid_at)), 422, 'Pembayaran online sedang menunggu konfirmasi atau sudah lunas.');

                $payments->where('status', 'pending')->each(fn (Payment $payment) => $payment->update(['status' => 'cancelled']));
                Payment::query()->create([
                    'water_bill_id' => $lockedBill->id,
                    'user_id' => $lockedBill->user_id,
                    'amount' => $lockedBill->total_amount,
                    'payment_method' => 'cash',
                    'status' => 'verified',
                    'verified_by' => $bendahara->id,
                    'verified_at' => now(),
                    'paid_at' => now(),
                    'notes' => 'Pembayaran tunai dicatat oleh Bendahara.',
                ]);
                $lockedBill->update(['status' => 'paid']);
            });

            return redirect()->route('bendahara.pembayaran', ['tahun' => $tahun, 'bulan' => $bulan])
                ->with('success', 'Pembayaran tunai berhasil dicatat dan tagihan ditandai lunas.');
        }

        if ($action === 'close') {
            $period = BillingPeriod::query()->where('billing_period', $periode)->where('status', 'active')->firstOrFail();
            $expectedBills = WaterMeter::query()->where('status', 'active')->whereHas('user', fn ($query) => $query->where('role', 'masyarakat'))->count();
            $periodBills = WaterBill::query()->where('billing_period', $periode);
            $unpaidBills = $periodBills->where('status', '!=', 'paid')->exists();
            $hasAllBills = WaterBill::query()->where('billing_period', $periode)->count() >= $expectedBills && $expectedBills > 0;
            $pendingPayments = Payment::query()->whereHas('waterBill', fn ($query) => $query->where('billing_period', $periode))
                ->where('status', 'pending')->whereNotNull('paid_at')->exists();
            if (!$hasAllBills || $unpaidBills || $pendingPayments) {
                return back()->with('warning', 'Periode belum dapat ditutup karena masih ada tagihan atau pembayaran yang belum lunas.');
            }
            $period->update(['status' => 'closed', 'closed_by' => $bendahara->id, 'closed_at' => now()]);
            $nextPeriod = Carbon::create($tahun, $bulan, 1)->addMonth();
            return redirect()->route('bendahara.pembayaran', ['tahun' => $nextPeriod->year, 'bulan' => $nextPeriod->month])
                ->with('success', "Periode {$periode} telah ditutup. Periode berikutnya siap diaktifkan.");
        }

        if (BillingPeriod::query()->where('status', 'active')->exists()) {
            return back()->with('warning', 'Tutup periode aktif terlebih dahulu sebelum membuka periode baru.');
        }
        $lastPeriod = BillingPeriod::query()->orderByDesc('year')->orderByDesc('month')->first();
        if ($lastPeriod) {
            abort_unless($lastPeriod->status === 'closed', 422, 'Tutup periode sebelumnya terlebih dahulu.');
            $next = Carbon::create((int) $lastPeriod->year, (int) $lastPeriod->month, 1)->addMonth();
            abort_unless($next->format('Y-m') === $periode, 422, 'Periode yang dibuka harus bulan setelah periode terakhir.');
            $previousUnpaid = WaterBill::query()->where('billing_period', $lastPeriod->billing_period)->where('status', '!=', 'paid')->exists();
            if ($previousUnpaid) {
                return back()->with('warning', 'Selesaikan semua tagihan periode sebelumnya sebelum membuka periode baru.');
            }
        } elseif ($periode !== '2026-09') {
            abort(422, 'Periode awal simulasi adalah September 2026.');
        }
        $period = BillingPeriod::query()->firstOrNew(['billing_period' => $periode]);
        $period->fill(['year' => $tahun, 'month' => $bulan, 'status' => 'active', 'opened_by' => $bendahara->id, 'opened_at' => now(), 'closed_by' => null, 'closed_at' => null])->save();

        return redirect()->route('bendahara.pembayaran', ['tahun' => $tahun, 'bulan' => $bulan])
            ->with('success', "Periode {$periode} berhasil diaktifkan. Catatan meter dapat diperbarui melalui menu Pengguna.");
    }

    public function notifications()
    {
        $this->authorizeBendahara();
        $notification = Auth::user()->unreadNotifications()->latest()->first();
        if (!$notification) {
            return redirect()->route('bendahara.pembayaran');
        }
        $data = $notification->data;
        $notification->markAsRead();
        $payment = Payment::query()->with('waterBill')->find($data['payment_id'] ?? 0);
        if (!$payment) {
            return redirect()->route('bendahara.pembayaran');
        }
        $period = $payment->waterBill?->billing_period ?? now()->format('Y-m');
        return redirect()->route('bendahara.pembayaran', [
            'tahun' => (int) substr($period, 0, 4), 'bulan' => (int) substr($period, -2), 'payment_id' => $payment->id,
        ])->with('success', $data['message'] ?? 'Pembayaran warga menunggu konfirmasi.');
    }

    private function authorizeBendahara(): void
    {
        abort_unless(Auth::user()?->role === 'bendahara', 403, 'Akses ditolak.');
    }
}
