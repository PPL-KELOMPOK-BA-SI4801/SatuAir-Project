<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Controller;
use App\Models\BillingNotice;
use App\Models\User;
use App\Models\WaterBill;
use App\Services\BillingNoticeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BillingNoticeController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['status' => ['nullable', 'in:draft,issued'], 'page' => ['nullable', 'integer', 'min:1']]);
        $notices = BillingNotice::query()->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(15)->withQueryString();

        return view('bendahara.notices.index', compact('notices'));
    }

    public function create(User $customer): View
    {
        abort_unless($customer->isMasyarakat(), 404);

        return $this->form($customer, new BillingNotice(['letter_date' => today('Asia/Jakarta'), 'status' => 'draft']));
    }

    public function store(Request $request, User $customer, BillingNoticeService $service): RedirectResponse
    {
        $notice = $service->create($customer->id, $this->input($request), $request->user());

        return redirect()->route('bendahara.rekap.surat.show', $notice)->with('success', 'Draf surat berhasil disimpan. Periksa isi surat sebelum menerbitkan.');
    }

    public function show(BillingNotice $notice): View
    {
        return view('bendahara.notices.show', ['notice' => $notice->load('items')]);
    }

    public function edit(BillingNotice $notice): View
    {
        abort_unless($notice->status === 'draft', 409, 'Surat terbit tidak dapat diedit.');

        return $this->form($notice->customer, $notice->load('items'));
    }

    public function update(Request $request, BillingNotice $notice, BillingNoticeService $service): RedirectResponse
    {
        $service->update($notice->id, $this->input($request, true), $request->user());

        return redirect()->route('bendahara.rekap.surat.show', $notice)->with('success', 'Draf surat berhasil diperbarui.');
    }

    public function destroy(Request $request, BillingNotice $notice, BillingNoticeService $service): RedirectResponse
    {
        $input = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $service->cancel($notice->id, $input['version'], $request->user());

        return redirect()->route('bendahara.rekap.surat.index')->with('success', 'Draf surat berhasil dibatalkan dan dihapus permanen beserta rinciannya. Tagihan pelanggan tetap tersimpan.');
    }

    public function issue(Request $request, BillingNotice $notice, BillingNoticeService $service): RedirectResponse
    {
        $input = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $service->issue($notice->id, $input['version'], $request->user());

        return redirect()->route('bendahara.rekap.surat.print', $notice);
    }

    public function print(BillingNotice $notice): View
    {
        abort_unless($notice->status === 'issued', 409, 'Terbitkan surat sebelum mencetak.');

        return view('bendahara.notices.print', ['notice' => $notice->load('items')]);
    }

    private function form(User $customer, BillingNotice $notice): View
    {
        $bills = WaterBill::query()->inArrears()->where('user_id', $customer->id)->orderBy('due_date')->orderBy('id')->get();
        $selected = old('bill_ids', $notice->exists ? $notice->items->pluck('water_bill_id')->all() : []);
        $selected = is_array($selected) ? $selected : [];
        $unavailable = array_diff($notice->exists ? $notice->items->pluck('water_bill_id')->all() : [], $bills->pluck('id')->all());

        return view('bendahara.notices.form', compact('customer', 'notice', 'bills', 'selected', 'unavailable'));
    }

    private function input(Request $request, bool $editing = false): array
    {
        return $request->validate([
            'letter_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:9999-12-31'],
            'notes' => ['nullable', 'string', 'max:1000'], 'bill_ids' => ['required', 'array', 'min:1', 'max:500'],
            'bill_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'version' => [$editing ? 'required' : 'nullable', 'integer', 'min:1'],
        ], [
            'letter_date.required' => 'Tanggal surat wajib diisi.', 'letter_date.date_format' => 'Tanggal surat tidak valid.',
            'bill_ids.required' => 'Pilih minimal satu tagihan.', 'bill_ids.min' => 'Pilih minimal satu tagihan.',
            'bill_ids.*.distinct' => 'Tagihan tidak boleh dipilih berulang.', 'notes.max' => 'Catatan maksimal 1.000 karakter.',
        ]);
    }
}
