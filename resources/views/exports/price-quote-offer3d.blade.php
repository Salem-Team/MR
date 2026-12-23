{{-- عقد/عرض 3D بنفس شكل عقد المقايسة. المتغيرات من price-quote-print. --}}
@php
    $image = fn (string $name) => is_file($path = public_path("images/inspection/{$name}.jpg"))
        ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($path))
        : '';
    $cover = \App\Support\Platform\Tenancy::current() ? '' : $image('header');
    $handshake = $image('handshake');
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>عرض سعر {{ $quote_number }}</title>
    <style>
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssCairo() !!}
        @include('work.contracts.partials.document-style')
        @media screen { body { max-width: 210mm; margin: 0 auto; } }
        ul, ol { list-style: none; margin: 0; padding: 0; }
        li { margin-bottom: 3px; break-inside: avoid; }
        ul li::before { content: '✓ '; color: #b58a45; font-weight: 700; }
        ul ul { padding-inline-start: 22px; }
        ol { counter-reset: n; }
        ol li { counter-increment: n; padding-inline-start: 26px; text-indent: -26px; }
        ol li::before { content: counter(n); display: inline-block; width: 20px; margin-inline-end: 6px; text-indent: 0; text-align: center; border-radius: 4px; background: #f6f0e5; color: #6e5120; font-weight: 700; font-size: 9.5pt; }
        .c { text-align: center; }
        p.c { text-align: center; }
        /* أصغر قليلاً من عقد المقايسة حتى لا تنزل الخاتمة في صفحة وحدها */
        body { font-size: 10pt; line-height: 1.65; }
        li { margin-bottom: 0; }
        .card { margin-bottom: 7px; }
        .body { padding: 5px 14px; }
        .end td + td { width: 30%; }
    </style>
</head>
<body>
<style>@page { size: A4; margin: 10mm 14mm 14mm; @bottom-left { content: counter(page) " / " counter(pages); font-size: 9px; } }</style>
<table class="page">
    <tfoot><tr><td>
        <table class="sign"><tr><td><span>{{ $qt['sign_left'] }}</span></td><td><span>{{ $qt['sign_right'] }}</span></td></tr></table>
    </td></tr></tfoot>
    <tbody><tr><td>
        <div class="hero">
            @if($cover)<img class="cover" src="{{ $cover }}" alt="">@elseif(!empty($logo_data_uri))<img class="logo" src="{{ $logo_data_uri }}" alt="">@endif
            <h1>{{ $qt['title'] }}</h1>
            @if(!empty($v['subtitle']))<div class="basmala">{{ $v['subtitle'] }}</div>@endif
            <div class="bar"></div>
        </div>

        <div class="card"><div class="body">
            <table class="row"><tr><td class="k">رقم العرض</td><td>{{ $quote_number }}</td><td class="k">التاريخ</td><td>@if(!empty($v['city'])){{ $v['city'] }}: @endif{{ $v['date'] ?? '' }}</td></tr></table>
            <table class="row"><tr><td class="k">{{ $qt['owner_label'] }}</td><td><b>{{ $v['owner'] ?? $client_name }}</b></td></tr></table>
            @if(!empty($v['project']))<table class="row"><tr><td class="k">{{ $qt['project_label'] }}</td><td>{{ $v['project'] }}</td></tr></table>@endif
            @if(!empty($v['area']))<table class="row"><tr><td class="k">{{ $qt['area_label'] }}</td><td>{{ $v['area'] }} م²</td></tr></table>@endif
            @if($qt['greeting'])<p class="c">{{ $qt['greeting'] }}</p>@endif
            @if($intro)<p>{!! nl2br(e($intro)) !!}</p>@endif
        </div></div>

        @if($hasWorks)
            <div class="card"><h2>{{ $qt['description_title'] }}</h2><div class="body">
                <p>{{ $qt['components_title'] }}</p>
                <ul>
                    @if($qt['drawing_line'])<li>{{ $qt['drawing_line'] }}</li>@endif
                    @if(!empty($v['works_3d']))<li>{{ $qt['works_3d_title'] }} وتشمل:<ul>@foreach($v['works_3d'] as $l)<li>{{ $l }}</li>@endforeach</ul></li>@endif
                    @if(!empty($v['works_interior']))<li>{{ $qt['works_interior_title'] }} ويشمل:<ul>@foreach($v['works_interior'] as $l)<li>{{ $l }}</li>@endforeach</ul></li>@endif
                    @foreach($v['sections'] ?? [] as $s)<li>{{ $s['title'] }}<ul>@foreach($s['lines'] as $l)<li>{{ $l }}</li>@endforeach</ul></li>@endforeach
                </ul>
            </div></div>
        @endif
        @if(!empty($v['scope']))
            <div class="card"><h2>{{ $qt['scope_title'] }}</h2><div class="body">
                {{-- الأرقام المكتوبة في النص تُحذف حتى لا يتكرر الترقيم --}}
                <ol>@foreach($v['scope'] as $l)<li>{{ preg_replace('/^\s*\d+\s*[.\-)]\s*/u', '', $l) }}</li>@endforeach</ol>
            </div></div>
        @endif

        <div class="card"><h2>{{ $qt['financial_title'] }}</h2><div class="body">
            <p>{{ $qt['cost_label'] }} <b>{{ $v['total'] ?? number_format($total) }}</b>@if($words) ({{ $words }}) @endif @if($area > 0)، وتم تقديرها طبقاً لسعر المتر {{ number_format($total / $area, 2) }} {{ $cur }}@endif.</p>
            @if(!empty($v['duration']))<p>{{ $qt['duration_prefix'] }} {{ $v['duration'] }} {{ $qt['duration_suffix'] }}</p>@endif
        </div></div>
        @foreach(['payment' => 'payment_title', 'notes' => 'notes_title'] as $key => $title)
            @if(!empty($v[$key]))
                <div class="card"><h2>{{ $qt[$title] }}</h2><div class="body">
                    <ul>@foreach($v[$key] as $l)<li>{{ $l }}</li>@endforeach</ul>
                </div></div>
            @endif
        @endforeach

        @if($handshake)
            <table class="end" width="100%"><tr><td>{{ $qt['thanks'] }}<br>{{ $office_name ?? '' }}</td><td width="30%"><img src="{{ $handshake }}" alt=""></td></tr></table>
        @else
            <p class="c"><b>{{ $qt['thanks'] }}</b></p>
        @endif
    </td></tr></tbody>
</table>
@if(!empty($autoprint))
<script nonce="{{ csp_nonce() }}">
    window.addEventListener('load', function () {
        setTimeout(function () { window.print(); }, 200);
    });
</script>
@endif
</body>
</html>
