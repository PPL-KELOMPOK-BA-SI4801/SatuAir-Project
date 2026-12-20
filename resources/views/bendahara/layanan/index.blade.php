@extends('layouts.app')

@section('title', 'Pengelolaan Layanan Pelanggan')

@section('content')
<div class="space-y-6"
     x-data="{
        open: false,
        item: {},
        pilih(data) { this.item = data; this.open = true; },
        tutup() { this.open = false; }
     }"
     x-on:keydown.escape.window="tutup()">

    {{-- Header --}}
    <div class="bg-gradient-to-r from-[#12345A] to-[#1976D2] rounded-2xl p-6 sm:p-8 text-white shadow-sm">
        <p class="text-xs uppercase tracking-wider text-blue-200 mb-1">Layanan Air Bersih BUMDes</p>
        <h1 class="text-2xl font-bold">Pengelolaan Layanan Pelanggan</h1>
        <p class="text-blue-100 text-sm mt-1">Kelola pemutusan dan penyambungan kembali layanan air pelanggan</p>
    </div>

    {{-- Ringkasan status --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-100">
            <span class="text-xs font-bold uppercase text-slate-600 block mb-2">Total Pelanggan</span>
            <p class="text-2xl font-extrabold text-[#12345A]">{{ $totalPelanggan }}</p>
        </div>
        <div class="bg-white rounded-2xl p-5 shadow-sm border border-emerald-100">
            <span class="text-xs font-bold uppercase text-emerald-700 block mb-2">Layanan Aktif</span>
            <p class="text-2xl font-extrabold text-emerald-600" data-testid="total-aktif">{{ $totalAktif }}</p>
        </div>
        <div class="bg-white rounded-2xl p-5 shadow-sm border border-red-100">
            <span class="text-xs font-bold uppercase text-red-700 block mb-2">Layanan Terputus</span>
            <p class="text-2xl font-extrabold text-red-600" data-testid="total-terputus">{{ $totalTerputus }}</p>
        </div>
    </div>

    {{-- Pencarian & filter --}}
    <div class="bg-white rounded-2xl p-5 shadow-sm border border-gray-100">
        <form method="GET" action="{{ route('bendahara.layanan.index') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3">
            <div class="sm:col-span-2">
                <label for="search" class="block text-xs font-semibold text-gray-600 mb-1">Cari Pelanggan</label>
                <input type="text" id="search" name="search" value="{{ request('search') }}"
                       placeholder="Nama, ID pelanggan, atau nomor meter"
                       class="h-11 w-full rounded-xl border border-gray-200 bg-white focus:border-[#1976D2] focus:ring-1 focus:ring-[#1976D2] px-3 text-sm">
            </div>
            <div>
                <label for="status" class="block text-xs font-semibold text-gray-600 mb-1">Status Layanan</label>
                <select id="status" name="status" class="h-11 w-full appearance-none rounded-xl border border-gray-200 bg-white focus:border-[#1976D2] focus:ring-1 focus:ring-[#1976D2] pl-3 pr-9 text-sm" style="background-image:url('data:image/svg+xml;utf8,<svg xmlns=%22http://www.w3.org/2000/svg%22 fill=%22none%22 viewBox=%220 0 20 20%22><path stroke=%22%236b7280%22 stroke-linecap=%22round%22 stroke-linejoin=%22round%22 stroke-width=%221.5%22 d=%22m6 8 4 4 4-4%22/></svg>');background-repeat:no-repeat;background-position:right 0.75rem center;background-size:1.1rem">
                    <option value="">Semua Status</option>
                    <option value="active" @selected(request('status') === 'active')>Aktif</option>
                    <option value="disconnected" @selected(request('status') === 'disconnected')>Terputus</option>
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="h-11 flex-1 inline-flex items-center justify-center px-4 bg-[#1976D2] hover:bg-[#1565C0] text-white text-sm font-semibold rounded-xl transition">Cari</button>
                <a href="{{ route('bendahara.layanan.index') }}" class="h-11 flex-1 inline-flex items-center justify-center px-4 border border-gray-200 bg-white text-gray-600 hover:bg-gray-50 text-sm font-semibold rounded-xl transition">Reset</a>
            </div>
        </form>
    </div>

    {{-- Daftar pelanggan --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="p-6 border-b border-gray-100">
            <h2 class="text-lg font-bold text-[#12345A]">Daftar Pelanggan</h2>
            <p class="text-xs text-gray-500">Status layanan setiap sambungan air pelanggan</p>
        </div>

        @if($meters->isEmpty())
            @if($isFiltered)
                <x-empty-state title="Data pelanggan tidak ditemukan"
                               message="Tidak ada pelanggan yang sesuai dengan pencarian. Coba kata kunci lain atau tekan Reset." />
            @else
                <x-empty-state title="Belum ada data pelanggan"
                               message="Belum ada pelanggan dengan sambungan meter air yang terdaftar." />
            @endif
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-[#F5F7FA] text-gray-600 uppercase font-semibold border-b border-gray-100">
                        <tr>
                            <th class="py-3 px-4">Pelanggan</th>
                            <th class="py-3 px-4">Nomor Meter</th>
                            <th class="py-3 px-4">Status Layanan</th>
                            <th class="py-3 px-4">Perubahan Terakhir</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-gray-700">
                        @foreach($meters as $meter)
                            @php
                                $aktif = $meter->isServiceActive();
                                $dataModal = [
                                    'url' => route('bendahara.layanan.update', $meter->id),
                                    'action' => $aktif ? 'disconnect' : 'reconnect',
                                    'nama' => $meter->user->name,
                                    'idPelanggan' => $meter->user->customer_id ?? '-',
                                    'meter' => $meter->meter_number,
                                    'lokasi' => $meter->location ?? '-',
                                    'statusLabel' => $aktif ? 'Aktif' : 'Terputus',
                                ];
                            @endphp
                            <tr class="hover:bg-slate-50 transition">
                                <td class="py-3.5 px-4">
                                    <p class="font-bold text-[#12345A]">{{ $meter->user->name }}</p>
                                    <p class="text-[11px] text-gray-500">{{ $meter->user->customer_id ?? '-' }}</p>
                                </td>
                                <td class="py-3.5 px-4 font-mono">{{ $meter->meter_number }}</td>
                                <td class="py-3.5 px-4">
                                    @if($aktif)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 ring-1 ring-inset ring-emerald-600/20">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Aktif
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-red-100 text-red-800 ring-1 ring-inset ring-red-600/20">
                                            <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span> Terputus
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4">
                                    @if($meter->service_status_changed_at)
                                        <p>{{ $meter->service_status_changed_at->format('d/m/Y H:i') }}</p>
                                        @if($meter->service_status_note)
                                            <p class="text-[11px] text-gray-500">{{ $meter->service_status_note }}</p>
                                        @endif
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    @if($aktif)
                                        <button type="button" x-on:click="pilih(@js($dataModal))"
                                                class="px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-lg transition">
                                            Putuskan Layanan
                                        </button>
                                    @else
                                        <button type="button" x-on:click="pilih(@js($dataModal))"
                                                class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg transition">
                                            Sambungkan Kembali
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($meters->hasPages())
                <div class="px-6 py-4 border-t border-gray-100">{{ $meters->links() }}</div>
            @endif
        @endif
    </div>

    {{-- Dialog konfirmasi perubahan status --}}
    <div x-show="open" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-[#12345A]/50 backdrop-blur-sm" x-on:click="tutup()"></div>

        <div x-show="open" x-transition class="relative bg-white rounded-2xl shadow-2xl w-full sm:max-w-md overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100">
                <h3 class="text-lg font-semibold text-[#263445]"
                    x-text="item.action === 'disconnect' ? 'Konfirmasi Pemutusan Layanan' : 'Konfirmasi Penyambungan Kembali'"></h3>
            </div>

            <form method="POST" x-bind:action="item.url">
                @csrf
                @method('PATCH')
                <input type="hidden" name="action" x-bind:value="item.action">

                <div class="px-6 py-5 space-y-4">
                    <dl class="grid grid-cols-3 gap-y-2 text-sm">
                        <dt class="text-gray-500">Nama</dt>
                        <dd class="col-span-2 font-semibold text-[#12345A]" x-text="item.nama"></dd>
                        <dt class="text-gray-500">ID Pelanggan</dt>
                        <dd class="col-span-2" x-text="item.idPelanggan"></dd>
                        <dt class="text-gray-500">No. Meter</dt>
                        <dd class="col-span-2 font-mono" x-text="item.meter"></dd>
                        <dt class="text-gray-500">Lokasi</dt>
                        <dd class="col-span-2" x-text="item.lokasi"></dd>
                        <dt class="text-gray-500">Status Saat Ini</dt>
                        <dd class="col-span-2 font-semibold" x-text="item.statusLabel"></dd>
                    </dl>

                    <p class="text-sm rounded-xl px-4 py-3"
                       x-bind:class="item.action === 'disconnect' ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-700'"
                       x-text="item.action === 'disconnect'
                            ? 'Status layanan pelanggan akan diubah menjadi TERPUTUS.'
                            : 'Status layanan pelanggan akan diubah menjadi AKTIF.'"></p>

                    <div>
                        <label for="note" class="block text-xs font-semibold text-gray-600 mb-1">Keterangan (opsional)</label>
                        <textarea id="note" name="note" rows="2" maxlength="255"
                                  placeholder="Contoh: menunggak 3 bulan / tunggakan sudah dilunasi"
                                  class="h-11 w-full rounded-xl border border-gray-200 bg-white focus:border-[#1976D2] focus:ring-1 focus:ring-[#1976D2] px-3 text-sm"></textarea>
                    </div>
                </div>

                <div class="px-6 py-4 border-t border-gray-100 bg-gray-50/50 flex justify-end gap-2">
                    <button type="button" x-on:click="tutup()"
                            class="px-4 py-2 border border-gray-200 text-gray-600 hover:bg-gray-100 text-sm font-semibold rounded-xl transition">
                        Batal
                    </button>
                    <button type="submit"
                            x-bind:class="item.action === 'disconnect' ? 'bg-red-600 hover:bg-red-700' : 'bg-emerald-600 hover:bg-emerald-700'"
                            class="px-4 py-2 text-white text-sm font-semibold rounded-xl transition"
                            x-text="item.action === 'disconnect' ? 'Ya, Putuskan' : 'Ya, Sambungkan'">
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
