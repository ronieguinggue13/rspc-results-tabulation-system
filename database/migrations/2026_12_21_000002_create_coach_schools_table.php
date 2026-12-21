<?php

use App\Support\CoachList;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_schools', function (Blueprint $table): void {
            $table->id();
            $table->string('normalized_name')->unique();
            $table->string('name');
            $table->string('school')->nullable();
            $table->timestamps();
        });
        Schema::create('coach_entry_identities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contestant_id')->constrained()->cascadeOnDelete();
            $table->string('normalized_name');
            $table->string('key_name');
            $table->string('key_school')->nullable();
            $table->timestamps();
            $table->unique(['contestant_id', 'normalized_name']);
        });

        $coaches = [];
        foreach (DB::table('contestants')->where('full_name', '!=', 'NO ENTRY')->orderBy('id')->cursor() as $entry) {
            $seen = [];
            foreach (CoachList::parse($entry->coach) as $name) {
                $key = mb_strtolower(trim($name));
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $coaches[$key] ??= ['name' => $name, 'schools' => []];
                DB::table('coach_entry_identities')->insert([
                    'contestant_id' => $entry->id,
                    'normalized_name' => $key,
                    'key_name' => $name,
                    'key_school' => $entry->school,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $school = trim((string) $entry->school);
                if ($school !== '' && strcasecmp($school, 'NO SCHOOL') !== 0) {
                    $coaches[$key]['schools'][mb_strtolower($school)] = $school;
                }
            }
        }
        foreach ($coaches as $key => $coach) {
            DB::table('coach_schools')->insert([
                'normalized_name' => $key,
                'name' => $coach['name'],
                'school' => count($coach['schools']) === 1 ? reset($coach['schools']) : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_entry_identities');
        Schema::dropIfExists('coach_schools');
    }
};
