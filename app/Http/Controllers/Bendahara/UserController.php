<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WaterMeter;
use App\Models\MeterReading;
use App\Models\WaterBill;
use App\Models\BillingPeriod;
use App\Services\BillingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class UserController extends Controller
{
    public function index(Request $request)
    {
        if (Auth::user()?->role !== 'bendahara') {
            abort(403, 'Akses ditolak.');
        }

        $query = User::query()->orderBy('role')->orderBy('name');

        if ($request->filled('role')) {
            $query->where('role', $request->input('role'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('customer_id', 'like', "%{$search}%");
            });
        }

        $users = $query->paginate(20)->withQueryString();

        return view('bendahara.users.index', compact('users'));
    }

    /**
     * Tampilkan form edit untuk warga (meter & tarif) atau petugas (profil).
     */
    public function edit(User $user)
    {
        if (Auth::user()?->role !== 'bendahara') {
            abort(403, 'Akses ditolak.');
        }

        if (!in_array($user->role, ['masyarakat', 'petugas'])) {
            abort(403, 'Hanya warga dan petugas yang dapat diedit.');
        }

        $meter = $user->waterMeters()->first();
        $latestReading = $meter ? $meter->latestReading : null;
        $latestBill = $user->waterBills()->latest('billing_period')->first();

        return view('bendahara.users.edit', compact('user', 'meter', 'latestReading', 'latestBill'));
    }

    /**
     * Update user (meter & tarif untuk warga, profil untuk petugas).
     */
    public function update(Request $request, User $user)
    {
        $this->authorizeUserManagement($user);

        if ($user->role === 'masyarakat') {
            return $this->updateResidentMeterAndTariff($request, $user);
        }

        return $this->updateOfficerProfile($request, $user);
    }

    private function authorizeUserManagement(User $user): void
    {
        abort_unless(Auth::user()?->role === 'bendahara', 403, 'Akses ditolak.');
        abort_unless(in_array($user->role, ['masyarakat', 'petugas'], true), 403, 'Hanya warga dan petugas yang dapat diedit.');
    }

    private function updateResidentMeterAndTariff(Request $request, User $user)
    {
        $validated = $request->validate([
            'current_reading' => ['required', 'numeric', 'min:0'],
            'tarif_per_m3'    => ['required', 'numeric', 'min:0'],
        ]);

        $bendahara = Auth::user();
        $meter = $this->findOrCreateWaterMeter($user);
        $currentReading = (float) $validated['current_reading'];
        $previousValue = (float) ($meter->latestReading?->reading_value ?? 0);

        if ($currentReading < $previousValue) {
            return back()->withInput()->withErrors([
                'current_reading' => 'Angka meter tidak boleh lebih kecil dari pencatatan sebelumnya (' . $previousValue . ').',
            ]);
        }

        $activePeriod = BillingPeriod::query()->where('status', 'active')->first();

        if ($activePeriod) {
            $reading = $this->saveReadingForPeriod($meter, $currentReading, $previousValue, $activePeriod, $bendahara);
            app(BillingService::class)->createBillFromReading($reading, $bendahara->id);
        }

        $rate = (float) $validated['tarif_per_m3'];
        $this->updateUnpaidBillsForPeriod($user, $activePeriod, $rate);

        return back()->with('success', "Meter & tarif untuk {$user->name} berhasil diupdate. Pembacaan baru: {$currentReading} m³, Tarif: Rp " . number_format($rate, 0, ',', '.') . ' / m³.');
    }

    private function findOrCreateWaterMeter(User $user): WaterMeter
    {
        return $user->waterMeters()->first() ?? WaterMeter::create([
            'user_id'      => $user->id,
            'meter_number' => 'MTR-' . strtoupper(Str::random(6)),
            'area_id'      => null,
            'location'     => null,
            'status'       => 'active',
        ]);
    }

    private function saveReadingForPeriod(
        WaterMeter $meter,
        float $currentReading,
        float $previousValue,
        BillingPeriod $period,
        User $bendahara
    ): MeterReading {
        $readingDate = Carbon::create((int) $period->year, (int) $period->month, 10);
        if ($readingDate->isFuture()) {
            $readingDate = now();
        }

        $reading = MeterReading::query()
            ->where('water_meter_id', $meter->id)
            ->whereYear('reading_date', $period->year)
            ->whereMonth('reading_date', $period->month)
            ->latest('reading_date')
            ->first();

        if ($reading) {
            $reading->update([
                'reading_value' => $currentReading,
                'recorded_by'   => $bendahara->id,
                'notes'         => 'Diupdate oleh bendahara via Manajemen Pengguna',
            ]);

            return $reading;
        }

        return MeterReading::create([
            'water_meter_id' => $meter->id,
            'reading_value'  => $currentReading,
            'previous_value' => $previousValue,
            'reading_date'   => $readingDate->toDateString(),
            'recorded_by'    => $bendahara->id,
            'notes'          => 'Diupdate oleh bendahara via Manajemen Pengguna',
        ]);
    }

    private function updateUnpaidBillsForPeriod(User $user, ?BillingPeriod $period, float $rate): void
    {
        $user->waterBills()
            ->where('status', 'unpaid')
            ->when($period, fn ($query) => $query->where('billing_period', $period->billing_period))
            ->get()
            ->each(function (WaterBill $bill) use ($rate): void {
                $bill->update([
                    'rate_per_m3' => $rate,
                    'total_amount' => ((float) $bill->usage_m3 * $rate) + (float) $bill->admin_fee,
                ]);
            });
    }

    private function updateOfficerProfile(Request $request, User $user)
    {
        $validated = $request->validate([
            'name'  => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,' . $user->id],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);

        $user->update([
            'name'  => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
        ]);

        return back()->with('success', "Data petugas {$user->name} berhasil diupdate.");
    }
}
