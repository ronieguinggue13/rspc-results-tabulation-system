<?php

use App\Models\Contestant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contestants', function (Blueprint $table) {
            $table->string('registration_id', 50)->nullable()->after('id');
            $table->unique('registration_id');
        });

        foreach (Contestant::query()->with(['contest.category'])->orderBy('id')->get() as $contestant) {
            $contest = $contestant->contest;
            $levelCode = match ($contest->level) {
                'Elementary' => 'E',
                'Secondary' => 'S',
                default => 'X',
            };
            $mediumCode = match ($contest->language) {
                'English' => 'E',
                'Filipino' => 'F',
                default => 'X',
            };

            do {
                $registrationId = $contest->category->eventCode().$levelCode.$mediumCode.'-'
                    .str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
            } while (Contestant::query()->where('registration_id', $registrationId)->exists());

            $contestant->forceFill(['registration_id' => $registrationId])->saveQuietly();
        }
    }

    public function down(): void
    {
        Schema::table('contestants', function (Blueprint $table) {
            $table->dropUnique(['registration_id']);
            $table->dropColumn('registration_id');
        });
    }
};
