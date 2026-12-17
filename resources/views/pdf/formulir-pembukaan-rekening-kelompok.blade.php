<!DOCTYPE html>
<html>

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Formulir Pembukaan Rekening Gabungan</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            line-height: 1.5;
            color: #333;
            font-size: 11px;
        }

        .header {
            text-align: center;
            margin-bottom: 20px;
        }

        .header img {
            height: 80px;
            width: auto;
            margin-bottom: 10px;
        }

        .header h1 {
            font-size: 15px;
            font-weight: bold;
            margin: 3px 0;
        }

        .header h2 {
            font-size: 12px;
            font-weight: normal;
            margin: 3px 0;
        }

        .section {
            margin-bottom: 16px;
        }

        .section-title {
            font-weight: bold;
            font-size: 12px;
            background: #f0f0f0;
            border-left: 3px solid #333;
            padding: 4px 8px;
            margin-bottom: 8px;
        }

        .form-group {
            margin-bottom: 5px;
        }

        .label {
            width: 200px;
            display: inline-block;
        }

        .value {
            border-bottom: 1px dotted #999;
            display: inline-block;
            min-width: 320px;
            padding-left: 4px;
        }

        table.data {
            width: 100%;
            border-collapse: collapse;
        }

        table.data th,
        table.data td {
            border: 1px solid #999;
            padding: 4px;
            text-align: left;
            vertical-align: top;
        }

        table.data th {
            background: #f0f0f0;
            font-size: 10px;
            text-align: center;
        }

        .text-center {
            text-align: center;
        }

        .text-right {
            text-align: right;
        }

        .signature-page {
            page-break-before: always;
        }

        table.signature {
            width: 100%;
            border-collapse: separate;
            border-spacing: 12px;
            margin-top: 10px;
        }

        table.signature td {
            width: 50%;
            border: 1px solid #999;
            padding: 8px;
            vertical-align: top;
        }

        .signature-box {
            height: 70px;
            border-bottom: 1px solid #999;
            margin: 8px 0;
        }

        .signature-name {
            font-weight: bold;
            font-size: 11px;
        }

        .signature-role {
            font-size: 9px;
            color: #666;
        }

        .note {
            font-size: 9px;
            color: #666;
            margin-top: 10px;
        }
    </style>
</head>

