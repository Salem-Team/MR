<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useTheme } from 'vuetify'
import { getDonutChartConfig } from '@core/libs/apex-chart/apexCharConfig'
import ReportApplyFiltersButton from '@/components/reports/ReportApplyFiltersButton.vue'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import { useFinanceReportDownloads } from '@/composables/useFinanceReportDownloads'
import VueApexCharts from '@/shims/SafeVueApexCharts.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import PeriodPresets from '@/components/finance/PeriodPresets.vue'

const props = defineProps<{
  data: {
    date: string
    invoices: Array<{
      invoice_number: string
      client_name: string
      invoice_date: string
      due_date: string
      total: number
      paid: number
      credited: number
      remaining: number
      days_past_due: number
      age_category: string
    }>
    totals: {
      not_due: number
      current: number
      '31_60': number
      '61_90': number
      over_90: number
    }
    grand_total: number
  }
  filters: {
    date?: string
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()

const date = ref(props.filters?.date || '')
const filterOpen = ref(false)

const exportQuery = computed(() => ({
  date: date.value || undefined,
}))

const {
  immediatePdfHref,
  exportBusy,
  queuePdf,
} = useFinanceReportDownloads('accounts-receivable', exportQuery, { includeExcel: false })

function applyFilters() {
  router.get('/finance/reports/accounts-receivable', {
    date: date.value || undefined,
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

function getAgeCategoryLabel(category: string) {
  const labels: Record<string, string> = {
    'not_due': 'لم يحل موعده',
    'current': '0-30 يوم',
    '31_60': '31-60 يوم',
    '61_90': '61-90 يوم',
    'over_90': 'أكثر من 90 يوم',
  }
  return labels[category] || category
}

function getAgeCategoryColor(category: string) {
  const colors: Record<string, string> = {
    'not_due': 'secondary',
    'current': 'success',
    '31_60': 'info',
    '61_90': 'warning',
    'over_90': 'error',
  }
  return colors[category] || 'default'
}

const agingSeries = computed(() => [
  Number(props.data?.totals?.not_due ?? 0),
  Number(props.data?.totals?.current ?? 0),
  Number(props.data?.totals?.['31_60'] ?? 0),
  Number(props.data?.totals?.['61_90'] ?? 0),
  Number(props.data?.totals?.over_90 ?? 0),
])

const agingSum = computed(() => agingSeries.value.reduce((a, b) => a + b, 0))

const agingDonutOptions = computed(() => ({
  ...getDonutChartConfig(vuetifyTheme.current.value),
  labels: ['لم يحل موعده', '0-30 يوم', '31-60 يوم', '61-90 يوم', '+90 يوم'],
}))
</script>

<template>
  <Head :title="t('Accounts Receivable')" />

  <div class="index-page-layout reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="ar-ap-report reports-page-card">
          <ReportPageToolbar bar title="الذمم المدينة" back-to="/finance" back-label="المالية">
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
              <VBtn variant="tonal" color="secondary" class="text-none" prepend-icon="tabler-file-type-pdf" :loading="exportBusy" @click="queuePdf">
                طابور PDF
              </VBtn>
            </template>
          </ReportPageToolbar>

          <PeriodPresets as-of />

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
                  <VIcon icon="tabler-filter" color="primary" size="20" />
                  <span class="text-subtitle-2 font-weight-bold">البحث والتصفية</span>
                </div>
                <VBtn
                  class="filter-toggle-btn"
                  variant="tonal"
                  color="primary"
                  size="small"
                  :prepend-icon="filterOpen ? 'tabler-chevron-up' : 'tabler-chevron-down'"
                  @click.stop="filterOpen = !filterOpen"
                >
                  {{ filterOpen ? 'إخفاء' : 'تصفية' }}
                </VBtn>
              </div>
              <VExpandTransition>
                <div v-show="filterOpen" class="filter-section__body">
                  <VRow class="mt-3">
                    <VCol cols="12" md="4">
                      <AppDateTimePicker
                        v-model="date"
                        label="التاريخ"
                        density="comfortable"
                        hide-details
                      />
                    </VCol>
                    <VCol cols="12" md="4">
                      <ReportApplyFiltersButton
                        block
                        @apply="applyFilters"
                      />
                    </VCol>
                  </VRow>
                </div>
              </VExpandTransition>
            </div>

            <!-- Summary Cards: horizontal scroll on mobile -->
            <div class="stats-scroll-row mb-4">
              <div class="stat-card">
                <div class="stat-card__icon-wrap">
                  <VIcon icon="tabler-calendar" size="22" />
                </div>
                <div class="stat-card__label">لم يحل موعده</div>
                <div class="stat-card__value">{{ formatCurrency(data.totals.not_due) }}</div>
              </div>
              <div class="stat-card stat-card--success">
                <div class="stat-card__icon-wrap">
                  <VIcon icon="tabler-checks" size="22" />
                </div>
                <div class="stat-card__label">0 - 30 يوم</div>
                <div class="stat-card__value text-success">{{ formatCurrency(data.totals.current) }}</div>
                <VChip size="x-small" color="success" variant="tonal" class="mt-1">حالي</VChip>
              </div>
              <div class="stat-card stat-card--info">
                <div class="stat-card__icon-wrap">
                  <VIcon icon="tabler-clock" size="22" />
                </div>
                <div class="stat-card__label">31 - 60 يوم</div>
                <div class="stat-card__value text-info">{{ formatCurrency(data.totals['31_60']) }}</div>
                <VChip size="x-small" color="info" variant="tonal" class="mt-1">مراقبة</VChip>
              </div>
              <div class="stat-card stat-card--warning">
                <div class="stat-card__icon-wrap">
                  <VIcon icon="tabler-alert-triangle" size="22" />
                </div>
                <div class="stat-card__label">61 - 90 يوم</div>
                <div class="stat-card__value text-warning">{{ formatCurrency(data.totals['61_90']) }}</div>
                <VChip size="x-small" color="warning" variant="tonal" class="mt-1">تأخير</VChip>
              </div>
              <div class="stat-card stat-card--error">
                <div class="stat-card__icon-wrap">
                  <VIcon icon="tabler-alert-circle" size="22" />
                </div>
                <div class="stat-card__label">+90 يوم</div>
                <div class="stat-card__value text-error">{{ formatCurrency(data.totals.over_90) }}</div>
                <VChip size="x-small" color="error" variant="tonal" class="mt-1">متأخر جداً</VChip>
              </div>
            </div>

            <!-- توزيع أعمار الدين -->
            <VRow
              v-if="agingSum > 0.01"
              class="mb-4"
            >
              <VCol cols="12">
                <VCard variant="outlined" rounded="lg">
                  <VCardItem>
                    <VCardTitle class="text-subtitle-1 font-weight-bold">
                      <VIcon icon="tabler-chart-donut" class="me-2" color="primary" />
                      توزيع المبالغ المتبقية حسب عمر الاستحقاق
                    </VCardTitle>
                  </VCardItem>
                  <VCardText class="pt-0">
                    <VueApexCharts
                      type="donut"
                      height="280"
                      :options="agingDonutOptions"
                      :series="agingSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Grand Total -->
            <VRow class="mb-4">
              <VCol cols="12">
                <VCard class="grand-total-card" rounded="lg">
                  <VCardText>
                    <div class="d-flex justify-space-between align-center">
                      <div>
                        <div class="text-overline text-medium-emphasis mb-1">
                          <VIcon icon="tabler-sum" size="16" class="me-1" />
                          إجمالي الذمم المدينة
                        </div>
                        <div class="text-caption text-medium-emphasis">
                          مجموع المبالغ المستحقة من العملاء
                        </div>
                      </div>
                      <div class="text-h4 text-primary font-weight-black">
                        {{ formatCurrency(data.grand_total) }}
                      </div>
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Invoices Table (desktop) / Cards (mobile) -->
            <VRow v-if="data.invoices && data.invoices.length > 0">
              <VCol cols="12">
                <!-- Desktop Table -->
                <VCard class="d-none d-desktop-block">
                  <VCardTitle class="d-flex align-center gap-2">
                    <VIcon icon="tabler-file-invoice" color="primary" />
                    تفاصيل الفواتير
                    <VChip size="small" color="primary" variant="tonal" class="ms-2">{{ data.invoices.length }}</VChip>
                  </VCardTitle>
                  <VDivider />
                  <VCardText>
                    <div class="report-table-wrap">
                      <VDataTable
                        :headers="[
                          { title: 'رقم الفاتورة', key: 'invoice_number' },
                          { title: 'اسم العميل', key: 'client_name' },
                          { title: 'تاريخ الفاتورة', key: 'invoice_date' },
                          { title: 'تاريخ الاستحقاق', key: 'due_date' },
                          { title: 'الإجمالي', key: 'total' },
                          { title: 'إشعارات الائتمان', key: 'credited' },
                          { title: 'المدفوع', key: 'paid' },
                          { title: 'المتبقي', key: 'remaining' },
                          { title: 'أيام التأخير', key: 'days_past_due' },
                          { title: 'الفئة', key: 'age_category' },
                        ]"
                        :items="data.invoices"
                        class="premium-table no-sticky-actions-col"
                        hover
                      >
                        <template #item.total="{ item }">
                          <span class="font-weight-medium">
                            {{ formatCurrency(item.total) }}
                          </span>
                        </template>
                        <template #item.credited="{ item }">
                          <span class="font-weight-medium">
                            {{ formatCurrency(item.credited) }}
                          </span>
                        </template>
                        <template #item.paid="{ item }">
                          <span class="text-success font-weight-medium">
                            {{ formatCurrency(item.paid) }}
                          </span>
                        </template>
                        <template #item.remaining="{ item }">
                          <span class="text-error font-weight-bold">
                            {{ formatCurrency(item.remaining) }}
                          </span>
                        </template>
                        <template #item.days_past_due="{ item }">
                          <VChip
                            :color="item.days_past_due > 90 ? 'error' : item.days_past_due > 60 ? 'warning' : item.days_past_due > 30 ? 'info' : 'success'"
                            size="small"
                            variant="tonal"
                          >
                            {{ item.days_past_due }} يوم
                          </VChip>
                        </template>
                        <template #item.age_category="{ item }">
                          <VChip
                            :color="getAgeCategoryColor(item.age_category)"
                            size="small"
                            variant="tonal"
                          >
                            {{ getAgeCategoryLabel(item.age_category) }}
                          </VChip>
                        </template>
                      </VDataTable>
                    </div>
                  </VCardText>
                </VCard>

                <!-- Mobile Cards -->
                <div class="d-desktop-none">
                  <div class="d-flex align-center gap-2 mb-3">
                    <VIcon icon="tabler-file-invoice" color="primary" />
                    <span class="text-subtitle-1 font-weight-bold">تفاصيل الفواتير</span>
                    <VChip size="small" color="primary" variant="tonal">{{ data.invoices.length }}</VChip>
                  </div>
                  <VCard
                    v-for="invoice in data.invoices"
                    :key="invoice.invoice_number"
                    variant="outlined"
                    class="invoice-mobile-card mb-3"
                    elevation="0"
                  >
                    <VCardText class="pa-3">
                      <div class="d-flex justify-space-between align-start mb-2">
                        <div>
                          <div class="text-body-2 font-weight-bold text-primary"># {{ invoice.invoice_number }}</div>
                          <div class="text-body-2 font-weight-medium">{{ invoice.client_name }}</div>
                        </div>
                        <VChip
                          :color="getAgeCategoryColor(invoice.age_category)"
                          size="small"
                          variant="tonal"
                        >
                          {{ getAgeCategoryLabel(invoice.age_category) }}
                        </VChip>
                      </div>
                      <VRow dense class="text-caption">
                        <VCol cols="6">
                          <span class="text-medium-emphasis">تاريخ الفاتورة:</span>
                          <div>{{ invoice.invoice_date }}</div>
                        </VCol>
                        <VCol cols="6">
                          <span class="text-medium-emphasis">تاريخ الاستحقاق:</span>
                          <div>{{ invoice.due_date }}</div>
                        </VCol>
                        <VCol cols="4">
                          <span class="text-medium-emphasis">الإجمالي:</span>
                          <div class="font-weight-medium">{{ formatCurrency(invoice.total) }}</div>
                        </VCol>
                        <VCol v-if="invoice.credited > 0" cols="12">
                          <span class="text-medium-emphasis">إشعارات الائتمان:</span>
                          <span class="font-weight-medium">{{ formatCurrency(invoice.credited) }}</span>
                        </VCol>
                        <VCol cols="4">
                          <span class="text-medium-emphasis">المدفوع:</span>
                          <div class="text-success font-weight-medium">{{ formatCurrency(invoice.paid) }}</div>
                        </VCol>
                        <VCol cols="4">
                          <span class="text-medium-emphasis">المتبقي:</span>
                          <div class="text-error font-weight-bold">{{ formatCurrency(invoice.remaining) }}</div>
                        </VCol>
                      </VRow>
                      <div class="mt-2 d-flex align-center gap-1">
                        <VChip
                          :color="invoice.days_past_due > 90 ? 'error' : invoice.days_past_due > 60 ? 'warning' : invoice.days_past_due > 30 ? 'info' : 'success'"
                          size="small"
                          variant="tonal"
                        >
                          {{ invoice.days_past_due }} يوم تأخير
                        </VChip>
                      </div>
                    </VCardText>
                  </VCard>
                </div>
              </VCol>
            </VRow>
            <VRow v-else>
              <VCol cols="12">
                <DsEmptyState
                  title="لا فواتير مستحقة"
                  description="لا توجد ذمم مدينة مستحقة وفق التاريخ المحدد. جرّب تغيير التاريخ لمراجعة فترة أخرى."
                  icon="tabler-file-invoice"
                />
              </VCol>
            </VRow>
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

/* Stats horizontal scroll row */
.stats-scroll-row {
  display: flex;
  gap: 1rem;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  scroll-snap-type: x mandatory;
  padding-bottom: 0.5rem;

  @media (min-width: 600px) {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    overflow-x: visible;
    scroll-snap-type: none;
  }
}

.stat-card {
  min-width: 160px;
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

  @media (min-width: 600px) {
    min-width: unset;
  }

  &--success {
    background: linear-gradient(135deg, rgba(var(--v-theme-success), 0.14) 0%, rgba(var(--v-theme-success), 0.04) 100%);
    border-color: rgba(var(--v-theme-success), 0.25) !important;
    .stat-card__icon-wrap { background: rgba(var(--v-theme-success), 0.15); color: rgb(var(--v-theme-success)); }
  }
  &--info {
    background: linear-gradient(135deg, rgba(var(--v-theme-info), 0.14) 0%, rgba(var(--v-theme-info), 0.04) 100%);
    border-color: rgba(var(--v-theme-info), 0.25) !important;
    .stat-card__icon-wrap { background: rgba(var(--v-theme-info), 0.15); color: rgb(var(--v-theme-info)); }
  }
  &--warning {
    background: linear-gradient(135deg, rgba(var(--v-theme-warning), 0.14) 0%, rgba(var(--v-theme-warning), 0.04) 100%);
    border-color: rgba(var(--v-theme-warning), 0.25) !important;
    .stat-card__icon-wrap { background: rgba(var(--v-theme-warning), 0.15); color: rgb(var(--v-theme-warning)); }
  }
  &--error {
    background: linear-gradient(135deg, rgba(var(--v-theme-error), 0.14) 0%, rgba(var(--v-theme-error), 0.04) 100%);
    border-color: rgba(var(--v-theme-error), 0.25) !important;
    .stat-card__icon-wrap { background: rgba(var(--v-theme-error), 0.15); color: rgb(var(--v-theme-error)); }
  }
}

.stat-card__icon-wrap {
  width: 38px;
  height: 38px;
  border-radius: 9px;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 0.25rem;
}

.stat-card__label {
  font-size: 0.72rem;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  font-weight: 600;
  color: rgba(var(--v-theme-on-surface), 0.65);
}

.stat-card__value {
  font-size: 1.1rem;
  font-weight: 800;
  line-height: 1.2;
  word-break: break-word;
}

.grand-total-card {
  background: linear-gradient(135deg, rgba(var(--v-theme-primary), 0.1) 0%, rgba(var(--v-theme-primary), 0.03) 100%);
  border: 1px solid rgba(var(--v-theme-primary), 0.2) !important;
}

.ar-ap-report .report-table-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.ar-ap-report .report-table-wrap :deep(.v-table) {
  min-width: 880px;
}

:deep(.premium-table .v-data-table__tr:hover) {
  background: rgba(var(--v-theme-primary), 0.04) !important;
}

.invoice-mobile-card {
  border-radius: 12px !important;
  transition: box-shadow 0.2s ease;

  &:hover {
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.08) !important;
  }
}

.d-desktop-block {
  display: none !important;
  @media (min-width: 920px) { display: block !important; }
}

.d-desktop-none {
  display: block !important;
  @media (min-width: 920px) { display: none !important; }
}
</style>
