<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <title>عرض السعر والعقد</title>
</head>
<body style="font-family: Tahoma, sans-serif; direction: rtl; text-align: right; line-height: 1.8;">
    <p>مرحباً {{ $quote->client_name }}،</p>
    <p>مرفق مع هذه الرسالة عرض السعر رقم {{ $quote->quote_number }} والعقد رقم {{ $contract->contract_number }} بصيغة PDF.</p>
    <p>إجمالي العرض: {{ number_format((float) $quote->total, 2) }} {{ $quote->currency }}</p>
    <p>{{ branding()->displayName() }}</p>
</body>
</html>
