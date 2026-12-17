<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PlacementPointsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_persist_and_audit_placement_points(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $this->actingAs($admin)
            ->post(route('admin.settings.placement-points'), [
                'first' => 12,
                'second' => 8,
                'third' => 6,
            ])
            ->assertSessionHas('status', 'Placement points updated.');

        $this->assertDatabaseHas('app_settings', [
            'key' => 'placement_points',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'updated_placement_points',
            'model_id' => 'placement_points',
        ]);

        $this->assertSame(
            [1 => 12.0, 2 => 8.0, 3 => 6.0],
            app(PlacementPointsService::class)->getPointsMap()
        );

        $this->actingAs($admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('Placement points updated')
            ->assertSee('Audit log');
    }

    public function test_settings_are_available_only_to_super_admins(): void
    {
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('RTWG_admin', 'web');
        $rtwg = User::factory()->create();
        $rtwg->assignRole('RTWG_admin');
        $target = User::factory()->create();

        $this->actingAs($rtwg)->get(route('dashboard'))
            ->assertOk()->assertDontSee(route('admin.settings.index'))
            ->assertSee(route('admin.tabulation.index'));
        $this->get(route('admin.settings.index'))->assertForbidden();
        $this->post(route('admin.settings.placement-points'))->assertForbidden();
        $this->post(route('admin.settings.users.store'))->assertForbidden();
        $this->put(route('admin.settings.users.update', $target))->assertForbidden();
        $this->post(route('admin.settings.users.events', $target))->assertForbidden();
        $this->delete(route('admin.settings.users.destroy', $target))->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()->assertSee(route('admin.settings.index'));
        $this->get(route('admin.settings.index'))->assertOk();
    }
}
