@php
    $methods = ['cash' => 'نقدي', 'bank_transfer' => 'تحويل بنكي', 'instapay' => 'إنستاباي', 'credit_card' => 'بطاقة ائتمانية', 'cheque' => 'شيك', 'online' => 'دفع إلكتروني', 'custody' => 'على العهدة', 'other' => 'أخرى'];
    $fields = [
        $v['type'] === 'receipt' ? 'استلمنا من' : 'يُصرف إلى' => $v['party'],
        'مبلغ وقدره' => number_format($v['amount'], 2).' '.$v['currency'],
        'فقط (كتابةً)' => $words,
        'وذلك عن' => $v['reason'],
        'طريقة الدفع' => $methods[$v['method']] ?? $v['method'],
        'رقم الحساب / اسمه' => trim(($v['account_code'] ?? '').' '.($v['account_name'] ?? '')),
        'الحساب البنكي' => $v['bank_account'] ?? null,
        'مركز التكلفة' => $v['cost_center'] ?? null,
        'التحليل' => $v['analysis'] ?? null,
    ];
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $v['type_label'] }} {{ $v['code'] }}</title>
    <style>
        * { box-sizing: border-box; }
        @page { size: A4; margin: 8mm; }
        body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; margin: 0; padding: 16px; background: #f3f5f9; color: #1a1a1a; font-size: 13px; }
        .copy { max-width: 760px; margin: 0 auto 16px; background: #fff; border: 1px solid #333; border-radius: 8px; padding: 14px 18px; break-inside: avoid; }
        .head { display: flex; justify-content: space-between; align-items: center; gap: 12px; border-bottom: 2px solid #333; padding-bottom: 8px; }
        .logo { max-height: 44px; max-width: 150px; }
        h1 { margin: 0; font-size: 19px; text-align: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        td { border-bottom: 1px dotted #999; padding: 5px 4px; vertical-align: top; }
        td:first-child { width: 130px; font-weight: 700; }
        .signs { display: flex; justify-content: space-between; gap: 16px; margin-top: 34px; text-align: center; }
        .signs div { flex: 1; border-top: 1px solid #333; padding-top: 4px; }
        .void { color: #c00; font-weight: 800; text-align: center; margin-top: 6px; }
        .cut { max-width: 760px; margin: 0 auto 16px; border-top: 1px dashed #777; }
        @media print { body { background: #fff; padding: 0; } .copy, .cut { max-width: none; } }
    </style>
</head>
<body>
@foreach (['نسخة العميل', 'نسخة الشركة'] as $copyLabel)
    <div class="copy">
        <div class="head">
            <div>
                @if(!empty($logo_data_uri))<img src="{{ $logo_data_uri }}" alt="" class="logo"><br>@endif
                <strong>{{ $office_name }}</strong>
            </div>
            <div><h1>{{ $v['type_label'] }}</h1><div style="text-align:center">{{ $copyLabel }}</div></div>
            <div>
                <div>رقم السند: <strong dir="ltr">{{ $v['code'] }}</strong></div>
                <div>رقم الدفتر: <strong>{{ $v['book_number'] ?: '..........' }}</strong></div>
                <div>التاريخ: <strong dir="ltr">{{ $v['date'] }}</strong></div>
            </div>
        </div>
        @if($v['cancelled'])<div class="void">سند ملغى</div>@endif
        <table>
            @foreach ($fields as $label => $value)
                <tr><td>{{ $label }}</td><td>{{ $value ?: '' }}</td></tr>
            @endforeach
        </table>
        <div class="signs">
            <div>{{ $v['type'] === 'receipt' ? 'المسلِّم' : 'المستلم' }}</div>
            <div>المحاسب</div>
            <div>المدير</div>
        </div>
    </div>
    @if ($loop->first)<div class="cut"></div>@endif
@endforeach
@if(!empty($autoprint))
<script nonce="{{ csp_nonce() }}">
window.addEventListener('load', function () { setTimeout(function(){ window.print() }, 200) })
</script>
@endif
</body>
</html>
