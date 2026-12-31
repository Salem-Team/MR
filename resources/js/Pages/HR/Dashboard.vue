<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useTheme } from 'vuetify'
import VueApexCharts from 'vue3-apexcharts'
import { useBranding } from '@/composables/useBranding'
import { formatDateTime } from '@/utils/date'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import AppSelect from '@/@core/components/app-form-elements/AppSelect.vue'

const props = withDefaults(
  defineProps<{
    employee_stats?: {
      total: number
      active: number
      inactive: number
      new_this_month: number
    }
    attendance_stats?: {
      today_present: number
      today_absent: number
      today_late: number
      today_early_leave: number
      attendance_rate: number
    }
    leave_stats?: {
      pending: number
      approved_this_month: number
      total_days_taken: number
    }
    permission_stats?: {
      pending: number
      approved_today: number
    }
    recent_activities?: Array<{
      type: string
      message: string
      status: string
      created_at: string
    }>
    top_performers?: Array<{
      user_id: number
      name: string
      employee_code?: string | null
      email?: string | null
      phone?: string | null
      department: string
      score: number
      grade: string
      attendance_score?: number
      appreciation_score?: number
    }>
    departments?: Array<{ id: number; name: string }>
    current_user?: { id: number; name: string; role: string; is_admin: boolean }
    quick_links_can?: Record<string, boolean>
    filters?: { period?: string | null; department_id?: number | null }
    translations?: Record<string, unknown>
    current_language?: string
    is_rtl?: boolean
    direction?: string
  }>(),
  {
    employee_stats: () => ({ total: 0, active: 0, inactive: 0, new_this_month: 0 }),
    attendance_stats: () => ({
      today_present: 0,
      today_absent: 0,
      today_late: 0,
      today_early_leave: 0,
      attendance_rate: 0,
    }),
    leave_stats: () => ({ pending: 0, approved_this_month: 0, total_days_taken: 0 }),
    permission_stats: () => ({ pending: 0, approved_today: 0 }),
    recent_activities: () => [],
    top_performers: () => [],
    departments: () => [],
    quick_links_can: () => ({}),
    filters: () => ({}),
  },
)

const { displayName } = useBranding()

const period = ref<string>(props.filters?.period || '')
const departmentId = ref<string>(props.filters?.department_id ? String(props.filters.department_id) : '')

const es = computed(() => props.employee_stats!)
const as = computed(() => props.attendance_stats!)
const ls = computed(() => props.leave_stats!)
const ps = computed(() => props.permission_stats!)

const periodOptions = [
  { title: 'كل الفترات', value: '' },
  { title: 'اليوم', value: 'today' },
  { title: 'الأسبوع', value: 'week' },
  { title: 'الشهر', value: 'month' },
  { title: 'الربع', value: 'quarter' },
  { title: 'السنة', value: 'year' },
]

function applyFilters() {
  router.get('/hr', {
    period: period.value || undefined,
    department_id: departmentId.value || undefined,
  }, { preserveState: true, preserveScroll: true, replace: true })
}

const num = (v: number) => new Intl.NumberFormat('en-US', { maximumFractionDigits: 1 }).format(v)
const share = (n: number, total: number) => (total ? Math.round((n / total) * 100) : 0)

/** لا رابط لصفحة لا يفتحها المستخدم */
const link = (key: string, path: string) => (props.quick_links_can?.[key] ? path : undefined)

/** بطاقات الإحصائيات الرئيسية — تفتح قائمة الموظفين لمن يملك صلاحيتها */
const statCards = computed(() => [
  { label: 'إجمالي الموظفين', value: es.value.total, hint: 'المسجلون بكود وظيفي', icon: 'tabler-users', color: 'primary', href: link('employees', '/hr/employees') },
  { label: 'نشطون', value: es.value.active, hint: `${share(es.value.active, es.value.total)}% من الإجمالي`, icon: 'tabler-circle-check', color: 'success', href: link('employees', '/hr/employees?status=active') },
  { label: 'غير نشطين', value: es.value.inactive, hint: `${share(es.value.inactive, es.value.total)}% من الإجمالي`, icon: 'tabler-user-minus', color: 'warning', href: link('employees', '/hr/employees?status=inactive') },
  { label: 'جدد هذا الشهر', value: es.value.new_this_month, hint: 'أُضيفوا منذ أول الشهر', icon: 'tabler-user-plus', color: 'info', href: link('employees', '/hr/employees') },
])

