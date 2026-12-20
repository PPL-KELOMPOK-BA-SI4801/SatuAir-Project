<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WaterBill;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ArrearsController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $asOf = today('Asia/Jakarta')->toDateString();
        $bills = $this->bills($filters, $asOf);
        $summary = $this->summary($bills);

        // Agregasi dilakukan sebelum pagination: satu baris untuk setiap pelanggan,
        // termasuk pelanggan yang mempunyai beberapa meter atau periode tunggakan.
        $perCustomer = (clone $bills)->select('water_bills.user_id')
            ->selectRaw('COUNT(*) as bill_count, SUM(total_amount) as total_amount, MIN(due_date) as oldest_due_date')
            ->groupBy('water_bills.user_id');
        $customers = User::query()
            ->joinSub($perCustomer, 'arrears', fn ($join) => $join->on('users.id', '=', 'arrears.user_id'))
            ->select('users.id', 'users.name', 'users.customer_id', 'arrears.bill_count', 'arrears.total_amount', 'arrears.oldest_due_date')
            ->orderBy('arrears.oldest_due_date')->orderBy('users.name')->orderBy('users.id')
            ->paginate(15)->appends($filters);

        return view('bendahara.arrears.index', compact('customers', 'summary', 'filters', 'asOf'));
    }

    public function show(Request $request, User $customer): View
    {
        abort_unless($customer->isMasyarakat(), 404);
        $filters = $this->filters($request);
        $asOf = today('Asia/Jakarta')->toDateString();
        $query = $this->bills($filters, $asOf)->where('water_bills.user_id', $customer->id);
        $summary = $this->summary($query);
        $listQuery = $filters + ['page' => max(1, $request->integer('list_page', 1))];
        $bills = $query->with(['waterMeter', 'payment'])
            ->orderBy('due_date')->orderBy('billing_period')->orderBy('id')
            ->paginate(15)->appends($filters + ['list_page' => $listQuery['page']]);

        return view('bendahara.arrears.show', compact('customer', 'bills', 'summary', 'filters', 'listQuery', 'asOf'));
    }

    private function filters(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'search' => ['bail', 'nullable', 'string', 'max:120', 'not_regex:/^\p{N}+$/u'],
            'period' => ['nullable', 'string', 'regex:/^(?!0000)\d{4}-(0[1-9]|1[0-2])$/'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'list_page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ], [
            'search.max' => 'Pencarian maksimal 120 karakter.',
            'search.string' => 'Pencarian harus berupa teks.',
            'search.not_regex' => 'Pencarian tidak boleh hanya angka. Gunakan nama atau ID pelanggan, misalnya CUST-00002.',
            'period.regex' => 'Periode harus berupa bulan dan tahun yang valid (YYYY-MM).',
            'period.string' => 'Periode harus berupa bulan dan tahun yang valid (YYYY-MM).',
            'page.*' => 'Nomor halaman tidak valid.',
            'list_page.*' => 'Nomor halaman daftar tidak valid.',
        ]);
        // Jangan kembali ke URL GET yang masih memuat filter tidak valid.
        if ($validator->fails()) {
            $redirect = $request->routeIs('bendahara.rekap.tunggakan.show')
                ? route('bendahara.rekap.tunggakan.show', $request->route('customer'))
                : route('bendahara.rekap.tunggakan.index');
            throw (new ValidationException($validator))->redirectTo($redirect);
        }
        $validated = $validator->validated();

        return array_filter([
            'search' => $validated['search'] ?? null,
            'period' => $validated['period'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    private function bills(array $filters, string $asOf): Builder
    {
        return WaterBill::query()->inArrears($asOf)
            ->when($filters['period'] ?? null, fn ($query, $period) => $query->byPeriod($period))
            ->whereHas('user', function (Builder $query) use ($filters) {
                $query->where('role', 'masyarakat');
                if (isset($filters['search'])) {
                    $search = '%'.$filters['search'].'%';
                    $query->where(fn (Builder $customer) => $customer->where('name', 'like', $search)
                        ->orWhere('customer_id', 'like', $search));
                }
            });
    }

    private function summary(Builder $bills): WaterBill
    {
        return (clone $bills)->selectRaw('COUNT(DISTINCT user_id) as customer_count, COUNT(*) as bill_count, COALESCE(SUM(total_amount), 0) as total_amount')
            ->firstOrFail();
    }
}
