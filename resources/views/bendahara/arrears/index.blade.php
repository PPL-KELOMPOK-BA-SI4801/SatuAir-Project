@extends('layouts.app')
@section('title', 'Daftar Tunggakan Pelanggan')
@section('content')
<div class="space-y-6">
    @include('bendahara.rekap.tabs')
    <div>
        <h1 class="text-2xl sm:text-3xl font-bold text-[#12345A]">Daftar Tunggakan Pelanggan</h1>
        <p class="mt-2 text-slate-500">Tagihan belum lunas dengan jatuh tempo sebelum {{ \Carbon\Carbon::parse($asOf)->locale('id')->translatedFormat('d F Y') }}.</p>
        <p class="mt-1 text-sm text-slate-500">Pembayaran yang menunggu verifikasi tetap tercatat sebagai tunggakan sampai tagihan dinyatakan lunas.</p>
    </div>

    <form id="arrears-filter-form" method="GET" action="{{ route('bendahara.rekap.tunggakan.index') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-4 rounded-2xl border border-slate-200 bg-white p-5" aria-label="Filter tunggakan">
        <div>
            <label for="arrears-search" class="text-sm font-medium text-slate-600">Nama atau ID pelanggan</label>
            <input id="arrears-search" name="search" value="{{ is_string(old('search', $filters['search'] ?? '')) ? old('search', $filters['search'] ?? '') : '' }}" aria-describedby="arrears-search-error" placeholder="Cari nama atau CUST-00001" class="mt-2 w-full rounded-xl border border-slate-200 p-3 text-sm" dusk="arrears-search">
            <p id="arrears-search-error" dusk="arrears-search-error" class="mt-2 text-sm text-red-600" role="alert" @if(!$errors->has('search')) hidden @endif>{{ $errors->first('search') }}</p>
        </div>
        <div>
            <label for="arrears-period" class="text-sm font-medium text-slate-600">Periode tagihan</label>
            <input id="arrears-period" type="month" name="period" value="{{ $filters['period'] ?? '' }}" class="mt-2 w-full rounded-xl border border-slate-200 p-3 text-sm" dusk="arrears-period">
            @error('period')<p class="mt-2 text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="flex items-end gap-4">
            <button class="rounded-xl bg-[#1976D2] px-5 py-3 text-sm font-semibold text-white hover:bg-blue-700" dusk="arrears-filter">Filter</button>
            <a href="{{ route('bendahara.rekap.tunggakan.index') }}" class="py-3 text-sm font-semibold text-[#1976D2]" dusk="arrears-reset">Reset</a>
        </div>
        @error('page')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        @error('list_page')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
    </form>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5"><p class="text-sm text-slate-500">Pelanggan menunggak</p><p class="mt-2 text-2xl font-bold text-[#12345A]" dusk="arrears-customer-count">{{ number_format($summary->customer_count, 0, ',', '.') }}</p></div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5"><p class="text-sm text-slate-500">Tagihan menunggak</p><p class="mt-2 text-2xl font-bold text-[#12345A]" dusk="arrears-bill-count">{{ number_format($summary->bill_count, 0, ',', '.') }}</p></div>
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5"><p class="text-sm text-amber-800">Total tunggakan</p><p class="mt-2 text-2xl font-bold text-amber-800" dusk="arrears-total">Rp {{ number_format($summary->total_amount, 2, ',', '.') }}</p></div>
    </div>
    <p class="text-sm text-slate-500">Ringkasan mencakup seluruh hasil filter, termasuk halaman berikutnya.</p>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm" dusk="arrears-customers">
                <caption class="sr-only">Pelanggan dengan tagihan melewati jatuh tempo sesuai filter</caption>
                <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr>
                    <th scope="col" class="p-4">Pelanggan</th><th scope="col" class="p-4 text-right">Jumlah tagihan</th><th scope="col" class="p-4">Jatuh tempo terlama</th><th scope="col" class="p-4 text-right">Total tunggakan</th><th scope="col" class="p-4">Aksi</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($customers as $customer)
                    <tr>
                        <td class="p-4"><p class="font-semibold text-[#12345A]">{{ $customer->name }}</p><p class="mt-1 text-xs text-slate-500">{{ $customer->customer_id ?? 'ID pelanggan belum tersedia' }}</p></td>
                        <td class="p-4 text-right">{{ $customer->bill_count }}</td>
                        <td class="p-4 whitespace-nowrap">{{ \Carbon\Carbon::parse($customer->oldest_due_date)->format('d/m/Y') }}</td>
                        <td class="p-4 text-right whitespace-nowrap font-semibold text-[#12345A]">Rp {{ number_format($customer->total_amount, 2, ',', '.') }}</td>
                        <td class="p-4"><a href="{{ route('bendahara.rekap.tunggakan.show', ['customer' => $customer->id] + $filters + ['list_page' => $customers->currentPage()]) }}" class="font-semibold text-[#1976D2] hover:underline" aria-label="Rincian tunggakan {{ $customer->name }}" dusk="arrears-detail-{{ $customer->id }}">Rincian</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="p-8 text-center text-slate-500" dusk="arrears-empty">{{ $filters ? 'Tidak ada tunggakan yang sesuai dengan pencarian.' : 'Tidak ada pelanggan yang memiliki tunggakan.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4">{{ $customers->links() }}</div>
    </div>
</div>
<script>
(() => {
    const form = document.getElementById('arrears-filter-form');
    const input = document.getElementById('arrears-search');
    const error = document.getElementById('arrears-search-error');
    const validate = () => {
        const value = input.value.trim();
        let message = '';
        if ([...value].length > 120) message = 'Pencarian maksimal 120 karakter.';
        else if (/^\p{N}+$/u.test(value)) message = 'Pencarian tidak boleh hanya angka. Gunakan nama atau ID pelanggan, misalnya CUST-00002.';
        error.textContent = message;
        error.hidden = !message;
        input.setAttribute('aria-invalid', String(Boolean(message)));
        return !message;
    };
    input.addEventListener('input', validate);
    form.addEventListener('submit', event => { if (!validate()) { event.preventDefault(); input.focus(); } });
})();
</script>
@endsection
