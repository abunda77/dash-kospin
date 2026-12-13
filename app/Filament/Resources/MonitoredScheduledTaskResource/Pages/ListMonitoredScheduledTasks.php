<?php

namespace App\Filament\Resources\MonitoredScheduledTaskResource\Pages;

use App\Filament\Resources\MonitoredScheduledTaskResource;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Collection;
use Spatie\ScheduleMonitor\Support\ScheduledTasks\ScheduledTasks;
use Spatie\ScheduleMonitor\Support\ScheduledTasks\Tasks\Task;

class ListMonitoredScheduledTasks extends ListRecords
{
    protected static string $resource = MonitoredScheduledTaskResource::class;

    /**
     * Jadwal yang terdaftar di routes/console.php.
     *
     * File itu hanya dimuat oleh console kernel, jadi pada request web daftar
     * jadwal kosong dan checklist akan tampil tanpa pilihan. Karena itu file
     * dimuat di sini bila memang belum ada jadwal terdaftar.
     *
     * @return Collection<int, Task>
     */
    public static function jadwalTerdaftar(): Collection
    {
        if (count(app(Schedule::class)->events()) === 0) {
            require base_path('routes/console.php');
        }

        return ScheduledTasks::createForSchedule()->uniqueTasks();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')
                ->label('Sync Jadwal')
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->modalHeading('Sync Jadwal Terpantau')
                ->modalDescription('Centang jadwal yang ingin didaftarkan atau diperbarui. Jadwal yang tidak dicentang tidak dihapus, hanya dilewati.')
                ->modalSubmitActionLabel('Sync')
                ->form([
                    CheckboxList::make('tasks')
                        ->label('Jadwal yang diaktifkan')
                        ->options(fn () => static::jadwalTerdaftar()
                            ->mapWithKeys(fn ($task) => [$task->name() => $task->name()])
                            ->all())
                        ->default(fn () => static::jadwalTerdaftar()
                            ->map(fn ($task) => $task->name())
                            ->all())
                        ->columns(1)
                        ->required()
                        ->helperText('Jadwal yang sudah hilang dari routes/console.php dibersihkan otomatis.'),
                ])
                ->action(function (array $data) {
                    $model = config('schedule-monitor.models.monitored_scheduled_task');

                    $semuaTask = static::jadwalTerdaftar();
                    $dipilih = (array) $data['tasks'];

                    $tersimpan = 0;

                    foreach ($semuaTask as $task) {
                        if (! in_array($task->name(), $dipilih, true)) {
                            continue;
                        }

                        $model::updateOrCreate(
                            ['name' => $task->name()],
                            [
                                'type' => $task->type(),
                                'cron_expression' => $task->cronExpression(),
                                'timezone' => $task->timezone(),
                                'grace_time_in_minutes' => $task->graceTimeInMinutes(),
                            ]
                        );

                        $tersimpan++;
                    }

                    $dihapus = $model::query()
                        ->whereNotIn('name', $semuaTask->map(fn ($task) => $task->name())->all())
                        ->delete();

                    Notification::make()
                        ->title('Sync jadwal selesai')
                        ->body("{$tersimpan} jadwal didaftarkan/diperbarui, {$dihapus} jadwal usang dibersihkan.")
                        ->success()
                        ->send();
                }),
        ];
    }
}
