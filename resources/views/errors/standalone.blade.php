@php
    /** @var string $pageTitle */
    /** @var string $heading */
    /** @var string $messageHtml */
    /** @var int $statusCode */
    /** @var string $variant error|warning|info|neutral */
    /** @var string|null $debugHtml */
    $appName = 'Default Company';
    $logoUrl = asset('branding/default-logo.svg');
    $faviconUrl = asset('branding/default-favicon.svg');
    $primaryColor = '#1180ee';
    $secondaryColor = '#0B2A6F';
    $accentColor = '#4AA3DF';
    try {
        if (function_exists('branding')) {
            $brand = branding();
            $appName = $brand->displayName();
            $logoUrl = $brand->logoLightUrl();
            $faviconUrl = $brand->faviconUrl();
            $primaryColor = $brand->primaryColor();
            $secondaryColor = $brand->secondaryColor();
            $accentColor = $brand->accentColor();
        }
    } catch (\Throwable) {
        // Keep the neutral local fallback when the application container is unavailable.
    }

    $gradients = [
        'error'   => "linear-gradient(135deg,{$secondaryColor} 0%,{$primaryColor} 70%,{$accentColor} 100%)",
        'warning' => 'linear-gradient(135deg,#b45309 0%,#d97706 100%)',
        'info'    => 'linear-gradient(135deg,#0369a1 0%,#0ea5e9 100%)',
        'neutral' => 'linear-gradient(135deg,#475569 0%,#64748b 100%)',
    ];
    $headerGradient = $gradients[$variant] ?? $gradients['error'];

    $icons = [
        'error'   => '<path d="M12 9v4M12 17h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>',
        'warning' => '<path d="M12 9v4M12 17h.01M10.268 3.867 2.803 18c-.184.55.22 1.133.732 1.133h16.93c.512 0 .916-.583.732-1.133L13.732 3.867a1 1 0 0 0-1.464 0Z" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>',
        'info'    => '<path d="M12 16v-4M12 8h.01M22 12c0 5.523-4.477 10-10 10S2 17.523 2 12 6.477 2 12 2s10 4.477 10 10Z" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>',
        'neutral' => '<path d="M12 16v-4M12 8h.01M22 12c0 5.523-4.477 10-10 10S2 17.523 2 12 6.477 2 12 2s10 4.477 10 10Z" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>',
    ];
    $iconPath = $icons[$variant] ?? $icons['error'];
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <title>{{ $pageTitle }} — {{ $appName }}</title>
    <link rel="icon" href="{{ $faviconUrl }}">
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=cairo:400,500,600,700&display=swap" crossorigin>
    <style>
        :root {
            --brand-primary: {{ $primaryColor }};
            --brand-secondary: {{ $secondaryColor }};
            --brand-accent: {{ $accentColor }};
            --surface: #f4f6fb;
            --card: #ffffff;
            --text: #0f172a;
            --muted: #64748b;
            --border: rgba(15,23,42,0.08);
            --shadow: 0 4px 24px rgba(11,42,111,0.1), 0 1px 4px rgba(15,23,42,0.06);
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --surface: #0c1222;
                --card: #151b2e;
                --text: #f1f5f9;
                --muted: #94a3b8;
                --border: rgba(241,245,249,0.1);
                --shadow: 0 4px 32px rgba(0,0,0,0.35);
            }
        }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Cairo', system-ui, sans-serif;
            background: var(--surface);
            color: var(--text);
            min-height: 100dvh;
            line-height: 1.65;
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }

        /* Background */
        .bg {
            position: fixed; inset: 0; z-index: 0; pointer-events: none; overflow: hidden;
        }
        .bg__orb {
            position: absolute; border-radius: 50%; filter: blur(56px);
        }
        .bg__orb--1 { width: 320px; height: 320px; top: 5%; right: 8%; background: rgba(11,42,111,0.2); opacity: .35; }
        .bg__orb--2 { width: 220px; height: 220px; bottom: 12%; left: 6%; background: rgba(59,130,246,0.16); opacity: .35; }

        /* Wrapper */
        .wrap {
            position: relative; z-index: 1;
            min-height: 100dvh;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            padding: 1.75rem 1rem 2.5rem;
        }

        /* Brand */
        .brand {
            display: inline-flex; align-items: center; gap: .7rem;
            text-decoration: none; color: var(--text);
            margin-bottom: 1.75rem;
            transition: opacity .2s;
        }
        .brand:hover { opacity: .82; }
        .brand img { height: 40px; width: auto; object-fit: contain; }
        .brand__name { font-size: 1.2rem; font-weight: 700; letter-spacing: -.02em; }

        /* Card */
        .card {
            width: 100%; max-width: 34rem;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 20px;
            box-shadow: var(--shadow);
            overflow: hidden;
            animation: card-in .42s cubic-bezier(.34,1.56,.64,1) both;
            transition: box-shadow .25s, border-color .25s;
        }
        .card:hover {
            box-shadow: 0 8px 40px rgba(11,42,111,0.14), 0 2px 8px rgba(15,23,42,0.06);
        }

        /* Header */
        .card__header {
            padding: 1.5rem 1.5rem 1.25rem;
            background: {!! $headerGradient !!};
            display: flex; align-items: flex-start; gap: 1rem;
            position: relative;
        }
        .card__icon-wrap {
            flex-shrink: 0;
            width: 52px; height: 52px;
            border-radius: 14px;
            background: rgba(255,255,255,.18);
            backdrop-filter: blur(8px);
            display: flex; align-items: center; justify-content: center;
            box-shadow: 0 2px 8px rgba(0,0,0,.12);
            animation: pulse 2.5s ease-in-out infinite;
        }
        .card__icon-wrap svg { display: block; color: #fff; }
        .card__header-text { flex: 1; min-width: 0; }
        .card__title {
            font-size: 1.15rem; font-weight: 700; line-height: 1.4;
            color: #fff; letter-spacing: -.01em;
        }
        @media (min-width: 480px) { .card__title { font-size: 1.3rem; } }
        .card__chip {
            position: absolute; top: 1rem; left: 1rem;
            display: inline-flex; align-items: center;
            padding: .28rem .7rem;
            background: rgba(255,255,255,.22);
            border-radius: 999px;
            font-size: .78rem; font-weight: 700; color: #fff;
            letter-spacing: .03em;
        }

        /* Body */
        .card__body { padding: 1.5rem; text-align: right; }
        .card__body p { font-size: .9375rem; color: var(--muted); margin-bottom: .75rem; line-height: 1.65; }
        .card__body p:last-child { margin-bottom: 0; }
        .card__body code {
            font-family: ui-monospace, monospace; font-size: .84em;
            background: rgba(11,42,111,.06); padding: .1em .36em;
            border-radius: .25rem; color: var(--text);
        }
        @media (prefers-color-scheme: dark) { .card__body code { background: rgba(255,255,255,.08); } }

        /* Callout */
        .callout {
            margin-top: 1rem; padding: .9rem 1.1rem;
            border-radius: .625rem;
            border: 1px solid var(--border);
            background: rgba(11,42,111,.04);
            text-align: right;
        }
        .callout--success { background: rgba(22,163,74,.08); border-color: rgba(22,163,74,.22); }
        .callout ul { margin: .5rem 0 0; padding-inline-start: 1.25rem; }
        .callout ul li { margin-bottom: .35rem; font-size: .9375rem; color: var(--muted); }

        /* Debug */
        .debug {
            margin-top: 1.1rem; padding: .75rem 1rem;
            background: rgba(11,42,111,.04); border: 1px solid var(--border);
            border-radius: .5rem; text-align: right;
        }
        .debug summary {
            cursor: pointer; list-style: none;
            font-size: .8125rem; font-weight: 600; color: var(--brand-secondary);
            padding: .4rem 0; user-select: none;
        }
        .debug summary::-webkit-details-marker { display: none; }
        .debug summary::before {
            content: '▸'; display: inline-block; margin-inline-end: .35rem;
            transition: transform .15s; color: var(--muted);
        }
        .debug[open] summary::before { transform: rotate(-90deg); }
        .debug__content {
            margin-top: .5rem; font-size: .75rem;
            color: var(--muted); word-break: break-word; white-space: pre-wrap;
        }

        /* Actions */
        .actions {
            display: flex; flex-wrap: wrap; gap: .6rem;
            justify-content: center;
            padding: 1.25rem 1.5rem 1.5rem;
            border-top: 1px solid var(--border);
        }
        .btn {
            display: inline-flex; align-items: center; justify-content: center;
            padding: .6rem 1.3rem; border-radius: .625rem;
            font-family: inherit; font-size: .9375rem; font-weight: 600;
            text-decoration: none; cursor: pointer; border: none;
            transition: background .15s, transform .1s, box-shadow .15s;
            min-height: 44px;
        }
        .btn:active { transform: scale(.98); }
        .btn--primary {
            background: var(--brand-primary); color: #fff;
            box-shadow: 0 2px 8px rgba(11,42,111,.25);
        }
        .btn--primary:hover { background: var(--brand-secondary); box-shadow: 0 4px 16px rgba(11,42,111,.35); }
        .btn--ghost {
            background: transparent; color: var(--brand-primary);
            border: 1px solid rgba(11,42,111,.2);
        }
        .btn--ghost:hover { background: rgba(11,42,111,.06); }
        @media (prefers-color-scheme: dark) {
            .btn--primary { background: #1e40af; }
            .btn--primary:hover { background: #1d4ed8; }
            .btn--ghost { border-color: rgba(147,197,253,.35); color: #93c5fd; }
            .btn--ghost:hover { background: rgba(147,197,253,.08); }
        }

        /* Footer */
        .foot { margin-top: 1.75rem; font-size: .8125rem; color: var(--muted); }

        /* Animations */
        @keyframes card-in {
            from { opacity: 0; transform: translateY(24px) scale(.97); }
            to   { opacity: 1; transform: translateY(0)   scale(1);    }
        }
        @keyframes pulse {
            0%,100% { box-shadow: 0 2px 8px rgba(0,0,0,.12); }
            50%      { box-shadow: 0 2px 18px rgba(255,255,255,.28); }
        }
        @media (prefers-reduced-motion: reduce) {
            .card, .card__icon-wrap { animation: none; }
        }
    </style>
</head>
<body>
    <div class="bg" aria-hidden="true">
        <div class="bg__orb bg__orb--1"></div>
        <div class="bg__orb bg__orb--2"></div>
    </div>
    <div class="wrap">
        <a href="{{ url('/') }}" class="brand">
            <img src="{{ $logoUrl }}" alt="{{ $appName }}" width="120" height="40" loading="eager">
            <span class="brand__name">{{ $appName }}</span>
        </a>

        <article class="card" role="main">
            <!-- Gradient header -->
            <div class="card__header">
                <div class="card__icon-wrap" aria-hidden="true">
                    <svg width="36" height="36" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        {!! $iconPath !!}
                    </svg>
                </div>
                <div class="card__header-text">
                    <h1 class="card__title">{{ $heading }}</h1>
                </div>
                <span class="card__chip">{{ $statusCode }}</span>
            </div>

            <!-- Body -->
            <div class="card__body">
                {!! $messageHtml !!}
            </div>

            @if(!empty($debugHtml))
            <div class="card__body" style="padding-top:0">
                <details class="debug">
                    <summary>تفاصيل تقنية</summary>
                    <div class="debug__content">{!! $debugHtml !!}</div>
                </details>
            </div>
            @endif

            <!-- Actions -->
            @if($actions ?? true)
            <div class="actions">
                <a href="{{ url('/') }}" class="btn btn--primary">العودة للرئيسية</a>
                <a href="{{ url('/login') }}" class="btn btn--ghost">تسجيل الدخول</a>
            </div>
            @endif
        </article>

        <p class="foot">{{ $appName }}</p>
    </div>
</body>
</html>
