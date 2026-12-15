<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('criterion_max_points_backup', function (Blueprint $table): void {
            $table->unsignedBigInteger('criterion_id')->primary();
            $table->decimal('max_points', 8, 2);
        });

        DB::table('criterion_max_points_backup')->insertUsing(
            ['criterion_id', 'max_points'],
            DB::table('criteria')->select('id', 'max_points')
        );

        DB::table('criteria')->update([
            'max_points' => DB::raw('weight_percent'),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('criterion_max_points_backup')) {
            return;
        }

        DB::table('criterion_max_points_backup')
            ->orderBy('criterion_id')
            ->chunkById(500, function ($criteria): void {
                foreach ($criteria as $criterion) {
                    DB::table('criteria')
                        ->where('id', $criterion->criterion_id)
                        ->update(['max_points' => $criterion->max_points]);
                }
            }, 'criterion_id');

        Schema::drop('criterion_max_points_backup');
    }
};
