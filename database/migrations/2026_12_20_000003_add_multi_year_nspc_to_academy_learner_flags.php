<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academy_learner_flags', function (Blueprint $table): void {
            $table->boolean('is_multi_year_nspc_placer')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('academy_learner_flags', function (Blueprint $table): void {
            $table->dropColumn('is_multi_year_nspc_placer');
        });
    }
};
