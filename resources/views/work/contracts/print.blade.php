@php
    /**
     * قالب DomPDF الاحتياطي لعقود العمل — يعمل عند تعذّر محرّك Chromium
     * (‎work.contracts.print-quality‎ هو القالب الأساسي بجودة الطباعة).
     * قيود DomPDF: بلا flex/grid، والتخطيط بالجداول، والعربية تُشكَّل مركزياً في PdfExportHelper.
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

    $descriptionBlocks = $descriptionBlocks ?? \App\Support\Pdf\PdfExportHelper::legalTextBlocks($contract->description);
    $termsBlocks = $termsBlocks ?? \App\Support\Pdf\PdfExportHelper::legalTextBlocks($contract->terms);
    $officeDetails = $officeDetails ?? [];
    $secondPartyDetails = $secondPartyDetails ?? [];
    $attachmentNames = $attachmentNames ?? [];
    $valueInWords = $valueInWords ?? '';
    $hasValue = $contract->value !== null && $contract->value !== '';
    $hasLocation = (bool) ($contract->title || $contract->location_link);
@endphp
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <title>{{ $p($officeName.' — '.$contract->contract_number) }}</title>
    <style nonce="{{ csp_nonce() }}">
        @page { margin: 104px 38px 70px 38px; }
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssForDompdf() !!}

        /* لا نستخدم المحدّد الشامل: DomPDF يطبّقه على صندوق الصفحة فيمسح هوامش ‎@page‎ */
        body, div, p, table, tr, td, th, span, img { margin: 0; padding: 0; }

        body {
            font-family: 'Amiri', 'DejaVu Sans', sans-serif;
            direction: rtl;
            unicode-bidi: embed;
            text-align: right;
            color: #1a2433;
            font-size: 11.5px;
            line-height: 1.8;
            background: #fff;
        }

        /* ترويسة وتذييل متكرّران على كل صفحة */
        #run-head {
            position: fixed;
            top: -84px;
            right: 0;
            left: 0;
            height: 64px;
            border-bottom: 2px solid {{ $brand }};
        }
        #run-head table { width: 100%; border-collapse: collapse; }
        #run-head td { vertical-align: middle; padding: 0; }
        .rh-logo { max-height: 40px; max-width: 96px; }
        .rh-name { font-size: 12.5px; font-weight: bold; color: {{ $brandDark }}; }
        .rh-ref { font-size: 9.5px; color: #64748b; text-align: left; }
        .rh-ref b { color: {{ $brand }}; }

        #run-foot {
            position: fixed;
            bottom: -52px;
            right: 0;
            left: 0;
            height: 40px;
            border-top: 1px solid #e2e8f0;
            padding-top: 6px;
            font-size: 8.5px;
            color: #94a3b8;
        }
        #run-foot table { width: 100%; border-collapse: collapse; }
        /* DomPDF لا يعرف العدد الكلي للصفحات وقت الرسم، فنكتفي برقم الصفحة */
        .rf-page:after { content: counter(page); }

        .watermark {
            position: fixed;
            top: 40%;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 54px;
            font-weight: bold;
            color: rgba(30, 41, 59, 0.05);
        }

        /* واجهة المستند */
        .hero { text-align: center; margin-bottom: 22px; }
        .hero-eyebrow {
            display: inline-block;
            padding: 3px 16px;
            border: 1px solid {{ $brand }};
            border-radius: 12px;
            color: {{ $brand }};
            font-size: 9.5px;
            font-weight: bold;
        }
        .hero-title { font-size: 20px; font-weight: bold; color: {{ $brandDark }}; line-height: 1.5; margin: 10px 0 8px; }
        .hero-rule { width: 110px; height: 3px; background: {{ $brand }}; margin: 0 auto 10px; }
        .hero-meta { width: auto; margin: 0 auto; border-collapse: separate; border-spacing: 5px 0; }
        .chip {
            background: #f1f5f9;
            color: #334155;
            font-size: 9.5px;
            font-weight: bold;
            padding: 4px 12px;
            border-radius: 12px;
        }
        .chip .lbl { color: #64748b; font-weight: normal; }
        .chip-status { background: {{ $statusTone[0] }}; color: {{ $statusTone[1] }}; }

        /* أقسام */
        .section { margin-bottom: 16px; }
        /* DomPDF لا يرتّب العناصر السطرية بـ RTL، فنكتفي بشريط لوني بلا شارة رقمية */
        .section-title {
            font-size: 12.5px;
            font-weight: bold;
            color: {{ $brandDark }};
            border-bottom: 1px solid #e2e8f0;
            border-right: 4px solid {{ $brand }};
            padding: 0 8px 5px 0;
            margin-bottom: 9px;
        }

        /* الأطراف */
        .parties { width: 100%; border-collapse: separate; border-spacing: 8px 0; page-break-inside: avoid; }
        .parties td {
            width: 50%;
            vertical-align: top;
            border: 1px solid #e2e8f0;
            border-top: 3px solid {{ $brand }};
            background: #fbfdff;
            padding: 10px 12px;
        }
        .party-role { font-size: 9px; font-weight: bold; color: {{ $brand }}; }
        .party-name { font-size: 13px; font-weight: bold; color: #0f172a; margin-bottom: 3px; }
        .party-line { font-size: 10px; color: #475569; }
        .party-line .k { color: #94a3b8; }

        /* البيانات التعاقدية */
        .facts { width: 100%; border-collapse: separate; border-spacing: 7px; page-break-inside: avoid; }
        .facts td {
            width: 33.33%;
            vertical-align: top;
            border: 1px solid #e8edf4;
            background: #f9fbfd;
            padding: 7px 10px;
        }
        .fact-label { font-size: 8.5px; color: #7c8ba1; }
        .fact-value { font-size: 11.5px; font-weight: bold; color: #16233a; }

        .value-strip { width: 100%; border-collapse: collapse; margin-top: 6px; page-break-inside: avoid; }
        .value-strip td { background: {{ $brandDark }}; color: #fff; padding: 10px 14px; vertical-align: middle; }
        .vs-label { font-size: 9.5px; color: #dbe6f5; }
        .vs-amount { font-size: 17px; font-weight: bold; }
        .vs-words { font-size: 10px; color: #e6eefb; text-align: left; }

        /* الموقع */
        .info-card {
            border: 1px solid #e2e8f0;
            border-right: 4px solid {{ $brandAccent }};
            background: #fbfdff;
            padding: 10px 12px;
            page-break-inside: avoid;
        }
        .ic-title { font-size: 11.5px; font-weight: bold; color: #16233a; }
        .ic-sub { font-size: 9.5px; color: #64748b; }

        /* النصوص القانونية */
        .legal { border: 1px solid #e8edf4; background: #fff; padding: 12px 14px; }
        .legal-terms { background: #fffdf7; border-color: #f0e4c8; }
        .legal-heading {
            font-size: 12px;
            font-weight: bold;
            color: {{ $brandDark }};
            border-right: 3px solid {{ $brand }};
            padding-right: 10px;
            margin: 10px 0 3px;
        }
        .legal-p { font-size: 11.5px; color: #24314a; line-height: 1.85; margin-bottom: 5px; }
        .legal-item { width: 100%; border-collapse: collapse; margin-bottom: 2px; }
        .legal-item td { vertical-align: top; padding: 0; }
        .legal-marker { width: 18px; font-size: 10.5px; font-weight: bold; color: {{ $brand }}; text-align: right; }
        .legal-item-text { font-size: 11.5px; color: #24314a; line-height: 1.85; }
        .legal-divider { border-top: 1px solid #e2e8f0; margin: 10px 0; height: 1px; }
        .legal-empty { font-size: 11px; color: #94a3b8; }

        /* المرفقات */
        .attach { width: 100%; border-collapse: collapse; }
        .attach td { border: 1px solid #e2e8f0; background: #f8fafc; font-size: 10px; color: #334155; padding: 5px 10px; }

        /* التوقيعات */
        .sign-intro { font-size: 11px; color: #24314a; margin-bottom: 10px; }
        .signatures { width: 100%; border-collapse: separate; border-spacing: 10px 0; page-break-inside: avoid; }
        .signatures td { width: 50%; vertical-align: top; border: 1px solid #d8e0ea; padding: 10px 12px; }
        .sign-role { font-size: 10.5px; font-weight: bold; color: {{ $brandDark }}; margin-bottom: 6px; }
        .sign-field { font-size: 9.5px; color: #64748b; border-bottom: 1px dotted #b6c1d0; padding: 4px 0 2px; }
        .sign-space { height: 42px; border-bottom: 1px solid #334155; margin-top: 8px; }
        .sign-caption { font-size: 9px; color: #7c8ba1; padding-top: 3px; }
        .stamp-hint {
            margin-top: 7px;
            border: 1px dashed #cbd5e1;
            text-align: center;
            font-size: 8.5px;
            color: #a3aec0;
            padding: 7px 3px;
        }
    </style>
</head>
<body>
<div class="watermark">{{ $p($officeName) }}</div>

<div id="run-head">
    <table>
        <tr>
            <td class="rh-ref">{{ $p($docTitle.' — '.$contract->contract_number) }}</td>
            <td><div class="rh-name">{{ $p($officeName) }}</div></td>
            <td style="width:104px;text-align:left;">
                @if(!empty($logoDataUri))
                    <img src="{{ $logoDataUri }}" alt="" class="rh-logo" />
                @endif
            </td>
        </tr>
    </table>
</div>

<div id="run-foot">
    <table>
        <tr>
            <td><span class="rf-page"></span> {{ $p('صفحة') }}</td>
            <td style="text-align:left;">{{ $p($officeName.' — مرجع: '.$contract->contract_number) }}</td>
        </tr>
    </table>
</div>

<div class="hero">
    <div class="hero-eyebrow">{{ $p($docTitle) }}</div>
    <div class="hero-title">{{ $p($contract->subject) }}</div>
    <div class="hero-rule"></div>
    {{-- نص واحد لكل رقاقة: عقد نصّي واحد يحافظ على ترتيب العربي مع الأرقام في DomPDF --}}
    <table class="hero-meta">
        <tr>
            <td class="chip">{{ $p('تاريخ الإصدار: '.($generatedAt ?? now()->format('Y-m-d H:i'))) }}</td>
            <td class="chip chip-status">{{ $p($contract->status_label) }}</td>
            <td class="chip">{{ $p('رقم المرجع: '.$contract->contract_number) }}</td>
        </tr>
    </table>
</div>

<div class="section">
    <div class="section-title">{{ $p('1 — أطراف التعاقد') }}</div>
    {{-- DomPDF يرتّب خلايا الجدول من اليسار، فنكتب الطرف الثاني أولاً ليظهر الأول يميناً --}}
    <table class="parties">
        <tr>
            <td>
                <div class="party-role">{{ $p($secondPartyRoleLabel ?? 'الطرف الثاني') }}</div>
                <div class="party-name">{{ $p($secondPartyValue) }}</div>
                @foreach($secondPartyDetails as $label => $value)
                    <div class="party-line">{{ $p($label.': '.$value) }}</div>
                @endforeach
            </td>
            <td>
                <div class="party-role">{{ $p('الطرف الأول — المكتب') }}</div>
                <div class="party-name">{{ $p($officeName) }}</div>
                @if(trim((string) $officeTagline) !== '')
                    <div class="party-line">{{ $p(\Illuminate\Support\Str::limit($officeTagline, 150)) }}</div>
                @endif
                @foreach($officeDetails as $label => $value)
                    <div class="party-line">{{ $p($label.': '.$value) }}</div>
                @endforeach
            </td>
        </tr>
    </table>
</div>

<div class="section">
    <div class="section-title">{{ $p('2 — البيانات التعاقدية') }}</div>
    <table class="facts">
        <tr>
            <td>
                <div class="fact-label">{{ $p('الحالة') }}</div>
                <div class="fact-value">{{ $p($contract->status_label) }}</div>
            </td>
            <td>
                <div class="fact-label">{{ $p('سياق الوثيقة') }}</div>
                <div class="fact-value">{{ $p($contract->party_context_label) }}</div>
            </td>
            <td>
                <div class="fact-label">{{ $p('نوع التعاقد') }}</div>
                <div class="fact-value">{{ $p($typeLabel ?? ($typeLabels[$contract->type] ?? $contract->type)) }}</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="fact-label">{{ $p('مدة التعاقد') }}</div>
                <div class="fact-value">{{ $p($durationLabel ?? '—') }}</div>
            </td>
            <td>
                <div class="fact-label">{{ $p('تاريخ الانتهاء') }}</div>
                <div class="fact-value">{{ $contract->end_date?->format('Y-m-d') ?? '—' }}</div>
            </td>
            <td>
                <div class="fact-label">{{ $p('تاريخ البدء') }}</div>
                <div class="fact-value">{{ $contract->start_date?->format('Y-m-d') ?? '—' }}</div>
            </td>
        </tr>
    </table>

    <table class="value-strip">
        <tr>
            @if($hasValue && $valueInWords !== '')
                <td class="vs-words">{{ $p($valueInWords) }}</td>
            @endif
            <td>
                <div class="vs-label">{{ $p('القيمة التعاقدية') }}</div>
                <div class="vs-amount">
                    @if($hasValue)
                        {{ number_format((float) $contract->value, 2).' '.$contract->currency }}
                    @else
                        {{ $p('غير محددة') }}
                    @endif
                </div>
            </td>
        </tr>
    </table>
</div>

@if(isset($paymentSchedules) && $paymentSchedules->isNotEmpty())
    <div class="section">
        <div class="section-title">{{ $p('جدول الدفعات') }}</div>
        <table class="facts" style="width:100%; border-collapse:collapse;">
            <thead>
                <tr>
                    <th style="text-align:right; padding:4px; border-bottom:1px solid #ccc;">{{ $p('العنوان') }}</th>
                    <th style="text-align:right; padding:4px; border-bottom:1px solid #ccc;">{{ $p('النسبة') }}</th>
                    <th style="text-align:right; padding:4px; border-bottom:1px solid #ccc;">{{ $p('المبلغ') }}</th>
                    <th style="text-align:right; padding:4px; border-bottom:1px solid #ccc;">{{ $p('الاستحقاق / المعلم') }}</th>
                    <th style="text-align:right; padding:4px; border-bottom:1px solid #ccc;">{{ $p('الحالة') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($paymentSchedules as $row)
                    <tr>
                        <td style="padding:4px; border-bottom:1px solid #eee;">{{ $p($row->title) }}</td>
                        <td style="padding:4px; border-bottom:1px solid #eee;">{{ $row->percentage !== null ? number_format((float) $row->percentage, 2).'%' : '—' }}</td>
                        <td style="padding:4px; border-bottom:1px solid #eee;">{{ $row->amount !== null ? number_format((float) $row->amount, 2).' '.$contract->currency : '—' }}</td>
                        <td style="padding:4px; border-bottom:1px solid #eee;">
                            @if($row->due_date){{ $row->due_date->format('Y-m-d') }}@endif
                            @if($row->due_date && $row->milestone) — @endif
                            {{ $row->milestone ? $p($row->milestone) : '' }}
                            @if(! $row->due_date && ! $row->milestone)—@endif
                        </td>
                        <td style="padding:4px; border-bottom:1px solid #eee;">{{ $p($paymentScheduleStatusLabels[$row->status] ?? $row->status) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

@if($hasLocation)
    <div class="section">
        <div class="section-title">{{ $p('3 — المقر والموقع') }}</div>
        <div class="info-card">
            <div class="ic-title">{{ $p($contract->title ?: '—') }}</div>
            @if($contract->location_source_label)
                <div class="ic-sub">{{ $p($contract->location_source_label) }}</div>
            @endif
            @if($contract->location_link)
                <div class="ic-sub">{{ $p('الموقع على الخريطة: '.$contract->location_link) }}</div>
            @endif
        </div>
    </div>
@endif

<div class="section">
    <div class="section-title">{{ $p(($hasLocation ? 4 : 3).' — نطاق العمل والوصف') }}</div>
    <div class="legal">
        @forelse($descriptionBlocks as $block)
            @include('work.contracts.partials.legal-block-dompdf', ['block' => $block, 'p' => $p])
        @empty
            <div class="legal-empty">{{ $p('لم يُدرج وصف تفصيلي لنطاق العمل في هذه النسخة.') }}</div>
        @endforelse
    </div>
</div>

@if(!empty($termsBlocks))
    <div class="section">
        <div class="section-title">{{ $p(($hasLocation ? 5 : 4).' — الشروط والأحكام') }}</div>
        <div class="legal legal-terms">
            @foreach($termsBlocks as $block)
                @include('work.contracts.partials.legal-block-dompdf', ['block' => $block, 'p' => $p])
            @endforeach
        </div>
    </div>
@endif

@if(!empty($attachmentNames))
    <div class="section">
        <div class="section-title">
            {{ $p((($hasLocation ? 5 : 4) + (empty($termsBlocks) ? 0 : 1)).' — المستندات المرفقة') }}
        </div>
        <table class="attach">
            @foreach($attachmentNames as $name)
                <tr><td>{{ $p($name) }}</td></tr>
            @endforeach
        </table>
    </div>
@endif

<div class="section">
    <div class="section-title">{{ $p('الإقرار والتوقيع') }}</div>
    <div class="sign-intro">
        {{ $p('أقرّ الطرفان بقراءة كامل بنود هذه الوثيقة وفهم مضمونها وقبولها، ووقّعا عليها بما يفيد النفاذ اعتباراً من تاريخ السريان المبيّن أعلاه.') }}
    </div>
    <table class="signatures">
        <tr>
            <td>
                <div class="sign-role">{{ $p($secondSignerCaption) }}</div>
                <div class="sign-field">{{ $p('الاسم') }}</div>
                <div class="sign-field">{{ $p('الصفة') }}</div>
                <div class="sign-field">{{ $p('التاريخ') }}</div>
                <div class="sign-space"></div>
                <div class="sign-caption">{{ $p('التوقيع') }}</div>
                <div class="stamp-hint">{{ $p('موضع الختم / بصمة الاعتماد') }}</div>
            </td>
            <td>
                <div class="sign-role">{{ $p('الطرف الأول — '.$officeName) }}</div>
                <div class="sign-field">{{ $p('الاسم') }}</div>
                <div class="sign-field">{{ $p('الصفة') }}</div>
                <div class="sign-field">{{ $p('التاريخ') }}</div>
                <div class="sign-space"></div>
                <div class="sign-caption">{{ $p('التوقيع') }}</div>
                <div class="stamp-hint">{{ $p('موضع الختم الرسمي') }}</div>
            </td>
        </tr>
    </table>
</div>

<div style="font-size:8.5px;color:#94a3b8;border-top:1px solid #e2e8f0;padding-top:8px;">
    {{ $p('أعدّ النسخة: '.($contract->creator?->name ?? 'النظام').' — صدرت في '.($generatedAt ?? now()->format('Y-m-d H:i'))) }}
</div>
</body>
</html>
