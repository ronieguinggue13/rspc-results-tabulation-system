<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('judge_score_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('judge_score_sheet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contestant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('criterion_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->decimal('raw_score', 8, 2)->nullable();
            $table->timestamps();
            $table->unique(
                ['judge_score_sheet_id', 'contestant_id', 'criterion_id', 'position'],
                'judge_score_component_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('judge_score_components');
    }
};
