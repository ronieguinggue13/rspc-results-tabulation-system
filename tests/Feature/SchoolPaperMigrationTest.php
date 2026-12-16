<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class SchoolPaperMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.paper_migration' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'database.default' => 'paper_migration',
        ]);
        DB::purge('paper_migration');

        Schema::create('contest_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
        });
        Schema::create('contests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('contest_categories');
        });
        Schema::create('contestants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contest_id')->constrained();
            $table->string('full_name');
            $table->string('school_paper_name')->nullable();
            $table->string('pen_name')->unique();
            $table->timestamps();
        });
        Schema::create('phase_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contest_id')->constrained();
            $table->foreignId('contestant_id')->constrained();
            $table->unsignedTinyInteger('phase');
            $table->unsignedTinyInteger('suffix');
            $table->string('code')->unique();
            $table->unique(['contest_id', 'phase', 'suffix']);
        });
        Schema::create('scores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contestant_id')->constrained();
            $table->integer('raw_score');
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('model');
            $table->string('model_id');
            $table->json('old')->nullable();
            $table->json('new')->nullable();
            $table->string('ip')->nullable();
            $table->timestamps();
        });

        DB::table('contest_categories')->insert(['id' => 1, 'type' => 'school_paper']);
        DB::table('contests')->insert([['id' => 1, 'category_id' => 1], ['id' => 2, 'category_id' => 1]]);
    }

    public function test_existing_codes_are_unified_without_changing_scores_and_migration_can_resume(): void
    {
        $this->insertEntry(1, 1, 'The Beacon', 'P1-OLD-0001');
        $this->insertEntry(2, 2, '  THE BEACON  ', 'P1-OLD-0002');
        DB::table('scores')->insert(['contestant_id' => 2, 'raw_score' => 85]);

        $migration = require database_path('migrations/2026_12_15_000008_share_school_paper_blind_codes.php');
        $migration->up();
        $migration->up();

        $this->assertSame(['P1-OLD-0001', 'P1-OLD-0001'], DB::table('contestants')->orderBy('id')->pluck('pen_name')->all());
        $this->assertSame(['P1-OLD-0001', 'P1-OLD-0001'], DB::table('phase_codes')->orderBy('id')->pluck('code')->all());
        $this->assertSame(1, DB::table('school_papers')->count());
        $this->assertSame(1, DB::table('audit_logs')->count());
        $this->assertDatabaseHas('scores', ['contestant_id' => 2, 'raw_score' => 85]);
    }

    public function test_conflicting_entries_stop_before_schema_changes(): void
    {
        $this->insertEntry(1, 1, 'The Beacon', 'P1-OLD-0001');
        $this->insertEntry(2, 1, 'THE BEACON', 'P1-OLD-0002');
        $migration = require database_path('migrations/2026_12_15_000008_share_school_paper_blind_codes.php');

        try {
            $migration->up();
            $this->fail('The conflicting entries should prevent migration.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Duplicate school-paper name', $exception->getMessage());
        }

        $this->assertFalse(Schema::hasTable('school_papers'));
        $this->assertSame(['P1-OLD-0001', 'P1-OLD-0002'], DB::table('contestants')->orderBy('id')->pluck('pen_name')->all());
    }

    private function insertEntry(int $id, int $contestId, string $name, string $code): void
    {
        DB::table('contestants')->insert([
            'id' => $id,
            'contest_id' => $contestId,
            'full_name' => $name,
            'school_paper_name' => $name,
            'pen_name' => $code,
        ]);
        DB::table('phase_codes')->insert([
            'contest_id' => $contestId,
            'contestant_id' => $id,
            'phase' => 1,
            'suffix' => $id,
            'code' => $code,
        ]);
    }
}
