<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\ContestCategory;
use App\Models\User;
use App\Services\ContestStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ContestStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_lock_unlock_publish_and_audit_status_changes(): void
    {
        Role::findOrCreate('super_admin', 'web');

        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'status' => 'ongoing',
        ]);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $service = app(ContestStatusService::class);
        $service->change($contest, 'lock', $admin->id, '127.0.0.1');
        $this->assertSame('locked', $contest->fresh()->status);

        $service->change($contest->fresh(), 'publish', $admin->id, '127.0.0.1');
        $this->assertSame('published', $contest->fresh()->status);

        $service->change($contest->fresh(), 'unlock', $admin->id, '127.0.0.1');
        $this->assertSame('locked', $contest->fresh()->status);

        $this->assertDatabaseCount('audit_logs', 3);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'changed_contest_status_from_ongoing_to_locked',
            'model_id' => (string) $contest->id,
            'ip' => '127.0.0.1',
        ]);
    }

    public function test_contest_must_be_locked_before_publication(): void
    {
        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'status' => 'ongoing',
        ]);
        $admin = User::factory()->create();

        $this->expectException(ValidationException::class);

        app(ContestStatusService::class)->change(
            $contest,
            'publish',
            $admin->id,
            '127.0.0.1'
        );
    }
}
