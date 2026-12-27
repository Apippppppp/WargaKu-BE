<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Invoice Pembayaran WargaKu #{{ $p->id }}</title>
    <style>
        body { font-family: sans-serif; font-size: 12px; color: #1e293b; margin: 0; padding: 20px; }
        .header { border-bottom: 2px solid #0d6efd; padding-bottom: 12px; margin-bottom: 20px; }
        .brand { font-size: 20px; font-weight: bold; color: #0d6efd; }
        .title { font-size: 14px; font-weight: bold; margin-top: 4px; }
        .badge { display: inline-block; padding: 4px 10px; font-size: 11px; font-weight: bold; border-radius: 9999px; }
        .badge-success { background: #dcfce7; color: #166534; }
        .badge-danger { background: #fee2e2; color: #991b1b; }
        .grid { width: 100%; margin-bottom: 20px; border-collapse: collapse; }
        .grid td { padding: 4px 0; vertical-align: top; }
        .label { color: #64748b; width: 130px; }
        .table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        .table th, .table td { border: 1px solid #cbd5e1; padding: 8px; text-align: left; }
        .table th { background: #f8fafc; font-weight: bold; }
        .total { text-align: right; font-size: 14px; font-weight: bold; margin-top: 15px; }
        .note { font-size: 10px; color: #64748b; margin-top: 25px; border-top: 1px dashed #cbd5e1; padding-top: 8px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="brand">WargaKu</div>
        <div class="title">INVOICE TRANSACTION #WK-{{ str_pad($p->id, 6, '0', STR_PAD_LEFT) }}</div>
    </div>

    <table class="grid">
        <tr>
            <td class="label">Status Transaksi:</td>
            <td>
                @if($p->status === 'DIKONFIRMASI')
                    <span class="badge badge-success">BERHASIL (LUNAS)</span>
                @else
                    <span class="badge badge-danger">DITOLAK / GAGAL</span>
                @endif
            </td>
        </tr>
        <tr><td class="label">Tanggal Transaksi:</td><td>{{ \App\Support\Fmt::dateTime($p->dibayar_pada) }}</td></tr>
        <tr><td class="label">Nomor Rumah:</td><td>{{ $p->tagihan?->rumah?->nomor_rumah }}</td></tr>
        <tr><td class="label">Nama Pembayar:</td><td>{{ $p->pembayar?->nama_lengkap }}</td></tr>
        <tr><td class="label">Wilayah:</td><td>{{ $p->tagihan?->rumah?->lingkungan?->nama }}</td></tr>
    </table>

    <table class="table">
        <thead>
            <tr>
                <th>Deskripsi Tagihan</th>
                <th>Kategori</th>
                <th>Periode</th>
                <th>Metode</th>
                <th>Nominal</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $p->tagihan?->judul }}</td>
                <td>{{ \App\Support\Fmt::CATEGORY[$p->tagihan?->kategori] ?? $p->tagihan?->kategori }}</td>
                <td>{{ \App\Support\Fmt::period($p->tagihan?->periode) }}</td>
                <td>{{ \App\Support\Fmt::method($p->metode, $p->referensi_metode) }}</td>
                <td>{{ \App\Support\Fmt::rupiah($p->nominal) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="total">Total Transaksi: {{ \App\Support\Fmt::rupiah($p->nominal) }}</div>

    @if($p->status === 'DITOLAK')
        <p style="color: #b91c1c; margin-top: 15px; font-weight: bold;">
            Catatan Penolakan: {{ $p->catatan ?: 'Transaksi ditolak oleh pengelola.' }}<br>
            <small style="font-weight: normal; color: #64748b;">(Transaksi gagal tidak berlaku sebagai bukti pembayaran lunas).</small>
        </p>
    @endif

    <div class="note">
        Dokumen ini diterbitkan secara otomatis oleh sistem WargaKu dan sah sebagai bukti transaksi keluarga.<br>
        Dicetak oleh: {{ $residentName }} pada {{ \App\Support\Fmt::dateTime(now()) }}
    </div>
</body>
</html>
