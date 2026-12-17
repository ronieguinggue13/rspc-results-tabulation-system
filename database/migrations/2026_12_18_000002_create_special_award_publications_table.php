<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('special_award_publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->string('award_title');
            $table->json('award_data');
            $table->boolean('public_access')->default(false);
            $table->timestamps();
            $table->unique(['contest_id', 'award_title']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('special_award_publications');
    }
};
