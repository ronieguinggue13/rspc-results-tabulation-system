<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contestants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('division_id')->constrained()->restrictOnDelete();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->string('full_name');
            $table->string('pen_name', 50)->unique();
            $table->string('gender', 30)->nullable();
            $table->string('school');
            $table->string('coach');
            $table->string('school_paper_name')->nullable();
            $table->timestamps();
            $table->index(['contest_id', 'division_id']);
        });

        Schema::create('team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contestant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('role');
            $table->timestamps();
            $table->index(['contestant_id', 'role']);
        });

        Schema::create('judges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('contest_judge', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->foreignId('judge_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('phase')->nullable();
            $table->unsignedTinyInteger('phase_key')->storedAs('COALESCE(phase, 0)');
            $table->timestamps();
            $table->unique(['contest_id', 'judge_id', 'phase_key'], 'contest_judge_assignment_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contest_judge');
        Schema::dropIfExists('judges');
        Schema::dropIfExists('team_members');
        Schema::dropIfExists('contestants');
    }
};
