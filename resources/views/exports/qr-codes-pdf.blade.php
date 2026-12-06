@php
    $exportBrand = (function_exists('branding') ? branding()->primaryColor() : '#475569');
    $logo_data_uri = $logo_data_uri ?? \App\Support\Pdf\PdfExportHelper::logoDataUri();
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8">
  <style>
    {!! \App\Support\Pdf\PdfExportHelper::fontFaceCssForDompdf() !!}
    body {
      font-family: 'Amiri', DejaVu Sans, sans-serif;
      direction: rtl;
      color: #0f172a;
      font-size: 12px;
      line-height: 1.55;
      margin: 0;
      padding: 0;
    }
    .wrap {
      padding: 18px 20px;
    }
    .header {
      margin-bottom: 12px;
      border-bottom: 2px solid {{ $exportBrand }};
      padding-bottom: 10px;
    }
    .logo-img {
      max-height: 52px;
      max-width: 180px;
      object-fit: contain;
      display: block;
      margin-bottom: 8px;
    }
    .title {
      margin: 0;
      font-size: 20px;
      font-weight: 700;
      color: {{ $exportBrand }};
    }
    .meta {
      margin-top: 6px;
      font-size: 11px;
      color: #475569;
    }
    table {
      width: 100%;
      border-collapse: collapse;
      table-layout: fixed;
    }
    th, td {
      border: 1px solid #e2e8f0;
      padding: 7px 8px;
      vertical-align: top;
      word-break: normal;
      overflow-wrap: break-word;
    }
    th {
      background: {{ $exportBrand }};
      color: #fff;
      font-weight: 700;
      text-align: right;
    }
    .num {
      direction: ltr;
      text-align: left;
      font-variant-numeric: tabular-nums;
      white-space: nowrap;
    }
    .small {
      font-size: 11px;
      color: #334155;
    }
  </style>
</head>
<body>
  <div class="wrap">
    <div class="header">
      @if(!empty($logo_data_uri))
        <img src="{{ $logo_data_uri }}" alt="" class="logo-img" />
      @endif
      <h1 class="title">{{ $title ?? 'تقرير رموز QR' }}</h1>
      <div class="meta">
        <span>{{ $office_name ?? (function_exists('branding') ? branding()->displayName() : 'Default Company') }}</span>
        <span> - </span>
        <span>عدد السجلات: {{ (int) ($count ?? 0) }}</span>
        <span> - </span>
        <span>وقت التصدير: {{ $generatedAt ?? now()->format('Y-m-d H:i') }}</span>
      </div>
    </div>

    <table>
      <thead>
        <tr>
          <th style="width: 16%">العنوان</th>
          <th style="width: 10%">النوع</th>
          <th style="width: 10%">الحالة</th>
          <th style="width: 8%">المسح</th>
          <th style="width: 12%">تاريخ الإنشاء</th>
          <th style="width: 24%">المحتوى</th>
          <th style="width: 20%">رابط المسح</th>
        </tr>
      </thead>
      <tbody>
        @forelse(($rows ?? []) as $row)
          <tr>
            <td>{{ $row['title'] ?? '-' }}</td>
            <td>{{ $row['type'] ?? '-' }}</td>
            <td>{{ $row['status'] ?? '-' }}</td>
            <td class="num">{{ $row['scans'] ?? 0 }}</td>
            <td class="num">{{ $row['created_at'] ?? '-' }}</td>
            <td class="small">{{ $row['content'] ?? '-' }}</td>
            <td class="small">{{ $row['scan_url'] ?? '-' }}</td>
          </tr>
        @empty
          <tr>
            <td colspan="7" style="text-align:center;color:#64748b;padding:14px 8px;">
              لا توجد بيانات للتصدير
            </td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>
</body>
</html>