/** روابط الوصول السريع لوحدات HR — تُعرض حسب صلاحيات المستخدم */
const quickLinks = computed(() => {
  const can = props.quick_links_can || {}

  return [
    { key: 'employees', label: 'الموظفون', icon: 'tabler-users', color: 'primary', to: '/hr/employees' },
    { key: 'attendance', label: 'الحضور والانصراف', icon: 'tabler-clock-check', color: 'success', to: '/hr/attendance' },
    { key: 'leaves', label: 'الإجازات', icon: 'tabler-calendar-off', color: 'warning', to: '/hr/leaves' },
    { key: 'permission_requests', label: 'طلبات الإذن', icon: 'tabler-key', color: 'info', to: '/hr/permission-requests' },
    { key: 'shifts', label: 'الورديات', icon: 'tabler-calendar-time', color: 'secondary', to: '/hr/shifts' },
    { key: 'departments', label: 'الأقسام', icon: 'tabler-building', color: 'primary', to: '/hr/departments' },
    { key: 'designations', label: 'المسميات الوظيفية', icon: 'tabler-id-badge-2', color: 'info', to: '/hr/designations' },
    { key: 'attendance', label: 'الخريطة الحية', icon: 'tabler-map-pin', color: 'error', to: '/hr/attendance/live-map' },
  ].filter(l => can[l.key])
})

const attendanceRateColor = computed(() => {
  const rate = Number(as.value.attendance_rate || 0)
  if (rate >= 75)
    return 'success'
  if (rate >= 50)
    return 'warning'
  return 'error'
})

/** لون الهوية قد يكون أسود فيختفي في الوضع الغامق: بدون لون يأخذ العنصر لون النص */
const ink = (color: string) => (color === 'primary' || color === 'secondary' ? undefined : color)

// ——— رسم حضور اليوم ———
const theme = useTheme()
const todayTotal = computed(() => as.value.today_present + as.value.today_absent)
const todaySlices = computed(() => [
  { label: 'حاضرون', count: as.value.today_present, color: '#16a34a' },
  { label: 'غائبون', count: as.value.today_absent, color: '#dc2626' },
])
const donutOptions = computed(() => ({
  chart: { type: 'donut', background: 'transparent', fontFamily: 'inherit', foreColor: theme.global.current.value.dark ? '#cbd5e1' : '#475569' },
  labels: todaySlices.value.map(s => s.label),
  colors: todaySlices.value.map(s => s.color),
  dataLabels: { enabled: false },
  legend: { show: false },
  stroke: { width: 0 },
  plotOptions: { pie: { expandOnClick: false, donut: { size: '74%', labels: { show: true, total: { show: true, showAlways: true, label: 'موظف', formatter: () => num(todayTotal.value) } } } } },
}))

function activityStatusLabel(status: string): string {
  const labels: Record<string, string> = {
    pending: 'قيد الانتظار',
    approved: 'معتمد',
    rejected: 'مرفوض',
    cancelled: 'ملغي',
  }
  return labels[status] || status
}

function activityStatusColor(status: string): string {
  const colors: Record<string, string> = {
    pending: 'warning',
    approved: 'success',
    rejected: 'error',
    cancelled: 'secondary',
  }
  return colors[status] || 'secondary'
}

function gradeColor(grade: string): string {
  const colors: Record<string, string> = { A: 'success', B: 'info', C: 'warning' }
  return colors[grade] || 'error'
}
</script>

