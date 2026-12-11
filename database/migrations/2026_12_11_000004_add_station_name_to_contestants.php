<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contestants', function (Blueprint $table) {
            $table->string('station_name')->nullable()->after('school_paper_name');
        });
    }

    public function down(): void
    {
        Schema::table('contestants', function (Blueprint $table) {
            $table->dropColumn('station_name');
        });
    }
};
