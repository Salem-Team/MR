<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useDisplay, useTheme } from 'vuetify'
import ReportApplyFiltersButton from '@/components/reports/ReportApplyFiltersButton.vue'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import VueApexCharts from '@/shims/SafeVueApexCharts.vue'
import { buildReportBarOptions, buildReportDonutOptions, buildReportHorizontalBarOptions } from '@/utils/reportCharts'

const props = defineProps<{
  data: {
    start_date: string | null
    end_date: string | null
    total_leaves: number
    by_type: Array<{ type: string; count: number; total_days: number }>
    by_status: Array<{ status: string; count: number }>
    by_department: Array<{ department_name: string; count: number; total_days: number }>
    leaves: Array<any>
  }
  departments: Array<{ id: number; name: string }>
  filters: {
    start_date?: string
    end_date?: string
    department_id?: string
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()
const display = useDisplay()

const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')
const selectedDepartment = ref(props.filters?.department_id || '')

function applyFilters() {
  router.get('/reports/hr/leaves', {
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    department_id: selectedDepartment.value || undefined,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    pending: 'قيد الانتظار',
    approved: 'موافق عليه',
    rejected: 'مرفوض',
    cancelled: 'ملغي',
  }
  return labels[status] || 'غير محدد'
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending: 'warning',
    approved: 'success',
    rejected: 'error',
    cancelled: 'secondary',
  }
  return colors[status] || 'default'
}

const departmentOptions = computed(() => {
  const options = [{ title: 'الكل', value: '' }]
  props.departments.forEach((dept) => {
    options.push({ title: dept.name, value: dept.id.toString() })
  })
  return options
})

const leaveStatusDonutSeries = computed(() => props.data.by_status.map(s => s.count))
const leaveStatusDonutOptions = computed(() =>
  buildReportDonutOptions(
    vuetifyTheme.current.value,
    props.data.by_status.map(s => getStatusLabel(s.status)),
  ),
)

const leaveTypeBarSlice = computed(() =>
  [...props.data.by_type].sort((a, b) => b.count - a.count).slice(0, 10),
)
const leaveTypeBarSeries = computed(() => [
  { name: 'طلبات', data: leaveTypeBarSlice.value.map(t => t.count) },
])
const leaveTypeBarOptions = computed(() =>
  buildReportBarOptions(
    leaveTypeBarSlice.value.map(t =>
      t.type && t.type.length > 24 ? `${t.type.slice(0, 24)}…` : (t.type || '—'),
    ),
  ),
)

const totalLeaveDays = computed(() =>
  props.data.by_type.reduce((sum, t) => sum + Number(t.total_days ?? 0), 0),
)

const leaveDeptSlice = computed(() =>
  [...props.data.by_department].sort((a, b) => b.count - a.count).slice(0, 10),
)
const leaveDeptBarSeries = computed(() => [
  { name: 'طلبات', data: leaveDeptSlice.value.map(d => d.count) },
])
const leaveDeptBarOptions = computed(() => ({
  ...buildReportHorizontalBarOptions(
    vuetifyTheme.current.value,
    leaveDeptSlice.value.map(d =>
      d.department_name.length > 26 ? `${d.department_name.slice(0, 26)}…` : d.department_name,
    ),
  ),
  colors: ['rgb(var(--v-theme-primary))'],
}))
const leaveDeptBarHeight = computed(() =>
  Math.min(400, Math.max(200, leaveDeptSlice.value.length * 36 + 100)),
)

const donutHeight = computed(() => (display.xs.value ? 240 : 280))
const barHeight = computed(() => (display.xs.value ? 260 : 280))

const leaveListHeaders = [
  { title: 'الكود', key: 'employee_code' },
  { title: 'اسم الموظف', key: 'employee_name' },
  { title: 'الموبايل', key: 'phone' },
  { title: 'القسم', key: 'department' },
  { title: 'نوع الإجازة', key: 'leave_type' },
  { title: 'من تاريخ', key: 'start_date' },
  { title: 'إلى تاريخ', key: 'end_date' },
  { title: 'عدد الأيام', key: 'total_days' },
  { title: 'الحالة', key: 'status' },
]

const deptBreakdownHeaders = [
  { title: 'القسم', key: 'department_name' },
  { title: 'عدد الطلبات', key: 'count', align: 'end' as const },
  { title: 'إجمالي الأيام', key: 'total_days', align: 'end' as const },
]
</script>

<template>
  <Head :title="t('Leave Report')" />

  <div class="index-page-layout reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="reports-page-card">
          <ReportPageToolbar title="تقرير الإجازات" />

          <VDivider />

          <VCardText>
            <!-- Filters -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="4"
              >
                <AppDateTimePicker
                  v-model="startDate"
                  label="من تاريخ"
                  density="compact"
                />
              </VCol>
              <VCol
                cols="12"
                md="4"
              >
                <AppDateTimePicker
                  v-model="endDate"
                  label="إلى تاريخ"
                  density="compact"
                />
              </VCol>
              <VCol
                cols="12"
                md="4"
              >
                <AppSelect
                  v-model="selectedDepartment"
                  :items="departmentOptions"
                  label="القسم"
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
                <VCard variant="tonal" class="report-kpi-tile h-100">
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1">
                      {{ data.total_leaves }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي طلبات الإجازة
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="4"
              >
                <VCard variant="tonal" color="info" class="report-kpi-tile h-100">
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-info">
                      {{ totalLeaveDays }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي أيام الإجازة
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="4"
              >
                <VCard variant="tonal" color="primary" class="report-kpi-tile h-100">
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-primary">
                      {{ data.by_department.length }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      عدد الأقسام
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Charts -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined" class="report-chart-card h-100">
                  <VCardTitle>التوزيع حسب الحالة</VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="donut"
                      :height="donutHeight"
                      :options="leaveStatusDonutOptions"
                      :series="leaveStatusDonutSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined" class="report-chart-card h-100">
                  <VCardTitle>أكثر أنواع الإجازة طلباً</VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="barHeight"
                      :options="leaveTypeBarOptions"
                      :series="leaveTypeBarSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <VRow
              v-if="leaveDeptSlice.length"
              class="mb-4"
            >
              <VCol cols="12">
                <VCard variant="outlined" class="report-chart-card">
                  <VCardTitle>طلبات الإجازة حسب القسم (أعلى {{ leaveDeptSlice.length }})</VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="leaveDeptBarHeight"
                      :options="leaveDeptBarOptions"
                      :series="leaveDeptBarSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- By Type and Status -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined" class="report-chart-card h-100">
                  <VCardTitle>التوزيع حسب نوع الإجازة</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <VList>
                      <VListItem
                        v-for="type in data.by_type"
                        :key="type.type"
                      >
                        <VListItemTitle>{{ type.type }}</VListItemTitle>
                        <VListItemSubtitle>
                          <div class="d-flex gap-2 mt-1">
                            <VChip
                              color="primary"
                              size="small"
                              variant="tonal"
                            >
                              {{ type.count }} طلب
                            </VChip>
                            <VChip
                              color="info"
                              size="small"
                              variant="tonal"
                            >
                              {{ type.total_days }} يوم
                            </VChip>
                          </div>
                        </VListItemSubtitle>
                      </VListItem>
                    </VList>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined" class="report-chart-card h-100">
                  <VCardTitle>التوزيع حسب الحالة</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <VList>
                      <VListItem
                        v-for="status in data.by_status"
                        :key="status.status"
                      >
                        <VListItemTitle>{{ getStatusLabel(status.status) }}</VListItemTitle>
                        <VListItemSubtitle>
                          <VChip
                            :color="getStatusColor(status.status)"
                            size="small"
                            variant="tonal"
                          >
                            {{ status.count }} طلب
                          </VChip>
                        </VListItemSubtitle>
                      </VListItem>
                    </VList>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- By Department -->
            <VRow class="mb-4">
              <VCol cols="12">
                <VCard variant="outlined" class="report-chart-card">
                  <VCardTitle>التوزيع حسب الأقسام</VCardTitle>
                  <VDivider />
                  <VCardText class="pa-0 pa-sm-2">
                    <VDataTable
                      :headers="deptBreakdownHeaders"
                      :items="data.by_department"
                      class="no-sticky-actions-col"
                      density="comfortable"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                    >
                      <template #item.total_days="{ item }">
                        {{ item.total_days }} يوم
                      </template>
                    </VDataTable>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Leaves List -->
            <VRow>
              <VCol cols="12">
                <VCard variant="outlined" class="report-chart-card">
                  <VCardTitle>قائمة طلبات الإجازة</VCardTitle>
                  <VDivider />
                  <VCardText class="pa-0 pa-sm-2">
                    <VDataTable
                      :headers="leaveListHeaders"
                      :items="data.leaves"
                      class="no-sticky-actions-col"
                      density="comfortable"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                    >
                      <template #item.employee_name="{ item }">
                        {{ item.employee_name }}
                        <div v-if="item.email" class="text-caption text-medium-emphasis">{{ item.email }}</div>
                      </template>
                      <template #item.phone="{ item }">
                        <bdi dir="ltr">{{ item.phone || '—' }}</bdi>
                      </template>
                      <template #item.status="{ item }">
                        <VChip
                          :color="getStatusColor(item.status)"
                          size="small"
                          variant="tonal"
                        >
                          {{ getStatusLabel(item.status) }}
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
