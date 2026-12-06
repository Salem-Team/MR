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
    total_employees: number
    total_gross: number
    total_deductions: number
    total_net: number
    by_department: Array<{ department_name: string; count: number; total_gross: number; total_net: number }>
    salaries: Array<any>
  }
  departments: Array<{ id: number; name: string }>
  periods: Array<{ id: number; fiscal_year: number; period_number: number; name: string }>
  filters: {
    start_date?: string
    end_date?: string
    department_id?: string
    fiscal_period_id?: string
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()
const display = useDisplay()

const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')
const selectedDepartment = ref(props.filters?.department_id || '')
const selectedPeriod = ref(props.filters?.fiscal_period_id || '')

function applyFilters() {
  router.get('/reports/hr/salary', {
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    department_id: selectedDepartment.value || undefined,
    fiscal_period_id: selectedPeriod.value || undefined,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount)
}

const departmentOptions = computed(() => {
  const options = [{ title: 'الكل', value: '' }]
  props.departments.forEach((dept) => {
    options.push({ title: dept.name, value: dept.id.toString() })
  })
  return options
})

const periodOptions = computed(() => {
  const options = [{ title: 'اختر الفترة', value: '' }]
  props.periods.forEach((period) => {
    options.push({ title: period.name || `${period.fiscal_year} - ${period.period_number}`, value: period.id.toString() })
  })
  return options
})

const salaryNetVsDeductionSeries = computed(() => [
  Math.max(0, Number(props.data.total_net ?? 0)),
  Math.max(0, Number(props.data.total_deductions ?? 0)),
])
const salaryNetVsDeductionOptions = computed(() =>
  buildReportDonutOptions(vuetifyTheme.current.value, ['صافي الرواتب', 'الخصومات']),
)

const salaryDeptSlice = computed(() =>
  [...props.data.by_department].sort((a, b) => b.total_net - a.total_net).slice(0, 10),
)
const salaryDeptBarSeries = computed(() => [
  { name: 'صافي', data: salaryDeptSlice.value.map(d => d.total_net) },
])
const salaryDeptBarOptions = computed(() => {
  const base = buildReportHorizontalBarOptions(
    vuetifyTheme.current.value,
    salaryDeptSlice.value.map(d =>
      d.department_name.length > 24 ? `${d.department_name.slice(0, 24)}…` : d.department_name,
    ),
  )
  return {
    ...base,
    colors: ['rgb(var(--v-theme-success))'],
    xaxis: {
      ...(base.xaxis as Record<string, unknown>),
      labels: { formatter: (val: string) => formatCurrency(Number(val)) },
    },
  }
})
const salaryDeptBarHeight = computed(() =>
  Math.min(420, Math.max(200, salaryDeptSlice.value.length * 38 + 100)),
)
const donutHeight = computed(() => (display.xs.value ? 240 : 280))

const salaryDeptTableHeaders = [
  { title: 'القسم', key: 'department_name' },
  { title: 'عدد الموظفين', key: 'count', align: 'end' as const },
  { title: 'إجمالي الرواتب', key: 'total_gross', align: 'end' as const },
  { title: 'الخصومات', key: 'deductions', align: 'end' as const },
  { title: 'الصافي', key: 'total_net', align: 'end' as const },
]

const salaryDetailHeaders = [
  { title: 'اسم الموظف', key: 'employee_name' },
  { title: 'كود الموظف', key: 'employee_code' },
  { title: 'القسم', key: 'department' },
  { title: 'المسمى الوظيفي', key: 'designation' },
  { title: 'الراتب الإجمالي', key: 'gross_salary' },
  { title: 'الخصومات', key: 'total_deductions' },
  { title: 'الراتب الصافي', key: 'net_salary' },
  { title: 'الشهر', key: 'salary_month' },
]

const salaryDeptTableItems = computed(() =>
  props.data.by_department.map(d => ({
    ...d,
    deductions: Number(d.total_gross ?? 0) - Number(d.total_net ?? 0),
  })),
)
</script>

<template>
  <Head :title="t('Salary Report')" />

  <div class="index-page-layout reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="reports-page-card">
          <ReportPageToolbar title="تقرير الرواتب" />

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
                  v-model="selectedPeriod"
                  :items="periodOptions"
                  label="الفترة المالية"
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
                lg="3"
              >
                <VCard variant="tonal" class="report-kpi-tile h-100">
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1">
                      {{ data.total_employees }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      عدد الموظفين
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="3"
              >
                <VCard
                  variant="tonal"
                  color="primary"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-primary">
                      {{ formatCurrency(data.total_gross) }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي الرواتب الإجمالية
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="3"
              >
                <VCard
                  variant="tonal"
                  color="warning"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-warning">
                      {{ formatCurrency(data.total_deductions) }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي الخصومات
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="3"
              >
                <VCard
                  variant="tonal"
                  color="success"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-success">
                      {{ formatCurrency(data.total_net) }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي الرواتب الصافية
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
                  <VCardTitle>صافي الرواتب مقابل الخصومات</VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="donut"
                      :height="donutHeight"
                      :options="salaryNetVsDeductionOptions"
                      :series="salaryNetVsDeductionSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined" class="report-chart-card h-100">
                  <VCardTitle>الصافي حسب القسم (أعلى 10)</VCardTitle>
                  <VCardSubtitle class="text-body-2 text-medium-emphasis">
                    مخطط أفقي بعملة على المحور
                  </VCardSubtitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="salaryDeptBarHeight"
                      :options="salaryDeptBarOptions"
                      :series="salaryDeptBarSeries"
                    />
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
                      :headers="salaryDeptTableHeaders"
                      :items="salaryDeptTableItems"
                      class="no-sticky-actions-col"
                      density="comfortable"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                    >
                      <template #item.total_gross="{ item }">
                        <span class="text-primary font-weight-medium">
                          {{ formatCurrency(item.total_gross) }}
                        </span>
                      </template>
                      <template #item.deductions="{ item }">
                        <span class="text-warning font-weight-medium">
                          {{ formatCurrency(item.deductions) }}
                        </span>
                      </template>
                      <template #item.total_net="{ item }">
                        <span class="text-success font-weight-medium">
                          {{ formatCurrency(item.total_net) }}
                        </span>
                      </template>
                    </VDataTable>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Salaries List -->
            <VRow>
              <VCol cols="12">
                <VCard variant="outlined" class="report-chart-card">
                  <VCardTitle>تفاصيل الرواتب</VCardTitle>
                  <VDivider />
                  <VCardText class="pa-0 pa-sm-2">
                    <VDataTable
                      :headers="salaryDetailHeaders"
                      :items="data.salaries"
                      class="no-sticky-actions-col"
                      density="comfortable"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                    >
                      <template #item.gross_salary="{ item }">
                        <span class="text-primary font-weight-medium">
                          {{ formatCurrency(item.gross_salary) }}
                        </span>
                      </template>
                      <template #item.total_deductions="{ item }">
                        <span class="text-warning font-weight-medium">
                          {{ formatCurrency(item.total_deductions) }}
                        </span>
                      </template>
                      <template #item.net_salary="{ item }">
                        <span class="text-success font-weight-medium">
                          {{ formatCurrency(item.net_salary) }}
                        </span>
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
