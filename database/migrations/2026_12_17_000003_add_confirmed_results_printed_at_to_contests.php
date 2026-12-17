<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contests', function (Blueprint $table): void {
            $table->timestamp('confirmed_results_printed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contests', function (Blueprint $table): void {
            $table->dropColumn('confirmed_results_printed_at');
        });
    }
};
