/**
 * Recent pages for sidebar — persisted in sessionStorage (per-tab).
 * Records visits and exposes last N pages for quick navigation.
 */
const STORAGE_KEY = 'app-recent-pages'
const MAX_RECENT = 8

export interface RecentItem {
  path: string
  title: string
}

function loadRecent(): RecentItem[] {
  if (typeof window === 'undefined')
    return []
  try {
    const raw = window.sessionStorage.getItem(STORAGE_KEY)
    if (!raw)
      return []
    const parsed = JSON.parse(raw) as unknown
    if (!Array.isArray(parsed))
      return []
    return parsed
      .filter((x): x is RecentItem => x && typeof x === 'object' && typeof (x as RecentItem).path === 'string')
      .slice(0, MAX_RECENT)
  }
  catch {
    return []
  }
}

function saveRecent(items: RecentItem[]) {
  if (typeof window === 'undefined')
    return
  try {
    window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(items.slice(0, MAX_RECENT)))
  }
  catch {
    //
  }
}

export function useRecentPages() {
  const recent = ref<RecentItem[]>(loadRecent())

  function recordVisit(path: string, title?: string) {
    const normalizedPath = (path || '/').split('?')[0] || '/'
    const t = (title || document?.title || normalizedPath).replace(/\s*[-|]\s*.*$/, '').trim() || normalizedPath
    const next = { path: normalizedPath, title: t }
    const withoutCurrent = recent.value.filter(p => p.path !== normalizedPath)
    recent.value = [next, ...withoutCurrent].slice(0, MAX_RECENT)
    saveRecent(recent.value)
  }

  return {
    recent: readonly(recent),
    recordVisit,
  }
}
