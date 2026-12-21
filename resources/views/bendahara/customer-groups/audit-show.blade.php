@extends('layouts.app')
@section('title','Detail Audit Log Golongan')
@section('content')
<div class="app-shell py-6">
    <a href="{{ route('bendahara.customer-groups.audit') }}" class="text-sm text-blue-700">← Kembali ke Audit Log</a>
    <h1 class="text-2xl font-bold mt-3">Detail Audit Log Golongan</h1>
    <section class="bg-white rounded-xl border p-5 mt-5"><h2 class="font-bold">Data Pelanggan</h2><p class="mt-3">{{ $audit->user->name }} · {{ $audit->user->email }}</p><p class="text-sm text-slate-500">{{ $audit->user->customer_id }} · {{ $audit->user->waterMeters->first()?->meter_number ?? '—' }} · {{ $audit->user->waterMeters->first()?->area?->name ?? $audit->user->address ?? '—' }}</p></section>
    <div class="grid md:grid-cols-2 gap-4 mt-4">
        <section class="bg-white rounded-xl border p-5"><h2 class="font-bold">Sebelum</h2><p class="mt-3 font-semibold">{{ $audit->oldGroup->name }}</p><p>Abonemen Rp {{ number_format($audit->oldGroup->abonemen,0,',','.') }} · Admin Rp {{ number_format($audit->oldGroup->admin_fee,0,',','.') }}</p>@include('bendahara.customer-groups.tariff-table',['group'=>$audit->oldGroup])</section>
        <section class="bg-white rounded-xl border p-5"><h2 class="font-bold">Sesudah</h2><p class="mt-3 font-semibold">{{ $audit->newGroup->name }}</p><p>Abonemen Rp {{ number_format($audit->newGroup->abonemen,0,',','.') }} · Admin Rp {{ number_format($audit->newGroup->admin_fee,0,',','.') }}</p>@include('bendahara.customer-groups.tariff-table',['group'=>$audit->newGroup])</section>
    </div>
    <section class="bg-white rounded-xl border p-5 mt-4"><p>Berlaku mulai: <b>{{ $audit->effective_period->locale('id')->translatedFormat('F Y') }}</b></p><p>Dicatat oleh: <b>{{ $audit->changedBy->name }} (Bendahara)</b></p><p>Waktu: {{ $audit->changed_at->locale('id')->translatedFormat('d F Y H:i') }}</p><p class="mt-3">Alasan: {{ $audit->change_reason }}</p><span class="inline-block mt-3 rounded-full bg-green-100 text-green-800 px-3 py-1 text-sm">Berhasil dicatat</span><div class="mt-4"><a class="rounded-lg border px-4 py-2 inline-block" href="{{ route('bendahara.customer-groups.audit') }}">Kembali</a></div></section>
</div>
@endsection
