<?php

namespace Tests\Feature;

use App\Filament\Resources\ActivityResource\Pages\ManageActivities;
use App\Models\Admin;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;
use TomatoPHP\FilamentLogger\Models\Activity;

class ActivityRemoteAddressLinkTest extends TestCase
{
    use DatabaseTransactions;

    public function test_kolom_remote_address_menautkan_ke_check_host(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $admin = Admin::create([
            'name' => 'Admin Activity Link Test',
            'email' => 'admin-activity-link@kospin.com',
            'password' => bcrypt('password'),
        ]);

        $admin->assignRole('super_admin');

        $this->actingAs($admin, 'admin');

        $activity = Activity::query()->create([
            'request_hash' => 'test-hash-'.uniqid(),
            'remote_address' => '182.4.102.24',
            'method' => 'GET',
            'url' => '/admin/activities',
            'status' => 200,
            'response_time' => 0.12,
        ]);

        Livewire::test(ManageActivities::class)
            ->assertSuccessful()
            ->assertSee('https://check-host.net/ip-info?host=182.4.102.24', escape: false)
            ->assertSee($activity->remote_address);
    }
}
