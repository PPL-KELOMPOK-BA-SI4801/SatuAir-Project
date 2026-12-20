<article class="notice-document" dusk="notice-document">
    <header class="letterhead">
        <h2>{{ $notice->organization_snapshot['name'] }}</h2>
        @if($notice->organization_snapshot['address'])<p>{{ $notice->organization_snapshot['address'] }}</p>@endif
        <p>Layanan Air Bersih SatuAir</p>
    </header>
    <h2 class="letter-title">SURAT TAGIHAN AIR</h2>
    <p>Nomor: <strong dusk="notice-number">{{ $notice->letter_number ?? 'DRAF — belum diterbitkan' }}</strong></p>
    <p>Tanggal: {{ $notice->letter_date->locale('id')->translatedFormat('d F Y') }}</p>
    <div class="recipient">
        <p>Kepada Yth.</p><p><strong>{{ $notice->customer_snapshot['name'] }}</strong></p>
        <p>ID Pelanggan: {{ $notice->customer_snapshot['customer_id'] ?? 'Belum tersedia' }}</p>
        <p>{{ $notice->customer_snapshot['address'] ?: 'Alamat belum tersedia' }}</p>
    </div>
    <p>Dengan hormat, berikut rincian tagihan air yang belum lunas pada saat surat ini disusun. Mohon melakukan pembayaran sesuai rincian berikut.</p>
    <table dusk="notice-items">
        <thead><tr><th>No.</th><th>Periode / No. tagihan</th><th>Jatuh tempo</th><th class="money">Nominal</th></tr></thead>
        <tbody>@foreach($notice->items as $item)<tr><td>{{ $loop->iteration }}</td><td>{{ $item->billing_period }} / #{{ $item->water_bill_id }}</td><td>{{ $item->due_date->format('d/m/Y') }}</td><td class="money">Rp {{ number_format($item->amount, 2, ',', '.') }}</td></tr>@endforeach</tbody>
    </table>
    <p class="letter-total">Total tagihan: <strong dusk="notice-document-total">Rp {{ number_format($notice->total_amount, 2, ',', '.') }}</strong></p>
    @if($notice->notes)<p class="letter-notes">{{ $notice->notes }}</p>@endif
    <p>Apabila pembayaran telah dilakukan setelah surat diterbitkan, silakan menghubungi pengelola untuk konfirmasi.</p>
    <div class="signature"><p>Hormat kami,<br>Bendahara</p><p class="signature-name"><strong>{{ $notice->issuer_name ?? '(Diisi saat penerbitan)' }}</strong></p></div>
</article>
