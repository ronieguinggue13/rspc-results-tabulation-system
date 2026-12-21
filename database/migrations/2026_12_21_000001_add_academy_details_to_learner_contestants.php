<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learner_contestants', function (Blueprint $table): void {
            $table->string('lrn', 12)->nullable()->change();
            $table->string('academy_number')->nullable();
            $table->string('academy_participant_key')->nullable()->unique();
        });
    }

    public function down(): void
    {
        if (DB::table('learner_contestants')->whereNull('lrn')->orWhereNotNull('academy_number')->orWhereNotNull('academy_participant_key')->exists()) {
            throw new RuntimeException('Cannot roll back while learner Academy details or learners without an LRN exist.');
        }

        Schema::table('learner_contestants', function (Blueprint $table): void {
            $table->dropUnique(['academy_participant_key']);
            $table->dropColumn(['academy_number', 'academy_participant_key']);
            $table->string('lrn', 12)->nullable(false)->change();
        });
    }
};
