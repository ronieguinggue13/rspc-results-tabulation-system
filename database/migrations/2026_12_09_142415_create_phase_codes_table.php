<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phase_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contestant_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('phase');
            $table->unsignedTinyInteger('suffix');
            $table->string('code', 32)->unique();
            $table->timestamps();
            $table->unique(['contest_id', 'contestant_id', 'phase']);
            $table->unique(['contest_id', 'phase', 'suffix']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phase_codes');
    }
};
