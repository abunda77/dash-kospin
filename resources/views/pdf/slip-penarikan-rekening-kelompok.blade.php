<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Slip Penarikan Rekening Kelompok {{ $rekening->no_rekening }}</title>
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

        table.info {
            width: 100%;
            margin-bottom: 12px;
        }

        table.info td {
            padding: 2px 4px;
            vertical-align: top;
        }

        table.info td.label {
            width: 130px;
            color: #444;
        }

        .nominal {
            border: 1px solid #000;
            border-radius: 4px;
            padding: 8px 10px;
            margin-bottom: 10px;
        }

        .nominal .label-nominal {
            font-size: 9px;
            text-transform: uppercase;
            color: #444;
        }

        .nominal .nilai {
            font-size: 14px;
            font-weight: bold;
        }

        .nominal .terbilang {
            font-style: italic;
            margin-top: 2px;
        }

        h4 {
            margin: 14px 0 6px 0;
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

        table.data .text-right {
            text-align: right;
        }

        table.data .text-center {
            text-align: center;
        }

        .total-row td {
            font-weight: bold;
            border-top: 2px solid #000;
        }

        table.ttd {
            width: 100%;
            margin-top: 26px;
            border-collapse: collapse;
        }

        table.ttd td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 0 8px;
        }

        .ttd-jabatan {
            font-size: 10px;
            margin-bottom: 4px;
        }

        .ttd-ruang {
            height: 55px;
        }

        .ttd-nama {
            border-top: 1px solid #000;
            padding-top: 3px;
            min-height: 16px;
            font-weight: bold;
        }

        .footer {
            margin-top: 16px;
            font-size: 8px;
            color: #666;
        }
    </style>
</head>

<body>
    <div class="header">
        <h2>SLIP PENARIKAN REKENING KELOMPOK</h2>
        <h3>Koperasi Sinara Artha Naya &mdash; Pencairan Rekening Gabungan Berjangka</h3>
    </div>

    <table class="info">
        <tr>
            <td class="label">No. Rekening</td>
            <td>: {{ $rekening->no_rekening }}</td>
            <td class="label">Produk</td>
            <td>: {{ $rekening->produkTabungan?->nama_produk ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Nama Kelompok</td>
            <td>: {{ $rekening->nama_kelompok }}</td>
            <td class="label">Tenor</td>
            <td>: {{ $rekening->tenor_bulan }} bulan</td>
        </tr>
        <tr>
            <td class="label">Ketua</td>
            <td>: {{ trim(($rekening->ketua?->first_name ?? '') . ' ' . ($rekening->ketua?->last_name ?? '')) ?: '-' }}</td>
            <td class="label">Tanggal Pencairan</td>
            <td>: {{ optional($pencairan->tanggal_transaksi)->format('d/m/Y H:i') }}</td>
        </tr>
        <tr>
            <td class="label">Teller</td>
            <td colspan="3">: {{ $teller?->name ?? ($pencairan->kode_teller ?: '-') }}</td>
        </tr>
    </table>

    <div class="nominal">
        <div class="label-nominal">Nominal Penarikan</div>
        <div class="nilai">Rp {{ number_format((float) $pencairan->jumlah, 0, ',', '.') }}</div>
        <div class="terbilang">
            Terbilang: {{ $pencairan->jumlah ? ucwords(terbilang($pencairan->jumlah)) . ' Rupiah' : '-' }}
        </div>
    </div>

    <h4>KOMPOSISI ANGGOTA</h4>
    <table class="data">
        <thead>
            <tr>
                <th style="width: 5%">No</th>
                <th>Anggota</th>
                <th style="width: 14%">Peran</th>
                <th style="width: 16%" class="text-right">Setoran</th>
                <th style="width: 10%" class="text-right">Porsi</th>
                <th style="width: 20%" class="text-right">Nominal Diterima</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($semuaPorsi as $i => $row)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $row['nama'] }}</td>
                    <td>{{ $row['peran'] === 'ketua' ? 'Ketua' : 'Anggota' }}</td>
                    <td class="text-right">{{ number_format($row['setoran'], 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format($row['porsi'], 2, ',', '.') }}%</td>
                    <td class="text-right">{{ number_format($row['saldo_akhir'], 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center">Belum ada anggota.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="total-row">
                <td colspan="4" class="text-right">Total Pencairan</td>
                <td class="text-right">{{ number_format($semuaPorsi->sum('porsi'), 2, ',', '.') }}%</td>
                <td class="text-right">{{ number_format($semuaPorsi->sum('saldo_akhir'), 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    <table class="ttd">
        <tr>
            <td>
                <div class="ttd-jabatan">Ketua / Penanggung Jawab</div>
                <div class="ttd-ruang"></div>
                <div class="ttd-nama">{{ trim(($rekening->ketua?->first_name ?? '') . ' ' . ($rekening->ketua?->last_name ?? '')) ?: '________________' }}</div>
            </td>
            <td>
                <div class="ttd-jabatan">Teller / Kasir</div>
                <div class="ttd-ruang"></div>
                <div class="ttd-nama">{{ $teller?->name ?? '________________' }}</div>
            </td>
        </tr>
    </table>

    <div class="footer">
        Dicetak {{ now()->format('d/m/Y H:i') }} &mdash; {{ $rekening->no_rekening }}
    </div>
</body>

</html>
