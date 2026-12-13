<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Buku Tabungan Kelompok {{ $rekening->no_rekening }}</title>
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

        h4 {
            margin: 16px 0 6px 0;
            font-size: 11px;
            border-left: 3px solid #000;
            padding-left: 6px;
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
        <h2>BUKU TABUNGAN KELOMPOK</h2>
        <h3>Rekening Gabungan Berjangka</h3>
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
            <td>: {{ trim(($rekening->ketua?->first_name ?? '') . ' ' . ($rekening->ketua?->last_name ?? '')) }}</td>
            <td class="label">Jatuh Tempo</td>
            <td>: {{ optional($rekening->tanggal_jatuh_tempo)->format('d/m/Y') }}</td>
        </tr>
        <tr>
            <td class="label">Tanggal Mulai</td>
            <td>: {{ optional($rekening->tanggal_mulai)->format('d/m/Y') }}</td>
            <td class="label">Status</td>
            <td>: {{ ucfirst(str_replace('_', ' ', $rekening->status)) }}</td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 9%">Tanggal</th>
                <th style="width: 7%">Kode</th>
                <th style="width: 20%">Anggota</th>
                <th>Keterangan</th>
                <th style="width: 13%" class="text-right">Debit</th>
                <th style="width: 13%" class="text-right">Kredit</th>
                <th style="width: 14%" class="text-right">Saldo</th>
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
                <td>{{ $t->id_profile === null ? 'Kelompok' : trim(($t->profile?->first_name ?? '') . ' ' . ($t->profile?->last_name ?? '')) }}</td>
                <td>{{ $t->keterangan }}</td>
                <td class="text-right">{{ $t->jenis_transaksi === 'debit' ? number_format($t->jumlah, 0, ',', '.') : '' }}</td>
                <td class="text-right">{{ $t->jenis_transaksi === 'kredit' ? number_format($t->jumlah, 0, ',', '.') : '' }}</td>
                <td class="text-right">{{ number_format($saldo, 0, ',', '.') }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="text-center">Belum ada transaksi.</td>
            </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="total-row">
                <td colspan="6" class="text-right">Saldo Akhir Kelompok</td>
                <td class="text-right">{{ number_format($saldo, 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="footer">
        Dicetak {{ now()->format('d/m/Y H:i') }} &mdash; {{ $rekening->no_rekening }}
    </div>

    <h4>LAMPIRAN &mdash; KOMPOSISI SETORAN &amp; SALDO AKHIR</h4>
    <table class="data">
        <thead>
            <tr>
                <th style="width: 6%">No</th>
                <th>Anggota</th>
                <th style="width: 13%" class="text-right">Setoran</th>
                <th style="width: 10%" class="text-right">Porsi</th>
                <th style="width: 17%" class="text-right">Saldo Akhir</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($semuaPorsi as $i => $row)
            <tr>
                <td class="text-center">{{ $i + 1 }}</td>
                <td>{{ $row['nama'] }}</td>
                <td class="text-right">{{ number_format($row['setoran'], 0, ',', '.') }}</td>
                <td class="text-right">{{ number_format($row['porsi'], 2, ',', '.') }}%</td>
                <td class="text-right">{{ number_format($row['saldo_akhir'], 0, ',', '.') }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="5" class="text-center">Belum ada anggota.</td>
            </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="total-row">
                <td colspan="2" class="text-right">Total Kelompok</td>
                <td class="text-right">{{ number_format($semuaPorsi->sum('setoran'), 0, ',', '.') }}</td>
                <td class="text-right">{{ number_format($semuaPorsi->sum('porsi'), 2, ',', '.') }}%</td>
                <td class="text-right">{{ number_format($semuaPorsi->sum('saldo_akhir'), 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="footer">
        Saldo akhir anggota dihitung dari porsi setorannya dikalikan saldo kelompok
        (Rp {{ number_format($rekening->saldo, 0, ',', '.') }}). Selisih pembulatan dibebankan ke ketua.
    </div>
</body>

</html>
