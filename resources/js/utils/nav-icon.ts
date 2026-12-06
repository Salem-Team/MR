/**
 * توحيد أيقونات القائمة الجانبية على Tabler (Iconify: tabler-*).
 */
export const SIDEBAR_ICON_SIZE = 22 as const

function toKebabSegment(s: string): string {
  return s
    .replace(/([a-z])([A-Z])/g, '$1-$2')
    .replace(/[\s_]+/g, '-')
    .toLowerCase()
}

export function normalizeNavIcon(raw: unknown): string {
  if (raw == null)
    return 'tabler-circle'
  let name = ''
  if (typeof raw === 'string')
    name = raw.trim()
  else if (typeof raw === 'object' && raw !== null && 'icon' in (raw as object))
    name = String((raw as { icon?: unknown }).icon ?? '').trim()
  if (!name)
    return 'tabler-circle'

  if (name.includes(':')) {
    const [prefix, rest] = name.split(':')
    const p = prefix.toLowerCase()
    const slug = toKebabSegment(rest || '')
    if (p === 'tabler' && slug)
      return `tabler-${slug}`
    return 'tabler-point'
  }

  const lower = name.toLowerCase()
  if (lower.startsWith('mdi-') || lower.startsWith('fa-') || lower.startsWith('material-'))
    return 'tabler-point'

  const m = name.match(/^tabler[-_]?(.+)$/i)
  if (m && m[1])
    return `tabler-${toKebabSegment(m[1])}`

  return `tabler-${toKebabSegment(name)}`
}
