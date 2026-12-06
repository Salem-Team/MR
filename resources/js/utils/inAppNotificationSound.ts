import {
  playCriticalNotificationTone,
  playExportErrorSound,
  playExportSuccessSound,
  playInAppTonePreset,
  playWarningNotificationTone,
} from '@/utils/exportFeedbackSound'
import {
  EXPORT_COMPLETE_MUTE_KEY,
  EXPORT_FAILED_MUTE_KEY,
  IN_APP_SOUNDS_MUTE_KEY,
  muteListFromPrefs,
  soundPresetFromPrefs,
} from '@/utils/notificationPreferences'

export interface NotificationItemLike {
  type: string
  priority?: string
  meta?: Record<string, unknown> | null
}

export type InAppNotificationSoundKind =
  | 'none'
  | 'export_success'
  | 'export_error'
  | 'critical'
  | 'warning'
  | 'soft'

/** `sound: false` أو كتم `in_app_sounds` يعطّل الأصوات العامة. */
export function inAppSoundsEnabled(prefs: unknown): boolean {
  if (!prefs || typeof prefs !== 'object')
    return true
  const o = prefs as Record<string, unknown>
  if (o.sound === false)
    return false
  return !muteListFromPrefs(prefs).includes(IN_APP_SOUNDS_MUTE_KEY)
}

export function resolveInAppNotificationSoundKind(
  item: NotificationItemLike,
  prefs: unknown,
): InAppNotificationSoundKind {
  if (!inAppSoundsEnabled(prefs))
    return 'none'
  const muted = muteListFromPrefs(prefs)
  const meta = item.meta && typeof item.meta === 'object' ? item.meta as Record<string, unknown> : {}
  const ev = meta.event
  const cat = meta.category
  if (ev === 'export_failed' || (item.type === 'error' && cat === 'export')) {
    if (muted.includes(EXPORT_FAILED_MUTE_KEY))
      return 'none'
    return 'export_error'
  }
  if (ev === 'export_complete') {
    if (muted.includes(EXPORT_COMPLETE_MUTE_KEY))
      return 'none'
    return 'export_success'
  }
  const pr = item.priority ?? 'normal'
  if (pr === 'critical' || item.type === 'security')
    return 'critical'
  if (item.type === 'error')
    return 'export_error'
  if (item.type === 'warning')
    return 'warning'
  if (item.type === 'success')
    return 'export_success'
  return 'soft'
}

export function playInAppNotificationSound(item: NotificationItemLike, prefs: unknown): void {
  switch (resolveInAppNotificationSoundKind(item, prefs)) {
    case 'export_success':
      playExportSuccessSound()
      break
    case 'export_error':
      playExportErrorSound()
      break
    case 'critical':
      playCriticalNotificationTone()
      break
    case 'warning':
      playWarningNotificationTone()
      break
    case 'soft':
      playInAppTonePreset(soundPresetFromPrefs(prefs))
      break
    default:
      break
  }
}
