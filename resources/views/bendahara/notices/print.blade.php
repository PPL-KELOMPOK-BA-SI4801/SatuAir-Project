<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Surat {{ $notice->letter_number }}</title>
@include('bendahara.notices.styles')
<style>body{margin:24px auto;max-width:210mm;background:#f5f7fa;font-family:Arial,sans-serif}.print-toolbar{display:flex;flex-wrap:wrap;gap:16px;align-items:center;margin:0 16px 24px}button{padding:12px 20px;border:0;border-radius:8px;background:#1976d2;color:white;cursor:pointer}a{color:#1976d2}</style>
</head><body>
    <div class="no-print print-toolbar"><button type="button" dusk="notice-print" onclick="window.print()">Cetak / Simpan PDF</button><a href="{{ route('bendahara.rekap.surat.show', $notice) }}">Kembali ke rincian surat</a><span>Gunakan kertas A4. Nonaktifkan header/footer browser bila diperlukan.</span></div>
    @include('bendahara.notices.document')
</body></html>
