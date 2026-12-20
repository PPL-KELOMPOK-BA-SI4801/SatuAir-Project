<?php

namespace App\Http\Controllers\Masyarakat;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ResidentPaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PaymentController extends Controller
{
    private const PAYMENT_METHODS = [
        'qris'          => 'QRIS',
        'va_bri'        => 'Virtual Account BRI',
        'va_bca'        => 'Virtual Account BCA',
        'va_mandiri'    => 'Virtual Account Mandiri',
        'va_bni'        => 'Virtual Account BNI',
        'va_bjb'        => 'Virtual Account BJB',
        'va_bsi'        => 'Virtual Account BSI',
        'bank_transfer' => 'Transfer Bank BUMDes',
        'gopay'         => 'GoPay',
        'dana'          => 'DANA',
        'ovo'           => 'OVO',
        'shopeepay'     => 'ShopeePay',
        'linkaja'       => 'LinkAja',
    ];

    public function __construct(private readonly ResidentPaymentService $payments)
    {
    }

    /** Tampilkan pilihan metode pembayaran untuk tagihan yang dapat dibayar. */
    public function create(int $billId)
    {
        $user = $this->resident();
        $bill = $this->payments->payableBill($user, $billId);
        $existing = $this->payments->pendingPayment($user, $bill);

        if ($existing?->paid_at) {
            return redirect()->route('masyarakat.bills.show', $billId)
                ->with('success', 'Pembayaran Anda sedang menunggu konfirmasi bendahara.');
        }

        if ($existing) {
            return redirect()->route('masyarakat.payments.instruction', $existing->id);
        }

        return view('masyarakat.payments.create', [
            'bill' => $bill,
            'user' => $user,
            'paymentMethods' => self::PAYMENT_METHODS,
        ]);
    }

    /** Validasi pilihan metode lalu buat transaksi pembayaran. */
    public function store(Request $request)
    {
        $user = $this->resident();
        $data = $request->validate([
            'water_bill_id' => ['required', 'exists:water_bills,id'],
            'payment_method' => ['required', 'string', 'in:' . implode(',', array_keys(self::PAYMENT_METHODS))],
        ], [
            'water_bill_id.required' => 'Tagihan wajib dipilih.',
            'water_bill_id.exists' => 'Tagihan tidak ditemukan.',
            'payment_method.required' => 'Metode pembayaran wajib dipilih.',
        ]);

        $bill = $this->payments->payableBill($user, (int) $data['water_bill_id']);
        $existing = $this->payments->pendingPayment($user, $bill);

        if ($existing) {
            return $existing->paid_at
                ? redirect()->route('masyarakat.bills.show', $bill->id)
                    ->with('success', 'Pembayaran Anda sedang menunggu konfirmasi bendahara.')
                : redirect()->route('masyarakat.payments.instruction', $existing->id);
        }

        $payment = $this->payments->create($user, $bill, $data['payment_method']);

        return redirect()->route('masyarakat.payments.instruction', $payment->id);
    }

    /** Tampilkan instruksi pembayaran yang dimiliki masyarakat yang login. */
    public function instruction(int $id)
    {
        $user = $this->resident();
        $payment = $this->payments->ownedPayment($user, $id);

        return view('masyarakat.payments.instruction', [
            'payment' => $payment,
            'vaNumber' => $this->payments->virtualAccount($payment),
        ]);
    }

    /** Tandai simulasi pembayaran telah dikirim untuk konfirmasi Bendahara. */
    public function simulateSuccess(int $id)
    {
        $user = $this->resident();
        $billId = $this->payments->submit($user, $id);

        if ($billId === null) {
            $payment = $this->payments->ownedPayment($user, $id);

            return redirect()->route('masyarakat.bills.show', $payment->water_bill_id)
                ->with('error', 'Pembayaran ini sudah diproses.');
        }

        return redirect()->route('masyarakat.bills.show', $billId)
            ->with('success', 'Pembayaran berhasil dikirim dan sedang menunggu konfirmasi bendahara.');
    }

    /** Batalkan transaksi yang belum dikirim agar metode lain dapat dipilih. */
    public function cancel(int $id)
    {
        $billId = $this->payments->cancel($this->resident(), $id);

        return redirect()->route('masyarakat.bills.show', $billId)
            ->with('success', 'Pembayaran dibatalkan. Anda dapat memilih metode pembayaran lain.');
    }

    /** Tampilkan riwayat pembayaran masyarakat yang login. */
    public function history(Request $request)
    {
        $history = $this->payments->history($this->resident(), $request);

        return view('masyarakat.payments.history', [
            'payments' => $history['payments'],
            'paymentMethods' => self::PAYMENT_METHODS,
            'years' => $history['years'],
        ]);
    }

    private function resident(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->role === 'masyarakat', 403);

        return $user;
    }
}
