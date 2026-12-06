<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3'
import { computed, defineAsyncComponent, onMounted, onUnmounted, ref, watch } from 'vue'
import MoreBtn from '@core/components/MoreBtn.vue'
import { usePerformance } from '@/composables/usePerformance'
import { safeRoute } from '@/utils/route'
import { navigateExportUrl } from '@/utils/listExport'
import { useDashboardStore } from '@/stores/dashboardStore'
import { usePermission } from '@/composables/usePermission'
import { createProjectChatEcho } from '@/projectChatEcho'
import DashboardChartSkeleton from '@/components/dashboards/DashboardChartSkeleton.vue'
import DashboardChartError from '@/components/dashboards/DashboardChartError.vue'
import { formatTime } from '@/utils/date'
import { geoFailureMessage, getAccuratePosition } from '@/utils/geolocation'

const props = defineProps<{
  userRole?: string
  roleLabel?: string
  employeeStats?: {
    my_tasks_count: number
    my_tasks_completed: number
    my_tasks_pending: number
    attendance_today: string | null
    leaves_balance: number
    leaves_pending: number
  } | null
  clientInvoicesCount?: number | null
  canViewClients?: boolean
  canViewProjects?: boolean
  canViewTasks?: boolean
  canViewContracts?: boolean
  canViewFinance?: boolean
  clientsStats?: {
    total_clients: number
    active_clients: number
    inactive_clients: number
    prospect_clients: number
  }
  projectsStats?: {
    total_projects: number
    active_projects: number
    completed_projects: number
    on_hold_projects: number
  }
  tasksStats?: {
    total_tasks: number
    pending_tasks: number
    in_progress_tasks: number
    completed_tasks: number
  }
  contractsStats?: {
    total_contracts: number
    active_contracts: number
    expired_contracts: number
    total_revenue: number
  }
  totalRevenue?: number
  revenueChange?: number
  totalOrders?: number
  ordersChange?: number
  revenueGrowth?: number[]
  weeklyOrders?: Array<{ day: string; count: number }>
  weeklyTasksCompleted?: Array<{ day: string; count: number }>
  weeklyTasksCompletedChange?: number
  paymentsChartPeriodTotal?: number
  activityTimeline?: Array<any>
  activeProjects?: Array<any>
  recentTransactions?: Array<any>
  projectEarnings?: number
  projectEarningsChange?: number
  projectStatusData?: Array<any>
  // Percentage Changes for KPI Cards
  clientsChange?: number
  activeProjectsChange?: number
  pendingTasksChange?: number
  activeContractsChange?: number
  totalRevenueChange?: number
  completedTasksChange?: number
  // New props for specifically requested cards
  periodLabel?: string
  totalSales?: number
  salesTrend?: number[]
  revenueGrowthValue?: number
  revenueGrowthChange?: number
  salesTrendChange?: number
  /** للموظف: إظهار بطاقة تسجيل الحضور/الانصراف في أعلى الداشبورد */
  canRecordAttendance?: boolean
  /** أوقات أول حضور/آخر انصراف كسلاسل ISO8601 أو قديمة H:i — العرض بـ formatTime (12 ساعة) */
  attendanceToday?: { check_in: string | null; check_out: string | null; status: string } | null
  /** يوجد جلسة حضور مفتوحة (لم يُسجّل انصراف لها) — لاستخدام أكثر من جلسة في اليوم */
  hasOpenSessionToday?: boolean
  /** ثواني الجلسات المغلقة اليوم فقط؛ مع جلسة مفتوحة يُضاف الفرق حياً من openSessionStart */
  todayWorkSeconds?: number
  /** وقت بداية الجلسة المفتوحة (ISO) — إن وُجدت — لاحتساب الوقت الحي */
  openSessionStart?: string | null
  /** جلسات الحضور اليوم (متعددة) — من attendance_logs */
  todaySessions?: Array<{ check_in_at: string; check_out_at: string | null; duration_minutes: number; is_open: boolean }>
  /** صلاحية عرض ملخص الحضور (شركة) */
  canViewAttendanceSummary?: boolean
  /** ملخص الحضور اليوم على مستوى الشركة (مخزن مؤقت) */
  attendanceSummaryToday?: { date: string; present_count: number; incomplete_count: number; total_worked_minutes: number } | null
  /** مؤشرات تنفيذية: متأخرات، استحقاقات قريبة، معدلات إنجاز وتحصيل، نمو العملاء */
  executiveKpis?: {
    tasks?: { overdue: number; due_this_week: number; completion_rate: number | null } | null
    projects?: { nearing_deadline: number; past_deadline: number; avg_progress: number | null } | null
    finance?: { unpaid_count: number; unpaid_amount: number; collection_rate: number | null; revenue_this_month: number; revenue_prev_month: number } | null
    clients?: { new_this_month: number; new_prev_month: number } | null
  } | null
  /** الوحدات المفعلة حسب الصلاحيات (ديناميكي) */
  enabledModules?: Array<{
    key: string
    label_ar: string
    route: string | null
    icon: string
    color: string
    stats: Array<{ label: string; value: number | string; change?: number | null }>
  }>
  /** إصدار التخزين المؤقت — عند تغيّره نحدّث الصفحة */
  dashboardCacheVersion?: number
  /** مفتاح مستأجر لقناة Echo dashboard.tenant.{key} */
  dashboardBroadcastTenantKey?: string
  // Inertia shared data (لتجنب تحذير extraneous non-props)
  errors?: Record<string, string>
  auth?: { user?: unknown }
  notifications?: { notifications: unknown[]; unread_count: number }
  appName?: string
  csrf_token?: string
  flash?: { success?: string; error?: string; errors?: Record<string, string[]> }
}>()

const dashboardStore = useDashboardStore()

// Performance optimization
const { debounce } = usePerformance()

// Lazy load chart components: skeleton while loading, fallback on error (no crash)
const chartAsyncOpts = {
  loadingComponent: DashboardChartSkeleton,
  errorComponent: DashboardChartError,
  delay: 200,
}
const CrmOrderBarChart = defineAsyncComponent({
  loader: () => import('@views/dashboards/crm/CrmOrderBarChart.vue'),
  ...chartAsyncOpts,
})
const CrmRevenueGrowth = defineAsyncComponent({
  loader: () => import('@views/dashboards/crm/CrmRevenueGrowth.vue'),
  ...chartAsyncOpts,
})
const CrmWeeklyTasksChart = defineAsyncComponent({
  loader: () => import('@views/dashboards/crm/CrmWeeklyTasksChart.vue'),
  ...chartAsyncOpts,
})
const CrmProjectStatus = defineAsyncComponent({
  loader: () => import('@views/dashboards/crm/CrmProjectStatus.vue'),
  ...chartAsyncOpts,
})
const CrmActiveProject = defineAsyncComponent({
  loader: () => import('@views/dashboards/crm/CrmActiveProject.vue'),
  ...chartAsyncOpts,
})
const CrmRecentTransactions = defineAsyncComponent({
  loader: () => import('@views/dashboards/crm/CrmRecentTransactions.vue'),
  ...chartAsyncOpts,
})
const CrmActivityTimeline = defineAsyncComponent({
  loader: () => import('@views/dashboards/crm/CrmActivityTimeline.vue'),
  ...chartAsyncOpts,
})

const page = usePage()
const userName = computed(() => {
  const name = (page.props.auth as any)?.user?.name || 'عضو'
  return name.includes(' ') ? name.split(' ')[0] : name
})

const authUser = computed(() => (page.props.auth as any)?.user)
const { hasPermission } = usePermission()
/** يمر عبر permission store: السوبر أدمن يُعامل كامتلاك كل slug حتى لو مصفوفة الصلاحيات في الطلب ناقصة */
const canManageRoles = computed(() => hasPermission('settings.roles.view'))
const canManagePermissions = computed(() => hasPermission('settings.permissions.view'))

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-EG', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
  }).format(amount)
}

function formatNumber(num: number) {
  if (num >= 1000000)
    return `${(num / 1000000).toFixed(1)}M`
  if (num >= 1000)
    return `${(num / 1000).toFixed(1)}k`
  return num.toString()
}

function formatPercentage(value: number) {
  if (value === 0)
    return '0.0%'
  return `${(value > 0 ? '+' : '') + value.toFixed(1)}%`
}

type TrendDir = 'up' | 'down' | 'flat'

/** شريط زخرفي يعكس اتجاه التغيير — بدون خلط بيانات الفواتير/المدفوعات مع العملاء أو المهام */
function sparklineFromPercentChange(change: number | undefined | null, length = 12): number[] {
  const c = typeof change === 'number' && Number.isFinite(change) ? change : 0
  const mid = 48
  const spread = Math.min(38, Math.abs(c) * 1.15 + 6)
  return Array.from({ length }, (_, i) => {
    const p = length > 1 ? i / (length - 1) : 0
    const bias = c > 0 ? p : c < 0 ? (1 - p) : 0.5
    const wave = Math.sin((i / Math.max(1, length - 1)) * Math.PI) * 7
    return Math.round(Math.max(12, Math.min(88, mid + (bias - 0.5) * spread * 2 + wave)))
  })
}

function trendDirFromChange(change: number | undefined | null): TrendDir {
  const c = typeof change === 'number' && Number.isFinite(change) ? change : 0
  if (c > 0)
    return 'up'
  if (c < 0)
    return 'down'
  return 'flat'
}

// Welcome message
const greeting = computed(() => {
  const hour = new Date().getHours()
  if (hour < 12)
    return 'صباح الخير'
  return 'مساء الخير'
})

/** سطر الترحيب تحت عنوان لوحة التحكم (موحّد مع AppPageHeader) */
const crmDashboardSubtitle = computed(() => `${greeting.value}، ${userName.value}`)

// Top KPI Cards — تظهر فقط عند الصلاحية الصريحة (true)
const topKpiCards = computed(() => {
  const cards: Array<{ title: string; subtitle: string; value: string | number; badge: string; icon: string; color: string }> = []
  if (props.canViewClients === true) {
    cards.push({
      title: 'إجمالي العملاء',
      subtitle: `نشط ${props.clientsStats?.active_clients ?? 0}`,
      value: props.clientsStats?.total_clients ?? 0,
      badge: formatPercentage(props.clientsChange ?? 0),
      icon: 'tabler-users',
      color: 'primary',
    })
  }
  if (props.canViewProjects === true) {
    cards.push({
      title: 'الملفات النشطة',
      subtitle: `إجمالي ${props.projectsStats?.total_projects ?? 0}`,
      value: props.projectsStats?.active_projects ?? 0,
      badge: formatPercentage(props.activeProjectsChange ?? 0),
      icon: 'tabler-folder',
      color: 'success',
    })
  }
  if (props.canViewTasks === true) {
    cards.push({
      title: 'المهام المعلقة',
      subtitle: `إجمالي ${props.tasksStats?.total_tasks ?? 0}`,
      value: props.tasksStats?.pending_tasks ?? 0,
      badge: formatPercentage(props.pendingTasksChange ?? 0),
      icon: 'tabler-clock',
      color: 'warning',
    })
  }
  if (props.canViewContracts === true) {
    cards.push({
      title: 'العقود النشطة',
      subtitle: `إجمالي ${props.contractsStats?.total_contracts ?? 0}`,
      value: props.contractsStats?.active_contracts ?? 0,
      badge: formatPercentage(props.activeContractsChange ?? 0),
      icon: 'tabler-file-text',
      color: 'info',
    })
  }
  if (props.canViewContracts === true) {
    cards.push({
      title: 'إجمالي الإيرادات',
      subtitle: 'من العقود النشطة',
      value: formatCurrency(props.contractsStats?.total_revenue ?? 0),
      badge: formatPercentage(props.totalRevenueChange ?? 0),
      icon: 'tabler-currency-dollar',
      color: 'success',
    })
  }
  if (props.canViewTasks === true) {
    cards.push({
      title: 'المهام المكتملة',
      subtitle: `إجمالي ${props.tasksStats?.total_tasks ?? 0}`,
      value: props.tasksStats?.completed_tasks ?? 0,
      badge: formatPercentage(props.completedTasksChange ?? 0),
      icon: 'tabler-checklist',
      color: 'primary',
    })
  }
  return cards
})

