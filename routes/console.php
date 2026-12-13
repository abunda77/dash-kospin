<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
/  $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Jalankan setiap akhir bulan pukul 23:59.
// Pakai cron "L" (hari terakhir bulan), bukan monthlyOn(date('t')) yang
// dievaluasi saat file ini di-load sehingga hanya jalan di bulan ber-31 hari.
Schedule::command('tabungan:hitung-bunga --all')
    ->cron('59 23 L * *')
    ->after(function () {
        Artisan::call('tabungan:hitung-bunga --hapus-duplikat');
    });

// Bunga rekening kelompok: pakai cron "L" (hari terakhir bulan), bukan
// monthlyOn(date('t')) maupun lastDayOfMonth() yang keduanya dievaluasi saat
// file ini di-load sehingga meleset bila worker tidak restart lintas bulan.
Schedule::command('rekening-kelompok:hitung-bunga --all')
    ->cron('59 23 L * *')
    ->after(function () {
        Artisan::call('rekening-kelompok:hitung-bunga --hapus-duplikat');
    });
// Jalankan backup database setiap hari pukul 00:00
Schedule::command('backup:run --only-db')->everyFourHours();

// Cleanup old barcode scan logs every week (keep 90 days)
Schedule::command('barcode:cleanup-logs --days=90')
    ->weekly()
    ->sundays()
    ->at('02:00')
    ->description('Cleanup barcode scan logs older than 90 days');

Schedule::command('setorans:kadaluarsa-tidak-dibayar')
    ->everyMinute()
    ->withoutOverlapping();
