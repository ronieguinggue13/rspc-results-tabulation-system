<?php

use App\Models\Contestant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $entries = Contestant::query()
            ->whereHas('contest.category', fn ($query) => $query->where('type', 'school_paper'))
            ->where('full_name', '!=', 'NO ENTRY')
            ->orderBy('id')
            ->get();

        $groups = [];
        foreach ($entries as $entry) {
            $name = trim((string) $entry->school_paper_name);
            if ($name === '') {
                throw new RuntimeException("School-paper entry {$entry->id} has no paper name. Add its name before migrating.");
            }
            $key = hash('sha256', mb_strtolower($name));
            if (isset($groups[$key]['contests'][$entry->contest_id])) {
                throw new RuntimeException("Duplicate school-paper name in contest {$entry->contest_id}: {$name}. Resolve the duplicate registrations before migrating.");
            }
            $groups[$key]['name'] ??= $name;
            $groups[$key]['contests'][$entry->contest_id] = true;
            $groups[$key]['entries'][] = $entry;
        }

        if (! Schema::hasTable('school_papers')) {
            Schema::create('school_papers', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->char('name_key', 64)->unique();
                $table->string('blind_code', 32)->unique();
                $table->timestamps();
            });
        } elseif (! Schema::hasColumns('school_papers', ['id', 'name', 'name_key', 'blind_code', 'created_at', 'updated_at'])) {
            throw new RuntimeException('The existing school_papers table does not have the expected schema.');
        }
        if (! Schema::hasIndex('school_papers', ['name_key'], 'unique')
            || ! Schema::hasIndex('school_papers', ['blind_code'], 'unique')) {
            throw new RuntimeException('The school_papers table is missing required unique indexes.');
        }

        if (! Schema::hasColumn('contestants', 'school_paper_id')) {
            Schema::table('contestants', function (Blueprint $table): void {
                $table->foreignId('school_paper_id')->nullable()->constrained()->restrictOnDelete();
            });
        }
        $hasPaperForeignKey = collect(Schema::getForeignKeys('contestants'))
            ->contains(fn (array $key): bool => $key['columns'] === ['school_paper_id']
                && $key['foreign_table'] === 'school_papers');
        if (! $hasPaperForeignKey) {
            Schema::table('contestants', function (Blueprint $table): void {
                $table->foreign('school_paper_id')->references('id')->on('school_papers')->restrictOnDelete();
            });
        }
        if (Schema::hasIndex('contestants', 'contestants_pen_name_unique')) {
            Schema::table('contestants', fn (Blueprint $table) => $table->dropUnique(['pen_name']));
        }
        if (! Schema::hasIndex('contestants', ['contest_id', 'pen_name'], 'unique')) {
            Schema::table('contestants', fn (Blueprint $table) => $table->unique(['contest_id', 'pen_name']));
        }
        if (! Schema::hasIndex('contestants', ['contest_id', 'school_paper_id'], 'unique')) {
            Schema::table('contestants', fn (Blueprint $table) => $table->unique(['contest_id', 'school_paper_id']));
        }
        if (Schema::hasIndex('phase_codes', 'phase_codes_code_unique')) {
            Schema::table('phase_codes', fn (Blueprint $table) => $table->dropUnique(['code']));
        }
        if (! Schema::hasIndex('phase_codes', ['contest_id', 'code'], 'unique')) {
            Schema::table('phase_codes', fn (Blueprint $table) => $table->unique(['contest_id', 'code']));
        }

        foreach ($groups as $key => $group) {
            $entryIds = collect($group['entries'])->pluck('id');
            $existingPaper = DB::table('school_papers')->where('name_key', $key)->first();
            $code = $existingPaper?->blind_code ?? DB::table('phase_codes')
                ->whereIn('contestant_id', $entryIds)
                ->where('phase', 1)
                ->orderBy('contestant_id')
                ->value('code');

            if ($code === null) {
                do {
                    $code = 'P1-SP-'.Str::upper(Str::random(16));
                } while (DB::table('phase_codes')->where('code', $code)->exists()
                    || DB::table('contestants')->where('pen_name', $code)->exists()
                    || DB::table('school_papers')->where('blind_code', $code)->exists());
            }

            $paperId = $existingPaper?->id ?? DB::table('school_papers')->insertGetId([
                'name' => $group['name'],
                'name_key' => $key,
                'blind_code' => $code,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($group['entries'] as $entry) {
                DB::transaction(function () use ($entry, $paperId, $code): void {
                    if ($entry->school_paper_id !== null && (int) $entry->school_paper_id !== (int) $paperId) {
                        throw new RuntimeException("School-paper entry {$entry->id} is already linked to a different paper.");
                    }
                    $oldCode = $entry->pen_name;
                    $oldPhaseCode = DB::table('phase_codes')
                        ->where('contestant_id', $entry->id)
                        ->where('phase', 1)
                        ->value('code');
                    DB::table('contestants')->where('id', $entry->id)->update([
                        'school_paper_id' => $paperId,
                        'pen_name' => $code,
                    ]);
                    DB::table('phase_codes')
                        ->where('contestant_id', $entry->id)
                        ->where('phase', 1)
                        ->update(['code' => $code]);

                    if ($oldCode !== $code || ($oldPhaseCode !== null && $oldPhaseCode !== $code)) {
                        DB::table('audit_logs')->insert([
                            'user_id' => null,
                            'action' => 'unified_school_paper_blind_code',
                            'model' => Contestant::class,
                            'model_id' => (string) $entry->id,
                            'old' => json_encode(['pen_name' => $oldCode, 'phase_code' => $oldPhaseCode], JSON_THROW_ON_ERROR),
                            'new' => json_encode(['pen_name' => $code, 'phase_code' => $oldPhaseCode === null ? null : $code], JSON_THROW_ON_ERROR),
                            'ip' => null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                });
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Shared school-paper blind codes cannot be rolled back automatically.');
    }
};
