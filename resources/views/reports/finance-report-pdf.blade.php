@php
    // DomPDF يعكس ترتيب السطور لو لفّ النص العربي بنفسه، فنقسمه قبل التشكيل (العرض بالبايت).
    $wrapArabic = fn (?string $text, int $bytes): string => nl2br(e(wordwrap((string) $text, $bytes)));
    $exportBrand = (function_exists('branding') ? branding()->primaryColor() : '#475569');
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $reportTitle ?? 'تقرير مالي' }}</title>
    <style nonce="{{ csp_nonce() }}">
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssForDompdf() !!}
        :root { --brand: {{ $exportBrand }}; --brand-soft: #e8f0fe; }
        body { font-family: 'Amiri', 'DejaVu Sans', Arial, sans-serif; font-size: 12px; color: #1e293b; padding: 12px 18px 22px; direction: rtl; unicode-bidi: normal; text-align: right; background: #fff; line-height: 1.5; }
        h1 { font-size: 18px; color: var(--brand); margin: 0 0 6px 0; text-align: right; font-weight: 700; }
        .period { font-size: 11px; color: #64748b; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; direction: rtl; border: 1px solid #e2e8f0; border-radius: 6px; overflow: hidden; }
        th, td { padding: 8px 11px; text-align: right; border-bottom: 1px solid #e2e8f0; unicode-bidi: isolate; vertical-align: top; }
        th { background: linear-gradient(180deg, #f1f5f9 0%, #e8eef4 100%); font-weight: 700; color: #0f172a; font-size: 11px; }
        tbody tr:nth-child(even) td { background: #f8fafc; }
        .section-title { font-size: 13px; font-weight: 700; color: var(--brand); margin: 18px 0 8px 0; padding: 6px 10px; background: var(--brand-soft); border-inline-start: 3px solid var(--brand); }
        .total-row { font-weight: 700; border-top: 2px solid var(--brand); background: #f8fafc; }
        .positive { color: #047857; }
        .negative { color: #b91c1c; }
        .dense th, .dense td { padding: 6px 5px; font-size: 9.5px; white-space: nowrap; }
        .final-section { border-top: 3px solid var(--brand); margin-top: 18px; padding-top: 14px; }
        /* كشف حساب عميل — تخطيط واضح لـ DomPDF + RTL (بدون flex المعقّد) */
        .cs-pdf { direction: rtl; text-align: right; unicode-bidi: embed; }
        .cs-pdf h1.cs-pdf-title { font-size: 20px; margin: 0 0 8px 0; color: var(--brand); font-weight: 700; letter-spacing: 0; }
        .cs-pdf .cs-pdf-period { font-size: 12px; color: #64748b; margin: 0 0 14px 0; }
        .cs-pdf-client { border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; margin-bottom: 16px; background: #fafbfc; }
        .cs-pdf-client .name { font-size: 14px; font-weight: 700; color: #0f172a; margin: 0 0 4px 0; }
        .cs-pdf-client .meta { font-size: 11px; color: #475569; margin: 2px 0; }
        .cs-pdf-opening { display: table; width: 100%; border-collapse: collapse; margin-bottom: 14px; border: 1px solid #cbd5e1; border-radius: 8px; overflow: hidden; }
        .cs-pdf-opening tr { background: linear-gradient(180deg, #f1f5f9 0%, #e8eef4 100%); }
        .cs-pdf-opening td { padding: 10px 12px; font-weight: 700; font-size: 12px; }
        .cs-pdf-opening td.num { text-align: left; direction: ltr; unicode-bidi: embed; font-variant-numeric: tabular-nums; }
        .cs-pdf table.cs-pdf-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; direction: rtl; border: 1px solid #e2e8f0; }
        .cs-pdf table.cs-pdf-table th, .cs-pdf table.cs-pdf-table td { padding: 7px 9px; text-align: right; border-bottom: 1px solid #e2e8f0; font-size: 10.5px; vertical-align: top; }
        .cs-pdf table.cs-pdf-table th { background: linear-gradient(180deg, rgba(93,135,255,0.12) 0%, rgba(93,135,255,0.06) 100%); color: #0f172a; font-weight: 700; }
        .cs-pdf table.cs-pdf-table td.cs-amt { text-align: left; direction: ltr; unicode-bidi: embed; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .cs-pdf-totals { width: 100%; border-collapse: collapse; margin-top: 8px; margin-bottom: 10px; }
        .cs-pdf-totals td { padding: 8px 10px; font-weight: 700; font-size: 11px; border: 1px solid #e2e8f0; background: #f8fafc; }
        .cs-pdf-totals td.num { text-align: left; direction: ltr; unicode-bidi: embed; font-variant-numeric: tabular-nums; }
        .cs-pdf-final { margin-top: 12px; padding: 14px 16px; border-radius: 10px; background: var(--brand-soft); border: 1px solid #e2e8f0; border-inline-start: 4px solid var(--brand); font-size: 14px; font-weight: 700; text-align: right; }
        .cs-pdf-final .num { direction: ltr; unicode-bidi: embed; display: inline-block; margin-inline-start: 6px; }
    </style>
</head>
<body>

    @include('exports.partials.report-branding', [
        'generatedAt' => $generatedAt ?? now()->format('Y-m-d H:i'),
        'companyName' => $office_name ?? (function_exists('branding') ? branding()->displayName() : config('export.company_name', 'Default Company')),
        'companyTagline' => config('export.company_tagline'),
        'primaryColor' => $exportBrand,
        'logoDataUri' => $logo_data_uri ?? null,
    ])

    @if($reportType === 'client-statement' && isset($data))
    <div class="cs-pdf">
        <h1 class="cs-pdf-title">كشف حساب العميل</h1>
        <p class="cs-pdf-period">من {{ $data['start_date'] }} إلى {{ $data['end_date'] }}</p>

        <div class="cs-pdf-client">
            <p class="name">{{ $data['client']['name'] ?? '' }}@if(!empty($data['client']['company'])) <span style="color:#64748b;font-weight:600;">— {{ $data['client']['company'] }}</span>@endif</p>
            @if(!empty($data['client']['email']))<p class="meta">{{ $data['client']['email'] }}</p>@endif
            @if(!empty($data['client']['phone']))<p class="meta">{{ $data['client']['phone'] }}</p>@endif
        </div>

        <table class="cs-pdf-opening">
            <tr>
                <td>الرصيد الافتتاحي</td>
                <td class="num">{{ number_format((float) ($data['opening_balance'] ?? 0), 2) }}&nbsp;ج.م</td>
            </tr>
        </table>

        <p class="section-title" style="margin-top:4px;">حركات الفترة</p>
        <table class="cs-pdf-table">
            <thead>
                <tr>
                    <th>التاريخ</th>
                    <th>النوع</th>
                    <th>المرجع</th>
                    <th>البيان</th>
                    <th>مدين</th>
                    <th>دائن</th>
                    <th>الرصيد</th>
                </tr>
            </thead>
            <tbody>
                @foreach($data['transactions'] ?? [] as $row)
                @php
                    $t = $row['type'] ?? '';
                    $typeAr = match ($t) {
                        'invoice' => 'فاتورة',
                        'payment' => 'مدفوعة',
                        'service' => 'رسوم خدمة',
                        'credit_note' => 'إشعار ائتمان',
                        default => is_string($t) ? $t : '',
                    };
                @endphp
                <tr>
                    <td style="white-space:nowrap;">{{ $row['date'] }}</td>
                    <td>{{ $typeAr }}</td>
                    <td>{{ $row['reference'] ?? '' }}</td>
                    <td>{{ $row['description'] ?? '' }}</td>
                    <td class="cs-amt">{{ ($row['debit'] ?? 0) > 0 ? number_format((float) $row['debit'], 2) : '—' }}</td>
                    <td class="cs-amt">{{ ($row['credit'] ?? 0) > 0 ? number_format((float) $row['credit'], 2) : '—' }}</td>
                    <td class="cs-amt">{{ number_format((float) ($row['balance'] ?? 0), 2) }}&nbsp;ج.م</td>
                </tr>
                @endforeach
            </tbody>
        </table>

        <table class="cs-pdf-totals">
            <tr>
                <td>إجمالي المدين</td>
                <td class="num" style="width:28%;">{{ number_format((float) ($data['total_debit'] ?? 0), 2) }}&nbsp;ج.م</td>
            </tr>
            <tr>
                <td>إجمالي الدائن</td>
                <td class="num">{{ number_format((float) ($data['total_credit'] ?? 0), 2) }}&nbsp;ج.م</td>
            </tr>
        </table>
        <div class="cs-pdf-final">
            الرصيد النهائي
            <span class="num">{{ number_format((float) ($data['closing_balance'] ?? 0), 2) }}&nbsp;ج.م</span>
        </div>
    </div>
@elseif($reportType === 'trial-balance' && isset($data))
    <h1>@arabic('ميزان المراجعة')</h1>
    @if(!empty($data['start_date'] ?? $data['period']?->start_date))
    <p class="period">@arabic('من') {{ $data['start_date'] ?? $data['period']->start_date->toDateString() }} @arabic('إلى') {{ $data['end_date'] ?? $data['period']->end_date->toDateString() }}</p>
    @endif
    <table>
        <thead>
            <tr>
                <th>@arabic('الكود')</th>
                <th>@arabic('الحساب')</th>
                <th>@arabic('الرصيد الافتتاحي')</th>
                <th>@arabic('مدين')</th>
                <th>@arabic('دائن')</th>
                <th>@arabic('الرصيد')</th>
            </tr>
        </thead>
        <tbody>
            @foreach($data['accounts'] ?? [] as $row)
            <tr>
                <td>{{ $row['account_code'] ?? '' }}</td>
                <td>{!! $wrapArabic($row['account_name'] ?? '', 40) !!}</td>
                <td>{{ number_format($row['opening_balance'] ?? 0, 2) }}</td>
                <td>{{ number_format($row['debit_balance'] ?? 0, 2) }}</td>
                <td>{{ number_format($row['credit_balance'] ?? 0, 2) }}</td>
                <td>{{ number_format($row['net_balance'] ?? 0, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    <table>
        <tr class="total-row"><td>@arabic('إجمالي المدين')</td><td>{{ number_format($data['total_debit'] ?? 0, 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('إجمالي الدائن')</td><td>{{ number_format($data['total_credit'] ?? 0, 2) }} ج.م</td></tr>
    </table>
    <p class="period">{{ ($data['is_balanced'] ?? false) ? 'الميزان متوازن' : 'الميزان غير متوازن' }}</p>
@elseif($reportType === 'income-statement' && isset($data))
    <h1>@arabic('قائمة الدخل')</h1>
    <p class="period">@arabic('من') {{ $data['start_date'] }} @arabic('إلى') {{ $data['end_date'] }}</p>
    @foreach([['الإيرادات', 'إجمالي الإيرادات', $data['revenue']], ['المصروفات', 'إجمالي المصروفات', $data['expenses']]] as [$title, $totalLabel, $section])
    <p class="section-title">{{ $title }}</p>
    <table>
        @foreach($section['items'] as $row)
        <tr><td>{!! $wrapArabic($row['account_name'], 80) !!}</td><td>{{ number_format($row['amount'], 2) }} ج.م</td></tr>
        @endforeach
        <tr class="total-row"><td>{{ $totalLabel }}</td><td>{{ number_format($section['total'], 2) }} ج.م</td></tr>
    </table>
    @endforeach
    <div class="final-section">
        <table>
            <tr class="total-row"><td>@arabic('صافي الدخل')</td><td class="{{ $data['net_income'] >= 0 ? 'positive' : 'negative' }}">{{ number_format($data['net_income'], 2) }} ج.م</td></tr>
        </table>
    </div>
@elseif($reportType === 'balance-sheet' && isset($data))
    <h1>@arabic('الميزانية العمومية')</h1>
    <p class="period">@arabic('في') {{ $data['date'] }}</p>
    @foreach([
        ['الأصول المتداولة', $data['assets']['current'], null, null],
        ['الأصول الثابتة', $data['assets']['fixed'], 'إجمالي الأصول', $data['assets']['total']],
        ['الخصوم', $data['liabilities']['current'], 'إجمالي الخصوم', $data['liabilities']['total']],
        ['حقوق الملكية', [...$data['equity']['accounts'], ['account_name' => 'الأرباح المحتجزة', 'net_balance' => $data['equity']['retained_earnings']]], 'إجمالي حقوق الملكية', $data['equity']['total']],
    ] as [$title, $rows, $totalLabel, $total])
    <p class="section-title">{{ $title }}</p>
    <table>
        @foreach($rows as $row)
        <tr><td>{!! $wrapArabic($row['account_name'], 80) !!}</td><td>{{ number_format($row['net_balance'], 2) }} ج.م</td></tr>
        @endforeach
        @if($totalLabel)
        <tr class="total-row"><td>{{ $totalLabel }}</td><td>{{ number_format($total, 2) }} ج.م</td></tr>
        @endif
    </table>
    @endforeach
    <div class="final-section">
        <table>
            <tr class="total-row"><td>@arabic('إجمالي الخصوم وحقوق الملكية')</td><td>{{ number_format($data['total_liabilities_equity'], 2) }} ج.م</td></tr>
        </table>
        <p class="period">{{ $data['is_balanced'] ? 'الميزانية متوازنة' : 'الميزانية غير متوازنة' }}</p>
    </div>
@elseif($reportType === 'cash-flow' && isset($data))
    <h1>@arabic('قائمة التدفقات النقدية')</h1>
    <p class="period">@arabic('من') {{ $data['start_date'] }} @arabic('إلى') {{ $data['end_date'] }}</p>

    <table>
        <tr><td>@arabic('الرصيد الافتتاحي')</td><td>{{ number_format($data['opening_balance'] ?? 0, 2) }} ج.م</td></tr>
    </table>

    <p class="section-title">@arabic('أنشطة التشغيل')</p>
    <table>
        <tr><td>@arabic('صافي الدخل')</td><td>{{ number_format($data['operating_activities']['net_income'] ?? 0, 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('صافي التدفقات التشغيلية')</td><td class="{{ ($data['operating_activities']['net'] ?? 0) >= 0 ? 'positive' : 'negative' }}">{{ number_format($data['operating_activities']['net'] ?? 0, 2) }} ج.م</td></tr>
    </table>

    <p class="section-title">@arabic('أنشطة الاستثمار')</p>
    <table>
        <tr><td>@arabic('المشتريات')</td><td class="negative">{{ number_format(-($data['investing_activities']['purchases'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>@arabic('المبيعات')</td><td class="positive">{{ number_format($data['investing_activities']['sales'] ?? 0, 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('صافي التدفقات الاستثمارية')</td><td class="{{ ($data['investing_activities']['net'] ?? 0) >= 0 ? 'positive' : 'negative' }}">{{ number_format($data['investing_activities']['net'] ?? 0, 2) }} ج.م</td></tr>
    </table>

    <p class="section-title">@arabic('أنشطة التمويل')</p>
    <table>
        <tr><td>@arabic('القروض')</td><td class="positive">{{ number_format($data['financing_activities']['loans'] ?? 0, 2) }} ج.م</td></tr>
        <tr><td>@arabic('السداد')</td><td class="negative">{{ number_format(-($data['financing_activities']['repayments'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>@arabic('حقوق الملكية')</td><td>{{ number_format($data['financing_activities']['equity'] ?? 0, 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('صافي التدفقات التمويلية')</td><td class="{{ ($data['financing_activities']['net'] ?? 0) >= 0 ? 'positive' : 'negative' }}">{{ number_format($data['financing_activities']['net'] ?? 0, 2) }} ج.م</td></tr>
    </table>

    <div class="final-section">
        <table>
            @if(($data['other_activities']['net'] ?? 0) != 0)
            <tr><td>@arabic('صافي الأنشطة الأخرى')</td><td>{{ number_format($data['other_activities']['net'], 2) }} ج.م</td></tr>
            @endif
            <tr><td>@arabic('صافي التغير في النقدية')</td><td class="{{ ($data['net_change'] ?? 0) >= 0 ? 'positive' : 'negative' }}">{{ number_format($data['net_change'] ?? 0, 2) }} ج.م</td></tr>
        </table>
        <table>
            <tr class="total-row"><td>@arabic('الرصيد النهائي')</td><td>{{ number_format($data['closing_balance'] ?? 0, 2) }} ج.م</td></tr>
        </table>
    </div>
@elseif($reportType === 'general-ledger' && isset($data) && isset($data['account']))
    <h1>@arabic('دفتر الأستاذ العام')</h1>
    <p class="period">@arabic('الحساب'): {{ $data['account']['account_code'] ?? '' }} - {{ $data['account']['account_name'] ?? '' }}</p>
    @if(!empty($data['analysis_label']))
    <p class="period">@arabic('التحليل'): @arabic($data['analysis_label'])</p>
    @endif
    <p class="period">@arabic('من') {{ $data['start_date'] ?? '' }} @arabic('إلى') {{ $data['end_date'] ?? '' }}</p>

    <table>
        <tr><td>@arabic('الرصيد الافتتاحي')</td><td>{{ number_format($data['opening_balance'] ?? 0, 2) }} ج.م</td></tr>
    </table>

    <p class="section-title">@arabic('الحركات')</p>
    <table>
        <thead>
            <tr>
                <th>@arabic('التاريخ')</th>
                <th>@arabic('رقم القيد')</th>
                <th>@arabic('البيان')</th>
                <th>@arabic('مدين')</th>
                <th>@arabic('دائن')</th>
                <th>@arabic('الرصيد')</th>
            </tr>
        </thead>
        <tbody>
            @foreach($data['entries'] ?? [] as $row)
            <tr>
                <td>{{ $row['date'] ?? '' }}</td>
                <td>{{ $row['entry_number'] ?? '' }}</td>
                <td>{!! $wrapArabic($row['description'] ?? '', 40) !!}</td>
                <td>{{ isset($row['debit']) && $row['debit'] > 0 ? number_format($row['debit'], 2) : '—' }}</td>
                <td>{{ isset($row['credit']) && $row['credit'] > 0 ? number_format($row['credit'], 2) : '—' }}</td>
                <td>{{ number_format($row['balance'] ?? 0, 2) }} ج.م</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <table>
        <tr class="total-row"><td>@arabic('إجمالي المدين')</td><td>{{ number_format($data['total_debit'] ?? 0, 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('إجمالي الدائن')</td><td>{{ number_format($data['total_credit'] ?? 0, 2) }} ج.م</td></tr>
    </table>
    <div class="final-section">
        <table>
            <tr class="total-row"><td>@arabic('الرصيد الختامي')</td><td>{{ number_format($data['closing_balance'] ?? 0, 2) }} ج.م</td></tr>
        </table>
    </div>
@elseif($reportType === 'expense-report' && isset($data))
    <h1>@arabic('تقرير المصروفات')</h1>
    <p class="period">@arabic('من') {{ $data['start_date'] ?? '' }} @arabic('إلى') {{ $data['end_date'] ?? '' }}</p>
    <table>
        <tr><td>@arabic('إجمالي المصروفات')</td><td>{{ number_format($data['total_expenses'] ?? 0, 2) }} ج.م</td></tr>
        <tr><td>@arabic('عدد السجلات')</td><td>{{ $data['total_count'] ?? 0 }}</td></tr>
    </table>
    @if(!empty($data['by_category']))
    <p class="section-title">@arabic('حسب الفئة')</p>
    <table>
        <thead><tr><th>@arabic('الفئة')</th><th>@arabic('العدد')</th><th>@arabic('المبلغ')</th></tr></thead>
        <tbody>
            @foreach($data['by_category'] as $row)
            <tr><td>{{ $row['category'] ?? '' }}</td><td>{{ $row['count'] ?? 0 }}</td><td>{{ number_format($row['total'] ?? 0, 2) }} ج.م</td></tr>
            @endforeach
        </tbody>
    </table>
    @endif
    @if(!empty($data['by_payment_method']) && count($data['by_payment_method']))
    <p class="section-title">@arabic('حسب طريقة الدفع')</p>
    <table>
        <thead><tr><th>@arabic('طريقة الدفع')</th><th>@arabic('العدد')</th><th>@arabic('المبلغ')</th></tr></thead>
        <tbody>
            @foreach($data['by_payment_method'] as $row)
            <tr><td>@arabic($row['label'])</td><td>{{ $row['count'] }}</td><td>{{ number_format($row['total'], 2) }} ج.م</td></tr>
            @endforeach
        </tbody>
    </table>
    @endif
    @if(!empty($data['by_project']))
    <p class="section-title">@arabic('حسب المشروع')</p>
    <table>
        <thead><tr><th>@arabic('المشروع')</th><th>@arabic('العدد')</th><th>@arabic('المبلغ')</th></tr></thead>
        <tbody>
            @foreach($data['by_project'] as $row)
            <tr><td>{{ $row['project_name'] ?? '' }}</td><td>{{ $row['count'] ?? 0 }}</td><td>{{ number_format($row['total'] ?? 0, 2) }} ج.م</td></tr>
            @endforeach
        </tbody>
    </table>
    @endif
    @if(!empty($data['by_department']))
    <p class="section-title">@arabic('حسب القسم')</p>
    <table>
        <thead><tr><th>@arabic('القسم')</th><th>@arabic('العدد')</th><th>@arabic('المبلغ')</th></tr></thead>
        <tbody>
            @foreach($data['by_department'] as $row)
            <tr><td>{{ $row['department_name'] ?? '' }}</td><td>{{ $row['count'] ?? 0 }}</td><td>{{ number_format($row['total'] ?? 0, 2) }} ج.م</td></tr>
            @endforeach
        </tbody>
    </table>
    @endif
@elseif($reportType === 'project-profitability' && isset($data))
    <h1>@arabic('ربحية المشاريع')</h1>
    <p class="period">@arabic('من') {{ $data['start_date'] ?? '' }} @arabic('إلى') {{ $data['end_date'] ?? '' }}</p>
    @if(!empty($data['methodology']))
    <p class="note" style="font-size:9px;color:#64748b;margin-bottom:10px;">{!! $wrapArabic($data['methodology'], 200) !!}</p>
    @endif
    <table>
        <tr><td>@arabic('إجمالي التحصيل من العملاء (شامل الضريبة)')</td><td>{{ number_format($data['total_client_invoiced'] ?? ($data['total_revenue'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>@arabic('منها ضريبة ورسوم على الفواتير')</td><td>{{ number_format($data['total_tax_and_fees'] ?? 0, 2) }} ج.م</td></tr>
        <tr><td>@arabic('صافي الإيراد التشغيلي')</td><td>{{ number_format($data['total_net_revenue'] ?? ($data['total_revenue'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>@arabic('إجمالي مصاريف المشاريع')</td><td>{{ number_format($data['total_expenses'] ?? ($data['total_costs'] ?? 0), 2) }} ج.م</td></tr>
        <tr><td>@arabic('منها مصروفات العهد')</td><td>{{ number_format($data['total_custody_expenses'] ?? 0, 2) }} ج.م</td></tr>
        <tr><td>@arabic('منها المرتبات')</td><td>{{ number_format($data['total_salaries'] ?? 0, 2) }} ج.م</td></tr>
        <tr><td>@arabic('منها مواد وتكاليف أخرى')</td><td>{{ number_format($data['total_other_costs'] ?? 0, 2) }} ج.م</td></tr>
        <tr><td>@arabic('إجمالي الخصومات (مصاريف + رسوم/ضريبة)')</td><td>{{ number_format($data['total_deductions'] ?? (($data['total_expenses'] ?? 0) + ($data['total_tax_and_fees'] ?? 0)), 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('صافي الربحية')</td><td class="{{ ($data['total_profit'] ?? 0) >= 0 ? 'positive' : 'negative' }}">{{ number_format($data['total_profit'] ?? 0, 2) }} ج.م</td></tr>
    </table>
    <p class="section-title">@arabic('تفصيل المشاريع')</p>
    <table class="dense">
        <thead>
            <tr>
                <th>@arabic('المشروع')</th>
                <th>@arabic('العميل')</th>
                <th>{!! $wrapArabic('إجمالي التحصيل', 12) !!}</th>
                <th>@arabic('مصاريف')</th>
                <th>@arabic('رسوم/ضريبة')</th>
                <th>@arabic('مصاريف+رسوم')</th>
                <th>{!! $wrapArabic('صافي إيراد', 12) !!}</th>
                <th>@arabic('ربحية')</th>
                <th>{!! $wrapArabic('الهامش %', 12) !!}</th>
                <th>@arabic('الموازنة')</th>
                <th>{!! $wrapArabic('فعلي الموازنة', 12) !!}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($data['projects'] ?? [] as $row)
            <tr>
                <td>{!! $wrapArabic($row['project_name'] ?? '', 12) !!}</td>
                <td>{!! $wrapArabic($row['client_name'] ?? '—', 12) !!}</td>
                <td>{{ number_format($row['client_total'] ?? ($row['revenue'] ?? 0), 2) }}</td>
                <td>{{ number_format($row['expenses'] ?? ($row['costs'] ?? 0), 2) }}</td>
                <td>{{ number_format($row['tax_and_fees'] ?? 0, 2) }}</td>
                <td>{{ number_format($row['deductions'] ?? (($row['expenses'] ?? ($row['costs'] ?? 0)) + ($row['tax_and_fees'] ?? 0)), 2) }}</td>
                <td>{{ number_format($row['net_revenue'] ?? ($row['revenue'] ?? 0), 2) }}</td>
                <td class="{{ ($row['profit'] ?? 0) >= 0 ? 'positive' : 'negative' }}">{{ number_format($row['profit'] ?? 0, 2) }}</td>
                <td>{{ number_format($row['margin'] ?? 0, 2) }}%</td>
                <td>{{ isset($row['budget_amount']) ? number_format($row['budget_amount'], 2) : '—' }}</td>
                <td>{{ isset($row['budget_actual']) ? number_format($row['budget_actual'], 2) : '—' }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
@elseif($reportType === 'accounts-receivable' && isset($data))
    <h1>@arabic('الذمم المدينة')</h1>
    <p class="period">@arabic('تاريخ') {{ $data['date'] ?? '' }}</p>
    <table>
        <thead>
            <tr>
                <th>@arabic('رقم الفاتورة')</th>
                <th>@arabic('العميل')</th>
                <th>@arabic('تاريخ الاستحقاق')</th>
                <th>@arabic('المبلغ')</th>
                <th>@arabic('المدفوع')</th>
                <th>@arabic('المتبقي')</th>
                <th>@arabic('التصنيف')</th>
            </tr>
        </thead>
        <tbody>
            @foreach($data['invoices'] ?? [] as $row)
            <tr>
                <td>{{ $row['invoice_number'] ?? '' }}</td>
                <td>{{ $row['client_name'] ?? '' }}</td>
                <td>{{ $row['due_date'] ?? '' }}</td>
                <td>{{ number_format($row['total'] ?? 0, 2) }}</td>
                <td>{{ number_format($row['paid'] ?? 0, 2) }}</td>
                <td>{{ number_format($row['remaining'] ?? 0, 2) }}</td>
                <td>@php echo $row['age_category'] === 'not_due' ? '-' : ($row['age_category'] === 'current' ? '0-30' : ($row['age_category'] === '31_60' ? '31-60' : ($row['age_category'] === '61_90' ? '61-90' : '90+'))); @endphp</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    <table>
        <tr class="total-row"><td>@arabic('لم يحل موعده')</td><td>{{ number_format($data['totals']['not_due'] ?? 0, 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('0-30 يوم')</td><td>{{ number_format($data['totals']['current'] ?? 0, 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('31-60 يوم')</td><td>{{ number_format($data['totals']['31_60'] ?? 0, 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('61-90 يوم')</td><td>{{ number_format($data['totals']['61_90'] ?? 0, 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('أكثر من 90 يوم')</td><td>{{ number_format($data['totals']['over_90'] ?? 0, 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('الإجمالي')</td><td>{{ number_format($data['grand_total'] ?? 0, 2) }} ج.م</td></tr>
    </table>
@elseif($reportType === 'accounts-payable' && isset($data))
    <h1>@arabic('الذمم الدائنة')</h1>
    <p class="period">@arabic('تاريخ') {{ $data['date'] ?? '' }}</p>
    <table>
        <thead>
            <tr>
                <th>@arabic('رقم الفاتورة')</th>
                <th>@arabic('المورد')</th>
                <th>@arabic('تاريخ الاستحقاق')</th>
                <th>@arabic('المبلغ')</th>
                <th>@arabic('المدفوع')</th>
                <th>@arabic('المتبقي')</th>
                <th>@arabic('التصنيف')</th>
            </tr>
        </thead>
        <tbody>
            @foreach($data['invoices'] ?? [] as $row)
            <tr>
                <td>{{ $row['invoice_number'] ?? '' }}</td>
                <td>{{ $row['vendor_name'] ?? '' }}</td>
                <td>{{ $row['due_date'] ?? '' }}</td>
                <td>{{ number_format($row['total'] ?? 0, 2) }}</td>
                <td>{{ number_format($row['paid'] ?? 0, 2) }}</td>
                <td>{{ number_format($row['remaining'] ?? 0, 2) }}</td>
                <td>@php echo $row['age_category'] === 'current' ? '0-30' : ($row['age_category'] === '31_60' ? '31-60' : ($row['age_category'] === '61_90' ? '61-90' : '90+')); @endphp</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    <table>
        <tr class="total-row"><td>@arabic('0-30 يوم')</td><td>{{ number_format($data['totals']['current'] ?? 0, 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('31-60 يوم')</td><td>{{ number_format($data['totals']['31_60'] ?? 0, 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('61-90 يوم')</td><td>{{ number_format($data['totals']['61_90'] ?? 0, 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('أكثر من 90 يوم')</td><td>{{ number_format($data['totals']['over_90'] ?? 0, 2) }} ج.م</td></tr>
        <tr class="total-row"><td>@arabic('الإجمالي')</td><td>{{ number_format($data['grand_total'] ?? 0, 2) }} ج.م</td></tr>
    </table>
@else
    <h1>{{ $reportTitle ?? 'تقرير مالي' }}</h1>
    <p>@arabic('لا توجد بيانات لهذا النوع من التقرير.')</p>
@endif

</body>
</html>
