<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>شهادة تقدير</title>
    <style>
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssForDompdf() !!}
        @page { size: A4 landscape; margin: 20mm; }
        body {
            margin: 0;
            font-family: 'Amiri', DejaVu Sans, sans-serif;
            color: #0f172a;
            direction: rtl;
        }
        .certificate {
            border: 10px solid #1C75BC;
            border-radius: 14px;
            min-height: 150mm;
            padding: 24px 30px;
            position: relative;
            background: #ffffff;
        }
        .corner {
            position: absolute;
            width: 80px;
            height: 80px;
            border: 4px solid #1C75BC;
            opacity: 0.35;
        }
        .corner.top-right { top: 10px; right: 10px; border-left: 0; border-bottom: 0; }
        .corner.top-left { top: 10px; left: 10px; border-right: 0; border-bottom: 0; }
        .header {
            text-align: center;
            margin-bottom: 10px;
        }
        .logo {
            max-height: 70px;
            margin-bottom: 8px;
        }
        .title {
            font-size: 48px;
            font-weight: 700;
            color: #1C75BC;
            margin: 0;
        }
        .subtitle {
            font-size: 24px;
            margin: 2px 0 12px;
            color: #334155;
        }
        .line {
            text-align: center;
            font-size: 22px;
            margin: 10px 0;
        }
        .recipient {
            text-align: center;
            font-size: 40px;
            font-weight: 700;
            color: #0b3d91;
            margin: 12px 0 8px;
        }
        .achievement {
            text-align: center;
            font-size: 20px;
            margin: 14px auto;
            max-width: 90%;
            line-height: 1.8;
        }
        .footer {
            margin-top: 24px;
            display: table;
            width: 100%;
            font-size: 18px;
        }
        .footer > div {
            display: table-cell;
            width: 50%;
            vertical-align: top;
            text-align: center;
        }
        .muted { color: #475569; font-size: 16px; }
    </style>
</head>
<body>
    <div class="certificate">
        <div class="corner top-right"></div>
        <div class="corner top-left"></div>

        <div class="header">
            @if(!empty($logo_data_uri))
                <img src="{{ $logo_data_uri }}" alt="Logo" class="logo">
            @endif
            <p class="title">@arabic('شهادة تقدير')</p>
            <p class="subtitle">@arabic($office_name ?? branding()->displayName())</p>
        </div>

        <p class="line">@arabic('تُمنح هذه الشهادة إلى')</p>
        <p class="recipient">@arabic((string) ($recipient_name ?? '-'))</p>
        <p class="line">@arabic('تقديراً لـ') <strong>@arabic((string) ($award_name ?? 'جهود مميزة'))</strong></p>
        <p class="achievement">@arabic((string) ($achievement ?? $description ?? 'لجهوده وإسهاماته المميزة.'))</p>

        <div class="footer">
            <div>
                <div>@arabic('تاريخ المنح')</div>
                <strong>{{ $award_date ?? now()->format('Y-m-d') }}</strong>
            </div>
            <div>
                <div>@arabic('مقدم التقدير')</div>
                <strong>@arabic((string) ($awarded_by ?? 'الإدارة'))</strong>
            </div>
        </div>
        <p class="muted" style="text-align:center; margin-top: 20px;">
            @arabic('نوع التقدير: ') @arabic((string) ($award_type ?? 'تقدير'))
        </p>
    </div>
</body>
</html>
