<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('judge_score_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->foreignId('judge_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('phase')->nullable();
            $table->unsignedTinyInteger('phase_key')->storedAs('COALESCE(phase, 0)');
            $table->enum('status', ['draft', 'submitted'])->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(
                ['contest_id', 'judge_id', 'phase_key'],
                'judge_score_sheet_assignment_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('judge_score_sheets');
    }
};
