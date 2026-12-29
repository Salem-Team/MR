<script setup lang="ts">
/** لوحة التحكم: عرض فقط، بلا أزرار إضافة أو تعديل أو تسجيل؛ الكروت تفتح صفحاتها. الأرقام من DashboardBoardsService. */
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useTheme } from 'vuetify'
import VueApexCharts from 'vue3-apexcharts'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { usePermission } from '@/composables/usePermission'
import { createProjectChatEcho } from '@/projectChatEcho'
import { formatTime } from '@/utils/date'
import { safeRoute } from '@/utils/route'
import { tenantDeniesPath } from '@/utils/tenantModules'

interface Boards {
  clients: { total: number; new_month: number; late_follow_ups: number; pipeline: Array<{ name: string; color: string | null; count: number }> } | null
  projects: {
    total: number
    active: number
    late: number
    /** في التاريخ السابق فقط: مشاريع حالتها مستنتجة من مواعيدها */
    estimated?: number
    by_status: Array<{ key: string; label: string; count: number }>
    rows: Array<{ id: number; name: string; client: string | null; manager: string | null; progress: number | null; end_date: string | null; late: boolean }>
  } | null
  tasks: {
    open: number
    overdue: number
    due_week: number
    rows: Array<{ id: number; name: string; project: string | null; assignee: string | null; due_date: string; overdue_days: number; status: string | null }>
  } | null
  finance: {
    due_total: number
    due_count: number
    late_total: number
    late_count: number
    trend: Array<{ month: string; invoiced: number; collected: number }>
    rows: Array<{ id: number; number: string; client: string | null; remaining: number; due_date: string | null; late: boolean }>
    payments: Array<{ id: number; client: string | null; amount: number; method: string; date: string | null }>
  } | null
  stock: { items: number; low: number; low_enabled: boolean; rows: Array<{ id: number; name: string; warehouse: string | null; free: number; unit: string | null }> } | null
}
interface Live {
  hasOpenSessionToday?: boolean
  todayWorkSeconds?: number
  openSessionStart?: string | null
  attendanceSummaryToday?: { present_count: number; incomplete_count: number; total_worked_minutes: number } | null
}

defineOptions({ inheritAttrs: false })
const props = defineProps<Live & {
  roleLabel?: string
  /** يوم سابق معروض، أو فارغ للوحة الحية */
  asOf?: string | null
  boards?: Boards | null
  canViewContracts?: boolean
  contractsStats?: { active_contracts: number; total_revenue: number } | null
  employeeStats?: { my_tasks_count: number; my_tasks_completed: number; my_tasks_pending: number; leaves_balance: number; leaves_pending: number } | null
  activityTimeline?: Array<{ type: string; title: string; description: string; date: string }>
  enabledModules?: Array<{ key: string; label_ar: string; route: string | null; icon: string; color: string; stats: Array<{ label: string; value: number | string }> }>
  canRecordAttendance?: boolean
  attendanceToday?: { check_in: string | null; check_out: string | null } | null
  dashboardCacheVersion?: number
  dashboardBroadcastTenantKey?: string
}>()

const page = usePage()
const theme = useTheme()
const isDark = computed(() => theme.global.current.value.dark)

const num = (v: number) => new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(v)
const money = (v: number) => `${num(v)} ج.م`
const share = (n: number, total: number) => (total ? Math.round((n / total) * 100) : 0)
// التنقل الداخلي يوصّل التاريخ 2026/1/1 والتحميل المباشر 2026-01-01
const parseDate = (d: string) => new Date(d.replaceAll('-', '/'))
const day = (d: string | null) => (d ? new Intl.DateTimeFormat('ar-EG-u-nu-latn', { day: 'numeric', month: 'short', year: 'numeric' }).format(parseDate(d)) : '—')

// ——— عرض يوم سابق: ‎/dashboard?date= ———
const localIso = (d: Date) => [d.getFullYear(), d.getMonth() + 1, d.getDate()].map(n => String(n).padStart(2, '0')).join('-')
const maxDay = localIso(new Date())
const selectedDay = computed(() => (props.asOf ? localIso(parseDate(props.asOf)) : maxDay))
const longDay = computed(() => parseDate(selectedDay.value).toLocaleDateString('ar-EG-u-nu-latn', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }))
const loadingDay = ref(false)

