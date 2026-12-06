<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>عقد - {{ $contract->contract_number }}</title>
    <style nonce="{{ csp_nonce() }}">
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            direction: rtl;
            text-align: right;
            background-color: #f8f9fa;
            padding: 20px;
            line-height: 1.6;
        }
        .container {
            max-width: 600px;
            margin: 0 auto;
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .header {
            background: linear-gradient(135deg, #6366f1 0%, #4338ca 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        .header h1 {
            margin: 0;
            font-size: 24px;
            font-weight: 600;
        }
        .header p {
            margin: 10px 0 0;
            opacity: 0.9;
        }
        .content {
            padding: 30px;
        }
        .contract-info {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .contract-info h3 {
            margin: 0 0 15px;
            color: #374151;
            font-size: 16px;
        }
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #e5e7eb;
        }
        .info-row:last-child {
            border-bottom: none;
        }
        .label {
            color: #6b7280;
            font-size: 14px;
        }
        .value {
            font-weight: 600;
            color: #111827;
        }
        .message-box {
            background: #eff6ff;
            border-right: 4px solid #6366f1;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .message-box p {
            margin: 0;
            color: #374151;
        }
        .footer {
            background: #f9fafb;
            padding: 20px 30px;
            text-align: center;
            font-size: 12px;
            color: #6b7280;
        }
        .attachment-note {
            background: #ecfdf5;
            border: 1px dashed #10b981;
            border-radius: 8px;
            padding: 15px;
            text-align: center;
            color: #065f46;
        }
        .attachment-note strong {
            display: block;
            margin-bottom: 5px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📄 نسخة من العقد</h1>
            <p>{{ $contract->subject }}</p>
        </div>
        
        <div class="content">
            @if($customMessage)
            <div class="message-box">
                <p>{{ $customMessage }}</p>
            </div>
            @endif
            
            <div class="contract-info">
                <h3>📋 تفاصيل العقد</h3>
                <div class="info-row">
                    <span class="label">رقم العقد:</span>
                    <span class="value">{{ $contract->contract_number }}</span>
                </div>
                <div class="info-row">
                    <span class="label">الموضوع:</span>
                    <span class="value">{{ $contract->subject }}</span>
                </div>
                <div class="info-row">
                    <span class="label">العميل:</span>
                    <span class="value">{{ $contract->client?->name ?? $contract->client?->company ?? 'غير محدد' }}</span>
                </div>
                <div class="info-row">
                    <span class="label">قيمة العقد:</span>
                    <span class="value">{{ number_format($contract->value, 2) }} {{ $contract->currency }}</span>
                </div>
                <div class="info-row">
                    <span class="label">تاريخ البدء:</span>
                    <span class="value">{{ $contract->start_date?->format('Y-m-d') ?? '-' }}</span>
                </div>
                <div class="info-row">
                    <span class="label">تاريخ الانتهاء:</span>
                    <span class="value">{{ $contract->end_date?->format('Y-m-d') ?? '-' }}</span>
                </div>
            </div>
            
            <div class="attachment-note">
                <strong>📎 مرفق مع الإيميل</strong>
                نسخة PDF من العقد مرفقة مع هذا الإيميل.
            </div>
        </div>
        
        <div class="footer">
            <p>تم إرسال هذا الإيميل من نظام {{ branding()->displayName() }}</p>
            <p>{{ now()->format('Y-m-d H:i') }}</p>
        </div>
    </div>
</body>
</html>
