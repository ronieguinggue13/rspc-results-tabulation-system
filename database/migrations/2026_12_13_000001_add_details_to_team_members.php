<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_members', function (Blueprint $table) {
            $table->string('gender', 30)->nullable()->after('name');
            $table->string('school')->nullable()->after('gender');
            $table->string('coach')->nullable()->after('school');
        });
    }

    public function down(): void
    {
        Schema::table('team_members', function (Blueprint $table) {
            $table->dropColumn(['gender', 'school', 'coach']);
        });
    }
};
