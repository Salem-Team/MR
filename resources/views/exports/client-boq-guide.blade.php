<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>دليل الحسابات للمشروع</title>
<style>
    @page { size: A4 landscape; margin: 10mm; }
    body { font-family: 'DejaVu Sans', 'Segoe UI', Tahoma, Arial, sans-serif; direction: rtl; font-size: 10px; color: #1a1a1a; }
    h1 { font-size: 16px; color: #0f5c4c; margin: 0 0 4px; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th { background: #0f5c4c; color: #fff; padding: 5px 3px; border: 1px solid #fff; }
    td { border: 1px solid #d5dedb; padding: 4px 3px; text-align: center; }
</style>
</head>
<body>
<h1>دليل الحسابات للمشروع</h1>
<div>{{ $client['name'] }} - للاستخدام الداخلي فقط</div>
<table>
<thead><tr>@foreach($heads as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
<tbody>@foreach($rows as $r)<tr>@foreach($r as $c)<td>{{ $c }}</td>@endforeach</tr>@endforeach</tbody>
</table>
</body>
</html>
