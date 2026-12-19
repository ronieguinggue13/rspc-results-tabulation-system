<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Academy certificates of participation</title>
    <style>
        body { margin: 0; background: #e5e7eb; color: #172554; font-family: Georgia, serif; }
        .toolbar { padding: 14px; text-align: center; background: white; }
        .toolbar button { padding: 10px 20px; cursor: pointer; }
        .certificate { box-sizing: border-box; position: relative; width: 10in; min-height: 7.5in; margin: 20px auto; padding: 0.45in 0.65in; border: 8px double #312e81; background: white; text-align: center; }
        .logos { display: flex; justify-content: center; align-items: center; gap: 20px; }
        .logo { max-width: 90px; max-height: 65px; object-fit: contain; }
        .footer-image { display: block; max-width: 100%; max-height: 55px; margin: 20px auto 0; object-fit: contain; }
        .academy { font-size: 15px; font-weight: bold; text-transform: uppercase; }
        h1 { margin: 25px 0 15px; font-size: 36px; }
        .name { margin: 20px 0; font-size: 30px; font-weight: bold; overflow-wrap: anywhere; }
        .body { margin: 0 auto; max-width: 8in; font-size: 18px; line-height: 1.6; overflow-wrap: anywhere; }
        .signatures { display: flex; justify-content: center; gap: 1in; margin-top: 60px; }
        .signature { width: 3in; border-top: 1px solid #172554; padding-top: 6px; overflow-wrap: anywhere; }
        .signature strong, .signature span { display: block; }
        @page { size: landscape; margin: 0.3in; }
        @media print {
            body { background: white; }
            .toolbar { display: none; }
            .certificate { width: 100%; margin: 0; break-after: page; page-break-after: always; }
            .certificate:last-child { break-after: auto; page-break-after: auto; }
        }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">Print certificates</button></div>
    @foreach ($participants as $participant)
        <article class="certificate">
            <div class="logos">
                @foreach (['deped', 'regional', 'journalism', 'academy'] as $asset)
                    @if ($branding[$asset])<img class="logo" src="{{ route('academy.branding.show', $asset) }}" alt="{{ \App\Services\AcademyBrandingService::ASSETS[$asset]['label'] }}">@endif
                @endforeach
            </div>
            <div class="academy">Caraga Regional Journalism Academy</div>
            <h1>Certificate of Participation</h1>
            <p>This certificate is presented to</p>
            <div class="name">{{ is_array($participant) ? $participant['name'] : $participant }}</div>
            <div class="body">
                <div>{{ $details['wording'] }}</div>
                <strong>{{ $details['activity'] }}</strong><br>
                as {{ is_array($participant) ? $participant['role'] : $details['role'] }}, held at {{ $details['venue'] }}<br>
                @if ($details['start_date'] === $details['end_date'])
                    on {{ \Illuminate\Support\Carbon::parse($details['start_date'])->format('F j, Y') }}.
                @else
                    from {{ \Illuminate\Support\Carbon::parse($details['start_date'])->format('F j, Y') }} to {{ \Illuminate\Support\Carbon::parse($details['end_date'])->format('F j, Y') }}.
                @endif
            </div>
            <div class="signatures">
                <div class="signature"><strong>{{ $details['signatory_name'] }}</strong><span>{{ $details['signatory_title'] }}</span></div>
                @if (! empty($details['second_signatory_name']))
                    <div class="signature"><strong>{{ $details['second_signatory_name'] }}</strong><span>{{ $details['second_signatory_title'] }}</span></div>
                @endif
            </div>
            @if ($branding['footer'])<img class="footer-image" src="{{ route('academy.branding.show', 'footer') }}" alt="Academy footer">@endif
        </article>
    @endforeach
</body>
</html>
