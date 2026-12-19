<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academy_twgs', function (Blueprint $table): void {
            $table->boolean('categories_not_applicable')->nullable();
        });

        Schema::create('academy_twg_contest_category', function (Blueprint $table): void {
            $table->foreignId('academy_twg_id')->constrained('academy_twgs')->cascadeOnDelete();
            $table->foreignId('contest_category_id')->constrained('contest_categories')->cascadeOnDelete();
            $table->primary(['academy_twg_id', 'contest_category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academy_twg_contest_category');
        Schema::table('academy_twgs', function (Blueprint $table): void {
            $table->dropColumn('categories_not_applicable');
        });
    }
};
