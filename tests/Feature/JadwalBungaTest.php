<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class JadwalBungaTest extends TestCase
{
    /**
     * Ambil ekspresi cron terjadwal untuk command tertentu.
     */
    private function ekspresi(string $command): string
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, $command));

        $this->assertNotNull($event, "Command {$command} tidak terjadwal.");
        $this->assertNotNull($event->expression, "Command {$command} tidak punya ekspresi cron.");

        return (string) $event->expression;
    }

    public function test_bunga_tabungan_reguler_jalan_di_hari_terakhir_setiap_bulan(): void
    {
        $this->assertSame('59 23 L * *', $this->ekspresi('tabungan:hitung-bunga --all'));
    }

    public function test_bunga_rekening_kelompok_jalan_di_hari_terakhir_setiap_bulan(): void
    {
        $this->assertSame('59 23 L * *', $this->ekspresi('rekening-kelompok:hitung-bunga --all'));
    }

    public function test_kedua_jadwal_bunga_terpicu_12_kali_dan_tidak_ada_bulan_terlewat(): void
    {
        foreach (['tabungan:hitung-bunga --all', 'rekening-kelompok:hitung-bunga --all'] as $command) {
            $cron = new CronExpression($this->ekspresi($command));

            $waktu = Carbon::parse('2027-01-01 00:00:00');
            $terpicu = [];

            for ($i = 0; $i < 12; $i++) {
                $waktu = Carbon::instance($cron->getNextRunDate($waktu->copy()->addSecond()));
                $terpicu[] = $waktu->format('Y-m-d');
            }

            $this->assertCount(12, $terpicu, "Jadwal {$command} tidak terpicu 12 kali dalam setahun.");
            $this->assertSame(
                array_map(fn (int $bulan) => Carbon::parse("2027-{$bulan}-01")->endOfMonth()->format('Y-m-d'), range(1, 12)),
                $terpicu,
                "Jadwal {$command} tidak jatuh pada hari terakhir setiap bulan."
            );
        }
    }
}
