<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 11px; color: #1b231f; }
        .header { border-bottom: 3px solid #092b4c; padding-bottom: 10px; margin-bottom: 16px; }
        .header .brand { font-size: 20px; font-weight: bold; color: #092b4c; }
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
        .sig-row { width: 100%; border-collapse: collapse; margin-top: 30px; }
        .sig-row td { width: 50%; text-align: center; padding-top: 50px; font-size: 10px; color: #57645c; border-top: 1px solid #1b231f; }
        .sig-caption { padding-top: 4px; }
        .footer { margin-top: 18px; padding-top: 8px; border-top: 1px solid #d7dacd; font-size: 9px; color: #8b968e; }
        .empty { color: #b0b0b0; font-style: italic; }
    </style>
</head>
<body>

    <table class="header" style="width:100%; border-bottom: 3px solid #092b4c;">
        <tr>
            <td>
                <div class="brand">POD</div>
                <div class="doctitle">Surat Jalan Pengiriman</div>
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
                    </table>
                </div>
            </td>
            <td width="50%">
                <div class="card">
                    <h3>Lokasi &amp; Volume</h3>
                    <table class="kv">
                        <tr><td class="k">Lokasi Muat</td><td class="v">{{ $terminal->nama_terminal ?? '-' }}</td></tr>
                        <tr><td class="k">Alamat Muat</td><td class="v">{{ $terminal->alamat_terminal ?? '-' }}</td></tr>
                        <tr><td class="k">Volume Muatan</td><td class="v">{{ number_format($shipment->volume_muatan_liter ?? 0, 0, ',', '.') }} L</td></tr>
                    </table>
                </div>
            </td>
        </tr>
    </table>

    @if($shipment->catatan)
        <div class="card">
            <h3>Catatan</h3>
            <p>{{ $shipment->catatan }}</p>
        </div>
    @endif

    <table class="sig-row">
        <tr>
            <td>Driver<div class="sig-caption">{{ $driver->nama ?? '-' }}</div></td>
            <td>Petugas Gudang / Terminal</td>
        </tr>
    </table>

    <div class="footer">
        Dokumen ini digenerate otomatis oleh sistem OSPOD Driver pada {{ now()->format('d M Y, H:i') }} WIB.
        Nomor shipment internal: {{ $shipment->syop_id_dsd }}.
    </div>

</body>
</html>
