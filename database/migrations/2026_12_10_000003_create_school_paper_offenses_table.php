<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_paper_offenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contestant_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('offense_count');
            $table->enum('action', ['disqualified', 'notify_sds', 'three_year_ban']);
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['contestant_id', 'offense_count']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_paper_offenses');
    }
};
