<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academy_learner_flags', function (Blueprint $table): void {
            $table->id();
            $table->string('participant_key')->unique();
            $table->boolean('is_nspc_placer')->default(false);
            $table->boolean('is_academy_alumnus')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academy_learner_flags');
    }
};
