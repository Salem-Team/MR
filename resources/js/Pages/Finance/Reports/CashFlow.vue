<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useTheme } from 'vuetify'
import { getBarChartConfig } from '@core/libs/apex-chart/apexCharConfig'
import VueApexCharts from '@/shims/SafeVueApexCharts.vue'
import ReportApplyFiltersButton from '@/components/reports/ReportApplyFiltersButton.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { formatDate } from '@/utils/date'
import { useFinanceReportDownloads } from '@/composables/useFinanceReportDownloads'

const props = defineProps<{
  data: {
    period?: { id: number; name: string } | null
    start_date: string
    end_date: string
    opening_balance: number
    operating_activities: {
      net_income: number
      adjustments?: Array<unknown>
      net: number
    }
    investing_activities: {
      purchases: number
      sales: number
      net: number
    }
    financing_activities: {
      loans: number
      repayments: number
      equity?: number
      net: number
    }
    other_activities?: { net: number }
    net_change: number
    closing_balance: number
  }
  periods: Array<{ id: number; fiscal_year: number; period_number: number; name: string }>
  filters: {
    period_id?: string
    start_date?: string
    end_date?: string
  }
}>()

const vuetifyTheme = useTheme()

const filterOpen = ref(false)

const selectedPeriod = ref(props.filters?.period_id != null && props.filters?.period_id !== ''
  ? String(props.filters.period_id)
  : '')

const startDate = ref(props.filters?.start_date ?? '')
const endDate = ref(props.filters?.end_date ?? '')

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
} = useFinanceReportDownloads('cash-flow', exportQuery)

const periodOptions = computed(() => {
  const options = [{ title: 'الفترة المحاسبية (اختياري)', value: '' }]
  ;(props.periods ?? []).forEach((period) => {
    options.push({
      title: period.name || `${period.fiscal_year} - ${period.period_number}`,
      value: String(period.id),
    })
  })
  return options
})

