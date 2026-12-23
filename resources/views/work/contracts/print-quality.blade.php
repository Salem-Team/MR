@php
    /**
     * قالب PDF العقد بجودة الطباعة — يُرسم بمحرّك Chromium (يدعم Flex والتدرجات وBiDi
     * العربية أصلاً)، وقالب work.contracts.print يبقى الخطة البديلة لـ DomPDF.
     */
    $brand = function_exists('branding') ? branding()->primaryColor() : '#1e3a5f';
    $brandDark = function_exists('branding') ? branding()->secondaryColor() : '#0f2544';
    $brandAccent = function_exists('branding') ? branding()->accentColor() : '#4AA3DF';

    $statusTone = [
        'draft' => ['#eef2ff', '#3730a3'],
        'active' => ['#dcfce7', '#15803d'],
        'completed' => ['#e0e7ff', '#4338ca'],
        'cancelled' => ['#fee2e2', '#b91c1c'],
        'expired' => ['#fef3c7', '#b45309'],
    ][$contract->status] ?? ['#f1f5f9', '#334155'];

    $descriptionBlocks = $descriptionBlocks ?? [];
    $termsBlocks = $termsBlocks ?? [];
    $officeDetails = $officeDetails ?? [];
    $secondPartyDetails = $secondPartyDetails ?? [];
    $attachmentNames = $attachmentNames ?? [];
    $valueInWords = $valueInWords ?? '';
    $hasValue = $contract->value !== null && $contract->value !== '';
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ $officeName }} — {{ $contract->contract_number }}</title>
    <style>
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssCairo() !!}

        * { margin: 0; padding: 0; box-sizing: border-box; }

        html, body {
            /* بدون هذا يُسقط Chromium خلفيات العناصر عند الطباعة فيفقد المستند هويته */
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        body {
            font-family: 'CairoPdf', 'CairoPdfLatin', 'Segoe UI', Tahoma, sans-serif;
            direction: rtl;
            text-align: right;
            color: #1a2433;
            font-size: 13px;
            line-height: 1.95;
            background: #fff;
        }

        .doc-shell { width: 100%; border-collapse: collapse; }
        .doc-shell > thead > tr > td,
        .doc-shell > tbody > tr > td { padding: 0; }

        /* ترويسة متكرّرة على كل صفحة (thead يُعاد رسمه في Chromium) */
        .run-head {
            border-bottom: 2px solid {{ $brand }};
            padding-bottom: 8px !important;
            margin-bottom: 0;
        }
        .run-head-grid { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .run-head-brand { display: flex; align-items: center; gap: 10px; }
        .run-head-logo { max-height: 34px; max-width: 110px; }
        .run-head-name { font-size: 13px; font-weight: 700; color: {{ $brandDark }}; line-height: 1.4; white-space: nowrap; }
        .run-head-ref { font-size: 10.5px; color: #64748b; text-align: left; line-height: 1.6; }
        .run-head-ref strong { color: {{ $brand }}; font-weight: 700; }

        .doc-body { padding-top: 22px !important; }

        /* واجهة المستند */
        .hero { text-align: center; margin-bottom: 26px; }
        .hero-eyebrow {
            display: inline-block;
            padding: 4px 18px;
            border: 1px solid {{ $brand }};
            border-radius: 999px;
            color: {{ $brand }};
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 0.04em;
            line-height: 1.8;
        }
        .hero-title {
            font-size: 25px;
            font-weight: 700;
            color: {{ $brandDark }};
            line-height: 1.55;
            margin: 12px auto 10px;
            max-width: 88%;
        }
        .hero-rule {
            width: 120px;
            height: 3px;
            margin: 0 auto 14px;
            background: {{ $brand }};
            border-radius: 3px;
        }
        .hero-meta {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 8px;
        }
        .chip {
            display: inline-block;
            padding: 3px 14px;
            border-radius: 999px;
            background: #f1f5f9;
            color: #334155;
            font-size: 10.5px;
            font-weight: 700;
            line-height: 1.9;
        }
        .chip-label { color: #64748b; font-weight: 400; }
        .chip-status { background: {{ $statusTone[0] }}; color: {{ $statusTone[1] }}; }

        /* أقسام */
        .section { margin-bottom: 20px; }
        .section-head { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
        .section-index {
            width: 22px;
            height: 22px;
            flex: 0 0 22px;
            border-radius: 6px;
            background: {{ $brand }};
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            text-align: center;
            line-height: 22px;
        }
        .section-title { font-size: 14.5px; font-weight: 700; color: {{ $brandDark }}; line-height: 1.5; }
        .section-line { flex: 1 1 auto; height: 1px; background: #e2e8f0; }

        /* بطاقات الأطراف */
        .parties { display: flex; gap: 12px; break-inside: avoid; }
        .party {
            flex: 1 1 50%;
            border: 1px solid #e2e8f0;
            border-top: 3px solid {{ $brand }};
            border-radius: 10px;
            padding: 12px 14px;
            background: #fbfdff;
        }
        .party-role { font-size: 10px; font-weight: 700; color: {{ $brand }}; letter-spacing: 0.03em; line-height: 1.8; }
        .party-name { font-size: 14px; font-weight: 700; color: #0f172a; line-height: 1.6; margin-bottom: 4px; }
        .party-line { font-size: 11px; color: #475569; line-height: 1.85; }
        .party-line .k { color: #94a3b8; }
        /* أرقام الهواتف والبُرد تُقلب داخل سياق RTL؛ dir=auto يعيدها لاتجاهها الصحيح */
        .party-line .v { unicode-bidi: isolate; }

        /* شبكة البيانات التعاقدية */
        .facts { display: flex; flex-wrap: wrap; gap: 10px; break-inside: avoid; }
        .fact {
            flex: 1 1 calc(33.333% - 7px);
            min-width: 150px;
            border: 1px solid #e8edf4;
            border-radius: 10px;
            padding: 9px 12px;
            background: #f9fbfd;
        }
        .fact-label { font-size: 9.5px; color: #7c8ba1; line-height: 1.7; }
        .fact-value { font-size: 12.5px; font-weight: 700; color: #16233a; line-height: 1.6; }
        .fact-value .num { direction: ltr; unicode-bidi: embed; display: inline-block; }

        .value-strip {
            margin-top: 10px;
            border-radius: 10px;
            padding: 12px 16px;
            background: {{ $brandDark }};
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            break-inside: avoid;
        }
        .value-strip .vs-label { font-size: 10.5px; opacity: 0.82; line-height: 1.7; }
        .value-strip .vs-amount { font-size: 19px; font-weight: 700; line-height: 1.5; }
        .value-strip .vs-words { font-size: 11px; opacity: 0.9; line-height: 1.8; max-width: 62%; text-align: left; }

        /* بطاقة الموقع */
        .info-card {
            border: 1px solid #e2e8f0;
            border-right: 4px solid {{ $brandAccent }};
            border-radius: 8px;
            padding: 11px 14px;
            background: #fbfdff;
            break-inside: avoid;
        }
        .info-card .ic-title { font-size: 12.5px; font-weight: 700; color: #16233a; line-height: 1.7; }
        .info-card .ic-sub { font-size: 10.5px; color: #64748b; line-height: 1.8; }
        .info-card .ic-link { font-size: 10px; color: {{ $brand }}; direction: ltr; unicode-bidi: embed; word-break: break-all; }

        /* النصوص القانونية */
        .legal { border: 1px solid #e8edf4; border-radius: 10px; padding: 14px 16px; background: #fff; }
        .legal-terms { background: #fffdf7; border-color: #f0e4c8; }
        .legal-heading {
            font-size: 13px;
            font-weight: 700;
            color: {{ $brandDark }};
            line-height: 1.8;
            margin: 12px 0 4px;
            padding-right: 12px;
            border-right: 3px solid {{ $brand }};
            break-after: avoid;
        }
        .legal-heading:first-child { margin-top: 0; }
        .legal-p { font-size: 12.5px; color: #24314a; line-height: 1.95; margin-bottom: 6px; text-align: justify; }
        .legal-item { position: relative; padding-right: 20px; font-size: 12.5px; color: #24314a; line-height: 1.95; margin-bottom: 4px; }
        .legal-item::before {
            content: '';
            position: absolute;
            top: 9px;
            right: 4px;
            width: 5px;
            height: 5px;
            border-radius: 2px;
            background: {{ $brand }};
        }
        .legal-num { position: relative; padding-right: 26px; font-size: 12.5px; color: #24314a; line-height: 1.95; margin-bottom: 4px; }
        .legal-num .marker {
            position: absolute;
            right: 0;
            top: 0;
            min-width: 20px;
            font-size: 11px;
            font-weight: 700;
            color: {{ $brand }};
            direction: ltr;
            unicode-bidi: embed;
        }
        .legal-divider { height: 1px; background: #e2e8f0; margin: 12px 0; }
        .legal-empty { font-size: 12px; color: #94a3b8; }

        /* المرفقات */
        .attach-list { display: flex; flex-wrap: wrap; gap: 8px; }
        .attach-item {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 6px 12px;
            background: #f8fafc;
            font-size: 11px;
            color: #334155;
            line-height: 1.8;
        }

        /* التوقيعات — تُنقل كوحدة واحدة لصفحة تالية بدل أن تُقطَع */
        .section-sign { break-inside: avoid; }
        .signatures { display: flex; gap: 14px; margin-top: 6px; break-inside: avoid; }
        .sign-box {
            flex: 1 1 50%;
            border: 1px solid #d8e0ea;
            border-radius: 10px;
            padding: 12px 14px 14px;
            background: #fff;
        }
        .sign-role { font-size: 11px; font-weight: 700; color: {{ $brandDark }}; line-height: 1.8; margin-bottom: 8px; }
        .sign-field { font-size: 10.5px; color: #64748b; line-height: 2.4; }
        .sign-field .dots { display: inline-block; border-bottom: 1px dotted #94a3b8; min-width: 62%; margin-right: 4px; }
        .sign-space { height: 46px; border-bottom: 1px solid #334155; margin: 6px 0 6px; }
        .sign-caption { font-size: 10px; color: #7c8ba1; line-height: 1.8; }
        .stamp-hint {
            margin-top: 8px;
            border: 1px dashed #cbd5e1;
            border-radius: 8px;
            text-align: center;
            font-size: 9.5px;
            color: #a3aec0;
            padding: 8px 4px;
            line-height: 1.6;
        }

        /* تذييل */
        .doc-foot {
            margin-top: 20px;
            border-top: 1px solid #e2e8f0;
            padding-top: 10px;
            display: flex;
            justify-content: space-between;
            gap: 12px;
            font-size: 9.5px;
            color: #94a3b8;
            line-height: 1.8;
        }
        .doc-foot .num { direction: ltr; unicode-bidi: embed; }

        .watermark {
            position: fixed;
            top: 44%;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 62px;
            font-weight: 700;
            color: rgba(30, 41, 59, 0.045);
            transform: rotate(-32deg);
            z-index: -1;
        }
    </style>
</head>
<body>
{{-- محرّك التصدير يحقن ‎@page‎ بهوامش ضيّقة قبل ‎</head>‎؛ نعيد ضبطها هنا (ترتيب المستند
     يجعل هذه القاعدة هي الفائزة) لتناسب هوامش المستندات القانونية. --}}
<style>@page { size: A4 portrait; margin: 16mm 14mm 15mm; }</style>

<div class="watermark">{{ $officeName }}</div>

<table class="doc-shell">
    <thead>
        <tr>
            <td class="run-head">
                <div class="run-head-grid">
                    <div class="run-head-brand">
                        @if(!empty($logoDataUri))
                            <img src="{{ $logoDataUri }}" alt="" class="run-head-logo">
                        @endif
                        <div class="run-head-name">{{ $officeName }}</div>
                    </div>
                    <div class="run-head-ref">
                        {{ $docTitle }} — <strong>{{ $contract->contract_number }}</strong>
                    </div>
                </div>
            </td>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td class="doc-body">
                <div class="hero">
                    <div class="hero-eyebrow">{{ $docTitle }}</div>
                    <div class="hero-title">{{ $contract->subject }}</div>
                    <div class="hero-rule"></div>
                    <div class="hero-meta">
                        <span class="chip"><span class="chip-label">رقم المرجع</span> {{ $contract->contract_number }}</span>
                        <span class="chip chip-status">{{ $contract->status_label }}</span>
                        <span class="chip"><span class="chip-label">تاريخ الإصدار</span> {{ $generatedAt ?? now()->format('Y-m-d H:i') }}</span>
                    </div>
                </div>

                <div class="section">
                    <div class="section-head">
                        <div class="section-index">1</div>
                        <div class="section-title">أطراف التعاقد</div>
                        <div class="section-line"></div>
                    </div>
                    <div class="parties">
                        <div class="party">
                            <div class="party-role">الطرف الأول — المكتب</div>
                            <div class="party-name">{{ $officeName }}</div>
                            @if(trim((string) $officeTagline) !== '')
                                <div class="party-line" dir="auto">{{ \Illuminate\Support\Str::limit($officeTagline, 160) }}</div>
                            @endif
                            @foreach($officeDetails as $label => $value)
                                <div class="party-line"><span class="k">{{ $label }}:</span> <span class="v" dir="auto">{{ $value }}</span></div>
                            @endforeach
                        </div>
                        <div class="party">
                            <div class="party-role">{{ $secondPartyRoleLabel ?? 'الطرف الثاني' }}</div>
                            <div class="party-name">{{ $secondPartyValue }}</div>
                            @foreach($secondPartyDetails as $label => $value)
                                <div class="party-line"><span class="k">{{ $label }}:</span> <span class="v" dir="auto">{{ $value }}</span></div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="section">
                    <div class="section-head">
                        <div class="section-index">2</div>
                        <div class="section-title">البيانات التعاقدية</div>
                        <div class="section-line"></div>
                    </div>
                    <div class="facts">
                        <div class="fact">
                            <div class="fact-label">نوع التعاقد</div>
                            <div class="fact-value">{{ $typeLabel ?? ($typeLabels[$contract->type] ?? $contract->type) }}</div>
                        </div>
                        <div class="fact">
                            <div class="fact-label">سياق الوثيقة</div>
                            <div class="fact-value">{{ $contract->party_context_label }}</div>
                        </div>
                        <div class="fact">
                            <div class="fact-label">الحالة</div>
                            <div class="fact-value">{{ $contract->status_label }}</div>
                        </div>
                        <div class="fact">
                            <div class="fact-label">تاريخ البدء</div>
                            <div class="fact-value"><span class="num">{{ $contract->start_date?->format('Y-m-d') ?? '—' }}</span></div>
                        </div>
                        <div class="fact">
                            <div class="fact-label">تاريخ الانتهاء</div>
                            <div class="fact-value"><span class="num">{{ $contract->end_date?->format('Y-m-d') ?? '—' }}</span></div>
                        </div>
                        <div class="fact">
                            <div class="fact-label">مدة التعاقد</div>
                            <div class="fact-value">{{ $durationLabel ?? '—' }}</div>
                        </div>
                    </div>

                    <div class="value-strip">
                        <div>
                            <div class="vs-label">القيمة التعاقدية</div>
                            <div class="vs-amount">
                                @if($hasValue)
                                    <span class="num">{{ number_format((float) $contract->value, 2) }}</span> {{ $contract->currency }}
                                @else
                                    غير محددة
                                @endif
                            </div>
                        </div>
                        @if($hasValue && $valueInWords !== '')
                            <div class="vs-words">{{ $valueInWords }}</div>
                        @endif
                    </div>
                </div>

                @if(isset($paymentSchedules) && $paymentSchedules->isNotEmpty())
                    <div class="section">
                        <div class="section-head">
                            <div class="section-index">3</div>
                            <div class="section-title">جدول الدفعات</div>
                            <div class="section-line"></div>
                        </div>
                        <table class="facts" style="width:100%; border-collapse:collapse;">
                            <thead>
                                <tr>
                                    <th style="text-align:right; padding:6px; border-bottom:1px solid #ccc;">العنوان</th>
                                    <th style="text-align:right; padding:6px; border-bottom:1px solid #ccc;">النسبة</th>
                                    <th style="text-align:right; padding:6px; border-bottom:1px solid #ccc;">المبلغ</th>
                                    <th style="text-align:right; padding:6px; border-bottom:1px solid #ccc;">الاستحقاق / المعلم</th>
                                    <th style="text-align:right; padding:6px; border-bottom:1px solid #ccc;">الحالة</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($paymentSchedules as $row)
                                    <tr>
                                        <td style="padding:6px; border-bottom:1px solid #eee;">{{ $row->title }}</td>
                                        <td style="padding:6px; border-bottom:1px solid #eee;">{{ $row->percentage !== null ? number_format((float) $row->percentage, 2).'%' : '—' }}</td>
                                        <td style="padding:6px; border-bottom:1px solid #eee;">{{ $row->amount !== null ? number_format((float) $row->amount, 2).' '.$contract->currency : '—' }}</td>
                                        <td style="padding:6px; border-bottom:1px solid #eee;">
                                            @if($row->due_date){{ $row->due_date->format('Y-m-d') }}@endif
                                            @if($row->due_date && $row->milestone) — @endif
                                            {{ $row->milestone ?: '' }}
                                            @if(! $row->due_date && ! $row->milestone)—@endif
                                        </td>
                                        <td style="padding:6px; border-bottom:1px solid #eee;">{{ $paymentScheduleStatusLabels[$row->status] ?? $row->status }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if($contract->title || $contract->location_link)
                    <div class="section">
                        <div class="section-head">
                            <div class="section-index">3</div>
                            <div class="section-title">المقر والموقع</div>
                            <div class="section-line"></div>
                        </div>
                        <div class="info-card">
                            <div class="ic-title">{{ $contract->title ?: '—' }}</div>
                            @if($contract->location_source_label)
                                <div class="ic-sub">{{ $contract->location_source_label }}</div>
                            @endif
                            @if($contract->location_link)
                                <div class="ic-sub">الموقع على الخريطة: <span class="ic-link">{{ $contract->location_link }}</span></div>
                            @endif
                        </div>
                    </div>
                @endif

                <div class="section">
                    <div class="section-head">
                        <div class="section-index">{{ ($contract->title || $contract->location_link) ? 4 : 3 }}</div>
                        <div class="section-title">نطاق العمل والوصف</div>
                        <div class="section-line"></div>
                    </div>
                    <div class="legal">
                        @forelse($descriptionBlocks as $block)
                            @include('work.contracts.partials.legal-block', ['block' => $block])
                        @empty
                            <div class="legal-empty">لم يُدرج وصف تفصيلي لنطاق العمل في هذه النسخة.</div>
                        @endforelse
                    </div>
                </div>

                @if(!empty($termsBlocks))
                    <div class="section">
                        <div class="section-head">
                            <div class="section-index">{{ ($contract->title || $contract->location_link) ? 5 : 4 }}</div>
                            <div class="section-title">الشروط والأحكام</div>
                            <div class="section-line"></div>
                        </div>
                        <div class="legal legal-terms">
                            @foreach($termsBlocks as $block)
                                @include('work.contracts.partials.legal-block', ['block' => $block])
                            @endforeach
                        </div>
                    </div>
                @endif

                @if(!empty($attachmentNames))
                    <div class="section">
                        <div class="section-head">
                            <div class="section-index">{{ (($contract->title || $contract->location_link) ? 5 : 4) + (empty($termsBlocks) ? 0 : 1) }}</div>
                            <div class="section-title">المستندات المرفقة</div>
                            <div class="section-line"></div>
                        </div>
                        <div class="attach-list">
                            @foreach($attachmentNames as $name)
                                <div class="attach-item">{{ $name }}</div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="section section-sign">
                    <div class="section-head">
                        <div class="section-index">✓</div>
                        <div class="section-title">الإقرار والتوقيع</div>
                        <div class="section-line"></div>
                    </div>
                    <div class="legal-p" style="margin-bottom:12px;">
                        أقرّ الطرفان بقراءة كامل بنود هذه الوثيقة وفهم مضمونها وقبولها، ووقّعا عليها بما يفيد النفاذ اعتباراً من تاريخ السريان المبيّن أعلاه.
                    </div>
                    <div class="signatures">
                        <div class="sign-box">
                            <div class="sign-role">الطرف الأول — {{ $officeName }}</div>
                            <div class="sign-field">الاسم: <span class="dots"></span></div>
                            <div class="sign-field">الصفة: <span class="dots"></span></div>
                            <div class="sign-field">التاريخ: <span class="dots"></span></div>
                            <div class="sign-space"></div>
                            <div class="sign-caption">التوقيع</div>
                            <div class="stamp-hint">موضع الختم الرسمي</div>
                        </div>
                        <div class="sign-box">
                            <div class="sign-role">{{ $secondSignerCaption }}</div>
                            <div class="sign-field">الاسم: <span class="dots"></span></div>
                            <div class="sign-field">الصفة: <span class="dots"></span></div>
                            <div class="sign-field">التاريخ: <span class="dots"></span></div>
                            <div class="sign-space"></div>
                            <div class="sign-caption">التوقيع</div>
                            <div class="stamp-hint">موضع الختم / بصمة الاعتماد</div>
                        </div>
                    </div>
                </div>

                <div class="doc-foot">
                    <div>أعدّ النسخة: {{ $contract->creator?->name ?? 'النظام' }} — {{ $officeName }}</div>
                    <div>
                        مرجع: <span class="num">{{ $contract->contract_number }}</span>
                        · صدرت في <span class="num">{{ $generatedAt ?? now()->format('Y-m-d H:i') }}</span>
                    </div>
                </div>
            </td>
        </tr>
    </tbody>
</table>
</body>
</html>
