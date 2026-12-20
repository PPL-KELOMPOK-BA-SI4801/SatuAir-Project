@extends('layouts.app')
@section('title', $notice->exists ? 'Edit Draf Surat Tagihan' : 'Buat Surat Tagihan')
@section('content')
<div class="space-y-6">
    @include('bendahara.rekap.tabs')
    <h1 class="text-3xl font-bold text-[#12345A]">{{ $notice->exists ? 'Edit Draf Surat Tagihan' : 'Buat Surat Tagihan' }}</h1>
    @include('bendahara.notices.messages')
    <section class="rounded-2xl border bg-white p-6">
        <h2 class="text-xl font-bold">{{ $customer->name }} · {{ $customer->customer_id }}</h2>
        <p class="mt-2 text-slate-500">{{ $customer->address ?: 'Alamat belum tersedia' }}</p>
        <p class="mt-3 text-sm text-slate-500">Pilih tagihan yang akan dicantumkan. Nominal mengikuti data tagihan dan tidak dapat diubah melalui surat.</p>
    </section>
    @if($unavailable)
        <div role="alert" class="rounded-xl bg-amber-50 p-4 text-amber-900">Sebagian tagihan pada draf sudah tidak memenuhi syarat. Periksa pilihan dan simpan ulang draf sebelum menerbitkan.</div>
    @endif
    <form id="notice-form" method="POST" action="{{ $notice->exists ? route('bendahara.rekap.surat.update', $notice) : route('bendahara.rekap.surat.store', $customer) }}" class="space-y-6">
        @csrf
        @if($notice->exists) @method('PATCH') <input type="hidden" name="version" value="{{ old('version', $notice->version) }}"> @endif
        <div class="overflow-x-auto rounded-2xl border bg-white">
            <table class="w-full text-left text-sm" dusk="notice-bills">
                <thead class="bg-slate-50"><tr><th class="p-4">Pilih</th><th class="p-4">Periode / Tagihan</th><th class="p-4">Jatuh tempo</th><th class="p-4 text-right">Nominal</th></tr></thead>
                <tbody class="divide-y">
                @forelse($bills as $bill)
                    <tr><td class="p-4"><input type="checkbox" id="bill-{{ $bill->id }}" name="bill_ids[]" value="{{ $bill->id }}" dusk="notice-bill-{{ $bill->id }}" data-amount="{{ str_replace('.', '', $bill->total_amount) }}" @checked(in_array($bill->id, $selected)) aria-label="Pilih tagihan {{ $bill->billing_period }} nomor {{ $bill->id }}"></td>
                    <td class="p-4"><label for="bill-{{ $bill->id }}">{{ $bill->billing_period }} · #{{ $bill->id }}</label></td><td class="p-4">{{ $bill->due_date->format('d/m/Y') }}</td><td class="p-4 text-right whitespace-nowrap">Rp {{ number_format($bill->total_amount, 2, ',', '.') }}</td></tr>
                @empty
                    <tr><td colspan="4" class="p-6 text-center text-slate-500">Pelanggan tidak memiliki tagihan yang memenuhi syarat tunggakan.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <section class="space-y-5 rounded-2xl border bg-white p-6">
            <div><label for="letter_date" class="block font-semibold">Tanggal surat</label><input id="letter_date" name="letter_date" type="date" required value="{{ old('letter_date', $notice->letter_date->toDateString()) }}" class="mt-2 rounded-xl border p-3"></div>
            <div><label for="notes" class="block font-semibold">Catatan tambahan <span class="font-normal text-slate-500">(opsional, maksimal 1.000 karakter)</span></label><textarea id="notes" name="notes" maxlength="1000" rows="3" class="mt-2 w-full rounded-xl border p-3">{{ old('notes', $notice->notes) }}</textarea></div>
            <div class="rounded-xl bg-blue-50 p-4"><p class="text-sm text-slate-500">Total tagihan terpilih</p><p id="notice-total" dusk="notice-total" class="mt-1 text-2xl font-bold text-[#1976D2]">Rp 0,00</p></div>
            <div class="flex flex-wrap gap-3"><button type="submit" dusk="notice-save" @disabled($bills->isEmpty()) class="rounded-xl bg-[#1976D2] px-5 py-3 font-semibold text-white disabled:opacity-50">{{ $notice->exists ? 'Simpan Perubahan' : 'Simpan Draf' }}</button>
                <a href="{{ $notice->exists ? route('bendahara.rekap.surat.show', $notice) : route('bendahara.rekap.tunggakan.show', $customer) }}" class="rounded-xl border px-5 py-3">Kembali</a></div>
        </section>
    </form>
</div>
<script>
(() => {
    const form = document.getElementById('notice-form');
    const update = () => {
        const cents = [...form.querySelectorAll('[data-amount]:checked')].reduce((sum, el) => sum + Number(el.dataset.amount), 0);
        document.getElementById('notice-total').textContent = 'Rp ' + (cents / 100).toLocaleString('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    };
    form.addEventListener('change', update); update();
})();
</script>
@endsection
