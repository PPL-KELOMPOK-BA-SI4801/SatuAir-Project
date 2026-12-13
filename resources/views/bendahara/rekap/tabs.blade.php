<nav aria-label="Menu rekap keuangan" class="flex flex-wrap gap-2 rounded-2xl border border-slate-200 bg-white p-2 text-sm font-semibold">
    <a href="{{ route('bendahara.rekap.index') }}" @if(request()->routeIs('bendahara.rekap.index')) aria-current="page" @endif
       class="rounded-xl px-4 py-2.5 {{ request()->routeIs('bendahara.rekap.index') ? 'bg-blue-50 text-[#1976D2]' : 'text-slate-600 hover:bg-slate-50' }}">Pendapatan</a>
    <a href="{{ route('bendahara.rekap.tunggakan.index') }}" @if(request()->routeIs('bendahara.rekap.tunggakan.*')) aria-current="page" @endif
       class="rounded-xl px-4 py-2.5 {{ request()->routeIs('bendahara.rekap.tunggakan.*') ? 'bg-blue-50 text-[#1976D2]' : 'text-slate-600 hover:bg-slate-50' }}">Tunggakan</a>
    <a href="{{ route('bendahara.rekap.surat.index') }}" @if(request()->routeIs('bendahara.rekap.surat.*')) aria-current="page" @endif
       class="rounded-xl px-4 py-2.5 {{ request()->routeIs('bendahara.rekap.surat.*') ? 'bg-blue-50 text-[#1976D2]' : 'text-slate-600 hover:bg-slate-50' }}">Surat Tagihan</a>
</nav>
