@php
    $exportBrand = (function_exists('branding') ? branding()->primaryColor() : '#475569');
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>إشعار ائتمان {{ $credit_note_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; margin: 0; padding: 24px 16px 48px; background: #f3f5f9; color: #1a1a1a; direction: rtl; }
        .sheet { max-width: 920px; margin: 0 auto; background: #fff; padding: 28px 32px; border-radius: 16px; box-shadow: 0 8px 32px rgba(17,24,39,0.08); }
        .header { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; border-bottom: 3px solid {{ $exportBrand }}; padding: 16px 18px; border-radius: 14px; border: 1px solid #e8ecf2; margin-bottom: 16px; }
        .logo { max-height: 56px; max-width: 180px; margin-bottom: 8px; }
        .office { font-size: 16px; font-weight: 700; color: {{ $exportBrand }}; }
        .title { text-align: left; }
        .title h1 { margin: 0 0 6px; font-size: 24px; }
        .sub { color: #666; font-size: 13px; }
        .kpis { display: grid; grid-template-columns: 1fr; gap: 12px; margin-bottom: 16px; }
        .kpi { color: #fff; border-radius: 12px; padding: 14px 16px; }
        .kpi-label { font-size: 12px; opacity: .85; margin-bottom: 4px; }
        .kpi-value { font-size: 18px; font-weight: 800; }
        .k1 { background: linear-gradient(135deg, {{ function_exists('branding') ? branding()->primaryColor() : '#475569' }} 0%, {{ function_exists('branding') ? branding()->secondaryColor() : '#334155' }} 100%); }
        .k2 { background: linear-gradient(135deg, #10b981 0%, #047857 100%); }
        .k3 { background: linear-gradient(135deg, {{ function_exists('branding') ? branding()->accentColor() : '#64748b' }} 0%, {{ function_exists('branding') ? branding()->primaryColor() : '#475569' }} 100%); }
        .k4 { background: linear-gradient(135deg, #f43f5e 0%, #e11d48 100%); }
        .grid { display: grid; grid-template-columns: 1fr; gap: 12px; margin-bottom: 16px; }
        .card { border: 1px solid #e8ecf2; border-radius: 12px; padding: 14px 16px; background: #fff; }
        .label { font-size: 12px; font-weight: 700; color: {{ $exportBrand }}; border-bottom: 1px solid #e8ecf2; padding-bottom: 6px; margin-bottom: 10px; }
        .line { margin-bottom: 6px; }
        .footer { margin-top: 26px; border-top: 1px solid #e0dcd0; padding-top: 14px; text-align: center; color: #888; font-size: 12px; }
        @media (min-width: 640px) { .kpis { grid-template-columns: repeat(2,1fr); } .grid { grid-template-columns: 1fr 1fr; } }
        @media print { body { background: #fff; padding: 0; } .sheet { box-shadow: none; border-radius: 0; max-width: none; padding: 16px; } }
    </style>
</head>
<body>
<div class="sheet">
    <div class="header">
        <div>
            @if(!empty($logo_data_uri))
                <img src="{{ $logo_data_uri }}" alt="" class="logo">
            @endif
            <div class="office">{{ $office_name }}</div>
        </div>
        <div class="title">
            <h1>إشعار ائتمان</h1>
            <div class="sub">{{ $credit_note_number }}</div>
            <div class="sub">تاريخ التصدير: <span style="direction:ltr;unicode-bidi:embed;">{{ $export_date }}</span></div>
        </div>
    </div>
    <div class="kpis">
        <div class="kpi k1"><div class="kpi-label">مبلغ الإشعار</div><div class="kpi-value">{{ number_format($amount,2) }} {{ $currency }}</div></div>
        <div class="kpi k2"><div class="kpi-label">الحالة</div><div class="kpi-value">{{ $status_label }}</div></div>
        <div class="kpi k3"><div class="kpi-label">تاريخ الإصدار</div><div class="kpi-value">{{ $issue_date ?? '—' }}</div></div>
        <div class="kpi k4"><div class="kpi-label">الفاتورة المرتبطة</div><div class="kpi-value">{{ $invoice_number ?? '—' }}</div></div>
    </div>
    <div class="grid">
        <div class="card">
            <div class="label">بيانات العميل</div>
            <div class="line"><strong>{{ $client_name }}</strong></div>
            @if(!empty($client_email))<div class="line">{{ $client_email }}</div>@endif
        </div>
        <div class="card">
            <div class="label">بيانات إضافية</div>
            <div class="line">إجمالي الفاتورة: {{ number_format($invoice_total ?? 0,2) }} {{ $invoice_currency ?? $currency }}</div>
            <div class="line">التاريخ: {{ $issue_date ?? '—' }}</div>
        </div>
    </div>
    @if(!empty($reason))
        <div class="card"><div class="label">سبب الإشعار</div><div>{{ $reason }}</div></div>
    @endif
    @if(!empty($description))
        <div class="card" style="margin-top:12px;"><div class="label">الوصف</div><div>{{ $description }}</div></div>
    @endif
    <div class="footer">
        {{ $doc_context_label ?? 'وثيقة للطباعة' }} — <span style="direction:ltr;unicode-bidi:embed;">{{ $generatedAt ?? '' }}</span><br>
        {{ $office_name }}
    </div>
</div>
@if(!empty($autoprint))
<script nonce="{{ csp_nonce() }}">
window.addEventListener('load', function () { setTimeout(function(){ window.print() }, 200) })
</script>
@endif
</body>
</html>
