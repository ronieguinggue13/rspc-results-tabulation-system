<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contest_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('contest_categories')->cascadeOnDelete();
            $table->string('group_name');
            $table->string('name');
            $table->decimal('weight_percent', 5, 2);
            $table->decimal('max_points', 8, 2);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['contest_id', 'category_id']);
        });

        Schema::create('scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contestant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('judge_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('phase')->nullable();
            $table->unsignedTinyInteger('phase_key')->storedAs('COALESCE(phase, 0)');
            $table->foreignId('criterion_id')->constrained()->cascadeOnDelete();
            $table->decimal('raw_score', 8, 2);
            $table->timestamps();
            $table->unique(
                ['contest_id', 'contestant_id', 'judge_id', 'phase_key', 'criterion_id'],
                'scores_entry_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scores');
        Schema::dropIfExists('criteria');
    }
};
