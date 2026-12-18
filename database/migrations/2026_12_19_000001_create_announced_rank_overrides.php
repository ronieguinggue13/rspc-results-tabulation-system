<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announced_rank_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contestant_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('rank');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announced_rank_overrides');
    }
};
