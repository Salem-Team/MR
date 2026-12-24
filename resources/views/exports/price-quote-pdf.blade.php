@php
    $navy = '#1f2d4d';
    $v = $offer_view ?? [];
    $logo_data_uri = $logo_data_uri ?? \App\Support\Pdf\PdfExportHelper::logoDataUri();
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>@arabic('عرض سعر') {{ $quote_number }}</title>
    <style nonce="{{ csp_nonce() }}">
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssForDompdf() !!}
        * { box-sizing: border-box; }
        body { font-family: 'Amiri', 'DejaVu Sans', sans-serif; margin: 0; padding: 24px 30px; color: {{ $navy }}; direction: rtl; font-size: 12px; line-height: 1.5; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; text-align: right; }
        .title { text-align: center; font-size: 26px; font-weight: bold; margin: 6px 0; }
        .pill { text-align: center; margin-bottom: 10px; }
        .pill span { background: #dfe5ee; padding: 4px 24px; font-size: 15px; font-weight: bold; }
        .info td { background: #fff; border: 1px solid #dde3ec; padding: 7px 8px; font-weight: bold; font-size: 11px; }
        .card { width: 100%; border: 1px solid #dde3ec; margin-top: 10px; }
        .card-h { background: #eef2f7; padding: 6px 10px; font-size: 14px; font-weight: bold; }
        .card-b { padding: 6px 12px 8px; }
        .gap { width: 10px; }
        .total { background: {{ $navy }}; color: #fff; text-align: center; font-size: 24px; font-weight: bold; padding: 8px 16px; }
        .sign td { width: 40%; border-top: 1px solid {{ $navy }}; text-align: center; font-weight: bold; padding-top: 4px; }
        .sign { margin-top: 18mm; }
        .num { background: #e3e8f0; text-align: center; font-weight: bold; width: 24px; }
    </style>
</head>
<body>
@if(!empty($logo_data_uri))<img src="{{ $logo_data_uri }}" alt="" style="max-height:52px;max-width:170px;" />@endif
<div class="title">@arabic($qt['title'])</div>
@if(!empty($v['subtitle']))<div class="pill"><span>{{ $v['subtitle'] }}</span></div>@endif

<table class="info"><tr>
    <td>@if(!empty($v['city'])){{ $v['city'] }} : @endif{{ $v['date'] ?? '' }}</td>
    @if(!empty($v['project']))<td>@arabic($qt['project_label']) : {{ $v['project'] }}</td>@endif
    <td>@arabic($qt['owner_label']) : {{ $v['owner'] ?? $client_name }}</td>
    @if(!empty($v['area']))<td>@arabic($qt['area_label']) : {{ $v['area'] }} @arabic('م²')</td>@endif
</tr></table>

@if(!empty($description))
<table class="card"><tr><td class="card-h">@arabic($qt['description_title'])</td></tr><tr><td class="card-b">{{ $description }}</td></tr></table>
@endif

@if(!empty($v['works_3d']) || !empty($v['works_interior']))
<table style="margin-top:0"><tr>
    @if(!empty($v['works_3d']))
    <td style="width:50%"><table class="card"><tr><td class="card-h">@arabic($qt['works_3d_title'])</td></tr>
        <tr><td class="card-b">@foreach($v['works_3d'] as $l)<div>&bull; {{ $l }}</div>@endforeach</td></tr></table></td>
    <td class="gap"></td>
    @endif
    @if(!empty($v['works_interior']))
    <td style="width:50%"><table class="card"><tr><td class="card-h">@arabic($qt['works_interior_title'])</td></tr>
        <tr><td class="card-b">@foreach($v['works_interior'] as $l)<div>&bull; {{ $l }}</div>@endforeach</td></tr></table></td>
    @endif
</tr></table>
@endif

@foreach($v['sections'] ?? [] as $s)
<table class="card"><tr><td class="card-h">@arabic($s['title'])</td></tr><tr><td class="card-b">@foreach($s['lines'] as $l)<div>&bull; {{ $l }}</div>@endforeach</td></tr></table>
@endforeach

@if(!empty($v['scope']))
<table class="card"><tr><td class="card-h">@arabic($qt['scope_title'])</td></tr>
<tr><td class="card-b"><table>@foreach($v['scope'] as $n => $l)<tr><td style="padding:4px 0;border-bottom:1px solid #e6ebf2">{{ $l }}</td><td class="num">{{ $n + 1 }}</td></tr>@endforeach</table></td></tr></table>
@endif

<table class="card"><tr><td class="card-h">@arabic($qt['financial_title'])</td></tr>
<tr><td class="card-b"><table><tr>
    <td>
        <div style="font-size:13px;margin-bottom:4px">@arabic($qt['cost_label'])</div>
        @if(!empty($v['duration']))<div>@arabic($qt['duration_prefix']) {{ $v['duration'] }} @arabic($qt['duration_suffix'])</div>@endif
    </td>
    <td style="width:170px"><div class="total">{{ $v['total'] ?? number_format($total) }}</div></td>
</tr></table></td></tr></table>

@if(!empty($v['payment']) || !empty($v['notes']))
<table style="margin-top:0"><tr>
    @if(!empty($v['payment']))
    <td style="width:50%"><table class="card"><tr><td class="card-h">@arabic($qt['payment_title'])</td></tr>
        <tr><td class="card-b">@foreach($v['payment'] as $l)<div>&bull; {{ $l }}</div>@endforeach</td></tr></table></td>
    <td class="gap"></td>
    @endif
    @if(!empty($v['notes']))
    <td style="width:50%"><table class="card"><tr><td class="card-h">@arabic($qt['notes_title'])</td></tr>
        <tr><td class="card-b" style="font-size:11px">@foreach($v['notes'] as $l)<div>&bull; {{ $l }}</div>@endforeach</td></tr></table></td>
    @endif
</tr></table>
@endif

<div style="text-align:center;font-weight:bold;font-size:14px;margin:18px 0 26px">@arabic($qt['thanks'])</div>
<table class="sign"><tr><td>@arabic($qt['sign_left'])</td><td style="width:20%;border:0"></td><td>@arabic($qt['sign_right'])</td></tr></table>
</body>
</html>
