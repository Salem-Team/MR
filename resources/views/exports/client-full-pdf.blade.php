@php
    $brand = (function_exists('branding') ? branding()->primaryColor() : '#475569');
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>@arabicDompdf('تقرير العميل — ' . ($client['name'] ?? ''))</title>
    <style nonce="{{ csp_nonce() }}">
        @page { size: A4 landscape; margin: 14mm 12mm; }
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssForDompdf() !!}
        * { box-sizing: border-box; }
        body {
            font-family: 'Amiri', DejaVu Sans, sans-serif;
            direction: rtl;
            unicode-bidi: embed;
            text-align: right;
            color: #0f172a;
            font-size: 10.5px;
            line-height: 1.45;
            margin: 0;
            padding: 0;
            background: #fff;
        }
        .doc-title {
            font-size: 20px;
            font-weight: 700;
            color: {{ $brand }};
            margin: 0 0 4px 0;
            letter-spacing: 0;
            padding-bottom: 8px;
            border-bottom: 2px solid {{ $brand }};
        }
        .doc-meta {
            font-size: 10px;
            color: #64748b;
            margin: 10px 0 16px 0;
            padding: 10px 12px;
            background: #f8fafc;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        .doc-meta div { margin: 3px 0; }
        h2.section-title {
            font-size: 13px;
            font-weight: 700;
            color: #0f172a;
            margin: 14px 0 8px 0;
            padding: 6px 10px;
            background: linear-gradient(90deg, rgba(93,135,255,0.12) 0%, rgba(241,245,249,0.9) 100%);
            border-radius: 6px;
            border-inline-start: 4px solid {{ $brand }};
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 6px 0;
            direction: rtl;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            overflow: hidden;
        }
        table.data-table th,
        table.data-table td {
            border: 1px solid #e2e8f0;
            padding: 6px 8px;
            vertical-align: top;
            text-align: right;
            unicode-bidi: isolate;
        }
        table.data-table thead th {
            background: linear-gradient(180deg, #1e40af 0%, {{ $brand }} 100%);
            color: #fff;
            font-weight: 700;
            font-size: 9.5px;
            border-color: rgba(255,255,255,0.2);
        }
        table.data-table tbody tr:nth-child(even) td { background: #f8fafc; }
        .info-grid { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .info-grid td {
            border: 1px solid #e2e8f0;
            padding: 8px 10px;
            vertical-align: top;
        }
        .info-grid td.label {
            background: #f1f5f9;
            font-weight: 700;
            width: 14%;
            color: #334155;
            font-size: 10px;
        }
        .stats-row { width: 100%; border-collapse: separate; border-spacing: 8px; margin: 8px 0 14px 0; }
        .stats-row td {
            background: linear-gradient(180deg, #fff 0%, #f8fafc 100%);
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 10px 12px;
            text-align: center;
            width: 25%;
            box-shadow: 0 1px 2px rgba(15,23,42,0.04);
        }
        .stats-row .stat-label { font-size: 9px; color: #64748b; margin-bottom: 4px; }
        .stats-row .stat-value { font-size: 18px; font-weight: 700; color: {{ $brand }}; }
        .footer-note {
            margin-top: 18px;
            font-size: 9px;
            color: #94a3b8;
            text-align: center;
            padding-top: 12px;
            border-top: 1px solid #e2e8f0;
        }
    </style>
</head>
<body>
    @include('exports.partials.report-branding', [
        'generatedAt' => $generatedAt ?? now()->format('Y-m-d H:i'),
        'companyName' => $office_name ?? (function_exists('branding') ? branding()->displayName() : config('export.company_name', 'Default Company')),
        'companyTagline' => config('export.company_tagline'),
        'primaryColor' => $brand,
        'logoDataUri' => $logo_data_uri ?? null,
    ])

    <h1 class="doc-title">@arabicDompdf('تقرير العميل — ' . ($client['name'] ?? ''))</h1>
    <div class="doc-meta">
        <div>@arabicDompdf('تاريخ التصدير:') <span style="direction:ltr;unicode-bidi:embed;">{{ $generatedAt ?? now()->format('Y-m-d H:i') }}</span></div>
        @if (!empty($client['company']))
            <div>@arabicDompdf('الشركة:') @arabicDompdf($client['company'])</div>
        @endif
        <div>@arabicDompdf('الحالة:') @arabicDompdf($client['status_label'] ?? ($client['status'] ?? ''))</div>
    </div>

    <h2 class="section-title">@arabicDompdf('بيانات العميل')</h2>
    <table class="info-grid">
        <tr>
            <td class="label">@arabicDompdf('الاسم')</td>
            <td>@arabicDompdf($client['name'] ?? '')</td>
            <td class="label">@arabicDompdf('الشركة')</td>
            <td>@arabicDompdf($client['company'] ?? '')</td>
        </tr>
        <tr>
            <td class="label">@arabicDompdf('البريد الإلكتروني')</td>
            <td>{{ $client['email'] ?? '' }}</td>
            <td class="label">@arabicDompdf('الهاتف')</td>
            <td>{{ $client['phone'] ?? '' }}</td>
        </tr>
        <tr>
            <td class="label">@arabicDompdf('العنوان')</td>
            <td>@arabicDompdf($client['address'] ?? '')</td>
            <td class="label">@arabicDompdf('الموقع الإلكتروني')</td>
            <td>{{ $client['website'] ?? '' }}</td>
        </tr>
        <tr>
            <td class="label">@arabicDompdf('واتساب')</td>
            <td>{{ $client['whatsapp'] ?? '' }}</td>
            <td class="label">@arabicDompdf('فيسبوك')</td>
            <td>{{ $client['facebook'] ?? '' }}</td>
        </tr>
        <tr>
            <td class="label">@arabicDompdf('إنستغرام')</td>
            <td>{{ $client['instagram'] ?? '' }}</td>
            <td></td>
            <td></td>
        </tr>
        <tr>
            <td class="label">@arabicDompdf('الرقم الضريبي')</td>
            <td>{{ $client['tax_number'] ?? '' }}</td>
            <td class="label">@arabicDompdf('نوع النشاط')</td>
            <td>@arabicDompdf($client['activity_type'] ?? '')</td>
        </tr>
        <tr>
            <td class="label">@arabicDompdf('الملاحظات')</td>
            <td colspan="3">@arabicDompdf($client['notes'] ?? '')</td>
        </tr>
    </table>

    <h2 class="section-title">@arabicDompdf('ملخص سريع')</h2>
    <table class="stats-row">
        <tr>
            <td>
                <div class="stat-label">@arabicDompdf('عدد المشاريع')</div>
                <div class="stat-value">{{ $stats['projects_count'] ?? 0 }}</div>
            </td>
            <td>
                <div class="stat-label">@arabicDompdf('عدد المهام')</div>
                <div class="stat-value">{{ $stats['tasks_count'] ?? 0 }}</div>
            </td>
            <td>
                <div class="stat-label">@arabicDompdf('عدد الفواتير')</div>
                <div class="stat-value">{{ $stats['invoices_count'] ?? 0 }}</div>
            </td>
            <td>
                <div class="stat-label">@arabicDompdf('عدد المستندات')</div>
                <div class="stat-value">{{ $stats['documents_count'] ?? 0 }}</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="stat-label">@arabicDompdf('عدد العقود')</div>
                <div class="stat-value">{{ $stats['contracts_count'] ?? 0 }}</div>
            </td>
            <td>
                <div class="stat-label">@arabicDompdf('عدد التذاكر')</div>
                <div class="stat-value">{{ $stats['tickets_count'] ?? 0 }}</div>
            </td>
            <td colspan="2"></td>
        </tr>
    </table>

    <h2 class="section-title">@arabicDompdf('المشاريع')</h2>
    <table class="data-table">
        <thead>
            <tr>
                <th>@arabicDompdf('الكود')</th>
                <th>@arabicDompdf('الاسم')</th>
                <th>@arabicDompdf('الحالة')</th>
                <th>@arabicDompdf('نسبة التقدم')</th>
                <th>@arabicDompdf('مدير المشروع')</th>
                <th>@arabicDompdf('تاريخ البدء')</th>
                <th>@arabicDompdf('تاريخ الانتهاء')</th>
                <th>@arabicDompdf('الميزانية')</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($projects as $p)
                <tr>
                    <td>{{ $p['code'] ?? '' }}</td>
                    <td>@arabicDompdf($p['name'] ?? '')</td>
                    <td>@arabicDompdf($p['status_label'] ?? ($p['status'] ?? ''))</td>
                    <td>{{ $p['progress'] ?? '' }}</td>
                    <td>@arabicDompdf($p['project_manager'] ?? '')</td>
                    <td>{{ $p['start_date'] ?? '' }}</td>
                    <td>{{ $p['end_date'] ?? '' }}</td>
                    <td>{{ $p['budget_total'] ?? '' }} {{ $p['currency'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="8">@arabicDompdf('لا توجد بيانات')</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2 class="section-title">@arabicDompdf('المهام')</h2>
    <table class="data-table">
        <thead>
            <tr>
                <th>@arabicDompdf('الاسم')</th>
                <th>@arabicDompdf('المشروع')</th>
                <th>@arabicDompdf('المسؤول')</th>
                <th>@arabicDompdf('الحالة')</th>
                <th>@arabicDompdf('الأولوية')</th>
                <th>@arabicDompdf('التقدم')</th>
                <th>@arabicDompdf('تاريخ الاستحقاق')</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tasks as $t)
                <tr>
                    <td>@arabicDompdf($t['name'] ?? '')</td>
                    <td>@arabicDompdf($t['project'] ?? '')</td>
                    <td>@arabicDompdf($t['assigned_to'] ?? '')</td>
                    <td>@arabicDompdf($t['status_label'] ?? ($t['status'] ?? ''))</td>
                    <td>{{ $t['priority'] ?? '' }}</td>
                    <td>{{ $t['progress'] ?? '' }}</td>
                    <td>{{ $t['due_date'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="7">@arabicDompdf('لا توجد بيانات')</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2 class="section-title">@arabicDompdf('العقود')</h2>
    <table class="data-table">
        <thead>
            <tr>
                <th>@arabicDompdf('رقم العقد')</th>
                <th>@arabicDompdf('الموضوع')</th>
                <th>@arabicDompdf('القيمة')</th>
                <th>@arabicDompdf('الحالة')</th>
                <th>@arabicDompdf('تاريخ البدء')</th>
                <th>@arabicDompdf('تاريخ الانتهاء')</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($contracts as $c)
                <tr>
                    <td>{{ $c['contract_number'] ?? '' }}</td>
                    <td>@arabicDompdf($c['subject'] ?? '')</td>
                    <td>{{ $c['value'] ?? '' }} {{ $c['currency'] ?? '' }}</td>
                    <td>@arabicDompdf($c['status_label'] ?? ($c['status'] ?? ''))</td>
                    <td>{{ $c['start_date'] ?? '' }}</td>
                    <td>{{ $c['end_date'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="6">@arabicDompdf('لا توجد بيانات')</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2 class="section-title">@arabicDompdf('الفواتير')</h2>
    <table class="data-table">
        <thead>
            <tr>
                <th>@arabicDompdf('رقم الفاتورة')</th>
                <th>@arabicDompdf('الإجمالي')</th>
                <th>@arabicDompdf('الحالة')</th>
                <th>@arabicDompdf('تاريخ الفاتورة')</th>
                <th>@arabicDompdf('تاريخ الاستحقاق')</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($invoices as $inv)
                <tr>
                    <td>{{ $inv['invoice_number'] ?? '' }}</td>
                    <td>{{ $inv['total'] ?? '' }} {{ $inv['currency'] ?? '' }}</td>
                    <td>@arabicDompdf($inv['status_label'] ?? ($inv['status'] ?? ''))</td>
                    <td>{{ $inv['invoice_date'] ?? '' }}</td>
                    <td>{{ $inv['due_date'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="5">@arabicDompdf('لا توجد بيانات')</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2 class="section-title">@arabicDompdf('التذاكر')</h2>
    <table class="data-table">
        <thead>
            <tr>
                <th>@arabicDompdf('رقم التذكرة')</th>
                <th>@arabicDompdf('الموضوع')</th>
                <th>@arabicDompdf('الحالة')</th>
                <th>@arabicDompdf('الأولوية')</th>
                <th>@arabicDompdf('تاريخ الإنشاء')</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tickets as $t)
                <tr>
                    <td>{{ $t['ticket_number'] ?? '' }}</td>
                    <td>@arabicDompdf($t['subject'] ?? '')</td>
                    <td>@arabicDompdf($t['status_label'] ?? ($t['status'] ?? ''))</td>
                    <td>{{ $t['priority'] ?? '' }}</td>
                    <td>{{ $t['created_at'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="5">@arabicDompdf('لا توجد بيانات')</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2 class="section-title">@arabicDompdf('المستندات')</h2>
    <table class="data-table">
        <thead>
            <tr>
                <th>@arabicDompdf('الاسم')</th>
                <th>@arabicDompdf('نوع الملف')</th>
                <th>@arabicDompdf('الحجم')</th>
                <th>@arabicDompdf('تم الرفع بواسطة')</th>
                <th>@arabicDompdf('تاريخ الرفع')</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($documents as $d)
                <tr>
                    <td>@arabicDompdf($d['name'] ?? '')</td>
                    <td>@arabicDompdf($d['file_type'] ?? '')</td>
                    <td>{{ $d['formatted_file_size'] ?? '' }}</td>
                    <td>@arabicDompdf($d['uploaded_by'] ?? '')</td>
                    <td>{{ $d['created_at'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="5">@arabicDompdf('لا توجد بيانات')</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2 class="section-title">@arabicDompdf('سجل النشاط')</h2>
    <table class="data-table">
        <thead>
            <tr>
                <th>@arabicDompdf('الإجراء')</th>
                <th>@arabicDompdf('الوصف')</th>
                <th>@arabicDompdf('المستخدم')</th>
                <th>@arabicDompdf('التاريخ')</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($activities as $a)
                <tr>
                    <td>{{ $a['action'] ?? '' }}</td>
                    <td>@arabicDompdf($a['description'] ?? '')</td>
                    <td>@arabicDompdf($a['user'] ?? '')</td>
                    <td>{{ $a['created_at'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="4">@arabicDompdf('لا توجد بيانات')</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer-note">
        @arabicDompdf($office_name ?? (function_exists('branding') ? branding()->displayName() : config('export.company_name', 'Default Company')) ?? branding()->displayName()) <span dir="ltr" style="unicode-bidi:embed;">— {{ branding()->exportPrefix() ?: branding()->displayName() }}</span>
    </div>
</body>
</html>
