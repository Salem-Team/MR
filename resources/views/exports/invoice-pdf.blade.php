@php
    $exportBrand = (function_exists('branding') ? branding()->primaryColor() : '#475569');
    $logo_data_uri = $logo_data_uri ?? \App\Support\Pdf\PdfExportHelper::logoDataUri();
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>فاتورة رقم {{ $invoice_number }}</title>
    <style nonce="{{ csp_nonce() }}">
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssForDompdf() !!}
        body { 
            font-family: 'Amiri', 'DejaVu Sans', sans-serif; 
            margin: 0; 
            padding: 40px; 
            color: #333; 
            line-height: 1.6;
            direction: rtl;
            unicode-bidi: embed;
        }
        th, td { unicode-bidi: isolate; }
        .header {
            margin-bottom: 40px;
            border-bottom: 2px solid {{ $exportBrand }};
            padding-bottom: 20px;
        }
        .header table {
            width: 100%;
        }
        .logo {
            font-size: 28px;
            font-weight: bold;
            color: {{ $exportBrand }};
        }
        .invoice-title {
            text-align: right;
            font-size: 24px;
            color: #333;
        }
        .details {
            margin-bottom: 40px;
        }
        .details table {
            width: 100%;
        }
        .details td {
            vertical-align: top;
            width: 50%;
        }
        .section-title {
            font-weight: bold;
            color: {{ $exportBrand }};
            margin-bottom: 10px;
            border-bottom: 1px solid #eee;
            padding-bottom: 5px;
            text-align: right;
        }
        .info-row {
            text-align: right;
            margin-bottom: 5px;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 40px;
            direction: rtl;
        }
        .items-table th {
            background: {{ $exportBrand }};
            color: #fff;
            padding: 12px;
            text-align: right;
        }
        .items-table td {
            padding: 12px;
            border-bottom: 1px solid #eee;
            text-align: right;
        }
        .totals {
            width: 100%;
        }
        .totals table {
            width: 300px;
            margin-inline-start: auto;
            margin-inline-end: 0;
            border-collapse: collapse;
            direction: rtl;
        }
        .totals td {
            padding: 8px 12px;
            text-align: right;
        }
        .totals-label {
            font-weight: bold;
            color: #666;
        }
        .grand-total {
            background: #f8fafc;
            font-size: 18px;
            font-weight: bold;
            color: {{ $exportBrand }};
            border-top: 2px solid {{ $exportBrand }};
        }
        .footer {
            margin-top: 60px;
            text-align: center;
            font-size: 12px;
            color: #999;
            border-top: 1px solid #eee;
            padding-top: 20px;
        }
        .status-badge {
            display: inline-block;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            margin-top: 10px;
        }
        .status-paid { background: #e6f4ea; color: #1e7e34; }
        .status-sent { background: #e8f0fe; color: #1967d2; }
        .status-overdue { background: #fce8e6; color: #c5221f; }
        .status-draft { background: #f1f3f4; color: #5f6368; }
    </style>
</head>
<body>

<div class="header">
    <table>
        <tr>
            <td style="vertical-align: middle; width: 42%;">
                @if(!empty($logo_data_uri))
                    <img src="{{ $logo_data_uri }}" alt="" style="max-height:64px;max-width:200px;object-fit:contain;display:block;margin-bottom:10px;" />
                @endif
                <div style="font-size: 16px; font-weight: 700; color: {{ $exportBrand }};">@arabic($office_name ?? (function_exists('branding') ? branding()->displayName() : config('export.company_name', 'Default Company')))</div>
                @if(!empty(config('export.company_tagline')))
                    <div style="font-size: 11px; color: #666; margin-top: 4px;">@arabic(config('export.company_tagline'))</div>
                @endif
            </td>
            <td class="invoice-title" style="vertical-align: middle;">
                @arabic('فاتورة ضريبية')<br>
                <span style="font-size: 14px; color: #666; direction: ltr; unicode-bidi: embed; display: inline-block;">#{{ $invoice_number }}</span>
            </td>
        </tr>
    </table>
</div>

<div class="details">
    <table>
        <tr>
            <td>
                <div class="section-title">@arabic('إلى')</div>
                <div class="info-row"><strong>{{ $client_name }}</strong></div>
                @if($client_address) <div class="info-row">{{ $client_address }}</div> @endif
                @if($client_email) <div class="info-row">{{ $client_email }}</div> @endif
                @if($client_phone) <div class="info-row">{{ $client_phone }}</div> @endif
            </td>
            <td style="padding-inline-start: 28px;">
                <div class="section-title">@arabic('بيانات الفاتورة')</div>
                <div class="info-row"><span style="color: #666;">@arabic('تاريخ الفاتورة:')</span> <span style="direction:ltr;unicode-bidi:embed;">{{ $invoice_date }}</span></div>
                <div class="info-row"><span style="color: #666;">@arabic('تاريخ الاستحقاق:')</span> <span style="direction:ltr;unicode-bidi:embed;">{{ $due_date }}</span></div>
                <div class="info-row">
                    <span class="status-badge status-{{ $status }}">
                        {{ $status_label }}
                    </span>
                </div>
            </td>
        </tr>
    </table>
</div>

<table class="items-table">
    <thead>
        <tr>
            <th>@arabic('الوصف')</th>
            <th style="width: 80px;">@arabic('الكمية')</th>
            <th style="width: 120px;">@arabic('السعر')</th>
            <th style="width: 120px;">@arabic('الإجمالي')</th>
        </tr>
    </thead>
    <tbody>
        @foreach($items as $item)
        <tr>
            <td>{{ $item['description'] ?? '' }}</td>
            <td style="text-align: center;"><span style="direction:ltr;unicode-bidi:embed;">{{ $item['quantity'] ?? 1 }}</span></td>
            <td style="text-align: end;"><span style="direction:ltr;unicode-bidi:embed;">{{ number_format($item['rate'] ?? 0, 2) }}</span></td>
            <td style="text-align: end;"><span style="direction:ltr;unicode-bidi:embed;">{{ number_format(($item['quantity'] ?? 1) * ($item['rate'] ?? 0), 2) }}</span></td>
        </tr>
        @endforeach
    </tbody>
</table>

<div class="totals">
    <table>
        <tr>
            <td class="totals-label">@arabic('الإجمالي الفرعي')</td>
            <td><span style="direction:ltr;unicode-bidi:embed;">{{ number_format($subtotal, 2) }} {{ $currency }}</span></td>
        </tr>
        @if($tax_amount > 0)
        <tr>
            <td class="totals-label">@arabic('الضريبة') @if(($tax_rate ?? 0) > 0)(<span style="direction:ltr;unicode-bidi:embed;">{{ $tax_rate }}%</span>)@endif</td>
            <td><span style="direction:ltr;unicode-bidi:embed;">{{ number_format($tax_amount, 2) }} {{ $currency }}</span></td>
        </tr>
        @endif
        <tr class="grand-total">
            <td class="totals-label" style="color: {{ $exportBrand }};">@arabic('الإجمالي الكلي')</td>
            <td><span style="direction:ltr;unicode-bidi:embed;">{{ number_format($total, 2) }} {{ $currency }}</span></td>
        </tr>
        @if(!empty($credit_notes) || ($paid ?? 0) > 0)
        @foreach($credit_notes as $note)
        <tr>
            <td class="totals-label">@arabic('إشعار ائتمان') <span style="direction:ltr;unicode-bidi:embed;">{{ $note['number'] }}</span></td>
            <td><span style="direction:ltr;unicode-bidi:embed;">- {{ number_format($note['amount'], 2) }} {{ $currency }}</span></td>
        </tr>
        @endforeach
        @if($paid > 0)
        <tr>
            <td class="totals-label">@arabic('المدفوع')</td>
            <td><span style="direction:ltr;unicode-bidi:embed;">- {{ number_format($paid, 2) }} {{ $currency }}</span></td>
        </tr>
        @endif
        <tr class="grand-total">
            <td class="totals-label" style="color: {{ $exportBrand }};">@arabic('المبلغ المطلوب سداده')</td>
            <td><span style="direction:ltr;unicode-bidi:embed;">{{ number_format($amount_due, 2) }} {{ $currency }}</span></td>
        </tr>
        @endif
    </table>
    <div style="clear: both;"></div>
</div>

@if($notes)
<div style="margin-top: 40px;">
    <div class="section-title">@arabic('ملاحظات')</div>
    <div class="info-row">{{ $notes }}</div>
</div>
@endif

<div class="footer">
    @arabic('تم إنشاء هذه الفاتورة آلياً وهي لا تتطلب توقيعاً.')<br>
    @arabic('شكراً لتعاملكم مع') {{ $office_name ?? (function_exists('branding') ? branding()->displayName() : config('export.company_name', 'Default Company')) }}
</div>

</body>
</html>
