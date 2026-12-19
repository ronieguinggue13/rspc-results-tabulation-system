<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academy_document_checklists', function (Blueprint $table): void {
            $table->id();
            $table->string('participant_key')->unique();
            $table->boolean('authority_to_travel')->default(false);
            $table->boolean('legal_basis')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academy_document_checklists');
    }
};
