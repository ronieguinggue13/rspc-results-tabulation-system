<?php

namespace App\Http\Requests;

use App\Models\Contest;
use App\Models\Contestant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreContestantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['super_admin', 'RTWG_admin', 'registrar']) ?? false;
    }

    public function rules(): array
    {
        /** @var Contest $contest */
        $contest = $this->route('contest');
        $contestType = $contest->category->type;
        $divisionRules = ['required', 'integer', Rule::exists('divisions', 'id')];
        $contestant = $this->route('contestant');

        if ($contestType !== 'school_paper') {
            $uniqueDivision = Rule::unique('contestants', 'division_id')
                ->where(fn ($query) => $query->where('contest_id', $contest->id));

            if ($contestant instanceof Contestant) {
                $uniqueDivision->ignore($contestant->id);
            }

            $divisionRules[] = $uniqueDivision;
        }

        $hasLearnerLrn = filled($this->input('lrn'))
            || collect($this->input('team_members', []))
                ->contains(fn ($member): bool => filled($member['lrn'] ?? null));

        return [
            'registration_id' => ['nullable', 'string', 'max:50', Rule::unique('contestants', 'registration_id')->ignore($contestant instanceof Contestant ? $contestant->id : null)],
            'lrn' => $contestType === 'individual'
                ? ['nullable', 'string', 'digits:12']
                : ['prohibited'],
            'learner_contestant_id' => $contestType === 'individual' && ! $contestant instanceof Contestant
                ? ['nullable', 'integer', Rule::exists('learner_contestants', 'id')]
                : ['prohibited'],
            'conference_name' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf($hasLearnerLrn),
            ],
            'division_id' => $divisionRules,
            'full_name' => $contestType === 'school_paper'
                ? ['nullable', 'string', 'max:255']
                : ['required', 'string', 'max:255'],
            'gender' => $contestType === 'group'
                ? ['prohibited']
                : ['nullable', 'string', 'max:30'],
            'school' => $contestType === 'group'
                ? ['prohibited']
                : ['required', 'string', 'max:255'],
            'coach' => ['required', 'string', 'max:255'],
            'school_paper_name' => $contestType === 'school_paper'
                ? ['required', 'string', 'max:255']
                : ($contest->category->usesStationName()
                    ? ['prohibited']
                    : ['nullable', 'string', 'max:255']),
            'school_head' => $contestType === 'school_paper'
                ? ['nullable', 'string', 'max:255']
                : ['prohibited'],
            'station_name' => $contest->category->usesStationName()
                ? ['required', 'string', 'max:255']
                : ['prohibited'],
            'team_members' => $contestType === 'group'
                ? ['required', 'array', 'min:1']
                : ['prohibited'],
            'team_members.*' => ['required', 'array:id,name,role,gender,school,lrn,learner_contestant_id'],
            'team_members.*.id' => [Rule::prohibitedIf(! $contestant instanceof Contestant), 'nullable', 'integer', 'distinct'],
            'team_members.*.learner_contestant_id' => ['nullable', 'integer', Rule::exists('learner_contestants', 'id'), 'distinct'],
            'team_members.*.name' => ['required', 'string', 'max:255'],
            'team_members.*.role' => ['required', 'string', 'max:255'],
            'team_members.*.gender' => ['required', 'string', 'max:30'],
            'team_members.*.school' => ['required', 'string', 'max:255'],
            'team_members.*.lrn' => ['nullable', 'string', 'digits:12', 'distinct'],
        ];
    }
}
