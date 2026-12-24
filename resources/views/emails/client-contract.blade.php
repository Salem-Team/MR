<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <title>العقد</title>
</head>
<body style="font-family: Tahoma, sans-serif; direction: rtl; text-align: right; line-height: 1.8;">
    <p>مرحباً {{ $contract->client?->name }}،</p>
    <p>مرفق مع هذه الرسالة العقد رقم {{ $contract->contract_number }} بصيغة PDF.</p>
    <p>{{ branding()->displayName() }}</p>
</body>
</html>
