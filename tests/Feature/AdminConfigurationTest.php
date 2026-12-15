<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Criterion;
use App\Models\Division;
use App\Models\User;
use App\Services\ContestantPenaltyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_max_scores_without_a_weight_total_rule(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $criterion = Criterion::create([
            'category_id' => $category->id,
            'group_name' => 'General',
            'name' => 'Content',
            'weight_percent' => 50,
            'max_points' => 100,
            'sort' => 1,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.criteria.update', $category), [
                'criteria' => [[
                    'id' => $criterion->id,
                    'group_name' => 'General',
                    'name' => 'Content',
                    'max_points' => 0,
                    'sort' => 1,
                ]],
            ])
            ->assertSessionHasErrors('criteria.0.max_points');

        $this->actingAs($admin)
            ->post(route('admin.criteria.update', $category), [
                'criteria' => [[
                    'id' => $criterion->id,
                    'group_name' => 'General',
                    'name' => 'Total',
                    'max_points' => 50,
                    'sort' => 1,
                ]],
            ])
            ->assertSessionHas('status', 'Category criteria updated.');

        $this->assertDatabaseHas('criteria', [
            'id' => $criterion->id,
            'name' => 'Total',
            'max_points' => 50,
        ]);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_radio_time_record_computes_deduction_and_copyrighted_music_only_zeros_infomercial(): void
    {
        $category = ContestCategory::factory()->create([
            'name' => 'Radio Script Writing & Broadcasting',
            'type' => 'group',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'status' => 'ongoing',
        ]);
        $division = Division::factory()->create();
        $contestant = Contestant::factory()->for($division)->for($contest)->create();
        $admin = User::factory()->create();

        app(ContestantPenaltyService::class)->save(
            $contest,
            $contestant,
            [
                'seconds_over_under' => 25,
                'is_disqualified' => false,
            ],
            $admin->id,
            '127.0.0.1'
        );

        $this->assertDatabaseHas('time_records', [
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'seconds_over_under' => 25,
            'deduction_points' => 3,
        ]);

        app(ContestantPenaltyService::class)->save(
            $contest,
            $contestant,
            [
                'seconds_over_under' => 0,
                'is_disqualified' => false,
                'dq_reason' => 'copyrighted_music_in_infomercial',
            ],
            $admin->id,
            '127.0.0.1'
        );

        $this->assertDatabaseHas('final_results', [
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'is_disqualified' => false,
            'dq_reason' => 'copyrighted_music_in_infomercial',
        ]);
        $this->assertDatabaseCount('audit_logs', 2);
    }
}
