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
    start_date: string | null
    end_date: string | null
    total_branches: number
    active_branches: number
    by_branch: Array<{
      branch_id: number
      branch_name: string
      branch_code: string
      total_employees: number
      total_custodies: number
      total_custody_amount: number
      total_custody_expenses: number
    }>
  }
  filters: {
    start_date?: string
    end_date?: string
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()
const display = useDisplay()

const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')

function applyFilters() {
  router.get('/reports/branches/performance', {
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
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

const branchEmployeeSlice = computed(() =>
  [...props.data.by_branch].sort((a, b) => b.total_employees - a.total_employees).slice(0, 8),
)
const branchEmployeeBarSeries = computed(() => [
  { name: 'موظفين', data: branchEmployeeSlice.value.map(b => b.total_employees) },
])
const branchEmployeeBarOptions = computed(() => {
  const base = buildReportHorizontalBarOptions(
    vuetifyTheme.current.value,
    branchEmployeeSlice.value.map(b =>
      b.branch_name.length > 22 ? `${b.branch_name.slice(0, 22)}…` : b.branch_name,
    ),
  )
  return {
    ...base,
    colors: ['rgb(var(--v-theme-info))'],
    xaxis: {
      ...(base.xaxis as Record<string, unknown>),
      labels: { formatter: (val: string) => String(Math.round(Number(val))) },
    },
  }
})

const branchExpenseSlice = computed(() =>
  [...props.data.by_branch].sort((a, b) => b.total_custody_expenses - a.total_custody_expenses).slice(0, 8),
)
const branchExpenseBarSeries = computed(() => [
  { name: 'مصروفات عهدة', data: branchExpenseSlice.value.map(b => b.total_custody_expenses) },
])
const branchExpenseBarOptions = computed(() => {
  const base = buildReportHorizontalBarOptions(
    vuetifyTheme.current.value,
    branchExpenseSlice.value.map(b =>
      b.branch_name.length > 22 ? `${b.branch_name.slice(0, 22)}…` : b.branch_name,
    ),
  )
  return {
    ...base,
    colors: ['rgb(var(--v-theme-warning))'],
    xaxis: {
      ...(base.xaxis as Record<string, unknown>),
      labels: { formatter: (val: string) => formatCurrency(Number(val)) },
    },
  }
})

const branchActiveRatioSeries = computed(() => {
  const active = props.data.active_branches
  const total = Math.max(1, props.data.total_branches)
  const inactive = Math.max(0, total - active)
  return [active, inactive]
})
const branchActiveRatioOptions = computed(() =>
  buildReportDonutOptions(vuetifyTheme.current.value, ['فروع نشطة', 'غير نشطة / أخرى']),
)

const totalEmployees = computed(() =>
  props.data.by_branch.reduce((sum, b) => sum + b.total_employees, 0),
)
const totalCustodyExpenses = computed(() =>
  props.data.by_branch.reduce((sum, b) => sum + Number(b.total_custody_expenses ?? 0), 0),
)
const branchActiveRatePct = computed(() => {
  const t = props.data.total_branches
  if (!t)
    return 0
  return Math.round((props.data.active_branches / t) * 100)
})

const donutHeight = computed(() => (display.xs.value ? 240 : 280))
const employeeChartHeight = computed(() =>
  Math.min(400, Math.max(200, branchEmployeeSlice.value.length * 44 + 100)),
)
const expenseChartHeight = computed(() =>
  Math.min(400, Math.max(200, branchExpenseSlice.value.length * 44 + 100)),
)

const branchTableHeaders = [
  { title: 'اسم الفرع', key: 'branch_name', align: 'start' as const },
  { title: 'كود الفرع', key: 'branch_code', align: 'start' as const },
  { title: 'عدد الموظفين', key: 'total_employees', align: 'center' as const },
  { title: 'عدد العهد', key: 'total_custodies', align: 'center' as const },
  { title: 'إجمالي مبلغ العهد', key: 'total_custody_amount', align: 'end' as const },
  { title: 'إجمالي مصروفات العهد', key: 'total_custody_expenses', align: 'end' as const },
]
</script>

<template>
  <Head :title="t('Branch Performance Report')" />

  <div class="index-page-layout reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="reports-page-card">
          <ReportPageToolbar title="تقرير أداء الفروع" />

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
                <ReportApplyFiltersButton
                  block
                  @apply="applyFilters"
                />
              </VCol>
            </VRow>

            <!-- KPI -->
            <VRow class="mb-4 report-kpi-row">
              <VCol
                cols="12"
                sm="6"
                lg="3"
              >
                <VCard
                  variant="tonal"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1">
                      {{ data.total_branches }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي الفروع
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
                      {{ data.active_branches }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      فروع نشطة · {{ branchActiveRatePct }}%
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
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1">
                      {{ totalEmployees }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي الموظفين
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
                      {{ formatCurrency(totalCustodyExpenses) }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي مصروفات العهد
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Charts -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="5"
              >
                <VCard
                  variant="outlined"
                  class="report-chart-card"
                >
                  <VCardTitle class="text-subtitle-1">
                    حالة الفروع
                  </VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="donut"
                      :height="donutHeight"
                      :options="branchActiveRatioOptions"
                      :series="branchActiveRatioSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="7"
              >
                <VCard
                  variant="outlined"
                  class="report-chart-card mb-4"
                >
                  <VCardTitle class="text-subtitle-1">
                    الموظفون حسب الفرع (أعلى 8)
                  </VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="employeeChartHeight"
                      :options="branchEmployeeBarOptions"
                      :series="branchEmployeeBarSeries"
                    />
                  </VCardText>
                </VCard>
                <VCard
                  variant="outlined"
                  class="report-chart-card"
                >
                  <VCardTitle class="text-subtitle-1">
                    مصروفات العهد حسب الفرع (أعلى 8)
                  </VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="expenseChartHeight"
                      :options="branchExpenseBarOptions"
                      :series="branchExpenseBarSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- By Branch -->
            <VRow>
              <VCol cols="12">
                <VCard variant="outlined">
                  <VCardTitle>التفاصيل حسب الفرع</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <VDataTable
                      :headers="branchTableHeaders"
                      :items="data.by_branch"
                      class="no-sticky-actions-col elevation-0"
                      density="comfortable"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                    >
                      <template #item.branch_name="{ item }">
                        <BranchChip :branch-id="item.branch_id" :name="item.branch_name" />
                      </template>
                      <template #item.total_employees="{ item }">
                        <VChip
                          color="info"
                          size="small"
                          variant="tonal"
                        >
                          {{ item.total_employees }}
                        </VChip>
                      </template>
                      <template #item.total_custodies="{ item }">
                        <VChip
                          color="primary"
                          size="small"
                          variant="tonal"
                        >
                          {{ item.total_custodies }}
                        </VChip>
                      </template>
                      <template #item.total_custody_amount="{ item }">
                        <span class="font-weight-medium text-primary">
                          {{ formatCurrency(item.total_custody_amount) }}
                        </span>
                      </template>
                      <template #item.total_custody_expenses="{ item }">
                        <span class="font-weight-medium text-warning">
                          {{ formatCurrency(item.total_custody_expenses) }}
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
