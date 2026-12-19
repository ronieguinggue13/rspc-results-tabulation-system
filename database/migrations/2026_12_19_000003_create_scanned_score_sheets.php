<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scanned_score_sheets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->foreignId('judge_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('phase')->nullable();
            $table->foreignId('uploaded_by')->constrained('users');
            $table->string('path');
            $table->timestamps();
            $table->index(['contest_id', 'judge_id', 'phase']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scanned_score_sheets');
    }
};
