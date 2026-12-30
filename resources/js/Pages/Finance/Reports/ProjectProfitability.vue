<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { useBreakpoints } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import { useTheme } from 'vuetify'
import { getBarChartConfig, getDonutChartConfig } from '@core/libs/apex-chart/apexCharConfig'
import ReportApplyFiltersButton from '@/components/reports/ReportApplyFiltersButton.vue'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { useFinanceReportDownloads } from '@/composables/useFinanceReportDownloads'
import VueApexCharts from '@/shims/SafeVueApexCharts.vue'
import PeriodPresets from '@/components/finance/PeriodPresets.vue'

const props = defineProps<{
  data: {
    period?: { id: number; name: string } | null
    start_date: string
    end_date: string
    methodology?: string
    total_client_invoiced?: number
    total_tax_and_fees?: number
    total_net_revenue?: number
    total_expenses?: number
    total_deductions?: number
    project_count?: number
    projects: ProjectRow[]
    total_revenue: number
    total_costs: number
    total_profit: number
  }
  periods: Array<{ id: number; fiscal_year: number; period_number: number; name: string }>
  projects: Array<{ id: number; name: string; code?: string }>
  filters: {
    period_id?: string
    start_date?: string
    end_date?: string
    project_id?: string
  }
}>()

const { t } = useI18n()
const vuetifyTheme = useTheme()
const page = usePage()
/** بطاقات على الموبايل والتابلت — الجدول العريض يبدأ من 1280px */
const layoutBp = useBreakpoints({ table: 1280 })
const showMobileCards = layoutBp.smaller('table')

interface ProjectRow {
  project_id: number
  project_name: string
  client_name: string | null
  client_total?: number
  tax_and_fees?: number
  net_revenue?: number
  expenses?: number
  direct_expenses?: number
  custody_expenses?: number
  salaries?: number
  other_costs?: number
  revenue: number
  costs: number
  profit: number
  margin: number
  invoice_count?: number
  deductions?: number
  budget_amount?: number | null
  budget_actual?: number | null
}

const selectedPeriod = ref(props.filters?.period_id || '')
const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')
const selectedProject = ref(props.filters?.project_id || '')
const tableSearch = ref('')
const filterOpen = ref(true)

const exportQuery = computed(() => ({
  period_id: selectedPeriod.value || undefined,
  start_date: startDate.value || undefined,
  end_date: endDate.value || undefined,
  project_id: selectedProject.value || undefined,
}))

const {
  immediatePdfHref,
  exportBusy,
  queuePdf,
} = useFinanceReportDownloads('project-profitability', exportQuery, { includeExcel: false })

