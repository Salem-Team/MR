/**
 * Pinned pages for sidebar — persisted in localStorage.
 * Users can pin/unpin and reorder; order is preserved.
 */
const STORAGE_KEY = 'app-sidebar-pinned'
const MAX_PINNED = 12

export interface PinnedItem {
  path: string
  title: string
}

function loadPinned(): PinnedItem[] {
  if (typeof window === 'undefined')
    return []
  try {
    const raw = window.localStorage.getItem(STORAGE_KEY)
    if (!raw)
      return []
    const parsed = JSON.parse(raw) as unknown
    if (!Array.isArray(parsed))
      return []
    return parsed
      .filter((x): x is PinnedItem => x && typeof x === 'object' && typeof (x as PinnedItem).path === 'string')
      .slice(0, MAX_PINNED)
  }
  catch {
    return []
  }
}

function savePinned(items: PinnedItem[]) {
  if (typeof window === 'undefined')
    return
  try {
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(items.slice(0, MAX_PINNED)))
  }
  catch {
    //
  }
}

export function useSidebarPinned() {
  const pinned = ref<PinnedItem[]>(loadPinned())

  function addPinned(path: string, title: string) {
    const normalizedPath = path.split('?')[0] || '/'
    if (pinned.value.some(p => p.path === normalizedPath))
      return
    pinned.value = [{ path: normalizedPath, title: title || normalizedPath }, ...pinned.value].slice(0, MAX_PINNED)
    savePinned(pinned.value)
  }

  function removePinned(path: string) {
    const normalizedPath = path.split('?')[0] || '/'
    pinned.value = pinned.value.filter(p => p.path !== normalizedPath)
    savePinned(pinned.value)
  }

  function isPinned(path: string): boolean {
    const normalizedPath = path.split('?')[0] || '/'
    return pinned.value.some(p => p.path === normalizedPath)
  }

  function reorderPinned(fromIndex: number, toIndex: number) {
    const list = [...pinned.value]
    const [removed] = list.splice(fromIndex, 1)
    if (!removed)
      return
    list.splice(toIndex, 0, removed)
    pinned.value = list
    savePinned(pinned.value)
  }

  function setPinnedOrder(items: PinnedItem[]) {
    pinned.value = items.slice(0, MAX_PINNED)
    savePinned(pinned.value)
  }

  return {
    pinned: readonly(pinned),
    addPinned,
    removePinned,
    isPinned,
    reorderPinned,
    setPinnedOrder,
  }
}