<template>
  <Head :title="`لوحة الموارد البشرية | ${displayName}`" />
  <div class="hr-dashboard premium-page-container" dir="rtl">
    <!-- Flash messages -->
    <VAlert v-if="$page.props.flash?.success" type="success" variant="tonal" closable class="mb-4">
      {{ $page.props.flash.success }}
    </VAlert>
    <VAlert v-if="$page.props.flash?.error" type="error" variant="tonal" closable class="mb-4">
      {{ $page.props.flash.error }}
    </VAlert>

    <AppPageHeader title="لوحة الموارد البشرية" icon="tabler-users">
      <template #actions>
        <VBtn variant="text" color="white" rounded="lg" prepend-icon="tabler-refresh" @click="applyFilters">
          تحديث
        </VBtn>
      </template>
      <template #after>
        <div class="d-flex flex-wrap gap-3">
          <AppSelect
            v-model="period"
            :items="periodOptions"
            density="compact"
            aria-label="الفترة"
            class="hr-filter-select"
            hide-details
            @update:model-value="applyFilters"
          />
          <AppSelect
            v-model="departmentId"
            :items="[{ title: 'كل الأقسام', value: '' }, ...(departments || []).map(d => ({ title: d.name, value: String(d.id) }))]"
            density="compact"
            aria-label="القسم"
            class="hr-filter-select"
            hide-details
            @update:model-value="applyFilters"
          />
        </div>
      </template>
    </AppPageHeader>

    <div class="hr-dash__cards mb-6">
      <VCard v-for="c in statCards" :key="c.label" border flat class="overflow-hidden">
        <component :is="c.href ? Link : 'div'" :href="c.href" class="hr-dash__link pa-4">
          <div class="d-flex align-center gap-3">
            <VAvatar :color="ink(c.color)" variant="tonal" rounded="lg" size="44" aria-hidden="true">
              <VIcon :icon="c.icon" size="24" />
            </VAvatar>
            <span class="text-body-2 font-weight-medium text-medium-emphasis">{{ c.label }}</span>
          </div>
          <div class="hr-dash__value my-2">
            {{ num(c.value) }}
          </div>
          <div class="text-caption text-medium-emphasis">
            {{ c.hint }}
          </div>
        </component>
      </VCard>
    </div>

    <VRow class="hr-dash__row">
      <!-- Attendance -->
      <VCol cols="12" lg="4">
        <VCard border flat class="h-100">
          <VCardText class="pa-5">
            <h2 class="hr-dash__title">
              <VIcon icon="tabler-chart-donut" aria-hidden="true" /> الحضور اليوم
              <Link v-if="link('attendance', '/hr/attendance')" href="/hr/attendance" class="hr-dash__more" aria-label="عرض الكل: الحضور">
                عرض الكل <VIcon icon="tabler-chevron-left" size="16" aria-hidden="true" />
              </Link>
            </h2>
            <template v-if="todayTotal">
              <VueApexCharts type="donut" height="200" :options="donutOptions" :series="todaySlices.map(s => s.count)" />
              <div v-for="s in todaySlices" :key="s.label" class="d-flex align-center gap-2 text-body-2 mt-2">
                <VIcon icon="tabler-point-filled" :color="s.color" aria-hidden="true" />
                <span class="flex-grow-1">{{ s.label }}</span>
                <strong>{{ num(s.count) }}</strong>
                <span class="text-medium-emphasis">({{ share(s.count, todayTotal) }}%)</span>
              </div>
              <div class="d-flex justify-space-between text-body-2 mt-2">
                <span>متأخرون <strong>{{ num(as.today_late) }}</strong></span>
                <span>انصراف مبكر <strong>{{ num(as.today_early_leave) }}</strong></span>
              </div>
            </template>
            <DsEmptyState v-else compact title="لا يوجد موظفون نشطون ولا حضور اليوم" icon="tabler-clock" />

            <VDivider class="my-4" />
            <div class="d-flex justify-space-between text-body-2 mb-1">
              <span class="font-weight-medium">نسبة الحضور من سجلات {{ period ? 'الفترة المختارة' : 'الشهر الحالي' }}</span>
              <strong>{{ num(Number(as.attendance_rate)) }}%</strong>
            </div>
            <VProgressLinear :model-value="as.attendance_rate" :color="attendanceRateColor" height="8" rounded aria-hidden="true" />
          </VCardText>
        </VCard>
      </VCol>

      <!-- Top Performers -->
      <VCol cols="12" lg="8">
        <VCard border flat class="h-100">
          <VCardText class="pa-5">
            <h2 class="hr-dash__title">
              <VIcon icon="tabler-trophy" aria-hidden="true" /> الأفضل أداءً
            </h2>
            <VTable v-if="top_performers?.length" v-mobile-cards class="hr-dash__table no-sticky-actions-col">
              <thead><tr><th>#</th><th>الكود</th><th>الموظف</th><th>الموبايل</th><th>القسم</th><th>التقدير</th><th>الدرجة</th></tr></thead>
              <tbody>
                <tr v-for="(p, idx) in top_performers" :key="p.user_id">
                  <td>{{ idx + 1 }}</td>
                  <td>{{ p.employee_code || '—' }}</td>
                  <td class="font-weight-medium">
                    <Link v-if="link('employees', `/hr/employees/${p.user_id}`)" :href="`/hr/employees/${p.user_id}`" class="hr-dash__name">
                      {{ p.name }}
                    </Link>
                    <template v-else>
                      {{ p.name }}
                    </template>
                    <div v-if="p.email" class="text-caption text-medium-emphasis">{{ p.email }}</div>
                  </td>
                  <td><bdi dir="ltr">{{ p.phone || '—' }}</bdi></td>
                  <td>{{ p.department }}</td>
                  <td>
                    <VChip size="small" :color="gradeColor(p.grade)" variant="tonal">
                      {{ p.grade }}
                    </VChip>
                  </td>
                  <td>{{ num(p.score) }}</td>
                </tr>
              </tbody>
            </VTable>
            <DsEmptyState
              v-else
              compact
              title="لا توجد بيانات أداء"
              description="لا توجد بيانات ترتيب للموظفين في الفترة الحالية."
              icon="tabler-trophy"
            />
          </VCardText>
        </VCard>
      </VCol>

      <!-- Leaves -->
      <VCol cols="12" md="6">
        <VCard border flat class="h-100">
          <VCardText class="pa-5">
            <h2 class="hr-dash__title">
              <VIcon icon="tabler-calendar-off" aria-hidden="true" /> الإجازات
              <Link v-if="link('leaves', '/hr/leaves')" href="/hr/leaves" class="hr-dash__more" aria-label="عرض الكل: الإجازات">
                عرض الكل <VIcon icon="tabler-chevron-left" size="16" aria-hidden="true" />
              </Link>
            </h2>
            <div class="hr-dash__metrics">
              <div>
                <p class="text-caption text-medium-emphasis mb-1">
                  قيد الانتظار
                </p>
                <p class="hr-dash__value text-warning mb-0">
                  {{ num(ls.pending) }}
                </p>
              </div>
              <div>
                <p class="text-caption text-medium-emphasis mb-1">
                  معتمدة هذا الشهر
                </p>
                <p class="hr-dash__value text-success mb-0">
                  {{ num(ls.approved_this_month) }}
                </p>
              </div>
              <div>
                <p class="text-caption text-medium-emphasis mb-1">
                  أيام مستهلكة
                </p>
                <p class="hr-dash__value mb-0">
                  {{ num(Number(ls.total_days_taken)) }}
                </p>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Permission requests -->
      <VCol cols="12" md="6">
        <VCard border flat class="h-100">
          <VCardText class="pa-5">
            <h2 class="hr-dash__title">
              <VIcon icon="tabler-key" aria-hidden="true" /> طلبات الإذن
              <Link v-if="link('permission_requests', '/hr/permission-requests')" href="/hr/permission-requests" class="hr-dash__more" aria-label="عرض الكل: طلبات الإذن">
                عرض الكل <VIcon icon="tabler-chevron-left" size="16" aria-hidden="true" />
              </Link>
            </h2>
            <div class="hr-dash__metrics">
              <div>
                <p class="text-caption text-medium-emphasis mb-1">
                  قيد الانتظار
                </p>
                <p class="hr-dash__value text-warning mb-0">
                  {{ num(ps.pending) }}
                </p>
              </div>
              <div>
                <p class="text-caption text-medium-emphasis mb-1">
                  معتمدة اليوم
                </p>
                <p class="hr-dash__value text-success mb-0">
                  {{ num(ps.approved_today) }}
                </p>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Recent Activities -->
      <VCol v-if="current_user?.is_admin" cols="12">
        <VCard border flat>
          <VCardText class="pa-5">
            <h2 class="hr-dash__title">
              <VIcon icon="tabler-activity" aria-hidden="true" /> آخر النشاط
            </h2>
            <template v-if="recent_activities?.length">
              <div v-for="(act, idx) in recent_activities" :key="idx" class="d-flex align-center gap-3 py-2">
                <VAvatar :color="act.type === 'leave' ? 'warning' : 'info'" variant="tonal" size="36" aria-hidden="true">
                  <VIcon :icon="act.type === 'leave' ? 'tabler-calendar-off' : 'tabler-key'" size="18" />
                </VAvatar>
                <div class="flex-grow-1 min-w-0">
                  <div class="text-body-2 font-weight-medium">
                    {{ act.message }}
                  </div>
                  <div class="text-caption text-medium-emphasis">
                    {{ formatDateTime(act.created_at) }}
                  </div>
                </div>
                <VChip size="small" :color="activityStatusColor(act.status)" variant="tonal" class="flex-shrink-0">
                  {{ activityStatusLabel(act.status) }}
                </VChip>
              </div>
            </template>
            <DsEmptyState
              v-else
              compact
              title="لا يوجد نشاط حديث"
              description="ستظهر هنا أحدث طلبات الإجازات والأذونات."
              icon="tabler-activity"
            />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Quick Links -->
    <template v-if="quickLinks.length">
      <h2 class="hr-dash__title mt-6">
        أقسام الموارد البشرية
      </h2>
      <div class="hr-dash__cards">
        <VCard v-for="l in quickLinks" :key="l.to" border flat class="overflow-hidden">
          <Link :href="l.to" class="hr-dash__link pa-4">
            <div class="d-flex align-center gap-3">
              <VAvatar :color="ink(l.color)" variant="tonal" rounded="lg" size="36" aria-hidden="true">
                <VIcon :icon="l.icon" size="20" />
              </VAvatar>
              <span class="font-weight-medium">{{ l.label }}</span>
            </div>
          </Link>
        </VCard>
      </div>
    </template>
  </div>