function applyFilters() {
  router.get('/finance/reports/project-profitability', {
    period_id: selectedPeriod.value || undefined,
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    project_id: selectedProject.value || undefined,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

function clearFilters() {
  selectedPeriod.value = ''
  startDate.value = ''
  endDate.value = ''
  selectedProject.value = ''
  applyFilters()
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-EG', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount)
}

/** أرقام واضحة للجدول — بدون رمز العملة المدمج الذي يُصغّر الخط */
function formatMoneyValue(amount: number): string {
  return new Intl.NumberFormat('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(Number(amount) || 0)
}

function truncateLabel(text: string, max = 48): string {
  const t = String(text || '').trim()
  if (t.length <= max)
    return t
  return `${t.slice(0, max - 1)}…`
}

const periodOptions = computed(() => {
  const options = [{ title: 'كل الفترات / نطاق مخصص', value: '' }]
  props.periods.forEach((period) => {
    options.push({
      title: period.name || `${period.fiscal_year} - ${period.period_number}`,
      value: period.id.toString(),
    })
  })
  return options
})

const projectOptions = computed(() => {
  const options = [{ title: 'كل المشاريع', value: '' }]
  props.projects.forEach((project) => {
    const label = project.code ? `${project.code} — ${project.name}` : project.name
    options.push({ title: label, value: project.id.toString() })
  })
  return options
})

function getMarginColor(margin: number) {
  if (margin >= 20)
    return 'success'
  if (margin >= 10)
    return 'info'
  if (margin >= 0)
    return 'warning'
  return 'error'
}

const totalClient = computed(() => Number(props.data?.total_client_invoiced ?? props.data?.total_revenue ?? 0))
const totalTax = computed(() => Number(props.data?.total_tax_and_fees ?? 0))
const totalNetRev = computed(() => Number(props.data?.total_net_revenue ?? props.data?.total_revenue ?? 0))
const totalExp = computed(() => Number(props.data?.total_expenses ?? props.data?.total_costs ?? 0))
const totalProfit = computed(() => Number(props.data?.total_profit ?? 0))
const totalDeductions = computed(() =>
  Number(props.data?.total_deductions ?? (totalExp.value + totalTax.value)),
)

const periodSummary = computed(() => {
  if (props.data?.period?.name)
    return props.data.period.name
  if (props.data?.start_date && props.data?.end_date)
    return `${props.data.start_date} — ${props.data.end_date}`
  return '—'
})

const hasActiveFilters = computed(() =>
  !!(selectedPeriod.value || startDate.value || endDate.value || selectedProject.value),
)

const hasReportData = computed(() =>
  (props.data?.projects?.length ?? 0) > 0
  || Math.abs(totalClient.value) > 0.01
  || Math.abs(totalExp.value) > 0.01,
)

const donutPartsSum = computed(() => totalNetRev.value + totalExp.value + totalTax.value)

const ppDonutSeries = computed(() => [
  Math.max(0, totalNetRev.value),
  Math.max(0, totalExp.value),
  Math.max(0, totalTax.value),
])

const ppDonutOptions = computed(() => ({
  ...getDonutChartConfig(vuetifyTheme.current.value),
  labels: ['صافي الإيراد المحصل', 'مصاريف المشاريع', 'ضريبة ورسوم (على الفواتير)'],
  plotOptions: {
    pie: {
      donut: {
        labels: {
          show: true,
          total: {
            show: true,
            label: 'المجموع',
            formatter: () => formatCurrency(donutPartsSum.value),
          },
        },
      },
    },
  },
}))

const profitBarTop = computed(() => {
  const rows = [...(props.data?.projects ?? [])]
  rows.sort((a, b) => Number(b.profit) - Number(a.profit))
  return rows.slice(0, 10)
})

const profitBarOptions = computed(() => {
  const base = getBarChartConfig(vuetifyTheme.current.value)
  const cats = profitBarTop.value.map(
    p => (p.project_name?.length > 20 ? `${p.project_name.slice(0, 20)}…` : p.project_name) || '—',
  )
  return {
    ...base,
    chart: { ...base.chart, id: 'project-profit-bar' },
    colors: ['rgb(var(--v-theme-primary))'],
    xaxis: {
      ...base.xaxis,
      categories: cats.length ? cats : ['—'],
    },
  }
})

const profitBarSeries = computed(() => [
  {
    name: 'صافي ربحية المشروع',
    data: profitBarTop.value.length ? profitBarTop.value.map(p => Number(p.profit)) : [0],
  },
])

const filteredProjects = computed(() => {
  const q = tableSearch.value.trim().toLowerCase()
  const rows = props.data?.projects ?? []
  if (!q)
    return rows
  return rows.filter((p) => {
    const name = (p.project_name || '').toLowerCase()
    const client = (p.client_name || '').toLowerCase()
    return name.includes(q) || client.includes(q)
  })
})

type MoneyTone = 'default' | 'expense' | 'profit-positive' | 'profit-negative' | 'muted'

function moneyToneForProfit(profit: number): MoneyTone {
  return profit >= 0 ? 'profit-positive' : 'profit-negative'
}

function rowClientTotal(item: ProjectRow) {
  return Number(item.client_total ?? item.revenue)
}

function rowExpenses(item: ProjectRow) {
  return Number(item.expenses ?? item.costs)
}

/** تفصيل المصاريف: البنود غير الصفرية فقط */
function expenseBreakdown(item: ProjectRow): string {
  return ([
    ['مصروفات', item.direct_expenses],
    ['عهد', item.custody_expenses],
    ['مرتبات', item.salaries],
    ['مواد وأخرى', item.other_costs],
  ] as const)
    .filter(([, amount]) => Number(amount ?? 0) !== 0)
    .map(([label, amount]) => `${label} ${formatMoneyValue(Number(amount))}`)
    .join(' · ')
}

function rowTax(item: ProjectRow) {
  return Number(item.tax_and_fees ?? 0)
}

function rowNetRevenue(item: ProjectRow) {
  return Number(item.net_revenue ?? item.revenue)
}
</script>

<template>
  <Head :title="t('Project Profitability')" />

  <div class="index-page-layout reports-page-layout pp-page" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="pp-report-card reports-page-card" rounded="xl">
          <ReportPageToolbar bar title="ربحية المشاريع" back-to="/finance" back-label="المالية">
            <template #actions>
              <VBtn
                v-if="immediatePdfHref"
                color="primary"
                variant="tonal"
                class="text-none"
                :href="immediatePdfHref"
                tag="a"
                prepend-icon="tabler-file-type-pdf"
              >
                PDF فوري
              </VBtn>
              <VBtn variant="outlined" color="secondary" class="text-none" :loading="exportBusy" @click="queuePdf">
                طابور PDF
              </VBtn>
            </template>
          </ReportPageToolbar>

          <PeriodPresets />

          <div class="pp-hero px-4 px-sm-6 pb-4">
            <p class="text-body-2 text-medium-emphasis mb-2">
              <strong class="text-high-emphasis">معادلة الربحية:</strong>
              التحصيل من العميل − (مصاريف المشروع + العهد + المرتبات + المواد + ضريبة ورسوم الفواتير)
            </p>
            <VChip color="primary" variant="tonal" size="small" prepend-icon="tabler-calendar-stats">
              {{ periodSummary }}
            </VChip>
            <VChip
              v-if="(data.project_count ?? data.projects?.length ?? 0) > 0"
              class="ms-2"
              color="secondary"
              variant="tonal"
              size="small"
              prepend-icon="tabler-folders"
            >
              {{ data.project_count ?? data.projects.length }} مشروع
            </VChip>
          </div>

          <VDivider />

          <VCardText class="pa-4 pa-sm-6">
            <VAlert v-if="page.props.flash?.success" type="success" variant="tonal" closable class="mb-4" rounded="lg">
              {{ page.props.flash.success }}
            </VAlert>
            <VAlert v-if="page.props.flash?.error" type="error" variant="tonal" closable class="mb-4" rounded="lg">
              {{ page.props.flash.error }}
            </VAlert>

            <VAlert
              v-if="data.methodology"
              type="info"
              variant="tonal"
              density="comfortable"
              rounded="lg"
              class="mb-4 pp-methodology-alert"
              icon="tabler-info-circle"
            >
              <div class="text-body-2">
                {{ data.methodology }}
              </div>
            </VAlert>

            <!-- Filters -->
            <div class="filter-section glass-card mb-5">
              <div class="filter-section__header">
                <div class="d-flex align-center gap-2">
                  <VIcon icon="tabler-filter" color="primary" size="20" />
                  <span class="text-subtitle-2 font-weight-bold">البحث والتصفية</span>
                </div>
                <div class="d-flex align-center gap-2">
                  <VBtn
                    v-if="hasActiveFilters"
                    variant="text"
                    color="secondary"
                    size="small"
                    prepend-icon="tabler-filter-off"
                    @click="clearFilters"
                  >
                    مسح
                  </VBtn>
                  <VBtn
                    class="filter-toggle-btn"
                    variant="tonal"
                    color="primary"
                    size="small"
                    :prepend-icon="filterOpen ? 'tabler-chevron-up' : 'tabler-chevron-down'"
                    @click="filterOpen = !filterOpen"
                  >
                    {{ filterOpen ? 'إخفاء' : 'بحث وتصفية' }}
                  </VBtn>
                </div>
              </div>
              <VExpandTransition>
                <div v-show="filterOpen" class="filter-section__body">
                  <VRow class="mt-3" align="end">
                    <VCol cols="12" sm="6" md="3">
                      <AppSelect
                        v-model="selectedPeriod"
                        :items="periodOptions"
                        label="الفترة المالية"
                        density="comfortable"
                        hide-details
                      />
                    </VCol>
                    <VCol cols="12" sm="6" md="2">
                      <AppDateTimePicker v-model="startDate" label="من تاريخ" density="comfortable" hide-details />
                    </VCol>
                    <VCol cols="12" sm="6" md="2">
                      <AppDateTimePicker v-model="endDate" label="إلى تاريخ" density="comfortable" hide-details />
                    </VCol>
                    <VCol cols="12" sm="6" md="3">
                      <AppSelect
                        v-model="selectedProject"
                        :items="projectOptions"
                        label="المشروع"
                        density="comfortable"
                        hide-details
                        clearable
                      />
                    </VCol>
                    <VCol cols="12" sm="6" md="2">
                      <ReportApplyFiltersButton block @apply="applyFilters" />
                    </VCol>
                  </VRow>
                </div>
              </VExpandTransition>
            </div>

            <DsEmptyState
              v-if="!hasReportData"
              title="لا توجد بيانات ربحية"
              description="لا توجد فواتير مدفوعة أو مصروفات معتمدة للمشاريع ضمن الفترة المحددة. جرّب توسيع النطاق الزمني أو اختيار مشروع آخر."
              icon="tabler-chart-arrows-vertical"
              class="mb-6"
            >
              <VBtn v-if="hasActiveFilters" variant="tonal" color="secondary" @click="clearFilters">
                مسح الفلاتر
              </VBtn>
            </DsEmptyState>

            <template v-else>
              <!-- KPI cards -->
              <div class="stats-scroll-row mb-5">
                <div class="stat-card stat-card--client">
                  <div class="stat-card__icon-wrap">
                    <VIcon icon="tabler-cash" size="22" />
                  </div>
                  <div class="stat-card__label">إجمالي التحصيل</div>
                  <div class="stat-card__value">{{ formatCurrency(totalClient) }}</div>
                  <div class="stat-card__hint">شامل الضريبة على الفاتورة</div>
                </div>
                <div class="stat-card stat-card--tax">
                  <div class="stat-card__icon-wrap">
                    <VIcon icon="tabler-receipt-tax" size="22" />
                  </div>
                  <div class="stat-card__label">ضريبة ورسوم</div>
                  <div class="stat-card__value">{{ formatCurrency(totalTax) }}</div>
                  <div class="stat-card__hint">على الفواتير المدفوعة</div>
                </div>
                <div class="stat-card stat-card--net">
                  <div class="stat-card__icon-wrap">
                    <VIcon icon="tabler-trending-up" size="22" />
                  </div>
                  <div class="stat-card__label">صافي الإيراد المحصل</div>
                  <div class="stat-card__value text-primary">{{ formatCurrency(totalNetRev) }}</div>
                  <div class="stat-card__hint">قبل الضريبة</div>
                </div>
                <div class="stat-card stat-card--exp">
                  <div class="stat-card__icon-wrap">
                    <VIcon icon="tabler-receipt-off" size="22" />
                  </div>
                  <div class="stat-card__label">مصاريف المشاريع</div>
                  <div class="stat-card__value text-error">{{ formatCurrency(totalExp) }}</div>
                  <div class="stat-card__hint">معتمدة أو مدفوعة</div>
                </div>
                <div class="stat-card stat-card--profit">
                  <div class="stat-card__icon-wrap">
                    <VIcon icon="tabler-chart-pie" size="22" />
                  </div>
                  <div class="stat-card__label">صافي الربحية</div>
                  <div class="stat-card__value" :class="totalProfit >= 0 ? 'text-success' : 'text-error'">
                    {{ formatCurrency(totalProfit) }}
                  </div>
                  <div class="stat-card__hint">بعد الخصومات</div>
                </div>
              </div>

              <!-- Formula -->
              <VCard variant="tonal" color="primary" rounded="xl" class="mb-5 pp-formula-card">
                <VCardText class="py-4 px-4 px-sm-5">
                  <div class="text-caption text-medium-emphasis mb-1">
                    التحقق من المعادلة (إجمالي الفترة)
                  </div>
                  <div class="pp-formula-line text-body-1 text-high-emphasis d-flex flex-wrap align-center gap-x-2 gap-y-1">
                    <span>{{ formatCurrency(totalClient) }}</span>
                    <span class="text-medium-emphasis">−</span>
                    <span class="text-medium-emphasis">(</span>
                    <span>{{ formatCurrency(totalExp) }}</span>
                    <span class="text-medium-emphasis">+</span>
                    <span>{{ formatCurrency(totalTax) }}</span>
                    <span class="text-medium-emphasis">)</span>
                    <span class="text-medium-emphasis">=</span>
                    <span :class="totalProfit >= 0 ? 'text-success' : 'text-error'" class="font-weight-bold">
                      {{ formatCurrency(totalProfit) }}
                    </span>
                  </div>
                  <div class="text-caption text-medium-emphasis mt-2">
                    الخصومات الإجمالية: {{ formatCurrency(totalDeductions) }}
                  </div>
                </VCardText>
              </VCard>

              <!-- Charts -->
              <VRow v-if="donutPartsSum > 0.01 || profitBarTop.length" class="mb-5">
                <VCol cols="12" lg="5">
                  <VCard variant="outlined" rounded="xl" class="pp-chart-card">
                    <VCardItem class="pb-0">
                      <VCardTitle class="text-subtitle-1 font-weight-bold d-flex align-center gap-2">
                        <VIcon icon="tabler-chart-donut-3" size="20" color="primary" />
                        تفكيك الفترة
                      </VCardTitle>
                    </VCardItem>
                    <VCardText class="pt-2">
                      <VueApexCharts
                        v-if="donutPartsSum > 0.01"
                        type="donut"
                        height="280"
                        :options="ppDonutOptions"
                        :series="ppDonutSeries"
                      />
                    </VCardText>
                  </VCard>
                </VCol>
                <VCol cols="12" lg="7">
                  <VCard variant="outlined" rounded="xl" class="pp-chart-card">
                    <VCardItem class="pb-0">
                      <VCardTitle class="text-subtitle-1 font-weight-bold d-flex align-center gap-2">
                        <VIcon icon="tabler-chart-bar" size="20" color="primary" />
                        أعلى المشاريع ربحية (10)
                      </VCardTitle>
                    </VCardItem>
                    <VCardText class="pt-2">
                      <VueApexCharts
                        v-if="profitBarTop.length"
                        type="bar"
                        height="300"
                        :options="profitBarOptions"
                        :series="profitBarSeries"
                      />
                    </VCardText>
                  </VCard>
                </VCol>
              </VRow>

              <!-- Table / Mobile cards -->
              <VCard variant="outlined" rounded="xl" class="pp-table-card">
                <VCardItem class="flex-wrap gap-3">
                  <VCardTitle class="text-subtitle-1 font-weight-bold d-flex align-center gap-2">
                    <VIcon icon="tabler-table" size="20" color="primary" />
                    تفاصيل المشاريع
                  </VCardTitle>
                  <VSpacer />
                  <AppTextField
                    v-model="tableSearch"
                    density="compact"
                    variant="outlined"
                    hide-details
                    clearable
                    placeholder="بحث باسم المشروع أو العميل…"
                    prepend-inner-icon="tabler-search"
                    class="pp-table-search"
                  />
                </VCardItem>
                <VDivider />

                <!-- موبايل / تابلت -->
                <div v-if="showMobileCards" class="pa-3 pa-sm-4">
                  <div v-if="filteredProjects.length" class="pp-mobile-stack">
                    <VCard
                      v-for="item in filteredProjects"
                      :key="item.project_id"
                      variant="outlined"
                      rounded="lg"
                      class="pp-mobile-card mb-3"
                    >
                      <VCardText class="pa-4">
                        <div class="d-flex justify-space-between align-start gap-3 mb-3">
                          <div class="min-width-0 flex-grow-1">
                            <div class="pp-mobile-project-name">
                              {{ item.project_name }}
                            </div>
                            <div v-if="item.client_name" class="pp-mobile-client-name">
                              <VIcon icon="tabler-user" size="14" class="me-1 opacity-70" />
                              {{ item.client_name }}
                            </div>
                          </div>
                          <VChip
                            :color="getMarginColor(Number(item.margin))"
                            size="small"
                            variant="flat"
                            class="pp-margin-chip flex-shrink-0"
                          >
                            {{ item.margin }}%
                          </VChip>
                        </div>

                        <div v-if="item.budget_amount != null" class="d-flex justify-space-between text-body-2 mb-3">
                          <span>الموازنة: {{ formatMoneyValue(item.budget_amount) }} ج.م</span>
                          <span :class="{ 'text-error': (item.budget_actual ?? 0) > item.budget_amount }">فعليها: {{ formatMoneyValue(item.budget_actual ?? 0) }} ج.م</span>
                        </div>

                        <div
                          class="pp-mobile-profit-banner mb-3"
                          :class="Number(item.profit) >= 0 ? 'pp-mobile-profit-banner--pos' : 'pp-mobile-profit-banner--neg'"
                        >
                          <span class="pp-mobile-profit-banner__label">صافي الربحية</span>
                          <span class="pp-money pp-money--lg" :class="`pp-money--${moneyToneForProfit(Number(item.profit))}`">
                            <span class="pp-money__value">{{ formatMoneyValue(Number(item.profit)) }}</span>
                            <span class="pp-money__cur">ج.م</span>
                          </span>
                        </div>

                        <div class="pp-mobile-metrics">
                          <div class="pp-mobile-metric">
                            <span class="pp-mobile-metric__label">التحصيل</span>
                            <span class="pp-money">
                              <span class="pp-money__value">{{ formatMoneyValue(rowClientTotal(item)) }}</span>
                              <span class="pp-money__cur">ج.م</span>
                            </span>
                          </div>
                          <div class="pp-mobile-metric">
                            <span class="pp-mobile-metric__label">مصاريف</span>
                            <span class="pp-money pp-money--expense">
                              <span class="pp-money__value">{{ formatMoneyValue(rowExpenses(item)) }}</span>
                              <span class="pp-money__cur">ج.م</span>
                            </span>
                            <div class="text-caption text-medium-emphasis">
                              {{ expenseBreakdown(item) }}
                            </div>
                          </div>
                          <div class="pp-mobile-metric">
                            <span class="pp-mobile-metric__label">ضريبة/رسوم</span>
                            <span class="pp-money pp-money--muted">
                              <span class="pp-money__value">{{ formatMoneyValue(rowTax(item)) }}</span>
                              <span class="pp-money__cur">ج.م</span>
                            </span>
                          </div>
                          <div class="pp-mobile-metric">
                            <span class="pp-mobile-metric__label">صافي محصل</span>
                            <span class="pp-money">
                              <span class="pp-money__value">{{ formatMoneyValue(rowNetRevenue(item)) }}</span>
                              <span class="pp-money__cur">ج.م</span>
                            </span>
                          </div>
                        </div>
                        <div v-if="item.invoice_count" class="pp-mobile-footer-meta">
                          <VIcon icon="tabler-file-invoice" size="14" />
                          {{ item.invoice_count }} فاتورة مدفوعة
                        </div>
                      </VCardText>
                    </VCard>
                  </div>
                  <DsEmptyState
                    v-else
                    compact
                    title="لا توجد نتائج"
                    description="جرّب تعديل كلمة البحث."
                    icon="tabler-search"
                  />
                </div>

                <!-- ديسكتوب — جدول واضح -->
                <div v-else class="pp-table-wrap">
                  <VTable v-if="filteredProjects.length" class="pp-readable-table" hover>
                    <thead>
                      <tr>
                        <th class="pp-col-project">
                          المشروع
                        </th>
                        <th class="pp-col-client">
                          العميل
                        </th>
                        <th class="pp-col-money text-end">
                          التحصيل
                        </th>
                        <th class="pp-col-money text-end">
                          مصاريف
                        </th>
                        <th class="pp-col-money text-end">
                          ضريبة
                        </th>
                        <th class="pp-col-money text-end">
                          صافي محصل
                        </th>
                        <th class="pp-col-money text-end">
                          الربحية
                        </th>
                        <th class="pp-col-margin text-center">
                          هامش
                        </th>
                        <th class="pp-col-invoices text-center">
                          فواتير
                        </th>
                        <th class="pp-col-money text-end">
                          الموازنة
                        </th>
                        <th class="pp-col-money text-end">
                          فعلي الموازنة
                        </th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="item in filteredProjects" :key="item.project_id">
                        <td class="pp-col-project">
                          <VTooltip location="top" :text="item.project_name">
                            <template #activator="{ props: tipProps }">
                              <span v-bind="tipProps" class="pp-project-name">{{ truncateLabel(item.project_name, 56) }}</span>
                            </template>
                          </VTooltip>
                        </td>
                        <td class="pp-col-client">
                          <span class="pp-client-name">{{ item.client_name || '—' }}</span>
                        </td>
                        <td class="pp-col-money text-end">
                          <span class="pp-money">
                            <span class="pp-money__value">{{ formatMoneyValue(rowClientTotal(item)) }}</span>
                            <span class="pp-money__cur">ج.م</span>
                          </span>
                        </td>
                        <td class="pp-col-money text-end">
                          <span class="pp-money pp-money--expense">
                            <span class="pp-money__value">{{ formatMoneyValue(rowExpenses(item)) }}</span>
                            <span class="pp-money__cur">ج.م</span>
                          </span>
                          <div class="text-caption text-medium-emphasis">
                            {{ expenseBreakdown(item) }}
                          </div>
                        </td>
                        <td class="pp-col-money text-end">
                          <span class="pp-money pp-money--muted">
                            <span class="pp-money__value">{{ formatMoneyValue(rowTax(item)) }}</span>
                            <span class="pp-money__cur">ج.م</span>
                          </span>
                        </td>
                        <td class="pp-col-money text-end">
                          <span class="pp-money">
                            <span class="pp-money__value">{{ formatMoneyValue(rowNetRevenue(item)) }}</span>
                            <span class="pp-money__cur">ج.م</span>
                          </span>
                        </td>
                        <td class="pp-col-money text-end">
                          <span class="pp-money pp-money--lg" :class="`pp-money--${moneyToneForProfit(Number(item.profit))}`">
                            <span class="pp-money__value">{{ formatMoneyValue(Number(item.profit)) }}</span>
                            <span class="pp-money__cur">ج.م</span>
                          </span>
                        </td>
                        <td class="pp-col-margin text-center">
                          <VChip
                            :color="getMarginColor(Number(item.margin))"
                            size="small"
                            variant="flat"
                            class="pp-margin-chip"
                          >
                            {{ item.margin }}%
                          </VChip>
                        </td>
                        <td class="pp-col-invoices text-center">
                          <span v-if="item.invoice_count" class="pp-invoice-badge">{{ item.invoice_count }}</span>
                          <span v-else class="pp-empty-cell">—</span>
                        </td>
                        <td class="pp-col-money text-end">
                          <span v-if="item.budget_amount != null" class="pp-money">
                            <span class="pp-money__value">{{ formatMoneyValue(item.budget_amount) }}</span>
                            <span class="pp-money__cur">ج.م</span>
                          </span>
                          <span v-else class="pp-empty-cell">—</span>
                        </td>
                        <td class="pp-col-money text-end">
                          <span v-if="item.budget_actual != null" class="pp-money" :class="{ 'pp-money--expense': item.budget_actual > (item.budget_amount ?? 0) }">
                            <span class="pp-money__value">{{ formatMoneyValue(item.budget_actual) }}</span>
                            <span class="pp-money__cur">ج.م</span>
                          </span>
                          <span v-else class="pp-empty-cell">—</span>
                        </td>
                      </tr>
                    </tbody>
                  </VTable>
                  <DsEmptyState
                    v-else
                    compact
                    title="لا توجد نتائج"
                    description="جرّب تعديل البحث أو الفلاتر."
                    icon="tabler-search"
                    class="pa-6"
                  />
                </div>
              </VCard>
            </template>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.pp-page {
  max-width: 1480px;
  margin-inline: auto;
}

.pp-report-card {
  border: 1px solid rgba(var(--v-border-color), calc(var(--v-border-opacity, 1) * 0.35));
  background: rgba(var(--v-theme-surface), 0.92);
}

.pp-hero {
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-primary), 0.04) 0%,
    rgba(var(--v-theme-surface), 0) 70%
  );
}

.pp-methodology-alert {
  border-inline-start: 4px solid rgb(var(--v-theme-info));
}

.filter-section {
  background: rgba(var(--v-theme-surface), 0.95) !important;
  backdrop-filter: blur(12px);
  border: 1px solid rgba(var(--v-border-color), calc(var(--v-border-opacity, 1) * 0.35));
  border-radius: 14px;
  padding: 1rem;
}

.filter-section__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  flex-wrap: wrap;
}

