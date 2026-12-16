<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('event_wide_assignment_settings')) {
            Schema::create('event_wide_assignment_settings', function (Blueprint $table): void {
                $table->unsignedTinyInteger('id')->primary();
            });
        }
        if (! DB::table('event_wide_assignment_settings')->where('id', 1)->exists()) {
            DB::table('event_wide_assignment_settings')->insert(['id' => 1]);
        }
        if (! Schema::hasTable('event_wide_judges')) {
            Schema::create('event_wide_judges', function (Blueprint $table): void {
                $table->foreignId('judge_id')->primary()->constrained()->cascadeOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('event_wide_judges');
        Schema::dropIfExists('event_wide_assignment_settings');
    }
};
