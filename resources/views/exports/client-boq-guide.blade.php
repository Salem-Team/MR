<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>دليل الحسابات للمشروع</title>
<style>
    @page { size: A4 landscape; margin: 10mm; }
    body { font-family: 'DejaVu Sans', 'Segoe UI', Tahoma, Arial, sans-serif; direction: rtl; font-size: 10px; color: #1a1a1a; }
    h1 { font-size: 16px; color: {{ branding()->secondaryColor() }}; margin: 0 0 4px; }
    .hdr { margin: 0; } .hdr td { background: {{ branding()->secondaryColor() }}; color: #fff; padding: 8px 14px; border: 0; text-align: right; }
    .hdr td.logo { background: #fff; width: 22%; text-align: center; border-bottom: 4px solid {{ branding()->primaryColor() }}; }
    .hdr img { max-height: 46px; }
    .conf { border: 2px solid #b3261e; color: #b3261e; font-weight: bold; text-align: center; padding: 4px; margin: 8px 0; font-size: 12px; }
    tr:nth-child(even) td { background: #f1f5f9; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th { background: {{ branding()->secondaryColor() }}; color: #fff; padding: 5px 3px; border: 1px solid #fff; }
    td { border: 1px solid #d5dedb; padding: 4px 3px; text-align: center; }
</style>
</head>
<body>
<table class="hdr"><tr>
    <td class="logo">@if(!empty($logo_data_uri))<img src="{{ $logo_data_uri }}" alt="">@endif</td>
    <td><div style="font-size:15px;font-weight:bold">{{ $office_name ?? '' }}</div><div>دليل الحسابات للمشروع - {{ $client['name'] }}</div></td>
</tr></table>
<div class="conf">داخلي - سري : للاستخدام الداخلي فقط، لا يُرسل للعميل</div>
<table>
<thead><tr>@foreach($heads as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
<tbody>@foreach($rows as $r)<tr>@foreach($r as $c)<td>{{ $c }}</td>@endforeach</tr>@endforeach</tbody>
</table>
</body>
</html>
