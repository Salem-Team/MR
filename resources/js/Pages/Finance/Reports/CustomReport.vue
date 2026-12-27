<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import ReportApplyFiltersButton from '@/components/reports/ReportApplyFiltersButton.vue'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import { useFinanceReportDownloads } from '@/composables/useFinanceReportDownloads'
import IncomeStatementMonthlyTrendChart from '@/components/finance/IncomeStatementMonthlyTrendChart.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import PeriodPresets from '@/components/finance/PeriodPresets.vue'
import OverviewColumnChart from '@/components/finance/OverviewColumnChart.vue'

const props = defineProps<{
  data: any
  report_type: string
  periods: Array<{ id: number; fiscal_year: number; period_number: number; name: string }>
  filters: {
    report_type?: string
    period_id?: string
    start_date?: string
    end_date?: string
  }
}>()

const { t } = useI18n()

const reportType = ref(props.filters?.report_type || 'income')
const selectedPeriod = ref(props.filters?.period_id || '')
const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')
const filterOpen = ref(false)

const reportTypeOptions = [
  { title: 'قائمة الدخل', value: 'income' },
  { title: 'ميزان المراجعة', value: 'trial_balance' },
  { title: 'الميزانية العمومية', value: 'balance_sheet' },
  { title: 'التدفق النقدي', value: 'cash_flow' },
  { title: 'تقرير المصروفات', value: 'expenses' },
]