// ——— المؤشرات التنفيذية: أرقام عملية تتطلب قراراً (متأخرات، استحقاقات، معدلات) ———
interface ExecutiveKpiCard {
  key: string
  title: string
  value: string
  caption: string
  icon: string
  color: string
  to: string | null
  progress: number | null
  critical: boolean
}

/** نسبة التغير شهر/شهر لعنوان فرعي مفهوم (بدل رقم خام) */
function monthOverMonthCaption(current: number, previous: number, unitLabel: string): string {
  if (previous <= 0)
    return current > 0 ? `أول ${unitLabel} مسجَّلة لهذا الشهر` : `لا ${unitLabel} مسجّلة بعد`
  const change = ((current - previous) / previous) * 100
  const dir = change >= 0 ? 'أعلى' : 'أقل'
  return `${dir} بنسبة ${Math.abs(change).toFixed(0)}% من الشهر الماضي`
}

const executiveKpiCards = computed<ExecutiveKpiCard[]>(() => {
  const k = props.executiveKpis
  if (!k)
    return []
  const cards: ExecutiveKpiCard[] = []

  if (k.tasks) {
    cards.push({
      key: 'overdue-tasks',
      title: 'مهام متأخرة',
      value: formatNumber(k.tasks.overdue),
      caption: k.tasks.overdue > 0 ? 'تجاوزت تاريخ الاستحقاق — تحتاج تدخلاً' : 'كل المهام ضمن مواعيدها',
      icon: k.tasks.overdue > 0 ? 'tabler-alert-octagon' : 'tabler-shield-check',
      color: k.tasks.overdue > 0 ? 'error' : 'success',
      to: '/work/tasks',
      progress: null,
      critical: k.tasks.overdue > 0,
    })
    cards.push({
      key: 'due-week',
      title: 'تستحق خلال 7 أيام',
      value: formatNumber(k.tasks.due_this_week),
      caption: 'مهام يقترب موعد تسليمها',
      icon: 'tabler-calendar-due',
      color: 'warning',
      to: '/work/tasks',
      progress: null,
      critical: false,
    })
    if (k.tasks.completion_rate !== null) {
      cards.push({
        key: 'completion-rate',
        title: 'معدل إنجاز المهام',
        value: `${k.tasks.completion_rate}%`,
        caption: 'المهام المكتملة من الإجمالي',
        icon: 'tabler-target-arrow',
        color: k.tasks.completion_rate >= 70 ? 'success' : k.tasks.completion_rate >= 40 ? 'warning' : 'error',
        to: '/work/tasks/kanban',
        progress: k.tasks.completion_rate,
        critical: false,
      })
    }
  }

  if (k.projects) {
    cards.push({
      key: 'nearing-deadline',
      title: 'ملفات تقترب من النهاية',
      value: formatNumber(k.projects.nearing_deadline),
      caption: k.projects.past_deadline > 0
        ? `+ ${formatNumber(k.projects.past_deadline)} ملف تجاوز موعده`
        : 'خلال الأيام السبعة القادمة',
      icon: 'tabler-hourglass-high',
      color: k.projects.past_deadline > 0 ? 'error' : 'info',
      to: safeRoute('work.projects.index'),
      progress: null,
      critical: k.projects.past_deadline > 0,
    })
    if (k.projects.avg_progress !== null) {
      cards.push({
        key: 'avg-progress',
        title: 'متوسط تقدم الملفات النشطة',
        value: `${k.projects.avg_progress}%`,
        caption: 'محسوب من تقدم كل ملف نشط',
        icon: 'tabler-chart-arcs',
        color: 'info',
        to: safeRoute('work.projects.index'),
        progress: k.projects.avg_progress,
        critical: false,
      })
    }
  }

  if (k.finance) {
    cards.push({
      key: 'unpaid-invoices',
      title: 'فواتير غير مسددة',
      value: formatNumber(k.finance.unpaid_count),
      caption: k.finance.unpaid_amount > 0 ? `بقيمة ${formatCurrency(k.finance.unpaid_amount)}` : 'لا مستحقات معلقة',
      icon: 'tabler-file-invoice',
      color: k.finance.unpaid_count > 0 ? 'warning' : 'success',
      to: '/finance/invoices',
      progress: null,
      critical: false,
    })
    if (k.finance.collection_rate !== null) {
      cards.push({
        key: 'collection-rate',
        title: 'معدل التحصيل',
        value: `${k.finance.collection_rate}%`,
        caption: 'المُحصَّل من إجمالي الفواتير الصادرة',
        icon: 'tabler-cash-register',
        color: k.finance.collection_rate >= 70 ? 'success' : k.finance.collection_rate >= 40 ? 'warning' : 'error',
        to: '/finance/invoices',
        progress: k.finance.collection_rate,
        critical: false,
      })
    }
    cards.push({
      key: 'month-revenue',
      title: 'تحصيلات هذا الشهر',
      value: formatCurrency(k.finance.revenue_this_month),
      caption: monthOverMonthCaption(k.finance.revenue_this_month, k.finance.revenue_prev_month, 'تحصيلات'),
      icon: 'tabler-trending-up',
      color: k.finance.revenue_this_month >= k.finance.revenue_prev_month ? 'success' : 'warning',
      to: '/finance/payments',
      progress: null,
      critical: false,
    })
  }

  if (k.clients) {
    cards.push({
      key: 'new-clients',
      title: 'عملاء جدد هذا الشهر',
      value: formatNumber(k.clients.new_this_month),
      caption: monthOverMonthCaption(k.clients.new_this_month, k.clients.new_prev_month, 'عملاء'),
      icon: 'tabler-user-plus',
      color: 'primary',
      to: '/clients',
      progress: null,
      critical: false,
    })
  }

  return cards
})

function openExecutiveKpi(card: ExecutiveKpiCard) {
  if (card.to)
    router.visit(card.to)
}

// Statistics Grid — شرائح تتبع المقياس نفسه (لا نعرض تذبذب الفواتير على بطاقة العملاء مثلاً)
const statistics = computed(() => {
  const revGrowth = props.revenueGrowth ?? [0, 0, 0, 0, 0, 0, 0]
  const maxRev = Math.max(...revGrowth, 1)
  const revSparkline = revGrowth.map(v => Math.round((v / maxRev) * 100))
  const items: Array<{ title: string; value: string | number; trend: string; trendDir: TrendDir; icon: string; color: string; sparkline: number[] }> = []
  if (props.canViewContracts === true) {
    const ch = props.totalRevenueChange ?? 0
    const spark = props.canViewFinance === true ? revSparkline : sparklineFromPercentChange(ch, revSparkline.length || 12)
    items.push({
      title: 'إجمالي الإيرادات',
      value: formatCurrency(props.contractsStats?.total_revenue ?? 0),
      trend: formatPercentage(ch),
      trendDir: trendDirFromChange(ch),
      icon: 'tabler-currency-dollar',
      color: 'primary',
      sparkline: spark,
    })
  }
  if (props.canViewProjects === true) {
    const ch = props.activeProjectsChange ?? 0
    items.push({
      title: 'الملفات النشطة',
      value: props.projectsStats?.active_projects ?? 0,
      trend: formatPercentage(ch),
      trendDir: trendDirFromChange(ch),
      icon: 'tabler-folder',
      color: 'success',
      sparkline: sparklineFromPercentChange(ch),
    })
  }
  if (props.canViewClients === true) {
    const ch = props.clientsChange ?? 0
    items.push({
      title: 'إجمالي العملاء',
      value: props.clientsStats?.total_clients ?? 0,
      trend: formatPercentage(ch),
      trendDir: trendDirFromChange(ch),
      icon: 'tabler-users',
      color: 'info',
      sparkline: sparklineFromPercentChange(ch),
    })
  }
  if (props.canViewTasks === true) {
    const ch = props.completedTasksChange ?? 0
    items.push({
      title: 'المهام المنجزة',
      value: props.tasksStats?.completed_tasks ?? 0,
      trend: formatPercentage(ch),
      trendDir: trendDirFromChange(ch),
      icon: 'tabler-checklist',
      color: 'warning',
      sparkline: sparklineFromPercentChange(ch),
    })
  }
  return items
})

// Second Row Data — فواتير / مجموع فواتير / مدفوعات مكتملة (من الباكند)
const ordersData = computed(() => {
  const counts = props.weeklyOrders?.map(d => d.count) ?? [0, 0, 0, 0, 0, 0, 0]
  const maxCount = Math.max(...counts, 1)
  return {
    title: 'الفواتير',
    subtitle: `عدد الفواتير · ${props.periodLabel ?? ''}`,
    value: props.totalOrders ?? 0,
    badge: formatPercentage(props.ordersChange ?? 0),
    bars: counts.map(c => Math.round((c / maxCount) * 100)),
  }
})

const salesData = computed(() => {
  const trend = props.salesTrend ?? [0, 0, 0, 0, 0, 0, 0, 0, 0, 0]
  const max = Math.max(...trend, 1)
  return {
    title: 'مجموع مبالغ الفواتير',
    subtitle: `إجمالي مبالغ الفواتير · ${props.periodLabel ?? ''}`,
    value: `ج.م ${formatNumber(props.totalSales ?? 0)}`,
    badge: formatPercentage(props.salesTrendChange ?? 0),
    sparkline: trend.map(v => Math.round((v / max) * 100)),
  }
})

const revenueGrowthData = computed(() => ({
  title: 'التحصيل (مدفوعات مكتملة)',
  subtitle: `حتى نهاية ${props.periodLabel ?? 'الفترة'}`,
  value: `ج.م ${formatNumber(props.revenueGrowthValue ?? 0)}`,
  badge: formatPercentage(props.revenueGrowthChange ?? 0),
}))

const quickActions = computed(() => {
  const actions: Array<{ title: string; icon: string; color: string; href: string }> = []
  if (props.canViewProjects === true)
    actions.push({ title: 'مشروع جديد', icon: 'tabler-plus', color: 'primary', href: '/work/projects/create' })

  if (props.canViewClients === true)
    actions.push({ title: 'إضافة عميل', icon: 'tabler-user-plus', color: 'info', href: '/clients/create' })

  if (props.canViewFinance === true)
    actions.push({ title: 'فاتورة', icon: 'tabler-file-invoice', color: 'success', href: '/finance/invoices/create' })

  return actions
})

const enabledModules = computed(() => props.enabledModules ?? [])

const activityMoreList = [
  { title: 'تحديث', value: 'refresh' },
  { title: 'عرض الكل', value: 'view_all' },
  { title: 'تصدير', value: 'download' },
]

// ——— تسجيل الحضور/الانصراف من الداشبورد (للموظف) ———
// getAccuratePosition تجمع عدة قراءات GPS وتختار الأدق — تُستدعى مباشرة من الضغط حتى تظهر نافذة إذن المتصفح

/**
 * بعد تشيك إن/تشيك أوت: نمسح الـ overlay القديم (حتى لا يحجب الـ props الجديدة)،
 * نعيد تحميل props الحضور، ثم نجلب overlay طازج (الكاش في السيرفر أُبطل لحظة التسجيل).
 */