function showDay(date: string) {
  router.get(safeRoute('dashboard'), date && date < maxDay ? { date } : {}, {
    preserveState: true,
    preserveScroll: true,
    onStart: () => { loadingDay.value = true },
    onFinish: () => { loadingDay.value = false },
  })
}
const dayMenu = ref(false)
function pickDay(date: string) {
  dayMenu.value = false
  if (date && date !== selectedDay.value)
    showDay(date)
}
function shiftDay(from: string, days: number) {
  const d = parseDate(from)
  d.setDate(d.getDate() + days)

  return localIso(d)
}
const dayLabel = computed(() => {
  const prefix = { [maxDay]: 'اليوم', [shiftDay(maxDay, -1)]: 'أمس' }[selectedDay.value]

  return prefix
    ? `${prefix}، ${parseDate(selectedDay.value).toLocaleDateString('ar-EG-u-nu-latn', { day: 'numeric', month: 'long' })}`
    : longDay.value
})
const quickDays = [
  { label: 'اليوم', date: maxDay },
  { label: 'أمس', date: shiftDay(maxDay, -1) },
  { label: 'من أسبوع', date: shiftDay(maxDay, -7) },
  { label: 'آخر الشهر السابق', date: shiftDay(`${maxDay.slice(0, 8)}01`, -1) },
  { label: 'آخر السنة السابقة', date: `${Number(maxDay.slice(0, 4)) - 1}-12-31` },
]
const greeting = computed(() => {
  const name = String((page.props.auth as { user?: { name?: string } } | undefined)?.user?.name ?? '').split(' ')[0]

  return `${new Date().getHours() < 12 ? 'صباح الخير' : 'مساء الخير'}${name ? `، ${name}` : ''}`
})

// أقسام قد لا يشملها اشتراك المستأجر
function allowed<T>(board: T | null | undefined, path: string): T | null {
  return board && !tenantDeniesPath(path) ? board : null
}
const clients = computed(() => allowed(props.boards?.clients, '/leads'))
const projects = computed(() => allowed(props.boards?.projects, '/projects'))
const tasks = computed(() => allowed(props.boards?.tasks, '/work/tasks'))
const finance = computed(() => allowed(props.boards?.finance, '/finance/invoices'))
const stock = computed(() => allowed(props.boards?.stock, '/inventory'))
const hasAttendance = !tenantDeniesPath('/hr/attendance')

// ——— الحضور: تحديث حي للعرض فقط، والتسجيل من صفحة الحضور ———
const live = ref<Live | null>(null)
const attendance = computed<Live>(() => (props.asOf ? props : live.value ?? props))
const now = ref(Date.now())
const showWorkClock = computed(() => hasAttendance && !!((props.canRecordAttendance && !props.asOf) || attendance.value.hasOpenSessionToday || attendance.value.todayWorkSeconds))
const workClock = computed(() => {
  const start = attendance.value.openSessionStart
  const total = Math.floor((attendance.value.todayWorkSeconds ?? 0) + (start ? Math.max(0, now.value - new Date(start).getTime()) / 1000 : 0))

  return [Math.floor(total / 3600), Math.floor(total / 60) % 60, total % 60].map(n => String(n).padStart(2, '0')).join(':')
})

/** لون الهوية قد يكون أسود فيختفي في الوضع الغامق: بدون لون يأخذ العنصر لون النص */
const ink = (color?: string | null) => (!color || color === 'primary' || color === 'secondary' ? undefined : color)

// ——— روابط الكروت: لا رابط لصفحة لا يفتحها المستخدم ———
const { hasPermission, hasAllPermissions } = usePermission()

function link(path: string, permissions: string[], query: Record<string, string> = {}): string | undefined {
  if (tenantDeniesPath(path) || !hasAllPermissions(permissions))
    return undefined
  const q = new URLSearchParams(query).toString()

  return q ? `${path}?${q}` : path
}
const links = computed(() => {
  const past = !!props.asOf
  // أرقام اللوحة تشمل العملاء المحتملين
  const all: Record<string, string> = hasPermission('leads.view') ? { potential: 'all' } : {}

  return {
    clients: link('/leads', ['clients.view'], all),
    followUps: link('/leads', ['clients.view'], past ? all : { ...all, segment: 'overdue' }),
    projects: link('/projects', ['work.projects.view']),
    activeProjects: link('/projects', ['work.projects.view'], past ? {} : { status: 'in_progress' }),
    contracts: link('/work/contracts', ['work.contracts.view'], past ? {} : { status: 'active' }),
    payments: link('/finance/payments', ['finance.dashboard.view', 'finance.payments.view'], { status: 'completed' }),
    invoices: link('/finance/invoices', ['finance.dashboard.view', 'finance.invoices.view']),
    tasks: link('/work/tasks', ['work.tasks.view']),
    lateTasks: link('/work/tasks', ['work.tasks.view'], past ? {} : { overdue: '1' }),
    // الأقل كمية أولاً: فلتر «منخفض» هناك لا يشمل ما نفد
    stock: link('/inventory/items', ['warehouses.main.view', 'warehouses.items.view'], { sort_by: 'quantity', sort_direction: 'asc' }),
    attendance: link('/hr/attendance', ['hr.attendance.view'], { date_from: selectedDay.value, date_to: selectedDay.value }),
    leaves: link('/hr/leaves', ['hr.leaves.view']),
  }
})
function moduleHref(m: { key: string; route: string | null }) {
  // كارت الموارد البشرية يظهر لمن يرى الموظفين دون لوحة القسم
  if (m.key === 'hr' && !hasPermission('hr.dashboard.view'))
    return link('/hr/employees', ['hr.employees.view'])

  return m.route ? safeRoute(m.route) : undefined
}

interface Card { label: string; value: string; hint: string; icon: string; color: string; href?: string; alert?: boolean }

