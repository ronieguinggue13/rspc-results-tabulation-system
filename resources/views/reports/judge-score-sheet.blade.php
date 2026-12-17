<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Judge Score Sheet</title>
    <style>
        body { font-family: "Bookman Old Style", "URW Bookman", serif; font-size: 11px; }
        h1 { font-size: 17px; text-align: center; }
        h2 { font-size: 13px; text-align: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { border: 1px solid #777; padding: 5px; text-align: center; }
        th { background: #eee; }
        .signature { margin-top: 45px; text-align: center; }
        .line { display: inline-block; width: 320px; border-top: 1px solid #111; padding-top: 5px; }
    </style>
</head>
<body>
    <h1>Judge Score Sheet</h1>
    <h2>{{ $contest->category->name }} · {{ $contest->level }} · {{ $contest->language }}@if ($phase !== null) · Phase {{ $phase }}@endif</h2>
    <p><strong>Evaluator/Judge:</strong> {{ $judge->name }}</p>
    <table>
        <thead>
            <tr>
                <th>Blind Code</th>
                @foreach ($criteria as $criterion)
                    <th>{{ $criterion->name }}<br>Max {{ rtrim(rtrim(number_format((float) $criterion->max_points, 2, '.', ''), '0'), '.') }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($contestants as $contestant)
                <tr>
                    <td>{{ $contestant->pen_name }}</td>
                    @foreach ($criteria as $criterion)
                        @php
                            $score = $contest->scores()
                                ->where('contestant_id', $contestant->id)
                                ->where('judge_id', $judge->id)
                                ->where('phase_key', $phase ?? 0)
                                ->where('criterion_id', $criterion->id)
                                ->first();
                        @endphp
                        <td>{{ $score ? number_format((float) $score->raw_score, \App\Support\ScoreComponents::usesPublishingSections($contest, $criterion) ? 4 : 2, '.', '') : '' }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="signature">
        <span class="line">Evaluator/Judge (Signature over Printed Name)</span>
    </div>
</body>
</html>
