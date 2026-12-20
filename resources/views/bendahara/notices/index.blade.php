@extends('layouts.app')
@section('title', 'Riwayat Surat Tagihan')
@section('content')
<div class="space-y-6">
    @include('bendahara.rekap.tabs')
    <h1 class="text-3xl font-bold text-[#12345A]">Riwayat Surat Tagihan</h1>
    <p class="text-slate-500">Buat surat melalui rincian pelanggan pada <a class="text-[#1976D2] underline" href="{{ route('bendahara.rekap.tunggakan.index') }}">daftar tunggakan</a>.</p>
    @include('bendahara.notices.messages')
    <form method="GET" class="flex flex-wrap gap-3"><label for="status" class="self-center">Status surat</label><select id="status" name="status" class="rounded-xl border p-3"><option value="">Semua status</option value="draft" @selected(request('status') === 'draft')>Draf</option><option value="issued" @selected(request('status') === 'issued')>Diterbitkan</option></select><button class="rounded-xl bg-[#1976D2] px-5 py-3 text-white">Filter</button></form>
    <div class="overflow-x-auto rounded-2xl border bg-white"><table class="w-full text-left text-sm" dusk="notice-history">
        <thead class="bg-slate-50"><tr><th class="p-4">Tanggal / Nomor surat</th><th class="p-4">Pelanggan</th><th class="p-4">Total</th><th class="p-4">Status</th><th class="p-4">Aksi</th></tr></thead>
        <tbody class="divide-y">@forelse($notices as $notice)<tr>
            <td class="p-4">{{ $notice->letter_date->format('d/m/Y') }}<p class="mt-1 text-xs text-slate-500">{{ $notice->letter_number ?? 'Belum diterbitkan' }}</p></td>
            <td class="p-4">{{ $notice->customer_snapshot['name'] }}<p class="mt-1 text-xs text-slate-500">{{ $notice->customer_snapshot['customer_id'] }}</p></td>
            <td class="p-4 whitespace-nowrap">Rp {{ number_format($notice->total_amount, 2, ',', '.') }}</td><td class="p-4">{{ $notice->status === 'draft' ? 'Draf' : 'Diterbitkan' }}</td>
            <td class="p-4"><a dusk="notice-detail-{{ $notice->id }}" class="font-semibold text-[#1976D2]" href="{{ route('bendahara.rekap.surat.show', $notice) }}">Lihat Rincian</a></td>
        </tr>@empty<tr><td colspan="5" class="p-8 text-center text-slate-500">Belum ada surat tagihan yang sesuai.</td></tr>@endforelse</tbody>
    </table><div class="p-4">{{ $notices->links() }}</div></div>
</div>
@endsection
