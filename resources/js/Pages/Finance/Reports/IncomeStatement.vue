<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useBreakpoints } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import { useTheme } from 'vuetify'
import { getBarChartConfig, getDonutChartConfig } from '@core/libs/apex-chart/apexCharConfig'
import VueApexCharts from '@/shims/SafeVueApexCharts.vue'
import { useFinanceReportDownloads } from '@/composables/useFinanceReportDownloads'
import IncomeStatementMonthlyTrendChart from '@/components/finance/IncomeStatementMonthlyTrendChart.vue'
import ReportApplyFiltersButton from '@/components/reports/ReportApplyFiltersButton.vue'
import { formatDate } from '@/utils/date'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  data: {
    period?: { id: number; name: string } | null
    start_date: string
    end_date: string
    revenue: {
      items: Array<{
        account_code: string
        account_name: string
        amount: number
      }>
      total: number
    }
    expenses: {
      items: Array<{
        account_code: string
        account_name: string
        amount: number
      }>
      total: number
    }
    net_income: number
    gross_profit: number
    operating_income: number
    monthly_trend?: Array<{
      month: string
      label: string
      revenue: number
      expenses: number
      net: number
    }>
  }
  periods: Array<{ id: number; fiscal_year: number; period_number: number; name: string }>
  filters: {
    period_id?: string
    start_date?: string
    end_date?: string
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()
const layoutBp = useBreakpoints({ nav: 920 })
const isCompact = layoutBp.smaller('nav')

const selectedPeriod = ref(props.filters?.period_id || '')
const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')

const exportQuery = computed(() => ({
  period_id: selectedPeriod.value || undefined,
  start_date: startDate.value || undefined,
  end_date: endDate.value || undefined,
}))

const {
  immediatePdfHref,
  immediateXlsxHref,
  exportBusy,
  queuePdf,
  queueXlsx,
} = useFinanceReportDownloads('income-statement', exportQuery)

function applyFilters() {
  router.get('/finance/reports/income-statement', {
    period_id: selectedPeriod.value || undefined,
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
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
  router.get('/finance/reports/income-statement', {}, { preserveState: true, preserveScroll: true, replace: true })
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount)
}

const periodOptions = computed(() => {
  const options = [{ title: 'كل الفترات (حسب التواريخ)', value: '' }]
  props.periods.forEach((period) => {
    options.push({ title: period.name || `${period.fiscal_year} - ${period.period_number}`, value: period.id.toString() })
  })
  return options
})

const revenueHeaders = [
  { title: 'كود الحساب', key: 'account_code', align: 'start' as const },
  { title: 'اسم الحساب', key: 'account_name', align: 'start' as const },
  { title: 'المبلغ', key: 'amount', align: 'end' as const },
]

const expenseHeaders = [
  { title: 'كود الحساب', key: 'account_code', align: 'start' as const },
  { title: 'اسم الحساب', key: 'account_name', align: 'start' as const },
  { title: 'المبلغ', key: 'amount', align: 'end' as const },
]

const revenueTotal = computed(() => Number(props.data?.revenue?.total ?? 0))
const expensesTotal = computed(() => Number(props.data?.expenses?.total ?? 0))
const netIncomeVal = computed(() => Number(props.data?.net_income ?? 0))
const grossProfitVal = computed(() => Number(props.data?.gross_profit ?? 0))
const operatingIncomeVal = computed(() => Number(props.data?.operating_income ?? 0))

const periodSummaryLine = computed(() => {
  if (props.data?.period?.name)
    return `${props.data.period.name} · ${formatDate(props.data.start_date)} — ${formatDate(props.data.end_date)}`

  return `${formatDate(props.data.start_date)} — ${formatDate(props.data.end_date)}`
})

const hasActiveFilters = computed(() =>
  !!(selectedPeriod.value || startDate.value || endDate.value),
)

const plVolume = computed(() => revenueTotal.value + expensesTotal.value)

const plDonutSeries = computed(() => [revenueTotal.value, expensesTotal.value])

const plDonutOptions = computed(() => {
  const base = getDonutChartConfig(vuetifyTheme.current.value)
  return {
    ...base,
    labels: ['الإيرادات', 'المصروفات'],
    legend: { ...base.legend, position: 'bottom' as const },
  }
})

const expenseBarTop = computed(() => {
  const items = [...(props.data?.expenses?.items ?? [])]
  items.sort((a, b) => Math.abs(Number(b.amount)) - Math.abs(Number(a.amount)))
  return items.slice(0, 8)
})

const expenseBarOptions = computed(() => {
  const base = getBarChartConfig(vuetifyTheme.current.value)
  const cats = expenseBarTop.value.map(
    row => (row.account_name?.length > 28 ? `${row.account_name.slice(0, 28)}…` : row.account_name) || row.account_code,
  )
  return {
    ...base,
    chart: { ...base.chart, id: 'income-statement-expense-bar' },
    xaxis: {
      ...base.xaxis,
      categories: cats.length ? cats : ['—'],
    },
    colors: ['rgb(var(--v-theme-error))'],
  }
})

const expenseBarSeries = computed(() => [
  {
    name: 'المصروف',
    data: expenseBarTop.value.length ? expenseBarTop.value.map(r => Math.abs(Number(r.amount))) : [0],
  },
])
</script>

<template>
  <Head :title="t('Income Statement')" />

  <div class="premium-page-container income-statement-page reports-page-layout" dir="rtl">
    <!-- شريط علوي: عنوان + تنقّل -->
    <VCard class="glass-card is-hero-card mb-4 mb-md-6" elevation="0">
      <VCardText class="pa-4 pa-sm-6">
        <div class="d-flex flex-column flex-md-row align-md-center justify-space-between gap-4">
          <div class="min-w-0">
            <div class="d-flex align-center gap-2 mb-2 flex-wrap">
              <VChip size="small" variant="tonal" color="primary" class="font-weight-medium">
                تقرير مالي
              </VChip>
              <span class="text-caption text-medium-emphasis text-truncate">{{ periodSummaryLine }}</span>
            </div>
            <h1 class="text-h4 text-sm-h3 font-weight-bold mb-1">
              قائمة الدخل
            </h1>
            <p class="text-body-2 text-medium-emphasis mb-0 is-hero-sub">
              ملخص الإيرادات والمصروفات وصافي الربح أو الخسارة للفترة المحددة — مع رسوم بيانية وتصدير PDF / Excel.
            </p>
          </div>
          <div class="d-flex flex-wrap gap-2 align-stretch is-hero-actions">
            <VBtn
              variant="tonal"
              color="secondary"
              prepend-icon="tabler-layout-dashboard"
              class="flex-grow-1 flex-sm-grow-0"
              min-height="44"
              @click="router.visit('/reports')"
            >
              مركز التقارير
            </VBtn>
            <VBtn
              variant="text"
              prepend-icon="tabler-arrow-right"
              class="flex-grow-1 flex-sm-grow-0"
              min-height="44"
              @click="router.visit('/finance')"
            >
              لوحة المالية
            </VBtn>
          </div>
        </div>
      </VCardText>
    </VCard>

    <!-- فلاتر -->
    <VCard class="glass-card mb-4 mb-md-6" elevation="0">
      <VCardItem class="pb-0 pt-4 px-4 px-sm-6">
        <VCardTitle class="text-h6 font-weight-bold">
          نطاق التقرير
        </VCardTitle>
        <VCardSubtitle class="text-body-2">
          اختر فترة محاسبية أو حدّد تواريخ يدوياً ثم طبّق.
        </VCardSubtitle>
      </VCardItem>
      <VCardText class="pt-2 pb-4 px-4 px-sm-6">
        <div class="filter-glass-container">
          <VRow>
            <VCol cols="12" md="4">
              <AppSelect
                v-model="selectedPeriod"
                :items="periodOptions"
                item-title="title"
                item-value="value"
                label="الفترة المحاسبية"
                prepend-inner-icon="tabler-calendar-event"
                density="comfortable"
                hide-details
              />
            </VCol>
            <VCol cols="12" sm="6" md="3">
              <AppDateTimePicker
                v-model="startDate"
                label="من تاريخ"
                prepend-inner-icon="tabler-calendar"
                density="comfortable"
                hide-details
              />
            </VCol>
            <VCol cols="12" sm="6" md="3">
              <AppDateTimePicker
                v-model="endDate"
                label="إلى تاريخ"
                prepend-inner-icon="tabler-calendar-time"
                density="comfortable"
                hide-details
              />
            </VCol>
            <VCol cols="12" md="2" class="d-flex flex-column gap-2 justify-end">
              <ReportApplyFiltersButton
                block
                @apply="applyFilters"
              >
                تطبيق
              </ReportApplyFiltersButton>
              <VBtn
                v-if="hasActiveFilters"
                variant="text"
                size="small"
                block
                @click="clearFilters"
              >
                مسح الفلاتر
              </VBtn>
            </VCol>
          </VRow>
        </div>

        <VDivider class="my-4" />

        <div
          class="d-flex flex-column flex-sm-row flex-wrap align-stretch align-sm-center gap-2 is-export-row"
        >
          <span class="text-caption text-medium-emphasis me-sm-2">تصدير بنفس النطاق:</span>
          <VBtn
            v-if="immediatePdfHref"
            color="primary"
            prepend-icon="tabler-file-type-pdf"
            class="flex-grow-1 flex-sm-grow-0 text-none"
            min-height="44"
            :href="immediatePdfHref"
            tag="a"
          >
            PDF فوري
          </VBtn>
          <VBtn
            v-if="immediateXlsxHref"
            color="success"
            variant="tonal"
            prepend-icon="tabler-file-spreadsheet"
            class="flex-grow-1 flex-sm-grow-0 text-none"
            min-height="44"
            :href="immediateXlsxHref"
            tag="a"
          >
            Excel فوري
          </VBtn>
          <VBtn
            variant="outlined"
            color="secondary"
            class="flex-grow-1 flex-sm-grow-0 text-none"
            min-height="44"
            :loading="exportBusy"
            @click="queuePdf"
          >
            طابور PDF
          </VBtn>
          <VBtn
            variant="outlined"
            color="secondary"
            class="flex-grow-1 flex-sm-grow-0 text-none"
            min-height="44"
            :loading="exportBusy"
            @click="queueXlsx"
          >
            طابور Excel
          </VBtn>
        </div>
      </VCardText>
    </VCard>

    <!-- مؤشرات -->
    <VRow class="match-height mb-4 mb-md-6">
      <VCol cols="12" sm="6" lg="3">
        <VCard class="glass-card is-kpi-card is-kpi--revenue h-100" elevation="0">
          <VCardText class="pa-4 pa-sm-5">
            <div class="d-flex align-center justify-space-between gap-2 mb-2">
              <span class="text-overline text-medium-emphasis">إجمالي الإيرادات</span>
              <VAvatar size="40" rounded="lg" class="is-kpi-avatar is-kpi-avatar--success">
                <VIcon icon="tabler-trending-up" size="22" />
              </VAvatar>
            </div>
            <div class="text-h5 font-weight-bold text-success">
              {{ formatCurrency(revenueTotal) }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" lg="3">
        <VCard class="glass-card is-kpi-card is-kpi--expense h-100" elevation="0">
          <VCardText class="pa-4 pa-sm-5">
            <div class="d-flex align-center justify-space-between gap-2 mb-2">
              <span class="text-overline text-medium-emphasis">إجمالي المصروفات</span>
              <VAvatar size="40" rounded="lg" class="is-kpi-avatar is-kpi-avatar--error">
                <VIcon icon="tabler-trending-down" size="22" />
              </VAvatar>
            </div>
            <div class="text-h5 font-weight-bold text-error">
              {{ formatCurrency(expensesTotal) }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" lg="3">
        <VCard class="glass-card is-kpi-card h-100" elevation="0">
          <VCardText class="pa-4 pa-sm-5">
            <div class="d-flex align-center justify-space-between gap-2 mb-2">
              <span class="text-overline text-medium-emphasis">مجمل الربح</span>
              <VAvatar size="40" rounded="lg" class="is-kpi-avatar is-kpi-avatar--info">
                <VIcon icon="tabler-percentage" size="22" />
              </VAvatar>
            </div>
            <div
              class="text-h5 font-weight-bold"
              :class="grossProfitVal >= 0 ? 'text-info' : 'text-warning'"
            >
              {{ formatCurrency(grossProfitVal) }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" lg="3">
        <VCard
          class="glass-card is-kpi-card is-kpi--net h-100"
          :class="netIncomeVal >= 0 ? 'is-kpi--net-positive' : 'is-kpi--net-negative'"
          elevation="0"
        >
          <VCardText class="pa-4 pa-sm-5">
            <div class="d-flex align-center justify-space-between gap-2 mb-2">
              <span class="text-overline text-medium-emphasis">صافي الدخل</span>
              <VAvatar size="40" rounded="lg" class="is-kpi-avatar" :class="netIncomeVal >= 0 ? 'is-kpi-avatar--success' : 'is-kpi-avatar--error'">
                <VIcon :icon="netIncomeVal >= 0 ? 'tabler-circle-check' : 'tabler-alert-circle'" size="22" />
              </VAvatar>
            </div>
            <div
              class="text-h5 font-weight-bold"
              :class="netIncomeVal >= 0 ? 'text-success' : 'text-error'"
            >
              {{ formatCurrency(netIncomeVal) }}
            </div>
            <VChip
              v-if="!isCompact"
              size="x-small"
              class="mt-2"
              :color="netIncomeVal >= 0 ? 'success' : 'error'"
              variant="tonal"
            >
              تشغيلي: {{ formatCurrency(operatingIncomeVal) }}
            </VChip>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- اتجاه شهري -->
    <VCard class="glass-card mb-4 mb-md-6" elevation="0">
      <VCardItem class="pb-0 pt-4 px-4 px-sm-6">
        <VCardTitle class="text-h6 font-weight-bold">
          اتجاه الإيرادات والمصروفات (شهري)
        </VCardTitle>
      </VCardItem>
      <VCardText class="px-2 px-sm-4 pb-4">
        <IncomeStatementMonthlyTrendChart
          :rows="data.monthly_trend || []"
          chart-id="income-statement-trend-line"
        />
      </VCardText>
    </VCard>

    <!-- رسوم -->
    <VRow
      v-if="plVolume > 0.01 || expenseBarTop.length"
      class="mb-4 mb-md-6"
    >
      <VCol cols="12" lg="5">
        <VCard class="glass-card h-100" elevation="0">
          <VCardItem class="pb-0 pt-4 px-4">
            <VCardTitle class="text-subtitle-1 font-weight-bold">
              توزيع الإيرادات والمصروفات
            </VCardTitle>
          </VCardItem>
          <VCardText class="pt-0 pb-4">
            <VueApexCharts
              v-if="plVolume > 0.01"
              type="donut"
              :height="isCompact ? 260 : 300"
              :options="plDonutOptions"
              :series="plDonutSeries"
            />
            <div
              v-else
              class="text-medium-emphasis text-body-2 pa-8 text-center"
            >
              لا توجد أرصدة كافية في الفترة لعرض الرسم.
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" lg="7">
        <VCard class="glass-card h-100" elevation="0">
          <VCardItem class="pb-0 pt-4 px-4">
            <VCardTitle class="text-subtitle-1 font-weight-bold">
              أعلى حسابات المصروف
            </VCardTitle>
          </VCardItem>
          <VCardText class="pt-0 pb-4">
            <VueApexCharts
              v-if="expenseBarTop.length"
              type="bar"
              :height="isCompact ? 280 : 320"
              :options="expenseBarOptions"
              :series="expenseBarSeries"
            />
            <DsEmptyState
              v-else
              compact
              class="pa-4"
              title="لا مصروفات لعرضها في الرسم"
              description="لا توجد بنود مصروفات ضمن الفترة لبناء أعلى الحسابات — قد تعكس ذلك عدم تسجيل مصروفات أو نطاق تواريخ ضيقاً."
              icon="tabler-chart-bar"
            />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- تفاصيل الفترة -->
    <VAlert
      v-if="data.period"
      type="info"
      variant="tonal"
      class="mb-4 mb-md-6 rounded-lg"
      border="start"
    >
      <div class="text-body-1 font-weight-medium">
        {{ data.period.name }}
      </div>
      <div class="text-body-2 text-medium-emphasis">
        من {{ formatDate(data.start_date) }} إلى {{ formatDate(data.end_date) }}
      </div>
    </VAlert>

    <!-- جداول -->
    <VRow>
      <VCol cols="12" lg="6">
        <VCard class="glass-card is-table-card mb-4 mb-lg-0" elevation="0">
          <VCardTitle class="text-h6 font-weight-bold pt-4 px-4 d-flex align-center gap-2 text-success">
            <VIcon icon="tabler-coins" size="22" />
            الإيرادات
          </VCardTitle>
          <VDivider />
          <VCardText>
            <div class="report-table-wrap">
              <VDataTable
                :headers="revenueHeaders"
                :items="data.revenue.items"
                :items-per-page="10"
                class="elevation-0 no-sticky-actions-col is-data-table"
                density="comfortable"
              >
                <template #item.amount="{ item }">
                  <span class="text-success font-weight-bold tabular-nums">
                    {{ formatCurrency(item.amount) }}
                  </span>
                </template>
              </VDataTable>
            </div>
            <VDivider class="my-4" />
            <div class="d-flex justify-space-between align-center flex-wrap gap-2">
              <span class="text-body-2 text-medium-emphasis">الإجمالي</span>
              <span class="text-h6 font-weight-bold text-success tabular-nums">
                {{ formatCurrency(data.revenue.total) }}
              </span>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" lg="6">
        <VCard class="glass-card is-table-card" elevation="0">
          <VCardTitle class="text-h6 font-weight-bold pt-4 px-4 d-flex align-center gap-2 text-error">
            <VIcon icon="tabler-receipt-2" size="22" />
            المصروفات
          </VCardTitle>
          <VDivider />
          <VCardText>
            <div class="report-table-wrap">
              <VDataTable
                :headers="expenseHeaders"
                :items="data.expenses.items"
                :items-per-page="10"
                class="elevation-0 no-sticky-actions-col is-data-table"
                density="comfortable"
              >
                <template #item.amount="{ item }">
                  <span class="text-error font-weight-bold tabular-nums">
                    {{ formatCurrency(item.amount) }}
                  </span>
                </template>
              </VDataTable>
            </div>
            <VDivider class="my-4" />
            <div class="d-flex justify-space-between align-center flex-wrap gap-2">
              <span class="text-body-2 text-medium-emphasis">الإجمالي</span>
              <span class="text-h6 font-weight-bold text-error tabular-nums">
                {{ formatCurrency(data.expenses.total) }}
              </span>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- ملخص صافي الدخل -->
    <VCard
      class="glass-card mt-4 mt-md-6 is-summary-card"
      :class="data.net_income >= 0 ? 'is-summary--profit' : 'is-summary--loss'"
      elevation="0"
    >
      <VCardText class="pa-4 pa-sm-6">
        <VRow align="center">
          <VCol cols="12" md="7">
            <h2 class="text-h5 font-weight-bold mb-4">
              ملخص النتيجة
            </h2>
            <div class="d-flex flex-column gap-3">
              <div class="d-flex justify-space-between align-center flex-wrap gap-2">
                <span class="text-body-1">إجمالي الإيرادات</span>
                <span class="text-h6 text-success font-weight-bold tabular-nums">{{ formatCurrency(data.revenue.total) }}</span>
              </div>
              <div class="d-flex justify-space-between align-center flex-wrap gap-2">
                <span class="text-body-1">إجمالي المصروفات</span>
                <span class="text-h6 text-error font-weight-bold tabular-nums">{{ formatCurrency(data.expenses.total) }}</span>
              </div>
              <div class="d-flex justify-space-between align-center flex-wrap gap-2">
                <span class="text-body-1 text-medium-emphasis">مجمل الربح</span>
                <span class="text-body-1 font-weight-semibold tabular-nums">{{ formatCurrency(grossProfitVal) }}</span>
              </div>
              <div class="d-flex justify-space-between align-center flex-wrap gap-2">
                <span class="text-body-1 text-medium-emphasis">دخل تشغيلي</span>
                <span class="text-body-1 font-weight-semibold tabular-nums">{{ formatCurrency(operatingIncomeVal) }}</span>
              </div>
            </div>
          </VCol>
          <VCol cols="12" md="5" class="text-md-center">
            <div class="text-body-2 text-medium-emphasis mb-1">
              صافي الدخل
            </div>
            <div
              :class="data.net_income >= 0 ? 'text-success' : 'text-error'"
              class="text-h3 font-weight-bold tabular-nums mb-2"
            >
              {{ formatCurrency(data.net_income) }}
            </div>
            <VChip
              :color="data.net_income >= 0 ? 'success' : 'error'"
              size="large"
              variant="flat"
              class="font-weight-bold"
            >
              {{ data.net_income >= 0 ? 'ربح' : 'خسارة' }}
            </VChip>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
.income-statement-page {
  padding-bottom: 2rem;
}

.is-hero-sub {
  max-width: 52rem;
  line-height: 1.55;
}

.is-hero-card {
  border-inline-start: 4px solid rgb(var(--v-theme-primary));
}

.is-kpi-card {
  transition: box-shadow 0.2s ease, transform 0.2s ease;
  &:hover {
    box-shadow: 0 8px 28px rgba(0, 0, 0, 0.08);
    transform: translateY(-2px);
  }
}

.is-kpi-avatar {
  background: rgba(var(--v-theme-on-surface), 0.06) !important;
}
.is-kpi-avatar--success {
  background: rgba(var(--v-theme-success), 0.15) !important;
  color: rgb(var(--v-theme-success)) !important;
}
.is-kpi-avatar--error {
  background: rgba(var(--v-theme-error), 0.15) !important;
  color: rgb(var(--v-theme-error)) !important;
}
.is-kpi-avatar--info {
  background: rgba(var(--v-theme-info), 0.15) !important;
  color: rgb(var(--v-theme-info)) !important;
}

.is-kpi--net-positive {
  border-inline-start: 3px solid rgb(var(--v-theme-success));
}
.is-kpi--net-negative {
  border-inline-start: 3px solid rgb(var(--v-theme-error));
}

.report-table-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  border-radius: 10px;
}

.report-table-wrap :deep(.v-table) {
  min-width: min(100%, 480px);
}

.is-data-table :deep(thead th) {
  font-weight: 700 !important;
  font-size: 0.75rem;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  white-space: nowrap;
}

.tabular-nums {
  font-variant-numeric: tabular-nums;
}

.is-summary-card {
  border: 1px solid rgba(var(--v-border-color), 0.2);
}
.is-summary--profit {
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-success), 0.08) 0%,
    rgba(var(--v-theme-surface), 1) 48%
  ) !important;
}
.is-summary--loss {
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-error), 0.08) 0%,
    rgba(var(--v-theme-surface), 1) 48%
  ) !important;
}

@media (max-width: 599px) {
  .is-export-row {
    .v-btn {
      min-height: 44px;
    }
  }
}
</style>
