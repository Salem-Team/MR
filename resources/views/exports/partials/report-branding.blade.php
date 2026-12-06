@php
    $brandColor = $primaryColor
        ?? (function_exists('branding') ? branding()->primaryColor() : null)
        ?? '#475569';
    $logoSrc = $logoDataUri
        ?? $logo_data_uri
        ?? \App\Support\Pdf\PdfExportHelper::logoDataUri();
    $resolvedCompany = $companyName
        ?? (function_exists('branding') ? branding()->displayName() : null)
        ?? config('export.company_name', 'Default Company');
    $resolvedTagline = $companyTagline ?? config('export.company_tagline');
    $forBrowserPrint = !empty($forBrowserPrint);
@endphp
<div class="export-branding" dir="rtl" style="display:flex;flex-direction:row;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:20px;padding:16px 18px 18px;background:linear-gradient(135deg,#f8fafc 0%,#ffffff 55%,#f1f5f9 100%);border-radius:12px;border:1px solid #e2e8f0;border-inline-start:5px solid {{ $brandColor }};box-shadow:0 1px 3px rgba(15,23,42,0.06);">
    <div style="display:flex;align-items:center;gap:14px;min-width:0;flex:1;">
        @if(!empty($logoSrc))
            <img src="{{ $logoSrc }}" alt="" style="max-height:56px;max-width:200px;object-fit:contain;flex-shrink:0;" />
        @endif
        <div style="text-align:right;min-width:0;">
            @if($forBrowserPrint)
                <div style="font-size:17px;font-weight:700;color:#0f172a;letter-spacing:0;line-height:1.3;">{{ $resolvedCompany }}</div>
                @if(!empty($resolvedTagline))
                    <div style="font-size:11px;color:#64748b;margin-top:6px;line-height:1.45;">{{ $resolvedTagline }}</div>
                @endif
            @else
                <div style="font-size:17px;font-weight:700;color:#0f172a;letter-spacing:0;line-height:1.3;">@arabicDompdf($resolvedCompany)</div>
                @if(!empty($resolvedTagline))
                    <div style="font-size:11px;color:#64748b;margin-top:6px;line-height:1.45;">@arabicDompdf($resolvedTagline)</div>
                @endif
            @endif
        </div>
    </div>
    <div style="text-align:end;font-size:9px;color:#64748b;white-space:nowrap;flex-shrink:0;border-inline-start:1px solid #e2e8f0;padding-inline-start:16px;align-self:center;">
        @if($forBrowserPrint)
            <div style="color:#94a3b8;">تاريخ التصدير</div>
        @else
            <div style="color:#94a3b8;">@arabicDompdf('تاريخ التصدير')</div>
        @endif
        <div style="font-weight:600;color:#334155;margin-top:4px;direction:ltr;unicode-bidi:embed;text-align:end;">{{ $generatedAt ?? now()->format('Y-m-d H:i') }}</div>
    </div>
</div>