function applyFilters() {
  router.get('/finance/reports/cash-flow', {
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

/** صافي التدفق لكل نشاط — للرسم البياني (بيانات التقرير) */
const activityBarOptions = computed(() => {
  const base = getBarChartConfig(vuetifyTheme.current.value)
  return {
    ...base,
    chart: { ...base.chart, id: 'cash-flow-activity-bar', toolbar: { show: false } },
    plotOptions: {
      bar: {
        borderRadius: 8,
        columnWidth: '52%',
        horizontal: false,
      },
    },
    colors: ['rgb(var(--v-theme-primary))'],
    xaxis: {
      ...base.xaxis,
      categories: ['التشغيل', 'الاستثمار', 'التمويل'],
    },
  }
})

const activityBarSeries = computed(() => {
  const d = props.data
  if (!d)
    return [{ name: 'صافي التدفق', data: [0, 0, 0] }]

  return [
    {
      name: 'صافي التدفق',
      data: [
        Number(d.operating_activities?.net ?? 0),
        Number(d.investing_activities?.net ?? 0),
        Number(d.financing_activities?.net ?? 0),
      ],
    },
  ]
})
</script>

<template>
  <Head title="تقرير التدفق النقدي" />

  <div class="cash-flow-page min-h-screen overflow-x-hidden reports-page-layout" dir="rtl">
    <!-- Flash messages -->
    <div class="flash-wrap">
      <VAlert v-if="$page.props.flash?.success" type="success" variant="tonal" closable class="mb-3">
        {{ $page.props.flash.success }}
      </VAlert>
      <VAlert v-if="$page.props.flash?.error" type="error" variant="tonal" closable class="mb-3">
        {{ $page.props.flash.error }}
      </VAlert>
    </div>

    <!-- Header -->
    <div class="cash-flow-header">
      <div class="cash-flow-header-inner">
        <div class="header-icon-wrap">
          <VIcon icon="tabler-currency-dollar" size="32" />
        </div>
        <div class="flex-grow-1">
          <h1 class="cash-flow-title">
            تقرير التدفق النقدي
          </h1>
          <p class="cash-flow-subtitle">
            عرض التدفقات النقدية من الأنشطة التشغيلية والاستثمارية والتمويلية
          </p>
        </div>
        <VBtn
          variant="text"
          color="primary"
          class="report-back-btn"
          @click="router.visit('/reports')"
        >
          <VIcon icon="tabler-arrow-right" start />
          رجوع للتقارير
        </VBtn>
      </div>
    </div>

    <!-- Filters -->
    <div class="cash-flow-filters glass-card">
      <div class="filters-header" @click="filterOpen = !filterOpen">
        <h2 class="filters-title text-primary">
          <VIcon icon="tabler-filter" class="me-2" />
          البحث والتصفية
        </h2>
        <div class="d-flex align-center gap-2">
          <div class="export-btns-row d-none d-desktop-flex">
            <VBtn
              v-if="immediatePdfHref"
              color="primary"
              variant="tonal"
              size="small"
              class="text-none"
              :href="immediatePdfHref"
              tag="a"
              prepend-icon="tabler-file-type-pdf"
              @click.stop
            >
              PDF
            </VBtn>
            <VBtn
              v-if="immediateXlsxHref"
              color="success"
              variant="tonal"
              size="small"
              class="text-none"
              :href="immediateXlsxHref"
              tag="a"
              prepend-icon="tabler-file-spreadsheet"
              @click.stop
            >
              Excel
            </VBtn>
          </div>
          <VBtn
            class="filter-toggle-mobile-btn"
            variant="tonal"
            color="primary"
            size="small"
            :prepend-icon="filterOpen ? 'tabler-filter-off' : 'tabler-filter'"
            @click.stop="filterOpen = !filterOpen"
          >
            {{ filterOpen ? 'إخفاء' : 'بحث وتصفية' }}
          </VBtn>
        </div>
      </div>

      <VExpandTransition>
        <div v-show="filterOpen" class="filter-body">
          <VRow class="mt-3">
            <VCol cols="12" sm="6" md="3">
              <AppSelect
                v-model="selectedPeriod"
                :items="periodOptions"
                label="الفترة المحاسبية"
                density="comfortable"
                hide-details
              />
            </VCol>
            <VCol cols="12" sm="6" md="3">
              <AppDateTimePicker
                v-model="startDate"
                label="من التاريخ"
                density="comfortable"
                hide-details
              />
            </VCol>
            <VCol cols="12" sm="6" md="3">
              <AppDateTimePicker
                v-model="endDate"
                label="إلى التاريخ"
                density="comfortable"
                hide-details
              />
            </VCol>
            <VCol cols="12" sm="6" md="3" class="d-flex gap-2 align-center flex-wrap">
              <ReportApplyFiltersButton @apply="applyFilters">
                عرض التقرير
              </ReportApplyFiltersButton>
            </VCol>
          </VRow>
          <div class="export-btns-row mt-3 d-flex flex-wrap gap-2">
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
            <VBtn variant="tonal" color="secondary" class="text-none" prepend-icon="tabler-file-type-pdf" :loading="exportBusy" @click="queuePdf">
              طابور PDF
            </VBtn>
            <VBtn variant="tonal" color="secondary" class="text-none" prepend-icon="tabler-file-spreadsheet" :loading="exportBusy" @click="queueXlsx">
              طابور Excel
            </VBtn>
          </div>
        </div>
      </VExpandTransition>
    </div>

    <!-- Report content -->
    <div v-if="data" class="cash-flow-report">
      <div class="report-inner-header">
        <p class="report-period">
          من {{ formatDate(data.start_date) }} إلى {{ formatDate(data.end_date) }}
        </p>
      </div>

      <!-- KPI + chart (بيانات التقرير) -->
      <div class="cash-flow-kpi-row">
        <div class="kpi-card kpi-opening">
          <div class="kpi-icon-wrap">
            <VIcon icon="tabler-wallet" size="22" />
          </div>
          <span class="kpi-label">الرصيد الافتتاحي</span>
          <span class="kpi-value">{{ formatCurrency(data.opening_balance) }}</span>
        </div>
        <div class="kpi-card kpi-net">
          <div class="kpi-icon-wrap">
            <VIcon icon="tabler-trending-up" size="22" />
          </div>
          <span class="kpi-label">صافي التغير</span>
          <span
            class="kpi-value"
            :class="data.net_change >= 0 ? 'text-success' : 'text-error'"
          >
            {{ formatCurrency(data.net_change) }}
          </span>
        </div>
        <div class="kpi-card kpi-closing">
          <div class="kpi-icon-wrap">
            <VIcon icon="tabler-flag-check" size="22" />
          </div>
          <span class="kpi-label">الرصيد النهائي</span>
          <span class="kpi-value text-primary">{{ formatCurrency(data.closing_balance) }}</span>
        </div>
      </div>

      <div class="cash-flow-chart-wrap mb-6">
        <h3 class="chart-block-title text-primary">
          صافي التدفق حسب نوع النشاط
        </h3>
        <VueApexCharts
          type="bar"
          height="300"
          :options="activityBarOptions"
          :series="activityBarSeries"
        />
      </div>

      <div class="report-sections">
        <!-- Opening balance -->
        <div class="section-row opening-row">
          <span class="section-label">الرصيد الافتتاحي</span>
          <span class="section-value">{{ formatCurrency(data.opening_balance) }}</span>
        </div>
        <VDivider class="section-divider" />

        <!-- Operating -->
        <h3 class="section-heading text-primary">
          أنشطة التشغيل
        </h3>
        <div class="subsection-row bg-gray-50">
          <span>صافي الدخل</span>
          <span>{{ formatCurrency(data.operating_activities.net_income) }}</span>
        </div>
        <div class="subsection-total border-primary">
          <span class="font-weight-bold">صافي التدفقات التشغيلية</span>
          <span
            class="font-weight-bold"
            :class="data.operating_activities.net >= 0 ? 'text-success' : 'text-error'"
          >
            {{ formatCurrency(data.operating_activities.net) }}
          </span>
        </div>

        <!-- Investing -->
        <h3 class="section-heading mt-6 text-primary">
          أنشطة الاستثمار
        </h3>
        <div class="subsection-row bg-gray-50">
          <span>المشتريات</span>
          <span class="text-error">({{ formatCurrency(data.investing_activities.purchases) }})</span>
        </div>
        <div class="subsection-row bg-gray-50">
          <span>المبيعات</span>
          <span class="text-success">{{ formatCurrency(data.investing_activities.sales) }}</span>
        </div>
        <div class="subsection-total border-primary">
          <span class="font-weight-bold">صافي التدفقات الاستثمارية</span>
          <span
            class="font-weight-bold"
            :class="data.investing_activities.net >= 0 ? 'text-success' : 'text-error'"
          >
            {{ formatCurrency(data.investing_activities.net) }}
          </span>
        </div>

        <!-- Financing -->
        <h3 class="section-heading mt-6 text-primary">
          أنشطة التمويل
        </h3>
        <div class="subsection-row bg-gray-50">
          <span>القروض</span>
          <span class="text-success">{{ formatCurrency(data.financing_activities.loans) }}</span>
        </div>
        <div class="subsection-row bg-gray-50">
          <span>السداد</span>
          <span class="text-error">({{ formatCurrency(data.financing_activities.repayments) }})</span>
        </div>
        <div v-if="data.financing_activities.equity" class="subsection-row bg-gray-50">
          <span>حقوق الملكية (رأس المال والمسحوبات)</span>
          <span :class="data.financing_activities.equity >= 0 ? 'text-success' : 'text-error'">{{ formatCurrency(data.financing_activities.equity) }}</span>
        </div>
        <div class="subsection-total border-primary">
          <span class="font-weight-bold">صافي التدفقات التمويلية</span>
          <span
            class="font-weight-bold"
            :class="data.financing_activities.net >= 0 ? 'text-success' : 'text-error'"
          >
            {{ formatCurrency(data.financing_activities.net) }}
          </span>
        </div>

        <div v-if="data.other_activities?.net" class="subsection-total border-primary mt-6">
          <span class="font-weight-bold">صافي الأنشطة الأخرى</span>
          <span
            class="font-weight-bold"
            :class="data.other_activities.net >= 0 ? 'text-success' : 'text-error'"
          >
            {{ formatCurrency(data.other_activities.net) }}
          </span>
        </div>

        <!-- Net change & Closing -->
        <div class="final-section">
          <div class="section-row">
            <span class="font-weight-bold">صافي التغير في النقدية</span>
            <span
              class="font-weight-bold"
              :class="data.net_change >= 0 ? 'text-success' : 'text-error'"
            >
              {{ formatCurrency(data.net_change) }}
            </span>
          </div>
          <div class="section-row closing-row">
            <span class="font-weight-bold text-primary">الرصيد النهائي</span>
            <span class="font-weight-bold closing-value text-primary">
              {{ formatCurrency(data.closing_balance) }}
            </span>
          </div>
        </div>
      </div>
    </div>
    <div v-else class="cash-flow-empty">
      <DsEmptyState
        title="لا توجد بيانات للتدفق النقدي"
        description="اختر فترة محاسبية أو نطاق تاريخي ثم اضغط «عرض التقرير» لتحميل بيانات التدفق النقدي."
        icon="tabler-currency-dollar"
      />
    </div>
  </div>
</template>

<style lang="scss" scoped>
.cash-flow-page {
  background: rgb(var(--v-theme-surface));
}

.flash-wrap {
  max-width: 90rem;
  margin-inline: auto;
  padding: 0.75rem 0.75rem 0;
}

.cash-flow-empty {
  max-width: 90rem;
  margin-inline: auto;
  padding: 3rem 1rem;
}

.cash-flow-header {
  padding: 1rem 1.5rem 2rem;
  position: relative;
  background: rgb(var(--v-theme-primary));
  background-image: linear-gradient(135deg, rgba(0, 0, 0, 0.15) 0%, transparent 60%);
}

.cash-flow-header-inner {
  max-width: 90rem;
  margin-inline: auto;
  padding: 1rem 0.75rem 1.5rem;
  display: flex;
  align-items: center;
  gap: 1rem;
}

.header-icon-wrap {
  width: 64px;
  height: 64px;
  border-radius: 1rem;
  background: rgba(var(--v-theme-on-primary), 0.2);
  backdrop-filter: blur(8px);
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  color: rgb(var(--v-theme-on-primary));
}

.cash-flow-title {
  font-size: 1.5rem;
  font-weight: 700;
  color: rgb(var(--v-theme-on-primary));
  margin: 0 0 0.25rem 0;
}

@media (min-width: 768px) {
  .cash-flow-title { font-size: 1.875rem; }
}

@media (min-width: 1024px) {
  .cash-flow-title { font-size: 2.25rem; }
}

.cash-flow-subtitle {
  font-size: 0.875rem;
  color: rgba(var(--v-theme-on-primary), 0.9);
  margin: 0;
}

@media (min-width: 768px) {
  .cash-flow-subtitle { font-size: 1rem; }
}

.cash-flow-filters {
  max-width: 90rem;
  margin-inline: auto;
  margin-top: -1.5rem;
  padding: 1rem 0.75rem;
  position: relative;
  z-index: 10;
  background: rgba(var(--v-theme-surface), 0.95) !important;
  backdrop-filter: blur(16px);
  border-radius: 1rem;
  box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

@media (min-width: 768px) {
  .cash-flow-filters { margin-top: -2rem; border-radius: 1.25rem; }
}

@media (min-width: 1024px) {
  .cash-flow-filters { border-radius: 1.5rem; }
}

.filters-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
}

.filters-title {
  font-weight: 700;
  font-size: 1.125rem;
  margin: 0;
  display: flex;
  align-items: center;
}

.filter-toggle-mobile-btn {
  @media (min-width: 920px) {
    display: none !important;
  }
}

.d-none.d-desktop-flex {
  display: none !important;
  @media (min-width: 920px) {
    display: flex !important;
    gap: 0.5rem;
  }
}

.filter-body {
  @media (min-width: 920px) {
    display: block !important;
  }
}

.export-btns-row {
  @media (min-width: 920px) {
    display: none !important;
  }
}

/* On desktop, always show filter body */
@media (min-width: 920px) {
  .filter-body {
    display: block !important;
  }
}

.cash-flow-report {
  max-width: 90rem;
  margin-inline: auto;
  padding: 1.5rem 0.75rem 2rem;
  background: rgb(var(--v-theme-surface));
  border-radius: 1rem;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

@media (min-width: 768px) {
  .cash-flow-report { border-radius: 1.25rem; padding: 2rem 1rem; }
}

@media (min-width: 1024px) {
  .cash-flow-report { border-radius: 1.5rem; padding: 2rem 1.5rem; }
}

.report-inner-header {
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgba(var(--v-theme-primary), 0.06);
  padding: 1rem 1.25rem;
  margin: -1.5rem -0.75rem 1.5rem -0.75rem;
  border-radius: 1rem 1rem 0 0;
}

@media (min-width: 768px) {
  .report-inner-header { margin: -2rem -1rem 1.5rem -1rem; padding: 1rem 1.5rem; }
}

.report-title {
  font-size: 1.25rem;
  font-weight: 700;
  margin: 0 0 0.25rem 0;
}

@media (min-width: 640px) {
  .report-title { font-size: 1.5rem; }
}

.report-period {
  font-size: 0.75rem;
  color: rgb(var(--v-theme-on-surface));
  opacity: 0.7;
  margin: 0;
}

@media (min-width: 640px) {
  .report-period { font-size: 0.875rem; }
}

.report-sections {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.section-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 0.5rem 0.75rem;
}

.section-label,
.section-value {
  font-size: 0.9375rem;
}

.section-divider {
  margin: 0.25rem 0;
}

.section-heading {
  font-size: 1.125rem;
  font-weight: 700;
  margin: 0.5rem 0 0.75rem 0;
}

@media (min-width: 640px) {
  .section-heading { font-size: 1.25rem; }
}

.subsection-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 0.5rem 0.75rem;
  border-radius: 0.75rem;
  margin-bottom: 0.25rem;
}

.subsection-total {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 0.75rem 1rem;
  border-top: 2px solid rgb(var(--v-theme-primary));
  margin-top: 0.25rem;
}

.border-primary {
  border-top-color: rgb(var(--v-theme-primary)) !important;
}

.final-section {
  border-top: 4px solid rgb(var(--v-theme-primary));
  padding-top: 1rem;
  margin-top: 1rem;
}

@media (min-width: 640px) {
  .final-section { padding-top: 1.5rem; }
}

.closing-row {
  padding-top: 0.75rem;
}

.closing-value {
  font-size: 1.25rem;
}

@media (min-width: 640px) {
  .closing-value { font-size: 1.5rem; }
}

.bg-gray-50 {
  background: rgba(var(--v-theme-surface-variant), 0.3);
}

.cash-flow-kpi-row {
  display: grid;
  grid-template-columns: 1fr;
  gap: 0.75rem;
  margin-bottom: 1.25rem;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  scroll-snap-type: x mandatory;
  padding-bottom: 0.25rem;
}

@media (min-width: 600px) {
  .cash-flow-kpi-row {
    grid-template-columns: repeat(3, 1fr);
    gap: 1rem;
    overflow-x: visible;
  }
}

.kpi-card {
  border-radius: 0.875rem;
  padding: 1rem 1.25rem;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgba(var(--v-theme-surface-variant), 0.25);
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  min-height: 5rem;
  transition: transform 0.2s ease, box-shadow 0.2s ease;
  scroll-snap-align: start;
  min-width: 200px;

  &:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
  }
}

@media (min-width: 600px) {
  .kpi-card { min-width: unset; }
}

.kpi-opening {
  background: linear-gradient(135deg, rgba(var(--v-theme-primary), 0.15) 0%, rgba(var(--v-theme-primary), 0.04) 100%) !important;
  border-color: rgba(var(--v-theme-primary), 0.25) !important;
}

.kpi-net {
  background: linear-gradient(135deg, rgba(var(--v-theme-success), 0.15) 0%, rgba(var(--v-theme-success), 0.04) 100%) !important;
  border-color: rgba(var(--v-theme-success), 0.25) !important;
}

.kpi-closing {
  background: linear-gradient(135deg, rgba(var(--v-theme-info), 0.15) 0%, rgba(var(--v-theme-info), 0.04) 100%) !important;
  border-color: rgba(var(--v-theme-info), 0.25) !important;
}

.kpi-icon-wrap {
  width: 38px;
  height: 38px;
  border-radius: 0.625rem;
  background: rgba(var(--v-theme-primary), 0.12);
  display: flex;
  align-items: center;
  justify-content: center;
  color: rgb(var(--v-theme-primary));
  margin-bottom: 0.25rem;
}

.kpi-label {
  font-size: 0.75rem;
  color: rgb(var(--v-theme-on-surface));
  opacity: 0.72;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.03em;
}

.kpi-value {
  font-size: 1.125rem;
  font-weight: 800;
  line-height: 1.3;
  word-break: break-word;
}

@media (min-width: 640px) {
  .kpi-value { font-size: 1.25rem; }
}

.cash-flow-chart-wrap {
  padding: 1rem;
  border-radius: 0.875rem;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgba(var(--v-theme-surface-variant), 0.15);
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.chart-block-title {
  font-size: 1rem;
  font-weight: 700;
  margin: 0 0 0.5rem 0;
}
</style>
