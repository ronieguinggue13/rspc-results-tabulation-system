<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContestCategory extends Model
{
    use HasFactory;

    public static function majorContestGroups(): array
    {
        return [
            'school_paper' => 'School Paper Contests',
            'individual' => 'Individual Contests',
            'group' => 'Group Contests',
        ];
    }

    protected $fillable = [
        'name',
        'type',
        'has_levels',
        'level_allowed',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'has_levels' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function contests(): HasMany
    {
        return $this->hasMany(Contest::class, 'category_id');
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(Criterion::class, 'category_id');
    }

    public function usesStationName(): bool
    {
        return $this->type === 'group'
            && in_array($this->name, [
                'Radio Script Writing & Broadcasting',
                'TV Script Writing & Broadcasting',
            ], true);
    }

    public function individualPhases(): array
    {
        if ($this->type !== 'individual') {
            return [];
        }

        return $this->name === 'Mobile Journalism' ? [1] : [1, 2, 3];
    }

    public function phaseCodePhases(): array
    {
        return $this->type === 'individual' ? $this->individualPhases() : [1];
    }

    public function eventCode(): string
    {
        $codes = [
            'News Writing' => 'NW',
            'Feature Writing' => 'FW',
            'Editorial Writing' => 'EW',
            'Sports Writing' => 'SW',
            'Copyediting & Headline Writing' => 'CHW',
            'Science & Technology Writing' => 'STW',
            'Photojournalism' => 'PJ',
            'Editorial Cartooning' => 'EC',
            'Column Writing' => 'CW',
            'Mobile Journalism' => 'MJ',
            'Radio Script Writing & Broadcasting' => 'RSWB',
            'Collaborative Desktop Publishing' => 'CDP',
            'Online Publishing' => 'OP',
            'TV Script Writing & Broadcasting' => 'TVSWB',
            'News' => 'NSP',
            'Features' => 'FSP',
            'Editorial' => 'ESP',
            'Science & Technology' => 'STSP',
            'Sports' => 'SSP',
            'Layout & Page Design' => 'LPD',
        ];

        if (isset($codes[$this->name])) {
            return $codes[$this->name];
        }

        $words = preg_split('/[^A-Za-z0-9]+/', strtoupper($this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = implode('', array_map(static fn (string $word): string => substr($word, 0, 1), $words));

        return $initials !== '' ? $initials : 'RSPC';
    }
}