const cards = computed(() => {
  const out: Card[] = []
  const c = clients.value
  const p = projects.value
  const t = tasks.value
  const f = finance.value
  const s = stock.value
  const a = hasAttendance ? attendance.value.attendanceSummaryToday : null
  if (c) {
    out.push({ label: 'إجمالي العملاء', href: links.value.clients, value: num(c.total), hint: `${num(c.new_month)} جديد ${props.asOf ? 'في شهرها' : 'هذا الشهر'}`, icon: 'tabler-users', color: 'primary' })
    out.push({ label: 'متابعات متأخرة', href: links.value.followUps, value: num(c.late_follow_ups), hint: c.late_follow_ups ? 'عملاء فات موعد متابعتهم' : 'كل المتابعات في موعدها', icon: 'tabler-phone-call', color: c.late_follow_ups ? 'error' : 'success', alert: c.late_follow_ups > 0 })
  }
  if (p)
    out.push({ label: 'مشاريع قيد التنفيذ', href: links.value.activeProjects, value: num(p.active), hint: p.late ? `${num(p.late)} تجاوز موعد التسليم` : `من إجمالي ${num(p.total)}`, icon: 'tabler-building-community', color: 'info' })
  if (props.canViewContracts && props.contractsStats)
    out.push({ label: 'العقود السارية', href: links.value.contracts, value: num(props.contractsStats.active_contracts), hint: `بقيمة ${money(props.contractsStats.total_revenue)}`, icon: 'tabler-file-certificate', color: 'secondary' })
  if (f) {
    const [prev, current] = f.trend.slice(-2)
    out.push({ label: 'تحصيلات الشهر', href: links.value.payments, value: money(current.collected), hint: `الشهر السابق ${money(prev.collected)}`, icon: 'tabler-cash', color: 'success' })
    out.push({ label: 'مستحقات لم تُحصَّل', href: links.value.invoices, value: money(f.due_total), hint: f.late_count ? `${num(f.late_count)} متأخرة بقيمة ${money(f.late_total)}` : `${num(f.due_count)} فاتورة مفتوحة`, icon: 'tabler-file-invoice', color: f.late_count ? 'error' : 'warning', alert: f.late_count > 0 })
  }
  if (t)
    out.push({ label: 'مهام متأخرة', href: links.value.lateTasks, value: num(t.overdue), hint: `${num(t.due_week)} تستحق خلال 7 أيام`, icon: 'tabler-clock-exclamation', color: t.overdue ? 'error' : 'success', alert: t.overdue > 0 })
  if (s)
    out.push({ label: 'أصناف منخفضة', href: links.value.stock, value: s.low_enabled ? num(s.low) : '—', hint: s.low_enabled ? `من ${num(s.items)} صنف` : 'حد التنبيه غير مضبوط', icon: 'tabler-package', color: s.low ? 'warning' : 'success', alert: s.low > 0 })
  if (a)
    out.push({ label: props.asOf ? 'الحضور' : 'حضور اليوم', href: links.value.attendance, value: num(a.present_count), hint: `${num(a.incomplete_count)} لم يسجل انصرافه`, icon: 'tabler-fingerprint', color: 'primary' })

  const e = props.employeeStats
  if (e) {
    out.push({ label: 'مهامي', href: links.value.tasks, value: num(e.my_tasks_count), hint: `${num(e.my_tasks_completed)} مكتملة، ${num(e.my_tasks_pending)} مفتوحة`, icon: 'tabler-checklist', color: 'info' })
    out.push({ label: 'رصيد إجازاتي', href: links.value.leaves, value: `${num(e.leaves_balance)} يوم`, hint: `${num(e.leaves_pending)} طلب معلق`, icon: 'tabler-beach', color: 'secondary' })
  }

  return out
})

/** أقسام ليس لها كارت في الأعلى */
const COVERED = ['clients', 'work_projects', 'work_tasks', 'work_contracts', 'finance', 'warehouses', 'hr_attendance', 'reports']
const modules = computed(() => (props.enabledModules ?? [])
  .filter(m => !COVERED.includes(m.key) && m.stats.length && !(m.route && tenantDeniesPath(safeRoute(m.route)))))

// ——— الرسوم ———
const foreColor = computed(() => (isDark.value ? '#cbd5e1' : '#475569'))
const compact = (v: number) => new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 }).format(v)
const trendSeries = computed(() => [
  { name: 'فواتير صادرة', data: finance.value?.trend.map(m => m.invoiced) ?? [] },
  { name: 'تحصيلات', data: finance.value?.trend.map(m => m.collected) ?? [] },
])
const trendOptions = computed(() => ({
  chart: { type: 'area', background: 'transparent', toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: foreColor.value },
  theme: { mode: isDark.value ? 'dark' : 'light' },
  colors: ['#2563eb', '#16a34a'],
  stroke: { curve: 'smooth', width: 3 },
  fill: { type: 'gradient', gradient: { opacityFrom: 0.2, opacityTo: 0.02 } },
  markers: { size: 4, strokeWidth: 0 },
  dataLabels: { enabled: false },
  grid: { borderColor: isDark.value ? '#334155' : '#e2e8f0', strokeDashArray: 4 },
  xaxis: { categories: finance.value?.trend.map(m => new Intl.DateTimeFormat('ar-EG', { month: 'long' }).format(parseDate(m.month))) ?? [] },
  yaxis: { opposite: true, min: 0, forceNiceScale: true, labels: { formatter: compact } },
  tooltip: { y: { formatter: money } },
  legend: { position: 'top', horizontalAlign: 'right' },
}))

