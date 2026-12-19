<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('special_award_rank_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contestant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_member_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('award_title');
            $table->string('candidate_key', 32);
            $table->unsignedInteger('rank');
            $table->timestamps();
            $table->unique(['contest_id', 'award_title', 'candidate_key'], 'special_award_override_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('special_award_rank_overrides');
    }
};
