<?php

namespace Tests\Feature;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\ContestCategory;
use App\Models\Division;
use App\Models\FinalResult;
use App\Models\TeamMember;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicResultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_presentation_reveals_published_top_three_in_reverse_order_then_recap(): void
    {
        $category = ContestCategory::factory()->create(['name' => 'News Writing', 'type' => 'individual']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'published']);
        $draft = Contest::factory()->for($category, 'category')->create([
            'status' => 'draft',
            'level' => $contest->level,
            'language' => $contest->language === 'English' ? 'Filipino' : 'English',
        ]);
        $division = Division::factory()->create(['name' => 'Example Division', 'code' => 'EXA']);

        foreach ([
            [$contest, 'Winner One', 1, false],
            [$contest, 'Winner Two', 2, false],
            [$contest, 'Winner Three', 3, false],
            [$contest, 'Tied Third', 3, false],
            [$contest, 'Fourth Place', 4, false],
            [$contest, 'Disqualified', 1, true],
            [$draft, 'Unpublished Winner', 1, false],
        ] as [$event, $name, $rank, $disqualified]) {
            $entry = Contestant::factory()->for($division)->for($event)->create([
                'full_name' => $name,
                'school' => 'Example School',
            ]);
            FinalResult::factory()->create([
                'contest_id' => $event->id,
                'contestant_id' => $entry->id,
                'final_rank' => $rank,
                'is_disqualified' => $disqualified,
            ]);
        }

        $response = $this->get(route('public.results.presentation'))
            ->assertOk()
            ->assertSee('Winner One')
            ->assertSee('Tied Third')
            ->assertSee('Example School')
            ->assertSee('Example Division')
            ->assertDontSee('Fourth Place')
            ->assertDontSee('Disqualified')
            ->assertDontSee('Unpublished Winner');

        $document = new DOMDocument;
        @$document->loadHTML($response->getContent());
        $slides = (new DOMXPath($document))->query('//section[contains(concat(" ", normalize-space(@class), " "), " slide ")]');
        $this->assertSame(4, $slides->length);
        $this->assertSame(['3', '2', '1', 'recap'], array_map(
            fn ($slide) => $slide->getAttribute('data-place'),
            iterator_to_array($slides)
        ));
        $this->assertFalse($slides->item(0)->hasAttribute('hidden'));
        $this->assertTrue($slides->item(2)->hasAttribute('hidden'));
        $this->assertStringContainsString('Tied Third', $slides->item(0)->textContent);
        $this->assertStringContainsString('Winner One', $slides->item(3)->textContent);
    }

    public function test_presentation_includes_group_members_and_handles_no_published_results(): void
    {
        $this->get(route('public.results.presentation'))
            ->assertOk()
            ->assertSee('No published top-three results are available yet.');

        $category = ContestCategory::factory()->create(['type' => 'group']);
        $contest = Contest::factory()->for($category, 'category')->create(['status' => 'published']);
        $entry = Contestant::factory()->for($contest)->create(['full_name' => 'Division Team']);
        TeamMember::factory()->for($entry, 'contestant')->create([
            'name' => 'Team Member',
            'school' => 'Member School',
        ]);
        FinalResult::factory()->create([
            'contest_id' => $contest->id,
            'contestant_id' => $entry->id,
            'final_rank' => 1,
        ]);

        $this->get(route('public.results.presentation'))
            ->assertOk()
            ->assertSee('Division Team')
            ->assertSee('Team Member')
            ->assertSee('Member School');
    }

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

        $this->get(route('public.results.index'))
            ->assertOk()
            ->assertSee('Published Results')
            ->assertSee('School Paper Contests')
            ->assertSee('Individual Contests')
            ->assertSee('Group Contests')
            ->assertSee('News Writing')
            ->assertDontSee('Secondary');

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
