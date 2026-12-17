<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['contestants', 'team_members'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->boolean('is_national_qualifier')->default(false);
                $table->boolean('is_in_enhancement_cliniquing')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['contestants', 'team_members'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn(['is_national_qualifier', 'is_in_enhancement_cliniquing']);
            });
        }
    }
};
