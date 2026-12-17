<?php

namespace Tests\Unit;

use App\Services\Tabulation\DisqualificationResolver;
use App\Services\Tabulation\GroupRanker;
use App\Services\Tabulation\PhaseRanker;
use App\Services\Tabulation\RankSumCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class TabulationRankingTest extends TestCase
{
    public function test_phase_scores_sum_criterion_points_average_judges_and_competition_rank(): void
    {
        $results = (new PhaseRanker)->rank(
            1,
            ['A', 'B', 'C'],
            [
                ['id' => 1, 'max_points' => 50],
                ['id' => 2, 'max_points' => 50],
            ],
            [
                'A' => ['judge1' => [1 => 40, 2 => 40], 'judge2' => [1 => 50, 2 => 30]],
                'B' => ['judge1' => [1 => 45, 2 => 35]],
                'C' => ['judge1' => [1 => 30, 2 => 40]],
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

    public function test_scores_sum_to_eighty_six_for_fifty_forty_and_ten_point_maxima(): void
    {
        $results = (new PhaseRanker)->rank(
            1,
            ['A'],
            [
                ['id' => 1, 'max_points' => 50],
                ['id' => 2, 'max_points' => 40],
                ['id' => 3, 'max_points' => 10],
            ],
            [
                'A' => ['judge1' => [1 => 38, 2 => 38, 3 => 10]],
            ]
        );

        $this->assertSame(86.0, $results[0]['total_score']);
    }

    public function test_phase_ranker_rejects_scores_above_the_criterion_maximum(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PhaseRanker)->rank(
            1,
            ['A'],
            [
                ['id' => 1, 'max_points' => 50],
                ['id' => 2, 'max_points' => 50],
            ],
            [
                'A' => ['judge1' => [1 => 51, 2 => 49]],
            ]
        );
    }

    public function test_phase_one_and_phase_two_allow_competition_ties(): void
    {
        $phaseRanker = new PhaseRanker;
        $criterion = [['id' => 1, 'max_points' => 100]];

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

    public function test_phase_ranker_accepts_a_maximum_score_total_other_than_one_hundred(): void
    {
        $results = (new PhaseRanker)->rank(
            1,
            ['A'],
            [['id' => 1, 'max_points' => 80]],
            ['A' => ['judge1' => [1 => 75]]]
        );

        $this->assertSame(75.0, $results[0]['total_score']);
    }

    public function test_phase_ranker_rejects_phase_numbers_outside_the_three_phases(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PhaseRanker)->rank(4, [], [], []);
    }

    public function test_copyrighted_music_zeroes_only_infomercial_and_dq_entries_are_unranked(): void
    {
        $criteria = [
            ['id' => 10, 'name' => 'Infomercial', 'max_points' => 20],
            ['id' => 11, 'name' => 'Content', 'max_points' => 80],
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
                'A' => ['judge1' => [10 => 20, 11 => 80]],
                'B' => ['judge1' => [10 => 20, 11 => 80]],
                'C' => ['judge1' => [10 => 0, 11 => 70]],
            ],
            $disqualification['disqualified_ids'],
            $disqualification['zeroed_criteria_by_contestant']
        );

        $byContestant = array_column($results, null, 'contestant_id');

        $this->assertSame(80.0, $byContestant['A']['total_score']);
        $this->assertSame(1, $byContestant['A']['rank']);
        $this->assertTrue($byContestant['B']['is_disqualified']);
        $this->assertNull($byContestant['B']['rank']);
        $this->assertSame([10], $disqualification['zeroed_criteria_by_contestant']['A']);
    }

    public function test_rank_sum_uses_three_phase_example_and_tie_break_hierarchy(): void
    {
        $calculator = new RankSumCalculator;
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

    public function test_equal_rank_sums_require_a_decision_even_when_phase_ranks_differ(): void
    {
        $results = (new RankSumCalculator)->calculate([
            'A' => [1 => 1, 2 => 3, 3 => 3],
            'B' => [1 => 2, 2 => 2, 3 => 3],
        ]);
        $byContestant = array_column($results, null, 'contestant_id');

        $this->assertNull($byContestant['A']['final_rank']);
        $this->assertNull($byContestant['B']['final_rank']);
        $this->assertTrue($byContestant['A']['needs_committee_decision']);
        $this->assertTrue($byContestant['B']['needs_committee_decision']);
    }

    public function test_rank_sum_flags_all_entries_with_the_same_sum(): void
    {
        $results = (new RankSumCalculator)->calculate([
            'A' => [1 => 1, 2 => 2, 3 => 3],
            'B' => [1 => 3, 2 => 2, 3 => 1],
            'C' => [1 => 1, 2 => 2, 3 => 3],
        ]);
        $byContestant = array_column($results, null, 'contestant_id');

        $this->assertNull($byContestant['B']['final_rank']);
        $this->assertTrue($byContestant['B']['needs_committee_decision']);
        $this->assertTrue($byContestant['A']['needs_committee_decision']);
        $this->assertTrue($byContestant['C']['needs_committee_decision']);
        $this->assertNull($byContestant['A']['final_rank']);
        $this->assertNull($byContestant['C']['final_rank']);
    }

    public function test_rank_sum_retains_ties_starting_below_third_place(): void
    {
        $results = (new RankSumCalculator)->calculate([
            'A' => [1 => 1, 2 => 1, 3 => 1],
            'B' => [1 => 2, 2 => 2, 3 => 2],
            'C' => [1 => 3, 2 => 3, 3 => 3],
            'D' => [1 => 4, 2 => 4, 3 => 4],
            'E' => [1 => 4, 2 => 4, 3 => 4],
            'F' => [1 => 6, 2 => 6, 3 => 6],
        ]);
        $byContestant = array_column($results, null, 'contestant_id');

        foreach (['D', 'E'] as $entry) {
            $this->assertSame(4, $byContestant[$entry]['final_rank']);
            $this->assertFalse($byContestant[$entry]['needs_committee_decision']);
        }
        $this->assertSame(6, $byContestant['F']['final_rank']);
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
