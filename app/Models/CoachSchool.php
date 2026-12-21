<?php

namespace App\Models;

use App\Support\CoachList;
use Illuminate\Database\Eloquent\Model;

class CoachSchool extends Model
{
    protected $fillable = ['normalized_name', 'name', 'school'];

    public static function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    public static function ensureForEntry(Contestant $entry): void
    {
        if ($entry->full_name === 'NO ENTRY') {
            return;
        }
        $school = trim((string) $entry->school);
        $school = $school === '' || strcasecmp($school, 'NO SCHOOL') === 0 ? null : $school;
        foreach (CoachList::parse($entry->coach) as $name) {
            self::query()->firstOrCreate(
                ['normalized_name' => self::key($name)],
                ['name' => $name, 'school' => $school],
            );
            $entry->coachIdentities()->firstOrCreate(
                ['normalized_name' => self::key($name)],
                ['key_name' => $name, 'key_school' => $entry->school],
            );
        }
        $entry->unsetRelation('coachIdentities');
    }
}
