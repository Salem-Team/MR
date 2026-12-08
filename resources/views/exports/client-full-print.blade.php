@php
    $brand = (function_exists('branding') ? branding()->primaryColor() : '#475569');
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>تقرير العميل — {{ $client['name'] ?? '' }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=amiri:400,700&display=swap" rel="stylesheet">
    <style>
        :root { --brand: {{ $brand }}; }
        * { box-sizing: border-box; }
        body {
            font-family: Amiri, 'Segoe UI', Tahoma, Arial, sans-serif;
            direction: rtl;
            unicode-bidi: embed;
            text-align: right;
            color: #0f172a;
            font-size: 11px;
            line-height: 1.5;
            margin: 0;
            padding: 0;
            background: #f1f5f9;
        }
        .print-toolbar {
            position: sticky;
            top: 0;
            z-index: 50;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 12px 16px;
            background: linear-gradient(180deg, #0f172a 0%, #1e293b 100%);
            color: #f8fafc;
            box-shadow: 0 4px 14px rgba(15,23,42,0.25);
        }
        .print-toolbar span { font-size: 13px; font-weight: 600; }
        .print-toolbar button {
            font-family: Amiri, sans-serif;
            cursor: pointer;
            border: none;
            border-radius: 8px;
            padding: 10px 22px;
            font-size: 14px;
            font-weight: 700;
            background: var(--brand);
            color: #fff;
            box-shadow: 0 2px 8px rgba(93,135,255,0.4);
        }
        .print-toolbar button:hover { filter: brightness(1.08); }
        .print-toolbar .secondary {
            background: transparent;
            color: #e2e8f0;
            border: 1px solid #475569;
            box-shadow: none;
        }
        .sheet {
            max-width: 1200px;
            margin: 16px auto 32px;
            padding: 24px 28px 32px;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 24px rgba(15,23,42,0.08);
        }
        @media print {
            body { background: #fff; }
            .print-toolbar { display: none !important; }
            .sheet {
                margin: 0;
                padding: 0;
                border-radius: 0;
                box-shadow: none;
                max-width: none;
            }
        }
        .doc-title {
            font-size: 1.65rem;
            font-weight: 700;
            color: var(--brand);
            margin: 0 0 6px 0;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--brand);
        }
        .doc-meta {
            font-size: 0.85rem;
            color: #64748b;
            margin: 12px 0 18px 0;
            padding: 12px 14px;
            background: #f8fafc;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        .doc-meta div { margin: 4px 0; }
        h2.section-title {
            font-size: 1.05rem;
            font-weight: 700;
            color: #0f172a;
            margin: 18px 0 10px 0;
            padding: 8px 12px;
            background: linear-gradient(90deg, rgba(93,135,255,0.14) 0%, #f1f5f9 100%);
            border-radius: 8px;
            border-inline-start: 4px solid var(--brand);
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 8px 0;
            direction: rtl;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            overflow: hidden;
        }
        table.data-table th,
        table.data-table td {
            border: 1px solid #e2e8f0;
            padding: 8px 10px;
            vertical-align: top;
            text-align: right;
        }
        table.data-table thead th {
            background: linear-gradient(180deg, #1e3a8a 0%, var(--brand) 100%);
            color: #fff;
            font-weight: 700;
            font-size: 0.8rem;
        }
        table.data-table tbody tr:nth-child(even) td { background: #f8fafc; }
        .info-grid { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .info-grid td {
            border: 1px solid #e2e8f0;
            padding: 9px 11px;
            vertical-align: top;
        }
        .info-grid td.label {
            background: #f1f5f9;
            font-weight: 700;
            width: 14%;
            color: #334155;
            font-size: 0.82rem;
        }
        .stats-row { width: 100%; border-collapse: separate; border-spacing: 10px; margin: 10px 0 16px 0; }
        .stats-row td {
            background: linear-gradient(180deg, #fff 0%, #f8fafc 100%);
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 14px;
            text-align: center;
            width: 25%;
        }
        .stats-row .stat-label { font-size: 0.72rem; color: #64748b; margin-bottom: 6px; }
        .stats-row .stat-value { font-size: 1.35rem; font-weight: 700; color: var(--brand); }
        .footer-note {
            margin-top: 22px;
            font-size: 0.78rem;
            color: #94a3b8;
            text-align: center;
            padding-top: 14px;
            border-top: 1px solid #e2e8f0;
        }
    </style>
</head>
<body>
    <div class="print-toolbar no-print">
        <span>معاينة الطباعة — ملف العميل</span>
        <button type="button" onclick="window.print()">طباعة</button>
        <button type="button" class="secondary" onclick="window.close()">إغلاق</button>
    </div>

    <div class="sheet">
        @include('exports.partials.report-branding', [
            'generatedAt' => $generatedAt ?? now()->format('Y-m-d H:i'),
            'companyName' => $office_name ?? (function_exists('branding') ? branding()->displayName() : config('export.company_name', 'Default Company')),
            'companyTagline' => config('export.company_tagline'),
            'primaryColor' => $brand,
            'logoDataUri' => $logo_data_uri ?? \App\Support\Pdf\PdfExportHelper::logoDataUri(),
            'forBrowserPrint' => true,
        ])

        <h1 class="doc-title">تقرير العميل — {{ $client['name'] ?? '' }}</h1>
        <div class="doc-meta">
            <div>تاريخ التصدير: <span dir="ltr" style="unicode-bidi:embed;">{{ $generatedAt ?? now()->format('Y-m-d H:i') }}</span></div>
            @if (!empty($client['company']))
                <div>الشركة: {{ $client['company'] }}</div>
            @endif
            <div>الحالة: {{ $client['status_label'] ?? ($client['status'] ?? '') }}</div>
        </div>

        <h2 class="section-title">بيانات العميل</h2>
        <table class="info-grid">
            <tr>
                <td class="label">الاسم</td>
                <td>{{ $client['name'] ?? '' }}</td>
                <td class="label">الشركة</td>
                <td>{{ $client['company'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="label">البريد الإلكتروني</td>
                <td>{{ $client['email'] ?? '' }}</td>
                <td class="label">الهاتف</td>
                <td>{{ $client['phone'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="label">العنوان</td>
                <td>{{ $client['address'] ?? '' }}</td>
                <td class="label">الموقع الإلكتروني</td>
                <td>{{ $client['website'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="label">واتساب</td>
                <td>{{ $client['whatsapp'] ?? '' }}</td>
                <td class="label">فيسبوك</td>
                <td>{{ $client['facebook'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="label">إنستغرام</td>
                <td>{{ $client['instagram'] ?? '' }}</td>
                <td></td>
                <td></td>
            </tr>
            <tr>
                <td class="label">الرقم الضريبي</td>
                <td>{{ $client['tax_number'] ?? '' }}</td>
                <td class="label">نوع النشاط</td>
                <td>{{ $client['activity_type'] ?? '' }}</td>
            </tr>
            <tr>
                <td class="label">الملاحظات</td>
                <td colspan="3">{{ $client['notes'] ?? '' }}</td>
            </tr>
        </table>

        <h2 class="section-title">ملخص سريع</h2>
        <table class="stats-row">
            <tr>
                <td>
                    <div class="stat-label">عدد المشاريع</div>
                    <div class="stat-value">{{ $stats['projects_count'] ?? 0 }}</div>
                </td>
                <td>
                    <div class="stat-label">عدد المهام</div>
                    <div class="stat-value">{{ $stats['tasks_count'] ?? 0 }}</div>
                </td>
                <td>
                    <div class="stat-label">عدد الفواتير</div>
                    <div class="stat-value">{{ $stats['invoices_count'] ?? 0 }}</div>
                </td>
                <td>
                    <div class="stat-label">عدد المستندات</div>
                    <div class="stat-value">{{ $stats['documents_count'] ?? 0 }}</div>
                </td>
            </tr>
            <tr>
                <td>
                    <div class="stat-label">عدد العقود</div>
                    <div class="stat-value">{{ $stats['contracts_count'] ?? 0 }}</div>
                </td>
                <td>
                    <div class="stat-label">عدد التذاكر</div>
                    <div class="stat-value">{{ $stats['tickets_count'] ?? 0 }}</div>
                </td>
                <td colspan="2"></td>
            </tr>
        </table>

        <h2 class="section-title">المشاريع</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>الكود</th>
                    <th>الاسم</th>
                    <th>الحالة</th>
                    <th>نسبة التقدم</th>
                    <th>مدير المشروع</th>
                    <th>تاريخ البدء</th>
                    <th>تاريخ الانتهاء</th>
                    <th>الميزانية</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($projects as $p)
                    <tr>
                        <td>{{ $p['code'] ?? '' }}</td>
                        <td>{{ $p['name'] ?? '' }}</td>
                        <td>{{ $p['status_label'] ?? ($p['status'] ?? '') }}</td>
                        <td>{{ $p['progress'] ?? '' }}</td>
                        <td>{{ $p['project_manager'] ?? '' }}</td>
                        <td>{{ $p['start_date'] ?? '' }}</td>
                        <td>{{ $p['end_date'] ?? '' }}</td>
                        <td>{{ $p['budget_total'] ?? '' }} {{ $p['currency'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8">لا توجد بيانات</td></tr>
                @endforelse
            </tbody>
        </table>

        <h2 class="section-title">المهام</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>الاسم</th>
                    <th>المشروع</th>
                    <th>المسؤول</th>
                    <th>الحالة</th>
                    <th>الأولوية</th>
                    <th>التقدم</th>
                    <th>تاريخ الاستحقاق</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tasks as $t)
                    <tr>
                        <td>{{ $t['name'] ?? '' }}</td>
                        <td>{{ $t['project'] ?? '' }}</td>
                        <td>{{ $t['assigned_to'] ?? '' }}</td>
                        <td>{{ $t['status_label'] ?? ($t['status'] ?? '') }}</td>
                        <td>{{ $t['priority'] ?? '' }}</td>
                        <td>{{ $t['progress'] ?? '' }}</td>
                        <td>{{ $t['due_date'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7">لا توجد بيانات</td></tr>
                @endforelse
            </tbody>
        </table>

        <h2 class="section-title">العقود</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>رقم العقد</th>
                    <th>الموضوع</th>
                    <th>القيمة</th>
                    <th>الحالة</th>
                    <th>تاريخ البدء</th>
                    <th>تاريخ الانتهاء</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($contracts as $c)
                    <tr>
                        <td>{{ $c['contract_number'] ?? '' }}</td>
                        <td>{{ $c['subject'] ?? '' }}</td>
                        <td>{{ $c['value'] ?? '' }} {{ $c['currency'] ?? '' }}</td>
                        <td>{{ $c['status_label'] ?? ($c['status'] ?? '') }}</td>
                        <td>{{ $c['start_date'] ?? '' }}</td>
                        <td>{{ $c['end_date'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6">لا توجد بيانات</td></tr>
                @endforelse
            </tbody>
        </table>

        <h2 class="section-title">الفواتير</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>رقم الفاتورة</th>
                    <th>الإجمالي</th>
                    <th>الحالة</th>
                    <th>تاريخ الفاتورة</th>
                    <th>تاريخ الاستحقاق</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($invoices as $inv)
                    <tr>
                        <td>{{ $inv['invoice_number'] ?? '' }}</td>
                        <td>{{ $inv['total'] ?? '' }} {{ $inv['currency'] ?? '' }}</td>
                        <td>{{ $inv['status_label'] ?? ($inv['status'] ?? '') }}</td>
                        <td>{{ $inv['invoice_date'] ?? '' }}</td>
                        <td>{{ $inv['due_date'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">لا توجد بيانات</td></tr>
                @endforelse
            </tbody>
        </table>

        <h2 class="section-title">التذاكر</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>رقم التذكرة</th>
                    <th>الموضوع</th>
                    <th>الحالة</th>
                    <th>الأولوية</th>
                    <th>تاريخ الإنشاء</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tickets as $t)
                    <tr>
                        <td>{{ $t['ticket_number'] ?? '' }}</td>
                        <td>{{ $t['subject'] ?? '' }}</td>
                        <td>{{ $t['status_label'] ?? ($t['status'] ?? '') }}</td>
                        <td>{{ $t['priority'] ?? '' }}</td>
                        <td>{{ $t['created_at'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">لا توجد بيانات</td></tr>
                @endforelse
            </tbody>
        </table>

        <h2 class="section-title">المستندات</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>الاسم</th>
                    <th>نوع الملف</th>
                    <th>الحجم</th>
                    <th>تم الرفع بواسطة</th>
                    <th>تاريخ الرفع</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($documents as $d)
                    <tr>
                        <td>{{ $d['name'] ?? '' }}</td>
                        <td>{{ $d['file_type'] ?? '' }}</td>
                        <td>{{ $d['formatted_file_size'] ?? '' }}</td>
                        <td>{{ $d['uploaded_by'] ?? '' }}</td>
                        <td>{{ $d['created_at'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">لا توجد بيانات</td></tr>
                @endforelse
            </tbody>
        </table>

        <h2 class="section-title">سجل النشاط</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>الإجراء</th>
                    <th>الوصف</th>
                    <th>المستخدم</th>
                    <th>التاريخ</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($activities as $a)
                    <tr>
                        <td>{{ $a['action'] ?? '' }}</td>
                        <td>{{ $a['description'] ?? '' }}</td>
                        <td>{{ $a['user'] ?? '' }}</td>
                        <td>{{ $a['created_at'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">لا توجد بيانات</td></tr>
                @endforelse
            </tbody>
        </table>

        <div class="footer-note">
            {{ $office_name ?? (function_exists('branding') ? branding()->displayName() : config('export.company_name', 'Default Company')) ?? branding()->displayName() }} <span dir="ltr">— {{ branding()->exportPrefix() ?: branding()->displayName() }}</span>
        </div>
    </div>
</body>
</html>
