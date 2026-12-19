<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contest Registration List</title>
    <style>
        body { font-family: "Bookman Old Style", "URW Bookman", serif; margin: 24px; color: #111; }
        h1, h2, p { margin: 0; text-align: center; }
        h1 { font-size: 19px; text-transform: uppercase; }
        h2 { margin-top: 6px; font-size: 15px; text-transform: uppercase; }
        p { margin-top: 5px; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 22px; }
        th, td { border: 1px solid #444; padding: 8px; text-align: left; font-size: 11px; }
        th { background: #eee; text-transform: uppercase; }
        .entry { text-transform: uppercase; }
        .signature { min-width: 150px; height: 38px; }
        .print-button { margin: 0 auto 18px; display: block; padding: 8px 18px; }
        .footer { margin-top: 12px; text-align: right; }
        .confidentiality { margin: 12px auto 0; max-width: 800px; text-align: center; font-size: 11px; font-weight: bold; text-transform: uppercase; }
        .team-roster { margin: 0; padding-left: 16px; }
        .team-roster li { min-height: 22px; }
        .team-signature-lines { display: grid; gap: 5px; }
        .team-member-signature { width: 150px; min-height: 22px; border-bottom: 1px solid #444; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .signatures { margin-top: 32px; page-break-inside: avoid; }
        .signature-field { min-height: 48px; border-bottom: 1px solid #444; padding-top: 18px; font-size: 11px; }
        .print-metadata { margin-top: 20px; font-size: 9px; text-align: center; page-break-inside: avoid; }
        .batch-notice { margin: 0 auto 18px; max-width: 800px; padding: 12px; border: 1px solid #a16207; background: #fef9c3; }
        .batch-notice p { text-align: left; }
        .registration-sheet + .registration-sheet { margin-top: 48px; }
        @media print {
            @page { margin: 12mm; }
            body { margin: 0; }
            .print-button, .batch-notice { display: none; }
            .registration-sheet + .registration-sheet { break-before: page; page-break-before: always; margin-top: 0; }
            th { background: #eee !important; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    @if (count($sheets) > 0)
        <button type="button" class="print-button" onclick="window.print()">Print registration {{ count($sheets) === 1 ? 'list' : 'lists' }}</button>
    @else
        <div class="batch-notice" role="status"><p>No eligible contests are available for this selection.</p></div>
    @endif
    @foreach ($sheets as $sheet)
    @php($contest = $sheet['contest'])
    @php($contestants = $sheet['contestants'])
    @php($printLog = $sheet['printLog'])
    <article class="registration-sheet">
    <h1>Regional Schools Press Conference</h1>
    <h2>{{ $contest->category->name }}</h2>
    <p>{{ $contest->level }} · {{ $contest->language }} · {{ $contest->category->usesStationName() ? 'Registration List / Simulation Sheet' : 'Registration List' }}{{ $phase === null ? '' : ' · Phase '.$phase }}</p>
    <p class="confidentiality">Treat this document with highest confidentiality. Do not show to judges to ensure blind judging and abstraction.</p>

    <table>
        <thead>
            <tr>
                <th>No.</th>
                @if ($contest->category->usesStationName())
                    <th>Simulation Sequence #</th>
                @endif
                <th>Division</th>
                <th>Complete Name</th>
                <th>Registration ID</th>
                <th>School</th>
                <th>Coach</th>
                @if ($contest->category->usesStationName())
                    <th>Station</th>
                @else
                    <th>School paper</th>
                @endif
                @if ($contest->category->type === 'school_paper')
                    <th>School head</th>
                @endif
                <th>Blind code</th>
                @if ($contest->category->type === 'group')
                    <th>Learner-contestant / role(s) or task(s)</th>
                @endif
                <th>Signature</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($contestants as $index => $contestant)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    @if ($contest->category->usesStationName())
                        <td></td>
                    @endif
                    <td>{{ $contestant->division->code }} · {{ $contestant->division->name }}</td>
                    <td class="entry">{{ $contestant->full_name }}</td>
                    <td>{{ $contestant->registration_id }}</td>
                    <td>
                        @if ($contest->category->type === 'group')
                            {{ $contestant->teamMembers->pluck('school')->filter()->unique()->implode(', ') ?: $contestant->school }}
                        @else
                            {{ $contestant->school }}
                        @endif
                    </td>
                    <td>{{ $contestant->coach }}</td>
                    @if ($contest->category->usesStationName())
                        <td>{{ $contestant->station_name }}</td>
                    @else
                        <td>{{ $contestant->school_paper_name }}</td>
                    @endif
                    @if ($contest->category->type === 'school_paper')
                        <td>{{ $contestant->school_head }}</td>
                    @endif
                    <td>{{ $contestant->full_name === 'NO ENTRY' ? '—' : ($phase === null ? ($contest->category->type === 'group' ? ($contestant->phaseCodes->firstWhere('phase', 1)?->code ?? $contestant->pen_name) : $contestant->pen_name) : ($contestant->phaseCodes->first()?->code ?? 'CODE NOT AVAILABLE')) }}</td>
                    @if ($contest->category->type === 'group')
                        <td>
                            @if ($contestant->full_name !== 'NO ENTRY')
                                <ul class="team-roster">
                                    @foreach ($contestant->teamMembers as $member)
                                        <li>
                                            {{ $member->name }} — Role: {{ $member->role }}
                                            · {{ $member->gender ?? 'Gender not recorded' }}
                                            · {{ $member->school ?? 'School not recorded' }}
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </td>
                    @endif
                    <td>
                        @if ($contest->category->type === 'group')
                            <div class="team-signature-lines">
                                @foreach ($contestant->teamMembers as $member)
                                    <div class="team-member-signature"></div>
                                @endforeach
                            </div>
                        @else
                            <div class="signature"></div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $contest->category->type === 'group' ? ($contest->category->usesStationName() ? 11 : 10) : ($contest->category->type === 'school_paper' ? 10 : 9) }}" style="text-align: center">No entries are registered for this contest.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
    <p class="footer">Total entries: {{ $contestants->count() }}</p>
    <section class="signatures">
        <div class="signature-field">Time returned to RTWG-Core: ______________________________________________</div>
        <div class="grid">
            <div class="signature-field">Received by: (Name and Signature of RTWG-Core)</div>
            <div class="signature-field">Name and Signature of Proctor</div>
            <div class="signature-field">Name and Signature of Event/Contest Supervisor (RO-EPS)</div>
        </div>
    </section>
    <div class="print-metadata">
        Print sheet generated {{ $printLog->generated_at->format('Y-m-d H:i:s T') }} · Account: {{ $printLog->account_name }}
    </div>
    </article>
    @endforeach
</body>
</html>