function refreshAttendanceAfterAction() {
  liveOverlay.value = null
  router.reload({
    only: ['attendanceToday', 'hasOpenSessionToday', 'todayWorkSeconds', 'openSessionStart', 'todaySessions', 'attendanceSummaryToday', 'flash'],
    onFinish: () => { void fetchDashboardUpdates() },
  })
}

const attendanceSnackbar = ref(false)
const attendanceSnackbarMessage = ref('')
const attendanceSnackbarColor = ref<'success' | 'error' | 'warning'>('success')
const checkInLoading = ref(false)
const checkOutLoading = ref(false)

function showAttendanceSnackbar(message: string, color: 'success' | 'error' | 'warning' = 'success') {
  attendanceSnackbarMessage.value = message
  attendanceSnackbarColor.value = color
  attendanceSnackbar.value = true
}

function dashboardCheckIn() {
  if (checkInLoading.value)
    return
  checkInLoading.value = true
  getAccuratePosition()
    .then((loc) => {
      router.post('/hr/attendance/check-in', {
        location: loc.location,
        lat: loc.lat,
        lng: loc.lng,
        accuracy: loc.accuracy,
      }, {
        preserveScroll: true,
        onFinish: () => { checkInLoading.value = false },
        onSuccess: () => refreshAttendanceAfterAction(),
        onError: (errors) => {
          const flat = Object.values(errors).flat()
          const msg = (typeof flat[0] === 'string' ? flat[0] : null) ?? 'تعذّر تسجيل الحضور. تحقق من البيانات أو أعد المحاولة.'
          showAttendanceSnackbar(msg, 'error')
        },
      })
    })
    .catch((err) => {
      checkInLoading.value = false
      showAttendanceSnackbar(geoFailureMessage(err), 'error')
    })
}

function dashboardCheckOut() {
  if (checkOutLoading.value)
    return
  checkOutLoading.value = true
  getAccuratePosition()
    .then((loc) => {
      router.post('/hr/attendance/check-out', {
        location: loc.location,
        lat: loc.lat,
        lng: loc.lng,
        accuracy: loc.accuracy,
      }, {
        preserveScroll: true,
        onFinish: () => { checkOutLoading.value = false },
        onSuccess: () => refreshAttendanceAfterAction(),
        onError: (errors) => {
          const flat = Object.values(errors).flat()
          const msg = (typeof flat[0] === 'string' ? flat[0] : null) ?? 'تعذّر تسجيل الانصراف. تحقق من البيانات أو أعد المحاولة.'
          showAttendanceSnackbar(msg, 'error')
        },
      })
    })
    .catch((err) => {
      checkOutLoading.value = false
      showAttendanceSnackbar(geoFailureMessage(err), 'error')
    })
}

// ——— وقت العمل اليوم (ساعات : دقائق : ثوانٍ) — يُحدَّث حياً عند وجود جلسة مفتوحة
function secondsToHms(totalSeconds: number): { h: number; m: number; s: number } {
  if (!Number.isFinite(totalSeconds) || totalSeconds <= 0)
    return { h: 0, m: 0, s: 0 }

  const h = Math.floor(totalSeconds / 3600)
  const m = Math.floor((totalSeconds % 3600) / 60)
  const s = Math.floor(totalSeconds % 60)
  return { h, m, s }
}

function normalizeSeconds(value: unknown): number {
  const numeric = typeof value === 'number' ? value : Number(value)
  if (!Number.isFinite(numeric) || numeric <= 0)
    return 0
  return Math.floor(numeric)
}

/** تحليل وقت جلسة من ISO أو من سلسلة قديمة H:i (نفس يوم المتصفح) */
function parseSessionInstant(value: string | null | undefined): number {
  if (value == null || String(value).trim() === '')
    return Number.NaN
  const s = String(value).trim()
  const direct = new Date(s).getTime()
  if (!Number.isNaN(direct))
    return direct
  if (/^\d{1,2}:\d{2}(:\d{2})?$/.test(s)) {
    const day = new Date()
    const y = day.getFullYear()
    const m = String(day.getMonth() + 1).padStart(2, '0')
    const d = String(day.getDate()).padStart(2, '0')
    return new Date(`${y}-${m}-${d}T${s}`).getTime()
  }
  return Number.NaN
}

// Live overlay from polling (set by fetchDashboardUpdates); used so attendance updates without full reload
const liveOverlay = ref<{
  todayWorkSeconds?: number
  todaySessions?: Array<{ check_in_at: string; check_out_at: string | null; duration_minutes: number; is_open: boolean }>
  hasOpenSessionToday?: boolean
  openSessionStart?: string | null
  attendanceSummaryToday?: { date: string; present_count: number; incomplete_count: number; total_worked_minutes: number } | null
} | null>(null)

// Effective attendance source: live overlay from polling, else props
const effectiveTodayWorkSeconds = computed(() => liveOverlay.value?.todayWorkSeconds ?? props.todayWorkSeconds ?? 0)
const effectiveTodaySessions = computed(() => liveOverlay.value?.todaySessions ?? props.todaySessions ?? [])
const effectiveHasOpenSessionToday = computed(() => liveOverlay.value?.hasOpenSessionToday ?? props.hasOpenSessionToday ?? false)
const effectiveOpenSessionStart = computed(() => liveOverlay.value?.openSessionStart ?? props.openSessionStart ?? null)
const effectiveAttendanceSummaryToday = computed(() => liveOverlay.value?.attendanceSummaryToday ?? props.attendanceSummaryToday ?? null)

/** نبضة كل 1ث فقط في الواجهة — لا استعلامات؛ يحدّث computed الوقت من جلسات اليوم + Date.now للجلسة المفتوحة */
const attendanceClockTick = ref(0)
let attendanceClockInterval: ReturnType<typeof setInterval> | null = null

const showWorkDurationWidget = computed(() => {
  return !!(props.canRecordAttendance || effectiveHasOpenSessionToday.value || normalizeSeconds(effectiveTodayWorkSeconds.value) > 0)
})

function syncAttendanceClockTimer() {
  if (attendanceClockInterval) {
    clearInterval(attendanceClockInterval)
    attendanceClockInterval = null
  }
  if (typeof document !== 'undefined' && document.visibilityState === 'hidden')
    return
  if (!showWorkDurationWidget.value)
    return
  attendanceClockInterval = setInterval(() => {
    attendanceClockTick.value += 1
  }, 1000)
}

watch(showWorkDurationWidget, () => syncAttendanceClockTimer(), { immediate: true })

/**
 * إجمالي ثواني العمل اليوم من جلسات attendance_logs (check_in_at/check_out_at يفضّل أن تكون ISO).
 * للجلسة المفتوحة: نهاية = Date.now(). إن فشل حساب الجلسات: ثوانٍ المغلقة من السيرفر + الفرق من openSessionStart.
 */
const liveWorkedSecondsToday = computed(() => {
  void attendanceClockTick.value
  const sessions = effectiveTodaySessions.value
  let sec = 0
  if (Array.isArray(sessions) && sessions.length > 0) {
    for (const log of sessions) {
      const cin = log.check_in_at
      if (!cin)
        continue
      const start = parseSessionInstant(cin)
      if (Number.isNaN(start))
        continue
      const cout = log.check_out_at
      const end = cout ? parseSessionInstant(cout) : Date.now()
      if (Number.isNaN(end))
        continue
      sec += Math.max(0, (end - start) / 1000)
    }
  }
  if (sec > 0)
    return Math.floor(sec)
  const base = normalizeSeconds(effectiveTodayWorkSeconds.value)
  const openStart = effectiveOpenSessionStart.value
  if (effectiveHasOpenSessionToday.value && openStart) {
    const t = new Date(openStart).getTime()
    if (!Number.isNaN(t))
      return Math.floor(base + Math.max(0, (Date.now() - t) / 1000))
  }
  return base
})

const workDurationHms = computed(() => secondsToHms(liveWorkedSecondsToday.value))

/** زر واحد يتبدّل بين تشيك إن / تشيك اوت في نفس الموضع */
const dashboardPrimaryAttendanceLabel = computed(() => {
  if (effectiveHasOpenSessionToday.value)
    return 'تسجيل الانصراف'
  return props.attendanceToday?.check_in ? 'حضور جديد (جلسة إضافية)' : 'تسجيل الحضور'
})

/** تحديثات لوحة التحكم: بثّ عبر Reverb + استطلاع احتياطي بطيء (10 د) فقط */
const DASHBOARD_FALLBACK_POLL_MS = 600000
let dashboardEcho: ReturnType<typeof createProjectChatEcho> = null
let dashboardFallbackTimer: ReturnType<typeof setInterval> | null = null
let dashboardVisibilityCleanup: (() => void) | null = null
let dashboardUpdatesInFlight = false

function stopDashboardFallbackPolling() {
  if (dashboardFallbackTimer) {
    clearInterval(dashboardFallbackTimer)
    dashboardFallbackTimer = null
  }
}

function startDashboardFallbackPolling() {
  stopDashboardFallbackPolling()
  if (typeof document !== 'undefined' && document.visibilityState === 'hidden')
    return
  dashboardFallbackTimer = setInterval(() => void fetchDashboardUpdates(), DASHBOARD_FALLBACK_POLL_MS)
}

async function fetchDashboardUpdates() {
  if (typeof document !== 'undefined' && document.visibilityState === 'hidden')
    return
  if (dashboardUpdatesInFlight)
    return
  dashboardUpdatesInFlight = true
  try {
    const res = await fetch(safeRoute('dashboard.updates'), {
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    })
    if (!res.ok)
      return
    const data = await res.json()
    if (data.live)
      liveOverlay.value = data.live
    const serverVersion = data.version ?? 0
    const currentVersion = props.dashboardCacheVersion ?? 0
    if (serverVersion !== currentVersion)
      router.reload({ only: ['enabledModules', 'clientsStats', 'projectsStats', 'tasksStats', 'contractsStats', 'activeProjects', 'weeklyOrders', 'weeklyTasksCompleted', 'weeklyTasksCompletedChange', 'revenueGrowth', 'paymentsChartPeriodTotal', 'recentTransactions', 'activityTimeline', 'totalRevenue', 'totalOrders', 'periodLabel', 'totalSales', 'salesTrend', 'revenueGrowthValue', 'revenueGrowthChange', 'projectEarnings', 'projectStatusData', 'clientsChange', 'activeProjectsChange', 'pendingTasksChange', 'activeContractsChange', 'totalRevenueChange', 'completedTasksChange', 'attendanceSummaryToday', 'dashboardCacheVersion'] })
  }
  catch {
    // ignore
  }
  finally {
    dashboardUpdatesInFlight = false
  }
}

onMounted(() => {
  const tenantKey = props.dashboardBroadcastTenantKey ?? '0'
  dashboardEcho = createProjectChatEcho()
  if (dashboardEcho) {
    dashboardEcho.private(`dashboard.tenant.${tenantKey}`).listen('.dashboard.stale', () => {
      void fetchDashboardUpdates()
    })
  }
  void fetchDashboardUpdates()
  if (typeof document !== 'undefined' && document.visibilityState !== 'hidden')
    startDashboardFallbackPolling()

  const onVis = () => {
    if (document.visibilityState === 'visible') {
      void fetchDashboardUpdates()
      startDashboardFallbackPolling()
    }
    else {
      stopDashboardFallbackPolling()
    }
    syncAttendanceClockTimer()
  }
  if (typeof document !== 'undefined') {
    document.addEventListener('visibilitychange', onVis)
    dashboardVisibilityCleanup = () => document.removeEventListener('visibilitychange', onVis)
  }
})

