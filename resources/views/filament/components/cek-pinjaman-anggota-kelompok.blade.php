@php
    $anggotaDenganPinjaman = $anggota->filter(fn (array $row) => $row['pinjaman_aktif']->isNotEmpty());
    $jumlahAnggotaBermasalah = $anggotaDenganPinjaman->count();
@endphp

<style>
    .cek-pinjaman {
        display: flex;
        flex-direction: column;
        gap: 12px;
        font-size: 13px;
        color: #111827;
    }

    .cek-pinjaman-alert {
        border-width: 2px;
        border-style: solid;
        border-radius: 10px;
        padding: 12px 14px;
    }

    .cek-pinjaman-alert--danger {
        background: #fef2f2;
        border-color: #dc2626;
        color: #991b1b;
    }

    .cek-pinjaman-alert--warning {
        background: #fffbeb;
        border-color: #f59e0b;
        color: #92400e;
    }

    .cek-pinjaman-alert--success {
        background: #f0fdf4;
        border-color: #16a34a;
        color: #166534;
    }

    .cek-pinjaman-table-wrap {
        border: 1px solid #e5e7eb;
        border-radius: 10px;
        overflow: hidden;
    }

    .cek-pinjaman-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }

    .cek-pinjaman-table th {
        background: #f9fafb;
        color: #374151;
        text-align: left;
        padding: 8px 12px;
        border-bottom: 1px solid #e5e7eb;
    }

    .cek-pinjaman-table td {
        padding: 8px 12px;
        border-bottom: 1px solid #f3f4f6;
        vertical-align: top;
    }

    .cek-pinjaman-nama {
        color: #111827;
        font-weight: 600;
    }

    .cek-pinjaman-muted {
        color: #6b7280;
    }

    .cek-pinjaman-pinjaman {
        color: #b91c1c;
        font-weight: 700;
    }

    .cek-pinjaman-aman {
        color: #166534;
        font-weight: 600;
    }

    /* Mode dark: warna status dibuat lebih terang agar kontras di latar gelap */
    html.dark .cek-pinjaman {
        color: #f9fafb;
    }

    html.dark .cek-pinjaman-alert--danger {
        background: rgba(220, 38, 38, 0.18);
        border-color: #f87171;
        color: #fecaca;
    }

    html.dark .cek-pinjaman-alert--warning {
        background: rgba(245, 158, 11, 0.18);
        border-color: #fbbf24;
        color: #fde68a;
    }

    html.dark .cek-pinjaman-alert--success {
        background: rgba(22, 163, 74, 0.18);
        border-color: #4ade80;
        color: #bbf7d0;
    }

    html.dark .cek-pinjaman-table-wrap {
        border-color: #4b5563;
    }

    html.dark .cek-pinjaman-table th {
        background: #374151;
        color: #f3f4f6;
        border-bottom-color: #4b5563;
    }

    html.dark .cek-pinjaman-table td {
        border-bottom-color: #374151;
    }

    html.dark .cek-pinjaman-nama {
        color: #f9fafb;
    }

    html.dark .cek-pinjaman-muted {
        color: #9ca3af;
    }

    html.dark .cek-pinjaman-pinjaman {
        color: #fca5a5;
    }

    html.dark .cek-pinjaman-aman {
        color: #86efac;
    }
</style>

<div class="cek-pinjaman">
    @if ($jumlahAnggotaBermasalah > 0 && $diblokir)
        <div class="cek-pinjaman-alert cek-pinjaman-alert--danger">
            <strong>Pencairan diblokir.</strong>
            {{ $jumlahAnggotaBermasalah }} anggota kelompok masih memiliki pinjaman aktif.
            Selesaikan pinjaman anggota terlebih dahulu sebelum mencairkan rekening kelompok.
        </div>
    @elseif ($jumlahAnggotaBermasalah > 0)
        <div class="cek-pinjaman-alert cek-pinjaman-alert--warning">
            <strong>Perhatian.</strong>
            {{ $jumlahAnggotaBermasalah }} anggota kelompok masih memiliki pinjaman aktif.
            Pencairan tetap dapat dilanjutkan, namun pastikan pinjaman tersebut sudah ditangani.
        </div>
    @else
        <div class="cek-pinjaman-alert cek-pinjaman-alert--success">
            <strong>Aman.</strong>
            Tidak ada anggota kelompok yang memiliki pinjaman aktif.
        </div>
    @endif

    <div class="cek-pinjaman-table-wrap">
        <table class="cek-pinjaman-table">
            <thead>
                <tr>
                    <th>Anggota</th>
                    <th>Peran</th>
                    <th>Pinjaman Aktif</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($anggota as $row)
                    <tr>
                        <td>
                            <span class="cek-pinjaman-nama">{{ $row['nama'] ?: 'Tanpa Nama' }}</span>
                        </td>
                        <td>
                            {{ $row['peran'] === 'ketua' ? 'Ketua' : 'Anggota' }}
                        </td>
                        <td>
                            @forelse ($row['pinjaman_aktif'] as $pinjaman)
                                <div class="cek-pinjaman-pinjaman">
                                    {{ $pinjaman->no_pinjaman }}
                                    &middot; Rp {{ number_format((float) $pinjaman->jumlah_pinjaman, 0, ',', '.') }}
                                    @if ($pinjaman->tanggal_jatuh_tempo)
                                        &middot; jatuh tempo {{ $pinjaman->tanggal_jatuh_tempo->format('d M Y') }}
                                    @endif
                                </div>
                            @empty
                                <span class="cek-pinjaman-aman">Tidak ada</span>
                            @endforelse
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3">
                            <span class="cek-pinjaman-muted">Belum ada anggota aktif pada rekening kelompok ini.</span>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
