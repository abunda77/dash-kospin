<?php

namespace Tests\Feature;

use App\Filament\Resources\MonitoredScheduledTaskResource\Pages\ListMonitoredScheduledTasks;
use App\Models\Admin;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Facade;
use Livewire\Livewire;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Tests\TestCase;

class ScheduleMonitorSyncTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(Admin::query()->firstOrFail(), 'admin');
    }

    public function test_halaman_jadwal_terpantau_dapat_dibuka(): void
    {
        Livewire::test(ListMonitoredScheduledTasks::class)
            ->assertStatus(200)
            ->assertSuccessful();
    }

    public function test_checklist_tetap_terisi_walau_routes_console_belum_dimuat(): void
    {
        $this->kosongkanSchedule();

        $this->assertCount(0, app(Schedule::class)->events(), 'Prasyarat: schedule harus kosong dulu.');

        $jadwal = ListMonitoredScheduledTasks::jadwalTerdaftar();

        $this->assertGreaterThanOrEqual(6, $jadwal->count());
        $this->assertTrue($jadwal->contains(fn ($task) => $task->name() === 'tabungan:hitung-bunga --all'));
        $this->assertTrue($jadwal->contains(fn ($task) => $task->name() === 'rekening-kelompok:hitung-bunga --all'));
    }

    public function test_checklist_pada_modal_sync_punya_pilihan_dan_tercentang_semua(): void
    {
        $this->kosongkanSchedule();

        $namaJadwal = ListMonitoredScheduledTasks::jadwalTerdaftar()->map(fn ($task) => $task->name())->all();

        $this->assertNotEmpty($namaJadwal);

        Livewire::test(ListMonitoredScheduledTasks::class)
            ->mountAction('sync')
            ->assertActionDataSet(['tasks' => $namaJadwal]);
    }

    /**
     * Tiru kondisi request web: routes/console.php belum dimuat.
     */
    private function kosongkanSchedule(): void
    {
        $this->app->instance(Schedule::class, new Schedule);
        Facade::clearResolvedInstance(Schedule::class);
    }

    public function test_aksi_sync_mendaftarkan_jadwal_yang_dicentang(): void
    {
        MonitoredScheduledTask::query()->where('name', 'inspire')->delete();

        $this->assertDatabaseMissing('monitored_scheduled_tasks', ['name' => 'inspire']);

        Livewire::test(ListMonitoredScheduledTasks::class)
            ->callAction('sync', data: ['tasks' => ['inspire']])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('monitored_scheduled_tasks', [
            'name' => 'inspire',
            'cron_expression' => '0 * * * *',
        ]);
    }

    public function test_aksi_sync_menyegarkan_cron_yang_basi(): void
    {
        MonitoredScheduledTask::query()
            ->where('name', 'tabungan:hitung-bunga --all')
            ->update(['cron_expression' => '59 23 31 * *']);

        Livewire::test(ListMonitoredScheduledTasks::class)
            ->callAction('sync', data: ['tasks' => ['tabungan:hitung-bunga --all']])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('monitored_scheduled_tasks', [
            'name' => 'tabungan:hitung-bunga --all',
            'cron_expression' => '59 23 L * *',
        ]);
    }

    public function test_aksi_sync_tidak_menghapus_jadwal_yang_tidak_dicentang(): void
    {
        Livewire::test(ListMonitoredScheduledTasks::class)
            ->callAction('sync', data: ['tasks' => ['inspire']])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('monitored_scheduled_tasks', ['name' => 'barcode:cleanup-logs --days=90']);
    }

    public function test_aksi_sync_membersihkan_jadwal_yang_sudah_tidak_ada_di_schedule(): void
    {
        MonitoredScheduledTask::query()->create([
            'name' => 'command:lama-yang-sudah-dihapus',
            'type' => 'command',
            'cron_expression' => '0 0 * * *',
            'timezone' => 'Asia/Makassar',
            'grace_time_in_minutes' => 5,
        ]);

        Livewire::test(ListMonitoredScheduledTasks::class)
            ->callAction('sync', data: ['tasks' => ['inspire']])
            ->assertHasNoActionErrors();

        $this->assertDatabaseMissing('monitored_scheduled_tasks', ['name' => 'command:lama-yang-sudah-dihapus']);
    }
}
