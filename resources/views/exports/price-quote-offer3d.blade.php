{{-- عقد/عرض 3D بنفس شكل عقد المقايسة. المتغيرات من price-quote-print. --}}
@php
    $image = fn (string $name) => is_file($path = public_path("images/inspection/{$name}.jpg"))
        ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($path))
        : '';
    $cover = \App\Support\Platform\Tenancy::current() ? '' : $image('header');
    // $edit: نفس المستند يعمل كفورم داخل OfferDocumentEditor.vue (القيم تُملأ من Vue)
    $edit = ! empty($edit);
    $ed = fn (string $field, string $placeholder = '', string $kind = '') => new \Illuminate\Support\HtmlString($edit
        ? 'data-f="'.e($field).'" data-ph="'.e($placeholder).'" data-kind="'.$kind.'" role="textbox" aria-label="'.e($placeholder).'" contenteditable="'.($kind === 'list' ? 'true' : 'plaintext-only').'"'
        : '');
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
    @if($edit)
    <style>
        [data-f] { outline: 1px dashed #c9a061; outline-offset: 1px; border-radius: 3px; cursor: text; min-height: 1.65em; white-space: pre-wrap; }
        span[data-f] { display: inline-block; min-width: 5em; vertical-align: top; }
        [data-f]:focus { outline: 2px solid #6e5120; background: #fff; }
        [data-f]:empty::before { content: attr(data-ph); color: #8a8780; font-weight: 400; }
        ul[data-f] { padding-inline: 4px; }
        h1 ~ .basmala { margin: 0 14px; }
        .basmala[data-f]:focus { color: #202328; }
        input, select, button { font: inherit; color: inherit; border: 1px solid #c9a061; border-radius: 4px; background: #fff; padding: 2px 6px; max-width: 100%; }
        button { cursor: pointer; }
        .edit-only { color: #6b6862; font-size: 8.5pt; font-weight: 400; }
        .items { overflow-x: auto; margin-bottom: 6px; }
        .items table { width: 100%; border-collapse: collapse; }
        .items th, .items td { border: 1px solid #e8e2d8; padding: 3px; text-align: center; }
        .items th { background: #f6f0e5; }
        .items input { width: 100%; min-width: 4.5em; box-sizing: border-box; }
        .items td.wide input { min-width: 12em; }
        @media screen and (max-width: 600px) {
            body { padding: 6px; }
            /* صورة الغلاف كانت توسّع جدول الصفحة أعرض من شاشة الموبايل */
            table.page { table-layout: fixed; width: 100%; }
            table.row, table.row tbody, table.row tr, table.row td { display: block; box-sizing: border-box; }
            table.row td.k { width: auto; }
        }
    </style>
    @endif
</head>
<body>
<style>@page { size: A4; margin: 10mm 14mm 14mm; @bottom-left { content: counter(page) " / " counter(pages); font-size: 9px; } }</style>
<table class="page">
    <tbody><tr><td>
        <div class="hero">
            @if($cover)<img class="cover" src="{{ $cover }}" alt="">@elseif(!empty($logo_data_uri))<img class="logo" src="{{ $logo_data_uri }}" alt="">@endif
            <h1>{{ $qt['title'] }}</h1>
            @if($edit || !empty($v['subtitle']))<div class="basmala" {{ $ed('offer.subtitle', 'العنوان الفرعي') }}>{{ $v['subtitle'] }}</div>@endif
            <div class="bar"></div>
        </div>

        <div class="card"><div class="body">
            <table class="row"><tr><td class="k">رقم العرض</td><td>{{ $quote_number }}</td><td class="k">التاريخ</td><td>@if($edit)<span {{ $ed('offer.city', 'المدينة') }}></span>: <span data-slot="date"></span>@else @if(!empty($v['city'])){{ $v['city'] }}: @endif{{ $v['date'] ?? '' }}@endif</td></tr></table>
            <table class="row"><tr><td class="k">{{ $qt['owner_label'] }}</td><td>@if($edit)<span data-slot="client"></span> <b {{ $ed('offer.owner', 'اسم المالك (الافتراضي: اسم العميل)') }} style="display:inline-block;min-width:12em"></b>@else<b>{{ $v['owner'] ?? $client_name }}</b>@endif</td></tr></table>
            @if($edit || !empty($v['project']))<table class="row"><tr><td class="k">{{ $qt['project_label'] }}</td><td {{ $ed('offer.project', 'اسم المشروع') }}>{{ $v['project'] }}</td></tr></table>@endif
            @if($edit || !empty($v['area']))<table class="row"><tr><td class="k">{{ $qt['area_label'] }}</td><td><span {{ $ed('offer.area', 'المساحة') }}>{{ $v['area'] }}</span> م²</td></tr></table>@endif
            @if($qt['greeting'])<p class="c">{{ $qt['greeting'] }}</p>@endif
            @if($edit)<p {{ $ed('description', $qt['intro'] ?: 'وصف عام للعرض', 'multi') }}></p>@elseif($intro)<p>{!! nl2br(e($intro)) !!}</p>@endif
        </div></div>

        @if($edit || $hasWorks)
            <div class="card"><h2>{{ $qt['description_title'] }}</h2><div class="body">
                <p>{{ $qt['components_title'] }}</p>
                <ul @if($edit) data-slot="sections" @endif>
                    @if($qt['drawing_line'])<li>{{ $qt['drawing_line'] }}</li>@endif
                    @if($edit || !empty($v['works_3d']))<li>{{ $qt['works_3d_title'] }} وتشمل:<ul {{ $ed('offer.works_3d', 'أعمال 3D — كل سطر بند', 'list') }}>@foreach($v['works_3d'] as $l)<li>{{ $l }}</li>@endforeach</ul></li>@endif
                    @if($edit || !empty($v['works_interior']))<li>{{ $qt['works_interior_title'] }} ويشمل:<ul {{ $ed('offer.works_interior', 'أعمال التصميم الداخلي — كل سطر بند', 'list') }}>@foreach($v['works_interior'] as $l)<li>{{ $l }}</li>@endforeach</ul></li>@endif
                    @foreach($v['sections'] ?? [] as $s)<li>{{ $s['title'] }}<ul>@foreach($s['lines'] as $l)<li>{{ $l }}</li>@endforeach</ul></li>@endforeach
                </ul>
            </div></div>
        @endif
        @if($edit || !empty($v['scope']))
            <div class="card"><h2>{{ $qt['scope_title'] }}</h2><div class="body">
                {{-- الأرقام المكتوبة في النص تُحذف حتى لا يتكرر الترقيم --}}
                <ol {{ $ed('offer.scope', 'نطاق الأعمال — كل سطر بند', 'list') }}>@foreach($v['scope'] as $l)<li>{{ preg_replace('/^\s*\d+\s*[.\-)]\s*/u', '', $l) }}</li>@endforeach</ol>
            </div></div>
        @endif

        <div class="card"><h2>{{ $qt['financial_title'] }}</h2><div class="body">
            @if($edit)<div data-slot="items"></div>@endif
            <p>{{ $qt['cost_label'] }} <b @if($edit) data-total @endif>{{ $v['total'] ?? number_format($total) }}</b>@if($edit) <span class="edit-only">(ويُكتب بالحروف عند الطباعة)</span><span data-permeter></span>@endif<!-- -->@if($words) ({{ $words }}) @endif @if($area > 0)، وتم تقديرها طبقاً لسعر المتر {{ number_format($total / $area, 2) }} {{ $cur }}@endif.</p>
            @if($edit || !empty($v['duration']))<p>{{ $qt['duration_prefix'] }} <span {{ $ed('offer.duration', 'مدة التنفيذ') }}>{{ $v['duration'] }}</span> {{ $qt['duration_suffix'] }}</p>@endif
        </div></div>
        @foreach(['payment' => 'payment_title', 'notes' => 'notes_title'] as $key => $title)
            @if($edit || !empty($v[$key]))
                <div class="card"><h2>{{ $qt[$title] }}</h2><div class="body">
                    <ul {{ $ed($key === 'notes' ? 'notes' : 'offer.payment', $qt[$title].' — كل سطر بند', 'list') }}>@foreach($v[$key] as $l)<li>{{ $l }}</li>@endforeach</ul>
                </div></div>
            @endif
        @endforeach

        <table class="end" width="100%"><tr>@if($edit)<td><div {{ $ed('offer.closing', 'ختام العرض (فارغ = النص الافتراضي)', 'multi') }}></div></td>@else<td>@foreach($offer_view['closing'] as $line){{ $line }}<br>@endforeach</td>@endif</tr></table>
        <table class="sign"><tr><td><span>{{ $qt['sign_left'] }}</span></td><td><span>{{ $qt['sign_right'] }}</span></td></tr></table>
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
