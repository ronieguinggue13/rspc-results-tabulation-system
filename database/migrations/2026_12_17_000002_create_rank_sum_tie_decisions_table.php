<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rank_sum_tie_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('rank_sum');
            $table->string('fingerprint', 64);
            $table->json('ranks');
            $table->string('decision_source');
            $table->text('note');
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
            $table->unique(['contest_id', 'rank_sum']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rank_sum_tie_decisions');
    }
};