onUnmounted(() => {
  if (attendanceClockInterval) {
    clearInterval(attendanceClockInterval)
    attendanceClockInterval = null
  }
  dashboardVisibilityCleanup?.()
  dashboardVisibilityCleanup = null
  stopDashboardFallbackPolling()
  if (dashboardEcho) {
    const tenantKey = props.dashboardBroadcastTenantKey ?? '0'
    try {
      dashboardEcho.leave(`dashboard.tenant.${tenantKey}`)
      dashboardEcho.disconnect()
    }
    catch {
      /* ignore */
    }
    dashboardEcho = null
  }
})

function handleActivityMenuSelect(action: string) {
  if (action === 'refresh') {
    const start = typeof dashboardStore.startDate === 'string' ? dashboardStore.startDate : ''
    const end = typeof dashboardStore.endDate === 'string' ? dashboardStore.endDate : ''
    router.visit(safeRoute('dashboard'), {
      data: start && end ? { start, end } : undefined,
      preserveScroll: true,
      preserveState: true,
      only: ['activityTimeline'],
    })
  }
  if (action === 'view_all')
    router.visit('/finance/invoices')

  if (action === 'download')
    navigateExportUrl(safeRoute('finance.reports.export', { reportType: 'cash-flow' }))
}

// Watch for changes in the global dashboard store to fetch new data
watch(() => [dashboardStore.startDate, dashboardStore.endDate], ([start, end]) => {
  const s = typeof start === 'string' ? start.trim() : ''
  const e = typeof end === 'string' ? end.trim() : ''
  if (s && e) {
    router.visit(window.location.pathname, {
      data: { start: s, end: e },
      preserveState: true,
      preserveScroll: true,
      only: [
        'canViewClients', 'canViewProjects', 'canViewTasks', 'canViewContracts', 'canViewFinance',
        'clientsStats', 'projectsStats', 'tasksStats', 'contractsStats',
        'totalRevenue', 'revenueChange', 'totalOrders', 'ordersChange',
        'revenueGrowth', 'paymentsChartPeriodTotal', 'weeklyOrders', 'weeklyTasksCompleted', 'weeklyTasksCompletedChange', 'activityTimeline', 'activeProjects',
        'recentTransactions', 'projectEarnings', 'projectEarningsChange',
        'projectStatusData', 'periodLabel', 'totalSales', 'salesTrend',
        'revenueGrowthValue', 'revenueGrowthChange',
        'enabledModules',
      ],
    })
  }
}, { immediate: true })
</script>

