<?php

namespace App\Services;

use App\Models\BillingPeriod;
use App\Models\Payment;
use App\Models\User;
use App\Models\WaterBill;
use App\Notifications\ResidentPaymentSubmitted;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Encapsulates the resident payment workflow and its persistence rules. */
class ResidentPaymentService
{
    public function payableBill(User $resident, int $billId): WaterBill
    {
        $bill = WaterBill::query()
            ->where('user_id', $resident->id)
            ->where('status', 'unpaid')
            ->findOrFail($billId);

        abort_unless(
            BillingPeriod::query()
                ->where('billing_period', $bill->billing_period)
                ->where('status', 'active')
                ->exists(),
            403,
            'Pembayaran hanya tersedia untuk periode aktif.'
        );

        return $bill;
    }

    public function pendingPayment(User $resident, WaterBill $bill): ?Payment
    {
        return Payment::query()
            ->where('user_id', $resident->id)
            ->where('water_bill_id', $bill->id)
            ->where('status', 'pending')
            ->latest()
            ->first();
    }

    public function create(User $resident, WaterBill $bill, string $method): Payment
    {
        $vaNumber = $this->makeVirtualAccount($resident, $bill, $method);

        return Payment::query()->create([
            'water_bill_id' => $bill->id,
            'user_id' => $resident->id,
            'amount' => $bill->total_amount + ($vaNumber ? 1000 : 0),
            'payment_method' => $method,
            'payment_proof' => null,
            'reference_number' => 'PAY-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6)),
            'transaction_id' => 'TRX-' . Str::upper(Str::random(8)),
            'status' => 'pending',
            'paid_at' => null,
            'notes' => $vaNumber ? json_encode(['va_number' => $vaNumber]) : null,
        ]);
    }

    public function ownedPayment(User $resident, int $paymentId): Payment
    {
        return Payment::query()
            ->where('user_id', $resident->id)
            ->with('waterBill')
            ->findOrFail($paymentId);
    }

    public function virtualAccount(Payment $payment): ?string
    {
        $storedNumber = data_get(json_decode($payment->notes ?? '', true), 'va_number');
        if ($storedNumber) {
            return $storedNumber;
        }

        if (!str_starts_with($payment->payment_method, 'va_')) {
            return null;
        }

        return '1019 2000 ' . str_pad((string) $payment->user_id, 4, '0', STR_PAD_LEFT)
            . ' ' . str_pad((string) $payment->water_bill_id, 4, '0', STR_PAD_LEFT);
    }

    public function submit(User $resident, int $paymentId): ?int
    {
        $payment = $this->ownedPayment($resident, $paymentId);
        $this->assertActivePeriod($payment->waterBill?->billing_period);

        $accepted = DB::transaction(function () use ($resident, $paymentId): bool {
            $payment = Payment::query()
                ->where('user_id', $resident->id)
                ->lockForUpdate()
                ->findOrFail($paymentId);

            if ($payment->status !== 'pending') {
                return false;
            }

            if ($payment->paid_at) {
                return true;
            }

            $payment->update(['paid_at' => now()]);
            $this->notifyTreasurers($payment);

            return true;
        });

        return $accepted ? $payment->water_bill_id : null;
    }

    public function cancel(User $resident, int $paymentId): int
    {
        $payment = Payment::query()
            ->where('user_id', $resident->id)
            ->where('status', 'pending')
            ->whereNull('paid_at')
            ->findOrFail($paymentId);
        $billId = $payment->water_bill_id;
        $payment->delete();

        return $billId;
    }

    /** @return array{payments: LengthAwarePaginator, years: \Illuminate\Support\Collection} */
    public function history(User $resident, Request $request): array
    {
        $payments = Payment::query()
            ->where('user_id', $resident->id)
            ->with('waterBill')
            ->when($request->filled('status'), fn (Builder $query) => $query->where('status', $request->input('status')))
            ->when($request->filled('method'), fn (Builder $query) => $query->where('payment_method', $request->input('method')))
            ->when($request->filled('year'), fn (Builder $query) => $query->whereYear('created_at', $request->input('year')))
            ->orderByDesc('created_at')
            ->paginate(10)
            ->appends($request->query());

        $years = Payment::query()
            ->where('user_id', $resident->id)
            ->get(['created_at'])
            ->map(fn (Payment $payment) => $payment->created_at?->format('Y') ?? now()->format('Y'))
            ->unique()
            ->values();

        return compact('payments', 'years');
    }

    private function makeVirtualAccount(User $resident, WaterBill $bill, string $method): ?string
    {
        $prefix = match ($method) {
            'va_bri' => '1019 2000',
            'va_bca' => '3901 0081',
            'va_mandiri' => '8890 8021',
            'va_bni' => '8277 0019',
            'va_bjb' => '0011 0023',
            'va_bsi' => '9002 0014',
            default => str_starts_with($method, 'va_') ? '9988 0001' : null,
        };

        if ($prefix === null) return null;

        return $prefix . ' ' . str_pad((string) $resident->id, 4, '0', STR_PAD_LEFT)
            . ' ' . str_pad((string) $bill->id, 4, '0', STR_PAD_LEFT);
    }

    private function assertActivePeriod(?string $period): void
    {
        abort_unless(
            BillingPeriod::query()->where('billing_period', $period)->where('status', 'active')->exists(),
            403,
            'Pembayaran hanya tersedia untuk periode aktif.'
        );
    }

    private function notifyTreasurers(Payment $payment): void
    {
        User::query()->where('role', 'bendahara')->get()->each(
            fn (User $treasurer) => $treasurer->notify(new ResidentPaymentSubmitted($payment))
        );
    }
}
