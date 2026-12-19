<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academy_activities', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 200);
            $table->string('venue', 200);
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();
        });
        Schema::create('academy_activity_exclusions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_id')->constrained('academy_activities')->cascadeOnDelete();
            $table->string('participant_key');
            $table->string('participant_name');
            $table->timestamps();
            $table->unique(['activity_id', 'participant_key']);
        });
        Schema::create('academy_activity_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_id')->constrained('academy_activities')->cascadeOnDelete();
            $table->string('participant_key');
            $table->date('date');
            $table->boolean('present');
            $table->timestamps();
            $table->unique(['activity_id', 'date', 'participant_key'], 'academy_attendance_unique');
        });
        DB::table('app_settings')->insert([
            'key' => 'academy_current_activity',
            'value' => json_encode(['activity_id' => null], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('app_settings')->where('key', 'academy_current_activity')->delete();
        Schema::dropIfExists('academy_activity_attendances');
        Schema::dropIfExists('academy_activity_exclusions');
        Schema::dropIfExists('academy_activities');
    }
};
