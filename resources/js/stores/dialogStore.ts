import { defineStore } from 'pinia'
import { ref } from 'vue'

export interface ConfirmOptions {
  title?: string
  message: string
  /** Shown below message for destructive actions (e.g. "لا يمكن التراجع عن هذا الإجراء.") */
  irreversibleMessage?: string
  confirmText?: string
  cancelText?: string
  /** 'danger' = red (حذف), 'primary' = default, 'success' = إكمال */
  variant?: 'danger' | 'primary' | 'warning' | 'success'
}

interface ConfirmState {
  visible: boolean
  title: string
  message: string
  irreversibleMessage: string
  confirmText: string
  cancelText: string
  variant: 'danger' | 'primary' | 'warning' | 'success'
  resolve: ((value: boolean) => void) | null
}

interface AlertState {
  visible: boolean
  message: string
  type: 'success' | 'error' | 'warning' | 'info'
}

/** حوار معلومات بزر موافق واحد (مثلاً فشل تصدير متزامن). */
interface InfoDialogState {
  visible: boolean
  title: string
  message: string
}

export const useDialogStore = defineStore('dialog', () => {
  const confirmState = ref<ConfirmState>({
    visible: false,
    title: 'تأكيد',
    message: '',
    irreversibleMessage: '',
    confirmText: 'تأكيد',
    cancelText: 'إلغاء',
    variant: 'primary',
    resolve: null,
  })

  const alertState = ref<AlertState>({
    visible: false,
    message: '',
    type: 'info',
  })

  const infoDialogState = ref<InfoDialogState>({
    visible: false,
    title: '',
    message: '',
  })

  let alertTimeout: ReturnType<typeof setTimeout> | null = null

  let lastAlertFingerprint = ''
  let lastAlertAtMs = 0
  const ALERT_DEDUPE_MS = 2800

  /**
   * Show confirm dialog — returns a Promise that resolves to true (confirm) or false (cancel).
   * Use instead of window.confirm() for consistent UI/UX.
   */
  function showConfirm(options: string | ConfirmOptions): Promise<boolean> {
    return new Promise((resolve) => {
      const opts: ConfirmOptions
        = typeof options === 'string'
          ? { message: options }
          : options

      const prev = confirmState.value.resolve
      if (prev) {
        confirmState.value.visible = false
        prev(false)
      }

      confirmState.value = {
        visible: true,
        title: opts.title ?? 'تأكيد',
        message: opts.message,
        irreversibleMessage: opts.irreversibleMessage ?? '',
        confirmText: opts.confirmText ?? 'تأكيد',
        cancelText: opts.cancelText ?? 'إلغاء',
        variant: opts.variant ?? 'primary',
        resolve,
      }
    })
  }

  function confirmClose(confirmed: boolean) {
    const state = confirmState.value
    const r = state.resolve
    state.visible = false
    state.resolve = null
    if (r)
      r(confirmed)
  }

  /**
   * Show alert/toast message — use instead of window.alert() for consistent UI/UX.
   */
  function showAlert(message: string, type: AlertState['type'] = 'warning') {
    const trimmed = String(message ?? '').trim()
    if (!trimmed)
      return
    const fp = `${type}:${trimmed}`
    const now = Date.now()
    if (fp === lastAlertFingerprint && now - lastAlertAtMs < ALERT_DEDUPE_MS)
      return
    lastAlertFingerprint = fp
    lastAlertAtMs = now
    if (alertTimeout)
      clearTimeout(alertTimeout)
    alertState.value = { visible: true, message: trimmed, type }
    alertTimeout = setTimeout(() => {
      alertState.value.visible = false
      alertTimeout = null
    }, 4500)
  }

  function closeAlert() {
    if (alertTimeout)
      clearTimeout(alertTimeout)
    alertTimeout = null
    alertState.value.visible = false
  }

  function showInfoDialog(title: string, message: string) {
    infoDialogState.value = {
      visible: true,
      title: title || 'تنبيه',
      message,
    }
  }

  function closeInfoDialog() {
    infoDialogState.value.visible = false
  }

  return {
    confirmState,
    alertState,
    infoDialogState,
    showConfirm,
    confirmClose,
    showAlert,
    closeAlert,
    showInfoDialog,
    closeInfoDialog,
  }
})
