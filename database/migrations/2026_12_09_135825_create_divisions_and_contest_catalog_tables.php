<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('divisions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('contest_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('type', ['individual', 'group', 'school_paper']);
            $table->boolean('has_levels')->default(true);
            $table->string('level_allowed')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['type', 'is_active']);
        });

        Schema::create('contests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('contest_categories')->restrictOnDelete();
            $table->enum('level', ['Elementary', 'Secondary']);
            $table->enum('language', ['English', 'Filipino']);
            $table->enum('status', ['draft', 'ongoing', 'locked', 'published'])->default('draft');
            $table->timestamps();
            $table->unique(['category_id', 'level', 'language']);
            $table->index(['status', 'level', 'language']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contests');
        Schema::dropIfExists('contest_categories');
        Schema::dropIfExists('divisions');
    }
};
