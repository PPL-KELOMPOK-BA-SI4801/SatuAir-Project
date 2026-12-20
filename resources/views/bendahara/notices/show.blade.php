@extends('layouts.app')
@section('title', 'Rincian Surat Tagihan')
@section('content')
@include('bendahara.notices.styles')
<div class="space-y-6">
    @include('bendahara.rekap.tabs')
    <a href="{{ route('bendahara.rekap.surat.index') }}" class="text-[#1976D2]">← Riwayat surat</a>
    <h1 class="text-3xl font-bold text-[#12345A]">Rincian Surat Tagihan</h1>
    @include('bendahara.notices.messages')
    <div class="rounded-xl bg-blue-50 p-4" dusk="notice-status">Status: <strong>{{ $notice->status === 'draft' ? 'Draf' : 'Diterbitkan' }}</strong> · {{ $notice->status === 'draft' ? 'Periksa identitas, rincian, dan total sebelum menerbitkan.' : 'Arsip surat dikunci. Cetak ulang menggunakan isi saat penerbitan.' }}</div>
    <div class="flex flex-wrap items-center gap-3">
        @if($notice->status === 'draft')
            <a dusk="notice-edit" href="{{ route('bendahara.rekap.surat.edit', $notice) }}" class="rounded-xl border bg-white px-5 py-3">Edit Draf</a>
            <form method="POST" action="{{ route('bendahara.rekap.surat.issue', $notice) }}">@csrf<input type="hidden" name="version" value="{{ $notice->version }}"><button dusk="notice-issue" class="rounded-xl bg-[#1976D2] px-5 py-3 font-semibold text-white">Terbitkan dan Cetak</button></form>
            <form method="POST" action="{{ route('bendahara.rekap.surat.destroy', $notice) }}" onsubmit="return confirm('Hapus draf surat beserta rinciannya secara permanen? Tagihan pelanggan tidak dihapus.')">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $notice->version }}"><button dusk="notice-cancel" class="rounded-xl border border-red-200 px-5 py-3 text-red-700">Batalkan Draf</button></form>
        @else
            <a dusk="notice-reprint" href="{{ route('bendahara.rekap.surat.print', $notice) }}" class="rounded-xl bg-[#1976D2] px-5 py-3 font-semibold text-white">Cetak Ulang</a>
        @endif
    </div>
    <div class="overflow-x-auto rounded-2xl border">@include('bendahara.notices.document')</div>
</div>
@endsection
