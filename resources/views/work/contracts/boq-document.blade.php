<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ $doc['title'] }}</title>
    <style>
        {!! $fontCss !!}
        body { margin: 0; font-family: 'CairoPdfLatin', 'CairoPdf', 'Amiri', sans-serif; font-size: 11.5pt; line-height: 1.85; color: #111; background: #fff; }
        @media screen { body { padding: 20px 24px; } }
        table.page { width: 100%; border-collapse: collapse; }
        table.page td { padding: 0; }
        thead { display: table-header-group; }
        tfoot { display: table-footer-group; }
        .head { text-align: center; }
        .head img { max-height: 56px; margin-bottom: 4px; }
        .basmala { font-weight: 700; }
        h1 { font-size: 16pt; margin: 4px 0 12px; border-bottom: 2px solid #111; padding-bottom: 8px; }
        h2 { font-size: 12.5pt; margin: 12px 0 4px; text-decoration: underline; break-after: avoid; }
        p { margin: 0 0 4px; text-align: justify; white-space: pre-wrap; orphans: 3; widows: 3; }
        p.bullet { padding-inline-start: 16px; text-indent: -12px; }
        p.bullet::before { content: '• '; }
        .sign { width: 100%; padding-top: 14px; font-weight: 700; }
        .sign td { width: 50%; text-align: center; height: 34px; vertical-align: top; }
    </style>
</head>
<body>
<table class="page">
    <tfoot><tr><td>
        <table class="sign"><tr><td>{{ $doc['sign_first'] }}</td><td>{{ $doc['sign_second'] }}</td></tr></table>
    </td></tr></tfoot>
    <tbody><tr><td>
        <div class="head">
            @if($logo)<img src="{{ $logo }}" alt="">@endif
            <div class="basmala">{{ $doc['basmala'] }}</div>
            <h1>{{ $doc['title'] }}</h1>
        </div>
        @foreach($sections as $section)
            @if($section['heading'] !== '')<h2>{{ $section['heading'] }}</h2>@endif
            @foreach($section['lines'] as $line)
                <p @class(['bullet' => $line['bullet']])>{!! $line['html'] !!}</p>
            @endforeach
        @endforeach
    </td></tr></tbody>
</table>
</body>
</html>
