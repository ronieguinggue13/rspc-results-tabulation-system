<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\FinalResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicResultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_results_lists_only_published_contests(): void
    {
        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $published = Contest::factory()->for($category, 'category')->create([
            'level' => 'Elementary',
            'language' => 'English',
            'status' => 'published',
        ]);
        $draft = Contest::factory()->for($category, 'category')->create([
            'level' => 'Secondary',
            'language' => 'Filipino',
            'status' => 'draft',
        ]);
        $groupCategory = ContestCategory::factory()->create([
            'name' => 'Radio Group Category',
            'type' => 'group',
        ]);
        Contest::factory()->for($groupCategory, 'category')->create([
            'status' => 'published',
        ]);

        $this->get(route('public.results.index'))
            ->assertOk()
            ->assertSee('Published Results')
            ->assertSee('News Writing')
            ->assertSee('Radio Group Category')
            ->assertDontSee('Secondary');

        $this->get(route('public.results.index', ['group' => 'individual']))
            ->assertOk()
            ->assertSee('News Writing')
            ->assertDontSee('Radio Group Category');

        $this->get(route('public.results.show', $published))
            ->assertOk();

        $this->get(route('public.results.show', $draft))
            ->assertNotFound();
    }

    public function test_public_contest_page_shows_blind_winners_without_judge_scores(): void
    {
        $category = ContestCategory::factory()->create([
            'name' => 'News Writing',
            'type' => 'individual',
        ]);
        $contest = Contest::factory()->for($category, 'category')->create([
            'status' => 'published',
        ]);
        $division = Division::factory()->create([
            'code' => 'ADN',
            'name' => 'Agusan del Norte',
        ]);
        $contestant = Contestant::factory()->for($division)->for($contest)->create([
            'full_name' => 'Private Contestant',
            'pen_name' => 'ADN-001-E',
        ]);
        FinalResult::create([
            'contest_id' => $contest->id,
            'contestant_id' => $contestant->id,
            'rank_sum' => 6,
            'final_rank' => 1,
            'is_disqualified' => false,
        ]);

        $this->get(route('public.results.show', $contest))
            ->assertOk()
            ->assertSee('ADN-001-E')
            ->assertSee('ADN')
            ->assertDontSee('Private Contestant')
            ->assertDontSee('judge')
            ->assertDontSee('Judge');
    }
}
