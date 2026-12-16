<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('learner_contestants')) {
            Schema::create('learner_contestants', function (Blueprint $table): void {
                $table->id();
                $table->string('lrn', 12)->unique();
                $table->string('full_name');
                $table->timestamps();
            });
        }

        Schema::table('contestants', function (Blueprint $table): void {
            if (! Schema::hasColumn('contestants', 'learner_contestant_id')) {
                $table->foreignId('learner_contestant_id')
                    ->nullable()
                    ->after('registration_id')
                    ->constrained()
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('contestants', 'conference_name')) {
                $table->string('conference_name')->nullable()->after('learner_contestant_id');
            }
        });

        Schema::table('team_members', function (Blueprint $table): void {
            if (! Schema::hasColumn('team_members', 'learner_contestant_id')) {
                $table->foreignId('learner_contestant_id')
                    ->nullable()
                    ->after('contestant_id')
                    ->constrained()
                    ->nullOnDelete();
            }
        });

        if (! Schema::hasTable('learner_event_histories')) {
            Schema::create('learner_event_histories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('learner_contestant_id')
                    ->constrained()
                    ->cascadeOnDelete();
                $table->string('conference_name');
                $table->string('contest_name');
                $table->foreignId('contest_id')
                    ->nullable()
                    ->constrained()
                    ->nullOnDelete();
                $table->foreignId('contestant_id')
                    ->nullable()
                    ->constrained()
                    ->nullOnDelete();
                $table->string('registration_id', 50)->nullable();
                $table->string('source', 20)->default('registration');
                $table->timestamps();
                $table->index(['learner_contestant_id', 'conference_name']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learner_event_histories');

        Schema::table('team_members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('learner_contestant_id');
        });

        Schema::table('contestants', function (Blueprint $table): void {
            $table->dropColumn('conference_name');
            $table->dropConstrainedForeignId('learner_contestant_id');
        });

        Schema::dropIfExists('learner_contestants');
    }
};
