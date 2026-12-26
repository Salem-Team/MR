<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>{{ $title ?? 'تقرير' }}</title>
    <style>
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssCairo() !!}
        :root {
            --ex-brand: {{ $primaryColor ?? (function_exists('branding') ? branding()->primaryColor() : '#475569') }};
            --ex-brand-soft: #e8f0fe;
            --ex-bg: #ffffff;
            --ex-surface: #f8fafc;
            --ex-border: #e2e8f0;
            --ex-text: #0f172a;
            --ex-muted: #64748b;
            --ex-table-head: linear-gradient(180deg, var(--ex-brand-soft) 0%, #f1f5f9 100%);
            --ex-row-alt: #f8fafc;
            --ex-chip-bg: #f1f5f9;
            --ex-brand-bar-bg: linear-gradient(135deg, #f8fafc 0%, #ffffff 55%, #f1f5f9 100%);
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --ex-brand-soft: rgba(28, 117, 188, 0.16);
                --ex-bg: #0f172a;
                --ex-surface: #1e293b;
                --ex-border: #334155;
                --ex-text: #f1f5f9;
                --ex-muted: #94a3b8;
                --ex-table-head: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
                --ex-row-alt: #1e293b;
                --ex-chip-bg: #334155;
                --ex-brand-bar-bg: linear-gradient(135deg, #1e293b 0%, #0f172a 55%, #020617 100%);
            }
        }
        body {
            font-family: 'CairoPdf', 'CairoPdfLatin', 'Segoe UI', Tahoma, Arial, sans-serif;
            margin: 0;
            padding: 22px;
            color: var(--ex-text);
            background: var(--ex-bg);
            direction: rtl;
            unicode-bidi: embed;
            line-height: 1.55;
        }
        .export-wrap {
            max-width: 1200px;
            margin: 0 auto;
        }
        .brand-bar {
            display: flex;
            flex-direction: row;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            padding: 14px 16px 16px;
            margin-bottom: 20px;
            background: var(--ex-brand-bar-bg);
            border-radius: 12px;
            border: 1px solid var(--ex-border);
            border-inline-start: 5px solid var(--ex-brand);
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
        }
        .brand-left { display: flex; align-items: center; gap: 14px; min-width: 0; }
        .brand-text { text-align: right; }
        .brand-text h2 {
            margin: 0;
            font-size: 1.1rem;
            color: var(--ex-brand);
            font-weight: 700;
        }
        .brand-text p { margin: 5px 0 0; font-size: 0.82rem; color: var(--ex-muted); }
        .meta {
            font-size: 0.78rem;
            color: var(--ex-muted);
            text-align: end;
            white-space: nowrap;
            flex-shrink: 0;
            padding-inline-start: 14px;
            border-inline-start: 1px solid var(--ex-border);
            align-self: center;
        }
        .meta strong {
            display: block;
            margin-top: 4px;
            font-size: 0.85rem;
            color: var(--ex-text);
            direction: ltr;
            unicode-bidi: embed;
            text-align: end;
        }
        h1 {
            margin: 0 0 16px;
            font-size: 1.35rem;
            text-align: center;
            color: var(--ex-brand);
            font-weight: 700;
        }
        .table-wrap {
            width: 100%;
            overflow-x: auto;
            border: 1px solid var(--ex-border);
            border-radius: 8px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.86rem;
            direction: rtl;
            table-layout: fixed;
            min-width: 960px;
        }
        th, td {
            border: 1px solid var(--ex-border);
            padding: 9px 10px;
            vertical-align: top;
            text-align: right;
            unicode-bidi: isolate;
            white-space: normal;
            word-break: normal;
            overflow-wrap: break-word;
        }
        td.num, th.num {
            direction: ltr;
            unicode-bidi: plaintext;
            text-align: center;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        td.date, th.date,
        td.datetime, th.datetime {
            direction: ltr;
            unicode-bidi: plaintext;
            text-align: center;
            white-space: nowrap;
            font-size: 0.8rem;
        }
        td.text-main {
            font-weight: 700;
        }
        th {
            background: var(--ex-table-head);
            font-weight: 700;
            color: var(--ex-text);
            border-bottom: 2px solid var(--ex-brand);
        }
        tbody tr:nth-child(even) td { background: var(--ex-row-alt); }
        .filters {
            font-size: 0.78rem;
            color: var(--ex-muted);
            margin-bottom: 14px;
            line-height: 1.65;
        }
        .filters span {
            display: inline-block;
            margin-inline-end: 8px;
            margin-bottom: 6px;
            padding: 5px 11px;
            background: var(--ex-chip-bg);
            border-radius: 8px;
            border: 1px solid var(--ex-border);
        }
        .footer {
            margin-top: 26px;
            font-size: 0.76rem;
            color: var(--ex-muted);
            text-align: center;
            padding-top: 14px;
            border-top: 1px solid var(--ex-border);
        }
        .export-empty {
            text-align: center;
            padding: 2.25rem 1rem;
            color: var(--ex-muted);
            font-size: 0.95rem;
            background: var(--ex-surface);
        }
        .export-empty strong {
            display: block;
            color: var(--ex-text);
            font-size: 1.05rem;
            margin-bottom: 0.35rem;
        }
        @media print {
            body { margin: 12px; padding: 12px; background: #fff !important; color: #0f172a !important; }
            :root {
                --ex-bg: #fff;
                --ex-text: #0f172a;
                --ex-muted: #64748b;
                --ex-border: #e2e8f0;
                --ex-surface: #f8fafc;
                --ex-row-alt: #f8fafc;
                --ex-chip-bg: #f1f5f9;
                --ex-table-head: linear-gradient(180deg, #e8f0fe 0%, #f1f5f9 100%);
                --ex-brand-bar-bg: linear-gradient(135deg, #f8fafc 0%, #ffffff 55%, #f1f5f9 100%);
            }
            .export-wrap { max-width: none; }
            a[href]:after { content: ''; }
        }
    </style>
</head>
<body>
<div class="export-wrap">
    <div class="brand-bar">
        <div class="brand-left">
            @if(!empty($logoUrl ?? null) || !empty($logoDataUri ?? null))
                <img src="{{ $logoUrl ?? $logoDataUri }}" alt="شعار {{ $companyName ?? (function_exists('branding') ? branding()->displayName() : config('export.company_name', 'Default Company')) }}" style="max-height:52px;max-width:180px;object-fit:contain;" />
            @endif
            <div class="brand-text">
                <h2>{{ $companyName ?? (function_exists('branding') ? branding()->displayName() : config('export.company_name', 'Default Company')) }}</h2>
                @if(!empty($companyTagline ?? config('export.company_tagline')))
                    <p>{{ $companyTagline ?? config('export.company_tagline') }}</p>
                @endif
            </div>
        </div>
        <div class="meta">
            <span>تاريخ التصدير</span>
            <strong>{{ $generatedAt ?? now()->format('Y-m-d H:i') }}</strong>
        </div>
    </div>

    <h1>{{ $title ?? 'تقرير' }}</h1>

    @if (!empty($filters))
        <div class="filters">
            @foreach ($filters as $key => $value)
                <span>
                    {{ is_string($key) ? $key : (string) $key }}:
                    @if (is_scalar($value) || $value === null)
                        {{ $value !== null && $value !== '' ? (string) $value : '—' }}
                    @else
                        {{ json_encode($value, JSON_UNESCAPED_UNICODE) }}
                    @endif
                </span>
            @endforeach
        </div>
    @endif

    <div class="table-wrap">
        <table>
            @if (!empty($columnWidths))
                <colgroup>
                    @foreach ($columnWidths as $width)
                        <col style="width: {{ $width }};">
                    @endforeach
                </colgroup>
            @endif
            <thead>
                <tr>
                    @foreach (($columns ?? []) as $colIndex => $column)
                        @php($headClass = $columnClasses[$colIndex] ?? '')
                        <th class="{{ $headClass }}">{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse (($rows ?? []) as $row)
                    <tr>
                        @foreach ($row as $colIndex => $cell)
                            @php($cellText = (string) ($cell ?? ''))
                            @php($cellClass = $columnClasses[$colIndex] ?? '')
                            @if ($cellClass === '')
                                @php($isNumericCell = preg_match('/^\s*[-+]?\d[\d\.,\s%EGPج\.م\/:-]*\s*$/u', $cellText) === 1)
                                @php($cellClass = $isNumericCell ? 'num' : '')
                            @endif
                            <td class="{{ $cellClass }}" @if(in_array($cellClass, ['date', 'datetime', 'num'], true)) dir="ltr" @endif>{{ $cellText }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td class="export-empty" colspan="{{ max(1, count($columns ?? [])) }}">
                            <strong>{{ __('exports.empty_state_title') }}</strong>
                            {{ __('exports.empty_state_body') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="footer">
        {{ $companyName ?? (function_exists('branding') ? branding()->displayName() : config('export.company_name', 'Default Company')) }}
        @if (!empty($footerNote ?? config('export.footer_note')))
            — {{ $footerNote ?? config('export.footer_note') }}
        @endif
    </div>
</div>

<script nonce="{{ csp_nonce() }}">
    window.addEventListener('load', function () {
        if (new URLSearchParams(location.search).get('autoprint') === '1') {
            window.print();
        }
    });
</script>
</body>
</html>
