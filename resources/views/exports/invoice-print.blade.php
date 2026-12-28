@php
    $exportBrand = (function_exists('branding') ? branding()->primaryColor() : '#475569');
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>فاتورة رقم {{ $invoice_number }}</title>
    <style>
        * { box-sizing: border-box; }
        th, td { unicode-bidi: isolate; }
        body {
            font-family: 'Segoe UI', Tahoma, Arial, sans-serif;
            margin: 0;
            padding: 24px 16px 48px;
            color: #1a1a1a;
            line-height: 1.55;
            direction: rtl;
            font-size: 14px;
            background: #f3f5f9;
        }
        .sheet {
            max-width: 960px;
            margin: 0 auto;
            background: #fff;
            padding: 28px 32px;
            border-radius: 16px;
            box-shadow: 0 8px 32px rgba(17,24,39,0.08);
        }
        .glass-card {
            background: #fff;
            border: 1px solid #e8ecf2;
            border-radius: 14px;
            box-shadow: 0 2px 8px rgba(17,24,39,0.04);
        }
        .doc-header {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 24px;
            padding: 16px 18px;
            border-bottom: 3px solid {{ $exportBrand }};
        }
        .brand-block { text-align: right; flex: 1 1 200px; }
        .brand-logo { max-height: 56px; max-width: 180px; margin-bottom: 8px; }
        .office-name { font-size: 16px; font-weight: 700; color: {{ $exportBrand }}; }
        .doc-title-block { text-align: left; flex: 1 1 200px; }
        .doc-title { font-size: 24px; font-weight: 800; margin: 0 0 6px; color: #222; }
        .doc-sub { font-size: 13px; color: #666; }
        .kpi-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 12px;
            margin-bottom: 16px;
        }
        .kpi {
            color: #fff;
            padding: 14px 16px;
            border-radius: 12px;
        }
        .kpi .kpi-label { font-size: 12px; opacity: .85; margin-bottom: 4px; }
        .kpi .kpi-value { font-size: 18px; font-weight: 800; line-height: 1.25; }
        .kpi-primary { background: linear-gradient(135deg, {{ function_exists('branding') ? branding()->primaryColor() : '#475569' }} 0%, {{ function_exists('branding') ? branding()->secondaryColor() : '#334155' }} 100%); }
        .kpi-info { background: linear-gradient(135deg, {{ function_exists('branding') ? branding()->accentColor() : '#64748b' }} 0%, {{ function_exists('branding') ? branding()->primaryColor() : '#475569' }} 100%); }
        .kpi-success { background: linear-gradient(135deg, #10b981 0%, #047857 100%); }
        .kpi-error { background: linear-gradient(135deg, #f43f5e 0%, #e11d48 100%); }
        .meta-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 12px;
            margin-bottom: 20px;
        }
        .meta-card {
            padding: 14px 16px;
            background: #fff;
            border: 1px solid #e8ecf2;
            border-radius: 12px;
        }
        .section-label {
            font-weight: 700;
            color: {{ $exportBrand }};
            font-size: 12px;
            margin-bottom: 10px;
            padding-bottom: 6px;
            border-bottom: 1px solid #e8ecf2;
        }
        .meta-line { margin-bottom: 6px; }
        .status-pill {
            display: inline-block;
            margin-top: 8px;
            padding: 6px 16px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            background: #eef2ff;
            color: #3730a3;
        }
        .table-scroll {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            margin-bottom: 20px;
            border-radius: 8px;
            border: 1px solid #e8ecf2;
        }
        .items-table {
            width: 100%;
            min-width: 480px;
            border-collapse: collapse;
            font-size: 13px;
            direction: rtl;
        }
        .items-table th {
            background: {{ $exportBrand }};
            color: #fff;
            padding: 12px 10px;
            text-align: right;
            white-space: nowrap;
        }
        .items-table td {
            padding: 10px;
            border-bottom: 1px solid #e8ecf2;
            text-align: right;
            vertical-align: top;
        }
        .items-table tr:nth-child(even) td { background: #fafcff; }
        .totals-table {
            width: 100%;
            max-width: 380px;
            margin-right: 0;
            margin-left: auto;
            border-collapse: collapse;
            font-size: 14px;
            border: 1px solid #e3e8f5;
            border-radius: 12px;
            overflow: hidden;
            background: #fff;
        }
        .totals-table td { padding: 10px 12px; text-align: right; }
        .totals-label { color: #555; font-weight: 700; }
        .totals-grand {
            background: #eef2ff;
            font-size: 16px;
            font-weight: 800;
            color: {{ $exportBrand }};
            border-top: 2px solid {{ $exportBrand }};
        }
        .notes-block {
            margin-top: 16px;
            padding: 14px 16px;
            background: #fff;
            border: 1px solid #e8ecf2;
            border-radius: 12px;
        }
        .footer {
            margin-top: 28px;
            text-align: center;
            font-size: 12px;
            color: #888;
            border-top: 1px solid #e0dcd0;
            padding-top: 16px;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .sheet { box-shadow: none; border-radius: 0; max-width: none; padding: 16px; }
            .table-scroll { border: none; overflow: visible; }
            .items-table { min-width: 0; font-size: 11px; }
            .items-table th, .items-table td { padding: 6px 4px; }
        }
        @media (min-width: 640px) {
            .kpi-grid { grid-template-columns: repeat(2, 1fr); }
            .meta-grid { grid-template-columns: 1fr 1fr; }
        }
    </style>
</head>
<body>
<div class="sheet">
    <div class="doc-header glass-card">
        <div class="brand-block">
            @if(!empty($logo_data_uri))
                <img src="{{ $logo_data_uri }}" alt="" class="brand-logo" />
            @endif
            <div class="office-name">{{ $office_name ?? (function_exists('branding') ? branding()->displayName() : 'Default Company') }}</div>
        </div>
        <div class="doc-title-block">
            <h1 class="doc-title">فاتورة</h1>
            <div class="doc-sub">{{ $invoice_number }}</div>
            <div class="doc-sub">تاريخ التصدير: <span style="direction:ltr;unicode-bidi:embed;">{{ $export_date ?? now()->format('Y-m-d') }}</span></div>
        </div>
    </div>

    <div class="kpi-grid">
        <div class="kpi kpi-primary">
            <div class="kpi-label">إجمالي الفاتورة</div>
            <div class="kpi-value">{{ number_format($total, 2) }} {{ $currency }}</div>
        </div>
        <div class="kpi kpi-info">
            <div class="kpi-label">الضريبة</div>
            <div class="kpi-value">
                @if(($tax_amount ?? 0) > 0)
                    {{ number_format($tax_amount, 2) }} {{ $currency }}
                @else
                    —
                @endif
            </div>
        </div>
        <div class="kpi kpi-success">
            <div class="kpi-label">تاريخ الفاتورة</div>
            <div class="kpi-value">{{ $invoice_date ?? '—' }}</div>
        </div>
        <div class="kpi kpi-error">
            <div class="kpi-label">تاريخ الاستحقاق</div>
            <div class="kpi-value">{{ $due_date ?? '—' }}</div>
        </div>
    </div>

    <div class="meta-grid">
        <div class="meta-card">
            <div class="section-label">العميل</div>
            <div class="meta-line"><strong>{{ $client_name }}</strong></div>
            @if($client_address)<div class="meta-line">{{ $client_address }}</div>@endif
            @if($client_email)<div class="meta-line">{{ $client_email }}</div>@endif
            @if($client_phone)<div class="meta-line">{{ $client_phone }}</div>@endif
        </div>
        <div class="meta-card">
            <div class="section-label">بيانات الفاتورة</div>
            <div class="meta-line">تاريخ الفاتورة: {{ $invoice_date ?? '—' }}</div>
            <div class="meta-line">تاريخ الاستحقاق: {{ $due_date ?? '—' }}</div>
            <div class="meta-line">العملة: {{ $currency }}</div>
            <span class="status-pill">{{ $status_label }}</span>
        </div>
    </div>

    <div class="table-scroll">
        <table class="items-table">
            <thead>
            <tr>
                <th>الوصف</th>
                <th style="width: 90px;">الكمية</th>
                <th style="width: 130px;">السعر</th>
                <th style="width: 140px;">الإجمالي</th>
            </tr>
            </thead>
            <tbody>
            @foreach(($items ?? []) as $item)
                @if(is_array($item))
                <tr>
                    <td>{{ $item['description'] ?? '' }}</td>
                    <td><span style="direction:ltr;unicode-bidi:embed;">{{ $item['quantity'] ?? 1 }}</span></td>
                    <td><span style="direction:ltr;unicode-bidi:embed;">{{ number_format($item['rate'] ?? 0, 2) }}</span></td>
                    <td><span style="direction:ltr;unicode-bidi:embed;">{{ number_format($item['amount'] ?? (($item['quantity'] ?? 1) * ($item['rate'] ?? 0)), 2) }}</span></td>
                </tr>
                @endif
            @endforeach
            </tbody>
        </table>
    </div>

    <table class="totals-table">
        <tr>
            <td class="totals-label">المجموع الفرعي</td>
            <td>{{ number_format($subtotal, 2) }} {{ $currency }}</td>
        </tr>
        @if(($tax_amount ?? 0) > 0)
        <tr>
            <td class="totals-label">الضريبة @if(($tax_rate ?? 0) > 0)({{ number_format($tax_rate, 2) }}%)@endif</td>
            <td>{{ number_format($tax_amount, 2) }} {{ $currency }}</td>
        </tr>
        @endif
        <tr class="totals-grand">
            <td class="totals-label" style="color:{{ $exportBrand }};">الإجمالي</td>
            <td>{{ number_format($total, 2) }} {{ $currency }}</td>
        </tr>
        @if(!empty($credit_notes) || ($paid ?? 0) > 0)
        @foreach($credit_notes as $note)
        <tr>
            <td class="totals-label">إشعار ائتمان {{ $note['number'] }}</td>
            <td>- {{ number_format($note['amount'], 2) }} {{ $currency }}</td>
        </tr>
        @endforeach
        @if($paid > 0)
        <tr>
            <td class="totals-label">المدفوع</td>
            <td>- {{ number_format($paid, 2) }} {{ $currency }}</td>
        </tr>
        @endif
        <tr class="totals-grand">
            <td class="totals-label" style="color:{{ $exportBrand }};">المبلغ المطلوب سداده</td>
            <td>{{ number_format($amount_due, 2) }} {{ $currency }}</td>
        </tr>
        @endif
    </table>

    @if(!empty($notes))
    <div class="notes-block">
        <div class="section-label">ملاحظات</div>
        <div>{{ $notes }}</div>
    </div>
    @endif

    <div class="footer">
        {{ $doc_context_label ?? 'وثيقة للطباعة' }} — <span style="direction:ltr;unicode-bidi:embed;">{{ $generatedAt ?? '' }}</span><br>
        {{ $office_name ?? (function_exists('branding') ? branding()->displayName() : 'Default Company') }}
    </div>
</div>
@if(!empty($autoprint))
<script nonce="{{ csp_nonce() }}">
    window.addEventListener('load', function () {
        setTimeout(function () { window.print(); }, 200);
    });
</script>
@endif
</body>
</html>
