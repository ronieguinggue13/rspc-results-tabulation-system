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
            'school' => 'Sample School',
            'school_paper_name' => 'The Campus Voice',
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
            ->assertSee('News Writing')
            ->assertSee('School and school-paper masterlist')
            ->assertSee('School performance by level')
            ->assertSee('Sample School')
            ->assertSee('The Campus Voice')
            ->assertSee('10.00');

        $this->actingAs($admin)
            ->get(route('admin.reports.contest.xlsx', $contest))
            ->assertOk()
            ->assertDownload("official-results-contest-{$contest->id}.xlsx");
    }

    public function test_id_card_print_views_include_qr_cards(): void
    {
        foreach (['super_admin', 'delegation_official', 'proctor'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create();
        $division = Division::factory()->create(['code' => 'ADN']);
        Contestant::factory()->for($division)->for($contest)->create([
            'registration_id' => 'NWEE-12345',
            'full_name' => 'LEARNER CONTESTANT',
            'coach' => 'Coach Example',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.learner-coach-cards', $contest))
            ->assertOk()
            ->assertSee('Learner-Contestant')
            ->assertSee('Coach')
            ->assertSee('LEARNER CONTESTANT')
            ->assertSee('NWEE-12345');

        $this->actingAs($admin)
            ->get(route('admin.reports.id-cards', [
                'division_id' => $division->id,
                'contest_id' => $contest->id,
                'role' => 'learner_contestant',
            ]))
            ->assertOk()
            ->assertSee('Division')
            ->assertSee('Event')
            ->assertSee('Role')
            ->assertSee('LEARNER CONTESTANT')
            ->assertDontSee('Coach Example');

        $delegationOfficial = User::factory()->create(['name' => 'Delegation Official']);
        $delegationOfficial->assignRole('delegation_official');

        $this->actingAs($admin)
            ->get(route('admin.reports.official-cards'))
            ->assertOk()
            ->assertSee('Delegation Official')
            ->assertSee('Regional Schools Press Conference');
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

        $this->assertDatabaseHas('print_logs', [
            'contest_id' => $contest->id,
            'user_id' => $admin->id,
            'account_name' => $admin->name,
            'document_type' => 'official_results',
            'contest_status' => $contest->status,
        ]);
    }
}