.filter-toggle-btn {
  @media (min-width: 920px) {
    display: none !important;
  }
}

.filter-section__body {
  @media (min-width: 920px) {
    display: block !important;
  }
}

.stats-scroll-row {
  display: grid;
  gap: 0.875rem;
  grid-template-columns: repeat(1, minmax(0, 1fr));

  @media (min-width: 600px) {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  @media (min-width: 960px) {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  @media (min-width: 1280px) {
    grid-template-columns: repeat(5, minmax(0, 1fr));
  }
}

.stat-card {
  border: 1px solid rgba(var(--v-border-color), calc(var(--v-border-opacity, 1) * 0.3));
  border-radius: 16px;
  padding: 1rem 1.1rem;
  min-width: 0;
  background: rgba(var(--v-theme-surface), 1);
  transition: box-shadow 0.15s ease, transform 0.15s ease;

  &:hover {
    box-shadow: 0 6px 22px rgba(var(--v-theme-on-surface), 0.08);
    transform: translateY(-2px);
  }
}

.stat-card__icon-wrap {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 0.65rem;
  background: rgba(var(--v-theme-on-surface), 0.06);
  color: rgba(var(--v-theme-on-surface), 0.7);
}

.stat-card__label {
  font-size: 0.8rem;
  font-weight: 700;
  color: rgba(var(--v-theme-on-surface), 0.68);
  margin-bottom: 0.25rem;
}

.stat-card__value {
  font-size: 1.2rem;
  font-weight: 800;
  line-height: 1.25;
  word-break: break-word;
}

.stat-card__hint {
  font-size: 0.68rem;
  color: rgba(var(--v-theme-on-surface), 0.52);
  margin-top: 0.4rem;
  line-height: 1.35;
}

.stat-card--client .stat-card__icon-wrap { background: rgba(var(--v-theme-success), 0.12); color: rgb(var(--v-theme-success)); }
.stat-card--tax .stat-card__icon-wrap { background: rgba(var(--v-theme-warning), 0.12); color: rgb(var(--v-theme-warning)); }
.stat-card--net .stat-card__icon-wrap { background: rgba(var(--v-theme-primary), 0.12); color: rgb(var(--v-theme-primary)); }
.stat-card--exp .stat-card__icon-wrap { background: rgba(var(--v-theme-error), 0.12); color: rgb(var(--v-theme-error)); }
.stat-card--profit .stat-card__icon-wrap { background: rgba(var(--v-theme-secondary), 0.12); color: rgb(var(--v-theme-secondary)); }

.pp-formula-card {
  border-inline-start: 4px solid rgb(var(--v-theme-primary));
}

.pp-formula-line {
  font-variant-numeric: tabular-nums;
}

.pp-chart-card,
.pp-table-card {
  min-width: 0;
  border-color: rgba(var(--v-border-color), calc(var(--v-border-opacity, 1) * 0.35)) !important;
}

.pp-table-search {
  max-width: 300px;
  min-width: 160px;
  flex: 1 1 200px;
}

.pp-table-wrap {
  width: 100%;
  min-width: 0;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.pp-readable-table {
  width: 100%;
  min-width: 1080px;
  border-collapse: separate;
  border-spacing: 0;

  thead th {
    position: sticky;
    top: 0;
    z-index: 2;
    font-size: 0.8125rem;
    font-weight: 800;
    padding: 14px 12px;
    white-space: nowrap;
    background: rgba(var(--v-theme-primary), 0.1) !important;
    color: rgb(var(--v-theme-on-surface)) !important;
    border-bottom: 2px solid rgba(var(--v-theme-primary), 0.25);
  }

  tbody td {
    padding: 14px 12px;
    vertical-align: middle;
    font-size: 0.875rem;
    color: rgb(var(--v-theme-on-surface));
    border-bottom: 1px solid rgba(var(--v-border-color), calc(var(--v-border-opacity, 1) * 0.22));
    background: rgba(var(--v-theme-surface), 1);
  }

  tbody tr:hover td {
    background: rgba(var(--v-theme-primary), 0.04) !important;
  }

  tbody tr:nth-child(even) td {
    background: rgba(var(--v-theme-on-surface), 0.02);
  }
}

.pp-col-project {
  min-width: 200px;
  max-width: 280px;
}

.pp-col-client {
  min-width: 120px;
  max-width: 180px;
}

.pp-col-money {
  min-width: 108px;
  white-space: nowrap;
}

.pp-col-margin {
  min-width: 72px;
}

.pp-col-invoices {
  min-width: 56px;
}

.pp-project-name {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  font-size: 0.875rem;
  font-weight: 700;
  line-height: 1.45;
  color: rgb(var(--v-theme-on-surface));
  cursor: default;
}

.pp-client-name {
  display: block;
  font-size: 0.8125rem;
  font-weight: 500;
  line-height: 1.4;
  color: rgba(var(--v-theme-on-surface), 0.82);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: 170px;
}

.pp-money {
  display: inline-flex;
  align-items: baseline;
  justify-content: flex-end;
  gap: 0.3rem;
  direction: ltr;
  unicode-bidi: embed;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;

  &__value {
    font-size: 0.9375rem;
    font-weight: 800;
    letter-spacing: 0.01em;
    color: rgb(var(--v-theme-on-surface));
  }

  &__cur {
    font-size: 0.7rem;
    font-weight: 700;
    color: rgba(var(--v-theme-on-surface), 0.62);
  }

  &--lg .pp-money__value {
    font-size: 1.05rem;
  }

  &--expense .pp-money__value {
    color: rgb(var(--v-theme-error));
  }

  &--muted .pp-money__value {
    color: rgba(var(--v-theme-on-surface), 0.72);
  }

  &--profit-positive .pp-money__value {
    color: rgb(var(--v-theme-success));
  }

  &--profit-negative .pp-money__value {
    color: rgb(var(--v-theme-error));
  }
}

.pp-margin-chip {
  font-weight: 800 !important;
  min-width: 52px;
  justify-content: center;
}

.pp-invoice-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 28px;
  height: 28px;
  padding: 0 8px;
  border-radius: 8px;
  font-size: 0.8125rem;
  font-weight: 700;
  background: rgba(var(--v-theme-on-surface), 0.08);
  color: rgb(var(--v-theme-on-surface));
}

.pp-empty-cell {
  color: rgba(var(--v-theme-on-surface), 0.38);
  font-weight: 600;
}

.pp-mobile-card {
  background: rgba(var(--v-theme-surface), 0.88) !important;
  border-color: rgba(var(--v-border-color), calc(var(--v-border-opacity, 1) * 0.45)) !important;
}

.pp-mobile-project-name {
  font-size: 1rem;
  font-weight: 800;
  line-height: 1.45;
  color: rgb(var(--v-theme-on-surface));
  word-break: break-word;
}

.pp-mobile-client-name {
  margin-top: 0.35rem;
  font-size: 0.8125rem;
  font-weight: 500;
  line-height: 1.4;
  color: rgba(var(--v-theme-on-surface), 0.72);
  word-break: break-word;
}

.pp-mobile-profit-banner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
  border-radius: 12px;
  border: 1px solid rgba(var(--v-border-color), calc(var(--v-border-opacity, 1) * 0.3));

  &--pos {
    background: rgba(var(--v-theme-success), 0.1);
    border-color: rgba(var(--v-theme-success), 0.28);
  }

  &--neg {
    background: rgba(var(--v-theme-error), 0.1);
    border-color: rgba(var(--v-theme-error), 0.28);
  }
}

.pp-mobile-profit-banner__label {
  font-size: 0.8125rem;
  font-weight: 700;
  color: rgba(var(--v-theme-on-surface), 0.78);
}

.pp-mobile-metrics {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0.75rem;
}

.pp-mobile-metric {
  padding: 0.65rem 0.75rem;
  border-radius: 10px;
  background: rgba(var(--v-theme-on-surface), 0.04);
  border: 1px solid rgba(var(--v-border-color), calc(var(--v-border-opacity, 1) * 0.2));
}

.pp-mobile-metric__label {
  display: block;
  font-size: 0.72rem;
  font-weight: 700;
  color: rgba(var(--v-theme-on-surface), 0.58);
  margin-bottom: 0.35rem;
}

.pp-mobile-footer-meta {
  display: flex;
  align-items: center;
  gap: 0.35rem;
  margin-top: 0.85rem;
  padding-top: 0.75rem;
  border-top: 1px solid rgba(var(--v-border-color), calc(var(--v-border-opacity, 1) * 0.22));
  font-size: 0.78rem;
  font-weight: 600;
  color: rgba(var(--v-theme-on-surface), 0.62);
}

@media (max-width: 599px) {
  .stat-card__value {
    font-size: 1.05rem;
  }
}
</style>
