@php
    $brand = branding()->secondaryColor();
    $accent = branding()->primaryColor();
    $has = fn ($s) => in_array($s, $sections, true);
    $m = fn ($n) => number_format((float) $n, 2).' ج.م';
    $groups = collect($boq['items'])->groupBy('group_no');
    $t = $boq['totals'];
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>مقايسة {{ $boq['number'] }}</title>
<style>
    @page { size: A4; margin: 12mm; }
    body { font-family: 'DejaVu Sans', 'Segoe UI', Tahoma, Arial, sans-serif; direction: rtl; font-size: 11px; color: #1a1a1a; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    .hdr td { background: {{ $brand }}; color: #fff; padding: 12px 16px; }
    .hdr .name { font-size: 16px; font-weight: bold; }
    .hdr img { max-height: 54px; }
    .hdr .logo { background: #fff; width: 28%; text-align: center; border-bottom: 4px solid {{ $accent }}; }
    .hdr .conf { font-size: 9px; opacity: .85; margin-top: 3px; }
    .info th { background: #f1f5f9; color: {{ $brand }}; text-align: right; padding: 5px 8px; border: 1px solid #d5dedb; width: 14%; }
    .info td { width: 36%; }
    .gtot td { border-top: 2px solid {{ $brand }}; }
    .tot td:last-child { text-align: left; font-weight: bold; }
    .title { text-align: center; margin: 14px 0 8px; }
    .title h1 { font-size: 20px; color: {{ $brand }}; margin: 0; }
    .title div { color: #555; font-size: 12px; }
    .info td { border: 1px solid #d5dedb; padding: 5px 8px; vertical-align: top; }
    .items th { background: {{ $brand }}; color: #fff; padding: 6px 4px; border: 1px solid #fff; }
    .items td { border: 1px solid #d5dedb; padding: 5px 4px; text-align: center; }
    .items td.desc { text-align: right; }
    .items tr { page-break-inside: avoid; }
    .grp td { background: #e2e8f0; font-weight: bold; text-align: right; color: {{ $brand }}; }
    .gtot td { background: #f1f5f9; font-weight: bold; }
    .tot td { padding: 5px 8px; border: 1px solid #d5dedb; }
    .tot .final td { background: {{ $brand }}; color: #fff; font-weight: bold; font-size: 13px; }
    .notes { border: 1px solid #d5dedb; padding: 8px 12px; vertical-align: top; }
    .foot { background: #f1f5f9; margin-top: 16px; border-top: 3px solid {{ $brand }}; padding-top: 6px; text-align: center; color: #555; font-size: 10px; }
</style>
</head>
<body>
@if($has('company'))
<table class="hdr"><tr>
    <td class="logo">@if(!empty($logo_data_uri))<img src="{{ $logo_data_uri }}" alt="">@endif</td>
    <td style="text-align:right"><div class="name">{{ $texts['company_name'] }}</div><div>{{ $texts['company_tagline'] }}</div></td>
</tr></table>
@endif
<div class="title"><h1>{{ $texts['title'] }}</h1><div>{{ $texts['subtitle'] }}</div>@if(trim($texts['intro']) !== '')<p>{{ $texts['intro'] }}</p>@endif</div>
@if($has('project'))
<table class="info">
<tr><th>اسم المشروع</th><td>{{ $client['project_name'] }}</td><th>رقم المقايسة</th><td>{{ $boq['number'] }}</td></tr>
<tr><th>العميل</th><td>{{ $client['name'] }}</td><th>تاريخ المقايسة</th><td>{{ $boq['issued_at'] }}</td></tr>
<tr><th>الموقع</th><td>{{ $client['site'] }}</td><th>حالة المقايسة</th><td>{{ $boq['status'] === 'issued' ? 'نهائية' : 'مبدئية' }}</td></tr>
</table>
<br>
@endif
@if($has('items'))
<table class="items">
<thead><tr><th style="width:6%">م</th><th style="width:12%">كود البند</th><th>وصف الأعمال</th><th style="width:8%">الوحدة</th><th style="width:9%">الكمية</th><th style="width:14%">سعر الوحدة</th><th style="width:15%">الإجمالي</th></tr></thead>
<tbody>
@foreach($groups as $no => $items)
<tr class="grp"><td colspan="7">{{ $no }}. {{ $items[0]['group_name'] }}</td></tr>
@foreach($items as $n => $i)
<tr><td>{{ $no }}.{{ $n + 1 }}</td><td>{{ $i['code'] }}</td><td class="desc">{{ $i['description'] }}</td><td>{{ $i['unit'] }}</td><td>{{ rtrim(rtrim(number_format($i['qty'], 3), '0'), '.') }}</td><td>{{ number_format($i['unit_price'], 2) }}</td><td>{{ number_format($i['qty'] * $i['unit_price'], 2) }}</td></tr>
@endforeach
@if($has('group_totals'))
<tr class="gtot"><td colspan="6" style="text-align:right">إجمالي {{ $items[0]['group_name'] }}</td><td>{{ number_format($items->sum(fn ($i) => $i['qty'] * $i['unit_price']), 2) }}</td></tr>
@endif
@endforeach
</tbody></table>
<br>
@endif
<table><tr>
<td class="notes" style="width:55%">
    <b>ملاحظات</b><br>
    @foreach(preg_split('/\R/u', $texts['notes']) as $l)@if(trim($l) !== '')&bull; {{ trim($l) }}<br>@endif @endforeach
    @if(filled($boq['notes']))<br><b>ملاحظات إضافية</b><br>{!! nl2br(e($boq['notes'])) !!}@endif
</td>
<td style="width:3%"></td>
<td style="vertical-align:top">
<table class="tot">
<tr><td>إجمالي الأعمال</td><td>{{ $m($t['subtotal']) }}</td></tr>
@if($has('taxes'))
<tr><td>المصاريف الإدارية ({{ rtrim(rtrim(number_format($boq['admin_pct'], 2), '0'), '.') }}%)</td><td>{{ $m($t['admin']) }}</td></tr>
<tr><td>ضريبة القيمة المضافة ({{ rtrim(rtrim(number_format($boq['vat_pct'], 2), '0'), '.') }}%)</td><td>{{ $m($t['vat']) }}</td></tr>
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
