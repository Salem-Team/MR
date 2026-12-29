{{-- قالب واحد للطباعة وPDF: جداول فقط حتى يعمل على DomPDF الاحتياطي أيضاً --}}
@php
    $amount = fn ($n) => number_format((float) $n, 2);
    $short = fn ($n) => fmod((float) $n, 1.0) === 0.0 ? number_format((float) $n) : $amount($n);
    $rate = rtrim(rtrim(number_format((float) $invoice->tax_rate, 2), '0'), '.');
    $riyal = 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1124.14 1256.39"><path d="M699.62,1113.02h0c-20.06,44.48-33.32,92.75-38.4,143.37l424.51-90.24c20.06-44.47,33.31-92.75,38.4-143.37l-424.51,90.24Z"/><path d="M1085.73,895.8c20.06-44.47,33.32-92.75,38.4-143.37l-330.68,70.33v-135.2l292.27-62.11c20.06-44.47,33.32-92.75,38.4-143.37l-330.68,70.27V66.13c-50.67,28.45-95.67,66.32-132.25,110.99v403.35l-132.25,28.11V0c-50.67,28.44-95.67,66.32-132.25,110.99v525.69l-295.91,62.88c-20.06,44.47-33.33,92.75-38.42,143.37l334.33-71.05v170.26l-358.3,76.14c-20.06,44.47-33.32,92.75-38.4,143.37l375.04-79.7c30.53-6.35,56.77-24.4,73.83-49.24l68.78-101.97v-.02c7.14-10.55,11.3-23.27,11.3-36.97v-149.98l132.25-28.11v270.4l424.53-90.28Z"/></svg>');
    $rows = [
        ['ar' => 'الإجمالي قبل الضريبة', 'en' => 'Total Before VAT', 'value' => $short($invoice->subtotal)],
        ['ar' => null, 'en' => "VAT ({$rate}%)", 'value' => $amount($invoice->tax_amount)],
    ];
    if ((float) $invoice->retention_amount > 0) {
        $rows[] = ['ar' => 'خصم ضمان أعمال', 'en' => null, 'value' => '-'.$amount($invoice->retention_amount)];
    }
    $rows[] = ['ar' => 'الإجمالي بعد الضريبة', 'en' => 'Total After VAT', 'value' => $amount($invoice->total), 'strong' => true];
    foreach ($settlement['credit_notes'] as $note) {
        $rows[] = ['ar' => 'إشعار ائتمان '.$note['number'], 'en' => null, 'value' => '-'.$amount($note['amount'])];
    }
    $rows[] = ['ar' => 'مدفوع', 'en' => 'Paid', 'value' => $amount($settlement['paid'])];
    $rows[] = ['ar' => 'الرصيد المستحق', 'en' => 'Due Amount', 'value' => $amount($settlement['amount_due'])];
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>فاتورة ضريبية {{ $invoice->invoice_number }}</title>
    <style nonce="{{ csp_nonce() }}">
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssForDompdf() !!}
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssCairo() !!}
        @page { size: A4; margin: 10mm 8mm 12mm; @bottom-center { content: counter(page) "/" counter(pages); font: 10pt Arial, sans-serif; } }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 7mm 9mm 0; direction: rtl; color: #000; font-family: Tahoma, CairoPdfLatin, CairoPdf, Amiri, 'DejaVu Sans', sans-serif; font-size: 9.5pt; line-height: 1.3; }
        @media screen { body { width: 210mm; margin: 0 auto; padding: 17mm; } }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: right; padding: 0; }
        .ltr { direction: ltr; unicode-bidi: embed; }
        .logo { max-width: 32mm; max-height: 34mm; }
        .seller-name { font-size: 12.5pt; font-weight: bold; }
        .doc-title { white-space: nowrap; text-align: left; font-size: 17pt; font-weight: bold; line-height: 1.25; }
        .qr { width: 23mm; height: 23mm; margin-top: 2mm; }
        .rule { border-top: 3pt solid #000; margin: 12mm 0 7mm; }
        .nowrap { white-space: nowrap; }
        .items { margin-top: 13mm; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .items th { background: #e5e5e5; border: solid #000; border-width: 1.5px 0; padding: 7px 3px; text-align: center; vertical-align: middle; }
        .items { border: 1px solid #000; }
        .items td { border: 1px solid #000; padding: 6px 4px; text-align: center; }
        .items tr, .totals tr { page-break-inside: avoid; }
        .totals { width: 40%; margin-right: 60%; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .totals td { border-bottom: 1.5px solid #000; padding: 5px 6px; }
        .totals .label { font-weight: bold; width: 62%; }
        .totals .value { white-space: nowrap; }
        .totals .strong td { background: #e5e5e5; font-weight: bold; }
        .riyal { height: 8pt; vertical-align: -1px; }
        .notes { margin-top: 10mm; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td style="width:32%; text-align:center">@if ($logo_data_uri)<img class="logo" src="{{ $logo_data_uri }}" alt="">@endif</td>
            <td style="width:43%">
                <div class="seller-name">{{ $seller['name'] ?? '' }}</div>
                <div>الرقم الضريبي : {{ $seller['vat_number'] ?? '' }}</div>
                @if (! empty($seller['commercial_register']))<div>سجل تجاري : {{ $seller['commercial_register'] }}</div>@endif
                @if (! empty($seller['phone']))<div>هاتف : <span class="ltr">{{ $seller['phone'] }}</span></div>@endif
                <div>{!! nl2br(e($seller['address'] ?? '')) !!}</div>
            </td>
            <td class="doc-title" style="width:25%">
                <div>فاتورة ضريبية</div>
                <div>TAX Invoice</div>
                <img class="qr" src="{{ $qr }}" alt="QR">
            </td>
        </tr>
    </table>

    <div class="rule"></div>

    <table>
        <tr>
            <td style="width:9%"><strong>العميل<br>Client</strong></td>
            <td style="width:65%">
                <div><strong>{{ $invoice->client_name }}</strong></div>
                @if ($invoice->client_tax_number)<div>الرقم الضريبي: {{ $invoice->client_tax_number }}</div>@endif
                @if ($invoice->client_commercial_register)<div>سجل تجاري/ رقم موحد: {{ $invoice->client_commercial_register }}</div>@endif
                <div>{!! nl2br(e($invoice->client_address)) !!}</div>
            </td>
            <td style="width:26%">
                <table>
                    <tr>
                        <td class="nowrap" style="text-align:left"><strong>رقم الفاتورة<br><span class="ltr">Invoice NO</span></strong></td>
                        <td class="nowrap" style="width:50%; padding-right:6mm; vertical-align:middle">{{ $invoice->invoice_number }}</td>
                    </tr>
                    <tr>
                        <td class="nowrap" style="text-align:left"><strong>تاريخ الفاتورة<br><span class="ltr">Invoice Date</span></strong></td>
                        <td class="nowrap" style="width:50%; padding-right:6mm; vertical-align:middle">{{ $invoice->invoice_date->format('d/m/Y') }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width:12%">البند<br>Item</th>
                <th style="width:12%">الوصف<br>Description</th>
                <th style="width:13%">السعر<br>Price</th>
                <th style="width:10%">الكمية<br>Qty</th>
                <th style="width:14%">المجموع قبل<br>الضريبة<br>Total Before Tax</th>
                <th style="width:14%">نسبة الضريبة<br><span class="ltr">VAT {{ $rate }}%</span></th>
                <th style="width:14%">قيمة الضريبة<br>VAT Amount</th>
                <th style="width:11%">المجموع<br>مع الضريبة<br>Total With VAT</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items ?? [] as $item)
                @php
                    $line = round((float) $item['quantity'] * (float) $item['rate'], 2);
                    $vat = round($line * (float) $invoice->tax_rate / 100, 2);
                @endphp
                <tr>
                    <td>{{ $item['description'] }}</td>
                    <td>{!! nl2br(e($item['details'] ?? '')) !!}</td>
                    <td>{{ $short($item['rate']) }}</td>
                    <td>{{ $short($item['quantity']) }}</td>
                    <td>{{ $amount($line) }}</td>
                    <td><span class="ltr">{{ $rate }}%</span></td>
                    <td>{{ $amount($vat) }}</td>
                    <td>{{ $amount($line + $vat) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        @foreach ($rows as $row)
            <tr class="{{ empty($row['strong']) ? '' : 'strong' }}">
                <td class="label">{{ $row['ar'] }}@if ($row['ar'] && $row['en'])<br>@endif<span class="ltr">{{ $row['en'] }}</span></td>
                <td class="value"><span class="ltr">@if ($invoice->currency === 'SAR')<img class="riyal" src="{{ $riyal }}" alt="SAR">@else{{ $invoice->currency }}@endif {{ $row['value'] }}</span></td>
            </tr>
        @endforeach
    </table>

    @if ($invoice->notes)<div class="notes">{!! nl2br(e($invoice->notes)) !!}</div>@endif

    @if (! empty($autoprint))
        <script nonce="{{ csp_nonce() }}">window.addEventListener('load', () => window.print())</script>
    @endif
</body>
</html>
