<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MonitoredScheduledTaskResource\Pages;
use Mvenghaus\FilamentScheduleMonitor\Filament\Resources\MonitoredScheduledTaskResource as BaseResource;

/**
 * Menggantikan resource bawaan plugin agar halaman daftar punya aksi Sync.
 * Plugin-nya sengaja tidak didaftarkan lagi di AdminPanelProvider supaya
 * tidak ada dua resource dengan slug yang sama.
 */
class MonitoredScheduledTaskResource extends BaseResource
{
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMonitoredScheduledTasks::route('/'),
        ];
    }
}
