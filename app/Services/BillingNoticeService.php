<?php

namespace App\Services;

use App\Models\BillingNotice;
use App\Models\User;
use App\Models\WaterBill;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillingNoticeService
{
    public function create(int $customerId, array $input, User $actor): BillingNotice
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($customerId, $input, $actor) {
            $customer = User::lockForUpdate()->findOrFail($customerId);
            abort_unless($customer->isMasyarakat(), 404);
            $items = $this->selectedItems($customerId, $input['bill_ids']);
            $notice = BillingNotice::create([
                'user_id' => $customerId, 'letter_date' => $input['letter_date'], 'notes' => $input['notes'] ?? null,
                'status' => 'draft', 'customer_snapshot' => $this->customerSnapshot($customer),
                'organization_snapshot' => $this->organization(), 'total_amount' => $this->total($items),
                'created_by' => $actor->id,
            ]);
            $notice->items()->createMany($items);

            return $notice;
        }, 3);
    }

    public function update(int $id, array $input, User $actor): BillingNotice
    {
        return $this->mutate($id, $input['version'], $actor, function ($notice, $customer) use ($input) {
            $items = $this->selectedItems($customer->id, $input['bill_ids']);
            $notice->update([
                'letter_date' => $input['letter_date'], 'notes' => $input['notes'] ?? null,
                'customer_snapshot' => $this->customerSnapshot($customer), 'organization_snapshot' => $this->organization(),
                'total_amount' => $this->total($items), 'version' => $notice->version + 1,
            ]);
            $notice->items()->delete();
            $notice->items()->createMany($items);

            return $notice;
        });
    }

    public function cancel(int $id, int $version, User $actor): BillingNotice
    {
        return $this->mutate($id, $version, $actor, function ($notice) {
            // Hanya draf yang lolos pemeriksaan status/versi boleh dihapus permanen.
            // Foreign key cascade menghapus rincian surat, bukan water_bills.
            $notice->forceDelete();

            return $notice;
        });
    }

    public function issue(int $id, int $version, User $actor): BillingNotice
    {
        return $this->mutate($id, $version, $actor, function ($notice, $customer) use ($actor) {
            $saved = $notice->items()->get()->map(fn ($item) => [
                'water_bill_id' => $item->water_bill_id, 'billing_period' => $item->billing_period,
                'due_date' => $item->due_date->toDateString(), 'amount' => $item->amount,
            ])->all();
            $current = $this->selectedItems($customer->id, array_column($saved, 'water_bill_id'));
            if ($saved !== $current || $notice->total_amount !== $this->total($current)
                || $notice->customer_snapshot != $this->customerSnapshot($customer)
                || $notice->organization_snapshot != $this->organization()) {
                $this->fail('Data surat atau tagihan berubah. Edit dan simpan draf dengan data terbaru sebelum menerbitkan.');
            }
            // ID database bersifat unik; tidak memakai MAX(nomor) + 1 yang rentan balapan.
            $notice->update([
                'status' => 'issued', 'letter_number' => sprintf('%06d/ST/SATUAIR/%s', $notice->id, now('Asia/Jakarta')->year),
                'issued_by' => $actor->id, 'issuer_name' => $actor->name, 'issued_at' => now(),
                'version' => $notice->version + 1,
            ]);

            return $notice;
        });
    }

    private function mutate(int $id, int $version, User $actor, callable $operation): BillingNotice
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($id, $version, $operation) {
            // Semua mutasi mengunci pelanggan, surat, lalu tagihan dalam urutan tetap.
            $customerId = BillingNotice::findOrFail($id)->user_id;
            $customer = User::lockForUpdate()->findOrFail($customerId);
            $notice = BillingNotice::lockForUpdate()->findOrFail($id);
            if ($notice->status !== 'draft') {
                $this->fail('Surat sudah diterbitkan. Surat terbit tidak dapat diubah atau dibatalkan.');
            }
            if ($notice->version !== $version) {
                $this->fail('Draf berubah sejak halaman dibuka. Muat ulang sebelum melanjutkan.');
            }

            return $operation($notice, $customer);
        }, 3);
    }

    private function selectedItems(int $customerId, array $ids): array
    {
        $ids = array_map('intval', $ids);
        if (! $ids || count($ids) !== count(array_unique($ids))) {
            $this->fail('Pilih minimal satu tagihan tanpa pilihan berulang.');
        }
        $bills = WaterBill::query()->inArrears()->where('user_id', $customerId)->whereIn('id', $ids)
            ->orderBy('id')->lockForUpdate()->get();
        if ($bills->count() !== count($ids)) {
            $this->fail('Tagihan tidak tersedia, sudah lunas, berubah, atau bukan milik pelanggan ini. Edit dan simpan ulang draf.');
        }

        return $bills->map(fn ($bill) => [
            'water_bill_id' => $bill->id, 'billing_period' => $bill->billing_period,
            'due_date' => $bill->due_date->toDateString(), 'amount' => $bill->total_amount,
        ])->all();
    }

    private function total(array $items): string
    {
        // Aritmetika dalam satuan sen menjaga ketelitian uang tanpa penjumlahan float.
        $cents = 0;
        foreach ($items as $item) {
            if (! preg_match('/^\d{1,10}\.\d{2}$/', $item['amount'])) {
                $this->fail('Nominal tagihan tidak valid.');
            }
            [$whole, $fraction] = explode('.', $item['amount']);
            $amount = ((int) $whole * 100) + (int) $fraction;
            if ($amount < 0) {
                $this->fail('Nominal tagihan tidak valid.');
            }
            $cents += $amount;
        }

        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function customerSnapshot(User $customer): array
    {
        return ['name' => $customer->name, 'customer_id' => $customer->customer_id, 'address' => $customer->address];
    }

    private function organization(): array
    {
        $organization = config('billing_notices.organization');
        if (trim($organization['name'] ?? '') === '') {
            $this->fail('Nama BUMDes untuk kop surat belum dikonfigurasi.');
        }

        return $organization;
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->role === 'bendahara' && $actor->status === 'active' && $actor->hasPermission('finance.manage'), 403);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['notice' => $message]);
    }
}