const PROJECT_COLORS: Record<string, string> = { planning: '#d97706', in_progress: '#2563eb', on_hold: '#64748b', completed: '#16a34a', cancelled: '#dc2626' }
const projectSlices = computed(() => (projects.value?.by_status ?? []).map(s => ({ ...s, color: PROJECT_COLORS[s.key] })))
const donutOptions = computed(() => ({
  chart: { type: 'donut', background: 'transparent', fontFamily: 'inherit', foreColor: foreColor.value },
  labels: projectSlices.value.map(s => s.label),
  colors: projectSlices.value.map(s => s.color),
  dataLabels: { enabled: false },
  legend: { show: false },
  stroke: { width: 0 },
  plotOptions: { pie: { expandOnClick: false, donut: { size: '74%', labels: { show: true, total: { show: true, showAlways: true, label: 'مشروع', formatter: () => num(projects.value?.total ?? 0) } } } } },
}))

const ACTIVITY: Record<string, { icon: string; color: string }> = {
  invoice: { icon: 'tabler-file-invoice', color: 'primary' },
  payment: { icon: 'tabler-cash', color: 'success' },
  project: { icon: 'tabler-building-community', color: 'info' },
  contract: { icon: 'tabler-file-certificate', color: 'secondary' },
  task: { icon: 'tabler-checklist', color: 'warning' },
}

// ——— تحديث تلقائي: بث Reverb، واستطلاع احتياطي كل 10 دقائق ———
let echo: ReturnType<typeof createProjectChatEcho> = null
let poll: ReturnType<typeof setInterval> | undefined
let tick: ReturnType<typeof setInterval> | undefined