</template>

<style scoped>
/* نفس أنماط لوحة التحكم الرئيسية (pages/dashboards/crm.vue) */
.hr-dashboard { display: block; }
.hr-dashboard .hr-dash__row.v-row { margin-inline: -12px; max-width: none; }
.hr-filter-select { flex: 1 1 160px; max-width: 220px; }
.hr-dash__cards { display: grid; gap: 16px; grid-template-columns: repeat(auto-fit, minmax(min(100%, 185px), 1fr)); }
.hr-dash__link { display: block; block-size: 100%; color: inherit; text-decoration: none; }
a.hr-dash__link:hover { background: rgba(var(--v-theme-on-surface), 0.04); }
.hr-dash__more { display: inline-flex; align-items: center; gap: 4px; min-block-size: 32px; margin-inline-start: auto; color: inherit; font-size: 0.8125rem; font-weight: 500; opacity: 0.8; text-decoration: none; white-space: nowrap; }
.hr-dash__more:hover { opacity: 1; text-decoration: underline; }
.hr-dash__name { color: inherit; }
a.hr-dash__link:focus-visible, .hr-dash__more:focus-visible { outline: 2px solid currentColor; outline-offset: -2px; }
.hr-dash__value { font-size: 1.625rem; font-weight: 700; line-height: 1.3; font-variant-numeric: tabular-nums; }
.hr-dash__title { display: flex; align-items: center; gap: 8px; margin-block-end: 16px; font-size: 1.0625rem; font-weight: 700; }
.hr-dash__metrics { display: grid; gap: 16px; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); }
.hr-dash__table.v-table :deep(th) { font-weight: 700; white-space: nowrap; background: transparent !important; }
.hr-dash__table :deep(th), .hr-dash__table :deep(td) { text-align: start !important; }
@media (min-width: 600px) {
  .hr-dash__table.v-table :deep(.v-table__wrapper > table) { inline-size: 100%; min-inline-size: 100%; }
  .hr-dash__table.v-table :deep(th), .hr-dash__table.v-table :deep(td) { padding-inline: 8px !important; }
}
@media (max-width: 599px) {
  .hr-filter-select { max-width: none; }
  .hr-dashboard .hr-dash__cards > .v-card.v-card { margin-block-start: 0; }
  .hr-dash__cards { gap: 12px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .hr-dash__value { font-size: 1.25rem; }
}
</style>
