import { router } from '@inertiajs/vue3'

/**
 * إعادة تحميل البيانات المشتركة (auth، إشعارات) من السيرفر بعد تعديل يخص المستخدم الحالي.
 * استخدمه بعد حفظ تعديلات البروفايل أو الصلاحيات حتى يظهر التحديث في الـ navbar فوراً.
 */
export function useReloadSharedData() {
  function reloadAuth() {
    router.reload({ only: ['auth'] })
  }

  function reloadNotifications() {
    router.reload({ only: ['notifications'] })
  }

  function reloadAuthAndNotifications() {
    router.reload({ only: ['auth', 'notifications'] })
  }

  return {
    reloadAuth,
    reloadNotifications,
    reloadAuthAndNotifications,
  }
}
