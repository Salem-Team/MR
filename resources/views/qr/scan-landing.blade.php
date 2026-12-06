<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'QR' }}</title>
    <style>
        :root { color-scheme: light dark; }
        body {
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            margin: 0;
            padding: 1rem;
            background: #f3f4f6;
            color: #111827;
        }
        @media (prefers-color-scheme: dark) {
            body { background: #111827; color: #f9fafb; }
            .card { background: #1f2937; box-shadow: 0 4px 24px rgba(0,0,0,.35); }
            pre { background: #374151; color: #e5e7eb; }
            .hint { color: #9ca3af; }
        }
        .card {
            background: #fff;
            border-radius: 14px;
            padding: 1.25rem 1rem;
            max-width: 36rem;
            margin: 1.5rem auto;
            box-shadow: 0 6px 28px rgba(0,0,0,.08);
        }
        h1 {
            font-size: 1.15rem;
            font-weight: 600;
            margin: 0 0 0.75rem;
            line-height: 1.4;
        }
        .hint {
            font-size: 0.875rem;
            color: #6b7280;
            margin-bottom: 0.75rem;
            line-height: 1.5;
        }
        pre {
            white-space: pre-wrap;
            word-break: break-word;
            background: #f0f2f5;
            padding: 1rem;
            border-radius: 10px;
            font-size: 0.875rem;
            line-height: 1.55;
            margin: 0;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
    </style>
</head>
<body>
    <div class="card">
        @if (!empty($hint))
            <div class="hint">{{ $hint }}</div>
        @endif
        <h1>{{ $title ?? '—' }}</h1>
        <pre>{{ $body ?? '' }}</pre>
    </div>
</body>
</html>
