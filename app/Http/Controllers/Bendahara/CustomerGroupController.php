<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Controller;
use App\Models\CustomerGroupAuditLog;
use App\Models\CustomerGroupHistory;
use App\Models\TariffCategory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Throwable;

class CustomerGroupController extends Controller
{
    private function customer(User $user): User
    {
        Gate::authorize('manage', $user);
        if ($user->role !== 'masyarakat') {
            abort(response()->view('errors.customer-not-found', status: 404));
        }

        return $user;
    }

    public function edit(User $user)
    {
        $this->customer($user);
        $user->load(['waterMeters.area', 'tariffCategory.tariffs']);
        $current = $user->groupForPeriod(now()->startOfMonth()) ?? $user->tariffCategory;
        $groups = TariffCategory::with('tariffs')->where('is_active', true)->orderBy('code')->get();
        $groupPreviewData = $groups->keyBy('id')->map(fn ($group) => [
            'name' => $group->name,
            'code' => $group->code,
            'abonemen' => $group->abonemen,
            'admin' => $group->admin_fee,
            'tariffs' => $group->tariffs->map(fn ($tariff) => ['min' => $tariff->min_usage, 'max' => $tariff->max_usage, 'price' => $tariff->price_per_m3])->values(),
        ]);
        $histories = CustomerGroupHistory::with(['oldGroup', 'newGroup', 'changedBy'])->where('user_id', $user->id)->latest('effective_period')->latest('id')->get();

        return view('bendahara.customer-groups.edit', compact('user', 'current', 'groups', 'histories', 'groupPreviewData'));
    }

