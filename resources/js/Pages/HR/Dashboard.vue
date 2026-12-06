<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'
import { formatDateTime } from '@/utils/date'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import AppSelect from '@/@core/components/app-form-elements/AppSelect.vue'

const { displayName, logoUrl } = useBranding()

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

/** بطاقات الإحصائيات الرئيسية — قابلة للنقر للانتقال لقائمة الموظفين */
const statCards = computed(() => [
  { label: 'إجمالي الموظفين', value: es.value.total, icon: 'tabler-users', modifier: 'primary', to: '/hr/employees' },
  { label: 'نشطون', value: es.value.active, icon: 'tabler-circle-check', modifier: 'success', to: '/hr/employees?status=active' },
  { label: 'غير نشطين', value: es.value.inactive, icon: 'tabler-user-minus', modifier: 'warning', to: '/hr/employees?status=inactive' },
  { label: 'جدد هذا الشهر', value: es.value.new_this_month, icon: 'tabler-user-plus', modifier: 'info', to: '/hr/employees' },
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

const rankColors = ['warning', 'secondary', 'primary', 'primary', 'primary']
</script>

<template>
  <Head :title="`لوحة الموارد البشرية | ${displayName}`" />
  <div class="hr-dashboard" dir="rtl">
    <!-- Flash messages -->
    <VAlert v-if="$page.props.flash?.success" type="success" variant="tonal" closable class="mb-4">
      {{ $page.props.flash.success }}
    </VAlert>
    <VAlert v-if="$page.props.flash?.error" type="error" variant="tonal" closable class="mb-4">
      {{ $page.props.flash.error }}
    </VAlert>

    <!-- Page Header -->
    <AppPageHeader
      variant="gradient"
      title="لوحة الموارد البشرية"
      subtitle="نظرة شاملة على الموظفين، الحضور، الإجازات والأداء"
      icon="tabler-users"
      class="mb-4 mb-md-6"
    >
      <template #actions>
        <div class="hr-header-actions d-flex flex-wrap gap-2 align-center">
          <AppSelect
            v-model="period"
            :items="periodOptions"
            density="compact"
            placeholder="الفترة"
            class="hr-filter-select"
            hide-details
            @update:model-value="applyFilters"
          />
          <AppSelect
            v-model="departmentId"
            :items="[{ title: 'كل الأقسام', value: '' }, ...(departments || []).map(d => ({ title: d.name, value: String(d.id) }))]"
            density="compact"
            placeholder="القسم"
            class="hr-filter-select hr-filter-select--wide"
            hide-details
            @update:model-value="applyFilters"
          />
          <VBtn
            icon
            size="small"
            variant="tonal"
            color="white"
            :rounded="true"
            @click="applyFilters"
          >
            <VIcon icon="tabler-refresh" size="18" />
            <VTooltip activator="parent" location="bottom">تحديث</VTooltip>
          </VBtn>
        </div>
      </template>
    </AppPageHeader>

    <!-- Employee Stats Row -->
    <VRow class="mb-2 hr-stats-row hr-stats-row--scroll">
      <VCol v-for="stat in statCards" :key="stat.label" cols="6" sm="3">
        <VCard
          class="hr-stat-card h-100"
          :class="`hr-stat-card--${stat.modifier}`"
          elevation="0"
          @click="router.visit(stat.to)"
        >
          <VCardText class="pa-3 pa-sm-4">
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-85 text-truncate">{{ stat.label }}</p>
                <h3 class="text-h5 text-sm-h4 font-weight-bold mb-0">{{ stat.value }}</h3>
              </div>
              <div class="hr-stat-icon"><VIcon :icon="stat.icon" size="28" /></div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Quick Links -->
    <VCard v-if="quickLinks.length" class="hr-section-card mb-4" elevation="0">
      <VCardText class="pa-3 pa-sm-4">
        <div class="hr-quick-links">
          <Link
            v-for="link in quickLinks"
            :key="link.to"
            :href="link.to"
            class="hr-quick-link"
          >
            <VAvatar :color="link.color" variant="tonal" size="42" rounded="lg">
              <VIcon :icon="link.icon" size="22" />
            </VAvatar>
            <span class="hr-quick-link__label">{{ link.label }}</span>
          </Link>
        </div>
      </VCardText>
    </VCard>

    <VRow class="mb-4">
      <!-- Attendance Card -->
      <VCol cols="12">
        <VCard class="hr-section-card" elevation="0">
          <VCardItem class="pb-2">
            <template #prepend>
              <VAvatar color="success" variant="tonal" size="40" rounded="lg">
                <VIcon icon="tabler-clock" size="22" />
              </VAvatar>
            </template>
            <VCardTitle class="text-subtitle-1 font-weight-bold">الحضور اليوم</VCardTitle>
            <template #append>
              <VBtn variant="text" size="small" color="primary" class="text-none" @click="router.visit('/hr/attendance')">
                عرض الكل <VIcon icon="tabler-arrow-left" end size="16" />
              </VBtn>
            </template>
          </VCardItem>
          <VCardText class="pt-1">
            <VRow>
              <VCol cols="6" sm="3">
                <div class="hr-attend-metric">
                  <span class="hr-attend-metric__dot hr-attend-metric__dot--success" />
                  <div>
                    <p class="text-caption text-medium-emphasis mb-1">حاضرون</p>
                    <p class="text-h6 font-weight-bold text-success mb-0">{{ as.today_present }}</p>
                  </div>
                </div>
              </VCol>
              <VCol cols="6" sm="3">
                <div class="hr-attend-metric">
                  <span class="hr-attend-metric__dot hr-attend-metric__dot--error" />
                  <div>
                    <p class="text-caption text-medium-emphasis mb-1">غائبون</p>
                    <p class="text-h6 font-weight-bold text-error mb-0">{{ as.today_absent }}</p>
                  </div>
                </div>
              </VCol>
              <VCol cols="6" sm="3">
                <div class="hr-attend-metric">
                  <span class="hr-attend-metric__dot hr-attend-metric__dot--warning" />
                  <div>
                    <p class="text-caption text-medium-emphasis mb-1">متأخرون</p>
                    <p class="text-h6 font-weight-bold text-warning mb-0">{{ as.today_late }}</p>
                  </div>
                </div>
              </VCol>
              <VCol cols="6" sm="3">
                <div class="hr-attend-metric">
                  <span class="hr-attend-metric__dot hr-attend-metric__dot--info" />
                  <div>
                    <p class="text-caption text-medium-emphasis mb-1">انصراف مبكر</p>
                    <p class="text-h6 font-weight-bold text-info mb-0">{{ as.today_early_leave }}</p>
                  </div>
                </div>
              </VCol>
              <VCol cols="12">
                <div class="d-flex align-center gap-3 mt-1">
                  <span class="text-caption text-medium-emphasis text-no-wrap">نسبة الحضور</span>
                  <VProgressLinear
                    :model-value="as.attendance_rate"
                    :color="attendanceRateColor"
                    height="8"
                    rounded
                    class="flex-grow-1"
                  />
                  <span class="text-body-2 font-weight-bold text-no-wrap" :class="`text-${attendanceRateColor}`">
                    {{ Number(as.attendance_rate).toFixed(1) }}%
                  </span>
                </div>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Leave & Permission -->
      <VCol cols="12" md="6">
        <VCard class="hr-section-card h-100" elevation="0">
          <VCardItem class="pb-2">
            <template #prepend>
              <VAvatar color="warning" variant="tonal" size="40" rounded="lg">
                <VIcon icon="tabler-calendar-off" size="22" />
              </VAvatar>
            </template>
            <VCardTitle class="text-subtitle-1 font-weight-bold">الإجازات</VCardTitle>
            <template #append>
              <VBtn variant="text" size="small" color="primary" class="text-none" @click="router.visit('/hr/leaves')">
                عرض الكل <VIcon icon="tabler-arrow-left" end size="16" />
              </VBtn>
            </template>
          </VCardItem>
          <VCardText>
            <div class="d-flex gap-4 flex-wrap">
              <div class="hr-mini-stat">
                <p class="text-caption text-medium-emphasis mb-1">قيد الانتظار</p>
                <p class="text-h5 font-weight-bold text-warning mb-0">{{ ls.pending }}</p>
              </div>
              <VDivider vertical class="my-2" />
              <div class="hr-mini-stat">
                <p class="text-caption text-medium-emphasis mb-1">معتمدة هذا الشهر</p>
                <p class="text-h5 font-weight-bold text-success mb-0">{{ ls.approved_this_month }}</p>
              </div>
              <VDivider vertical class="my-2" />
              <div class="hr-mini-stat">
                <p class="text-caption text-medium-emphasis mb-1">أيام مستهلكة</p>
                <p class="text-h5 font-weight-bold mb-0">{{ ls.total_days_taken }}</p>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" md="6">
        <VCard class="hr-section-card h-100" elevation="0">
          <VCardItem class="pb-2">
            <template #prepend>
              <VAvatar color="info" variant="tonal" size="40" rounded="lg">
                <VIcon icon="tabler-key" size="22" />
              </VAvatar>
            </template>
            <VCardTitle class="text-subtitle-1 font-weight-bold">طلبات الإذن</VCardTitle>
            <template #append>
              <VBtn variant="text" size="small" color="primary" class="text-none" @click="router.visit('/hr/permission-requests')">
                عرض الكل <VIcon icon="tabler-arrow-left" end size="16" />
              </VBtn>
            </template>
          </VCardItem>
          <VCardText>
            <div class="d-flex gap-4 flex-wrap">
              <div class="hr-mini-stat">
                <p class="text-caption text-medium-emphasis mb-1">قيد الانتظار</p>
                <p class="text-h5 font-weight-bold text-warning mb-0">{{ ps.pending }}</p>
              </div>
              <VDivider vertical class="my-2" />
              <div class="hr-mini-stat">
                <p class="text-caption text-medium-emphasis mb-1">معتمدة اليوم</p>
                <p class="text-h5 font-weight-bold text-success mb-0">{{ ps.approved_today }}</p>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Recent Activities -->
      <VCol v-if="current_user?.is_admin" cols="12" md="6">
        <VCard class="hr-section-card h-100" elevation="0">
          <VCardItem class="pb-2">
            <template #prepend>
              <VAvatar color="secondary" variant="tonal" size="40" rounded="lg">
                <VIcon icon="tabler-activity" size="22" />
              </VAvatar>
            </template>
            <VCardTitle class="text-subtitle-1 font-weight-bold">آخر النشاط</VCardTitle>
          </VCardItem>
          <VCardText class="pt-1">
            <VList v-if="recent_activities?.length" density="compact" class="pa-0 bg-transparent">
              <VListItem
                v-for="(act, idx) in recent_activities"
                :key="idx"
                class="px-0 py-2"
              >
                <template #prepend>
                  <VChip
                    size="x-small"
                    :color="activityStatusColor(act.status)"
                    variant="tonal"
                    class="me-2 flex-shrink-0"
                  >
                    {{ activityStatusLabel(act.status) }}
                  </VChip>
                </template>
                <VListItemTitle class="text-body-2 text-wrap">
                  {{ act.message }}
                </VListItemTitle>
                <VListItemSubtitle class="text-caption mt-0.5">
                  {{ formatDateTime(act.created_at) }}
                </VListItemSubtitle>
              </VListItem>
            </VList>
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

      <!-- Top Performers -->
      <VCol cols="12" md="6">
        <VCard class="hr-section-card h-100" elevation="0">
          <VCardItem class="pb-2">
            <template #prepend>
              <VAvatar color="primary" variant="tonal" size="40" rounded="lg">
                <VIcon icon="tabler-trophy" size="22" />
              </VAvatar>
            </template>
            <VCardTitle class="text-subtitle-1 font-weight-bold">الأفضل أداءً</VCardTitle>
          </VCardItem>
          <VCardText class="pt-1">
            <VList v-if="top_performers?.length" density="compact" class="pa-0 bg-transparent">
              <VListItem
                v-for="(p, idx) in top_performers"
                :key="p.user_id"
                class="px-0 py-2 performer-item"
                rounded="lg"
                @click="router.visit(`/hr/employees/${p.user_id}`)"
              >
                <template #prepend>
                  <VAvatar
                    size="36"
                    :color="rankColors[idx] || 'primary'"
                    variant="tonal"
                    class="me-3 flex-shrink-0"
                  >
                    <span class="text-body-2 font-weight-bold">{{ idx + 1 }}</span>
                  </VAvatar>
                </template>
                <VListItemTitle class="text-body-2 font-weight-medium">{{ p.name }}</VListItemTitle>
                <VListItemSubtitle class="text-caption">
                  {{ p.department }} ·
                  <VChip size="x-small" :color="gradeColor(p.grade)" variant="tonal">{{ p.grade }}</VChip>
                </VListItemSubtitle>
                <template #append>
                  <span class="text-caption font-weight-bold text-primary">{{ p.score }}</span>
                </template>
              </VListItem>
            </VList>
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
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.hr-dashboard {
  width: 100%;
  padding-bottom: 2rem;
}

.hr-header-actions {
  @media (max-width: 599px) {
    width: 100%;
    .hr-filter-select { min-width: 0; flex: 1; }
  }
}

.hr-filter-select {
  min-width: 120px;
  max-width: 160px;

  &--wide { max-width: 200px; }

  @media (max-width: 599px) {
    max-width: 100%;
  }
}

/* Stats row */
.hr-stats-row { --v-row-gutter: 12px; }

@media (max-width: 919px) {
  .hr-stats-row--scroll {
    flex-wrap: nowrap !important;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scroll-snap-type: x mandatory;
    scrollbar-width: thin;
    margin-inline: -6px;
    padding-inline: 6px 10px;
    padding-bottom: 8px;

    & > .v-col {
      flex: 0 0 auto !important;
      width: min(44vw, 164px) !important;
      max-width: none !important;
      scroll-snap-align: start;
    }
  }
}

/* Stat cards */
.hr-stat-card {
  border-radius: 14px !important;
  overflow: hidden;
  border: none !important;
  color: #fff !important;
  cursor: pointer;
  transition: transform 0.2s ease, box-shadow 0.2s ease;

  &:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(0,0,0,0.14) !important;
  }

  .text-overline { color: rgba(255,255,255,0.85) !important; }

  &--primary { background: linear-gradient(135deg, rgb(var(--v-theme-primary)) 0%, rgba(var(--v-theme-primary),0.75) 100%) !important; }
  &--success { background: linear-gradient(135deg, #10b981 0%, #047857 100%) !important; }
  &--warning { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important; }
  &--info    { background: linear-gradient(135deg, #0ea5e9 0%, #0369a1 100%) !important; }
}

.hr-stat-icon {
  width: 48px; height: 48px;
  border-radius: 12px;
  background: rgba(255,255,255,0.2);
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
  color: #fff !important;
}

/* Quick links */
.hr-quick-links {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
  gap: 10px;

  @media (max-width: 599px) {
    grid-template-columns: repeat(2, 1fr);
  }
}

.hr-quick-link {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 12px;
  border-radius: 12px;
  border: 1px solid rgba(var(--v-border-color), 0.12);
  background: rgba(var(--v-theme-surface), 0.5);
  text-decoration: none;
  color: rgb(var(--v-theme-on-surface));
  transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
  min-width: 0;

  &:hover {
    transform: translateY(-2px);
    border-color: rgba(var(--v-theme-primary), 0.35);
    box-shadow: 0 6px 18px rgba(var(--v-theme-primary), 0.12);
  }

  &__label {
    font-size: 0.8rem;
    font-weight: 700;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
}

/* Section cards */
.hr-section-card {
  border-radius: 14px !important;
  border: 1px solid rgba(var(--v-border-color), 0.1) !important;
  box-shadow: 0 2px 14px rgba(15,23,42,0.04) !important;
  transition: box-shadow 0.2s ease;
  overflow: hidden;

  &:hover { box-shadow: 0 6px 24px rgba(15,23,42,0.07) !important; }
}

/* السيلكتور كاملاً داخل :global() — وإلا يُسقط Vue ما بعده ويصيب كل عناصر الدارك مود */
:global(.v-theme--dark .hr-section-card) {
  border-color: rgba(255, 255, 255, 0.06) !important;
  box-shadow: 0 2px 14px rgba(0, 0, 0, 0.2) !important;
}

/* Attendance metrics */
.hr-attend-metric {
  display: flex; align-items: center; gap: 0.75rem;
  padding-block: 0.5rem;
}

.hr-attend-metric__dot {
  width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0;
  &--success { background: #10b981; }
  &--error   { background: #ef4444; }
  &--warning { background: #f59e0b; }
  &--info    { background: #0ea5e9; }
}

/* Mini stats */
.hr-mini-stat {
  min-width: 80px;
  padding-block: 0.25rem;
}

/* Performer items */
.performer-item {
  border-radius: 10px;
  cursor: pointer;
  transition: background 0.15s ease;
  &:hover { background: rgba(var(--v-theme-on-surface), 0.04); }
}
</style>
