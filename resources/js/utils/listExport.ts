import { CRM_FINANCE_EXPORT_QUEUED_EVENT } from '@/constants/crm-events'

/**
 * تصدير القوائم المهيكلة: PDF (طابور)، Excel (xlsx)، CSV، طباعة (HTML).
 * ودوال مساعدة لتقارير تعتمد باراميترات مخصّصة (بدون حقل format الموحّد).
 */
export type ListExportFormat = 'pdf' | 'excel' | 'csv' | 'print'

export type ExportQueryVal = string | number | undefined | null | boolean | Array<string | number>

function appendExportQueryParams(params: URLSearchParams, query: Record<string, ExportQueryVal>): void {
  for (const [key, raw] of Object.entries(query)) {
    if (raw === undefined || raw === null || raw === '')
      continue
    if (Array.isArray(raw)) {
      for (const item of raw) {
        if (item === undefined || item === null || item === '')
          continue
        params.append(`${key}[]`, String(item))
      }
      continue
    }
    params.append(key, String(raw))
  }
}

/** سلسلة استعلام جاهزة (تخطي القيم الفارغة، ودعم المصفوفات كـ key[]). */
export function buildExportQueryString(query: Record<string, ExportQueryVal>): string {
  const params = new URLSearchParams()
  appendExportQueryParams(params, query)
  return params.toString()
}

function mergeUrlWithQuery(path: string, queryString: string): string {
  if (!queryString)
    return path
  const sep = path.includes('?') ? '&' : '?'
  return `${path}${sep}${queryString}`
}

function readXsrfToken(): string | null {
  if (typeof document === 'undefined')
    return null
  const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)
  if (!m?.[1])
    return null
  try {
    return decodeURIComponent(m[1])
  }
  catch {
    return m[1]
  }
}

/** رمز CSRF من meta (يتوافق مع VerifyCsrfToken مع حقل _token) */
function readCsrfMetaToken(): string | null {
  if (typeof document === 'undefined')
    return null
  const el = document.querySelector('meta[name="csrf-token"]')
  const c = el?.getAttribute('content')
  return c && c.trim() !== '' ? c.trim() : null
}

/** بادئة Laravel من الخادم (مجلد فرعي). لا تُستبدل بـ Vite BASE_URL — غالبًا `/build/` للأصول فقط. */
function readCrmAppBasePath(): string {
  if (typeof document === 'undefined')
    return ''
  const el = document.querySelector('meta[name="crm-app-base-path"]')
  const v = el?.getAttribute('content')?.trim()
  if (!v)
    return ''
  return v.replace(/\/$/, '')
}

/**
 * مسار POST لتصدير التقرير المالي — URL مطلق من origin + مسار التطبيق.
 * يتجنب: (1) حلّ `/finance/...` تحت `<base href="/build/">` أو مسارات خاطئة → 405
 * (2) Ziggy إذا كان `url` في الإعدادات يحتوي `/build` بالخطأ.
 */
function financeExportQueueRequestUrl(reportType: string): string {
  const enc = encodeURIComponent(reportType)
  const base = readCrmAppBasePath()
  const path = `${base}/finance/reports/export-queue/${enc}`.replace(/\/{2,}/g, '/')
  const normalizedPath = path.startsWith('/') ? path : `/${path}`

  if (typeof window !== 'undefined' && window.location?.origin) {
    try {
      let href = new URL(normalizedPath, window.location.origin).href
      // دفاع إضافي: إن وُجدت بادئة /build/ بالخطأ قبل finance
      try {
        const u = new URL(href)
        if (u.origin === window.location.origin && /^\/build\/finance\//.test(u.pathname))
          u.pathname = u.pathname.replace(/^\/build(?=\/finance\/)/, '')
        href = u.href
      }
      catch {
        /* keep href */
      }
      return href
    }
    catch {
      return normalizedPath
    }
  }
  return normalizedPath
}

/**
 * طابور تصدير تقرير مالي عبر POST (رد JSON سريع + flash في الجلسة).
 */
export async function postQueuedFinanceReportExport(
  reportType: string,
  query: Record<string, ExportQueryVal>,
): Promise<{ ok: boolean; message?: string }> {
  const params = new URLSearchParams(buildExportQueryString(query))
  const csrfMeta = readCsrfMetaToken()
  if (csrfMeta)
    params.set('_token', csrfMeta)

  const xsrf = readXsrfToken()
  const res = await fetch(financeExportQueueRequestUrl(reportType), {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      'Accept': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
    },
    credentials: 'same-origin',
    body: params.toString(),
  })
  let data: { success?: boolean; message?: string } = {}
  try {
    data = await res.json()
  }
  catch {
    /* empty */
  }
  const message = typeof data.message === 'string' ? data.message : undefined
  if (!res.ok) {
    return {
      ok: false,
      message: message
        || (res.status === 419
          ? 'انتهت صلاحية الجلسة. حدّث الصفحة ثم أعد المحاولة.'
          : 'تعذر بدء التصدير.'),
    }
  }
  return { ok: true, message }
}

/** يفك مسار GET القديم `/finance/reports/export/{type}?...` لاستخدامه مع POST الطابور. */
export function parseFinanceReportExportUrl(fullUrl: string): { reportType: string; query: Record<string, ExportQueryVal> } | null {
  const u = fullUrl.startsWith('/') ? fullUrl : `/${fullUrl}`
  const [pathPart, qs = ''] = u.split('?')
  const m = pathPart.match(/^\/finance\/reports\/export\/([^/?]+)$/)
  if (!m)
    return null
  const query: Record<string, ExportQueryVal> = {}
  new URLSearchParams(qs).forEach((v, k) => {
    query[k] = v
  })
  return { reportType: m[1], query }
}

