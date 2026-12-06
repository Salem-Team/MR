<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إشعار بدين مستحق</title>
    <style nonce="{{ csp_nonce() }}">
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; direction: rtl; text-align: right; background: #f8f9fa; padding: 20px; line-height: 1.6; }
        .container { max-width: 600px; margin: 0 auto; background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
        .header { background: linear-gradient(135deg, #b91c1c 0%, #991b1b 100%); color: white; padding: 24px; text-align: center; }
        .header h1 { margin: 0; font-size: 22px; }
        .content { padding: 28px; }
        .info { background: #fef2f2; border-right: 4px solid #b91c1c; border-radius: 8px; padding: 16px; margin-bottom: 20px; }
        .row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #fee2e2; }
        .row:last-child { border-bottom: none; }
        .label { color: #6b7280; }
        .value { font-weight: 600; color: #111827; }
        .footer { background: #f9fafb; padding: 16px 28px; text-align: center; font-size: 12px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>إشعار بدين مستحق</h1>
            <p>السيد/ة {{ $clientName }}</p>
        </div>
        <div class="content">
            <p>نود إعلامكم بوجود مبلغ مستحق على ذمتكم ناتج عن إغلاق عهدة مالية مرتبطة بمشروع/ملف لديكم.</p>
            <div class="info">
                <div class="row">
                    <span class="label">المبلغ المستحق:</span>
                    <span class="value">{{ number_format($amount, 2) }} جنيه</span>
                </div>
                <div class="row">
                    <span class="label">تاريخ الاستحقاق:</span>
                    <span class="value">{{ $dueDate }}</span>
                </div>
                <div class="row">
                    <span class="label">رقم العهدة:</span>
                    <span class="value">{{ $custodyCode }}</span>
                </div>
            </div>
            <p>يرجى التواصل معنا لترتيب السداد أو في حال أي استفسار.</p>
        </div>
        <div class="footer">
            <p>{{ branding()->displayName() }} — {{ now()->format('Y-m-d H:i') }}</p>
        </div>
    </div>
</body>
</html>
