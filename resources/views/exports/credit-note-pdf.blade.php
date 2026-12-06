@php
    $exportBrand = (function_exists('branding') ? branding()->primaryColor() : '#475569');
    $logo_data_uri = $logo_data_uri ?? \App\Support\Pdf\PdfExportHelper::logoDataUri();
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>@arabic('إشعار ائتمان') {{ $credit_note_number }}</title>
    <style nonce="{{ csp_nonce() }}">
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssForDompdf() !!}
        body { font-family: 'Amiri', 'DejaVu Sans', sans-serif; margin:0; padding:30px 36px; color:#1a1a1a; direction:rtl; }
        .header { border-bottom:2px solid {{ $exportBrand }}; padding-bottom:16px; margin-bottom:18px; }
        .header-row { width:100%; }
        .logo-img { max-height:56px; max-width:180px; object-fit:contain; display:block; margin-bottom:8px; }
        .title { font-size:22px; font-weight:bold; }
        .sub { color:#666; font-size:12px; }
        .box { border:1px solid #e5e7eb; border-radius:6px; padding:10px 12px; margin-bottom:10px; }
        .label { color: {{ $exportBrand }}; font-weight:bold; margin-bottom:6px; }
        .kpi { font-weight:bold; font-size:16px; }
        .footer { margin-top:24px; text-align:center; font-size:11px; color:#888; border-top:1px solid #e5e7eb; padding-top:10px; }
    </style>
</head>
<body>
<div class="header">
    <table class="header-row">
        <tr>
            <td style="vertical-align:middle;width:55%;">
                @if(!empty($logo_data_uri))
                    <img src="{{ $logo_data_uri }}" alt="" class="logo-img" />
                @endif
                <div style="font-size:14px;font-weight:700;color:{{ $exportBrand }};">@arabic($office_name ?? (function_exists('branding') ? branding()->displayName() : config('export.company_name', 'Default Company')))</div>
            </td>
            <td style="vertical-align:middle;text-align:left;">
                <div class="title">@arabic('إشعار ائتمان')</div>
                <div class="sub" style="direction:ltr;unicode-bidi:embed;">#{{ $credit_note_number }}</div>
                <div class="sub">@arabic('تاريخ التصدير'): {{ $export_date }}</div>
            </td>
        </tr>
    </table>
</div>
<div class="box">
    <div class="label">@arabic('العميل')</div>
    <div>{{ $client_name }}</div>
    @if(!empty($client_email))<div>{{ $client_email }}</div>@endif
</div>
<div class="box">
    <div class="label">@arabic('ملخص الإشعار')</div>
    <div class="kpi">{{ number_format($amount,2) }} {{ $currency }}</div>
    <div>@arabic('الحالة'): {{ $status_label }}</div>
    <div>@arabic('تاريخ الإصدار'): {{ $issue_date ?? '—' }}</div>
    <div>@arabic('الفاتورة المرتبطة'): {{ $invoice_number ?? '—' }}</div>
</div>
@if(!empty($reason))
<div class="box">
    <div class="label">@arabic('السبب')</div>
    <div>{{ $reason }}</div>
</div>
@endif
@if(!empty($description))
<div class="box">
    <div class="label">@arabic('الوصف')</div>
    <div>{{ $description }}</div>
</div>
@endif
<div class="footer">
    {{ $office_name }} — {{ $generatedAt ?? '' }}
</div>
</body>
</html>