<template>
  <Head title="لوحة التحكم" />

  <div class="enterprise-dashboard">
    <div class="enterprise-dashboard__shell">
    <AppPageHeader
      variant="gradient"
      class="mb-5 mb-sm-7 crm-page-hero crm-dashboard-hero"
      title="لوحة التحكم"
      :subtitle="crmDashboardSubtitle"
      icon="tabler-layout-dashboard"
    >
      <template #title-append>
        <VChip
          v-if="roleLabel"
          size="x-small"
          variant="flat"
          class="crm-hero-role-chip"
        >
          {{ roleLabel }}
        </VChip>
      </template>
      <template #actions>
        <div class="d-flex flex-wrap align-center justify-md-end gap-2 crm-hero-quick-actions">
          <VBtn
            v-for="action in quickActions"
            :key="action.title"
            variant="flat"
            size="small"
            class="crm-hero-quick-btn"
            @click="router.visit(action.href)"
          >
            <VIcon :icon="action.icon" start size="18" />
            {{ action.title }}
          </VBtn>
        </div>
      </template>
    </AppPageHeader>

    <!-- ملخص الموظف: مهامي، إجازاتي، حضور اليوم (للموظف/الموظف الإداري) -->
    <VCard
      v-if="employeeStats && (userRole === 'employee' || userRole === 'staff')"
      class="mb-4 mb-sm-6 employee-summary-card"
      variant="outlined"
      elevation="0"
    >
      <VCardText class="pa-4">
        <h3 class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center gap-2">
          <VIcon icon="tabler-user-circle" size="22" />
          ملخص أدوارك
        </h3>
        <VRow dense>
          <VCol cols="6" sm="4" md="2">
            <div class="summary-mini-card">
              <span class="summary-value">{{ employeeStats.my_tasks_count }}</span>
              <span class="summary-label">إجمالي مهامي</span>
            </div>
          </VCol>
          <VCol cols="6" sm="4" md="2">
            <div class="summary-mini-card success">
              <span class="summary-value">{{ employeeStats.my_tasks_completed }}</span>
              <span class="summary-label">مكتملة</span>
            </div>
          </VCol>
          <VCol cols="6" sm="4" md="2">
            <div class="summary-mini-card warning">
              <span class="summary-value">{{ employeeStats.my_tasks_pending }}</span>
              <span class="summary-label">قيد التنفيذ</span>
            </div>
          </VCol>
          <VCol cols="6" sm="4" md="2">
            <div class="summary-mini-card info">
              <span class="summary-value">{{ employeeStats.leaves_balance }}</span>
              <span class="summary-label">رصيد إجازات (يوم)</span>
            </div>
          </VCol>
          <VCol cols="6" sm="4" md="2">
            <div class="summary-mini-card">
              <span class="summary-value">{{ employeeStats.leaves_pending }}</span>
              <span class="summary-label">طلبات إجازة معلقة</span>
            </div>
          </VCol>
          <VCol v-if="employeeStats.attendance_today" cols="12" sm="4" md="2">
            <div class="summary-mini-card primary">
              <span class="summary-value text-caption">{{ employeeStats.attendance_today }}</span>
              <span class="summary-label">حضور اليوم</span>
            </div>
          </VCol>
        </VRow>
        <div class="d-flex flex-wrap gap-2 mt-3">
          <VBtn variant="tonal" size="small" color="primary" @click="router.visit('/work/tasks')">
            <VIcon icon="tabler-list" start size="18" />
            مهامي
          </VBtn>
          <VBtn variant="tonal" size="small" color="info" @click="router.visit('/hr/leaves')">
            <VIcon icon="tabler-calendar" start size="18" />
            إجازاتي
          </VBtn>
        </div>
      </VCardText>
    </VCard>

    <!-- ملخص العميل: فواتيري وملفاتي (للعميل فقط) -->
    <VCard
      v-if="userRole === 'client' && (clientInvoicesCount != null || props.canViewProjects === true)"
      class="mb-4 mb-sm-6 client-summary-card"
      variant="outlined"
      elevation="0"
    >
      <VCardText class="pa-4">
        <h3 class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center gap-2">
          <VIcon icon="tabler-briefcase" size="22" />
          ملخص حسابك
        </h3>
        <VRow dense>
          <VCol v-if="clientInvoicesCount != null" cols="6" sm="4">
            <div class="summary-mini-card info">
              <span class="summary-value">{{ clientInvoicesCount }}</span>
              <span class="summary-label">إجمالي الفواتير</span>
            </div>
          </VCol>
          <VCol cols="6" sm="4">
            <VBtn variant="tonal" size="small" color="primary" block @click="router.visit('/finance/invoices')">
              فواتيري
            </VBtn>
          </VCol>
          <VCol cols="6" sm="4">
            <VBtn variant="tonal" size="small" color="success" block @click="router.visit('/work/projects')">
              ملفاتي
            </VBtn>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <!-- نظرة عامة على المنظومة (مدير عام / مدير النظام فقط) -->
    <VCard
      v-if="(props.userRole === 'superadmin' || props.userRole === 'admin') && (props.canViewClients === true || props.canViewProjects === true || props.canViewContracts === true || props.canViewTasks === true)"
      class="mb-4 mb-sm-6 admin-overview-card"
      variant="outlined"
      elevation="0"
    >
      <VCardText class="pa-4">
        <h3 class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center gap-2">
          <VIcon icon="tabler-chart-dots" size="22" />
          نظرة عامة على المنظومة
        </h3>
        <VRow dense>
          <VCol v-if="props.canViewClients === true" cols="6" sm="3">
            <div class="summary-mini-card info">
              <span class="summary-value">{{ props.clientsStats?.total_clients ?? 0 }}</span>
              <span class="summary-label">إجمالي العملاء</span>
            </div>
          </VCol>
          <VCol v-if="props.canViewProjects === true" cols="6" sm="3">
            <div class="summary-mini-card success">
              <span class="summary-value">{{ props.projectsStats?.active_projects ?? 0 }}</span>
              <span class="summary-label">ملفات نشطة</span>
            </div>
          </VCol>
          <VCol v-if="props.canViewContracts === true" cols="6" sm="3">
            <div class="summary-mini-card primary">
              <span class="summary-value">{{ props.contractsStats?.active_contracts ?? 0 }}</span>
              <span class="summary-label">عقود نشطة</span>
            </div>
          </VCol>
          <VCol v-if="props.canViewTasks === true" cols="6" sm="3">
            <div class="summary-mini-card warning">
              <span class="summary-value">{{ props.tasksStats?.total_tasks ?? 0 }}</span>
              <span class="summary-label">إجمالي المهام</span>
            </div>
          </VCol>
        </VRow>
        <div class="d-flex flex-wrap gap-2 mt-3">
          <VBtn v-if="props.canViewClients === true" variant="tonal" size="small" color="info" @click="router.visit('/clients')">
            <VIcon icon="tabler-users" start size="18" />
            العملاء
          </VBtn>
          <VBtn v-if="props.canViewProjects === true" variant="tonal" size="small" color="success" @click="router.visit(safeRoute('work.projects.index'))">
            <VIcon icon="tabler-folder" start size="18" />
            الملفات
          </VBtn>
          <VBtn v-if="props.canViewFinance === true" variant="tonal" size="small" color="primary" @click="router.visit('/finance/invoices')">
            <VIcon icon="tabler-file-invoice" start size="18" />
            الفواتير
          </VBtn>
          <VBtn variant="tonal" size="small" @click="router.visit('/reports')">
            <VIcon icon="tabler-report" start size="18" />
            التقارير
          </VBtn>
        </div>
      </VCardText>
    </VCard>

    <!-- وصول الشريك (روابط سريعة) -->
    <VCard
      v-if="props.userRole === 'partner'"
      class="mb-4 mb-sm-6 partner-quick-card"
      variant="outlined"
      elevation="0"
    >
      <VCardText class="pa-4">
        <h3 class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center gap-2">
          <VIcon icon="tabler-briefcase" size="22" />
          وصول الشريك
        </h3>
        <div class="d-flex flex-wrap gap-2">
          <VBtn v-if="props.canViewProjects === true" variant="tonal" size="small" color="primary" @click="router.visit(safeRoute('work.projects.index'))">
            <VIcon icon="tabler-folder" start size="18" />
            الملفات
          </VBtn>
          <VBtn v-if="props.canViewContracts === true" variant="tonal" size="small" color="info" @click="router.visit(safeRoute('work.contracts.index'))">
            <VIcon icon="tabler-file-text" start size="18" />
            العقود
          </VBtn>
          <VBtn variant="tonal" size="small" @click="router.visit('/reports')">
            <VIcon icon="tabler-report" start size="18" />
            التقارير
          </VBtn>
        </div>
      </VCardText>
    </VCard>

    <!-- تسجيل الحضور والانصراف — أول عنصر للموظف لسهولة الوصول يومياً -->
    <VCard
      v-if="props.canRecordAttendance"
      class="mb-4 mb-sm-6 attendance-dashboard-card"
      variant="tonal"
      color="primary"
      elevation="0"
      role="region"
      aria-labelledby="attendance-dash-heading"
    >
      <VCardText class="pa-4 pa-sm-6">
        <div class="attendance-dash__top">
          <div class="attendance-dash__intro">
            <VAvatar color="primary" variant="tonal" size="52" class="attendance-dash__avatar">
              <VIcon icon="tabler-fingerprint" size="28" aria-hidden="true" />
            </VAvatar>
            <div class="attendance-dash__titles">
              <h3 id="attendance-dash-heading" class="text-h6 font-weight-bold mb-0">
                الحضور والانصراف اليوم
              </h3>
              <p class="text-body-2 text-medium-emphasis mb-0 mt-2 attendance-dash__date">
                {{ new Date().toLocaleDateString('ar-EG', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }) }}
              </p>
              <p class="text-caption text-medium-emphasis mt-2 mb-0 attendance-dash__hint">
                يمكنك تسجيل أكثر من جلسة حضور وانصراف في اليوم
              </p>
            </div>
          </div>

          <div class="attendance-dash__cta">
            <div
              v-if="props.attendanceToday?.check_in || props.attendanceToday?.check_out"
              class="attendance-dash__meta-chips"
            >
              <VChip
                v-if="props.attendanceToday?.check_in"
                color="success"
                variant="tonal"
                size="small"
                class="attendance-dash__chip"
              >
                <VIcon icon="tabler-login-2" start size="16" aria-hidden="true" />
                <span class="text-body-2">أول حضور: {{ formatTime(props.attendanceToday.check_in) }}</span>
              </VChip>
              <VChip
                v-if="props.attendanceToday?.check_out"
                color="info"
                variant="tonal"
                size="small"
                class="attendance-dash__chip"
              >
                <VIcon icon="tabler-logout-2" start size="16" aria-hidden="true" />
                <span class="text-body-2">آخر انصراف: {{ formatTime(props.attendanceToday.check_out) }}</span>
              </VChip>
            </div>
            <VBtn
              class="dashboard-attendance-flip-btn dashboard-attendance-flip-btn--wide"
              block
              size="large"
              rounded="lg"
              :color="effectiveHasOpenSessionToday ? 'warning' : 'success'"
              variant="flat"
              :loading="effectiveHasOpenSessionToday ? checkOutLoading : checkInLoading"
              :disabled="effectiveHasOpenSessionToday ? checkInLoading : checkOutLoading"
              :aria-label="dashboardPrimaryAttendanceLabel"
              @click="effectiveHasOpenSessionToday ? dashboardCheckOut() : dashboardCheckIn()"
            >
              <VIcon
                :icon="effectiveHasOpenSessionToday ? 'tabler-logout-2' : 'tabler-login-2'"
                start
                size="22"
                class="dashboard-attendance-flip-btn__icon"
                aria-hidden="true"
              />
              <span class="dashboard-attendance-flip-btn__label">{{ dashboardPrimaryAttendanceLabel }}</span>
            </VBtn>
          </div>
        </div>

        <div
          v-if="(effectiveTodaySessions?.length ?? 0) > 0"
          class="attendance-dash__sessions"
        >
          <h4 class="text-subtitle-2 font-weight-bold mb-3 d-flex align-center gap-2">
            <VIcon icon="tabler-history" size="20" aria-hidden="true" />
            جلسات اليوم
          </h4>
          <ul class="attendance-dash__session-list pa-0 ma-0" role="list">
            <li
              v-for="(session, idx) in effectiveTodaySessions"
              :key="idx"
              class="attendance-dash__session-item"
              :class="{ 'attendance-dash__session-item--open': session.is_open }"
            >
              <VIcon
                :icon="session.is_open ? 'tabler-clock-play' : 'tabler-clock-check'"
                size="20"
                class="flex-shrink-0"
                :color="session.is_open ? 'warning' : 'success'"
                aria-hidden="true"
              />
              <div class="attendance-dash__session-body">
                <span class="attendance-dash__session-label text-caption text-medium-emphasis">جلسة {{ idx + 1 }}</span>
                <span class="text-body-2 font-weight-medium">{{ formatTime(session.check_in_at) }} – {{ session.is_open ? 'جاري…' : (session.check_out_at ? formatTime(session.check_out_at) : '–') }}</span>
              </div>
              <VChip
                v-if="!session.is_open && session.duration_minutes > 0"
                size="small"
                variant="tonal"
                color="primary"
                class="flex-shrink-0"
              >
                {{ Math.floor(session.duration_minutes / 60) }}:{{ String(session.duration_minutes % 60).padStart(2, '0') }}
              </VChip>
            </li>
          </ul>
        </div>

        <div class="attendance-dash__footer">
          <VBtn
            variant="text"
            size="small"
            color="primary"
            class="attendance-dash__link"
            @click="router.visit('/hr/attendance')"
          >
            عرض سجلات الحضور
            <VIcon icon="tabler-arrow-left" end size="18" aria-hidden="true" />
          </VBtn>
        </div>
      </VCardText>
    </VCard>

    <!-- ملخص الحضور اليوم (مستوى الشركة) — للمستخدمين بصلاحية hr.attendance.view -->
    <VCard
      v-if="props.canViewAttendanceSummary && effectiveAttendanceSummaryToday"
      class="mb-4 mb-sm-6 attendance-summary-card"
      variant="outlined"
      elevation="0"
    >
      <VCardText class="pa-4">
        <h3 class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center gap-2">
          <VIcon icon="tabler-users-group" size="22" />
          الحضور والانصراف اليوم — ملخص المنظومة
        </h3>
        <p class="text-body-2 text-medium-emphasis mb-3">
          {{ new Date(effectiveAttendanceSummaryToday.date).toLocaleDateString('ar-EG', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }) }}
        </p>
        <VRow dense>
          <VCol cols="6" sm="3">
            <div class="summary-mini-card success">
              <span class="summary-value">{{ effectiveAttendanceSummaryToday.present_count }}</span>
              <span class="summary-label">حاضرون</span>
            </div>
          </VCol>
          <VCol cols="6" sm="3">
            <div class="summary-mini-card warning">
              <span class="summary-value">{{ effectiveAttendanceSummaryToday.incomplete_count }}</span>
              <span class="summary-label">جلسة مفتوحة</span>
            </div>
          </VCol>
          <VCol cols="6" sm="3">
            <div class="summary-mini-card info">
              <span class="summary-value">{{ Math.floor(effectiveAttendanceSummaryToday.total_worked_minutes / 60) }}:{{ String(effectiveAttendanceSummaryToday.total_worked_minutes % 60).padStart(2, '0') }}</span>
              <span class="summary-label">إجمالي وقت العمل</span>
            </div>
          </VCol>
          <VCol cols="12" sm="3">
            <VBtn variant="tonal" color="primary" size="small" block @click="router.visit('/hr/attendance')">
              <VIcon icon="tabler-list" start size="18" />
              سجلات الحضور
            </VBtn>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <!-- وقت عملك اليوم — ساعات : دقائق : ثوانٍ (للأدمن والموظف، يتحدث حياً عند وجود جلسة مفتوحة) -->
    <VCard
      v-if="showWorkDurationWidget"
      class="mb-4 mb-sm-6 work-duration-widget"
      variant="tonal"
      color="success"
      elevation="0"
      role="region"
      aria-labelledby="work-duration-heading"
    >
      <VCardText class="pa-4 pa-sm-6">
        <div class="work-duration-widget__grid">
          <div class="work-duration-widget__intro">
            <VAvatar color="success" variant="tonal" size="52" class="work-duration-widget__avatar">
              <VIcon icon="tabler-clock-play" size="28" aria-hidden="true" />
            </VAvatar>
            <div>
              <h3 id="work-duration-heading" class="text-h6 font-weight-bold mb-0">
                وقت عملك اليوم
              </h3>
              <p class="text-body-2 text-medium-emphasis mb-0 mt-2 work-duration-widget__desc">
                يُحدَّث العدّ كل ثانية أثناء وجود جلسة مفتوحة — دون طلبات إضافية للخادم.
              </p>
            </div>
          </div>

          <div
            class="work-duration-widget__clock"
            aria-live="polite"
            aria-atomic="true"
          >
            <div class="work-duration-widget__clock-inner">
              <div class="d-flex align-center justify-center justify-sm-end gap-1 gap-sm-2 flex-nowrap">
                <div class="duration-block">
                  <span :key="`h-${attendanceClockTick}`" class="duration-num">{{ String(workDurationHms.h).padStart(2, '0') }}</span>
                  <span class="duration-label">ساعة</span>
                </div>
                <span class="duration-sep" aria-hidden="true">:</span>
                <div class="duration-block">
                  <span :key="`m-${attendanceClockTick}`" class="duration-num">{{ String(workDurationHms.m).padStart(2, '0') }}</span>
                  <span class="duration-label">دقيقة</span>
                </div>
                <span class="duration-sep" aria-hidden="true">:</span>
                <div class="duration-block">
                  <span :key="`s-${attendanceClockTick}`" class="duration-num">{{ String(workDurationHms.s).padStart(2, '0') }}</span>
                  <span class="duration-label">ثانية</span>
                </div>
              </div>
              <p
                v-if="effectiveHasOpenSessionToday"
                class="text-caption work-duration-widget__live mt-3 mb-0 d-flex align-center justify-center justify-sm-end gap-2"
              >
                <span class="pulse-dot-sm" aria-hidden="true" />
                <span>جلسة مفتوحة — العدّ مستمر</span>
              </p>
            </div>
          </div>
        </div>
      </VCardText>
    </VCard>

    <!-- الوحدات المتاحة حسب الصلاحيات (ديناميكي — بدون بيانات ثابتة) -->
    <VCard v-if="(enabledModules?.length ?? 0) > 0" class="mb-4 mb-sm-6 enabled-modules-card" variant="outlined" elevation="0">
      <VCardText class="pa-4">
        <h3 class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center gap-2">
          <VIcon icon="tabler-apps" size="22" />
          الوحدات المتاحة لك
        </h3>
        <VRow dense>
          <VCol
            v-for="mod in enabledModules"
            :key="mod.key"
            cols="6"
            sm="4"
            md="3"
            lg="2"
          >
            <VCard
              class="module-card h-100"
              variant="tonal"
              :color="mod.color"
              elevation="0"
              hover
              @click="mod.route ? router.visit(safeRoute(mod.route)) : null"
            >
              <VCardText class="pa-3 text-center">
                <VIcon :icon="mod.icon" size="28" :color="mod.color" class="mb-2" />
                <div class="text-subtitle-2 font-weight-bold mb-1">
                  {{ mod.label_ar }}
                </div>
                <div v-if="mod.stats?.length" class="module-stats text-caption text-medium-emphasis">
                  <template v-for="(stat, i) in mod.stats.slice(0, 2)" :key="i">
                    <span>{{ stat.label }}: {{ typeof stat.value === 'number' && stat.value >= 1000 ? formatNumber(stat.value) : stat.value }}</span>
                    <span v-if="i < mod.stats.length - 1 && mod.stats.length > 1"> · </span>
                  </template>
                </div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <!-- وصول سريع: الأدوار والصلاحيات (للأدمن فقط) -->
    <VCard v-if="canManageRoles" variant="tonal" color="primary" class="mb-4 mb-sm-6" elevation="0">
      <VCardText class="pa-4">
        <div class="d-flex flex-wrap align-center gap-3">
          <VIcon icon="tabler-shield-lock" size="28" class="opacity-80" />
          <div class="flex-grow-1">
            <h3 class="text-h6 font-weight-bold mb-1">
              إدارة الأدوار والصلاحيات
            </h3>
            <p class="text-body-2 text-medium-emphasis mb-0">
              إنشاء أدوار، تعيين صلاحيات، وإدارة صلاحيات الموظفين من هنا.
            </p>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <VBtn variant="flat" color="primary" size="small" @click="router.visit('/roles/dashboard')">
              <VIcon icon="tabler-dashboard" start size="18" />
              لوحة الصلاحيات
            </VBtn>
            <VBtn variant="flat" color="primary" size="small" @click="router.visit('/roles')">
              <VIcon icon="tabler-shield" start size="18" />
              إدارة الأدوار
            </VBtn>
            <VBtn v-if="canManagePermissions" variant="flat" color="primary" size="small" @click="router.visit('/permissions')">
              <VIcon icon="tabler-key" start size="18" />
              إدارة الصلاحيات
            </VBtn>
            <VBtn v-if="canManagePermissions" variant="tonal" color="secondary" size="small" @click="router.visit('/permissions/matrix')">
              <VIcon icon="tabler-grid-dots" start size="18" />
              مصفوفة الصلاحيات
            </VBtn>
          </div>
        </div>
      </VCardText>
    </VCard>

    <!-- 🎯 المؤشرات التنفيذية — أرقام عملية تستدعي قراراً -->
    <section v-if="executiveKpiCards.length > 0" class="exec-kpi-section mb-4 mb-sm-6" aria-labelledby="exec-kpi-heading">
      <div class="exec-kpi-section__head mb-3">
        <div class="d-flex align-center gap-2">
          <VAvatar color="primary" variant="tonal" size="38" rounded="lg">
            <VIcon icon="tabler-gauge" size="22" />
          </VAvatar>
          <div>
            <h3 id="exec-kpi-heading" class="text-subtitle-1 text-sm-h6 font-weight-bold mb-0">
              المؤشرات التنفيذية
            </h3>
            <p class="text-caption text-medium-emphasis mb-0">
              أرقام محدّثة تساعدك على اتخاذ القرار — اضغط أي بطاقة للتفاصيل
            </p>
          </div>
        </div>
      </div>
      <VRow dense>
        <VCol
          v-for="card in executiveKpiCards"
          :key="card.key"
          cols="6"
          sm="4"
          lg="3"
        >
          <VCard
            class="exec-kpi-card h-100"
            :class="{ 'exec-kpi-card--critical': card.critical }"
            elevation="0"
            role="button"
            :aria-label="`${card.title}: ${card.value}`"
            tabindex="0"
            @click="openExecutiveKpi(card)"
            @keydown.enter="openExecutiveKpi(card)"
          >
            <VCardText class="pa-3 pa-sm-4 d-flex flex-column h-100">
              <div class="d-flex align-center justify-space-between mb-2 mb-sm-3">
                <VAvatar :color="card.color" variant="tonal" size="36" rounded="lg">
                  <VIcon :icon="card.icon" size="20" />
                </VAvatar>
                <VIcon icon="tabler-chevron-left" size="16" class="exec-kpi-card__arrow" />
              </div>
              <div class="exec-kpi-card__value text-h5 text-sm-h4 font-weight-black mb-1" :class="`text-${card.color}`">
                {{ card.value }}
              </div>
              <div class="exec-kpi-card__title text-body-2 font-weight-medium mb-1">
                {{ card.title }}
              </div>
              <div class="exec-kpi-card__caption text-caption text-medium-emphasis mt-auto">
                {{ card.caption }}
              </div>
              <VProgressLinear
                v-if="card.progress !== null"
                :model-value="card.progress"
                :color="card.color"
                height="6"
                rounded
                class="mt-2"
              />
            </VCardText>
          </VCard>
        </VCol>
      </VRow>
    </section>

    <!-- 📊 Top KPI Cards Row: responsive (2 cols xs, 3 md, 6 lg) -->
    <VRow v-if="topKpiCards.length > 0" class="mb-4 mb-sm-6 dashboard-kpi-row">
      <VCol v-for="kpi in topKpiCards" :key="kpi.title" cols="6" sm="6" md="4" lg="2">
        <VCard class="top-kpi-card" elevation="0">
          <VCardText class="pa-4">
            <div class="d-flex flex-column align-center text-center">
              <div class="kpi-icon-wrapper mb-3">
                <VIcon :icon="kpi.icon" size="20" :color="kpi.color" />
              </div>
              <h6 class="ds-card-title text-subtitle-1 font-weight-bold mb-1">
                {{ kpi.title }}
              </h6>
              <p class="ds-caption text-caption text-medium-emphasis mb-2">
                {{ kpi.subtitle }}
              </p>
              <h3 class="ds-number text-h4 font-weight-black mb-2">
                {{ kpi.value }}
              </h3>
              <VChip
                size="x-small"
                :color="kpi.badge.startsWith('+') ? 'success' : kpi.badge.startsWith('-') ? 'error' : 'default'"
                variant="tonal"
              >
                {{ kpi.badge }}
              </VChip>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- 📈 صف المالية الثاني — فواتير / مجموع فواتير / تحصيل -->
    <VRow v-if="props.canViewFinance === true" class="mb-8">
      <!-- الفواتير -->
      <VCol cols="12" md="4">
        <VCard class="glass-morph h-100" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex justify-space-between align-center mb-3">
              <div>
                <h6 class="text-h6 font-weight-bold mb-1">
                  {{ ordersData.title }}
                </h6>
                <p class="text-caption text-medium-emphasis mb-0">
                  {{ ordersData.subtitle }}
                </p>
              </div>
              <VChip size="small" :color="ordersData.badge.startsWith('+') ? 'success' : (ordersData.badge.startsWith('-') ? 'error' : 'default')" variant="tonal">
                {{ ordersData.badge }}
              </VChip>
            </div>
            <h3 class="text-h3 font-weight-black mb-4">
              {{ ordersData.value }}
            </h3>
            <div class="mini-bars d-flex align-end gap-1">
              <div
                v-for="(bar, i) in ordersData.bars"
                :key="i"
                class="bar-item"
                :style="{ height: `${bar}%` }"
              />
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- مجموع مبالغ الفواتير -->
      <VCol cols="12" md="4">
        <VCard class="glass-morph h-100" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex justify-space-between align-center mb-3">
              <div>
                <h6 class="text-h6 font-weight-bold mb-1">
                  {{ salesData.title }}
                </h6>
                <p class="text-caption text-medium-emphasis mb-0">
                  {{ salesData.subtitle }}
                </p>
              </div>
              <VChip size="small" :color="salesData.badge.startsWith('+') ? 'success' : (salesData.badge.startsWith('-') ? 'error' : 'default')" variant="tonal">
                {{ salesData.badge }}
              </VChip>
            </div>
            <h3 class="text-h3 font-weight-black mb-4">
              {{ salesData.value }}
            </h3>
            <svg class="sparkline-svg" viewBox="0 0 100 30" preserveAspectRatio="none">
              <polyline
                :points="salesData.sparkline.map((v, i) => `${i * 11},${30 - (v * 0.3)}`).join(' ')"
                fill="rgba(var(--v-theme-primary), 0.1)"
                stroke="rgba(var(--v-theme-primary), 0.8)"
                stroke-width="2"
              />
            </svg>
          </VCardText>
        </VCard>
      </VCol>

      <!-- التحصيل (مدفوعات) -->
      <VCol cols="12" md="4">
        <VCard class="glass-morph h-100" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex justify-space-between align-center mb-3">
              <div>
                <h6 class="text-h6 font-weight-bold mb-1">
                  {{ revenueGrowthData.title }}
                </h6>
                <p class="text-caption text-medium-emphasis mb-0">
                  {{ revenueGrowthData.subtitle }}
                </p>
              </div>
              <VChip size="small" :color="revenueGrowthData.badge.startsWith('+') ? 'success' : (revenueGrowthData.badge.startsWith('-') ? 'error' : 'default')" variant="tonal">
                {{ revenueGrowthData.badge }}
              </VChip>
            </div>
            <h3 class="text-h3 font-weight-black">
              {{ revenueGrowthData.value }}
            </h3>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- 📊 KPI Intelligence Grid -->
    <VRow v-if="statistics.length > 0" class="mb-8">
      <VCol v-for="stat in statistics" :key="stat.title" cols="12" sm="6" lg="3">
        <VCard class="kpi-card glass-morph h-100" elevation="0">
          <VCardText class="pa-6">
            <div class="d-flex justify-space-between align-start mb-6">
              <div class="kpi-icon-box" :class="`bg-${stat.color}-transparent`">
                <VIcon :icon="stat.icon" size="24" :color="stat.color" />
              </div>
              <div
                class="kpi-trend"
                :class="stat.trendDir === 'up' ? 'trend-up' : stat.trendDir === 'down' ? 'trend-down' : 'trend-neutral'"
              >
                {{ stat.trend }}
                <VIcon
                  :icon="stat.trendDir === 'up' ? 'tabler-arrow-up-right' : stat.trendDir === 'down' ? 'tabler-arrow-down-right' : 'tabler-minus'"
                  size="14"
                  class="ms-1"
                />
              </div>
            </div>

            <div class="kpi-meta">
              <h4 class="text-h2 font-weight-black mb-1 letter-spacing-tight">
                {{ stat.value }}
              </h4>
              <p class="text-subtitle-2 text-medium-emphasis mb-4">
                {{ stat.title }}
              </p>
            </div>

            <!-- Mini Sparkline (Decorative CSS) -->
            <div class="kpi-sparkline">
              <div v-for="(val, i) in stat.sparkline" :key="i" class="spark-bar" :style="{ 'height': `${val}%`, '--delay': `${i * 0.1}s` }" />
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- 💹 رسوم المالية والتشغيل — تحصيل مدفوعات + (مهام مكتملة أو توزيع فواتير) -->
    <VRow v-if="props.canViewFinance === true || props.canViewTasks === true" class="match-height mb-8">
      <VCol v-if="props.canViewFinance === true" cols="12" lg="8">
        <VCard class="glass-morph overflow-hidden border-0">
          <CrmRevenueGrowth
            :revenue-growth="props.revenueGrowth"
            :total-revenue="props.paymentsChartPeriodTotal ?? 0"
            :revenue-change="props.revenueGrowthChange ?? 0"
          />
        </VCard>
      </VCol>
      <VCol v-if="props.canViewTasks === true" cols="12" :lg="props.canViewFinance === true ? 4 : 12">
        <VCard class="glass-morph overflow-hidden border-0">
          <CrmWeeklyTasksChart
            :weekly-tasks="props.weeklyTasksCompleted"
            :tasks-change="props.weeklyTasksCompletedChange ?? 0"
          />
        </VCard>
      </VCol>
      <VCol v-if="props.canViewFinance === true && props.canViewTasks !== true" cols="12" lg="4">
        <VCard class="glass-morph overflow-hidden border-0">
          <CrmOrderBarChart
            :weekly-orders="props.weeklyOrders"
            :total-orders="props.totalOrders"
            :orders-change="props.ordersChange"
          />
        </VCard>
      </VCol>
    </VRow>

    <!-- 📑 Operational Deep-Dive -->
    <VRow class="match-height">
      <!-- Activity Pulse — يظهر عند صلاحية المالية -->
      <VCol v-if="props.canViewFinance === true" cols="12" lg="4">
        <VCard class="glass-morph h-100 border-0">
          <VCardItem class="pb-2">
            <VCardTitle class="text-h6 font-weight-bold">
              سجل النشاطات
            </VCardTitle>
            <template #append>
              <MoreBtn
                size="small"
                :menu-list="activityMoreList"
                @select="handleActivityMenuSelect"
              />
            </template>
          </VCardItem>
          <VCardText class="pa-4 pt-2 activity-timeline-scroll">
            <CrmActivityTimeline :activities="props.activityTimeline" embedded />
          </VCardText>
        </VCard>
      </VCol>

      <!-- Project Intelligence — يظهر عند صلاحية الملفات أو العقود -->
      <VCol cols="12" :lg="props.canViewFinance === true ? 8 : 12">
        <div class="d-flex flex-column gap-6 h-100">
          <VRow v-if="props.canViewProjects === true || props.canViewContracts === true" class="match-height">
            <VCol cols="12" md="6">
              <VCard class="glass-morph border-0">
                <VCardItem>
                  <VCardTitle class="text-h6 font-weight-bold">
                    حالة المشاركة
                  </VCardTitle>
                </VCardItem>
                <VCardText>
                  <CrmProjectStatus
                    :project-earnings="props.projectEarnings"
                    :project-earnings-change="props.projectEarningsChange"
                    :project-status-data="props.projectStatusData"
                    :revenue-growth="props.canViewFinance === true ? props.revenueGrowth : undefined"
                  />
                </VCardText>
              </VCard>
            </VCol>
            <VCol v-if="props.canViewProjects === true" cols="12" md="6">
              <VCard class="glass-morph border-0 overflow-hidden">
                <VCardItem>
                  <div class="d-flex justify-space-between align-center">
                    <VCardTitle class="text-h6 font-weight-bold">
                      الملفات الحية
                    </VCardTitle>
                    <VBtn
                      variant="outlined"
                      size="x-small"
                      color="primary"
                      class="crm-explore-all-btn"
                      @click="router.visit(safeRoute('work.projects.index'))"
                    >
                      استكشاف الكل
                    </VBtn>
                  </div>
                </VCardItem>
                <VCardText class="pa-0">
                  <CrmActiveProject :active-projects="props.activeProjects" />
                </VCardText>
              </VCard>
            </VCol>
          </VRow>

          <VCard v-if="props.canViewFinance === true" class="glass-morph border-0 flex-grow-1 overflow-hidden">
            <VCardItem>
              <VCardTitle class="text-h6 font-weight-bold">
                المعاملات الأخيرة
              </VCardTitle>
            </VCardItem>
            <VCardText class="pa-0">
              <CrmRecentTransactions :transactions="props.recentTransactions" />
            </VCardText>
          </VCard>
        </div>
      </VCol>
    </VRow>

    <VSnackbar
      v-model="attendanceSnackbar"
      :color="attendanceSnackbarColor"
      location="top"
      :timeout="4000"
    >
      {{ attendanceSnackbarMessage }}
    </VSnackbar>
    </div>
  </div>
