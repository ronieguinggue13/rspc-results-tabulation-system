<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('contestants')
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('team_members')
                    ->whereColumn('team_members.contestant_id', 'contestants.id')
                    ->whereNotNull('team_members.coach');
            })
            ->select('id', 'coach')
            ->orderBy('id')
            ->chunkById(100, function ($contestants): void {
                $coachesByContestant = DB::table('team_members')
                    ->whereIn('contestant_id', $contestants->pluck('id'))
                    ->whereNotNull('coach')
                    ->orderBy('id')
                    ->get(['contestant_id', 'coach'])
                    ->groupBy('contestant_id');

                foreach ($contestants as $contestant) {
                    $coaches = [];
                    foreach (preg_split('/\s*;\s*/u', trim((string) $contestant->coach), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $coach) {
                        $coach = trim($coach);
                        if ($coach !== '') {
                            $coaches[strtolower($coach)] ??= $coach;
                        }
                    }

                    foreach ($coachesByContestant->get($contestant->id, []) as $teamMember) {
                        foreach (preg_split('/\s*;\s*/u', trim((string) $teamMember->coach), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $coach) {
                            $coach = trim($coach);
                            if ($coach !== '') {
                                $coaches[strtolower($coach)] ??= $coach;
                            }
                        }
                    }

                    if ($coaches !== []) {
                        DB::table('contestants')
                            ->where('id', $contestant->id)
                            ->update(['coach' => implode('; ', $coaches)]);
                    }
                }
            });

        Schema::table('team_members', function (Blueprint $table): void {
            $table->dropColumn('coach');
        });
    }

    public function down(): void
    {
        Schema::table('team_members', function (Blueprint $table): void {
            $table->string('coach')->nullable()->after('school');
        });
    }
};
