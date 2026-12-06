@php
    $exportBrand = (function_exists('branding') ? branding()->primaryColor() : '#475569');
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير الذكاء المالي - AI CFO</title>
    <style nonce="{{ csp_nonce() }}">
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssForDompdf() !!}
        @page { margin: 22px 24px; }
        body { font-family: 'Amiri', 'DejaVu Sans', Arial, sans-serif; font-size: 12px; color: #1f2937; margin: 0; direction: rtl; unicode-bidi: embed; }
        .header { border-bottom: 2px solid {{ $exportBrand }}; padding-bottom: 10px; margin-bottom: 14px; }
        .header-table { width: 100%; border-collapse: collapse; }
        .header-table td { vertical-align: middle; }
        .logo { width: 68px; height: 68px; object-fit: contain; }
        .office { text-align: right; }
        .office h1 { margin: 0 0 4px; color: {{ $exportBrand }}; font-size: 19px; }
        .office p { margin: 0; color: #4b5563; font-size: 11px; }
        .meta { margin: 8px 0 0; color: #6b7280; font-size: 11px; }
        .section-title { background: #e8f0fe; border-right: 4px solid {{ $exportBrand }}; padding: 6px 10px; font-size: 13px; font-weight: 700; margin: 14px 0 8px; }
        table { width: 100%; border-collapse: collapse; margin: 0 0 12px; direction: rtl; }
        th, td { border: 1px solid #e5e7eb; padding: 7px 9px; text-align: right; unicode-bidi: isolate; }
        th { background: #f8fafc; font-weight: 700; color: #0f172a; }
        .kpi td:first-child { width: 60%; font-weight: 700; background: #fafafa; }
        .money { font-weight: 700; }
        .pos { color: #047857; }
        .neg { color: #b91c1c; }
        .foot { margin-top: 18px; border-top: 1px solid #e5e7eb; padding-top: 8px; color: #6b7280; font-size: 10px; text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <table class="header-table">
            <tr>
                <td style="width: 72px;">
                    @if(!empty($logo_data_uri))
                        <img src="{{ $logo_data_uri }}" alt="Logo" class="logo">
                    @endif
                </td>
                <td class="office">
                    <h1>{{ $office_name ?? branding()->displayName() }}</h1>
                    <p>تقرير الذكاء المالي — AI CFO</p>
                    <p class="meta">تاريخ التوليد: <span style="direction:ltr;unicode-bidi:embed;">{{ $generatedAt ?? $generated_at ?? now()->format('Y-m-d H:i') }}</span></p>
                </td>
            </tr>
        </table>
    </div>

    <div class="section-title">التحليل الفوري</div>
    <table class="kpi">
        <tr><td>إجمالي الإيرادات</td><td class="money">{{ number_format((float)($analysis['total_revenue'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>إجمالي المصروفات</td><td class="money">{{ number_format((float)($analysis['total_expenses'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>صافي الربح/الخسارة</td><td class="money {{ (($analysis['net_profit_loss'] ?? 0) >= 0) ? 'pos' : 'neg' }}">{{ number_format((float)($analysis['net_profit_loss'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>الرصيد النقدي</td><td class="money">{{ number_format((float)($analysis['cash_balance'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>المبالغ المستحقة (فواتير)</td><td class="money">{{ number_format((float)($analysis['outstanding_payments'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>عهدة موظفين — مصروف</td><td class="money">{{ number_format((float)(($analysis['custody_balances'] ?? [])['total_spent'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>عهدة موظفين — متبقي</td><td class="money">{{ number_format((float)(($analysis['custody_balances'] ?? [])['total_remaining'] ?? 0), 2) }} ج.م</td></tr>
    </table>

    <div class="section-title">ملخص الأرباح والخسائر</div>
    <table class="kpi">
        <tr><td>إجمالي الإيرادات (الفترة)</td><td class="money">{{ number_format((float)($profit_loss['total_revenue'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>إجمالي المصروفات (الفترة)</td><td class="money">{{ number_format((float)($profit_loss['total_expenses'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>صافي الدخل</td><td class="money {{ (($profit_loss['net_income'] ?? 0) >= 0) ? 'pos' : 'neg' }}">{{ number_format((float)($profit_loss['net_income'] ?? 0), 2) }} ج.م</td></tr>
    </table>

    <div class="section-title">التوقعات المالية</div>
    <table class="kpi">
        <tr><td>الإيرادات المتوقعة (الشهر القادم)</td><td class="money">{{ number_format((float)($predictions['next_month_expected_revenue'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>المصروفات المتوقعة (الشهر القادم)</td><td class="money">{{ number_format((float)($predictions['next_month_expected_expenses'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>صافي الربح المتوقع</td><td class="money {{ (($predictions['next_month_expected_profit'] ?? 0) >= 0) ? 'pos' : 'neg' }}">{{ number_format((float)($predictions['next_month_expected_profit'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>اتجاه الإيرادات %</td><td>{{ number_format((float)($predictions['revenue_trend_pct'] ?? 0), 1) }}%</td></tr>
        <tr><td>اتجاه المصروفات %</td><td>{{ number_format((float)($predictions['expense_trend_pct'] ?? 0), 1) }}%</td></tr>
    </table>

    <div class="section-title">نتائج المراجعة التلقائية</div>
    @if(!empty($audit['findings']))
        <table>
            <thead>
                <tr>
                    <th style="width:18%">النوع</th>
                    <th style="width:16%">الخطورة</th>
                    <th>البيان</th>
                </tr>
            </thead>
            <tbody>
                @foreach(array_slice($audit['findings'], 0, 25) as $f)
                    <tr>
                        <td>{{ $f['type'] ?? '' }}</td>
                        <td>{{ $f['severity'] ?? '' }}</td>
                        <td>{{ $f['message'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p>إجمالي الحالات الحرجة: <strong>{{ (int)($audit['critical_count'] ?? 0) }}</strong> — التحذيرات: <strong>{{ (int)($audit['warning_count'] ?? 0) }}</strong></p>
    @else
        <p>لا توجد ملاحظات حرجة.</p>
    @endif

    <div class="foot">تم إنشاء هذا التقرير تلقائياً بواسطة نظام {{ $office_name ?? branding()->displayName() }}</div>
</body>
</html>
