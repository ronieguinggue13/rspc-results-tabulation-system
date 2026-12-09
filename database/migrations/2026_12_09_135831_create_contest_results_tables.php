<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phase_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contestant_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('phase');
            $table->decimal('total_score', 8, 2);
            $table->unsignedInteger('rank')->nullable();
            $table->timestamps();
            $table->unique(['contest_id', 'contestant_id', 'phase']);
            $table->index(['contest_id', 'phase', 'rank']);
        });

        Schema::create('time_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contestant_id')->constrained()->cascadeOnDelete();
            $table->integer('seconds_over_under')->default(0);
            $table->decimal('deduction_points', 8, 2)->default(0);
            $table->timestamps();
            $table->unique(['contest_id', 'contestant_id']);
        });

        Schema::create('final_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contestant_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('rank_sum')->nullable();
            $table->unsignedInteger('final_rank')->nullable();
            $table->text('tiebreak_note')->nullable();
            $table->boolean('is_disqualified')->default(false);
            $table->text('dq_reason')->nullable();
            $table->timestamps();
            $table->unique(['contest_id', 'contestant_id']);
            $table->index(['contest_id', 'is_disqualified', 'final_rank']);
        });

        Schema::create('overall_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('division_id')->constrained()->restrictOnDelete();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rank');
            $table->decimal('points_awarded', 8, 2);
            $table->timestamps();
            $table->unique(['division_id', 'contest_id']);
            $table->index(['division_id', 'rank']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('model');
            $table->string('model_id');
            $table->json('old')->nullable();
            $table->json('new')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['model', 'model_id']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('overall_points');
        Schema::dropIfExists('final_results');
        Schema::dropIfExists('time_records');
        Schema::dropIfExists('phase_results');
    }
};