async function refresh() {
  if (document.hidden || props.asOf)
    return
  try {
    const res = await fetch(safeRoute('dashboard.updates'), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
    if (!res.ok)
      return
    const data = await res.json()
    live.value = data.live ?? null
    if ((data.version ?? 0) !== (props.dashboardCacheVersion ?? 0))
      router.reload()
  }
  catch {
    // انقطاع مؤقت: المحاولة التالية تكفي
  }
}

onMounted(() => {
  echo = createProjectChatEcho()
  echo?.private(`dashboard.tenant.${props.dashboardBroadcastTenantKey ?? '0'}`).listen('.dashboard.stale', () => void refresh())
  void refresh()
  poll = setInterval(() => void refresh(), 600000)
  tick = setInterval(() => { now.value = Date.now() }, 1000)
  document.addEventListener('visibilitychange', refresh)
})
onUnmounted(() => {
  clearInterval(poll)
  clearInterval(tick)
  document.removeEventListener('visibilitychange', refresh)
  echo?.disconnect()
})
</script>

<template>
  <Head title="لوحة التحكم" />

  <div class="home-dash premium-page-container" dir="rtl">
    <AppPageHeader title="لوحة التحكم" icon="tabler-layout-dashboard">
      <template v-if="roleLabel" #title-append>
        <VChip size="small" color="white" variant="tonal">
          {{ roleLabel }}
        </VChip>
      </template>
      <template #meta>
        <p>{{ greeting }}</p>
      </template>
      <template #actions>
        <div class="home-dash__date">
          <VBtn icon="tabler-chevron-right" variant="text" color="white" rounded="lg" aria-label="اليوم السابق" :disabled="loadingDay" @click="showDay(shiftDay(selectedDay, -1))" />
          <VMenu v-model="dayMenu" :close-on-content-click="false" location="bottom center" offset="10">
            <template #activator="{ props: menuProps }">
              <VBtn v-bind="menuProps" variant="text" color="white" rounded="lg" prepend-icon="tabler-calendar-event" append-icon="tabler-chevron-down" :loading="loadingDay" :aria-label="`عرض لوحة التحكم في تاريخ آخر، المعروض ${longDay}`">
                {{ dayLabel }}
              </VBtn>
            </template>
            <VCard class="home-dash__picker">
              <div class="home-dash__quick" role="group" aria-label="اختيارات سريعة">
                <VBtn v-for="q in quickDays" :key="q.label" :variant="q.date === selectedDay ? 'flat' : 'text'" :color="q.date === selectedDay ? 'primary' : undefined" size="small" @click="pickDay(q.date)">
                  {{ q.label }}
                </VBtn>
              </div>
              <AppDateTimePicker :model-value="selectedDay" :config="{ inline: true, minDate: '2000-01-01', maxDate: maxDay }" @update:model-value="pickDay" />
            </VCard>
          </VMenu>
          <VBtn icon="tabler-chevron-left" variant="text" color="white" rounded="lg" aria-label="اليوم التالي" :disabled="loadingDay || !asOf" @click="showDay(shiftDay(selectedDay, 1))" />
        </div>
      </template>
    </AppPageHeader>

    <div v-if="asOf" class="home-dash__past mb-6" role="status">
      <VIcon icon="tabler-history" size="20" aria-hidden="true" />
      <span class="flex-grow-1">الوضع كما كان بنهاية <strong>{{ longDay }}</strong></span>
      <VBtn variant="tonal" size="small" prepend-icon="tabler-arrow-back-up" :loading="loadingDay" @click="showDay('')">
        رجوع لليوم
      </VBtn>
    </div>

    <div v-if="cards.length" class="home-dash__cards mb-6">
      <VCard v-for="c in cards" :key="c.label" border flat class="overflow-hidden">
        <component :is="c.href ? Link : 'div'" :href="c.href" class="home-dash__link pa-4">
          <div class="d-flex align-center gap-3">
            <VAvatar :color="ink(c.color)" variant="tonal" rounded="lg" size="44" aria-hidden="true">
              <VIcon :icon="c.icon" size="24" />
            </VAvatar>
            <span class="text-body-2 font-weight-medium text-medium-emphasis">{{ c.label }}</span>
          </div>
          <div class="home-dash__value my-2" :class="{ 'text-error': c.alert && c.color === 'error' }">
            {{ c.value }}
          </div>
          <div class="text-caption text-medium-emphasis">
            {{ c.hint }}
          </div>
        </component>
      </VCard>
    </div>

    <VRow class="home-dash__row">
      <VCol v-if="showWorkClock" cols="12">
        <VCard border flat>
          <VCardText class="d-flex align-center flex-wrap gap-4 pa-4">
            <VAvatar :color="attendance.hasOpenSessionToday ? 'success' : undefined" variant="tonal" rounded="lg" size="44" aria-hidden="true">
              <VIcon icon="tabler-clock-play" size="24" />
            </VAvatar>
            <div class="flex-grow-1">
              <h2 class="text-subtitle-1 font-weight-bold mb-0">
                {{ asOf ? 'وقت عملك في هذا اليوم' : 'وقت عملك اليوم' }}
              </h2>
              <span class="text-caption text-medium-emphasis">
                {{ asOf ? 'إجمالي الجلسات المسجلة' : attendance.hasOpenSessionToday ? 'جلسة مفتوحة الآن' : 'لا توجد جلسة مفتوحة' }}<template v-if="attendanceToday?.check_in"> · أول حضور {{ formatTime(attendanceToday.check_in) }}</template><template v-if="attendanceToday?.check_out"> · آخر انصراف {{ formatTime(attendanceToday.check_out) }}</template>
              </span>
            </div>
            <span class="home-dash__value" dir="ltr">{{ workClock }}</span>
            <Link v-if="links.attendance" :href="links.attendance" class="home-dash__more" aria-label="عرض سجل الحضور">
              سجل الحضور <VIcon icon="tabler-chevron-left" size="16" aria-hidden="true" />
            </Link>
          </VCardText>
        </VCard>
      </VCol>

      <VCol v-if="finance" cols="12" :lg="projects ? 8 : 12">
        <VCard border flat class="h-100">
          <VCardText class="pa-5">
            <h2 class="home-dash__title">
              <VIcon icon="tabler-chart-area-line" aria-hidden="true" /> الفواتير والتحصيلات، آخر 6 شهور
              <Link v-if="links.invoices" :href="links.invoices" class="home-dash__more" aria-label="عرض الكل: الفواتير والتحصيلات، آخر 6 شهور">
                عرض الكل <VIcon icon="tabler-chevron-left" size="16" aria-hidden="true" />
              </Link>
            </h2>
            <div dir="ltr">
              <VueApexCharts type="area" height="290" :options="trendOptions" :series="trendSeries" />
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol v-if="projects" cols="12" :md="finance ? 12 : 6" :lg="finance ? 4 : 6">
        <VCard border flat class="h-100">
          <VCardText class="pa-5">
            <h2 class="home-dash__title">
              <VIcon icon="tabler-chart-donut" aria-hidden="true" /> المشاريع حسب الحالة
              <Link v-if="links.projects" :href="links.projects" class="home-dash__more" aria-label="عرض الكل: المشاريع حسب الحالة">
                عرض الكل <VIcon icon="tabler-chevron-left" size="16" aria-hidden="true" />
              </Link>
            </h2>
            <template v-if="projectSlices.length">
              <VueApexCharts type="donut" height="200" :options="donutOptions" :series="projectSlices.map(s => s.count)" />
              <div v-for="s in projectSlices" :key="s.key" class="d-flex align-center gap-2 text-body-2 mt-2">
                <VIcon icon="tabler-point-filled" :color="s.color" aria-hidden="true" />
                <span class="flex-grow-1">{{ s.label }}</span>
                <strong>{{ num(s.count) }}</strong>
                <span class="text-medium-emphasis">({{ share(s.count, projects.total) }}%)</span>
              </div>
              <p v-if="projects.estimated" class="text-caption text-medium-emphasis mt-3 mb-0">
                حالة {{ num(projects.estimated) }} من المشاريع تقديرية من مواعيدها
              </p>
            </template>
            <DsEmptyState v-else compact title="لا توجد مشاريع بعد" icon="tabler-building-community" />
          </VCardText>
        </VCard>
      </VCol>

      <VCol v-if="clients" cols="12" :lg="projects ? 4 : 6">
        <VCard border flat class="h-100">
          <VCardText class="pa-5">
            <h2 class="home-dash__title">
              <VIcon icon="tabler-filter" aria-hidden="true" /> العملاء حسب المرحلة
              <Link v-if="links.clients" :href="links.clients" class="home-dash__more" aria-label="عرض الكل: العملاء حسب المرحلة">
                عرض الكل <VIcon icon="tabler-chevron-left" size="16" aria-hidden="true" />
              </Link>
            </h2>
            <template v-if="clients.total">
              <div v-for="s in clients.pipeline" :key="s.name" class="mb-4">
                <div class="d-flex justify-space-between text-body-2 mb-1">
                  <span class="font-weight-medium">{{ s.name }}</span>
                  <span><strong>{{ num(s.count) }}</strong> <span class="text-medium-emphasis">({{ share(s.count, clients.total) }}%)</span></span>
                </div>
                <VProgressLinear :model-value="share(s.count, clients.total)" :color="ink(s.color)" height="8" rounded aria-hidden="true" />
              </div>
            </template>
            <DsEmptyState v-else compact title="لا يوجد عملاء بعد" icon="tabler-users" />
          </VCardText>
        </VCard>
      </VCol>

      <VCol v-if="projects" cols="12" :lg="clients ? 8 : 12">
        <VCard border flat class="h-100">
          <VCardText class="pa-5">
            <h2 class="home-dash__title">
              <VIcon icon="tabler-building-community" aria-hidden="true" /> مشاريع قيد التنفيذ، الأقرب تسليمًا
              <Link v-if="links.activeProjects" :href="links.activeProjects" class="home-dash__more" aria-label="عرض الكل: مشاريع قيد التنفيذ، الأقرب تسليمًا">
                عرض الكل <VIcon icon="tabler-chevron-left" size="16" aria-hidden="true" />
              </Link>
            </h2>
            <VTable v-if="projects.rows.length" v-mobile-cards class="home-dash__table no-sticky-actions-col">
              <thead><tr><th>المشروع</th><th>العميل</th><th>المدير</th><th>التقدم</th><th>التسليم</th></tr></thead>
              <tbody>
                <tr v-for="p in projects.rows" :key="p.id">
                  <td class="font-weight-medium">
                    {{ p.name }}
                  </td>
                  <td>{{ p.client ?? '—' }}</td>
                  <td>{{ p.manager ?? '—' }}</td>
                  <td>
                    <div v-if="p.progress !== null" class="d-flex align-center gap-2 home-dash__progress">
                      <VProgressLinear :model-value="p.progress" height="6" rounded aria-hidden="true" />
                      <span class="text-caption">{{ p.progress }}%</span>
                    </div>
                    <template v-else>
                      —
                    </template>
                  </td>
                  <td>
                    <VChip size="small" :color="p.late ? 'error' : undefined" variant="tonal">
                      {{ day(p.end_date) }}
                    </VChip>
                  </td>
                </tr>
              </tbody>
            </VTable>
            <DsEmptyState v-else compact title="لا توجد مشاريع قيد التنفيذ" icon="tabler-building-community" />
          </VCardText>
        </VCard>
      </VCol>

      <VCol v-if="tasks" cols="12" lg="6">
        <VCard border flat class="h-100">
          <VCardText class="pa-5">
            <h2 class="home-dash__title">
              <VIcon icon="tabler-checklist" aria-hidden="true" /> مهام متأخرة وقريبة الاستحقاق
              <Link v-if="links.tasks" :href="links.tasks" class="home-dash__more" aria-label="عرض الكل: مهام متأخرة وقريبة الاستحقاق">
                عرض الكل <VIcon icon="tabler-chevron-left" size="16" aria-hidden="true" />
              </Link>
            </h2>
            <VTable v-if="tasks.rows.length" v-mobile-cards class="home-dash__table no-sticky-actions-col">
              <thead>
                <tr>
                  <th>المهمة</th><th>المسؤول</th><th v-if="!asOf">
                    الحالة
                  </th><th>الاستحقاق</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="t in tasks.rows" :key="t.id">
                  <td>
                    <div class="font-weight-medium">
                      {{ t.name }}
                    </div>
                    <div v-if="t.project" class="text-caption text-medium-emphasis">
                      {{ t.project }}
                    </div>
                  </td>
                  <td>{{ t.assignee ?? '—' }}</td>
                  <td v-if="!asOf">
                    {{ t.status }}
                  </td>
                  <td>
                    <VChip size="small" :color="t.overdue_days ? 'error' : 'warning'" variant="tonal">
                      {{ t.overdue_days ? `متأخرة ${num(t.overdue_days)} يوم` : day(t.due_date) }}
                    </VChip>
                  </td>
                </tr>
              </tbody>
            </VTable>
            <DsEmptyState v-else compact title="لا توجد مهام مفتوحة لها موعد" icon="tabler-checklist" />
          </VCardText>
        </VCard>
      </VCol>

      <template v-if="finance">
        <VCol cols="12" lg="6">
          <VCard border flat class="h-100">
            <VCardText class="pa-5">
              <h2 class="home-dash__title">
                <VIcon icon="tabler-file-invoice" aria-hidden="true" /> فواتير تنتظر التحصيل
                <Link v-if="links.invoices" :href="links.invoices" class="home-dash__more" aria-label="عرض الكل: فواتير تنتظر التحصيل">
                  عرض الكل <VIcon icon="tabler-chevron-left" size="16" aria-hidden="true" />
                </Link>
              </h2>
              <VTable v-if="finance.rows.length" v-mobile-cards class="home-dash__table no-sticky-actions-col">
                <thead><tr><th>الفاتورة</th><th>العميل</th><th>المتبقي</th><th>الاستحقاق</th></tr></thead>
                <tbody>
                  <tr v-for="i in finance.rows" :key="i.id">
                    <td class="font-weight-medium text-no-wrap">
                      {{ i.number }}
                    </td>
                    <td>{{ i.client ?? '—' }}</td>
                    <td class="text-no-wrap">
                      {{ money(i.remaining) }}
                    </td>
                    <td>
                      <VChip size="small" :color="i.late ? 'error' : undefined" variant="tonal">
                        {{ day(i.due_date) }}
                      </VChip>
                    </td>
                  </tr>
                </tbody>
              </VTable>
              <DsEmptyState v-else compact title="لا توجد مستحقات مفتوحة" icon="tabler-circle-check" />
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="12" lg="6">
          <VCard border flat class="h-100">
            <VCardText class="pa-5">
              <h2 class="home-dash__title">
                <VIcon icon="tabler-cash" aria-hidden="true" /> آخر التحصيلات
                <Link v-if="links.payments" :href="links.payments" class="home-dash__more" aria-label="عرض الكل: آخر التحصيلات">
                  عرض الكل <VIcon icon="tabler-chevron-left" size="16" aria-hidden="true" />
                </Link>
              </h2>
              <VTable v-if="finance.payments.length" v-mobile-cards class="home-dash__table no-sticky-actions-col">
                <thead><tr><th>العميل</th><th>المبلغ</th><th>الطريقة</th><th>التاريخ</th></tr></thead>
                <tbody>
                  <tr v-for="p in finance.payments" :key="p.id">
                    <td class="font-weight-medium">
                      {{ p.client ?? '—' }}
                    </td>
                    <td class="text-no-wrap">
                      {{ money(p.amount) }}
                    </td>
                    <td>{{ p.method }}</td>
                    <td class="text-no-wrap">
                      {{ day(p.date) }}
                    </td>
                  </tr>
                </tbody>
              </VTable>
              <DsEmptyState v-else compact title="لا توجد تحصيلات بعد" icon="tabler-cash" />
            </VCardText>
          </VCard>
        </VCol>
      </template>

      <VCol v-if="stock?.low_enabled" cols="12" lg="6">
        <VCard border flat class="h-100">
          <VCardText class="pa-5">
            <h2 class="home-dash__title">
              <VIcon icon="tabler-package" aria-hidden="true" /> أصناف منخفضة في المخزون
              <Link v-if="links.stock" :href="links.stock" class="home-dash__more" aria-label="عرض الكل: أصناف منخفضة في المخزون">
                عرض الكل <VIcon icon="tabler-chevron-left" size="16" aria-hidden="true" />
              </Link>
            </h2>
            <VTable v-if="stock.rows.length" v-mobile-cards class="home-dash__table no-sticky-actions-col">
              <thead><tr><th>الصنف</th><th>المخزن</th><th>المتاح</th></tr></thead>
              <tbody>
                <tr v-for="i in stock.rows" :key="i.id">
                  <td class="font-weight-medium">
                    {{ i.name }}
                  </td>
                  <td>{{ i.warehouse ?? '—' }}</td>
                  <td>
                    <VChip size="small" :color="i.free > 0 ? 'warning' : 'error'" variant="tonal">
                      {{ i.free > 0 ? `${num(i.free)} ${i.unit ?? ''}` : 'نفد' }}
                    </VChip>
                  </td>
                </tr>
              </tbody>
            </VTable>
            <DsEmptyState v-else compact title="كل الأصناف فوق حد التنبيه" icon="tabler-circle-check" />
          </VCardText>
        </VCard>
      </VCol>

      <VCol v-if="finance && activityTimeline?.length" cols="12" :lg="!!tasks === !!stock?.low_enabled ? 12 : 6">
        <VCard border flat class="h-100">
          <VCardText class="pa-5">
            <h2 class="home-dash__title">
              <VIcon icon="tabler-activity" aria-hidden="true" /> آخر النشاطات
            </h2>
            <div v-for="(a, i) in activityTimeline.slice(0, 6)" :key="i" class="d-flex align-center gap-3 py-2">
              <VAvatar :color="ink(ACTIVITY[a.type]?.color)" variant="tonal" size="36" aria-hidden="true">
                <VIcon :icon="ACTIVITY[a.type]?.icon ?? 'tabler-point'" size="18" />
              </VAvatar>
              <div class="flex-grow-1 home-dash__activity">
                <div class="text-body-2 font-weight-medium text-truncate">
                  {{ a.title }}
                </div>
                <div class="text-caption text-medium-emphasis text-truncate">
                  {{ a.description }}
                </div>
              </div>
              <span class="text-caption text-medium-emphasis text-no-wrap">{{ a.date }}</span>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <template v-if="modules.length">
      <h2 class="home-dash__title mt-6">
        باقي الأقسام
      </h2>
      <div class="home-dash__cards">
        <VCard v-for="m in modules" :key="m.key" border flat class="overflow-hidden">
          <component :is="moduleHref(m) ? Link : 'div'" :href="moduleHref(m)" class="home-dash__link pa-4">
            <div class="d-flex align-center gap-3 mb-3">
              <VAvatar :color="ink(m.color)" variant="tonal" rounded="lg" size="36" aria-hidden="true">
                <VIcon :icon="m.icon" size="20" />
              </VAvatar>
              <span class="font-weight-medium">{{ m.label_ar }}</span>
            </div>
            <div v-for="s in m.stats" :key="s.label" class="d-flex justify-space-between text-body-2 mt-1">
              <span class="text-medium-emphasis">{{ s.label }}</span>
              <strong>{{ typeof s.value === 'number' ? num(s.value) : s.value }}</strong>
            </div>
          </component>
        </VCard>
      </div>
    </template>
  </div>
</template>

<style scoped>
/* الحاوية العامة flex بارتفاع محدد، فتمدّ كروت h-100 لارتفاع الصف كله */
.home-dash { display: block; }
.home-dash .home-dash__row.v-row { margin-inline: -12px; max-width: none; }
.home-dash__cards { display: grid; gap: 16px; grid-template-columns: repeat(auto-fill, minmax(min(100%, 185px), 1fr)); }
.home-dash__link { display: block; block-size: 100%; color: inherit; text-decoration: none; }
a.home-dash__link:hover { background: rgba(var(--v-theme-on-surface), 0.04); }
.home-dash__more { display: inline-flex; align-items: center; gap: 4px; min-block-size: 32px; margin-inline-start: auto; color: inherit; font-size: 0.8125rem; font-weight: 500; opacity: 0.8; text-decoration: none; white-space: nowrap; }
.home-dash__more:hover { opacity: 1; text-decoration: underline; }
a.home-dash__link:focus-visible, .home-dash__more:focus-visible { outline: 2px solid currentColor; outline-offset: -2px; }
.home-dash__value { font-size: 1.625rem; font-weight: 700; line-height: 1.3; font-variant-numeric: tabular-nums; }
.home-dash__title { display: flex; align-items: center; gap: 8px; margin-block-end: 16px; font-size: 1.0625rem; font-weight: 700; }
.home-dash__date { display: inline-flex; align-items: center; border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 12px; background: rgba(255, 255, 255, 0.1); }
.home-dash__past { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 10px 16px; border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity)); border-radius: 12px; background: rgb(var(--v-theme-surface)); }
.home-dash__picker { display: flex; }
.home-dash__picker :deep(.flatpickr-calendar) { box-shadow: none; }
.home-dash__picker :deep(.v-input), .home-dash__picker :deep(.flatpickr-input) { display: none; }
.home-dash__picker :deep(.flatpickr-weekday) { font-size: 0.6875rem; }
.home-dash__quick { display: flex; flex-direction: column; gap: 4px; padding: 12px; border-inline-end: 1px solid rgba(var(--v-border-color), var(--v-border-opacity)); }
.home-dash__quick .v-btn { justify-content: flex-start; min-block-size: 36px; }
.home-dash__progress { min-inline-size: 110px; }
.home-dash__activity { min-inline-size: 0; }
.home-dash__table.v-table :deep(th) { font-weight: 700; white-space: nowrap; background: transparent !important; }
.home-dash__table :deep(th), .home-dash__table :deep(td) { text-align: start !important; }
@media (min-width: 600px) {
  .home-dash__table.v-table :deep(.v-table__wrapper > table) { inline-size: 100%; min-inline-size: 100%; }
  .home-dash__table.v-table :deep(th), .home-dash__table.v-table :deep(td) { padding-inline: 8px !important; }
}
@media (max-width: 599px) {
  .home-dash__picker { flex-direction: column; }
  .home-dash__quick { flex-flow: row wrap; border-inline-end: 0; border-block-end: 1px solid rgba(var(--v-border-color), var(--v-border-opacity)); }
  .home-dash .home-dash__cards > .v-card.v-card { margin-block-start: 0; }
  .home-dash__cards { gap: 12px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .home-dash__value { font-size: 1.25rem; }
}
</style>
