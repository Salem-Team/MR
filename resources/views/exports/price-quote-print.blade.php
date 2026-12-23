@php
    $v = $offer_view ?? [];
    $navy = '#1f2d4d';
    $ic = fn (string $paths) => '<svg viewBox="0 0 24 24" width="100%" height="100%" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">'.$paths.'</svg>';
    $icons = [
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18M8 14h2M12 14h2M16 14h2M8 17h2M12 17h2"/>',
        'layers' => '<path d="M12 3 3 8l9 5 9-5-9-5Z"/><path d="m3 13 9 5 9-5"/><path d="m3 17.5 9 5 9-5" opacity=".6"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"/>',
        'area' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="m8 16 1-4 7-7 3 3-7 7-4 1Z"/>',
        'doc' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/>',
        'cube' => '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9"/>',
        'sofa' => '<path d="M5 11V8a3 3 0 0 1 3-3h8a3 3 0 0 1 3 3v3"/><path d="M3 13a2 2 0 0 1 4 0v1h10v-1a2 2 0 0 1 4 0v5H3v-5Z"/><path d="M6 18v2M18 18v2"/>',
        'coins' => '<ellipse cx="10" cy="6" rx="6" ry="3"/><path d="M4 6v4c0 1.7 2.7 3 6 3s6-1.3 6-3V6"/><path d="M4 10v4c0 1.7 2.7 3 6 3 1 0 2-.1 2.800-.4"/><path d="M14 11.500c3 0 6 1 6 2.500v4c0 1.700-2.700 3-6 3s-6-1.300-6-3v-4"/>',
        'wallet' => '<path d="M4 7a2 2 0 0 1 2-2h11v4"/><path d="M4 7v11a2 2 0 0 0 2 2h13a1 1 0 0 0 1-1v-9a1 1 0 0 0-1-1H6a2 2 0 0 1-2-2Z"/><circle cx="16" cy="14.500" r="1"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
    ];
    $i = fn (string $k) => new \Illuminate\Support\HtmlString($ic($icons[$k]));
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>عرض سعر {{ $quote_number }}</title>
    <style>
        @page { size: A4; margin: 0; }
        * { box-sizing: border-box; }
        html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { margin: 0; background: #e9edf3; font-family: 'Segoe UI', Tahoma, Arial, sans-serif; color: {{ $navy }}; direction: rtl; font-size: 11.5px; line-height: 1.4; }
        .page { position: relative; width: 210mm; min-height: 297mm; margin: 0 auto; background: #f6f8fb; overflow: hidden; padding: 6mm 8mm 14mm; }
        @media screen { body { padding: 16px 0; } .page { box-shadow: 0 8px 32px rgba(17,24,39,.12); } }
        .corner { position: absolute; top: 0; right: 0; width: 46mm; height: 22mm; }
        .band { position: absolute; bottom: 0; left: 0; right: 0; height: 9mm; background: {{ $navy }}; }
        .band::before { content: ''; position: absolute; top: 0; bottom: 0; left: 40mm; width: 14mm; background: repeating-linear-gradient(115deg, #fff 0 1.2mm, transparent 1.2mm 3mm); opacity: .85; }
        .wm { position: absolute; top: 50%; left: 50%; width: 120mm; transform: translate(-50%, -50%); opacity: .06; z-index: 0; }
        .content { position: relative; z-index: 1; }
        .logo { height: 13mm; display: block; margin-right: auto; }
        .title { text-align: center; font-size: 27px; font-weight: 800; margin: -3mm 0 1.5mm; }
        .subrow { display: flex; align-items: center; gap: 4mm; justify-content: center; margin-bottom: 3mm; }
        .subrow i { flex: 0 0 26mm; height: 1.5px; background: {{ $navy }}; }
        .pill { background: #dfe5ee; border-radius: 999px; padding: 1.5mm 10mm; font-size: 16px; font-weight: 800; }
        .info { display: flex; justify-content: space-between; background: #fff; border: 1px solid #dde3ec; border-radius: 3mm; padding: 2mm 4mm; margin-bottom: 3mm; font-weight: 700; font-size: 11.5px; }
        .info div { display: flex; align-items: center; gap: 2mm; }
        .info svg { width: 6mm; height: 6mm; }
        .card { background: #fff; border: 1px solid #dde3ec; border-radius: 3mm; margin-bottom: 3mm; break-inside: avoid; page-break-inside: avoid; overflow: hidden; }
        .card-h { display: flex; align-items: center; justify-content: flex-start; gap: 3mm; padding: 1.5mm 4mm; background: #eef2f7; font-size: 15px; font-weight: 800; }
        .card-h.sm { font-size: 14px; }
        .card-h > :last-child { order: -1; }
        .badge { width: 8.5mm; height: 8.5mm; border-radius: 3mm; background: {{ $navy }}; color: #fff; padding: 2.2mm; flex: none; }
        .ico { width: 7mm; height: 7mm; flex: none; }
        .card-b { padding: 2mm 5mm 2.5mm; }
        .cols { display: flex; gap: 4mm; }
        .cols .card { flex: 1 1 0; }
        ul.bul { margin: 0; padding: 0 5mm 0 0; list-style: disc; }
        ul.bul li { margin-bottom: .6mm; }
        .row { display: flex; align-items: center; justify-content: space-between; gap: 4mm; padding: 1.2mm 0; border-bottom: 1px solid #e6ebf2; }
        .row:last-child { border-bottom: 0; }
        .num { width: 8mm; height: 8mm; border-radius: 50%; background: #e3e8f0; font-weight: 800; display: flex; align-items: center; justify-content: center; flex: none; }
        .fin { display: flex; align-items: center; justify-content: space-between; gap: 6mm; }
        .total { background: {{ $navy }}; color: #fff; border-radius: 2.5mm; padding: 2.5mm 9mm; font-size: 28px; font-weight: 800; white-space: nowrap; direction: rtl; }
        .sign { display: flex; justify-content: space-between; margin: 3mm 14mm 0; break-inside: avoid; }
        .sign div { width: 58mm; border-top: 1px solid {{ $navy }}; padding-top: 2mm; text-align: center; font-weight: 800; }
        .thanks { text-align: center; font-weight: 800; font-size: 15px; margin: 2mm 0 5mm; }
    </style>
</head>
<body>
{{-- جوه body عشان يغلب هوامش ChromiumPdfRenderer::injectPageCss؛ التصميم ده لحد حافة الورقة. --}}
<style>@page { size: A4; margin: 0; }</style>
<div class="page">
    <svg class="corner" viewBox="0 0 46 26" preserveAspectRatio="none"><polygon points="18,0 22,0 10,26 6,26" fill="{{ $navy }}"/><polygon points="27,0 46,0 46,26 15,26" fill="{{ $navy }}"/></svg>
    <div class="band"></div>
    @if(!empty($logo_data_uri))<img class="wm" src="{{ $logo_data_uri }}" alt="">@endif

    <div class="content">
        @if(!empty($logo_data_uri))<img class="logo" src="{{ $logo_data_uri }}" alt="">@endif
        <div class="title">{{ $qt['title'] }}</div>
        @if(!empty($v['subtitle']))
        <div class="subrow"><i></i><div class="pill">{{ $v['subtitle'] }}</div><i></i></div>
        @endif

        <div class="info">
            <div>{{ $i('calendar') }}<span>@if(!empty($v['city'])){{ $v['city'] }} : @endif{{ $v['date'] ?? '' }}</span></div>
            @if(!empty($v['project']))<div>{{ $i('layers') }}<span>{{ $qt['project_label'] }} : {{ $v['project'] }}</span></div>@endif
            <div>{{ $i('user') }}<span>{{ $qt['owner_label'] }} : {{ $v['owner'] ?? $client_name }}</span></div>
            @if(!empty($v['area']))<div>{{ $i('area') }}<span>{{ $qt['area_label'] }} : {{ $v['area'] }} م²</span></div>@endif
        </div>

        @if(!empty($description))
        <div class="card"><div class="card-h"><span>{{ $qt['description_title'] }}</span><span class="badge">{{ $i('doc') }}</span></div>
            <div class="card-b">{{ $description }}</div></div>
        @endif

        @if(!empty($v['works_3d']) || !empty($v['works_interior']))
        <div class="cols">
            @if(!empty($v['works_3d']))
            <div class="card"><div class="card-h sm"><span>{{ $qt['works_3d_title'] }}</span><span class="ico">{{ $i('cube') }}</span></div>
                <div class="card-b"><ul class="bul">@foreach($v['works_3d'] as $l)<li>{{ $l }}</li>@endforeach</ul></div></div>
            @endif
            @if(!empty($v['works_interior']))
            <div class="card"><div class="card-h sm"><span>{{ $qt['works_interior_title'] }}</span><span class="ico">{{ $i('sofa') }}</span></div>
                <div class="card-b"><ul class="bul">@foreach($v['works_interior'] as $l)<li>{{ $l }}</li>@endforeach</ul></div></div>
            @endif
        </div>
        @endif

        @foreach($v['sections'] ?? [] as $s)
        <div class="card"><div class="card-h"><span>{{ $s['title'] }}</span></div>
            <div class="card-b"><ul class="bul">@foreach($s['lines'] as $l)<li>{{ $l }}</li>@endforeach</ul></div></div>
        @endforeach

        @if(!empty($v['scope']))
        <div class="card"><div class="card-h"><span>{{ $qt['scope_title'] }}</span><span class="badge">{{ $i('layers') }}</span></div>
            <div class="card-b">@foreach($v['scope'] as $n => $l)<div class="row"><span>{{ $l }}</span><span class="num">{{ $n + 1 }}</span></div>@endforeach</div></div>
        @endif

        <div class="card"><div class="card-h"><span>{{ $qt['financial_title'] }}</span><span class="badge">{{ $i('coins') }}</span></div>
            <div class="card-b">
                <div class="fin">
                    <div>
                        <div style="font-size:14px;margin-bottom:2mm">{{ $qt['cost_label'] }}</div>
                        @if(!empty($v['duration']))<div>{{ $qt['duration_prefix'] }} {{ $v['duration'] }} {{ $qt['duration_suffix'] }}</div>@endif
                    </div>
                    <div class="total">{{ $v['total'] ?? number_format($total) }}</div>
                </div>
            </div></div>

        @if(!empty($v['payment']) || !empty($v['notes']))
        <div class="cols">
            @if(!empty($v['notes']))
            <div class="card"><div class="card-h sm"><span>{{ $qt['notes_title'] }}</span><span class="ico">{{ $i('info') }}</span></div>
                <div class="card-b" style="font-size:11px"><ul class="bul">@foreach($v['notes'] as $l)<li>{{ $l }}</li>@endforeach</ul></div></div>
            @endif
            @if(!empty($v['payment']))
            <div class="card"><div class="card-h sm"><span>{{ $qt['payment_title'] }}</span><span class="ico">{{ $i('wallet') }}</span></div>
                <div class="card-b"><ul class="bul">@foreach($v['payment'] as $l)<li>{{ $l }}</li>@endforeach</ul></div></div>
            @endif
        </div>
        @endif

        <div class="thanks">{{ $qt['thanks'] }}</div>
        <div class="sign"><div>{{ $qt['sign_left'] }}</div><div>{{ $qt['sign_right'] }}</div></div>
    </div>
</div>
{{-- العرض كله صفحة A4 واحدة: لو المحتوى أطول بيتصغّر (مع توسيع العرض عشان يفضل مالي الصفحة). --}}
<script nonce="{{ csp_nonce() }}">
    window.addEventListener('load', function () {
        var p = document.querySelector('.page'), c = p.querySelector('.content'), a4 = 296.5 * 96 / 25.4;
        var pad = (6 + 14) * 96 / 25.4, z = 1;
        if (c.offsetHeight + pad <= a4 * 0.94) return;
        // هامش 6%: لف السطور وقت الطباعة ممكن يطلع أطول من قياس الشاشة.
        for (var n = 0; n < 6; n++) {
            p.style.width = (210 / z) + 'mm';
            if ((c.offsetHeight + pad) * z <= a4 * 0.94 + 1) break;
            z = a4 * 0.94 / (c.offsetHeight + pad);
        }
        p.style.minHeight = (296.5 / z) + 'mm';
        p.style.zoom = z;
    });
</script>
@if(!empty($autoprint))
<script nonce="{{ csp_nonce() }}">
    window.addEventListener('load', function () {
        setTimeout(function () { window.print(); }, 200);
    });
</script>
@endif
</body>
</html>