    public function store(Request $request, User $user)
    {
        $this->customer($user);
        $messages = [
            'new_group_id.required' => 'Golongan baru wajib dipilih.',
            'new_group_id.exists' => 'Golongan baru tidak valid.',
            'effective_period.required' => 'Periode mulai berlaku wajib diisi.',
            'effective_period.date_format' => 'Periode mulai berlaku wajib diisi.',
            'change_reason.required' => 'Alasan perubahan wajib diisi.',
            'change_reason.max' => 'Alasan perubahan maksimal 255 karakter.',
        ];
        $data = $request->validate([
            'new_group_id' => ['required', 'integer', Rule::exists('tariff_categories', 'id')->where('is_active', true)],
            'effective_period' => ['required', 'date_format:Y-m'],
            'change_reason' => ['required', 'string', 'max:255'],
        ], $messages);

        $effective = Carbon::createFromFormat('!Y-m', $data['effective_period'])->startOfMonth();
        $newGroup = TariffCategory::with('tariffs')->findOrFail($data['new_group_id']);
        $current = $user->groupForPeriod(now()->startOfMonth()) ?? $user->tariffCategory;
        if ($current && $newGroup->id === $current->id) {
            return back()->withInput()->withErrors(['new_group_id' => 'Golongan baru tidak boleh sama dengan golongan saat ini.']);
        }

        $latestHistory = CustomerGroupHistory::where('user_id', $user->id)->max('effective_period');
        $latestBill = $user->waterBills()->max('billing_period');
        $latestBillDate = $latestBill ? Carbon::createFromFormat('!Y-m', $latestBill) : null;
        if ($effective->lt(now()->startOfMonth()) || ($latestHistory && $effective->lte(Carbon::parse($latestHistory)->startOfMonth())) || ($latestBillDate && $effective->lte($latestBillDate))) {
            return back()->withInput()->withErrors(['effective_period' => 'Periode mulai berlaku harus setelah periode golongan terakhir dan periode tagihan yang sudah terbit.']);
        }

        try {
            DB::transaction(function () use ($user, $data, $effective, $newGroup) {
                $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                $previous = CustomerGroupHistory::where('user_id', $locked->id)->whereDate('effective_period', '<', $effective)->orderByDesc('effective_period')->lockForUpdate()->first();
                $oldGroup = $previous?->new_group_id ?? $locked->tariff_category_id;
                if (! $oldGroup || (int) $oldGroup === (int) $newGroup->id) {
                    throw new \RuntimeException('Golongan lama tidak tersedia atau sama dengan golongan baru.');
                }
                if ($previous) {
                    $previous->update(['end_period' => $effective->copy()->subMonth()->startOfMonth()->toDateString()]);
                }
                CustomerGroupHistory::create([
                    'user_id' => $locked->id, 'old_group_id' => $oldGroup, 'new_group_id' => $newGroup->id,
                    'effective_period' => $effective->toDateString(), 'end_period' => null,
                    'notes' => $data['change_reason'], 'changed_by' => auth()->id(),
                ]);
                CustomerGroupAuditLog::create([
                    'user_id' => $locked->id, 'old_group_id' => $oldGroup, 'new_group_id' => $newGroup->id,
                    'effective_period' => $effective->toDateString(), 'change_reason' => $data['change_reason'],
                    'changed_by' => auth()->id(), 'changed_at' => now(),
                ]);
                if ($effective->lte(now()->startOfMonth())) {
                    $locked->update(['tariff_category_id' => $newGroup->id]);
                }
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->withErrors(['save' => 'Perubahan golongan gagal disimpan. Tidak ada data yang berubah.']);
        }

        return redirect()->route('bendahara.customer-groups.edit', $user)->with('success', 'Golongan berhasil diperbarui dan tercatat di riwayat.');
    }

    public function cancel(User $user, CustomerGroupHistory $history)
    {
        $this->customer($user);
        abort_unless((int) $history->user_id === (int) $user->id, 404);
        abort_if($history->effective_period->lte(now()->startOfMonth()), 403, 'Riwayat yang sudah berlaku tidak dapat dihapus.');
        DB::transaction(function () use ($history) {
            $userId = $history->user_id;
            $effective = $history->effective_period->copy();
            $history->delete();
            $previous = CustomerGroupHistory::where('user_id', $userId)->whereDate('effective_period', '<', $effective)->orderByDesc('effective_period')->first();
            $next = CustomerGroupHistory::where('user_id', $userId)->whereDate('effective_period', '>', $effective)->orderBy('effective_period')->first();
            if ($previous) {
                $previous->update(['end_period' => $next?->effective_period->copy()->subMonth()->startOfMonth()->toDateString()]);
            }
        });

        return back()->with('success', 'Perubahan golongan yang belum berlaku berhasil dibatalkan.');
    }

    public function audit(Request $request)
    {
        Gate::authorize('manage', auth()->user());
        $query = CustomerGroupAuditLog::with(['user', 'oldGroup', 'newGroup', 'changedBy'])->latest('changed_at');
        if ($request->filled('customer')) {
            $query->whereHas('user', fn ($q) => $q->where('name', 'like', '%'.$request->customer.'%')->orWhere('customer_id', 'like', '%'.$request->customer.'%'));
        }
        if ($request->filled('changed_by')) {
            $query->where('changed_by', $request->changed_by);
        }
        if ($request->filled('from')) {
            $query->whereDate('changed_at', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('changed_at', '<=', $request->to);
        }
        $logs = $query->paginate(10)->withQueryString();
        $actors = User::where('role', 'bendahara')->orderBy('name')->get();

        return view('bendahara.customer-groups.audit', compact('logs', 'actors'));
    }

    public function auditShow(CustomerGroupAuditLog $audit)
    {
        Gate::authorize('manage', auth()->user());
        $audit->load(['user.waterMeters.area', 'oldGroup.tariffs', 'newGroup.tariffs', 'changedBy']);

        return view('bendahara.customer-groups.audit-show', compact('audit'));
    }

    public function historyShow(User $user, CustomerGroupHistory $history)
    {
        $this->customer($user);
        abort_unless((int) $history->user_id === (int) $user->id, 404);
        $history->load(['oldGroup.tariffs', 'newGroup.tariffs', 'changedBy']);
        $bills = $user->waterBills()->with('customerGroup')->orderBy('billing_period')->get();

        return view('bendahara.customer-groups.history-show', compact('user', 'history', 'bills'));
    }
}
