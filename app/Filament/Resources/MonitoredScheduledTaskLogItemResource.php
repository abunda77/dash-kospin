<?php

namespace App\Filament\Resources;

use Mvenghaus\FilamentScheduleMonitor\Filament\Resources\MonitoredScheduledTaskLogItemResource as BaseResource;

/**
 * Tetap didaftarkan agar halaman log scheduler tidak hilang setelah
 * plugin bawaan dilepas dari AdminPanelProvider.
 */
class MonitoredScheduledTaskLogItemResource extends BaseResource {}