function applyFilters() {
  router.get('/finance/reports/custom', {
    report_type: reportType.value || undefined,
    period_id: selectedPeriod.value || undefined,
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

const periodOptions = computed(() => {
  const options = [{ title: 'اختر الفترة', value: '' }]
  props.periods.forEach((period) => {
    options.push({ title: period.name || `${period.fiscal_year} - ${period.period_number}`, value: period.id.toString() })
  })
  return options
})

const reportTypeToExportSlug: Record<string, string> = {
  income: 'income-statement',
  trial_balance: 'trial-balance',
  balance_sheet: 'balance-sheet',
  cash_flow: 'cash-flow',
  expenses: 'expense-report',
}

const exportSlug = computed(() => reportTypeToExportSlug[reportType.value] || '')

const exportQuery = computed(() => ({
  period_id: selectedPeriod.value || undefined,
  start_date: startDate.value || undefined,
  end_date: endDate.value || undefined,
}))

const expenseLike = computed(() => reportType.value === 'expenses')

const {
  immediatePdfHref,
  immediateXlsxHref,
  exportBusy,
  queuePdf,
  queueXlsx,
} = useFinanceReportDownloads(exportSlug, exportQuery, {
  enabled: computed(() => !!exportSlug.value),
  includeExcel: computed(() => !expenseLike.value),
})

// Render different report types
const renderReport = computed(() => {
  if (!props.data)
    return null

  switch (props.report_type) {
    case 'income':
      return {
        title: 'قائمة الدخل',
        content: renderIncomeStatement(),
      }
    case 'trial_balance':
      return {
        title: 'ميزان المراجعة',
        content: renderTrialBalance(),
      }
    case 'balance_sheet':
      return {
        title: 'الميزانية العمومية',
        content: renderBalanceSheet(),
      }
    case 'cash_flow':
      return {
        title: 'التدفق النقدي',
        content: renderCashFlow(),
      }
    case 'expenses':
      return {
        title: 'تقرير المصروفات',
        content: renderExpenseReport(),
      }
    default:
      return {
        title: 'تقرير مخصص',
        content: null,
      }
  }
})

function renderIncomeStatement() {
  if (!props.data.revenue || !props.data.expenses)
    return null
  return {
    revenue: props.data.revenue,
    expenses: props.data.expenses,
    net_income: props.data.net_income,
  }
}

function renderTrialBalance() {
  if (!props.data.accounts)
    return null
  return props.data
}

function renderBalanceSheet() {
  if (!props.data.assets || !props.data.liabilities)
    return null
  return props.data
}

function renderCashFlow() {
  if (!props.data.operating_activities)
    return null
  return props.data
}

function renderExpenseReport() {
  if (!props.data.by_category)
    return null
  return props.data
}

const chart = computed(() => {
  const d = renderReport.value?.content
  if (!d)
    return null

  const single = (points: [string, unknown][]) => ({
    categories: points.map(p => p[0]),
    series: [{ name: 'القيمة', data: points.map(p => Number(p[1] ?? 0)) }],
  })

  switch (reportType.value) {
    case 'income':
      return single([['الإيرادات', d.revenue?.total], ['المصروفات', d.expenses?.total], ['الصافي', d.net_income]])
    case 'trial_balance':
      return single([['إجمالي المدين', d.total_debit], ['إجمالي الدائن', d.total_credit]])
    case 'balance_sheet':
      return single([['الأصول', d.assets?.total], ['الخصوم', d.liabilities?.total], ['حقوق الملكية', d.equity?.total]])
    case 'cash_flow':
      return single([['التشغيلية', d.operating_activities?.net], ['الاستثمارية', d.investing_activities?.net], ['التمويلية', d.financing_activities?.net]])
    case 'expenses':
      return single(Object.values(d.by_category as Record<string, { category: string; total: number }>).map(c => [c.category, c.total]))
    default:
      return null
  }
})
</script>

<template>
  <Head :title="t('Custom Report')" />

  <div class="index-page-layout reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="custom-finance-report reports-page-card">
          <ReportPageToolbar bar title="تقرير مخصص" back-to="/finance" back-label="المالية">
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
              <VBtn
                v-if="immediateXlsxHref"
                color="success"
                variant="tonal"
                class="text-none"
                :href="immediateXlsxHref"
                tag="a"
                prepend-icon="tabler-file-spreadsheet"
              >
                Excel فوري
              </VBtn>
              <VBtn variant="outlined" color="secondary" class="text-none" :loading="exportBusy" @click="queuePdf">
                طابور PDF
              </VBtn>
              <VBtn
                v-if="!expenseLike"
                variant="outlined"
                color="secondary"
                class="text-none"
                :loading="exportBusy"
                @click="queueXlsx"
              >
                طابور Excel
              </VBtn>
            </template>
          </ReportPageToolbar>

          <PeriodPresets />

          <VDivider />

          <VCardText>
            <!-- Flash messages -->
            <VAlert v-if="$page.props.flash?.success" type="success" variant="tonal" closable class="mb-4">
              {{ $page.props.flash.success }}
            </VAlert>
            <VAlert v-if="$page.props.flash?.error" type="error" variant="tonal" closable class="mb-4">
              {{ $page.props.flash.error }}
            </VAlert>

            <!-- Filters Section -->
            <div class="filter-section glass-card mb-4">
              <div class="filter-section__header" @click="filterOpen = !filterOpen">
                <div class="d-flex align-center gap-2">
                  <VIcon icon="tabler-adjustments" color="primary" size="20" />
                  <span class="text-subtitle-2 font-weight-bold">إعدادات التقرير</span>
                </div>
                <VBtn
                  class="filter-toggle-btn"
                  variant="tonal"
                  color="primary"
                  size="small"
                  :prepend-icon="filterOpen ? 'tabler-chevron-up' : 'tabler-chevron-down'"
                  @click.stop="filterOpen = !filterOpen"
                >
                  {{ filterOpen ? 'إخفاء' : 'ضبط التقرير' }}
                </VBtn>
              </div>
              <VExpandTransition>
                <div v-show="filterOpen" class="filter-section__body">
                  <VRow class="mt-3">
                    <VCol cols="12" md="3">
                      <AppSelect
                        v-model="reportType"
                        :items="reportTypeOptions"
                        label="نوع التقرير"
                        density="comfortable"
                        hide-details
                      />
                    </VCol>
                    <VCol cols="12" md="3">
                      <AppSelect
                        v-model="selectedPeriod"
                        :items="periodOptions"
                        label="الفترة المحاسبية"
                        density="comfortable"
                        hide-details
                      />
                    </VCol>
                    <VCol cols="12" md="2">
                      <AppDateTimePicker
                        v-model="startDate"
                        label="من تاريخ"
                        density="comfortable"
                        hide-details
                      />
                    </VCol>
                    <VCol cols="12" md="2">
                      <AppDateTimePicker
                        v-model="endDate"
                        label="إلى تاريخ"
                        density="comfortable"
                        hide-details
                      />
                    </VCol>
                    <VCol cols="12" md="2">
                      <ReportApplyFiltersButton block @apply="applyFilters">
                        تطبيق
                      </ReportApplyFiltersButton>
                    </VCol>
                  </VRow>
                </div>
              </VExpandTransition>
            </div>

            <!-- Report Content -->
            <div v-if="renderReport">
              <OverviewColumnChart
                v-if="chart"
                class="mb-4"
                :title="renderReport.title"
                :categories="chart.categories"
                :series="chart.series"
                empty-text="لا توجد بيانات في هذه الفترة."
              />
              <VCard
                variant="tonal"
                class="mb-4"
              >
                <VCardTitle>{{ renderReport.title }}</VCardTitle>
                <VDivider />
                <VCardText>
                  <!-- Income Statement -->
                  <template v-if="reportType === 'income' && renderReport.content">
                    <div class="income-summary-row mb-4">
                      <div class="income-stat-card income-stat-card--success">
                        <div class="income-stat-icon">
                          <VIcon icon="tabler-trending-up" size="20" />
                        </div>
                        <div class="income-stat-label">الإيرادات</div>
                        <div class="income-stat-value text-success">{{ formatCurrency(renderReport.content.revenue?.total || 0) }}</div>
                      </div>
                      <div class="income-stat-card income-stat-card--error">
                        <div class="income-stat-icon">
                          <VIcon icon="tabler-trending-down" size="20" />
                        </div>
                        <div class="income-stat-label">المصروفات</div>
                        <div class="income-stat-value text-error">{{ formatCurrency(renderReport.content.expenses?.total || 0) }}</div>
                      </div>
                      <div class="income-stat-card" :class="(renderReport.content.net_income || 0) >= 0 ? 'income-stat-card--success' : 'income-stat-card--error'">
                        <div class="income-stat-icon">
                          <VIcon icon="tabler-wallet" size="20" />
                        </div>
                        <div class="income-stat-label">صافي الدخل</div>
                        <div class="income-stat-value" :class="(renderReport.content.net_income || 0) >= 0 ? 'text-success' : 'text-error'">
                          {{ formatCurrency(renderReport.content.net_income || 0) }}
                        </div>
                      </div>
                    </div>
                    <IncomeStatementMonthlyTrendChart
                      :rows="renderReport.content.monthly_trend || []"
                      chart-id="custom-report-income-trend"
                    />
                  </template>

                  <!-- Trial Balance -->
                  <template v-else-if="reportType === 'trial_balance' && renderReport.content">
                    <div class="mb-3 d-flex flex-wrap gap-4 align-center">
                      <span class="text-body-1">
                        إجمالي المدين:
                        <strong>{{ formatCurrency(renderReport.content.total_debit || 0) }}</strong>
                      </span>
                      <span class="text-body-1">
                        إجمالي الدائن:
                        <strong>{{ formatCurrency(renderReport.content.total_credit || 0) }}</strong>
                      </span>
                      <VChip
                        size="small"
                        :color="renderReport.content.is_balanced ? 'success' : 'error'"
                        variant="tonal"
                      >
                        {{ renderReport.content.is_balanced ? 'متوازن' : 'غير متوازن' }}
                      </VChip>
                    </div>
                    <div class="report-table-wrap">
                      <VDataTable
                        :headers="[
                          { title: 'كود الحساب', key: 'account_code' },
                          { title: 'اسم الحساب', key: 'account_name' },
                          { title: 'الرصيد الافتتاحي', key: 'opening_balance' },
                          { title: 'مدين', key: 'debit_balance' },
                          { title: 'دائن', key: 'credit_balance' },
                          { title: 'صافي', key: 'net_balance' },
                        ]"
                        :items="renderReport.content.accounts || []"
                        class="elevation-0 no-sticky-actions-col"
                      >
                        <template #item.opening_balance="{ item }">
                          {{ formatCurrency(item.opening_balance ?? 0) }}
                        </template>
                        <template #item.debit_balance="{ item }">
                          {{ formatCurrency(item.debit_balance ?? 0) }}
                        </template>
                        <template #item.credit_balance="{ item }">
                          {{ formatCurrency(item.credit_balance ?? 0) }}
                        </template>
                        <template #item.net_balance="{ item }">
                          {{ formatCurrency(item.net_balance ?? 0) }}
                        </template>
                      </VDataTable>
                    </div>
                  </template>

                  <!-- Balance Sheet -->
                  <template v-else-if="reportType === 'balance_sheet' && renderReport.content">
                    <VRow>
                      <VCol cols="12">
                        <div class="text-h6 mb-2">
                          إجمالي الأصول: {{ formatCurrency(renderReport.content.assets?.total || 0) }}
                        </div>
                        <div class="text-h6 mb-2">
                          إجمالي الخصوم: {{ formatCurrency(renderReport.content.liabilities?.total || 0) }}
                        </div>
                        <div class="text-h6 mb-2">
                          حقوق الملكية: {{ formatCurrency(renderReport.content.equity?.total || 0) }}
                        </div>
                        <div class="text-body-2 text-medium-emphasis mb-2">
                          خصوم + حقوق ملكية:
                          {{ formatCurrency(renderReport.content.total_liabilities_equity || 0) }}
                        </div>
                        <VChip
                          size="small"
                          :color="renderReport.content.is_balanced ? 'success' : 'warning'"
                          variant="tonal"
                        >
                          {{ renderReport.content.is_balanced ? 'الميزانية متسقة' : 'فرق محتمل بين الأصول والخصوم' }}
                        </VChip>
                      </VCol>
                    </VRow>
                  </template>

                  <!-- Cash Flow -->
                  <template v-else-if="reportType === 'cash_flow' && renderReport.content">
                    <VCard
                      variant="tonal"
                      class="mb-2"
                    >
                      <VCardText>
                        الرصيد الافتتاحي: {{ formatCurrency(renderReport.content.opening_balance || 0) }}
                      </VCardText>
                    </VCard>
                    <VCard
                      variant="tonal"
                      class="mb-2"
                    >
                      <VCardText>
                        الأنشطة التشغيلية: {{ formatCurrency(renderReport.content.operating_activities?.net || 0) }}
                      </VCardText>
                    </VCard>
                    <VCard
                      variant="tonal"
                      class="mb-2"
                    >
                      <VCardText>
                        الأنشطة الاستثمارية: {{ formatCurrency(renderReport.content.investing_activities?.net || 0) }}
                      </VCardText>
                    </VCard>
                    <VCard
                      variant="tonal"
                      class="mb-2"
                    >
                      <VCardText>
                        الأنشطة التمويلية: {{ formatCurrency(renderReport.content.financing_activities?.net || 0) }}
                      </VCardText>
                    </VCard>
                    <VCard
                      variant="tonal"
                      class="mb-2"
                    >
                      <VCardText>
                        صافي التغيير: {{ formatCurrency(renderReport.content.net_change || 0) }}
                      </VCardText>
                    </VCard>
                    <VCard variant="tonal">
                      <VCardText>
                        الرصيد الختامي: {{ formatCurrency(renderReport.content.closing_balance || 0) }}
                      </VCardText>
                    </VCard>
                  </template>

                  <!-- Expense Report -->
                  <template v-else-if="reportType === 'expenses' && renderReport.content">
                    <div class="mb-3 text-body-1">
                      إجمالي المصروفات:
                      <strong>{{ formatCurrency(renderReport.content.total_expenses || 0) }}</strong>
                      <span class="text-medium-emphasis ms-2">
                        ({{ renderReport.content.total_count ?? 0 }} عملية)
                      </span>
                    </div>
                    <div class="report-table-wrap">
                      <VDataTable
                        :headers="[
                          { title: 'الفئة', key: 'category' },
                          { title: 'عدد العمليات', key: 'count' },
                          { title: 'الإجمالي', key: 'total' },
                        ]"
                        :items="renderReport.content.by_category || []"
                        class="elevation-0 no-sticky-actions-col"
                      >
                        <template #item.total="{ item }">
                          {{ formatCurrency(item.total ?? 0) }}
                        </template>
                      </VDataTable>
                    </div>
                  </template>

                  <!-- Default/No Data -->
                  <template v-else>
                    <VAlert
                      type="info"
                      variant="tonal"
                    >
                      اختر نوع التقرير والفترة لعرض البيانات
                    </VAlert>
                  </template>
                </VCardText>
              </VCard>
            </div>
            <div v-else class="py-6">
              <DsEmptyState
                title="اختر نوع التقرير"
                description="اختر نوع التقرير والفترة المحاسبية من الإعدادات أعلاه، ثم اضغط «تطبيق» لعرض البيانات."
                icon="tabler-chart-bar"
              />
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.filter-section {
  background: rgba(var(--v-theme-surface), 0.95) !important;
  backdrop-filter: blur(12px);
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 12px;
  padding: 1rem;
}

.filter-section__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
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

.income-summary-row {
  display: flex;
  gap: 1rem;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  scroll-snap-type: x mandatory;
  padding-bottom: 0.5rem;

  @media (min-width: 600px) {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    overflow-x: visible;
  }
}

.income-stat-card {
  min-width: 180px;
  flex-shrink: 0;
  border-radius: 12px;
  padding: 1rem 1.125rem;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
  scroll-snap-align: start;
  transition: transform 0.2s ease, box-shadow 0.2s ease;

  &:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
  }

  @media (min-width: 600px) { min-width: unset; }

  &--success {
    background: linear-gradient(135deg, rgba(var(--v-theme-success), 0.14) 0%, rgba(var(--v-theme-success), 0.04) 100%);
    border-color: rgba(var(--v-theme-success), 0.25) !important;
    .income-stat-icon { background: rgba(var(--v-theme-success), 0.15); color: rgb(var(--v-theme-success)); }
  }
  &--error {
    background: linear-gradient(135deg, rgba(var(--v-theme-error), 0.14) 0%, rgba(var(--v-theme-error), 0.04) 100%);
    border-color: rgba(var(--v-theme-error), 0.25) !important;
    .income-stat-icon { background: rgba(var(--v-theme-error), 0.15); color: rgb(var(--v-theme-error)); }
  }
}

.income-stat-icon {
  width: 36px;
  height: 36px;
  border-radius: 9px;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 0.2rem;
}

.income-stat-label {
  font-size: 0.72rem;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  font-weight: 600;
  color: rgba(var(--v-theme-on-surface), 0.65);
}

.income-stat-value {
  font-size: 1.1rem;
  font-weight: 800;
  line-height: 1.2;
  word-break: break-word;
}

.custom-finance-report .report-table-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.custom-finance-report .report-table-wrap :deep(.v-table) {
  min-width: 640px;
}
</style>
