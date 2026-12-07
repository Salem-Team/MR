<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useDisplay } from 'vuetify'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

import { useDialog } from '@/composables/useDialog'
import { createProjectChatEcho } from '@/projectChatEcho'
import { jsonInertiaFetchHeaders } from '@/utils/xsrfHeaders'

const props = defineProps<{
  events: Array<{
    id: number | string
    title: string
    description?: string
    type: string
    meeting_type?: string | null
    type_label: string
    start: string
    end: string
    color: string
    all_day: boolean
    location?: string
    user?: { id: number; name: string } | null
    attendees: number[]
    attendee_names: string[]
    attendees_count: number
    notes?: string
    is_recurring: boolean
    is_public: boolean
    is_past: boolean
    is_upcoming: boolean
    is_today: boolean
    editable: boolean
    deletable?: boolean
    source_module?: string
    event_kind?: string
    action_url?: string | null
    event_key?: string
    smart_score?: number
    smart_tier?: string
    smart_labels?: string[]
    has_time_conflict?: boolean
  }>
  users: Array<{ id: number; name: string; email: string; role: string }>
  clients: Array<{ id: number; name: string; email: string; company?: string }>
  filters: {
    year: number
    month: number
    view: string
    cursor?: string
    range_start?: string
    range_end?: string
  }
  moduleFilterOptions?: Array<{ value: string; label: string; color: string }>
  broadcastTenantKey?: string
  calendarInsights?: {
    suggestions: Array<{
      type: string
      title: string
      message: string
      action_url?: string | null
      action_label?: string
    }>
    stats: { event_count: number; conflict_count: number }
  }
  meetingTypes?: string[]
  isReadOnly: boolean
  canCreate?: boolean
  canEdit?: boolean
  canDelete?: boolean
  message?: string
  // Inertia shared (لتجنب تحذير extraneous non-props)
  errors?: Record<string, string>
  auth?: { user?: unknown }
  notifications?: { notifications: unknown[]; unread_count: number }
  appName?: string
  csrf_token?: string
  flash?: { success?: string; error?: string; errors?: Record<string, string[]> }
}>()
const { showConfirmDelete } = useDialog()
const { mobile } = useDisplay()

const moduleOptions = computed(() => props.moduleFilterOptions ?? [])
const authUserId = computed(() => Number((props.auth as any)?.user?.id ?? 0))
const authUserName = computed(() => String((props.auth as any)?.user?.name ?? ''))

const selectedModules = ref<string[]>([])

watch(
  moduleOptions,
  (opts) => {
    if (opts.length && selectedModules.value.length === 0)
      selectedModules.value = opts.map(o => o.value)
  },
  { immediate: true },
)

const filteredEvents = computed(() => {
  const sel = selectedModules.value
  if (!moduleOptions.value.length || !sel.length)
    return props.events
  return props.events.filter((e) => {
    const m = e.source_module ?? 'calendar'
    return sel.includes(m)
  })
})

const scopeSummary = computed(() => {
  const uid = authUserId.value
  const nowTs = Date.now()
  let owned = 0
  let attending = 0
  let today = 0
  let overdue = 0

  for (const ev of filteredEvents.value) {
    const st = new Date(ev.start)
    const en = new Date(ev.end)
    const isOwner = uid > 0 && Number(ev.user?.id ?? 0) === uid
    const isAttendee = uid > 0 && Array.isArray(ev.attendees) && ev.attendees.map(Number).includes(uid)

    if (isOwner)
      owned++
    if (isAttendee)
      attending++

    if (ev.is_today)
      today++

    if (en.getTime() < nowTs && !ev.is_past)
      overdue++
  }

  return { owned, attending, today, overdue }
})

const preferMobileAgenda = ref(true)

let calendarEcho: ReturnType<typeof createProjectChatEcho> = null

onMounted(() => {
  calendarEcho = createProjectChatEcho()
  const tenantKey = props.broadcastTenantKey ?? '0'
  if (calendarEcho) {
    calendarEcho.private(`calendar.tenant.${tenantKey}`).listen('.calendar.updated', () => {
      router.reload({ only: ['events', 'filters', 'moduleFilterOptions', 'calendarInsights'] })
    })
  }
})

onBeforeUnmount(() => {
  if (calendarEcho) {
    const tenantKey = props.broadcastTenantKey ?? '0'
    calendarEcho.leave(`calendar.tenant.${tenantKey}`)
    calendarEcho.disconnect()
  }
})

const eventTypes = [
  { value: 'meeting', label: 'اجتماع' },
  { value: 'project', label: 'مشروع' },
  { value: 'task', label: 'مهمة' },
  { value: 'reminder', label: 'تذكير' },
  { value: 'holiday', label: 'عطلة' },
  { value: 'other', label: 'أخرى' },
]

const recurrencePatterns = [
  { value: 'daily', label: 'يومي' },
  { value: 'weekly', label: 'أسبوعي' },
  { value: 'monthly', label: 'شهري' },
  { value: 'yearly', label: 'سنوي' },
]

const views = [
  { value: 'day', label: 'يوم' },
  { value: 'week', label: 'أسبوع' },
  { value: 'month', label: 'شهر' },
  { value: 'year', label: 'سنة' },
]

const showModal = ref(false)
const editingEvent = ref<any>(null)

function toNumber(val: unknown, fallback: number): number {
  const n = Number(val)
  return Number.isFinite(n) ? n : fallback
}