</template>

<style lang="scss" scoped>
.enterprise-dashboard {
  /* يطابق محرك الثيم ‎--card / --text‎ على ‎html‎ إن تأخّر Vuetify — يمنع نصاً داكناً على خلفية داكنة */
  --dash-surface: var(--card, rgb(var(--v-theme-surface)));
  --dash-on-surface: var(--text, rgb(var(--v-theme-on-surface)));
  --dash-border: rgba(var(--v-theme-on-surface), 0.08);
  padding: 0.75rem;
  min-height: 0;
  max-width: 100%;
  width: 100%;
  overflow-x: hidden;
  box-sizing: border-box;

  /** محاذاة احترافية على الشاشات العريضة — يبقي الهيكل قابلاً للقراءة دون أسطر طويلة جداً */
  .enterprise-dashboard__shell {
    max-width: min(var(--app-content-max-width, 1600px), 100%);
    margin-inline: auto;
    width: 100%;
    min-width: 0;
    box-sizing: border-box;
  }

  @media (min-width: 375px) {
    padding: 1rem;
  }
  @media (min-width: 600px) {
    padding: 1.25rem;
  }
  @media (min-width: 920px) {
    padding: 1.5rem 24px;
  }

  :deep(.crm-dashboard-hero.crm-page-hero) {
    border-radius: 18px;
    box-shadow: 0 12px 40px rgba(0, 0, 0, 0.08);
  }

  :deep(.crm-page-hero .crm-hero-role-chip) {
    background: rgba(255, 255, 255, 0.22) !important;
    color: #fff !important;
    font-weight: 600;
    border: 1px solid rgba(255, 255, 255, 0.35) !important;
  }

  :deep(.crm-page-hero .crm-hero-quick-btn) {
    min-height: 40px;
    background: rgba(255, 255, 255, 0.18) !important;
    border: 1px solid rgba(255, 255, 255, 0.28);
    color: #fff !important;
    font-weight: 600;
    @media (max-width: 599px) {
      min-height: 44px;
      flex: 1 1 auto;
      min-width: 120px;
    }
  }

  :deep(.crm-page-hero .crm-hero-quick-actions) {
    width: 100%;
    @media (min-width: 960px) {
      width: auto;
      max-width: 560px;
      justify-content: flex-end !important;
    }
  }
  .employee-summary-card,
  .client-summary-card,
  .attendance-summary-card {
    border-radius: 18px !important;
    border: 1px solid var(--dash-border) !important;
    box-shadow:
      0 1px 0 rgba(255, 255, 255, 0.04) inset,
      0 8px 28px rgba(0, 0, 0, 0.05);
    transition: box-shadow 0.25s ease, border-color 0.25s ease;

    &:hover {
      border-color: rgba(var(--v-theme-primary), 0.14) !important;
      box-shadow:
        0 1px 0 rgba(255, 255, 255, 0.06) inset,
        0 12px 36px rgba(0, 0, 0, 0.07);
    }
  }

  .summary-mini-card {
    padding: 0.75rem;
    border-radius: 12px;
    background: rgba(var(--v-theme-on-surface), 0.04);
    border: 1px solid var(--dash-border);
    text-align: center;
    .summary-value {
      display: block;
      font-size: 1.25rem;
      font-weight: 700;
      color: var(--dash-on-surface);
    }
    .summary-label {
      font-size: 0.7rem;
      color: rgba(var(--v-theme-on-surface), 0.7);
      display: block;
      margin-top: 2px;
    }
    &.success .summary-value { color: rgb(var(--v-theme-success)); }
    &.warning .summary-value { color: rgb(var(--v-theme-warning)); }
    &.info .summary-value { color: rgb(var(--v-theme-info)); }
    &.primary .summary-value { color: rgb(var(--v-theme-primary)); font-size: 0.85rem; }
  }

  /* ——— بطاقة الحضور — تخطيط شبكي + أهداف لمس واضحة ——— */
  .attendance-dashboard-card {
    border-radius: 18px !important;
    border: 1px solid rgba(var(--v-theme-primary), 0.22) !important;
    box-shadow:
      0 1px 0 rgba(255, 255, 255, 0.06) inset,
      0 10px 36px rgba(0, 0, 0, 0.06);
    overflow: hidden;

    .attendance-dash__top {
      display: grid;
      gap: 1.25rem;
      align-items: start;
      width: 100%;

      @media (min-width: 960px) {
        grid-template-columns: minmax(0, 1fr) minmax(260px, 380px);
        align-items: center;
        gap: 1.5rem;
      }
    }

    .attendance-dash__intro {
      display: flex;
      gap: 1rem;
      align-items: flex-start;
      min-width: 0;
    }

    .attendance-dash__avatar {
      flex-shrink: 0;
      box-shadow: 0 4px 14px rgba(0, 0, 0, 0.08);
    }

    .attendance-dash__titles {
      min-width: 0;
    }

    .attendance-dash__date {
      line-height: 1.5;
    }

    .attendance-dash__hint {
      line-height: 1.45;
      max-width: 42rem;
    }

    .attendance-dash__cta {
      display: flex;
      flex-direction: column;
      gap: 0.875rem;
      width: 100%;
      min-width: 0;
    }

    .attendance-dash__meta-chips {
      display: flex;
      flex-wrap: wrap;
      gap: 0.5rem;
      justify-content: flex-start;

      @media (min-width: 960px) {
        justify-content: flex-end;
      }
    }

    .attendance-dash__chip {
      max-width: 100%;
      height: auto !important;
      min-height: 2.25rem;
      white-space: normal;
      text-align: start;
      line-height: 1.35;
    }

    .dashboard-attendance-flip-btn {
      min-height: 48px !important;
      font-weight: 700;
      letter-spacing: 0.02em;
      box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);
      transition:
        background-color 0.22s ease,
        color 0.22s ease,
        box-shadow 0.22s ease,
        transform 0.18s ease;

      @media (min-width: 600px) {
        &.dashboard-attendance-flip-btn--wide {
          min-width: 260px;
        }
      }

      &:focus-visible {
        outline: 2px solid rgb(var(--v-theme-primary));
        outline-offset: 3px;
      }

      &:active:not(:disabled) {
        transform: scale(0.98);
      }

      .dashboard-attendance-flip-btn__icon,
      .dashboard-attendance-flip-btn__label {
        transition: opacity 0.16s ease;
      }
    }

    .attendance-dash__sessions {
      margin-top: 1.25rem;
      padding-top: 1.25rem;
      border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
    }

    .attendance-dash__session-list {
      list-style: none;
    }

    .attendance-dash__session-item {
      display: flex;
      align-items: flex-start;
      gap: 0.75rem;
      padding: 0.75rem 1rem;
      border-radius: 12px;
      border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
      background: rgba(var(--v-theme-surface), 0.45);
      margin-bottom: 0.5rem;
      transition: border-color 0.2s ease, background 0.2s ease;

      &:last-child {
        margin-bottom: 0;
      }

      &--open {
        border-color: rgba(var(--v-theme-warning), 0.35);
        background: rgba(var(--v-theme-warning), 0.06);
      }
    }

    .attendance-dash__session-body {
      display: flex;
      flex-direction: column;
      gap: 0.125rem;
      min-width: 0;
      flex: 1;
    }

    .attendance-dash__session-label {
      display: block;
    }

    .attendance-dash__footer {
      margin-top: 1rem;
      padding-top: 0.5rem;
      display: flex;
      justify-content: flex-start;

      @media (min-width: 600px) {
        justify-content: flex-end;
      }
    }

    .attendance-dash__link {
      min-height: 44px;
      font-weight: 600;
    }
  }

  /* ——— عدّاد وقت العمل — لوحة ساعة واضحة + تمركز على الجوال ——— */
  .work-duration-widget {
    border-radius: 18px !important;
    border: 1px solid rgba(var(--v-theme-success), 0.28) !important;
    box-shadow:
      0 1px 0 rgba(255, 255, 255, 0.05) inset,
      0 10px 32px rgba(0, 0, 0, 0.06);
    overflow: hidden;

    .work-duration-widget__grid {
      display: grid;
      gap: 1.5rem;
      align-items: center;
      width: 100%;

      @media (min-width: 768px) {
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 2rem;
      }
    }

    .work-duration-widget__intro {
      display: flex;
      gap: 1rem;
      align-items: flex-start;
      min-width: 0;
    }

    .work-duration-widget__avatar {
      flex-shrink: 0;
      box-shadow: 0 4px 14px rgba(0, 0, 0, 0.07);
    }

    .work-duration-widget__desc {
      line-height: 1.55;
      max-width: 36rem;
    }

    .work-duration-widget__clock {
      width: 100%;
      min-width: 0;
    }

    .work-duration-widget__clock-inner {
      padding: 1rem 1.125rem;
      border-radius: 14px;
      background: rgba(var(--v-theme-surface), 0.55);
      border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
      box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.04);

      @media (min-width: 600px) {
        padding: 1.125rem 1.35rem;
      }
    }

    .work-duration-widget__live {
      color: rgb(var(--v-theme-success));
      font-weight: 600;
    }

    font-variant-numeric: tabular-nums;

    .duration-block {
      display: flex;
      flex-direction: column;
      align-items: center;
      min-width: 2.65rem;
    }

    .duration-num {
      font-size: 1.85rem;
      font-weight: 800;
      line-height: 1.15;
      letter-spacing: 0.04em;
      color: rgb(var(--v-theme-success));
      font-variant-numeric: tabular-nums;
      text-shadow: 0 1px 0 rgba(255, 255, 255, 0.06);

      @media (min-width: 600px) {
        font-size: 2.35rem;
      }
    }

    .duration-label {
      font-size: 0.65rem;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      color: rgba(var(--v-theme-on-surface), 0.62);
      margin-top: 4px;
    }

    .duration-sep {
      font-size: 1.6rem;
      font-weight: 700;
      color: rgba(var(--v-theme-on-surface), 0.28);
      align-self: flex-start;
      padding-top: 0.2rem;
      user-select: none;

      @media (min-width: 600px) {
        font-size: 1.9rem;
      }
    }

    .pulse-dot-sm {
      width: 9px;
      height: 9px;
      flex-shrink: 0;
      background: rgb(var(--v-theme-success));
      border-radius: 50%;
      animation: dash-pulse 2s ease-in-out infinite;
    }

    @media (prefers-reduced-motion: reduce) {
      .pulse-dot-sm {
        animation: none;
        opacity: 0.9;
      }
    }
  }

  .glass-morph {
    background: var(--dash-surface) !important;
    border: 1px solid var(--dash-border) !important;
    border-radius: 16px !important;
    transition: box-shadow 0.25s ease, border-color 0.25s ease;

    &:hover {
      border-color: rgba(var(--v-theme-primary), 0.2) !important;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
    }
  }

  .kpi-card {
    position: relative;
    overflow: hidden;
    background: var(--dash-surface) !important;
    border: 1px solid var(--dash-border) !important;
    border-radius: 16px !important;
    transition: box-shadow 0.25s ease, border-color 0.25s ease;

    &:hover {
      border-color: rgba(var(--v-theme-primary), 0.2) !important;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);

      .spark-bar {
        opacity: 0.9;
      }
    }

    .kpi-icon-box {
      width: 44px;
      height: 44px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      border: 1px solid var(--dash-border);
      background: rgba(var(--v-theme-primary), 0.06);

      &.bg-primary-transparent { color: rgb(var(--v-theme-primary)); background: rgba(var(--v-theme-primary), 0.1); }
      &.bg-success-transparent { color: rgb(var(--v-theme-success)); background: rgba(var(--v-theme-success), 0.1); }
      &.bg-info-transparent { color: rgb(var(--v-theme-info)); background: rgba(var(--v-theme-info), 0.1); }
      &.bg-warning-transparent { color: rgb(var(--v-theme-warning)); background: rgba(var(--v-theme-warning), 0.1); }
    }

    .kpi-trend {
      display: inline-flex;
      align-items: center;
      font-size: 0.75rem;
      font-weight: 700;
      padding: 4px 10px;
      border-radius: 20px;
      letter-spacing: 0.02em;
    }

    .trend-up {
      color: rgb(var(--v-theme-success));
      background: rgba(var(--v-theme-success), 0.1);
      border: 1px solid rgba(var(--v-theme-success), 0.2);
    }

    .trend-down {
      color: rgb(var(--v-theme-error));
      background: rgba(var(--v-theme-error), 0.1);
      border: 1px solid rgba(var(--v-theme-error), 0.2);
    }

    .trend-neutral {
      color: rgba(var(--v-theme-on-surface), 0.72);
      background: rgba(var(--v-theme-on-surface), 0.06);
      border: 1px solid rgba(var(--v-theme-on-surface), 0.1);
    }

    .kpi-meta {
      .text-h2 {
        font-size: 1.875rem !important;
        line-height: 1.2;
        color: var(--dash-on-surface);
      }
      .text-subtitle-2 {
        font-size: 0.75rem !important;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--dash-on-surface);
        opacity: 0.8;
      }
    }

    .kpi-sparkline {
      display: flex;
      align-items: flex-end;
      gap: 2px;
      height: 32px;
      margin-top: 12px;

      .spark-bar {
        flex: 1;
        background: rgba(var(--v-theme-primary), 0.25);
        border-radius: 2px;
        animation: grow 1s var(--delay) ease-out forwards;
        transform: scaleY(0);
        transform-origin: bottom;
        transition: opacity 0.3s ease;
      }
    }
  }

  // Common Layout Utils
  .match-height {
    > .v-col > .v-card {
      height: 100%;
    }
  }

  .letter-spacing-tight {
    letter-spacing: -2px;
  }

  .max-w-500 {
    max-width: 500px;
  }

  .enterprise-timeline {
    :deep(.v-timeline-item__body) {
      padding-bottom: 24px !important;
    }
  }

  /* ——— بطاقات المؤشرات التنفيذية ——— */
  .exec-kpi-card {
    background: var(--dash-surface) !important;
    border: 1px solid var(--dash-border) !important;
    border-radius: 16px !important;
    cursor: pointer;
    transition: transform 0.18s ease, box-shadow 0.22s ease, border-color 0.22s ease;

    .exec-kpi-card__arrow {
      opacity: 0.35;
      transition: opacity 0.18s ease, transform 0.18s ease;
    }

    .exec-kpi-card__title {
      color: var(--dash-on-surface);
      line-height: 1.3;
    }

    .exec-kpi-card__value {
      line-height: 1.15;
      letter-spacing: -0.02em;
      word-break: break-word;
    }

    .exec-kpi-card__caption {
      line-height: 1.4;
      display: -webkit-box;
      -webkit-line-clamp: 2;
      line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }

    &:hover,
    &:focus-visible {
      transform: translateY(-2px);
      border-color: rgba(var(--v-theme-primary), 0.28) !important;
      box-shadow: 0 10px 28px rgba(0, 0, 0, 0.08);

      .exec-kpi-card__arrow {
        opacity: 0.9;
        transform: translateX(-3px);
      }
    }

    &:focus-visible {
      outline: 2px solid rgba(var(--v-theme-primary), 0.5);
      outline-offset: 2px;
    }
  }

  .exec-kpi-card--critical {
    border-color: rgba(var(--v-theme-error), 0.35) !important;
    background:
      linear-gradient(
        135deg,
        rgba(var(--v-theme-error), 0.06),
        transparent 55%
      ),
      var(--dash-surface) !important;

    &:hover,
    &:focus-visible {
      border-color: rgba(var(--v-theme-error), 0.5) !important;
    }
  }

  @media (max-width: 599px) {
    .exec-kpi-card {
      .exec-kpi-card__value { font-size: 1.25rem !important; }
      .exec-kpi-card__title { font-size: 0.78rem !important; }
      .exec-kpi-card__caption { font-size: 0.68rem !important; }
    }
  }

  .top-kpi-card {
    background: var(--dash-surface) !important;
    border: 1px solid var(--dash-border) !important;
    border-radius: 16px !important;
    transition: box-shadow 0.25s ease, border-color 0.25s ease;

    &:hover {
      border-color: rgba(var(--v-theme-primary), 0.2) !important;
      box-shadow: 0 6px 16px rgba(0, 0, 0, 0.06);
    }

    .kpi-icon-wrapper {
      width: 40px;
      height: 40px;
      border-radius: 10px;
      background: rgba(var(--v-theme-primary), 0.08);
      border: 1px solid var(--dash-border);
      display: flex;
      align-items: center;
      justify-content: center;
    }
  }

  .mini-bars {
    height: 60px;
    .bar-item {
      flex: 1;
      min-width: 4px;
      background: rgba(var(--v-theme-primary), 0.35);
      border-radius: 2px;
      transition: opacity 0.2s ease;

      &:hover {
        opacity: 0.9;
      }
    }
  }

  .sparkline-svg {
    width: 100%;
    height: 60px;
  }

  .activity-timeline-scroll {
    max-height: min(400px, 55dvh);
    overflow-y: auto;
    overflow-x: hidden;
    -webkit-overflow-scrolling: touch;
  }

  .today-sessions-block {
    border-top: 1px solid var(--dash-border);
    .session-row {
      background: rgba(var(--v-theme-on-surface), 0.03);
      border-radius: 8px;
    }
  }

  .enabled-modules-card .module-card {
    cursor: pointer;
    border-radius: 12px;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
    &:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    }
    .module-stats {
      line-height: 1.3;
      display: block;
      margin-top: 4px;
    }
  }
}

