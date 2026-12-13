<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Rekening Koran {{ $porsi['nama'] }}</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 10px;
            color: #111;
        }

        .header {
            text-align: center;
            border-bottom: 2px solid #000;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }

        .header h2 {
            margin: 0 0 2px 0;
            font-size: 15px;
            letter-spacing: 1px;
        }

        .header h3 {
            margin: 0;
            font-size: 11px;
            font-weight: normal;
        }

        .info {
            width: 100%;
            margin-bottom: 12px;
        }

        .info td {
            padding: 1px 4px;
            vertical-align: top;
        }

        .info .label {
            width: 130px;
            color: #444;
        }

        h4 {
            margin: 16px 0 6px 0;
            font-size: 11px;
            border-left: 3px solid #000;
            padding-left: 6px;
        }

        table.data {
            width: 100%;
            border-collapse: collapse;
        }

        table.data th,
        table.data td {
            padding: 3px 4px;
            border-bottom: 1px solid #ddd;
        }

        table.data th {
            background-color: #eee;
            font-size: 9px;
            text-transform: uppercase;
            text-align: left;
        }

        .text-right {
            text-align: right;
        }

        .text-center {
            text-align: center;
        }

        .total-row td {
            font-weight: bold;
            border-top: 2px solid #000;
            border-bottom: 2px solid #000;
        }

        .footer {
            margin-top: 18px;
            font-size: 8px;
            color: #666;
        }
    </style>
</head>

<body>
    <div class="header">
        <h2>REKENING KORAN ANGGOTA</h2>
        <h3>Rekening Gabungan Berjangka &mdash; {{ $rekening->nama_kelompok }}</h3>
    </div>

    <table class="info">
        <tr>
            <td class="label">Nama Anggota</td>
            <td>: {{ $porsi['nama'] }}</td>
            <td class="label">No. Rekening</td>
            <td>: {{ $rekening->no_rekening }}</td>
        </tr>
        <tr>
            <td class="label">Peran</td>
            <td>: {{ ucfirst($porsi['peran'] ?? 'anggota') }}</td>
            <td class="label">Kewajiban / Bulan</td>
            <td>: Rp {{ number_format($porsi['target'], 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="label">Jatuh Tempo</td>
            <td>: {{ optional($rekening->tanggal_jatuh_tempo)->format('d/m/Y') }}</td>
            <td class="label">Produk</td>
            <td>: {{ $rekening->produkTabungan?->nama_produk ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Total Kewajiban Kontrak</td>
            <td>: Rp {{ number_format($porsi['target'] * $rekening->tenor_bulan, 0, ',', '.') }}</td>
            <td class="label">Status</td>
            <td>: {{ ucfirst(str_replace('_', ' ', $rekening->status)) }}</td>
        </tr>
    </table>

    <h4>MUTASI SETORAN</h4>
    <table class="data">
        <thead>
            <tr>
                <th style="width: 9%">Tanggal</th>
                <th style="width: 7%">Kode</th>
                <th>Keterangan</th>
                <th style="width: 15%" class="text-right">Debit</th>
                <th style="width: 15%" class="text-right">Kredit</th>
                <th style="width: 16%" class="text-right">Saldo</th>
            </tr>
        </thead>
        <tbody>
            @php $saldo = 0; @endphp
            @forelse ($transaksi as $t)
            @php
            $saldo += $t->jenis_transaksi === 'debit' ? (float) $t->jumlah : -(float) $t->jumlah;
            @endphp
            <tr>
                <td class="text-center">{{ $t->tanggal_transaksi->format('d/m/y') }}</td>
                <td class="text-center">{{ $t->kode_transaksi }}</td>
                <td>{{ $t->keterangan }}</td>
                <td class="text-right">{{ $t->jenis_transaksi === 'debit' ? number_format($t->jumlah, 0, ',', '.') : '' }}</td>
                <td class="text-right">{{ $t->jenis_transaksi === 'kredit' ? number_format($t->jumlah, 0, ',', '.') : '' }}</td>
                <td class="text-right">{{ number_format($saldo, 0, ',', '.') }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="6" class="text-center">Belum ada transaksi.</td>
            </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="total-row">
                <td colspan="5" class="text-right">Total Transaksi Anggota</td>
                <td class="text-right">{{ number_format($saldo, 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    <h4>KOMPOSISI SETORAN &amp; SALDO AKHIR ANGGOTA</h4>
    <table class="data">
        <tbody>
            <tr>
                <td style="width: 45%">Nama Anggota</td>
                <td class="text-right"><strong>{{ $porsi['nama'] }}</strong></td>
            </tr>
            <tr>
                <td>Kewajiban / Bulan</td>
                <td class="text-right">Rp {{ number_format($porsi['target'], 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td>Total Setoran Anggota</td>
                <td class="text-right">Rp {{ number_format($porsi['setoran'], 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td>Porsi terhadap Setoran Kelompok</td>
                <td class="text-right">{{ number_format($porsi['porsi'], 2, ',', '.') }}%</td>
            </tr>
            <tr class="total-row">
                <td>Saldo Akhir Anggota</td>
                <td class="text-right">Rp {{ number_format($porsi['saldo_akhir'], 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <div class="footer">
        Dicetak {{ now()->format('d/m/Y H:i') }} &mdash; {{ $rekening->no_rekening }} &mdash;
        Saldo kelompok saat cetak: Rp {{ number_format($rekening->saldo, 0, ',', '.') }}.
        Kewajiban per bulan adalah target yang disepakati saat pendaftaran anggota.
    </div>
</body>

</html>
