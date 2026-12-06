<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>@arabicDompdf($title ?? 'تقرير')</title>
    <style nonce="{{ csp_nonce() }}">
        {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssForDompdf() !!}
        :root {
            --export-brand: {{ $primaryColor ?? (function_exists('branding') ? branding()->primaryColor() : '#475569') }};
            --export-brand-soft: #e8f0fe;
            --export-text: #0f172a;
            --export-muted: #64748b;
            --export-border: #e2e8f0;
            --export-row-alt: #f8fafc;
        }
        body {
            font-family: 'Amiri', 'DejaVu Sans', serif;
            direction: rtl;
            unicode-bidi: embed;
            text-align: right;
            color: var(--export-text);
            font-size: 10px;
            margin: 10px 14px 18px;
            line-height: 1.45;
            background: #fff;
        }
        h1 {
            font-size: 16px;
            margin: 2px 0 12px 0;
            text-align: center;
            color: var(--export-brand);
            font-weight: 700;
            letter-spacing: 0.02em;
        }
        .meta {
            font-size: 9px;
            color: #475569;
            margin-bottom: 10px;
            text-align: right;
            line-height: 1.55;
        }
        .meta .filters span {
            display: inline-block;
            margin-inline-end: 6px;
            margin-bottom: 4px;
            padding: 3px 8px;
            background: #f8fafc;
            border-radius: 6px;
            border: 1px solid var(--export-border);
        }
        .table-wrap {
            width: 100%;
            overflow: hidden;
            border: 1px solid var(--export-border);
            border-radius: 8px;
        }
        table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            margin-top: 0;
            direction: rtl;
        }
        th, td {
            border: 1px solid var(--export-border);
            padding: 6px 7px;
            vertical-align: top;
            text-align: right;
            unicode-bidi: isolate;
        }
        th {
            background: linear-gradient(180deg, var(--export-brand-soft) 0%, #f1f5f9 100%);
            font-weight: 700;
            font-size: 8.5px;
            color: #0f172a;
            border-bottom: 2px solid var(--export-brand);
            line-height: 1.35;
            white-space: normal;
            word-break: normal;
        }
        td {
            font-size: 8.5px;
            line-height: 1.4;
            overflow-wrap: break-word;
            word-break: normal;
            white-space: normal;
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
            font-size: 8px;
            line-height: 1.3;
            letter-spacing: 0;
        }
        td.text-main {
            font-weight: 700;
            font-size: 8.5px;
            line-height: 1.45;
        }
        tbody tr:nth-child(even) td {
            background: var(--export-row-alt);
        }
        .export-empty {
            text-align: center;
            padding: 18px 12px;
            color: var(--export-muted);
            font-size: 10px;
            background: #f8fafc;
        }
        .export-empty strong {
            display: block;
            color: var(--export-text);
            font-size: 11px;
            margin-bottom: 6px;
        }
        .footer {
            margin-top: 14px;
            padding-top: 10px;
            border-top: 1px solid var(--export-border);
            font-size: 8px;
            color: var(--export-muted);
            text-align: center;
        }
    </style>
</head>
<body>
    @include('exports.partials.report-branding', [
        'generatedAt' => $generatedAt ?? system_datetime(now()),
        'companyName' => $companyName ?? (function_exists('branding') ? branding()->displayName() : config('export.company_name', 'Default Company')),
        'companyTagline' => $companyTagline ?? config('export.company_tagline'),
        'primaryColor' => $primaryColor ?? (function_exists('branding') ? branding()->primaryColor() : '#475569'),
        'logoDataUri' => $logoDataUri ?? null,
        'forBrowserPrint' => false,
    ])
    <h1>@arabicDompdf($title ?? 'تقرير')</h1>
    <div class="meta">
        @if (!empty($filters))
            <div class="filters">
                @foreach ($filters as $key => $value)
                    <span>
                        @arabicDompdf(is_string($key) ? $key : (string) $key):
                        @if (is_scalar($value) || $value === null)
                            @arabicDompdf($value !== null && $value !== '' ? (string) $value : '—')
                        @else
                            @arabicDompdf(json_encode($value, JSON_UNESCAPED_UNICODE))
                        @endif
                    </span>
                @endforeach
            </div>
        @endif
    </div>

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
                        <th class="{{ $headClass }}">@arabicDompdf($column)</th>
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
                            <td class="{{ $cellClass }}">
                                @if (in_array($cellClass, ['date', 'datetime', 'num'], true))
                                    {{ $cellText }}
                                @else
                                    @arabicDompdf($cellText)
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td class="export-empty" colspan="{{ max(1, count($columns ?? [])) }}">
                            <strong>@arabicDompdf(__('exports.empty_state_title'))</strong>
                            @arabicDompdf(__('exports.empty_state_body'))
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="footer">
        @arabicDompdf($companyName ?? (function_exists('branding') ? branding()->displayName() : config('export.company_name', 'Default Company')))
        @if (!empty($footerNote ?? config('export.footer_note')))
            — @arabicDompdf($footerNote ?? config('export.footer_note'))
        @endif
    </div>
</body>
</html>
