<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 11px; color: #1b231f; }
        .header { border-bottom: 3px solid #0f6b49; padding-bottom: 10px; margin-bottom: 16px; }
        .header .brand { font-size: 20px; font-weight: bold; color: #0f6b49; }
        .header .doctitle { font-size: 12px; color: #57645c; margin-top: 2px; }
        .header .spj { text-align: right; }
        .header .spj .no { font-size: 16px; font-weight: bold; }
        .header .spj .label { font-size: 9px; color: #57645c; text-transform: uppercase; letter-spacing: 0.05em; }
        table.layout { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.layout td { vertical-align: top; padding: 0 8px 0 0; }
        .card { border: 1px solid #d7dacd; border-radius: 4px; padding: 10px 12px; margin-bottom: 12px; }
        .card h3 { margin: 0 0 8px 0; font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; color: #57645c; }
        .kv { width: 100%; border-collapse: collapse; }
        .kv td { padding: 3px 0; font-size: 11px; }
        .kv td.k { color: #57645c; width: 42%; }
        .kv td.v { font-weight: bold; }
        table.timeline { width: 100%; border-collapse: collapse; }
        table.timeline th { background: #e7e9df; text-align: left; padding: 5px 8px; font-size: 9px; text-transform: uppercase; letter-spacing: 0.04em; color: #57645c; }
        table.timeline td { padding: 5px 8px; border-bottom: 1px solid #eceee6; font-size: 11px; }
        .badge-ok { color: #0f6b49; font-weight: bold; }
        .badge-pending { color: #b0b0b0; }
        .photos { width: 100%; border-collapse: collapse; }
        .photos td { text-align: center; padding: 4px; }
        .photos img { width: 150px; height: 110px; object-fit: cover; border: 1px solid #d7dacd; border-radius: 3px; }
        .photos .caption { font-size: 9px; color: #57645c; margin-top: 3px; }
        .sig-box { border: 1px solid #d7dacd; border-radius: 4px; padding: 10px 12px; }
        .sig-img { max-height: 90px; max-width: 220px; }
        .footer { margin-top: 18px; padding-top: 8px; border-top: 1px solid #d7dacd; font-size: 9px; color: #8b968e; }
        .watermark { color: #0f6b49; font-weight: bold; }
        .empty { color: #b0b0b0; font-style: italic; }
    </style>
</head>
<body>

    <table class="header" style="width:100%; border-bottom: 3px solid #0f6b49;">
        <tr>
            <td>
                <div class="brand">OSPOD</div>
                <div class="doctitle">Proof of Delivery &mdash; Bukti Serah Terima Digital</div>
            </td>
            <td class="spj">
                <div class="label">Nomor Surat Jalan</div>
                <div class="no">{{ $noSpj ?? '-' }}</div>
                <div class="doctitle">DO: {{ $shipment->nomor_do ?? '-' }}</div>
            </td>
        </tr>
    </table>

    <table class="layout">
        <tr>
            <td width="50%">
                <div class="card">
                    <h3>Informasi Pengiriman</h3>
                    <table class="kv">
                        <tr><td class="k">Customer</td><td class="v">{{ $shipment->customer ?? '-' }}</td></tr>
                        <tr><td class="k">Tanggal Muat</td><td class="v">{{ optional($shipment->tanggal_loading)->format('d M Y') ?? '-' }}</td></tr>
                        <tr><td class="k">Driver</td><td class="v">{{ $driver->nama ?? '-' }}</td></tr>
                        <tr><td class="k">Kendaraan</td><td class="v">{{ $vehicle->plat_mobil ?? '-' }}</td></tr>
                        <tr><td class="k">Lokasi Muat</td><td class="v">{{ $terminal->nama_terminal ?? '-' }}</td></tr>
                    </table>
                </div>
            </td>
            <td width="50%">
                <div class="card">
                    <h3>Volume BBM (Liter)</h3>
                    <table class="kv">
                        <tr><td class="k">Volume Muatan</td><td class="v">{{ number_format($shipment->volume_muatan_liter ?? 0, 0, ',', '.') }} L</td></tr>
                        <tr>
                            <td class="k">Realisasi Bongkar</td>
                            <td class="v">
                                @if($shipment->tgl_realisasi)
                                    {{ number_format((float) $shipment->realisasi_volume, 0, ',', '.') }} L
                                @else
                                    <span class="empty">belum diisi</span>
                                @endif
                            </td>
                        </tr>
                        @if($shipment->tgl_realisasi)
                            <tr>
                                <td class="k">Selisih</td>
                                <td class="v">{{ number_format(((float) $shipment->realisasi_volume) - ($shipment->volume_muatan_liter ?? 0), 0, ',', '.') }} L</td>
                            </tr>
                        @endif
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <div class="card">
        <h3>Riwayat Perjalanan</h3>
        <table class="timeline">
            <thead>
                <tr><th>Status</th><th>Waktu (WIB)</th></tr>
            </thead>
            <tbody>
                @foreach($milestones as $status => $label)
                    @php $entry = $tracking->firstWhere('status', $status); @endphp
                    <tr>
                        <td class="{{ $entry ? 'badge-ok' : 'badge-pending' }}">{{ $label }}</td>
                        <td>{{ $entry ? $entry->recorded_at->format('d M Y, H:i') : '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="card">
        <h3>Foto Bukti &mdash; Lokasi Muat</h3>
        @if($fotoMuat->isEmpty())
            <p class="empty">Tidak ada foto.</p>
        @else
            <table class="photos"><tr>
                @foreach($fotoMuat as $foto)
                    <td>
                        <img src="{{ public_path('storage/'.$foto->file_path) }}">
                        <div class="caption">{{ $foto->taken_at->format('d M Y, H:i') }}</div>
                    </td>
                @endforeach
            </tr></table>
        @endif
    </div>

    <div class="card">
        <h3>Foto Bukti &mdash; Lokasi Bongkar</h3>
        @if($fotoBongkar->isEmpty())
            <p class="empty">Tidak ada foto.</p>
        @else
            <table class="photos"><tr>
                @foreach($fotoBongkar as $foto)
                    <td>
                        <img src="{{ public_path('storage/'.$foto->file_path) }}">
                        <div class="caption">{{ $foto->taken_at->format('d M Y, H:i') }}</div>
                    </td>
                @endforeach
            </tr></table>
        @endif
    </div>

    <div class="sig-box">
        <h3 style="margin:0 0 8px 0; font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:#57645c;">Tanda Tangan Customer (Bukti Serah Terima)</h3>
        @if($shipment->signature)
            <img class="sig-img" src="{{ public_path('storage/'.$shipment->signature->file_path) }}"><br>
            <table class="kv" style="margin-top:6px;">
                <tr><td class="k">Nama Penerima</td><td class="v">{{ $shipment->signature->nama_penerima }}</td></tr>
                <tr><td class="k">Ditandatangani</td><td class="v">{{ $shipment->signature->signed_at->format('d M Y, H:i') }} WIB</td></tr>
            </table>
        @else
            <p class="empty">Belum ada tanda tangan.</p>
        @endif
    </div>

    <div class="footer">
        <span class="watermark">Signed Digitally via OSPOD</span> &mdash;
        Dokumen ini digenerate otomatis oleh sistem OSPOD Driver pada {{ now()->format('d M Y, H:i') }} WIB.
        Nomor shipment internal: {{ $shipment->syop_id_dsd }}.
    </div>

</body>
</html>
