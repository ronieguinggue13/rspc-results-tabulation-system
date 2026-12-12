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

        return [
            'registration_id' => ['nullable', 'string', 'max:50', Rule::unique('contestants', 'registration_id')->ignore($contestant instanceof Contestant ? $contestant->id : null)],
            'division_id' => $divisionRules,
            'full_name' => ['required', 'string', 'max:255'],
            'gender' => $contestType === 'group'
                ? ['prohibited']
                : ['nullable', 'string', 'max:30'],
            'school' => $contestType === 'group'
                ? ['prohibited']
                : ['required', 'string', 'max:255'],
            'coach' => $contestType === 'group'
                ? ['prohibited']
                : ['required', 'string', 'max:255'],
            'school_paper_name' => $contestType === 'school_paper'
                ? ['required', 'string', 'max:255']
                : ($contest->category->usesStationName()
                    ? ['prohibited']
                    : ['nullable', 'string', 'max:255']),
            'station_name' => $contest->category->usesStationName()
                ? ['required', 'string', 'max:255']
                : ['prohibited'],
            'team_members' => $contestType === 'group'
                ? ['required', 'array', 'min:1']
                : ['prohibited'],
            'team_members.*' => ['required', 'array:name,role,gender,school,coach'],
            'team_members.*.name' => ['required', 'string', 'max:255'],
            'team_members.*.role' => ['required', 'string', 'max:255'],
            'team_members.*.gender' => ['required', 'string', 'max:30'],
            'team_members.*.school' => ['required', 'string', 'max:255'],
            'team_members.*.coach' => ['required', 'string', 'max:255'],
        ];
    }
}
