<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['contestants', 'team_members'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->boolean('is_excluded_from_national_qualifiers')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['contestants', 'team_members'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('is_excluded_from_national_qualifiers');
            });
        }
    }
};