<body>
    <div class="header">
        <img src="{{ public_path('images/logo_koperasi.jpg') }}" alt="Logo Koperasi">
        <h1>FORMULIR PEMBUKAAN REKENING GABUNGAN</h1>
        <h2>KOPERASI SINARA ARTHA NAYA</h2>
    </div>

    <div class="section">
        <div class="form-group">
            <span class="label">Nomor Rekening</span>:
            <span class="value">{{ $rekening->no_rekening }}</span>
        </div>
        <div class="form-group">
            <span class="label">Tanggal Pembukaan Rekening</span>:
            <span class="value">{{ optional($rekening->tanggal_mulai)->format('d/m/Y') ?? '-' }}</span>
        </div>
        <div class="form-group">
            <span class="label">Nama Kelompok</span>:
            <span class="value">{{ $rekening->nama_kelompok }}</span>
        </div>
        <div class="form-group">
            <span class="label">Ketua / Penanggung Jawab</span>:
            <span class="value">{{ trim(($rekening->ketua?->first_name ?? '') . ' ' . ($rekening->ketua?->last_name ?? '')) ?: '-' }}</span>
        </div>
    </div>

    <div class="section">
        <div class="section-title">INFORMASI JENIS REKENING YANG DIBUKA</div>
        <div class="form-group">
            <span class="label">1. Jenis Rekening</span>:
            <span class="value">{{ $rekening->produkTabungan?->nama_produk ?? '-' }}</span>
        </div>
        <div class="form-group">
            <span class="label">2. Kategori Produk</span>:
            <span class="value">{{ ucfirst($rekening->produkTabungan?->jenisTabungan?->name ?? '-') }}</span>
        </div>
        <div class="form-group">
            <span class="label">3. Jangka Waktu (Tenor)</span>:
            <span class="value">{{ $rekening->tenor_bulan }} bulan</span>
        </div>
        <div class="form-group">
            <span class="label">4. Tanggal Jatuh Tempo</span>:
            <span class="value">{{ optional($rekening->tanggal_jatuh_tempo)->format('d/m/Y') ?? '-' }}</span>
        </div>
        <div class="form-group">
            <span class="label">5. Persentase Bunga</span>:
            <span class="value">{{ number_format($rekening->persentase_bunga, 2, ',', '.') }}% per tahun</span>
        </div>
        <div class="form-group">
            <span class="label">6. Total Kewajiban Anggota / Bulan</span>:
            <span class="value">Rp {{ number_format($anggota->sum('target_setoran_bulanan'), 0, ',', '.') }}</span>
        </div>
        <div class="form-group">
            <span class="label">7. Jumlah Anggota</span>:
            <span class="value">{{ $anggota->count() }} orang</span>
        </div>
    </div>

    <div class="section">
        <div class="section-title">IDENTITAS ANGGOTA KELOMPOK</div>
        <table class="data">
            <thead>
                <tr>
                    <th style="width: 4%">No</th>
                    <th>Nama Lengkap</th>
                    <th style="width: 15%">No. Identitas</th>
                    <th style="width: 12%">Telepon</th>
                    <th style="width: 20%">Alamat</th>
                    <th style="width: 10%">Peran</th>
                    <th style="width: 14%">Kewajiban / Bulan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($anggota as $i => $row)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $row->nama_lengkap }}</td>
                    <td>{{ $row->profile?->no_identity ?? '-' }}</td>
                    <td>{{ $row->profile?->phone ?? '-' }}</td>
                    <td>{{ $row->profile?->address ?? '-' }}</td>
                    <td class="text-center">{{ ucfirst($row->peran) }}</td>
                    <td class="text-right">Rp {{ number_format($row->target_setoran_bulanan, 0, ',', '.') }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-center">Belum ada anggota terdaftar.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="section">
        <div class="section-title">KETENTUAN REKENING</div>
        <ol>
            <li>Rekening gabungan ini merupakan rekening kelompok berjangka dengan tenor {{ $rekening->tenor_bulan }} bulan sejak tanggal pembukaan.</li>
            <li>Setiap anggota wajib menyetor sesuai kewajiban bulanan yang telah disepakati pada saat pendaftaran.</li>
            <li>Setoran dicatat oleh teller dan dibukukan atas nama anggota penyetor.</li>
            <li>Selama masa kontrak tidak dapat dilakukan penarikan sebagian.</li>

            <li>Pencairan hanya dapat dilakukan pada saat jatuh tempo oleh ketua kelompok sebagai penanggung jawab.</li>
<li> Pencairan rekening kelompok dapat dilakukan jika tidak ada kontrak pinjaman oleh anggota atau kontrak pinjaman telah selesai.</li>
            <li>Bunga dihitung berdasarkan saldo harian dan dibagikan sesuai porsi setoran masing-masing anggota.</li>
            <li>Anggota wajib memberitahukan koperasi jika ada perubahan data pribadi.</li>
        </ol>
    </div>

    <div class="signature-page">
        <div class="header">
            <h1>LEMBAR TANDA TANGAN ANGGOTA</h1>
            <h2>Rekening Gabungan {{ $rekening->no_rekening }} &mdash; {{ $rekening->nama_kelompok }}</h2>
        </div>

        <p>
            Dengan menandatangani formulir ini, seluruh anggota menyatakan telah membaca, memahami, dan menyetujui
            ketentuan rekening gabungan beserta kewajiban bulanan yang disepakati.
        </p>

        <table class="signature">
            @foreach ($anggota->chunk(2) as $baris)
            <tr>
                @foreach ($baris as $row)
                <td>
                    <div class="signature-name">{{ $row->nama_lengkap }}</div>
                    <div class="signature-role">
                        {{ $row->peran === 'ketua' ? 'Ketua Kelompok / Penanggung Jawab' : 'Anggota' }}
                        @if ($row->profile?->no_identity)
                        &mdash; NIK {{ $row->profile->no_identity }}
                        @endif
                    </div>
                    <div class="signature-box"></div>
                    <div class="note">Tanda tangan &amp; tanggal</div>
                </td>
                @endforeach
                @if ($baris->count() === 1)
                <td style="border: none;"></td>
                @endif
            </tr>
            @endforeach
        </table>

        <div class="note">
            Dicetak {{ now()->format('d/m/Y H:i') }} &mdash; Denpasar, {{ now()->format('d F Y') }}
        </div>
    </div>
</body>

</html>