function cursorYmd(d: Date): string {
  const y = d.getFullYear()
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${y}-${m}-${day}`
}

function parseCursor(s?: string | null, fallbackY?: number, fallbackM?: number): Date {
  if (s && /^\d{4}-\d{2}-\d{2}$/.test(s)) {
    const [yy, mm, dd] = s.split('-').map(Number)
    const d = new Date(yy, mm - 1, dd)
    if (!Number.isNaN(d.getTime()))
      return d
  }
  const y = fallbackY ?? new Date().getFullYear()
  const m = (fallbackM ?? new Date().getMonth() + 1) - 1
  return new Date(y, m, 1)
}

const now = new Date()
const currentView = ref(props.filters?.view || 'month')
const currentYear = ref(toNumber(props.filters?.year, now.getFullYear()))
const currentMonth = ref(toNumber(props.filters?.month, now.getMonth() + 1))

const cursorDate = computed(() =>
  parseCursor(props.filters?.cursor, currentYear.value, currentMonth.value),
)

watch(
  () => [props.filters?.year, props.filters?.month, props.filters?.view, props.filters?.cursor],
  ([y, m, v]) => {
    const ny = toNumber(y, currentYear.value)
    const nm = toNumber(m, currentMonth.value)
    if (Number.isFinite(ny))
      currentYear.value = ny
    if (Number.isFinite(nm))
      currentMonth.value = nm
    if (v != null)
      currentView.value = String(v)
  },
)

function navigateCalendar(partial: Record<string, string | number>) {
  router.get('/calendar', {
    year: currentYear.value,
    month: currentMonth.value,
    view: currentView.value,
    cursor: props.filters?.cursor ?? cursorYmd(cursorDate.value),
    ...partial,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const form = useForm({
  title: '',
  description: '',
  type: 'meeting',
  meeting_type: null as string | null,
  start_date: '',
  end_date: '',
  color: '#997B1B',
  all_day: false,
  location: '',
  attendees: [] as (number | string)[],
  notes: '',
  is_recurring: false,
  recurrence_pattern: null as string | null,
  recurrence_end_date: null as string | null,
  is_public: true,
})

function formatDateTime(isoString: string) {
  const date = new Date(isoString)
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  const hours = String(date.getHours()).padStart(2, '0')
  const minutes = String(date.getMinutes()).padStart(2, '0')
  return `${year}-${month}-${day}T${hours}:${minutes}`
}

function openAddEventModal() {
  editingEvent.value = null
  form.reset()
  form.color = '#997B1B'
  form.type = 'meeting'
  form.is_public = true
  showModal.value = true
}

/** تتبع فتح الحدث (قواعد الترتيب) — JSON وليس Inertia */
function postCalendarEventTrack(eventKey: string) {
  if (typeof document === 'undefined')
    return
  fetch('/calendar/track', {
    method: 'POST',
    credentials: 'same-origin',
    headers: jsonInertiaFetchHeaders(),
    body: JSON.stringify({ event_key: eventKey }),
  }).catch(() => {})
}

/** فتح تفاصيل الحدث: عرض فقط إذا لم تكن لديه صلاحية تعديل، أو فتح نموذج التعديل إن وُجدت */
function openEventModal(event: any) {
  editingEvent.value = event
  if (event.event_key)
    postCalendarEventTrack(String(event.event_key))
  form.title = event.title
  form.description = event.description || ''
  form.type = event.type
  form.meeting_type = event.meeting_type ?? null
  form.start_date = formatDateTime(event.start)
  form.end_date = formatDateTime(event.end)
  form.color = event.color
  form.all_day = event.all_day
  form.location = event.location || ''
  form.attendees = event.attendees || []
  form.notes = event.notes || ''
  form.is_recurring = event.is_recurring
  form.recurrence_pattern = null
  form.recurrence_end_date = null
  form.is_public = event.is_public
  showModal.value = true
}

const openEditEventModal = (event: any) => openEventModal(event)

function closeModal() {
  showModal.value = false
  editingEvent.value = null
  form.reset()
}

function submit() {
  if (editingEvent.value) {
    if (typeof editingEvent.value.id !== 'number') {
      closeModal()
      return
    }
    form.put(`/calendar/${editingEvent.value.id}`, {
      onSuccess: () => {
        closeModal()
      },
    })
  }
  else {
    form.post('/calendar', {
      onSuccess: () => {
        closeModal()
      },
    })
  }
}

async function deleteEvent(eventId: number | string) {
  if (typeof eventId !== 'number')
    return
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا الحدث؟')) {
    router.delete(`/calendar/${eventId}`, {
      onSuccess: () => {
        closeModal()
      },
    })
  }
}

function changeView(view: string) {
  currentView.value = view
  let cursor = props.filters?.cursor ?? cursorYmd(cursorDate.value)
  if (view === 'month')
    cursor = cursorYmd(new Date(currentYear.value, currentMonth.value - 1, 1))

  navigateCalendar({ view, cursor })
}

function changeMonth(direction: number) {
  let y = currentYear.value
  let m = currentMonth.value
  m = m + direction
  if (m > 12) {
    m = 1
    y += 1
  }
  else if (m < 1) {
    m = 12
    y -= 1
  }
  currentYear.value = y
  currentMonth.value = m
  const cursor = cursorYmd(new Date(y, m - 1, 1))
  navigateCalendar({ year: y, month: m, cursor })
}

function goToday() {
  const t = new Date()
  currentYear.value = t.getFullYear()
  currentMonth.value = t.getMonth() + 1
  navigateCalendar({
    year: t.getFullYear(),
    month: t.getMonth() + 1,
    cursor: cursorYmd(t),
    view: currentView.value,
  })
}

function shiftCursorByDays(delta: number) {
  const d = new Date(cursorDate.value)
  d.setDate(d.getDate() + delta)
  currentYear.value = d.getFullYear()
  currentMonth.value = d.getMonth() + 1
  navigateCalendar({
    year: d.getFullYear(),
    month: d.getMonth() + 1,
    cursor: cursorYmd(d),
  })
}

function changeYear(delta: number) {
  const y = currentYear.value + delta
  currentYear.value = y
  navigateCalendar({ year: y, cursor: `${y}-01-01` })
}

function toDateString(d: Date): string | null {
  if (Number.isNaN(d.getTime()))
    return null
  try {
    return d.toISOString().split('T')[0]
  }
  catch {
    return null
  }
}

const agendaSortMode = ref<'smart' | 'time'>('smart')

function compareAgendaEvents(a: (typeof props.events)[0], b: (typeof props.events)[0]): number {
  if (agendaSortMode.value === 'smart') {
    const sa = a.smart_score ?? 0
    const sb = b.smart_score ?? 0
    if (sa !== sb)
      return sb - sa
  }
  return a.start.localeCompare(b.start)
}

function getEventsForDay(date: Date) {
  const dateStr = toDateString(date)
  if (!dateStr)
    return []
  const list = filteredEvents.value.filter((event) => {
    const ed = new Date(event.start)
    const eventStr = toDateString(ed)
    return eventStr != null && eventStr === dateStr
  })
  return list.sort(compareAgendaEvents)
}

const weekDays = computed(() => {
  const anchor = new Date(cursorDate.value)
  const dow = anchor.getDay()
  const start = new Date(anchor.getFullYear(), anchor.getMonth(), anchor.getDate() - dow)
  const days: Array<{ date: Date; day: number; key: string; shortLabel: string }> = []
  for (let i = 0; i < 7; i++) {
    const d = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i)
    days.push({
      date: d,
      day: d.getDate(),
      key: d.getTime().toString(),
      shortLabel: `${d.getDate()}/${d.getMonth() + 1}`,
    })
  }
  return days
})

const sortedAgenda = computed(() => [...filteredEvents.value].sort(compareAgendaEvents))

const calendarInsights = computed(() => props.calendarInsights ?? {
  suggestions: [] as Array<{ type: string; title: string; message: string; action_url?: string | null; action_label?: string }>,
  stats: { event_count: 0, conflict_count: 0 },
})

function tierAccent(tier?: string, conflict?: boolean): Record<string, string> {
  if (conflict)
    return { boxShadow: 'inset 0 0 0 2px #c2410c' }
  if (tier === 'critical')
    return { boxShadow: 'inset 0 0 0 2px #b91c1c' }
  if (tier === 'high')
    return { boxShadow: 'inset 0 0 0 2px #ea580c' }
  return {}
}

function eventCellStyle(event: { color: string; smart_tier?: string; has_time_conflict?: boolean }) {
  return {
    backgroundColor: event.color,
    borderLeft: `3px solid ${event.color}`,
    ...tierAccent(event.smart_tier, event.has_time_conflict),
  }
}

const touchStartX = ref<number | null>(null)

function onCalendarTouchStart(e: TouchEvent) {
  touchStartX.value = e.changedTouches[0]?.clientX ?? null
}

function onCalendarTouchEnd(e: TouchEvent) {
  if (touchStartX.value == null)
    return
  const endX = e.changedTouches[0]?.clientX ?? touchStartX.value
  const dx = endX - touchStartX.value
  touchStartX.value = null
  if (Math.abs(dx) < 70)
    return
  if (dx < 0)
    changeMonth(1)
  else
    changeMonth(-1)
}

const showMonthGrid = computed(() => {
  if (currentView.value !== 'month')
    return true
  if (!mobile.value)
    return true
  return !preferMobileAgenda.value
})

const calendarDays = computed(() => {
  const days: Array<{ date: Date; day: number; key: string }> = []
  const y = Math.max(1, Math.min(9999, currentYear.value))
  const m = Math.max(1, Math.min(12, currentMonth.value))
  const firstDay = new Date(y, m - 1, 1)
  if (Number.isNaN(firstDay.getTime()))
    return days
  const startDate = new Date(firstDay)
  startDate.setDate(startDate.getDate() - startDate.getDay())

  for (let i = 0; i < 42; i++) {
    const date = new Date(startDate.getFullYear(), startDate.getMonth(), startDate.getDate() + i)
    days.push({
      date,
      day: date.getDate(),
      key: Number.isNaN(date.getTime()) ? `cell-${i}` : date.getTime().toString(),
    })
  }
  return days
})

/** عرض التفاصيل فقط (بدون تعديل/حذف) عندما المستخدم لديه عرض التقويم فقط */
const isViewOnlyModal = computed(() => {
  const e = editingEvent.value
  return e && !e.editable
})

function formatDisplayDateTime(isoString: string, allDay: boolean) {
  const d = new Date(isoString)
  if (allDay)
    return d.toLocaleDateString('ar-EG', { dateStyle: 'long' })
  return d.toLocaleString('ar-EG', { dateStyle: 'short', timeStyle: 'short' })
}

const weekDayLabels = ['أحد', 'إثنين', 'ثلاثاء', 'أربعاء', 'خميس', 'جمعة', 'سبت']

function moduleLabel(mod?: string): string {
  const m = mod ?? 'calendar'
  return moduleOptions.value.find(o => o.value === m)?.label ?? m
}

function moduleColor(mod?: string): string {
  const m = mod ?? 'calendar'
  return moduleOptions.value.find(o => o.value === m)?.color ?? '#7C3AED'
}

const cursorDayTitle = computed(() => {
  const d = cursorDate.value
  return d.toLocaleDateString('ar-EG', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })
})
</script>

<template>
  <Head title="التقويم" />

  <VRow>
    <VCol cols="12">
      <VCard
        class="calendar-surface"
        @touchstart.passive="onCalendarTouchStart"
        @touchend.passive="onCalendarTouchEnd"
      >
        <VCardTitle class="calendar-header d-flex align-center justify-space-between flex-wrap gap-2 ga-sm-4">
          <h5 class="text-h5 text-sm-h5 mb-0 calendar-title">
            التقويم
          </h5>
          <div class="calendar-actions d-flex flex-wrap gap-2 align-center">
            <template v-if="currentView === 'month'">
              <VBtn
                variant="tonal"
                color="secondary"
                size="small"
                class="calendar-nav-btn"
                @click="changeMonth(-1)"
              >
                <VIcon icon="tabler-chevron-right" size="20" />
              </VBtn>
              <VBtn
                variant="tonal"
                color="secondary"
                size="small"
                class="calendar-nav-btn"
                @click="changeMonth(1)"
              >
                <VIcon icon="tabler-chevron-left" size="20" />
              </VBtn>
            </template>
            <template v-else-if="currentView === 'week'">
              <VBtn
                variant="tonal"
                color="secondary"
                size="small"
                class="calendar-nav-btn"
                @click="shiftCursorByDays(-7)"
              >
                <VIcon icon="tabler-chevron-right" size="20" />
              </VBtn>
              <VBtn
                variant="tonal"
                color="secondary"
                size="small"
                class="calendar-nav-btn"
                @click="shiftCursorByDays(7)"
              >
                <VIcon icon="tabler-chevron-left" size="20" />
              </VBtn>
            </template>
            <template v-else-if="currentView === 'day'">
              <VBtn
                variant="tonal"
                color="secondary"
                size="small"
                class="calendar-nav-btn"
                @click="shiftCursorByDays(-1)"
              >
                <VIcon icon="tabler-chevron-right" size="20" />
              </VBtn>
              <VBtn
                variant="tonal"
                color="secondary"
                size="small"
                class="calendar-nav-btn"
                @click="shiftCursorByDays(1)"
              >
                <VIcon icon="tabler-chevron-left" size="20" />
              </VBtn>
            </template>
            <template v-else>
              <VBtn
                variant="tonal"
                color="secondary"
                size="small"
                class="calendar-nav-btn"
                @click="changeYear(-1)"
              >
                <VIcon icon="tabler-chevron-right" size="20" />
              </VBtn>
              <VBtn
                variant="tonal"
                color="secondary"
                size="small"
                class="calendar-nav-btn"
                @click="changeYear(1)"
              >
                <VIcon icon="tabler-chevron-left" size="20" />
              </VBtn>
            </template>
            <VBtn
              variant="outlined"
              color="primary"
              size="small"
              @click="goToday"
            >
              اليوم
            </VBtn>
            <VBtn
              v-if="canCreate !== false"
              prepend-icon="tabler-plus"
              size="small"
              class="calendar-add-btn"
              @click="openAddEventModal"
            >
              <span class="d-none d-sm-inline">إضافة حدث</span>
              <VIcon class="d-sm-none" icon="tabler-plus" />
            </VBtn>
          </div>
        </VCardTitle>
        <VDivider />
        <VCardText>
          <div class="calendar-hero mb-4">
            <div class="d-flex flex-wrap align-center justify-space-between gap-3">
              <div>
                <div class="text-subtitle-1 font-weight-bold">
                  لوحة التقويم الذكية
                </div>
                <div class="text-body-2 text-medium-emphasis">
                  <template v-if="authUserName">
                    {{ authUserName }} - عرض احترافي لما لك وما عليك حسب الصلاحيات.
                  </template>
                  <template v-else>
                    عرض احترافي لما لك وما عليك حسب الصلاحيات.
                  </template>
                </div>
              </div>
              <VChip
                size="small"
                color="primary"
                variant="tonal"
              >
                {{ filteredEvents.length }} حدث في النطاق الحالي
              </VChip>
            </div>
            <VRow class="mt-2">
              <VCol cols="6" md="3">
                <VCard variant="tonal" color="primary" class="calendar-kpi">
                  <VCardText class="py-3">
                    <div class="text-caption text-medium-emphasis">
                      أحداثي
                    </div>
                    <div class="text-h6">
                      {{ scopeSummary.owned }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol cols="6" md="3">
                <VCard variant="tonal" color="info" class="calendar-kpi">
                  <VCardText class="py-3">
                    <div class="text-caption text-medium-emphasis">
                      مطلوب حضوري
                    </div>
                    <div class="text-h6">
                      {{ scopeSummary.attending }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol cols="6" md="3">
                <VCard variant="tonal" color="success" class="calendar-kpi">
                  <VCardText class="py-3">
                    <div class="text-caption text-medium-emphasis">
                      اليوم
                    </div>
                    <div class="text-h6">
                      {{ scopeSummary.today }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol cols="6" md="3">
                <VCard variant="tonal" color="warning" class="calendar-kpi">
                  <VCardText class="py-3">
                    <div class="text-caption text-medium-emphasis">
                      متأخر
                    </div>
                    <div class="text-h6">
                      {{ scopeSummary.overdue }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>
          </div>

          <VAlert
            v-if="isReadOnly && message"
            type="info"
            variant="tonal"
            class="mb-4"
          >
            {{ message }}
          </VAlert>

          <div
            v-if="calendarInsights.suggestions.length && !isReadOnly"
            class="mb-3 d-flex flex-column gap-2"
          >
            <VAlert
              v-for="(s, si) in calendarInsights.suggestions"
              :key="si"
              :type="s.type === 'overlap' ? 'warning' : 'info'"
              variant="tonal"
              density="compact"
              class="smart-suggestion-alert"
            >
              <div class="text-subtitle-2">
                {{ s.title }}
              </div>
              <div class="text-body-2 mt-1">
                {{ s.message }}
              </div>
              <div
                v-if="s.action_url && s.action_label"
                class="mt-2"
              >
                <VBtn
                  size="small"
                  variant="text"
                  color="primary"
                  :href="s.action_url"
                >
                  {{ s.action_label }}
                </VBtn>
              </div>
            </VAlert>
          </div>

          <div
            v-if="!isReadOnly && (calendarInsights.stats.conflict_count > 0 || filteredEvents.length)"
            class="calendar-agenda-sort-bar d-flex flex-wrap align-center mb-3"
          >
            <span class="text-body-2 text-medium-emphasis calendar-agenda-sort-label">ترتيب القائمة:</span>
            <VBtnToggle
              v-model="agendaSortMode"
              mandatory
              divided
              class="calendar-agenda-sort-toggle"
            >
              <VBtn
                value="smart"
                size="small"
                class="text-none calendar-agenda-sort-btn"
              >
                ذكي (قواعد)
              </VBtn>
              <VBtn
                value="time"
                size="small"
                class="text-none calendar-agenda-sort-btn"
              >
                زمني
              </VBtn>
            </VBtnToggle>
            <VChip
              v-if="calendarInsights.stats.conflict_count > 0"
              size="small"
              color="warning"
              variant="flat"
              class="calendar-conflict-chip"
            >
              {{ calendarInsights.stats.conflict_count }} تعارض وقت
            </VChip>
          </div>

          <div class="calendar-view-toggle mb-3">
            <VBtnToggle
              v-model="currentView"
              mandatory
              density="compact"
              class="calendar-view-btns"
              @update:model-value="changeView"
            >
              <VBtn
                v-for="view in views"
                :key="view.value"
                :value="view.value"
                size="small"
                class="flex-grow-1 flex-sm-grow-0"
              >
                {{ view.label }}
              </VBtn>
            </VBtnToggle>
          </div>

          <div
            v-if="moduleOptions.length"
            class="mb-3 d-flex flex-wrap gap-2 align-center"
          >
            <span class="text-caption text-medium-emphasis me-1">تصفية الوحدات:</span>
            <VChip
              v-for="opt in moduleOptions"
              :key="opt.value"
              :color="selectedModules.includes(opt.value) ? 'primary' : undefined"
              :variant="selectedModules.includes(opt.value) ? 'flat' : 'outlined'"
              size="small"
              class="module-filter-chip"
              @click="selectedModules = selectedModules.includes(opt.value)
                ? selectedModules.filter(x => x !== opt.value)
                : [...selectedModules, opt.value]"
            >
              {{ opt.label }}
            </VChip>
          </div>

          <div
            v-if="moduleOptions.length"
            class="calendar-module-legend mb-4"
          >
            <div
              v-for="opt in moduleOptions"
              :key="`legend-${opt.value}`"
              class="calendar-legend-item"
            >
              <span
                class="calendar-legend-dot"
                :style="{ backgroundColor: moduleColor(opt.value) }"
              />
              <span class="text-caption">{{ opt.label }}</span>
            </div>
          </div>

          <div
            v-if="mobile && currentView === 'month'"
            class="mb-3"
          >
            <VBtnToggle
              v-model="preferMobileAgenda"
              mandatory
              density="compact"
              divided
            >
              <VBtn
                :value="true"
                size="small"
              >
                قائمة
              </VBtn>
              <VBtn
                :value="false"
                size="small"
              >
                شبكة
              </VBtn>
            </VBtnToggle>
          </div>

          <!-- شهر: شبكة أو قائمة (جوال) -->
          <div
            v-if="currentView === 'month' && showMonthGrid"
            class="calendar-wrapper"
          >
            <div class="calendar-grid">
              <div
                v-for="label in weekDayLabels"
                :key="label"
                class="day-cell week-day-header"
              >
                <span class="week-day-label">{{ label }}</span>
              </div>
              <div
                v-for="day in calendarDays"
                :key="day.key"
                class="day-cell"
                :class="{ 'muted-day': day.date.getMonth() !== currentMonth - 1 }"
              >
                <div class="day-number">
                  {{ day.day }}
                </div>
                <div
                  v-for="event in getEventsForDay(day.date)"
                  :key="String(event.id)"
                  class="event-item"
                  :class="{ 'event-item--conflict': event.has_time_conflict }"
                  :style="eventCellStyle(event)"
                  @click="openEventModal(event)"
                >
                  {{ event.title }}
                </div>
              </div>
            </div>
          </div>

          <div
            v-else-if="currentView === 'month' && !showMonthGrid"
            class="mobile-agenda"
          >
            <div
              v-for="event in sortedAgenda"
              :key="String(event.id)"
              class="mobile-agenda-row"
              :class="{ 'mobile-agenda-row--conflict': event.has_time_conflict }"
              :style="tierAccent(event.smart_tier, event.has_time_conflict)"
              @click="openEventModal(event)"
            >
              <div
                class="mobile-agenda-dot"
                :style="{ backgroundColor: event.color }"
              />
              <div class="mobile-agenda-body">
                <div class="mobile-agenda-title">
                  {{ event.title }}
                </div>
                <div class="mobile-agenda-meta text-caption text-medium-emphasis">
                  {{ formatDisplayDateTime(event.start, event.all_day) }}
                  · {{ moduleLabel(event.source_module) }}
                </div>
                <div
                  v-if="event.smart_labels?.length"
                  class="mobile-agenda-chips d-flex flex-wrap gap-1 mt-1"
                >
                  <VChip
                    v-for="(lb, li) in event.smart_labels"
                    :key="li"
                    size="x-small"
                    variant="tonal"
                    density="compact"
                  >
                    {{ lb }}
                  </VChip>
                </div>
              </div>
              <VIcon
                icon="tabler-chevron-left"
                size="18"
                class="text-medium-emphasis"
              />
            </div>
            <DsEmptyState
              v-if="!sortedAgenda.length"
              compact
              class="pa-2"
              title="لا توجد أحداث في هذه الفترة"
              description="جرّب تغيير العرض أو إضافة حدث من زر الإضافة."
              icon="tabler-calendar-event"
            />
          </div>

          <!-- أسبوع -->
          <div
            v-else-if="currentView === 'week'"
            class="calendar-wrapper week-scroll"
          >
            <div class="week-grid">
              <div
                v-for="(d, idx) in weekDays"
                :key="d.key"
                class="week-col"
              >
                <div class="week-col-head">
                  {{ weekDayLabels[idx] }} · {{ d.shortLabel }}
                </div>
                <div class="week-col-body">
                  <div
                    v-for="event in getEventsForDay(d.date)"
                    :key="String(event.id)"
                    class="event-item week-event"
                    :class="{ 'event-item--conflict': event.has_time_conflict }"
                    :style="eventCellStyle(event)"
                    @click="openEventModal(event)"
                  >
                    {{ event.title }}
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- يوم -->
          <div
            v-else-if="currentView === 'day'"
            class="day-agenda pa-2"
          >
            <div class="text-subtitle-2 mb-3">
              {{ cursorDayTitle }}
            </div>
            <div
              v-for="event in getEventsForDay(cursorDate)"
              :key="String(event.id)"
              class="mobile-agenda-row mb-2"
              :class="{ 'mobile-agenda-row--conflict': event.has_time_conflict }"
              :style="tierAccent(event.smart_tier, event.has_time_conflict)"
              @click="openEventModal(event)"
            >
              <div
                class="mobile-agenda-dot"
                :style="{ backgroundColor: event.color }"
              />
              <div class="mobile-agenda-body">
                <div class="mobile-agenda-title">
                  {{ event.title }}
                </div>
                <div class="mobile-agenda-meta text-caption text-medium-emphasis">
                  {{ formatDisplayDateTime(event.start, event.all_day) }}
                  · {{ moduleLabel(event.source_module) }}
                </div>
                <div
                  v-if="event.smart_labels?.length"
                  class="mobile-agenda-chips d-flex flex-wrap gap-1 mt-1"
                >
                  <VChip
                    v-for="(lb, li) in event.smart_labels"
                    :key="li"
                    size="x-small"
                    variant="tonal"
                    density="compact"
                  >
                    {{ lb }}
                  </VChip>
                </div>
              </div>
            </div>
            <DsEmptyState
              v-if="!getEventsForDay(cursorDate).length"
              compact
              class="pa-2"
              title="لا توجد أحداث في هذا اليوم"
              description="انتقل ليوم آخر أو أنشئ حدثاً جديداً."
              icon="tabler-calendar-event"
            />
          </div>

          <!-- سنة: قائمة زمنية -->
          <div
            v-else
            class="year-agenda"
          >
            <div
              v-for="event in sortedAgenda"
              :key="String(event.id)"
              class="mobile-agenda-row"
              :class="{ 'mobile-agenda-row--conflict': event.has_time_conflict }"
              :style="tierAccent(event.smart_tier, event.has_time_conflict)"
              @click="openEventModal(event)"
            >
              <div
                class="mobile-agenda-dot"
                :style="{ backgroundColor: event.color }"
              />
              <div class="mobile-agenda-body">
                <div class="mobile-agenda-title">
                  {{ event.title }}
                </div>
                <div class="mobile-agenda-meta text-caption text-medium-emphasis">
                  {{ formatDisplayDateTime(event.start, event.all_day) }}
                  · {{ moduleLabel(event.source_module) }}
                </div>
                <div
                  v-if="event.smart_labels?.length"
                  class="mobile-agenda-chips d-flex flex-wrap gap-1 mt-1"
                >
                  <VChip
                    v-for="(lb, li) in event.smart_labels"
                    :key="li"
                    size="x-small"
                    variant="tonal"
                    density="compact"
                  >
                    {{ lb }}
                  </VChip>
                </div>
              </div>
              <VIcon
                icon="tabler-chevron-left"
                size="18"
                class="text-medium-emphasis"
              />
            </div>
            <DsEmptyState
              v-if="!sortedAgenda.length"
              compact
              class="pa-2"
              title="لا توجد أحداث في هذه السنة"
              description="يمكنك إضافة أحداث أو تغيير السنة المعروضة."
              icon="tabler-calendar-event"
            />
          </div>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>

  <!-- Event Modal: عرض التفاصيل فقط أو نموذج إضافة/تعديل -->
  <VDialog
    v-model="showModal"
    :max-width="mobile ? undefined : 600"
    :fullscreen="mobile"
    persistent
    class="calendar-event-dialog"
    content-class="calendar-event-dialog-content"
  >
    <VCard>
      <VCardTitle>
        {{ isViewOnlyModal ? 'تفاصيل الحدث' : (editingEvent ? 'تعديل حدث' : 'إضافة حدث جديد') }}
      </VCardTitle>
      <VDivider />
      <VCardText>
        <!-- عرض التفاصيل فقط (عرض التقويم فقط) -->
        <div
          v-if="isViewOnlyModal && editingEvent"
          class="event-detail-view"
        >
          <VRow dense>
            <VCol cols="12">
              <div class="text-subtitle-1 font-weight-medium mb-1">
                العنوان
              </div>
              <div class="text-body-2">
                {{ editingEvent.title }}
              </div>
            </VCol>
            <VCol
              v-if="editingEvent.description"
              cols="12"
            >
              <div class="text-subtitle-1 font-weight-medium mb-1">
                الوصف
              </div>
              <div class="text-body-2">
                {{ editingEvent.description }}
              </div>
            </VCol>
            <VCol cols="12">
              <div class="text-subtitle-1 font-weight-medium mb-1">
                نوع الحدث
              </div>
              <div class="text-body-2">
                {{ editingEvent.type_label || eventTypes.find(t => t.value === editingEvent.type)?.label || editingEvent.type }}
              </div>
            </VCol>
            <VCol
              v-if="editingEvent.source_module"
              cols="12"
            >
              <div class="text-subtitle-1 font-weight-medium mb-1">
                الوحدة
              </div>
              <div class="text-body-2">
                {{ moduleLabel(editingEvent.source_module) }}
              </div>
            </VCol>
            <VCol
              v-if="editingEvent.has_time_conflict"
              cols="12"
            >
              <VAlert
                type="warning"
                variant="tonal"
                density="compact"
              >
                تعارض وقت محتمل مع حدث آخر في نفس الفترة.
              </VAlert>
            </VCol>
            <VCol
              v-if="editingEvent.smart_labels?.length"
              cols="12"
            >
              <div class="text-subtitle-1 font-weight-medium mb-2">
                تنبيهات التنظيم
              </div>
              <div class="d-flex flex-wrap gap-1">
                <VChip
                  v-for="(lb, li) in editingEvent.smart_labels"
                  :key="li"
                  size="small"
                  variant="tonal"
                  density="comfortable"
                >
                  {{ lb }}
                </VChip>
              </div>
            </VCol>
            <VCol
              cols="12"
              md="6"
            >
              <div class="text-subtitle-1 font-weight-medium mb-1">
                البداية
              </div>
              <div class="text-body-2">
                {{ formatDisplayDateTime(editingEvent.start, editingEvent.all_day) }}
              </div>
            </VCol>
            <VCol
              cols="12"
              md="6"
            >
              <div class="text-subtitle-1 font-weight-medium mb-1">
                النهاية
              </div>
              <div class="text-body-2">
                {{ formatDisplayDateTime(editingEvent.end, editingEvent.all_day) }}
              </div>
            </VCol>
            <VCol
              v-if="editingEvent.location"
              cols="12"
            >
              <div class="text-subtitle-1 font-weight-medium mb-1">
                الموقع
              </div>
              <div class="text-body-2">
                {{ editingEvent.location }}
              </div>
            </VCol>
            <VCol
              v-if="editingEvent.attendee_names?.length"
              cols="12"
            >
              <div class="text-subtitle-1 font-weight-medium mb-1">
                الحاضرون
              </div>
              <div class="text-body-2">
                {{ (editingEvent.attendee_names || []).join('، ') }}
              </div>
            </VCol>
            <VCol
              v-if="editingEvent.notes"
              cols="12"
            >
              <div class="text-subtitle-1 font-weight-medium mb-1">
                ملاحظات
              </div>
              <div class="text-body-2">
                {{ editingEvent.notes }}
              </div>
            </VCol>
            <VCol
              v-if="editingEvent.action_url"
              cols="12"
            >
              <VBtn
                color="primary"
                variant="flat"
                block
                :href="editingEvent.action_url"
                target="_blank"
                rel="noopener"
              >
                فتح في النظام
              </VBtn>
            </VCol>
            <VCol cols="12">
              <VBtn
                variant="tonal"
                color="secondary"
                block
                @click="closeModal"
              >
                إغلاق
              </VBtn>
            </VCol>
          </VRow>
        </div>

        <!-- نموذج إضافة/تعديل -->
        <VForm
          v-else
          @submit.prevent="submit"
        >
          <FormFeedbackSummary :inertia-form="form" />

          <VRow>
            <VCol cols="12">
              <AppTextField
                v-model="form.title"
                label="عنوان الحدث"
                required
                :error-messages="form.errors.title"
              />
            </VCol>

            <VCol cols="12">
              <AppTextarea
                v-model="form.description"
                label="الوصف"
                rows="3"
                :error-messages="form.errors.description"
              />
            </VCol>

            <VCol
              cols="12"
              md="6"
            >
              <AppSelect
                v-model="form.type"
                :items="eventTypes"
                item-title="label"
                item-value="value"
                label="نوع الحدث"
                required
                :error-messages="form.errors.type"
              />
            </VCol>

            <VCol
              v-if="form.type === 'meeting' && (props.meetingTypes?.length || form.meeting_type)"
              cols="12"
              md="6"
            >
              <AppSelect
                v-model="form.meeting_type"
                :items="[...new Set([...(props.meetingTypes ?? []), ...(form.meeting_type ? [form.meeting_type] : [])])]"
                label="نوع الاجتماع"
                clearable
                :error-messages="form.errors.meeting_type"
              />
            </VCol>

            <VCol
              cols="12"
              md="6"
            >
              <AppTextField
                v-model="form.color"
                label="لون الحدث"
                type="color"
                :error-messages="form.errors.color"
              />
            </VCol>

            <VCol
              cols="12"
              md="6"
            >
              <AppDateTimePicker
                v-model="form.start_date"
                label="تاريخ ووقت البداية"
                required
                :error-messages="form.errors.start_date"
              />
            </VCol>

            <VCol
              cols="12"
              md="6"
            >
              <AppDateTimePicker
                v-model="form.end_date"
                label="تاريخ ووقت النهاية"
                required
                :error-messages="form.errors.end_date"
              />
            </VCol>

            <VCol cols="12">
              <VCheckbox
                v-model="form.all_day"
                label="طوال اليوم"
              />
            </VCol>

            <VCol cols="12">
              <AppTextField
                v-model="form.location"
                label="الموقع"
                :error-messages="form.errors.location"
              />
            </VCol>

            <VCol cols="12">
              <AppSelect
                v-model="form.attendees"
                :items="[
                  ...users.map(u => ({ title: u.name, value: u.id })),
                  ...clients.map(c => ({ title: `${c.name} (${c.company || 'عميل'})`, value: `client_${c.id}` })),
                ]"
                item-title="title"
                item-value="value"
                label="الحاضرون"
                multiple
                chips
                :error-messages="form.errors.attendees"
              />
            </VCol>

            <VCol cols="12">
              <VCheckbox
                v-model="form.is_recurring"
                label="حدث متكرر"
              />
            </VCol>

            <VCol
              v-if="form.is_recurring"
              cols="12"
              md="6"
            >
              <AppSelect
                v-model="form.recurrence_pattern"
                :items="recurrencePatterns"
                item-title="label"
                item-value="value"
                label="نمط التكرار"
                :error-messages="form.errors.recurrence_pattern"
              />
            </VCol>

            <VCol
              v-if="form.is_recurring"
              cols="12"
              md="6"
            >
              <AppDateTimePicker
                v-model="form.recurrence_end_date"
                label="تاريخ انتهاء التكرار"
                :error-messages="form.errors.recurrence_end_date"
              />
            </VCol>

            <VCol cols="12">
              <VCheckbox
                v-model="form.is_public"
                label="حدث عام (مرئي للجميع)"
              />
            </VCol>

            <VCol cols="12">
              <AppTextarea
                v-model="form.notes"
                label="ملاحظات"
                rows="3"
                :error-messages="form.errors.notes"
              />
            </VCol>

            <VCol cols="12">
              <div class="d-flex gap-4">
                <VBtn
                  type="submit"
                  :loading="form.processing"
                >
                  {{ editingEvent ? 'تحديث' : 'حفظ' }}
                </VBtn>
                <VBtn
                  v-if="editingEvent && typeof editingEvent.id === 'number' && editingEvent.deletable"
                  color="error"
                  variant="tonal"
                  @click="deleteEvent(editingEvent.id)"
                >
                  حذف
                </VBtn>
                <VBtn
                  variant="tonal"
                  color="secondary"
                  @click="closeModal"
                >
                  إلغاء
                </VBtn>
              </div>
            </VCol>
          </VRow>
        </VForm>
      </VCardText>
    </VCard>
  </VDialog>

  <VBtn
    v-if="mobile && props.canCreate && !isReadOnly"
    class="calendar-quick-add-fab"
    color="primary"
    size="large"
    icon
    elevation="6"
    aria-label="إضافة حدث"
    @click="openAddEventModal"
  >
    <VIcon icon="tabler-plus" />
  </VBtn>
</template>

<style scoped>
.calendar-header {
  padding-block: 0.75rem;
  padding-inline: 1rem;
}
.calendar-hero {
  border: 1px solid rgba(var(--v-border-color), 0.55);
  border-radius: 14px;
  padding: 0.9rem;
  background: linear-gradient(135deg, rgba(var(--v-theme-primary), 0.06), rgba(var(--v-theme-surface), 0.8));
}
.calendar-kpi {
  border-radius: 12px;
}
.calendar-module-legend {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 12px;
  border: 1px dashed rgba(var(--v-border-color), 0.6);
  border-radius: 12px;
  padding: 0.6rem 0.75rem;
}
.calendar-legend-item {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}
.calendar-legend-dot {
  width: 10px;
  height: 10px;
  border-radius: 999px;
  display: inline-block;
}

/* شريط ترتيب قائمة الأجندة — عرض كافٍ للنص العربي */
.calendar-agenda-sort-bar {
  gap: 0.75rem 1.25rem;
  row-gap: 0.75rem;
}

.calendar-agenda-sort-label {
  flex: 0 0 auto;
  padding-block: 0.125rem;
}

.calendar-agenda-sort-toggle {
  flex: 0 1 auto;
  min-width: min(100%, 20rem);
}

.calendar-agenda-sort-toggle :deep(.v-btn) {
  min-height: 2.5rem;
  min-width: 7.75rem;
  padding-inline: 1rem !important;
  white-space: nowrap;
  font-size: 0.875rem;
  line-height: 1.35;
}

.calendar-conflict-chip {
  flex: 0 0 auto;
  font-weight: 600;
  padding-inline: 0.75rem !important;
}

.calendar-view-toggle {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.calendar-view-btns {
  flex-wrap: wrap;
  min-width: min-content;
}

.calendar-wrapper {
  width: 100%;
  overflow-x: auto;
  overflow-y: hidden;
  -webkit-overflow-scrolling: touch;
  margin-inline: -0.5rem;
  padding-inline: 0.5rem;
}

.calendar-grid {
  display: grid;
  grid-template-columns: repeat(7, 1fr);
  gap: 1px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  min-width: min(280px, 100%);
}

.week-day-header {
  min-height: 0;
  padding-block: 6px;
  font-size: 0.75rem;
  font-weight: 600;
  text-align: center;
  background: rgba(var(--v-theme-on-surface), 0.04);
}

.week-day-label {
  display: block;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.day-cell {
  min-height: 100px;
  padding: 8px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgb(var(--v-theme-surface));
}

.day-number {
  font-weight: 600;
  margin-bottom: 4px;
}

.event-item {
  padding: 4px 8px;
  margin: 2px 0;
  border-radius: 4px;
  color: white;
  font-size: 0.875rem;
  cursor: pointer;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.event-item:hover {
  opacity: 0.8;
}

/* شاشات صغيرة (جوال) */
@media (max-width: 599px) {
  .calendar-header {
    padding-block: 0.5rem;
    padding-inline: 0.75rem;
  }

  .calendar-title {
    font-size: 1.25rem !important;
  }
  .calendar-hero {
    padding: 0.75rem;
  }

  .calendar-actions {
    width: 100%;
    justify-content: flex-end;
  }

  .calendar-agenda-sort-bar {
    flex-direction: column;
    align-items: stretch;
    gap: 0.625rem;
  }

  .calendar-agenda-sort-toggle {
    width: 100%;
    min-width: 0;
  }

  .calendar-agenda-sort-toggle :deep(.v-btn) {
    flex: 1 1 50%;
    min-width: 0;
    white-space: normal;
    text-align: center;
    line-height: 1.35;
    padding-block: 0.5rem !important;
  }

  .calendar-conflict-chip {
    align-self: flex-start;
  }

  .calendar-view-btns {
    width: 100%;
  }

  .calendar-view-btns :deep(.v-btn) {
    flex: 1 1 45%;
    min-width: 0;
    font-size: 0.8125rem;
  }

  .calendar-wrapper {
    margin-inline: -0.25rem;
    padding-inline: 0.25rem;
  }

  .calendar-grid {
    min-width: min(260px, 100%);
    gap: 1px;
  }

  .week-day-header {
    padding: 4px 2px;
    font-size: 0.6875rem;
  }

  .day-cell:not(.week-day-header) {
    min-height: 72px;
    padding: 4px 6px;
  }

  .day-number {
    font-size: 0.8125rem;
    margin-bottom: 2px;
  }

  .event-item {
    padding: 2px 6px;
    margin: 1px 0;
    font-size: 0.75rem;
  }
}

/* شاشات صغيرة جداً */
@media (max-width: 399px) {
  .week-day-header {
    font-size: 0.625rem;
    padding-block: 3px;
  }

  .day-cell:not(.week-day-header) {
    min-height: 64px;
    padding: 3px 4px;
  }

  .day-number {
    font-size: 0.75rem;
  }

  .event-item {
    font-size: 0.6875rem;
    padding: 2px 4px;
  }
}

.muted-day {
  opacity: 0.45;
}

.week-scroll {
  overflow-x: auto;
}

.week-grid {
  display: grid;
  grid-template-columns: repeat(7, minmax(96px, 1fr));
  gap: 4px;
  min-width: min(680px, 100%);
}

.week-col {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 8px;
  background: rgb(var(--v-theme-surface));
  min-height: 220px;
  display: flex;
  flex-direction: column;
}

.week-col-head {
  font-size: 0.7rem;
  font-weight: 600;
  padding: 6px 8px;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgba(var(--v-theme-on-surface), 0.04);
  text-align: center;
}

.week-col-body {
  padding: 6px;
  flex: 1;
}

.week-event {
  color: #fff;
  font-size: 0.75rem;
  white-space: normal;
  line-height: 1.25;
}

.mobile-agenda,
.year-agenda {
  display: flex;
  flex-direction: column;
  gap: 0;
}

.mobile-agenda-row {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 14px;
  border-radius: 10px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  margin-bottom: 8px;
  cursor: pointer;
  background: rgb(var(--v-theme-surface));
  min-height: 48px;
}

.mobile-agenda-row:active {
  opacity: 0.92;
}

.mobile-agenda-row--conflict {
  background: rgba(var(--v-theme-warning), 0.06);
}

.calendar-quick-add-fab {
  position: fixed;
  /* تحت درج القائمة الجانبية، فوق شريط التبويب على الموبايل */
  z-index: 1003;
  inset-inline-end: max(16px, env(safe-area-inset-right));
  bottom: max(20px, env(safe-area-inset-bottom));
}

@media (max-width: 919px) {
  .calendar-quick-add-fab {
    bottom: calc(
      var(--app-mobile-bottom-nav-height, 56px) + env(safe-area-inset-bottom, 0px) + 16px
    );
  }
}

.mobile-agenda-dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  flex-shrink: 0;
}

.mobile-agenda-body {
  flex: 1;
  min-width: 0;
}

.mobile-agenda-title {
  font-weight: 600;
  font-size: 0.9375rem;
  line-height: 1.3;
  overflow: hidden;
  text-overflow: ellipsis;
}

.mobile-agenda-meta {
  margin-top: 2px;
}

.module-filter-chip {
  user-select: none;
}
</style>
