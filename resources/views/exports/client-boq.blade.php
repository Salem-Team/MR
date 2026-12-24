@php
    $brand = branding()->secondaryColor();
    $accent = branding()->primaryColor();
    $has = fn ($s) => in_array($s, $sections, true);
    $m = fn ($n) => number_format((float) $n, 2).' ج.م';
    $fmt = fn ($c, $v) => match ($c['type']) { 'money' => $v === '' ? '' : number_format((float) $v, 2), 'number' => $v === '' ? '' : rtrim(rtrim(number_format((float) $v, 3), '0'), '.'), default => $v };
    $t = $boq['totals'];
    $pct = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $lines = fn ($s) => array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $s) ?: [])));
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>مقايسة {{ $boq['number'] }}</title>
<style>
    {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssCairo() !!}
    @page { size: A4; margin: 10mm; }
    html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { font-family: 'CairoPdf', 'CairoPdfLatin', 'DejaVu Sans', Tahoma, sans-serif; direction: rtl; font-size: 11px; line-height: 1.6; color: #1f2023; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    .hdr td { background: {{ $brand }}; color: #fff; padding: 12px 16px; vertical-align: middle; }
    .hdr .co { border-right: 4px solid #c9a061; padding-right: 10px; }
    .hdr .name { font-size: 17px; font-weight: bold; }
    .hdr .tag { font-size: 10px; color: #e8e2d8; }
    .hdr .logo { width: 26%; text-align: left; }
    .hdr .logo img { max-height: 54px; max-width: 150px; background: #fff; padding: 6px; border-radius: 6px; }
    .title { text-align: center; margin: 12px 0; }
    .title h1 { font-size: 22px; margin: 0; }
    .bar { width: 90px; height: 3px; background: #c9a061; margin: 4px auto 6px; }
    .title div.sub { color: #6b6d72; font-size: 12px; }
    .title p { margin: 6px 0 0; }
    .card { border: 1px solid #e8e2d8; margin-bottom: 12px; }
    .info th, .info td { border: 1px solid #e8e2d8; padding: 5px 9px; text-align: right; vertical-align: top; }
    .info th { background: #f6f0e5; width: 14%; }
    .info td { width: 36%; }
    .sec { font-size: 13px; font-weight: bold; margin: 0 0 6px; border-right: 4px solid #c9a061; padding-right: 8px; }
    .items { margin-bottom: 12px; }
    .items th { background: {{ $brand }}; color: #fff; padding: 7px 4px; border-bottom: 3px solid #c9a061; font-size: 10.5px; }
    .items td { border: 1px solid #e8e2d8; padding: 5px 4px; text-align: center; }
    .items td.desc { text-align: right; }
    .items tr { page-break-inside: avoid; }
    .items tr.alt td { background: #fbfaf8; }
    .items tr.gtot td { background: #f6f0e5; font-weight: bold; }
    .sum { page-break-inside: avoid; }
    .sum > tbody > tr > td { vertical-align: top; }
    .notes { border: 1px solid #e8e2d8; background: #fbfaf8; padding: 8px 12px; }
    .notes h3 { font-size: 12.5px; margin: 0 0 4px; border-bottom: 1px solid #e8e2d8; padding-bottom: 3px; }
    .notes .li { margin-bottom: 2px; }
    .notes .li span { color: #b58a45; font-weight: bold; }
    .tot td { padding: 6px 10px; border: 1px solid #e8e2d8; }
    .tot td:last-child { text-align: left; font-weight: bold; white-space: nowrap; }
    .tot .final td { background: {{ $brand }}; color: #fff; font-weight: bold; font-size: 14px; border-top: 3px solid #c9a061; }
    .foot { background: #f3ecdf; margin-top: 14px; padding: 8px; text-align: center; font-size: 10px; page-break-inside: avoid; }
</style>
</head>
<body>
@if($has('company'))
<table class="hdr"><tr>
    <td style="text-align:right"><div class="co"><div class="name">{{ $texts['company_name'] }}</div><div class="tag">{{ $texts['company_tagline'] }}</div></div></td>
    <td class="logo">@if(!empty($logo_data_uri))<img src="{{ $logo_data_uri }}" alt="">@endif</td>
</tr></table>
@endif
<div class="title">
    <h1>{{ $texts['title'] }}</h1>
    <div class="bar"></div>
    <div class="sub">{{ $texts['subtitle'] }}</div>
    @if(trim($texts['intro']) !== '')<p>{{ $texts['intro'] }}</p>@endif
</div>
@if($has('project'))
<table class="info card">
<tr><th>كود العميل</th><td>{{ $client['code'] }}</td><th>رقم المقايسة</th><td>{{ $boq['number'] }}</td></tr>
<tr><th>اسم العميل</th><td>{{ $client['name'] }}</td><th>التاريخ</th><td>{{ $boq['issued_at'] }}</td></tr>
<tr><th>نوع العمل</th><td>{{ $client['work_type'] }}</td><th>اسم المشروع</th><td>{{ $client['project_name'] }}</td></tr>
<tr><th>اسم الموقع</th><td>{{ $client['site'] }}</td><th>المساحة</th><td>{{ $client['area'] }}</td></tr>
</table>
@endif
@if($has('items'))
<div class="sec">بنود الأعمال</div>
<table class="items">
<thead><tr>@foreach($cols as $c)<th>{{ $c['label'] }}</th>@endforeach</tr></thead>
<tbody>
@foreach($item_rows as $r)
<tr class="{{ $r['kind'] === 'gtot' ? 'gtot' : ($loop->even ? 'alt' : '') }}">@foreach($cols as $k => $c)<td class="{{ in_array($c['key'], ['description', 'sub_statement', 'notes', 'account'], true) ? 'desc' : '' }}">{{ $fmt($c, $r['cells'][$k]) }}</td>@endforeach</tr>
@endforeach
</tbody></table>
@endif
<table class="sum"><tr>
<td style="width:55%">
    <div class="notes">
        <h3>ملاحظات</h3>
        @foreach($lines($texts['notes']) as $l)<div class="li"><span>✓</span> {{ $l }}</div>@endforeach
        @if(filled($boq['notes']))<h3 style="margin-top:8px">ملاحظات إضافية</h3><div>{!! nl2br(e($boq['notes'])) !!}</div>@endif
    </div>
</td>
<td style="width:3%"></td>
<td>
<table class="tot">
<tr><td>إجمالي الأعمال</td><td>{{ $m($t['subtotal']) }}</td></tr>
@if($has('taxes'))
<tr><td>المصاريف الإدارية ({{ $pct($boq['admin_pct']) }}%)</td><td>{{ $m($t['admin']) }}</td></tr>
<tr><td>ضريبة القيمة المضافة ({{ $pct($boq['vat_pct']) }}%)</td><td>{{ $m($t['vat']) }}</td></tr>
@endif
@if($has('discount'))
<tr><td>الخصم</td><td>{{ $m($t['discount']) }}</td></tr>
@endif
<tr class="final"><td>الإجمالي النهائي</td><td>{{ $m($t['total']) }}</td></tr>
</table>
</td></tr></table>
@if($has('company'))
<div class="foot">{{ collect([$texts['footer_address'], $texts['footer_email'], $texts['footer_phone'], $texts['footer_website']])->filter(fn ($x) => trim($x) !== '')->implode(' | ') }}</div>
@endif
</body>
</html>
