<?php

namespace App\Services;

use App\Models\AnggotaRekeningKelompok;
use App\Models\RekeningKelompok;
use App\Models\TransaksiRekeningKelompok;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PorsiRekeningKelompokService
{
    /**
     * Hitung porsi setoran dan saldo akhir tiap anggota.
     *
     * Porsi hanya dihitung dari setoran anggota (baris bunga dengan
     * kode_transaksi '6' tidak dihitung). Selisih pembulatan dibebankan
     * ke ketua agar total porsi 100% dan total saldo akhir = saldo kelompok.
     *
     * @return Collection<int, array{id_profile: int, nama: string, peran: string, target: float, setoran: float, porsi: float, saldo_akhir: float}>
     */
    public function hitung(RekeningKelompok $rekening): Collection
    {
        $anggota = AnggotaRekeningKelompok::query()
            ->with('profile')
            ->where('rekening_kelompok_id', $rekening->getKey())
            ->get();

        $setoranPerAnggota = TransaksiRekeningKelompok::query()
            ->where('rekening_kelompok_id', $rekening->getKey())
            ->where('jenis_transaksi', TransaksiRekeningKelompok::JENIS_SETORAN)
            ->whereNotNull('id_profile')
            ->where('kode_transaksi', '!=', RekeningKelompok::KODE_BUNGA)
            ->groupBy('id_profile')
            ->selectRaw('id_profile, SUM(jumlah) as total')
            ->pluck('total', 'id_profile');

        $totalSetoran = (float) $setoranPerAnggota->sum();
        $saldoKelompok = $rekening->saldo;

        $hasil = $anggota->map(function (AnggotaRekeningKelompok $row) use ($setoranPerAnggota, $totalSetoran) {
            $setoran = (float) ($setoranPerAnggota[$row->id_profile] ?? 0);

            return [
                'id_profile' => (int) $row->id_profile,
                'nama' => $row->nama_lengkap,
                'peran' => $row->peran,
                'target' => (float) $row->target_setoran_bulanan,
                'setoran' => $setoran,
                'rasio' => $totalSetoran > 0 ? $setoran / $totalSetoran : 0.0,
            ];
        })->values();

        return $this->ratakanSisa($hasil, $saldoKelompok, $totalSetoran);
    }

    /**
     * Bulatkan porsi ke 2 desimal dan limpahkan sisa pembulatan ke ketua.
     *
     * @param  Collection<int, array{id_profile: int, nama: string, peran: string, target: float, setoran: float, rasio: float}>  $hasil
     * @return Collection<int, array{id_profile: int, nama: string, peran: string, target: float, setoran: float, porsi: float, saldo_akhir: float}>
     */
    private function ratakanSisa(Collection $hasil, float $saldoKelompok, float $totalSetoran): Collection
    {
        $ketuaKey = $hasil->search(fn (array $row) => $row['peran'] === 'ketua');
        $ketuaKey = $ketuaKey === false ? $hasil->keys()->first() : $ketuaKey;

        $sudahDibulatkan = $hasil->map(fn (array $row) => [
            'id_profile' => $row['id_profile'],
            'nama' => $row['nama'],
            'peran' => $row['peran'],
            'target' => round($row['target'], 2),
            'setoran' => round($row['setoran'], 2),
            'porsi' => round($row['rasio'] * 100, 2),
            'saldo_akhir' => round($row['rasio'] * $saldoKelompok, 2),
        ]);

        if ($ketuaKey === null || $totalSetoran <= 0) {
            return $sudahDibulatkan;
        }

        $selisihPorsi = round(100 - $sudahDibulatkan->sum('porsi'), 2);
        $selisihSaldo = round($saldoKelompok - $sudahDibulatkan->sum('saldo_akhir'), 2);

        $ketua = $sudahDibulatkan[$ketuaKey];
        $ketua['porsi'] = round($ketua['porsi'] + $selisihPorsi, 2);
        $ketua['saldo_akhir'] = round($ketua['saldo_akhir'] + $selisihSaldo, 2);
        $sudahDibulatkan[$ketuaKey] = $ketua;

        return $sudahDibulatkan;
    }

    /**
     * Catat setoran anggota ke rekening kelompok.
     */
    public function catatSetoran(
        RekeningKelompok $rekening,
        int $idProfile,
        float $jumlah,
        ?string $keterangan,
        ?string $kodeTransaksi,
        ?string $kodeTeller
    ): TransaksiRekeningKelompok {
        return DB::transaction(function () use ($rekening, $idProfile, $jumlah, $keterangan, $kodeTransaksi, $kodeTeller) {
            $terkunci = RekeningKelompok::query()->lockForUpdate()->findOrFail($rekening->getKey());

            if ($terkunci->status !== 'aktif') {
                throw new \RuntimeException('Setoran hanya bisa dicatat pada rekening kelompok berstatus aktif.');
            }

            $terdaftar = AnggotaRekeningKelompok::query()
                ->where('rekening_kelompok_id', $terkunci->getKey())
                ->where('id_profile', $idProfile)
                ->where('status', 'aktif')
                ->exists();

            if (! $terdaftar) {
                throw new \RuntimeException('Anggota tidak terdaftar atau sudah keluar dari rekening kelompok ini.');
            }

            if ($jumlah <= 0) {
                throw new \RuntimeException('Nominal setoran harus lebih besar dari nol.');
            }

            return TransaksiRekeningKelompok::create([
                'rekening_kelompok_id' => $terkunci->getKey(),
                'id_profile' => $idProfile,
                'jenis_transaksi' => TransaksiRekeningKelompok::JENIS_SETORAN,
                'jumlah' => $jumlah,
                'tanggal_transaksi' => now(),
                'keterangan' => $keterangan,
                'kode_transaksi' => $kodeTransaksi,
                'kode_teller' => $kodeTeller,
            ]);
        });
    }

    /**
     * Cairkan seluruh saldo kelompok. Hanya sekali, hanya saat jatuh tempo.
     */
    public function cairkan(RekeningKelompok $rekening, ?string $kodeTeller): TransaksiRekeningKelompok
    {
        return DB::transaction(function () use ($rekening, $kodeTeller) {
            $terkunci = RekeningKelompok::query()->lockForUpdate()->findOrFail($rekening->getKey());

            if ($terkunci->status === 'selesai') {
                throw new \RuntimeException('Rekening kelompok ini sudah dicairkan.');
            }

            $sudahDicairkan = TransaksiRekeningKelompok::query()
                ->where('rekening_kelompok_id', $terkunci->getKey())
                ->where('jenis_transaksi', TransaksiRekeningKelompok::JENIS_PENARIKAN)
                ->exists();

            if ($sudahDicairkan) {
                throw new \RuntimeException('Rekening kelompok ini sudah memiliki transaksi pencairan.');
            }

            $saldo = $terkunci->saldo;

            if ($saldo <= 0) {
                throw new \RuntimeException('Saldo kelompok nol, tidak ada yang bisa dicairkan.');
            }

            $transaksi = TransaksiRekeningKelompok::create([
                'rekening_kelompok_id' => $terkunci->getKey(),
                'id_profile' => null,
                'jenis_transaksi' => TransaksiRekeningKelompok::JENIS_PENARIKAN,
                'jumlah' => $saldo,
                'tanggal_transaksi' => now(),
                'keterangan' => 'Pencairan akhir kontrak '.$terkunci->no_rekening,
                'kode_transaksi' => 'PC',
                'kode_teller' => $kodeTeller,
            ]);

            $terkunci->update(['status' => 'selesai']);

            return $transaksi;
        });
    }
}
