import { router } from '@inertiajs/vue3'

export const PROJECT_STATUS: Record<string, { title: string; color: string; icon: string }> = {
  planning: { title: 'قيد التخطيط', color: 'info', icon: 'tabler-ruler-measure' },
  in_progress: { title: 'قيد التنفيذ', color: 'primary', icon: 'tabler-progress' },
  on_hold: { title: 'متوقف', color: 'warning', icon: 'tabler-player-pause' },
  completed: { title: 'مكتمل', color: 'success', icon: 'tabler-circle-check' },
  cancelled: { title: 'ملغي', color: 'error', icon: 'tabler-circle-x' },
}

export const TASK_STATUS: Record<string, { title: string; color: string; icon: string }> = {
  todo: { title: 'جديد', color: 'info', icon: 'tabler-circle-dashed' },
  in_progress: { title: 'قيد التنفيذ', color: 'primary', icon: 'tabler-progress' },
  review: { title: 'مراجعة', color: 'warning', icon: 'tabler-eye-check' },
  completed: { title: 'مكتمل', color: 'success', icon: 'tabler-circle-check' },
  cancelled: { title: 'ملغي', color: 'error', icon: 'tabler-circle-x' },
}

export const formatNumber = (v: number) => new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(v)

export const formatAmount = (v: number | null | undefined, currency?: string | null) =>
  v === null || v === undefined ? '—' : `${new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 }).format(v)} ${currency || ''}`.trim()

// الصف كله يفتح الرابط؛ الروابط والأزرار داخله تعمل وحدها
export function openRow(e: Event, href: string) {
  if (!(e.target as Element).closest('a, button, input, .v-selection-control'))
    router.visit(href)
}
