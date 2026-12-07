<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useDisplay, useTheme } from 'vuetify'
import ReportApplyFiltersButton from '@/components/reports/ReportApplyFiltersButton.vue'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import VueApexCharts from '@/shims/SafeVueApexCharts.vue'
import {
  buildReportDonutOptions,
  buildReportGroupedBarOptions,
  buildReportHorizontalBarOptions,
} from '@/utils/reportCharts'

const props = defineProps<{
  data: {
    start_date: string | null
    end_date: string | null
    total_projects: number
    by_status: Array<{ status: string; count: number }>
    performance: Array<{
      project_id: number
      project_code: string
      project_name: string
      client_name: string | null
      status: string
      progress: number
      start_date: string | null
      end_date: string | null
      budget: any
      total_tasks: number
      completed_tasks: number
      completion_rate: number
      revenue: number
      costs: number
      profit: number
      margin: number
    }>
    summary: {
      total_revenue: number
      total_costs: number
      total_profit: number
      average_completion_rate: number
    }
  }
  clients: Array<{ id: number; name: string }>
  filters: {
    start_date?: string
    end_date?: string
    client_id?: string
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()
const display = useDisplay()

const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')
const selectedClient = ref(props.filters?.client_id || '')

function applyFilters() {
  router.get('/reports/projects/performance', {
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    client_id: selectedClient.value || undefined,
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

const clientOptions = computed(() => {
  const options = [{ title: 'الكل', value: '' }]
  props.clients.forEach((client) => {
    options.push({ title: client.name, value: client.id.toString() })
  })
  return options
})

function projectStatusLabel(status: string) {
  const map: Record<string, string> = {
    planning: 'تخطيط',
    active: 'نشط',
    on_hold: 'معلق',
    completed: 'مكتمل',
    cancelled: 'ملغى',
  }
  return map[status] || status || 'غير محدد'
}

function projectStatusColor(status: string) {
  const map: Record<string, string> = {
    planning: 'secondary',
    active: 'success',
    on_hold: 'warning',
    completed: 'info',
    cancelled: 'error',
  }
  return map[status] || 'default'
}

const avgCompletionPct = computed(() =>
  Math.min(100, Math.round(Number(props.data.summary?.average_completion_rate ?? 0))),
)

const statusChartSeries = computed(() => props.data.by_status.map(item => item.count))
const statusChartOptions = computed(() =>
  buildReportDonutOptions(
    vuetifyTheme.current.value,
    props.data.by_status.map(item => projectStatusLabel(item.status)),
  ),
)

/** أعلى المشاريع ربحاً (وليس أول N من القائمة غير المرتبة) */
const profitabilitySlice = computed(() =>
  [...props.data.performance].sort((a, b) => Number(b.profit) - Number(a.profit)).slice(0, 8),
)
const profitabilitySeries = computed(() => [{
  name: 'الربح',
  data: profitabilitySlice.value.map(project => Number(project.profit ?? 0)),
}])
const profitabilityOptions = computed(() => {
  const base = buildReportHorizontalBarOptions(
    vuetifyTheme.current.value,
    profitabilitySlice.value.map(p =>
      p.project_name.length > 22 ? `${p.project_name.slice(0, 22)}…` : p.project_name,
    ),
  )
  return {
    ...base,
    colors: ['rgb(var(--v-theme-success))'],
    xaxis: {
      ...(base.xaxis as Record<string, unknown>),
      labels: {
        formatter: (val: string) => formatCurrency(Number(val)),
      },
    },
  }
})
const profitabilityChartHeight = computed(() =>
  Math.min(400, Math.max(200, profitabilitySlice.value.length * 44 + 100)),
)

/** مقارنة إيرادات / تكاليف لأكبر حجماً (إيراد+تكلفة) */
const revenueCostsSlice = computed(() =>
  [...props.data.performance]
    .map(p => ({
      ...p,
      _vol: Number(p.revenue ?? 0) + Number(p.costs ?? 0),
    }))
    .sort((a, b) => b._vol - a._vol)
    .slice(0, 8),
)
const revenueCostsSeries = computed(() => [
  { name: 'إيرادات', data: revenueCostsSlice.value.map(p => Number(p.revenue ?? 0)) },
  { name: 'تكاليف', data: revenueCostsSlice.value.map(p => Number(p.costs ?? 0)) },
])
const revenueCostsOptions = computed(() =>
  buildReportGroupedBarOptions(
    vuetifyTheme.current.value,
    revenueCostsSlice.value.map(p =>
      p.project_name.length > 16 ? `${p.project_name.slice(0, 16)}…` : p.project_name,
    ),
    { yAxisFormatter: v => formatCurrency(v) },
  ),
)

const donutHeight = computed(() => (display.xs.value ? 240 : 280))
const groupedBarHeight = computed(() => (display.xs.value ? 300 : 320))

const performanceTableHeaders = [
  { title: 'كود المشروع', key: 'project_code' },
  { title: 'اسم المشروع', key: 'project_name' },
  { title: 'العميل', key: 'client_name' },
  { title: 'الحالة', key: 'status' },
  { title: 'التقدم', key: 'progress' },
  { title: 'معدل الإنجاز', key: 'completion_rate' },
  { title: 'الإيرادات', key: 'revenue' },
  { title: 'التكاليف', key: 'costs' },
  { title: 'الربح', key: 'profit' },
  { title: 'الهامش', key: 'margin' },
]
</script>

<template>
  <Head :title="t('Project Performance Report')" />

  <div class="index-page-layout reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="reports-page-card">
          <ReportPageToolbar title="تقرير أداء المشاريع" />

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
                  v-model="selectedClient"
                  :items="clientOptions"
                  label="العميل"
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
                      {{ data.total_projects }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي المشاريع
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
                      {{ formatCurrency(data.summary.total_revenue) }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي الإيرادات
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
                      {{ formatCurrency(data.summary.total_costs) }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي التكاليف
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
                  :color="data.summary.total_profit >= 0 ? 'success' : 'error'"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div
                      :class="data.summary.total_profit >= 0 ? 'text-success' : 'text-error'"
                      class="text-h4 mb-1"
                    >
                      {{ formatCurrency(data.summary.total_profit) }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي الربح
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
                      {{ avgCompletionPct }}%
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      متوسط إنجاز المهام
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <VRow class="mb-4">
              <VCol cols="12" md="6">
                <VCard variant="outlined" class="report-chart-card h-100">
                  <VCardTitle>توزيع المشاريع حسب الحالة</VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="donut"
                      :height="donutHeight"
                      :options="statusChartOptions"
                      :series="statusChartSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
              <VCol cols="12" md="6">
                <VCard variant="outlined" class="report-chart-card h-100">
                  <VCardTitle>أعلى المشاريع ربحية</VCardTitle>
                  <VCardSubtitle class="text-body-2 text-medium-emphasis">
                    مرتبة حسب صافي الربح
                  </VCardSubtitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="profitabilityChartHeight"
                      :options="profitabilityOptions"
                      :series="profitabilitySeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <VRow
              v-if="revenueCostsSlice.length"
              class="mb-4"
            >
              <VCol cols="12">
                <VCard variant="outlined" class="report-chart-card">
                  <VCardTitle>إيرادات مقابل تكاليف (أعلى {{ revenueCostsSlice.length }} مشروعاً)</VCardTitle>
                  <VCardSubtitle class="text-body-2 text-medium-emphasis">
                    حسب حجم الإيرادات والتكاليف مجتمعة ضمن الفلاتر
                  </VCardSubtitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="groupedBarHeight"
                      :options="revenueCostsOptions"
                      :series="revenueCostsSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Projects Performance Table -->
            <VRow>
              <VCol cols="12">
                <VCard variant="outlined" class="report-chart-card">
                  <VCardTitle>أداء المشاريع</VCardTitle>
                  <VDivider />
                  <VCardText class="pa-0 pa-sm-2">
                    <VDataTable
                      :headers="performanceTableHeaders"
                      :items="data.performance"
                      class="no-sticky-actions-col"
                      density="comfortable"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                    >
                      <template #item.status="{ item }">
                        <VChip
                          :color="projectStatusColor(item.status)"
                          size="small"
                          variant="tonal"
                        >
                          {{ projectStatusLabel(item.status) }}
                        </VChip>
                      </template>
                      <template #item.progress="{ item }">
                        <div class="d-flex align-center gap-2">
                          <VProgressLinear
                            :model-value="item.progress"
                            color="primary"
                            height="8"
                            class="col-min-100"
                          />
                          <span class="text-body-2">{{ item.progress }}%</span>
                        </div>
                      </template>
                      <template #item.completion_rate="{ item }">
                        <VChip
                          :color="item.completion_rate >= 80 ? 'success' : item.completion_rate >= 50 ? 'warning' : 'error'"
                          size="small"
                          variant="tonal"
                        >
                          {{ item.completion_rate }}%
                        </VChip>
                      </template>
                      <template #item.revenue="{ item }">
                        <span class="font-weight-medium text-success">
                          {{ formatCurrency(item.revenue) }}
                        </span>
                      </template>
                      <template #item.costs="{ item }">
                        <span class="font-weight-medium text-error">
                          {{ formatCurrency(item.costs) }}
                        </span>
                      </template>
                      <template #item.profit="{ item }">
                        <span
                          :class="item.profit >= 0 ? 'text-success' : 'text-error'"
                          class="font-weight-medium"
                        >
                          {{ formatCurrency(item.profit) }}
                        </span>
                      </template>
                      <template #item.margin="{ item }">
                        <VChip
                          :color="item.margin >= 20 ? 'success' : item.margin >= 10 ? 'warning' : 'error'"
                          size="small"
                          variant="tonal"
                        >
                          {{ item.margin }}%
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
