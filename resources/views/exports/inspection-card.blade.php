@php
    $lines = fn (string $s) => array_values(array_filter(array_map('trim', preg_split('/\R/u', $s) ?: []), fn ($l) => $l !== ''));
    $blank = '—';
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ $t['title'] }}</title>
    <style>
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssCairo() !!}
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: 'CairoPdf', 'CairoPdfLatin', 'Segoe UI', Tahoma, sans-serif; color: #1f2023; direction: rtl; font-size: 12.5px; line-height: 1.6; }
        /* صفحة A4 واحدة بالضبط */
        .page { width: 210mm; height: 296.6mm; overflow: hidden; background: linear-gradient(#22252b, #6b6d72 40%, #d9d9da); display: flex; flex-direction: column; }
        .hero { position: relative; height: 31mm; flex: none; }
        .hero img { width: 100%; height: 100%; object-fit: cover; object-position: left; }
        .hero img.logo { position: absolute; left: 8mm; top: 6mm; width: auto; max-width: 60mm; height: 20mm; padding: 1.5mm; border-radius: 2mm; background: #fff; object-fit: contain; }
        .hero .co { position: absolute; right: 8mm; bottom: 8mm; color: #fff; font-size: 15px; font-weight: 700; border-right: 3px solid #c9a061; padding-right: 3mm; }
        h1 { color: #fff; text-align: center; font-size: 25px; line-height: 1.5; padding-top: 1mm; }
        h1::after { content: ''; display: block; width: 24mm; height: 1mm; margin: 1mm auto 3mm; background: #c9a061; border-radius: 1mm; }
        .sheet { flex: 1; margin: 0 6mm 6mm; padding: 5mm; background: #fbfaf8; border-radius: 4mm; display: flex; flex-direction: column; justify-content: space-between; gap: 3.5mm; min-height: 0; }
        .top { display: flex; gap: 4mm; height: 44mm; }
        .top > img { width: 68mm; height: 100%; object-fit: cover; border-radius: 2.5mm; }
        .rows { flex: 1; min-width: 0; border: 1px solid #e8e2d8; border-radius: 2.5mm; overflow: hidden; }
        .row { display: flex; align-items: center; height: 25%; border-bottom: 1px solid #e8e2d8; }
        .row:last-child { border-bottom: 0; }
        .row b { width: 34mm; padding: 0 3mm; align-self: stretch; display: flex; align-items: center; background: #f6f0e5; }
        .row span { flex: 1; min-width: 0; text-align: center; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; padding: 0 2mm; }
        .boxes { display: flex; gap: 3.5mm; }
        .box { flex: 1; min-width: 0; height: 33mm; overflow: hidden; border: 1px solid #e8e2d8; border-radius: 2.5mm; background: #fff; text-align: center; padding: 2.5mm; overflow-wrap: anywhere; }
        .box h3 { font-size: 13px; border-bottom: 1px solid #eee7db; padding-bottom: 1mm; margin-bottom: 1.5mm; color: #1f2023; }
        .box h3::before { content: ''; display: inline-block; width: 2.2mm; height: 2.2mm; border-radius: 50%; background: #c9a061; margin-left: 2mm; }
        .box .big { font-size: 15px; font-weight: 700; }
        .box small { display: block; font-size: 11px; line-height: 1.5; }
        .box a { color: #8a6a32; font-size: 11px; }
        .benefits { display: flex; height: 55mm; border: 1px solid #e8e2d8; border-radius: 2.5mm; overflow: hidden; background: #fff; }
        .benefits .side { width: 33mm; flex: none; background: #f6f0e5; display: flex; align-items: center; justify-content: center; text-align: center; font-weight: 700; font-size: 14px; padding: 2mm; }
        .benefits ul { flex: 1; min-width: 0; list-style: none; padding: 2mm 3mm; display: flex; flex-direction: column; justify-content: center; font-size: 11.5px; overflow: hidden; }
        .benefits li { display: flex; gap: 2mm; margin-bottom: 1mm; }
        .benefits li::before { content: '✓'; flex: none; width: 4.2mm; height: 4.2mm; margin-top: .6mm; border-radius: 50%; background: #b58a45; color: #fff; font-size: 9px; line-height: 4.2mm; text-align: center; }
        .benefits img { width: 58mm; flex: none; object-fit: contain; padding: 2.5mm; }
        .footer { display: flex; height: 38mm; border-radius: 2.5mm; overflow: hidden; background: #f3ecdf; }
        .footer .txt { flex: 1; min-width: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 2mm; }
        .footer .txt strong { font-size: 17px; }
        .footer img { width: 84mm; flex: none; height: 100%; object-fit: cover; }
    </style>
</head>
<body>
{{-- جوه body عشان يغلب هوامش ChromiumPdfRenderer::injectPageCss --}}
<style>@page { size: A4; margin: 0; }</style>
<div class="page">
    <div class="hero">
        @if($img['header'])<img src="{{ $img['header'] }}" alt="">@elseif($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
        <div class="co">{{ $t['company_name'] }}</div>
    </div>
    <h1>{{ $t['title'] }}</h1>
    <div class="sheet">
        <div class="top">
            <div class="rows">
                <div class="row"><b>اسم العميل</b><span>{{ $v['client_name'] ?: $blank }}</span></div>
                <div class="row"><b>رقم العميل</b><span dir="ltr">{{ $v['client_phone'] ?: $blank }}</span></div>
                <div class="row"><b>العنوان</b><span>{{ $v['address'] ?: $blank }}</span></div>
                <div class="row"><b>مساحة الموقع</b><span>{{ $v['area'] ?: $blank }}</span></div>
            </div>
            @if($img['photo'])<img src="{{ $img['photo'] }}" alt="">@endif
        </div>

        <div class="boxes">
            <div class="box">
                <h3>مكان المعاينة</h3>
                <div>{{ $place ?: $blank }}</div>
                @if($mapUrl)<a href="{{ $mapUrl }}">الموقع على الخريطة</a>@endif
            </div>
            <div class="box">
                <h3>تكلفة المعاينة</h3>
                <div class="big">{{ $fee ?: $blank }}</div>
                @if($fee !== 'مجانية')<small>{{ $t['payment_note'] }}</small>@endif
            </div>
            <div class="box">
                <h3>موعد المعاينة</h3>
                <div>{{ $day ?: $blank }}</div>
                <div>{{ $hours }}</div>
            </div>
        </div>

        <div class="benefits">
            <div class="side">{{ $t['benefits_title'] }}</div>
            <ul>@foreach($lines($v['bullets']) as $line)<li>{{ $line }}</li>@endforeach</ul>
            @if($img['plan'])<img src="{{ $img['plan'] }}" alt="">@endif
        </div>

        <div class="boxes">
            <div class="box">
                <h3>أرقام الشركة</h3>
                @foreach($lines($t['company_numbers']) as $n)<div class="big" dir="ltr">{{ $n }}</div>@endforeach
            </div>
            <div class="box">
                <h3>اسم المهندس لمناقشة العميل</h3>
                <div class="big">{{ $v['engineer_name'] ?: $blank }}</div>
                @if($v['engineer_phone'])<div dir="ltr">{{ $v['engineer_phone'] }}</div>@endif
            </div>
            <div class="box">
                <h3>موعد تسليم الباكج 2D</h3>
                <div class="big">{{ $v['delivery_text'] ?: $blank }}</div>
                <small>{{ $v['delivery_note'] }}</small>
            </div>
        </div>

        <div class="footer">
            <div class="txt">
                <strong>{{ $t['footer_title'] }}</strong>
                <div>{{ $t['footer_scheduled'] }} {{ $day ? trim($day.' '.$hours) : '................' }}</div>
            </div>
            @if($img['handshake'])<img src="{{ $img['handshake'] }}" alt="">@endif
        </div>
    </div>
</div>
</body>
</html>
