@php
    $exportBrand = (function_exists('branding') ? branding()->primaryColor() : '#475569');
    $logo_data_uri = $logo_data_uri ?? \App\Support\Pdf\PdfExportHelper::logoDataUri();
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>@arabic('عرض سعر') {{ $quote_number }}</title>
    <style nonce="{{ csp_nonce() }}">
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssForDompdf() !!}
        * { box-sizing: border-box; }
        body {
            font-family: 'Amiri', 'DejaVu Sans', sans-serif;
            margin: 0;
            padding: 32px 40px;
            color: #1a1a1a;
            line-height: 1.55;
            direction: rtl;
            font-size: 13px;
        }
        th, td { unicode-bidi: isolate; }
        .doc-header {
            display: table;
            width: 100%;
            margin-bottom: 28px;
            padding-bottom: 20px;
            border-bottom: 3px solid {{ $exportBrand }};
        }
        .doc-header-row { display: table-row; }
        .doc-header-cell {
            display: table-cell;
            vertical-align: middle;
        }
        .brand-block { text-align: right; }
        .brand-logo {
            max-height: 56px;
            max-width: 180px;
            margin-bottom: 8px;
        }
        .office-name {
            font-size: 15px;
            font-weight: bold;
            color: {{ $exportBrand }};
        }
        .doc-title-block { text-align: left; }
        .doc-title {
            font-size: 22px;
            font-weight: bold;
            color: #333;
            margin: 0 0 6px 0;
        }
        .doc-sub {
            font-size: 13px;
            color: #666;
        }
        .meta-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 24px;
        }
        .meta-grid td {
            vertical-align: top;
            width: 50%;
            padding: 10px 12px;
            background: #faf9f6;
            border: 1px solid #ebe8e0;
        }
        .section-label {
            font-weight: bold;
            color: {{ $exportBrand }};
            font-size: 12px;
            margin-bottom: 8px;
            border-bottom: 1px solid #e0dcd0;
            padding-bottom: 4px;
        }
        .meta-line { margin-bottom: 4px; }
        .status-pill {
            display: inline-block;
            margin-top: 8px;
            padding: 4px 14px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: bold;
            background: #f0ebe3;
            color: #6b5420;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 24px;
            font-size: 12px;
        }
        .items-table th {
            background: {{ $exportBrand }};
            color: #fff;
            padding: 10px 8px;
            text-align: right;
            font-weight: bold;
        }
        .items-table td {
            padding: 10px 8px;
            border-bottom: 1px solid #e8e4dc;
            text-align: right;
            vertical-align: top;
        }
        .items-table tr:nth-child(even) td { background: #fcfbfa; }
        .totals-wrap { width: 100%; margin-top: 8px; }
        .totals-table {
            width: 320px;
            margin-right: 0;
            margin-left: auto;
            border-collapse: collapse;
        }
        .totals-table td {
            padding: 8px 12px;
            text-align: right;
        }
        .totals-label { color: #555; font-weight: bold; }
        .totals-grand {
            background: #e8f0fe;
            font-size: 15px;
            font-weight: bold;
            color: {{ $exportBrand }};
            border-top: 2px solid {{ $exportBrand }};
        }
        .notes-block, .desc-block {
            margin-top: 20px;
            padding: 12px 14px;
            background: #faf9f6;
            border: 1px solid #ebe8e0;
            border-radius: 4px;
        }
        .footer {
            margin-top: 36px;
            text-align: center;
            font-size: 11px;
            color: #888;
            border-top: 1px solid #e0dcd0;
            padding-top: 16px;
        }
    </style>
</head>
<body>

<div class="doc-header">
    <div class="doc-header-row">
        <div class="doc-header-cell brand-block">
            @if(!empty($logo_data_uri))
                <img src="{{ $logo_data_uri }}" alt="" class="brand-logo" />
            @endif
            <div class="office-name">{{ $office_name }}</div>
        </div>
        <div class="doc-header-cell doc-title-block">
            <div class="doc-title">@arabic('عرض سعر')</div>
            <div class="doc-sub">{{ $quote_number }}</div>
            <div class="doc-sub">@arabic('تاريخ التصدير'): {{ $export_date }}</div>
        </div>
    </div>
</div>

<table class="meta-grid">
    <tr>
        <td>
            <div class="section-label">@arabic('العميل')</div>
            <div class="meta-line"><strong>{{ $client_name }}</strong></div>
            @if($client_address)<div class="meta-line">{{ $client_address }}</div>@endif
            @if($client_email)<div class="meta-line">{{ $client_email }}</div>@endif
            @if($client_phone)<div class="meta-line">{{ $client_phone }}</div>@endif
        </td>
        <td>
            <div class="section-label">@arabic('بيانات العرض')</div>
            <div class="meta-line">@arabic('تاريخ العرض'): {{ $quote_date ?? '—' }}</div>
            <div class="meta-line">@arabic('صالح حتى'): {{ $expiry_date ?? '—' }}</div>
            <div class="meta-line">@arabic('العملة'): {{ $currency }}</div>
            <span class="status-pill">{{ $status_label }}</span>
        </td>
    </tr>
</table>

@if(!empty($description))
<div class="desc-block">
    <div class="section-label">@arabic('الوصف')</div>
    <div>{{ $description }}</div>
</div>
@endif

<table class="items-table">
    <thead>
        <tr>
            @foreach($export_columns as $col)
                <th>{{ $col['label'] }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach($items as $row)
            @if(is_array($row))
            <tr>
                @foreach($export_columns as $col)
                    <td>@include('exports.partials.price-quote-cell', ['val' => $row[$col['key']] ?? null, 'kind' => $col['kind']])</td>
                @endforeach
            </tr>
            @endif
        @endforeach
    </tbody>
</table>

<div class="totals-wrap">
    <table class="totals-table">
        <tr>
            <td class="totals-label">@arabic('المجموع الفرعي')</td>
            <td>{{ number_format($subtotal, 2) }} {{ $currency }}</td>
        </tr>
        @if($tax_enabled && $tax_mode !== 'none' && $tax_amount > 0)
        <tr>
            <td class="totals-label">
                @arabic('الضريبة')
                @if($tax_mode === 'document')
                    ({{ number_format($document_tax_rate, 2) }}%)
                @endif
            </td>
            <td>{{ number_format($tax_amount, 2) }} {{ $currency }}</td>
        </tr>
        @endif
        <tr class="totals-grand">
            <td class="totals-label" style="color:{{ $exportBrand }};">@arabic('الإجمالي')</td>
            <td>{{ number_format($total, 2) }} {{ $currency }}</td>
        </tr>
    </table>
</div>

@if(!empty($notes))
<div class="notes-block">
    <div class="section-label">@arabic('ملاحظات')</div>
    <div>{{ $notes }}</div>
</div>
@endif

<div class="footer">
    @arabic('وثيقة مُنشأة آلياً') — {{ $generatedAt ?? '' }}<br>
    {{ $office_name }}
</div>

</body>
</html>