/* وضع داكن: عمق أوضح للبطاقات، حدود وظلال مرئية، تباين أفضل من «سطح واحد مسطح» */
html.v-theme--dark .enterprise-dashboard,
html[data-theme='dark'] .enterprise-dashboard {
  --dash-surface: #1a2436;
  --dash-on-surface: #f1f5f9;
  --dash-border: rgba(148, 163, 184, 0.2);

  :deep(.crm-dashboard-hero.crm-page-hero) {
    box-shadow:
      0 4px 6px rgba(0, 0, 0, 0.35),
      0 18px 48px rgba(0, 0, 0, 0.45) !important;
    border: 1px solid rgba(148, 163, 184, 0.12);
  }

  .employee-summary-card,
  .client-summary-card,
  .attendance-summary-card {
    box-shadow: 0 4px 18px rgba(0, 0, 0, 0.4) !important;

    &:hover {
      box-shadow: 0 10px 32px rgba(0, 0, 0, 0.52) !important;
      border-color: rgba(var(--v-theme-primary), 0.28) !important;
    }
  }

  .glass-morph,
  .kpi-card,
  .top-kpi-card,
  .exec-kpi-card {
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.38) !important;
  }

  .glass-morph:hover,
  .kpi-card:hover,
  .top-kpi-card:hover,
  .exec-kpi-card:hover {
    border-color: rgba(var(--v-theme-primary), 0.35) !important;
    box-shadow:
      0 8px 28px rgba(0, 0, 0, 0.5),
      0 0 0 1px rgba(var(--v-theme-primary), 0.12) !important;
  }

  .exec-kpi-card--critical,
  .exec-kpi-card--critical:hover {
    border-color: rgba(var(--v-theme-error), 0.45) !important;
  }

  .kpi-card .kpi-icon-box {
    border-color: rgba(148, 163, 184, 0.18);
    background: rgba(var(--v-theme-primary), 0.12);
  }

  .trend-up {
    box-shadow: 0 2px 8px rgba(16, 185, 129, 0.15);
  }

  .trend-down {
    box-shadow: 0 2px 8px rgba(248, 113, 113, 0.12);
  }

  .enabled-modules-card .module-card:hover {
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.42);
  }

  .mini-bars .bar-item {
    background: rgba(var(--v-theme-primary), 0.55);
  }
}

