@php
    $v = $offer_view ?? [];
    $isOffer = ! empty($offer);
    $hasWorks = ! empty($v['works_3d']) || ! empty($v['works_interior']) || ! empty($v['sections']);
    $intro = ! empty($description) ? $description : ($isOffer ? $qt['intro'] : '');
    $area = (float) ($v['area'] ?? 0);
    $words = \App\Support\Money\ArabicAmountWords::format($total, $currency ?? 'EGP');
    $cur = ($currency ?? 'EGP') === 'EGP' ? 'ج.م' : $currency;
@endphp
@if($isOffer)
@include('exports.price-quote-offer3d')
@else
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>عرض سعر {{ $quote_number }}</title>
    <style>
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssCairo() !!}
        * { box-sizing: border-box; }
        html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; font-family: 'CairoPdf', 'CairoPdfLatin', 'Segoe UI', Tahoma, sans-serif; color: #111; direction: rtl; font-size: 13px; line-height: 1.75; }
        @media screen { body { background: #e9edf3; padding: 16px 0; } .page { width: 210mm; min-height: 297mm; margin: 0 auto; padding: 10mm 14mm; background: #fff; box-shadow: 0 8px 32px rgba(17,24,39,.12); position: relative; overflow: hidden; } .wm { position: absolute !important; } }
        .wm { position: fixed; top: 50%; left: 50%; width: 120mm; transform: translate(-50%, -50%); opacity: .07; z-index: -1; }
        .page { isolation: isolate; }
        table.doc { width: 100%; border-collapse: collapse; }
        table.doc > thead > tr > td, table.doc > tbody > tr > td, table.doc > tfoot > tr > td { padding: 0; }
        .head { width: 100%; border-collapse: collapse; direction: ltr; margin-bottom: 5mm; font-size: 10px; line-height: 1.4; }
        .head td { border: 1px solid #333; padding: 1mm 2mm; text-align: center; vertical-align: middle; }
        .head img { max-height: 15mm; max-width: 100%; }
        .head .t { font-size: 15px; font-weight: 700; direction: rtl; }
        .foot { border-top: 1.5px solid #333; margin-top: 4mm; font-size: 10px; text-align: center; padding-top: 1mm; }
        h1 { text-align: center; font-size: 19px; margin: 0; }
        h2 { font-size: 14.5px; margin: 4mm 0 1mm; text-decoration: underline; break-after: avoid; }
        .c { text-align: center; }
        .date { font-weight: 700; text-decoration: underline; margin-top: 4mm; }
        p { margin: 1.5mm 0; }
        ul, ol { margin: 0; padding: 0 7mm 0 0; }
        li { margin-bottom: .5mm; break-inside: avoid; }
        .sign { display: flex; justify-content: space-between; margin: 10mm 10mm 0; padding-bottom: 20mm; font-weight: 700; break-inside: avoid; }
    </style>
</head>
<body>
{{-- جوه body عشان يغلب هوامش ChromiumPdfRenderer::injectPageCss؛ ترقيم الصفحات في هامش الورقة. --}}
<style>@page { size: A4; margin: 10mm 14mm 14mm; @bottom-left { content: "Page " counter(page) " of " counter(pages); font-size: 9px; } }</style>
<div class="page">
    @if(!empty($logo_data_uri))<img class="wm" src="{{ $logo_data_uri }}" alt="">@endif
    <table class="doc">
        <thead><tr><td>
            <table class="head">
                <tr>
                    <td rowspan="2" style="width:24%">@if(!empty($logo_data_uri))<img src="{{ $logo_data_uri }}" alt="{{ $office_name ?? '' }}">@endif</td>
                    <td class="t" colspan="3">{{ $v['subtitle'] ?: $qt['title'] }}</td>
                    <td style="width:20%">Project No.<br>{{ $quote_number }}</td>
                </tr>
                <tr>
                    <td>NO OF DRAWING<br>ARCH&amp;CIVIL -</td>
                    <td>MEB -</td>
                    <td>DRAWING REGISTER<br>-</td>
                    <td>Date<br>{{ $quote_date }}</td>
                </tr>
            </table>
        </td></tr></thead>
        <tfoot><tr><td><div class="foot">{{ $office_name ?? '' }}</div></td></tr></tfoot>
        <tbody><tr><td>
            <h1>{{ $qt['title'] }}</h1>
            @if(!empty($v['subtitle']))<h1>(( {{ $v['subtitle'] }} ))</h1>@endif
            <p class="date">@if(!empty($v['city'])){{ $v['city'] }}: @endif{{ $v['date'] ?? '' }}</p>
            @if(!empty($v['project']))<p>{{ $qt['project_label'] }} / {{ $v['project'] }}</p>@endif
            <p>{{ $qt['owner_label'] }} / {{ $v['owner'] ?? $client_name }}</p>
            @if($qt['greeting'])<p class="c">{{ $qt['greeting'] }}</p>@endif
            @if($intro)<p>{!! nl2br(e($intro)) !!}</p>@endif

            @if($hasWorks || !empty($v['area']))
                <h2>{{ $qt['description_title'] }}:</h2>
                @if(!empty($v['area']))<p>{{ $qt['area_label'] }} : {{ $v['area'] }} م²</p>@endif
            @endif
            @if($hasWorks)
                <p>{{ $qt['components_title'] }}</p>
                <ul>
                    @if($qt['drawing_line'])<li>{{ $qt['drawing_line'] }}</li>@endif
                    @if(!empty($v['works_3d']))<li>{{ $qt['works_3d_title'] }} وتشمل:<ul>@foreach($v['works_3d'] as $l)<li>{{ $l }}</li>@endforeach</ul></li>@endif
                    @if(!empty($v['works_interior']))<li>{{ $qt['works_interior_title'] }} ويشمل:<ul>@foreach($v['works_interior'] as $l)<li>{{ $l }}</li>@endforeach</ul></li>@endif
                    @foreach($v['sections'] ?? [] as $s)<li>{{ $s['title'] }}<ul>@foreach($s['lines'] as $l)<li>{{ $l }}</li>@endforeach</ul></li>@endforeach
                </ul>
            @endif
            @if(!empty($v['scope']))
                <h2>{{ $qt['scope_title'] }}:</h2>
                <ol>@foreach($v['scope'] as $l)<li>{{ $l }}</li>@endforeach</ol>
            @endif

            <h2>{{ $qt['financial_title'] }}:</h2>
            <p>{{ $qt['cost_label'] }} <strong>{{ $v['total'] ?? number_format($total) }}</strong>@if($words) ({{ $words }}) @endif @if($area > 0)، وتم تقديرها طبقاً لسعر المتر {{ number_format($total / $area, 2) }} {{ $cur }}@endif.</p>
            @if(!empty($v['duration']))<p>{{ $qt['duration_prefix'] }} {{ $v['duration'] }} {{ $qt['duration_suffix'] }}</p>@endif
            @if(!empty($v['payment']))
                <h2>{{ $qt['payment_title'] }}:</h2>
                <ul>@foreach($v['payment'] as $l)<li>{{ $l }}</li>@endforeach</ul>
            @endif
            @if(!empty($v['notes']))
                <h2>{{ $qt['notes_title'] }}:</h2>
                <ul>@foreach($v['notes'] as $l)<li>{{ $l }}</li>@endforeach</ul>
            @endif
            <p class="c"><strong>{{ $qt['thanks'] }}</strong></p>
            <div class="sign"><div>{{ $qt['sign_left'] }}</div><div>{{ $qt['sign_right'] }}</div></div>
        </td></tr></tbody>
    </table>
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
@endif
