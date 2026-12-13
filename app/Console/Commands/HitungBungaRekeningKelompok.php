<?php

namespace App\Console\Commands;

use App\Models\RekeningKelompok;
use App\Models\TransaksiRekeningKelompok;
use App\Services\HitungBungaRekeningKelompokService;
use Carbon\Carbon;
use Illuminate\Console\Command;

use function Laravel\Prompts\info;
use function Laravel\Prompts\progress;

class HitungBungaRekeningKelompok extends Command
{
    protected $signature = 'rekening-kelompok:hitung-bunga
                            {--all : Hitung bunga semua rekening kelompok aktif pada bulan berjalan}
                            {--hapus-duplikat : Hapus duplikat baris bunga per rekening per bulan}';

    protected $description = 'Menghitung bunga rekening kelompok berdasarkan saldo harian, dipecah ke anggota sesuai porsi.';

    public function handle(HitungBungaRekeningKelompokService $service): int
    {
        if ($this->option('hapus-duplikat')) {
            $this->hapusDuplikat();

            return self::SUCCESS;
        }

        if (! $this->option('all')) {
            $this->error('Jalankan dengan --all. Perintah ini tidak interaktif.');

            return self::FAILURE;
        }

        $this->hitungSemua($service);

        return self::SUCCESS;
    }

    private function hitungSemua(HitungBungaRekeningKelompokService $service): void
    {
        $rekening = RekeningKelompok::query()
            ->where('status', 'aktif')
            ->get();

        if ($rekening->isEmpty()) {
            info('Tidak ada rekening kelompok aktif.');

            return;
        }

        $total = 0.0;

        progress(
            label: 'Menghitung bunga rekening kelompok',
            steps: $rekening,
            callback: function (RekeningKelompok $item) use ($service, &$total) {
                $total += $service->hitung($item);
            },
            hint: 'Proses ini mungkin membutuhkan beberapa waktu.'
        );

        $this->newLine();
        info('Total bunga dibukukan: Rp '.number_format($total, 2, ',', '.'));
    }

    private function hapusDuplikat(): void
    {
        $this->info('Mencari duplikat perhitungan bunga...');

        $baris = TransaksiRekeningKelompok::query()
            ->where('kode_transaksi', RekeningKelompok::KODE_BUNGA)
            ->orderBy('tanggal_transaksi')
            ->get(['id', 'rekening_kelompok_id', 'tanggal_transaksi']);

        $duplikat = $baris
            ->groupBy(fn (TransaksiRekeningKelompok $row) => $row->rekening_kelompok_id.'|'.Carbon::parse($row->tanggal_transaksi)->format('Y-m'))
            ->filter(fn ($group) => $group->count() > 1);

        if ($duplikat->isEmpty()) {
            $this->info('Tidak ditemukan duplikat perhitungan bunga.');

            return;
        }

        foreach ($duplikat as $group) {
            $group->skip(1)->each(fn (TransaksiRekeningKelompok $row) => $row->delete());
        }

        $this->info('Menghapus '.$duplikat->count().' kelompok baris bunga duplikat.');
    }
}
