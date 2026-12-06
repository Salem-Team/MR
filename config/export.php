<?php

declare(strict_types=1);

return [
    /**
     * عند الفراغ: إذا كان queue الافتراضي sync يُستخدم اتصال background (إن وُجد) لتصدير التقارير حتى لا يعلق طلب HTTP.
     * عيّن false أو sync لتعطيل ذلك. قيمة صريحة مثل database/redis لفرض اتصال.
     */
    'heavy_job_connection' => env('EXPORT_HEAVY_QUEUE_CONNECTION'),

    'company_name' => env('EXPORT_COMPANY_NAME', env('BRAND_WEBSITE_TITLE', env('APP_NAME', 'Default Company'))),
    'company_tagline' => env('EXPORT_COMPANY_TAGLINE', ''),
    /** Public path relative to public/ (e.g. branding/default-logo.svg). Uses the neutral development logo by default. */
    'logo_public_path' => env('EXPORT_LOGO_PUBLIC_PATH', env('BRAND_LOGO_LIGHT', 'branding/default-logo.svg')),
    'primary_hex' => env('EXPORT_PRIMARY_HEX', env('BRAND_PRIMARY_COLOR', '#1180ee')),
    'export_prefix' => env('BRAND_EXPORT_PREFIX', 'EXPORT'),
    'footer_note' => env('EXPORT_FOOTER_NOTE', ''),
    /**
     * Max rows per structured list export (CSV/XLSX/PDF/Print).
     * Keep this higher than UI pagination to avoid incomplete exports.
     */
    'structured_list_max_rows' => (int) env('EXPORT_STRUCTURED_LIST_MAX_ROWS', 5000),
    /**
     * PDF فوري للقوائم المهيكلة: إذا كان عدد الصفوف ≤ هذا الحد يُرجَع الملف مباشرة بدون طابور.
     */
    'sync_pdf_max_rows' => (int) env('EXPORT_SYNC_PDF_MAX_ROWS', 2000),
    /**
     * عند false (الافتراضي): نمرّر نص UTF-8 العربي كما هو مع خط Amiri وـ RTL في DomPDF.
     * عند true: يُستدعي ArPHP utf8Glyphs — قد يسبب تكرار الربط/انعكاساً مع خطوط تدعم OpenType.
     */
    'pdf_arabic_glyph_reshape' => (bool) env('EXPORT_PDF_ARABIC_GLYPH_RESHAPE', false),

    /**
     * محرك Chromium لتوليد PDF بجودة المتصفح من قوالب الطباعة
     * (DomPDF يبقى خطة بديلة تلقائية عند أي فشل).
     */
    'chromium_pdf_enabled' => (bool) env('EXPORT_CHROMIUM_PDF', true),
    /** مسار chrome/chromium. فارغ = البحث في المسارات الشائعة. */
    'chromium_binary' => env('EXPORT_CHROMIUM_BINARY', ''),
    /** مهلة توليد الـ PDF بالثواني */
    'chromium_timeout' => (int) env('EXPORT_CHROMIUM_TIMEOUT', 60),
];
