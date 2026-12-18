<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contests', function (Blueprint $table): void {
            $table->boolean('exclude_phase_three')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('contests', function (Blueprint $table): void {
            $table->dropColumn('exclude_phase_three');
        });
    }
};