/** تنبيه احترافي (شريط علوي) — يعمل من خارج مكوّنات Vue. */
export async function showExportFeedbackAlert(message: string, type: 'warning' | 'error' = 'warning'): Promise<void> {
  const { useDialogStore } = await import('@/stores/dialogStore')
  useDialogStore().showAlert(message, type)
}

/**
 * POST سريع؛ عند النجاح نعرض `crm-finance-export-success`.
 * عند فشل مع رسالة (مثل لا توجد بيانات 422) نعرض تنبيهاً فوراً دون إعادة تحميل.
 */
async function runFinanceReportExportThenReload(fullUrl: string): Promise<void> {
  const parsed = parseFinanceReportExportUrl(fullUrl)
  if (!parsed)
    return

  let result: { ok: boolean; message?: string }
  try {
    result = await postQueuedFinanceReportExport(parsed.reportType, parsed.query)
  }
  catch {
    throw new Error('network')
  }

  if (result.ok) {
    window.dispatchEvent(
      new CustomEvent(CRM_FINANCE_EXPORT_QUEUED_EVENT, {
        detail: { message: result.message },
      }),
    )
    return
  }

  if (result.message) {
    await showExportFeedbackAlert(result.message, 'warning')
    return
  }

  const { router } = await import('@inertiajs/vue3')
  void router.reload({ preserveScroll: true })
}

export interface QueuedExportHooks { onStart?: () => void; onFinally?: () => void }

/**
 * بدء تصدير مجدول (طابور).
 * تقارير المالية: POST خفيف؛ نجاح → إشعار أخضر؛ فشل مع رسالة (مثل لا بيانات) → شريط تحذير فوري.
 */
export function visitQueuedExport(fullPath: string, hooks?: QueuedExportHooks): void {
  const url = fullPath.startsWith('/') ? fullPath : `/${fullPath}`
  if (!parseFinanceReportExportUrl(url)) {
    window.location.assign(url)
    return
  }
  hooks?.onStart?.()
  void runFinanceReportExportThenReload(url)
    .catch(async () => {
      await showExportFeedbackAlert('تعذر الاتصال بالخادم. تحقق من الشبكة وحاول مرة أخرى.', 'error')
    })
    .finally(() => {
      hooks?.onFinally?.()
    })
}

/**
 * تنزيل مباشر (PDF/Excel من الخادم) — تنقل كامل في نفس النافذة لضمان كوكيز الجلسة.
 * (اسم الدالة التاريخي openExportInNewTab: لم نعد نفتح تبويباً جديداً لتفادي فقدان الجلسة/الحظر.)
 */
export function openExportInNewTab(path: string, query: Record<string, ExportQueryVal> = {}): void {
  const url = mergeUrlWithQuery(path, buildExportQueryString(query))
  window.location.assign(url)
}

/** صريح لمسارات التحميل المباشر — نفس سلوك openExportInNewTab */
export function visitBinaryDownload(path: string, query: Record<string, ExportQueryVal> = {}): void {
  openExportInNewTab(path, query)
}

/** نفس التبويب: من لوحة التحكم — تقارير المالية تمر عبر POST الطابور عندما يكون المسار تحت /finance/reports/export/ */
export function navigateExportUrl(path: string, query: Record<string, ExportQueryVal> = {}, hooks?: QueuedExportHooks): void {
  const url = mergeUrlWithQuery(path, buildExportQueryString(query))
  if (parseFinanceReportExportUrl(url)) {
    hooks?.onStart?.()
    void runFinanceReportExportThenReload(url)
      .catch(async () => {
        await showExportFeedbackAlert('تعذر الاتصال بالخادم. تحقق من الشبكة وحاول مرة أخرى.', 'error')
      })
      .finally(() => {
        hooks?.onFinally?.()
      })
    return
  }
  window.location.assign(url)
}

/**
 * رابط تحميل مباشر (PDF/XLSX) في نفس الطلب عند وجود بيانات — سريع ومناسب للإنتاج.
 * إن لم توجد بيانات يعيد الخادم للخلف مع رسالة خطأ في الجلسة.
 * المسار: ‎/finance/reports/export-download/{reportType}‎
 */
export function getFinanceExportDownloadUrl(
  reportType: string,
  query: Record<string, ExportQueryVal> = {},
): string {
  const base = readCrmAppBasePath()
  const q: Record<string, ExportQueryVal> = { ...query }
  if (q.format === undefined || q.format === '')
    q.format = 'pdf'

  const qs = buildExportQueryString(q)
  let path = `${base}/finance/reports/export-download/${encodeURIComponent(reportType)}`
  path = path.replace(/\/{2,}/g, '/')
  if (!path.startsWith('/'))
    path = `/${path}`

  return qs ? `${path}?${qs}` : path
}

export function goListExport(
  path: string,
  format: ListExportFormat,
  query: Record<string, ExportQueryVal>,
): void {
  const params = new URLSearchParams()
  appendExportQueryParams(params, query)
  params.set('format', format)
  const base = mergeUrlWithQuery(path, params.toString())

  if (format === 'print') {
    const url = base.includes('?') ? `${base}&autoprint=1` : `${base}?autoprint=1`
    // بدون noreferrer حتى لا يُضعف سلوك الجلسة في بعض المتصفحات مع نفس المصدر
    window.open(url, '_blank', 'noopener')
    return
  }

  window.location.assign(base)
}
