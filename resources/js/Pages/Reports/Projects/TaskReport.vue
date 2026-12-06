<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useDisplay, useTheme } from 'vuetify'
import VueApexCharts from '@/shims/SafeVueApexCharts.vue'
import ReportApplyFiltersButton from '@/components/reports/ReportApplyFiltersButton.vue'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import {
  buildReportBarOptions,
  buildReportDonutOptions,
  buildReportHorizontalBarOptions,
  buildReportStackedHorizontalBarOptions,
} from '@/utils/reportCharts'

const props = defineProps<{
  data: {
    start_date: string | null
    end_date: string | null
    total_tasks: number
    overdue_count?: number
    by_status: Array<{ status: string; count: number }>
    by_priority: Array<{ priority: string; count: number }>
    by_project: Array<{ project_name: string; count: number; completed: number }>
    tasks: Array<any>
  }
  projects: Array<{ id: number; name: string }>
  employees: Array<{ id: number; name: string }>
  filters: {
    start_date?: string
    end_date?: string
    project_id?: string
    assigned_to?: string
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()
const display = useDisplay()

const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')
const selectedProject = ref(props.filters?.project_id || '')
const selectedEmployee = ref(props.filters?.assigned_to || '')

function applyFilters() {
  router.get('/reports/projects/tasks', {
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    project_id: selectedProject.value || undefined,
    assigned_to: selectedEmployee.value || undefined,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    todo: 'قيد الانتظار',
    in_progress: 'قيد التنفيذ',
    review: 'قيد المراجعة',
    completed: 'مكتملة',
    cancelled: 'ملغاة',
  }
  return labels[status] || 'غير محدد'
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    todo: 'warning',
    in_progress: 'info',
    review: 'secondary',
    completed: 'success',
    cancelled: 'error',
  }
  return colors[status] || 'default'
}

function getPriorityLabel(priority: string) {
  const labels: Record<string, string> = {
    low: 'منخفضة',
    medium: 'متوسطة',
    high: 'عالية',
    urgent: 'عاجلة',
  }
  return labels[priority] || priority
}

function getPriorityColor(priority: string) {
  const colors: Record<string, string> = {
    low: 'secondary',
    medium: 'info',
    high: 'warning',
    urgent: 'error',
  }
  return colors[priority] || 'default'
}

const projectOptions = computed(() => {
  const options = [{ title: 'الكل', value: '' }]
  props.projects.forEach((project) => {
    options.push({ title: project.name, value: project.id.toString() })
  })
  return options
})

const employeeOptions = computed(() => {
  const options = [{ title: 'الكل', value: '' }]
  props.employees.forEach((emp) => {
    options.push({ title: emp.name, value: emp.id.toString() })
  })
  return options
})

const completedTasks = computed(() => dataByStatusCount.value.completed)
const inProgressTasks = computed(() => dataByStatusCount.value.in_progress)

/** احتساب متأخر من الخادم (سريع)؛ احتياطي للبيانات القديمة بدون overdue_count */
const overdueTasksClientFallback = computed(() => {
  const now = new Date()
  return props.data.tasks.filter(
    task =>
      task.status !== 'completed'
      && task.status !== 'cancelled'
      && task.due_date
      && new Date(task.due_date) < now,
  ).length
})

const overdueCount = computed(() =>
  typeof props.data.overdue_count === 'number'
    ? props.data.overdue_count
    : overdueTasksClientFallback.value,
)

const completionRatePct = computed(() => {
  const total = props.data.total_tasks
  if (!total)
    return 0
  return Math.min(100, Math.round((completedTasks.value / total) * 100))
})

const dataByStatusCount = computed(() => {
  const defaultCounts = {
    completed: 0,
    in_progress: 0,
    review: 0,
    todo: 0,
    cancelled: 0,
  }

  props.data.by_status.forEach(({ status, count }) => {
    if (status in defaultCounts)
      defaultCounts[status as keyof typeof defaultCounts] = count
  })

  return defaultCounts
})

const statusChartSeries = computed(() => props.data.by_status.map(s => s.count))
const statusChartOptions = computed(() => ({
  ...buildReportDonutOptions(
    vuetifyTheme.current.value,
    props.data.by_status.map(s => getStatusLabel(s.status)),
  ),
}))

const priorityChartSeries = computed(() => [{
  name: 'عدد المهام',
  data: props.data.by_priority.map(p => p.count),
}])
const priorityChartOptions = computed(() =>
  buildReportBarOptions(props.data.by_priority.map(p => getPriorityLabel(p.priority))),
)

const projectBarSlice = computed(() =>
  [...props.data.by_project].sort((a, b) => b.count - a.count).slice(0, 12),
)
const projectBarSeries = computed(() => [
  { name: 'عدد المهام', data: projectBarSlice.value.map(p => p.count) },
])
const projectBarOptions = computed(() =>
  buildReportHorizontalBarOptions(
    vuetifyTheme.current.value,
    projectBarSlice.value.map(p =>
      p.project_name.length > 30 ? `${p.project_name.slice(0, 30)}…` : p.project_name,
    ),
  ),
)
const projectChartHeight = computed(() =>
  Math.min(520, Math.max(240, projectBarSlice.value.length * 40 + 100)),
)

const projectStackSlice = computed(() =>
  [...props.data.by_project].sort((a, b) => b.count - a.count).slice(0, 8),
)
const projectStackSeries = computed(() => [
  {
    name: 'مكتملة',
    data: projectStackSlice.value.map(p => p.completed),
  },
  {
    name: 'غير مكتملة',
    data: projectStackSlice.value.map(p => Math.max(0, p.count - p.completed)),
  },
])
const projectStackOptions = computed(() =>
  buildReportStackedHorizontalBarOptions(
    vuetifyTheme.current.value,
    projectStackSlice.value.map(p =>
      p.project_name.length > 28 ? `${p.project_name.slice(0, 28)}…` : p.project_name,
    ),
  ),
)
const projectStackHeight = computed(() =>
  Math.min(420, Math.max(200, projectStackSlice.value.length * 44 + 120)),
)

const donutChartHeight = computed(() => (display.xs.value ? 240 : 280))
const barChartHeight = computed(() => (display.xs.value ? 260 : 280))

const projectTableItems = computed(() =>
  props.data.by_project.map((p, index) => ({
    id: `${index}-${p.project_name}`,
    ...p,
    open_count: Math.max(0, p.count - p.completed),
    completion_pct: p.count > 0 ? Math.round((p.completed / p.count) * 100) : 0,
  })),
)

const projectTableHeaders = [
  { title: 'المشروع', key: 'project_name', align: 'start' as const },
  { title: 'الإجمالي', key: 'count', align: 'end' as const },
  { title: 'مكتملة', key: 'completed', align: 'end' as const },
  { title: 'غير مكتملة', key: 'open_count', align: 'end' as const },
  { title: 'نسبة الإنجاز', key: 'completion_pct', align: 'center' as const },
]

const taskTableHeaders = [
  { title: 'عنوان المهمة', key: 'title' },
  { title: 'المشروع', key: 'project_name' },
  { title: 'المسؤول', key: 'assigned_to' },
  { title: 'الحالة', key: 'status' },
  { title: 'الأولوية', key: 'priority' },
  { title: 'تاريخ الاستحقاق', key: 'due_date' },
]
</script>

<template>
  <Head :title="t('Task Report')" />

  <div class="index-page-layout reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="reports-page-card">
          <ReportPageToolbar title="تقرير المهام" />

          <VDivider />

          <VCardText>
            <!-- Filters -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="startDate"
                  label="من تاريخ"
                  density="compact"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="endDate"
                  label="إلى تاريخ"
                  density="compact"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppSelect
                  v-model="selectedProject"
                  :items="projectOptions"
                  label="المشروع"
                  density="compact"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppSelect
                  v-model="selectedEmployee"
                  :items="employeeOptions"
                  label="المسؤول"
                  density="compact"
                />
              </VCol>
              <VCol
                cols="12"
                md="12"
                class="d-flex flex-wrap gap-2"
              >
                <ReportApplyFiltersButton @apply="applyFilters" />
              </VCol>
            </VRow>

            <!-- Summary Cards -->
            <VRow class="mb-4 report-kpi-row">
              <VCol
                cols="12"
                sm="6"
                lg="4"
              >
                <VCard
                  variant="tonal"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1">
                      {{ props.data.total_tasks }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي المهام
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="4"
              >
                <VCard
                  variant="tonal"
                  color="success"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-success">
                      {{ completedTasks }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      مهام مكتملة
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="4"
              >
                <VCard
                  variant="tonal"
                  color="info"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-info">
                      {{ inProgressTasks }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      مهام قيد التنفيذ
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="4"
              >
                <VCard
                  variant="tonal"
                  color="error"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-error">
                      {{ overdueCount }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      مهام متأخرة
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="4"
              >
                <VCard
                  variant="tonal"
                  color="primary"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-primary">
                      {{ completionRatePct }}%
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      معدل الإنجاز (مكتمل / إجمالي)
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Charts -->
            <VRow class="mb-4">
              <VCol cols="12" md="6">
                <VCard variant="outlined" class="report-chart-card h-100">
                  <VCardTitle>التوزيع حسب الحالة</VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="donut"
                      :height="donutChartHeight"
                      :options="statusChartOptions"
                      :series="statusChartSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
              <VCol cols="12" md="6">
                <VCard variant="outlined" class="report-chart-card h-100">
                  <VCardTitle>التوزيع حسب الأولوية</VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="barChartHeight"
                      :options="priorityChartOptions"
                      :series="priorityChartSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Projects volume (horizontal — قراءة أفضل للأسماء الطويلة) -->
            <VRow
              v-if="projectBarSlice.length"
              class="mb-4"
            >
              <VCol cols="12">
                <VCard variant="outlined" class="report-chart-card">
                  <VCardTitle>حجم المهام حسب المشروع (أعلى {{ projectBarSlice.length }})</VCardTitle>
                  <VCardSubtitle class="text-body-2 text-medium-emphasis">
                    يشمل كل المشاريع ضمن الفلاتر الحالية
                  </VCardSubtitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="projectChartHeight"
                      :options="projectBarOptions"
                      :series="projectBarSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- إنجاز حسب المشروع (مكدّس نسبي) -->
            <VRow
              v-if="projectStackSlice.length"
              class="mb-4"
            >
              <VCol cols="12">
                <VCard variant="outlined" class="report-chart-card">
                  <VCardTitle>نسبة الإنجاز حسب المشروع (أعلى {{ projectStackSlice.length }})</VCardTitle>
                  <VCardSubtitle class="text-body-2 text-medium-emphasis">
                    مكتملة مقابل غير مكتملة — 100% لكل شريط
                  </VCardSubtitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="projectStackHeight"
                      :options="projectStackOptions"
                      :series="projectStackSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- By Project -->
            <VRow class="mb-4">
              <VCol cols="12">
                <VCard variant="outlined" class="report-chart-card">
                  <VCardTitle>التوزيع حسب المشروع</VCardTitle>
                  <VDivider />
                  <VCardText class="pa-0 pa-sm-2">
                    <VDataTable
                      :headers="projectTableHeaders"
                      :items="projectTableItems"
                      item-value="id"
                      class="no-sticky-actions-col"
                      density="comfortable"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                    >
                      <template #item.completed="{ item }">
                        <VChip color="success" size="small" variant="tonal">
                          {{ item.completed }}
                        </VChip>
                      </template>
                      <template #item.open_count="{ item }">
                        <VChip color="info" size="small" variant="tonal">
                          {{ item.open_count }}
                        </VChip>
                      </template>
                      <template #item.completion_pct="{ item }">
                        <VChip
                          :color="item.completion_pct >= 80 ? 'success' : item.completion_pct >= 50 ? 'warning' : 'error'"
                          size="small"
                          variant="tonal"
                        >
                          {{ item.completion_pct }}%
                        </VChip>
                      </template>
                    </VDataTable>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Tasks List -->
            <VRow>
              <VCol cols="12">
                <VCard variant="outlined" class="report-chart-card">
                  <VCardTitle>قائمة المهام</VCardTitle>
                  <VDivider />
                  <VCardText class="pa-0 pa-sm-2">
                    <VDataTable
                      :headers="taskTableHeaders"
                      :items="props.data.tasks"
                      class="no-sticky-actions-col"
                      density="comfortable"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                    >
                      <template #item.status="{ item }">
                        <VChip
                          :color="getStatusColor(item.status)"
                          size="small"
                          variant="tonal"
                        >
                          {{ getStatusLabel(item.status) }}
                        </VChip>
                      </template>
                      <template #item.priority="{ item }">
                        <VChip
                          :color="getPriorityColor(item.priority)"
                          size="small"
                          variant="tonal"
                        >
                          {{ getPriorityLabel(item.priority) }}
                        </VChip>
                      </template>
                    </VDataTable>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
.reports-page-layout {
  min-width: 0;
}

.reports-page-card {
  border-radius: 12px;
}
</style>
