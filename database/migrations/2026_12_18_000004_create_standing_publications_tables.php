<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('standing_publications', function (Blueprint $table): void {
            $table->id();
            $table->string('dashboard_type');
            $table->string('lens');
            $table->json('entries');
            $table->boolean('public_access')->default(false);
            $table->timestamps();
            $table->unique(['dashboard_type', 'lens']);
        });

        Schema::create('standing_publication_contest', function (Blueprint $table): void {
            $table->foreignId('standing_publication_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->primary(['standing_publication_id', 'contest_id'], 'standing_publication_contest_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('standing_publication_contest');
        Schema::dropIfExists('standing_publications');
    }
};
