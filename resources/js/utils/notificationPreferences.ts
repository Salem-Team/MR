/** Matches backend meta.event for optional login success in-app notification. */
export const LOGIN_SUCCESS_MUTE_KEY = 'login_success'

/** Matches NotificationService meta when list/report export finishes (see ExportListPdfJob / ExportReportJob). */
export const EXPORT_COMPLETE_MUTE_KEY = 'export_complete'

/** فشل التصدير / لا بيانات (ExportUserFeedback::failedMeta). */
export const EXPORT_FAILED_MUTE_KEY = 'export_failed'

/** كتم كل أصوات الإشعارات داخل التطبيق (ما عدا يمكن دمجها مع sound: false). */
export const IN_APP_SOUNDS_MUTE_KEY = 'in_app_sounds'

/** Roadmap in-app notifications (see RoadmapTaskController / RoadmapPhaseController). */
export const ROADMAP_TASK_COMPLETED_MUTE_KEY = 'roadmap_task_completed'
export const ROADMAP_DEADLINE_MISSED_MUTE_KEY = 'roadmap_deadline_missed'
export const ROADMAP_PHASE_COMPLETED_MUTE_KEY = 'roadmap_phase_completed'

/** Allowed values mirrored in `UserProfileController` validation. */
export const IN_APP_SOUND_PRESET_IDS = ['soft', 'chime', 'pulse', 'bright', 'minimal'] as const
export type InAppSoundPresetId = (typeof IN_APP_SOUND_PRESET_IDS)[number]

export function soundPresetFromPrefs(prefs: unknown): InAppSoundPresetId {
  if (!prefs || typeof prefs !== 'object')
    return 'soft'
  const v = (prefs as Record<string, unknown>).sound_preset
  if (typeof v !== 'string')
    return 'soft'
  return (IN_APP_SOUND_PRESET_IDS as readonly string[]).includes(v) ? (v as InAppSoundPresetId) : 'soft'
}

export function muteListFromPrefs(prefs: unknown): string[] {
  if (!prefs || typeof prefs !== 'object')
    return []
  const o = prefs as Record<string, unknown>
  const m = o.mute ?? o.mute_in_app
  if (!Array.isArray(m))
    return []

  return m.filter((x): x is string => typeof x === 'string' && x !== '')
}

/** @param muted — true = add key to mute list; false = remove it. Other keys preserved. */
export function withMuteKey(muteList: string[], key: string, muted: boolean): string[] {
  const s = new Set(muteList)
  if (muted)
    s.add(key)
  else
    s.delete(key)

  return [...s]
}

/** @param enabled — true = user wants to receive notifications for this key */
export function nextMuteListForKey(prefs: unknown, key: string, enabled: boolean): string[] {
  return withMuteKey(muteListFromPrefs(prefs), key, !enabled)
}

export function withLoginSuccessMuted(muteList: string[], muted: boolean): string[] {
  return withMuteKey(muteList, LOGIN_SUCCESS_MUTE_KEY, muted)
}

export function withExportCompleteMuted(muteList: string[], muted: boolean): string[] {
  return withMuteKey(muteList, EXPORT_COMPLETE_MUTE_KEY, muted)
}

export function withExportFailedMuted(muteList: string[], muted: boolean): string[] {
  return withMuteKey(muteList, EXPORT_FAILED_MUTE_KEY, muted)
}
