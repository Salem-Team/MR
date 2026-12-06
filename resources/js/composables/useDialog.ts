import { useDialogStore } from '@/stores/dialogStore'
import type { ConfirmOptions } from '@/stores/dialogStore'

type AlertType = 'success' | 'error' | 'warning' | 'info'

/**
 * Composable for global confirm dialog and alert snackbar.
 * Use instead of window.confirm() and window.alert() for consistent, professional UI/UX.
 *
 * For delete confirmations: use showConfirmDelete() so every deletion requires explicit
 * user confirmation via the global dialog. The modal UI is GlobalConfirmDialog; the
 * named reusable component for this pattern is ConfirmDeleteModal.vue.
 *
 * @example
 * const { showConfirm, showConfirmDelete, showAlert } = useDialog()
 * if (await showConfirmDelete('هل أنت متأكد من الحذف؟')) { router.delete(url) }
 * showAlert('الرجاء اختيار ملف', 'warning')
 */
export function useDialog() {
  const store = useDialogStore()

  /**
   * Show confirm dialog. Returns Promise<true> if user confirms, Promise<false> if cancels.
   */
  function showConfirm(options: string | ConfirmOptions): Promise<boolean> {
    return store.showConfirm(options)
  }

  /** Default irreversible warning for delete confirmations */
  const DEFAULT_IRREVERSIBLE = 'لا يمكن التراجع عن هذا الإجراء.'

  /**
   * For delete confirmations — uses danger variant, "حذف" as confirm button, and optional irreversible warning.
   */
  function showConfirmDelete(
    message: string,
    title = 'تأكيد الحذف',
    options?: { irreversibleMessage?: string },
  ): Promise<boolean> {
    return store.showConfirm({
      title,
      message,
      irreversibleMessage: options?.irreversibleMessage ?? DEFAULT_IRREVERSIBLE,
      confirmText: 'حذف',
      cancelText: 'إلغاء',
      variant: 'danger',
    })
  }

  /**
   * تأكيد إكمال مهمة أو مجموعة مهام — زر أخضر ونص «إكمال».
   */
  function showConfirmComplete(
    message: string,
    title = 'تأكيد الإكمال',
    confirmText = 'إكمال',
  ): Promise<boolean> {
    return store.showConfirm({
      title,
      message,
      confirmText,
      cancelText: 'إلغاء',
      variant: 'success',
    })
  }

  /**
   * Show alert/toast message (replaces window.alert).
   */
  function showAlert(message: string, type: AlertType = 'warning') {
    store.showAlert(message, type)
  }

  return {
    showConfirm,
    showConfirmDelete,
    showConfirmComplete,
    showAlert,
  }
}
