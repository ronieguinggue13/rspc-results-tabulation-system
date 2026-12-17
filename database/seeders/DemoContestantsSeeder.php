<?php

namespace Database\Seeders;

use App\Models\Contest;
use App\Models\Contestant;
use App\Models\Division;
use App\Models\Judge;
use App\Models\SchoolPaper;
use App\Services\Tabulation\PhaseCodeGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoContestantsSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Demo contestant seeding is disabled in production.');

            return;
        }

        $divisions = Division::query()
            ->whereIn('code', ['ADN', 'ADS', 'BAY', 'BIS', 'BXU', 'CBR', 'DIN', 'SIA', 'SCT', 'SDN', 'SDS', 'TAN'])
            ->orderBy('code')
            ->get();

        if ($divisions->count() !== 12) {
            throw new \LogicException('Run ConferenceCatalogSeeder before seeding demo contestants.');
        }

        $judges = Judge::query()
            ->whereHas('user', fn ($query) => $query->whereIn('email', [
                'judge01@rspc.local',
                'judge02@rspc.local',
                'judge03@rspc.local',
                'judge04@rspc.local',
                'judge05@rspc.local',
            ]))
            ->orderBy('id')
            ->get();

        if ($judges->count() !== 5) {
            throw new \LogicException('Run DemoUsersSeeder before seeding demo contests.');
        }

        $contests = Contest::query()
            ->with('category')
            ->orderBy('id')
            ->get();

        DB::transaction(function () use ($contests, $divisions, $judges): void {
            foreach ($contests as $contest) {
                foreach ($divisions as $index => $division) {
                    $isSchoolPaper = $contest->category->type === 'school_paper';
                    $isGroup = $contest->category->type === 'group';
                    $entryCode = sprintf('P%04d-%s', $contest->id, $division->code);
                    $paperName = $isSchoolPaper ? 'Demo School Paper '.$division->code : null;
                    $paper = $isSchoolPaper
                        ? SchoolPaper::query()->firstOrCreate(
                            ['name_key' => SchoolPaper::nameKey($paperName)],
                            ['name' => $paperName, 'blind_code' => 'P1-SP-DEMO-'.$division->code]
                        )
                        : null;

                    Contestant::firstOrCreate(
                        $isSchoolPaper
                            ? ['contest_id' => $contest->id, 'school_paper_id' => $paper->id]
                            : ['pen_name' => $entryCode],
                        [
                            'division_id' => $division->id,
                            'contest_id' => $contest->id,
                            'full_name' => sprintf(
                                '%s %02d',
                                $isSchoolPaper ? 'Demo Paper Entry' : ($isGroup ? 'Demo Team' : 'Demo Journalist'),
                                $index + 1
                            ),
                            'school' => 'Demo School '.$division->code,
                            'coach' => 'Demo Coach '.$division->code,
                            'school_paper_name' => $paperName,
                            'pen_name' => $paper?->blind_code ?? $entryCode,
                        ]
                    );
                }

                app(PhaseCodeGenerator::class)->generateForContest($contest);

                $phases = $contest->category->type === 'individual' ? $contest->individualPhases() : [null];

                foreach ($judges as $judge) {
                    foreach ($phases as $phase) {
                        $assignmentQuery = DB::table('contest_judge')
                            ->where('contest_id', $contest->id)
                            ->where('judge_id', $judge->id);

                        if ($phase === null) {
                            $assignmentQuery->whereNull('phase');
                        } else {
                            $assignmentQuery->where('phase', $phase);
                        }

                        if (! $assignmentQuery->exists()) {
                            DB::table('contest_judge')->insert([
                                'contest_id' => $contest->id,
                                'judge_id' => $judge->id,
                                'phase' => $phase,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }
                }
            }
        });
    }
}
