<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_reports_and_download_official_excel(): void
    {
        Role::findOrCreate('super_admin', 'web');

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'status' => 'published',
        ]);
        $division = Division::factory()->create(['code' => 'ADN']);
        $contestant = Contestant::factory()->for($division)->for($contest)->create([
            'pen_name' => 'ADN-001-E',
        ]);
        FinalResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'rank_sum' => 6,
            'final_rank' => 1,
            'is_disqualified' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Official contest results')
            ->assertSee('News Writing');

        $this->actingAs($admin)
            ->get(route('admin.reports.contest.xlsx', $contest))
            ->assertOk()
            ->assertDownload("official-results-contest-{$contest->id}.xlsx");
    }

    public function test_official_pdf_download_is_available(): void
    {
        Role::findOrCreate('super_admin', 'web');

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $category = ContestCategory::factory()->create([
            'name' => 'Feature Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create();

        $this->actingAs($admin)
            ->get(route('admin.reports.contest.pdf', $contest))
            ->assertOk()
            ->assertHeader(
                'content-disposition',
                'attachment; filename=official-results-contest-'.$contest->id.'.pdf'
            );
    }
}
