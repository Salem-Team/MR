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

/** مرحلة مشروع كما يرسلها App\Support\ProjectStages */
export interface ProjectStage { key: string; title: string; state: 'none' | 'current' | 'done'; editable: boolean }

export const STAGE_STATE: Record<ProjectStage['state'], { title: string; color: string; icon: string }> = {
  none: { title: 'لم تبدأ', color: 'secondary', icon: 'tabler-circle-dashed' },
  current: { title: 'جارية', color: 'warning', icon: 'tabler-clock' },
  done: { title: 'تمت', color: 'success', icon: 'tabler-circle-check' },
}

/** تجاوز تاريخ الانتهاء ولم يُغلق */
export const isLate = (p: { status: string; end_date?: string | null }) =>
  !!p.end_date && !['completed', 'cancelled'].includes(p.status) && p.end_date.slice(0, 10) < new Date().toLocaleDateString('en-CA')

export const formatNumber = (v: number) => new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(v)

export const formatAmount = (v: number | null | undefined, currency?: string | null) =>
  v === null || v === undefined ? '—' : `${new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 }).format(v)} ${currency || ''}`.trim()

// الصف كله يفتح الرابط؛ الروابط والأزرار داخله تعمل وحدها
export function openRow(e: Event, href: string) {
  if (!(e.target as Element).closest('a, button, input, .v-selection-control'))
    router.visit(href)
}