// Animations
@keyframes dash-pulse {
  0%,
  100% {
    transform: scale(0.92);
    opacity: 0.85;
  }
  50% {
    transform: scale(1.05);
    opacity: 1;
  }
}

@keyframes grow {
  to { transform: scaleY(1); opacity: 1; }
}

@media (prefers-reduced-motion: reduce) {
  .enterprise-dashboard .kpi-card .kpi-sparkline .spark-bar {
    animation: none !important;
    transform: scaleY(1) !important;
    opacity: 1 !important;
  }
}

@media (max-width: 919px) {
  .enterprise-dashboard {
    .top-kpi-card .text-h4 {
      font-size: 1.5rem !important;
    }
  }
}

@media (max-width: 599px) {
  .enterprise-dashboard {
    .top-kpi-card {
      .text-subtitle-1 { font-size: 0.75rem !important; }
      .text-h4 { font-size: 1.25rem !important; }
    }
    .glass-morph {
      .text-h6 { font-size: 0.9375rem !important; }
      .text-h3 { font-size: 1.35rem !important; }
    }
    .kpi-card .text-h2 {
      font-size: 1.5rem !important;
    }
  }
}

[dir="rtl"] .enterprise-dashboard .kpi-card:hover,
[dir="rtl"] .enterprise-dashboard .glass-morph:hover {
  transform: none;
}
</style>
