<?php

namespace App\Services;

use App\Models\RekeningKelompok;
use App\Models\TransaksiRekeningKelompok;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class HitungBungaRekeningKelompokService
{
    public function __construct(private PorsiRekeningKelompokService $porsiService) {}

    /**
     * Hitung dan bukukan bunga bulanan satu rekening kelompok.
     *
     * @return float total bunga yang dibukukan (0 bila dilewati)
     */
    public function hitung(RekeningKelompok $rekening, ?Carbon $bulan = null): float
    {
        $bulan = ($bulan ?? now())->copy();
        $awalBulan = $bulan->copy()->startOfMonth();
        $akhirBulan = $bulan->copy()->endOfMonth();

        if ($this->sudahDihitung($rekening, $awalBulan, $akhirBulan)) {
            return 0.0;
        }

        $persentase = $rekening->persentase_bunga;

        if ($persentase <= 0) {
            return 0.0;
        }

        $totalBunga = 0.0;
        $tanggal = $awalBulan->copy();

        while ($tanggal->lte($akhirBulan)) {
            $totalBunga += ($this->saldoPerTanggal($rekening, $tanggal) * ($persentase / 100)) / 365;
            $tanggal->addDay();
        }

        $totalBunga = round($totalBunga, 2);

        if ($totalBunga <= 0) {
            return 0.0;
        }

        DB::transaction(fn () => $this->bukukan($rekening, $totalBunga, $akhirBulan));

        return $totalBunga;
    }

    private function sudahDihitung(RekeningKelompok $rekening, Carbon $awalBulan, Carbon $akhirBulan): bool
    {
        return TransaksiRekeningKelompok::query()
            ->where('rekening_kelompok_id', $rekening->getKey())
            ->where('kode_transaksi', RekeningKelompok::KODE_BUNGA)
            ->whereBetween('tanggal_transaksi', [$awalBulan, $akhirBulan])
            ->exists();
    }

    private function saldoPerTanggal(RekeningKelompok $rekening, Carbon $tanggal): float
    {
        return (float) TransaksiRekeningKelompok::query()
            ->where('rekening_kelompok_id', $rekening->getKey())
            ->where('tanggal_transaksi', '<=', $tanggal->copy()->endOfDay())
            ->selectRaw('SUM(CASE WHEN jenis_transaksi = ? THEN jumlah ELSE -jumlah END) as saldo', [
                TransaksiRekeningKelompok::JENIS_SETORAN,
            ])
            ->value('saldo') ?? 0.0;
    }

    /**
     * Pecah bunga ke tiap anggota sesuai porsi. Bila belum ada setoran sama
     * sekali, bunga dibukukan sebagai satu baris milik kelompok (id_profile null).
     */
    private function bukukan(RekeningKelompok $rekening, float $totalBunga, Carbon $tanggal): void
    {
        $porsi = $this->porsiService->hitung($rekening);

        $adaSetoran = $porsi->contains(fn (array $row) => $row['setoran'] > 0);

        if (! $adaSetoran) {
            $this->catat($rekening, null, $totalBunga, $tanggal, 'Bunga (belum ada setoran anggota)');

            return;
        }

        $sudahDibagi = 0.0;
        $penerimaTerakhir = $porsi->keys()->last();

        foreach ($porsi as $key => $row) {
            $bagian = $key === $penerimaTerakhir
                ? round($totalBunga - $sudahDibagi, 2)
                : round($totalBunga * ($row['porsi'] / 100), 2);

            $sudahDibagi += $bagian;

            if ($bagian > 0) {
                $this->catat($rekening, $row['id_profile'], $bagian, $tanggal, 'Bunga');
            }
        }
    }

    private function catat(RekeningKelompok $rekening, ?int $idProfile, float $jumlah, Carbon $tanggal, string $keterangan): void
    {
        TransaksiRekeningKelompok::create([
            'rekening_kelompok_id' => $rekening->getKey(),
            'id_profile' => $idProfile,
            'jenis_transaksi' => TransaksiRekeningKelompok::JENIS_SETORAN,
            'jumlah' => $jumlah,
            'tanggal_transaksi' => $tanggal,
            'keterangan' => $keterangan,
            'kode_transaksi' => RekeningKelompok::KODE_BUNGA,
            'kode_teller' => '00',
        ]);
    }
}
