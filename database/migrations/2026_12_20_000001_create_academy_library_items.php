<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academy_library_items', function (Blueprint $table): void {
            $table->id();
            $table->string('kind');
            $table->string('title', 200);
            $table->string('path');
            $table->json('analysis')->nullable();
            $table->foreignId('contestant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academy_library_items');
    }
};
