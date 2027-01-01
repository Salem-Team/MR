<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useDisplay, useTheme } from 'vuetify'
import ReportApplyFiltersButton from '@/components/reports/ReportApplyFiltersButton.vue'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import VueApexCharts from '@/shims/SafeVueApexCharts.vue'
import { buildReportDonutOptions, buildReportHorizontalBarOptions } from '@/utils/reportCharts'

const props = defineProps<{
  data: {
    start_date: string
    end_date: string
    total_records: number
    by_employee: Array<{
      employee_id: number
      employee_name: string
      department: string | null
      total_days: number
      present: number
      absent: number
      late: number
      on_leave: number
      attendance_rate: number
    }>
    summary: {
      total_present: number
      total_absent: number
      total_late: number
      total_on_leave: number
    }
  }
  departments: Array<{ id: number; name: string }>
  employees: Array<{ id: number; name: string }>
  filters: {
    start_date?: string
    end_date?: string
    department_id?: string
    employee_id?: string
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()
const display = useDisplay()

const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')
const selectedDepartment = ref(props.filters?.department_id || '')
const selectedEmployee = ref(props.filters?.employee_id || '')

function applyFilters() {
  router.get('/reports/hr/attendance', {
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    department_id: selectedDepartment.value || undefined,
    employee_id: selectedEmployee.value || undefined,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

const departmentOptions = computed(() => {
  const options = [{ title: 'الكل', value: '' }]
  props.departments.forEach((dept) => {
    options.push({ title: dept.name, value: dept.id.toString() })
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

const attendanceSummarySeries = computed(() => [
  props.data.summary.total_present,
  props.data.summary.total_absent,
  props.data.summary.total_late,
  props.data.summary.total_on_leave,
])
const attendanceSummaryOptions = computed(() =>
  buildReportDonutOptions(vuetifyTheme.current.value, ['حضور', 'غياب', 'تأخير', 'إجازة']),
)

const attendanceEmployeeSlice = computed(() =>
  [...props.data.by_employee].sort((a, b) => b.attendance_rate - a.attendance_rate).slice(0, 10),
)
const attendanceBarSeries = computed(() => [
  { name: 'معدل الحضور %', data: attendanceEmployeeSlice.value.map(e => e.attendance_rate) },
])
const attendanceBarOptions = computed(() => {
  const base = buildReportHorizontalBarOptions(
    vuetifyTheme.current.value,
    attendanceEmployeeSlice.value.map(e =>
      e.employee_name.length > 22 ? `${e.employee_name.slice(0, 22)}…` : e.employee_name,
    ),
  )
  return {
    ...base,
    colors: ['rgb(var(--v-theme-success))'],
    xaxis: {
      ...(base.xaxis as Record<string, unknown>),
      max: 100,
      labels: { formatter: (val: string) => `${Math.round(Number(val))}%` },
    },
  }
})
const attendanceBarHeight = computed(() =>
  Math.min(420, Math.max(200, attendanceEmployeeSlice.value.length * 40 + 100)),
)
const donutHeight = computed(() => (display.xs.value ? 240 : 280))

const employeeAttendanceHeaders = [
  { title: 'الكود', key: 'employee_code' },
  { title: 'اسم الموظف', key: 'employee_name' },
  { title: 'الموبايل', key: 'phone' },
  { title: 'القسم', key: 'department' },
  { title: 'إجمالي الأيام', key: 'total_days' },
  { title: 'حضور', key: 'present' },
  { title: 'غياب', key: 'absent' },
  { title: 'تأخير', key: 'late' },
  { title: 'إجازة', key: 'on_leave' },
  { title: 'معدل الحضور', key: 'attendance_rate' },
]
</script>

<template>
  <Head :title="t('Attendance Report')" />

  <div class="index-page-layout reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="reports-page-card">
          <ReportPageToolbar title="تقرير الحضور والغياب" />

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
                  v-model="selectedDepartment"
                  :items="departmentOptions"
                  label="القسم"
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
                  label="الموظف"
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
              <VCol cols="12" sm="6" lg="4">
                <VCard variant="tonal" color="primary" class="report-kpi-tile h-100">
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-primary">
                      {{ data.total_records }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      سجلات في الفترة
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
                      {{ data.summary.total_present }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      حضور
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
                      {{ data.summary.total_absent }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      غياب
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
                  color="warning"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-warning">
                      {{ data.summary.total_late }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      تأخير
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
                      {{ data.summary.total_on_leave }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجازة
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
                  <VCardTitle>ملخص السجلات</VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="donut"
                      :height="donutHeight"
                      :options="attendanceSummaryOptions"
                      :series="attendanceSummarySeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined" class="report-chart-card h-100">
                  <VCardTitle>أعلى معدلات حضور</VCardTitle>
                  <VCardSubtitle class="text-body-2 text-medium-emphasis">
                    أفقي لسهولة قراءة الأسماء على الموبايل
                  </VCardSubtitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="attendanceBarHeight"
                      :options="attendanceBarOptions"
                      :series="attendanceBarSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- By Employee -->
            <VRow>
              <VCol cols="12">
                <VCard variant="outlined" class="report-chart-card">
                  <VCardTitle>تفاصيل الحضور حسب الموظف</VCardTitle>
                  <VDivider />
                  <VCardText class="pa-0 pa-sm-2">
                    <VDataTable
                      :headers="employeeAttendanceHeaders"
                      :items="data.by_employee"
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
                      <template #item.present="{ item }">
                        <VChip
                          color="success"
                          size="small"
                          variant="tonal"
                        >
                          {{ item.present }}
                        </VChip>
                      </template>
                      <template #item.absent="{ item }">
                        <VChip
                          color="error"
                          size="small"
                          variant="tonal"
                        >
                          {{ item.absent }}
                        </VChip>
                      </template>
                      <template #item.late="{ item }">
                        <VChip
                          color="warning"
                          size="small"
                          variant="tonal"
                        >
                          {{ item.late }}
                        </VChip>
                      </template>
                      <template #item.on_leave="{ item }">
                        <VChip
                          color="info"
                          size="small"
                          variant="tonal"
                        >
                          {{ item.on_leave }}
                        </VChip>
                      </template>
                      <template #item.attendance_rate="{ item }">
                        <VChip
                          :color="item.attendance_rate >= 90 ? 'success' : item.attendance_rate >= 70 ? 'warning' : 'error'"
                          size="small"
                          variant="tonal"
                        >
                          {{ item.attendance_rate }}%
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
