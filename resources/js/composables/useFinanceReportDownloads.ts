import { type ComputedRef, computed, ref } from 'vue'
import { CRM_FINANCE_EXPORT_QUEUED_EVENT } from '@/constants/crm-events'
import { type ExportQueryVal, getFinanceExportDownloadUrl, postQueuedFinanceReportExport, showExportFeedbackAlert } from '@/utils/listExport'

export interface FinanceReportDownloadOptions {
  /** عند false لا تُنشَأ روابط التحميل (مثلاً لم يُحدد حساباً أو عميلاً). */
  enabled?: ComputedRef<boolean>
  /**
   * تقارير بلا مخرجات Excel صحيحة في الخادم — عطّل روابط/طابور Excel.
   * (PDF يبقى متاحاً إن وُجد.)
   */
  includeExcel?: boolean | ComputedRef<boolean>
}

function resolveIncludeExcel(v: boolean | ComputedRef<boolean> | undefined): ComputedRef<boolean> {
  if (v === undefined)
    return computed(() => true)
  if (typeof v === 'boolean')
    return computed(() => v)
  return v
}

function resolveReportType(
  reportType: string | ComputedRef<string>,
): ComputedRef<string> {
  if (typeof reportType === 'string')
    return computed(() => reportType)
  return reportType
}

/**
 * تحميل فوري عبر ‎GET export-download‎ + طابور خفيف عبر ‎POST export-queue‎.
 * نفس معاملات الفلترة المستخدمة في صفحة التقرير.
 */
export function useFinanceReportDownloads(
  reportType: string | ComputedRef<string>,
  query: ComputedRef<Record<string, ExportQueryVal>>,
  options: FinanceReportDownloadOptions = {},
) {
  const exportBusy = ref(false)
  const typeResolved = resolveReportType(reportType)
  const enabled = options.enabled ?? computed(() => true)
  const includeExcel = resolveIncludeExcel(options.includeExcel)

  const immediatePdfHref = computed(() => {
    if (!enabled.value || !typeResolved.value)
      return ''
    return getFinanceExportDownloadUrl(typeResolved.value, { ...query.value, format: 'pdf' })
  })

  const immediateXlsxHref = computed(() => {
    if (!enabled.value || !typeResolved.value || !includeExcel.value)
      return ''
    return getFinanceExportDownloadUrl(typeResolved.value, { ...query.value, format: 'xlsx' })
  })

  async function runQueue(format: 'pdf' | 'xlsx') {
    if (!enabled.value || !typeResolved.value)
      return
    if (format === 'xlsx' && !includeExcel.value)
      return
    exportBusy.value = true
    try {
      const result = await postQueuedFinanceReportExport(typeResolved.value, { ...query.value, format })
      if (result.ok) {
        window.dispatchEvent(
          new CustomEvent(CRM_FINANCE_EXPORT_QUEUED_EVENT, {
            detail: { message: result.message ?? 'تم بدء التصدير في الخلفية.' },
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
    finally {
      exportBusy.value = false
    }
  }

  return {
    immediatePdfHref,
    immediateXlsxHref,
    exportBusy,
    queuePdf: () => runQueue('pdf'),
    queueXlsx: () => runQueue('xlsx'),
  }
}
