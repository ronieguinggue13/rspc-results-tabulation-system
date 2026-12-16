<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('final_results', function (Blueprint $table): void {
            $table->decimal('rank_sum', 10, 2)->unsigned()->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('final_results')
            ->where('rank_sum', '>', 65535)
            ->orWhereRaw('rank_sum <> ROUND(rank_sum, 0)')
            ->exists()) {
            throw new RuntimeException('Cannot restore integer rank sums while fractional or out-of-range results exist.');
        }

        Schema::table('final_results', function (Blueprint $table): void {
            $table->unsignedSmallInteger('rank_sum')->nullable()->change();
        });
    }
};
