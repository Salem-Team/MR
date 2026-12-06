import { router } from '@inertiajs/vue3'
import { resolveSafeNotificationActionTarget } from '@/utils/notificationActionUrlPolicy'

/**
 * روابط تحميل التقارير/التصدير تعيد ملفاً (stream) وليست صفحة Inertia.
 * استخدام router.visit() هنا يفشل وغالباً يعيد المستخدم للوحة الرئيسية.
 */
export function isExportDownloadAction(
  url: string,
  meta?: Record<string, unknown> | null,
): boolean {
  const m = meta && typeof meta === 'object' ? meta : null
  if (m?.category === 'export' && m?.event === 'export_complete')
    return true
  try {
    const path = url.startsWith('http://') || url.startsWith('https://')
      ? new URL(url).pathname
      : url.split('?')[0]
    return path.includes('/exports/download/')
  }
  catch {
    return url.includes('/exports/download/')
  }
}

/**
 * تنقّل لإجراء الإشعار: Inertia للصفحات، تحميل كامل للملفات.
 */
export function visitNotificationActionUrl(
  url: string,
  meta?: Record<string, unknown> | null,
): void {
  const target = resolveSafeNotificationActionTarget(url)
  if (!target)
    return
  if (isExportDownloadAction(target, meta)) {
    window.location.assign(target)
    return
  }
  router.visit(target)
}
