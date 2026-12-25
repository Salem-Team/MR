const LOCALE = 'ar-EG'

export function parseDate(value: string | Date | null | undefined): Date | null {
  if (!value)
    return null

  // صيغة NormalizeSystemDateTimeResponse التي لا يفهمها new Date
  const m = typeof value === 'string' && /^(\d{4})\/(\d{1,2})\/(\d{1,2}) (\d{1,2}):(\d{2}) (ص|م)$/.exec(value)
  const date = value instanceof Date
    ? value
    : m
      ? new Date(+m[1], +m[2] - 1, +m[3], (+m[4] % 12) + (m[6] === 'م' ? 12 : 0), +m[5])
      : new Date(value)
  if (Number.isNaN(date.getTime()))
    return null

  return date
}

/** قيمة `Y-m-d H:i` لمنتقي التاريخ والوقت، بنفس ساعة السيرفر (تُهمل الإزاحة). */
export function toPickerDateTime(value: string | null | undefined): string {
  const date = parseDate(value?.replace(/([+-]\d{2}:\d{2}|Z)$/, ''))
  if (!date)
    return ''
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}`
}

/** قيمة مناسبة لـ `<input type="date">` و Vuetify (يجب أن تكون yyyy-MM-dd). */
export function normalizeHtmlDateInputValue(value: unknown): string {
  if (value == null || value === '')
    return ''
  const s = String(value).trim()
  if (/^\d{4}-\d{2}-\d{2}$/.test(s))
    return s
  const m = /^(\d{4})[/.-](\d{1,2})[/.-](\d{1,2})$/.exec(s)
  if (!m)
    return s
  const y = m[1]
  const mo = m[2].padStart(2, '0')
  const d = m[3].padStart(2, '0')
  const iso = `${y}-${mo}-${d}`
  const check = new Date(`${iso}T12:00:00`)
  if (Number.isNaN(check.getTime()))
    return s
  return iso
}

function toArabicMeridiem(s: string): string {
  return s
    .replace(/\bAM\b/i, 'ص')
    .replace(/\bPM\b/i, 'م')
}

export function formatSystemDate(value: string | Date | null | undefined): string {
  const date = parseDate(value)
  if (!date)
    return value ? String(value) : '-'
  return `${date.getFullYear()}/${date.getMonth() + 1}/${date.getDate()}`
}

export function formatSystemTime12(value: string | Date | null | undefined): string {
  const date = parseDate(value)
  if (!date)
    return value ? String(value) : '-'
  const raw = new Intl.DateTimeFormat(LOCALE, {
    hour: '2-digit',
    minute: '2-digit',
    hour12: true,
  }).format(date)
  return toArabicMeridiem(raw)
}

export function formatSystemDateTime(value: string | Date | null | undefined): string {
  const date = parseDate(value)
  if (!date)
    return value ? String(value) : '-'
  return `${formatSystemDate(date)} ${formatSystemTime12(date)}`
}

// Backward-compatible aliases used across existing pages
export const formatDate = (value: string | Date | null | undefined) => formatSystemDate(value)
export const formatTime = (value: string | Date | null | undefined) => formatSystemTime12(value)

/** تنسيق نص وقت فقط (مثل "14:30" أو "14:30:00") إلى 12 ساعة */
export function formatTimeOnly(value: string | null | undefined): string {
  if (!value || !String(value).trim())
    return '-'
  const s = String(value).trim()
  const date = s.includes('T') || /^\d{4}-\d{2}-\d{2}/.test(s)
    ? new Date(s)
    : new Date(`2000-01-01T${s}`)
  if (Number.isNaN(date.getTime()))
    return String(value)
  return formatSystemTime12(date)
}

export const formatDateTime = (value: string | Date | null | undefined) => formatSystemDateTime(value)

export function formatDateTimeSmart(value: string | Date | null | undefined) {
  if (typeof value === 'string' && /^\d{4}[-/]\d{2}[-/]\d{2}$/.test(value))
    return formatDate(value)

  return formatDateTime(value)
}

/** تنسيق وقت بدقة عالية (ساعات:دقائق:ثوانٍ إن وُجدت) */
const TIME_FORMAT_SEC: Intl.DateTimeFormatOptions = {
  hour: '2-digit',
  minute: '2-digit',
  second: '2-digit',
  hour12: true,
}

export function formatTimeOnlyWithSeconds(value: string | Date | null | undefined): string {
  if (!value || !String(value).trim())
    return '-'
  const s = String(value).trim()
  const date = s.includes('T') || /^\d{4}-\d{2}-\d{2}/.test(s)
    ? new Date(s)
    : new Date(`2000-01-01T${s}`)
  if (Number.isNaN(date.getTime()))
    return String(value)
  return toArabicMeridiem(new Intl.DateTimeFormat(LOCALE, TIME_FORMAT_SEC).format(date))
}

/** تحويل دقائق إلى نص "X ساعة و Y دقيقة" أو "Y دقيقة" فقط */
export function formatMinutesToHoursMinutes(totalMinutes: number | null | undefined): string {
  if (totalMinutes == null || totalMinutes < 0)
    return '-'
  if (totalMinutes === 0)
    return '0 دقيقة'
  const hours = Math.floor(totalMinutes / 60)
  const mins = totalMinutes % 60
  const parts: string[] = []
  if (hours > 0)
    parts.push(`${hours} ساعة`)
  if (mins > 0)
    parts.push(`${mins} دقيقة`)
  return parts.join(' و ') || '0 دقيقة'
}

/** مدة من الثواني — نص عربي (ساعات ودقائق) */
export function formatDurationFromSeconds(totalSeconds: number | null | undefined): string {
  if (totalSeconds == null || totalSeconds < 0)
    return '—'
  const s = Math.floor(totalSeconds)
  if (s === 0)
    return '0 دقيقة'
  const h = Math.floor(s / 3600)
  const m = Math.floor((s % 3600) / 60)
  const parts: string[] = []
  if (h > 0)
    parts.push(`${h} ساعة`)
  if (m > 0)
    parts.push(`${m} دقيقة`)
  return parts.join(' و ') || '0 دقيقة'
}

/** عدّاد HH:MM:SS لعرض مباشر */
export function formatClockHMSFromSeconds(totalSeconds: number | null | undefined): string {
  if (totalSeconds == null || totalSeconds < 0)
    return '00:00:00'
  const s = Math.floor(totalSeconds)
  const h = Math.floor(s / 3600)
  const m = Math.floor((s % 3600) / 60)
  const sec = s % 60
  return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}:${String(sec).padStart(2, '0')}`
}
