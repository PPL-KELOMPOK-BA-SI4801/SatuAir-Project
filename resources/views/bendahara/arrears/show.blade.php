@extends('layouts.app')
@section('title', 'Rincian Tunggakan Pelanggan')
@section('content')
<div class="space-y-6">
    @include('bendahara.rekap.tabs')
    @if($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700" role="alert">
            <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    <a href="{{ route('bendahara.rekap.tunggakan.index', $listQuery) }}" class="inline-block text-sm font-semibold text-[#1976D2] hover:underline" dusk="arrears-back">← Daftar tunggakan</a>
    <div>
        <h1 class="text-2xl sm:text-3xl font-bold text-[#12345A]">Rincian Tunggakan Pelanggan</h1>
        <p class="mt-2 text-slate-500">Tagihan belum lunas dengan jatuh tempo sebelum {{ \Carbon\Carbon::parse($asOf)->locale('id')->translatedFormat('d F Y') }}.</p>
    </div>
    <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6" aria-label="Identitas pelanggan">
        <h2 class="text-xl font-bold text-[#12345A]">{{ $customer->name }}</h2>
        <dl class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
            <div><dt class="text-slate-500">ID pelanggan</dt><dd class="mt-1 font-semibold">{{ $customer->customer_id ?? 'Belum tersedia' }}</dd></div>
            <div><dt class="text-slate-500">No. HP</dt><dd class="mt-1">{{ $customer->phone ?: 'Belum tersedia' }}</dd></div>
            <div><dt class="text-slate-500">Alamat</dt><dd class="mt-1">{{ $customer->address ?: 'Belum tersedia' }}</dd></div>
        </dl>
    </section>
    @if($summary->bill_count > 0)
        <a href="{{ route('bendahara.rekap.surat.create', $customer) }}" dusk="notice-create" class="inline-block rounded-xl bg-[#1976D2] px-5 py-3 font-semibold text-white">Buat Surat Tagihan</a>
    @endif
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5"><p class="text-sm text-slate-500">Tagihan menunggak</p><p class="mt-2 text-2xl font-bold text-[#12345A]" dusk="arrears-bill-count">{{ number_format($summary->bill_count, 0, ',', '.') }}</p></div>
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5"><p class="text-sm text-amber-800">Total tunggakan pelanggan</p><p class="mt-2 text-2xl font-bold text-amber-800" dusk="arrears-total">Rp {{ number_format($summary->total_amount, 2, ',', '.') }}</p></div>
    </div>
    <p class="text-sm text-slate-500">Periode: <strong>{{ $filters['period'] ?? 'Semua periode' }}</strong>. Ringkasan mencakup semua halaman rincian sesuai filter.</p>
    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm" dusk="arrears-bills">
                <caption class="sr-only">Rincian tagihan menunggak milik {{ $customer->name }}</caption>
                <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr>
                    <th scope="col" class="p-4">Periode / No. tagihan</th><th scope="col" class="p-4">Nomor meter</th><th scope="col" class="p-4">Jatuh tempo</th><th scope="col" class="p-4 text-right">Nominal</th><th scope="col" class="p-4">Status</th><th scope="col" class="p-4">Pembayaran terakhir</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($bills as $bill)
                    <tr>
                        <td class="p-4"><p class="font-semibold text-[#12345A]">{{ $bill->billing_period }}</p><p class="mt-1 text-xs text-slate-500">#{{ $bill->id }}</p></td>
                        <td class="p-4">{{ $bill->waterMeter?->meter_number ?? 'Tidak tersedia' }}</td>
                        <td class="p-4 whitespace-nowrap">{{ $bill->due_date->format('d/m/Y') }}</td>
                        <td class="p-4 text-right whitespace-nowrap font-semibold">Rp {{ number_format($bill->total_amount, 2, ',', '.') }}</td>
                        <td class="p-4"><span class="inline-block rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">Menunggak</span></td>
                        <td class="p-4 text-xs text-slate-600">
                            @if(!$bill->payment)Belum ada pembayaran
                            @else
                                {{ match($bill->payment->status) { 'pending' => $bill->payment->paid_at ? 'Menunggu verifikasi' : 'Menunggu pembayaran', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan', 'verified' => 'Terverifikasi', default => 'Belum lunas' } }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-8 text-center text-slate-500" dusk="arrears-empty">{{ $filters ? 'Tidak ada tunggakan yang sesuai dengan pencarian.' : 'Pelanggan ini tidak memiliki tunggakan.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4">{{ $bills->links() }}</div>
    </div>
</div>
@endsection
