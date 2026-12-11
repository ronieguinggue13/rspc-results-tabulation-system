<?php

namespace Tests\Unit;

use App\Services\Tabulation\DisqualificationResolver;
use App\Services\Tabulation\GroupRanker;
use App\Services\Tabulation\PhaseRanker;
use App\Services\Tabulation\RankSumCalculator;
use App\Services\Tabulation\TieBreaker;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class TabulationRankingTest extends TestCase
{
    public function test_phase_scores_are_weighted_averaged_and_competition_ranked(): void
    {
        $results = (new PhaseRanker)->rank(
            1,
            ['A', 'B', 'C'],
            [
                ['id' => 1, 'weight_percent' => 50, 'max_points' => 100],
                ['id' => 2, 'weight_percent' => 50, 'max_points' => 100],
            ],
            [
                'A' => ['judge1' => [1 => 80, 2 => 80], 'judge2' => [1 => 100, 2 => 60]],
                'B' => ['judge1' => [1 => 90, 2 => 70]],
                'C' => ['judge1' => [1 => 60, 2 => 80]],
            ]
        );

        $byContestant = array_column($results, null, 'contestant_id');

        $this->assertSame(80.0, $byContestant['A']['total_score']);
        $this->assertSame(80.0, $byContestant['B']['total_score']);
        $this->assertSame(70.0, $byContestant['C']['total_score']);
        $this->assertSame(1, $byContestant['A']['rank']);
        $this->assertSame(1, $byContestant['B']['rank']);
        $this->assertSame(3, $byContestant['C']['rank']);
    }

    public function test_phase_one_and_phase_two_allow_competition_ties(): void
    {
        $phaseRanker = new PhaseRanker;
        $criterion = [['id' => 1, 'weight_percent' => 100, 'max_points' => 100]];

        foreach ([1, 2] as $phase) {
            $results = $phaseRanker->rank(
                $phase,
                ['A', 'B', 'C'],
                $criterion,
                [
                    'A' => ['judge1' => [1 => 90]],
                    'B' => ['judge1' => [1 => 90]],
                    'C' => ['judge1' => [1 => 80]],
                ]
            );
            $byContestant = array_column($results, null, 'contestant_id');

            $this->assertSame(1, $byContestant['A']['rank']);
            $this->assertSame(1, $byContestant['B']['rank']);
            $this->assertSame(3, $byContestant['C']['rank']);
        }
    }

    public function test_phase_ranker_rejects_criterion_sets_that_do_not_total_one_hundred(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PhaseRanker)->rank(
            1,
            ['A'],
            [['id' => 1, 'weight_percent' => 90, 'max_points' => 100]],
            ['A' => ['judge1' => [1 => 90]]]
        );
    }

    public function test_phase_ranker_rejects_phase_numbers_outside_the_three_phases(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PhaseRanker)->rank(4, [], [], []);
    }

    public function test_copyrighted_music_zeroes_only_infomercial_and_dq_entries_are_unranked(): void
    {
        $criteria = [
            ['id' => 10, 'name' => 'Infomercial', 'weight_percent' => 20, 'max_points' => 100],
            ['id' => 11, 'name' => 'Content', 'weight_percent' => 80, 'max_points' => 100],
        ];
        $disqualification = (new DisqualificationResolver)->resolve(
            ['A' => 'copyrighted_music_in_infomercial', 'B' => 'plagiarism'],
            $criteria
        );
        $results = (new PhaseRanker)->rank(
            1,
            ['A', 'B', 'C'],
            $criteria,
            [
                'A' => ['judge1' => [10 => 100, 11 => 80]],
                'B' => ['judge1' => [10 => 100, 11 => 100]],
                'C' => ['judge1' => [10 => 0, 11 => 80]],
            ],
            $disqualification['disqualified_ids'],
            $disqualification['zeroed_criteria_by_contestant']
        );

        $byContestant = array_column($results, null, 'contestant_id');

        $this->assertSame(64.0, $byContestant['A']['total_score']);
        $this->assertSame(1, $byContestant['A']['rank']);
        $this->assertTrue($byContestant['B']['is_disqualified']);
        $this->assertNull($byContestant['B']['rank']);
        $this->assertSame([10], $disqualification['zeroed_criteria_by_contestant']['A']);
    }

    public function test_rank_sum_uses_three_phase_example_and_tie_break_hierarchy(): void
    {
        $calculator = new RankSumCalculator(new TieBreaker);
        $results = $calculator->calculate([
            'A' => [1 => 1, 2 => 2, 3 => 3],
            'B' => [1 => 2, 2 => 2, 3 => 4],
        ]);
        $byContestant = array_column($results, null, 'contestant_id');

        $this->assertSame(6, $byContestant['A']['rank_sum']);
        $this->assertSame(8, $byContestant['B']['rank_sum']);
        $this->assertSame(1, $byContestant['A']['final_rank']);
        $this->assertSame(2, $byContestant['B']['final_rank']);
    }

    public function test_rank_sum_tiebreak_prefers_more_phase_wins_before_phase_three_rank(): void
    {
        $results = (new RankSumCalculator(new TieBreaker))->calculate([
            'A' => [1 => 1, 2 => 3, 3 => 3],
            'B' => [1 => 2, 2 => 2, 3 => 3],
        ]);
        $byContestant = array_column($results, null, 'contestant_id');

        $this->assertSame(1, $byContestant['A']['final_rank']);
        $this->assertSame(2, $byContestant['B']['final_rank']);
    }

    public function test_rank_sum_flags_only_ties_left_after_phase_three_tiebreak(): void
    {
        $results = (new RankSumCalculator(new TieBreaker))->calculate([
            'A' => [1 => 1, 2 => 2, 3 => 3],
            'B' => [1 => 3, 2 => 2, 3 => 1],
            'C' => [1 => 1, 2 => 2, 3 => 3],
        ]);
        $byContestant = array_column($results, null, 'contestant_id');

        $this->assertSame(1, $byContestant['B']['final_rank']);
        $this->assertTrue($byContestant['A']['needs_committee_decision']);
        $this->assertTrue($byContestant['C']['needs_committee_decision']);
        $this->assertNull($byContestant['A']['final_rank']);
        $this->assertNull($byContestant['C']['final_rank']);
    }

    public function test_group_ranker_sums_judge_places_and_excludes_disqualified_teams(): void
    {
        $results = (new GroupRanker)->rank([
            'judge1' => ['A' => 2, 'B' => 1, 'C' => 3, 'D' => 5, 'E' => 4],
            'judge2' => ['A' => 1, 'B' => 2, 'C' => 3, 'D' => 4, 'E' => 5],
            'judge3' => ['A' => 3, 'B' => 2, 'C' => 1, 'D' => 5, 'E' => 4],
        ]);
        $byContestant = array_column($results, null, 'contestant_id');

        $this->assertSame([6, 5, 7, 14, 13], array_map(
            static fn (string $id): int => $byContestant[$id]['rank_total'],
            ['A', 'B', 'C', 'D', 'E']
        ));
        $this->assertSame([2, 1, 3, 5, 4], array_map(
            static fn (string $id): int => $byContestant[$id]['rank'],
            ['A', 'B', 'C', 'D', 'E']
        ));

        $withDisqualification = (new GroupRanker)->rank([
            'judge1' => ['DQ' => 1, 'A' => 2, 'B' => 3],
        ], ['DQ']);
        $ranked = array_column($withDisqualification, null, 'contestant_id');

        $this->assertSame(1, $ranked['A']['rank_total']);
        $this->assertSame(2, $ranked['B']['rank_total']);
        $this->assertNull($ranked['DQ']['rank']);
    }

    public function test_group_ranker_uses_competition_ranks_for_equal_rank_totals(): void
    {
        $results = (new GroupRanker)->rank([
            'judge1' => ['A' => 1, 'B' => 2, 'C' => 3],
            'judge2' => ['A' => 2, 'B' => 1, 'C' => 3],
        ]);
        $byContestant = array_column($results, null, 'contestant_id');

        $this->assertSame(3, $byContestant['A']['rank_total']);
        $this->assertSame(3, $byContestant['B']['rank_total']);
        $this->assertSame(1, $byContestant['A']['rank']);
        $this->assertSame(1, $byContestant['B']['rank']);
        $this->assertSame(3, $byContestant['C']['rank']);
    }
}
