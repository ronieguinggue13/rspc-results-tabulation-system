<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('phase_results', function (Blueprint $table): void {
            $table->decimal('rank', 12, 2)->unsigned()->nullable()->change();
        });

        Schema::table('final_results', function (Blueprint $table): void {
            $table->decimal('final_rank', 12, 2)->unsigned()->nullable()->change();
        });
    }

    public function down(): void
    {
        foreach (['phase_results' => 'rank', 'final_results' => 'final_rank'] as $table => $column) {
            $wrapped = DB::connection()->getQueryGrammar()->wrap($column);
            if (DB::table($table)->where($column, '>', 4294967295)
                ->orWhereRaw("{$wrapped} <> ROUND({$wrapped}, 0)")->exists()) {
                throw new RuntimeException('Cannot restore integer ranks while fractional or out-of-range results exist.');
            }
        }

        Schema::table('phase_results', function (Blueprint $table): void {
            $table->unsignedInteger('rank')->nullable()->change();
        });

        Schema::table('final_results', function (Blueprint $table): void {
            $table->unsignedInteger('final_rank')->nullable()->change();
        });
    }
};
