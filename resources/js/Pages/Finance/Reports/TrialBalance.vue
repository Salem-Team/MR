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

const props = defineProps<{
  data: {
    period?: { id: number; name: string; fiscal_year: number; period_number: number } | null
    start_date?: string | null
    end_date?: string | null
    accounts: Array<{
      account_code: string
      account_name: string
      account_type: string
      debit_balance: number
      credit_balance: number
      net_balance: number
    }>
    total_debit: number
    total_credit: number
    is_balanced: boolean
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
} = useFinanceReportDownloads('trial-balance', exportQuery)

function applyFilters() {
  router.get('/finance/reports/trial-balance', {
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

const periodLabel = computed(() => {
  if (props.data.period)
    return props.data.period.name || `${props.data.period.fiscal_year} - ${props.data.period.period_number}`

  if (props.data.start_date && props.data.end_date)
    return `${props.data.start_date} - ${props.data.end_date}`

  return 'غير محدد'
})

const tbDebit = computed(() => Number(props.data?.total_debit ?? 0))
const tbCredit = computed(() => Number(props.data?.total_credit ?? 0))
const tbDebitCreditSum = computed(() => tbDebit.value + tbCredit.value)
const tbDonutSeries = computed(() => [tbDebit.value, tbCredit.value])
const tbDonutOptions = computed(() => ({
  ...getDonutChartConfig(vuetifyTheme.current.value),
  labels: ['إجمالي المدين', 'إجمالي الدائن'],
}))
</script>

<template>
  <Head :title="t('Trial Balance')" />

  <div class="index-page-layout reports-page-layout tb-page" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="tb-hero mb-4" rounded="xl" elevation="0">
          <VCardText class="pa-5 pa-md-6">
            <div class="d-flex flex-column flex-md-row justify-space-between align-md-start ga-4">
              <div class="min-w-0">
                <div class="d-flex flex-wrap align-center gap-2 mb-2">
                  <h1 class="text-h5 text-sm-h4 font-weight-bold mb-0">
                    ميزان المراجعة
                  </h1>
                  <VChip size="small" color="primary" variant="flat">
                    Trial Balance
                  </VChip>
                </div>
                <p class="text-body-2 text-medium-emphasis mb-0" style="max-width: 42rem;">
                  لقطة لكل حسابات دليل الحسابات في نطاق الفترة: أرصدة مدينة ودائنة وصافي — للتحقق من توازن القيد قبل الإقفال.
                </p>
              </div>
              <div class="d-flex flex-wrap ga-2 flex-shrink-0">
                <VBtn
                  v-if="immediatePdfHref"
                  color="primary"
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
                <VBtn variant="outlined" color="secondary" class="text-none" :loading="exportBusy" @click="queueXlsx">
                  طابور Excel
                </VBtn>
              </div>
            </div>
          </VCardText>
        </VCard>

        <VCard class="trial-balance-report reports-page-card panel-card">
          <ReportPageToolbar title="معايير التقرير" back-to="/finance" back-label="المالية">
            <template #actions />
          </ReportPageToolbar>

          <VDivider />

          <VCardText>
            <!-- Filters -->
            <VRow class="mb-4">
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
                <ReportApplyFiltersButton
                  block
                  @apply="applyFilters"
                />
              </VCol>
            </VRow>

            <!-- Summary -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="tonal">
                  <VCardText>
                    <div class="text-body-2 text-medium-emphasis mb-1">
                      الفترة
                    </div>
                    <div class="text-h6">
                      {{ periodLabel }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <VCard
                  variant="tonal"
                  :color="data.is_balanced ? 'success' : 'error'"
                >
                  <VCardText>
                    <div class="text-body-2 text-medium-emphasis mb-1">
                      حالة التوازن
                    </div>
                    <div
                      :class="data.is_balanced ? 'text-success' : 'text-error'"
                      class="text-h6"
                    >
                      {{ data.is_balanced ? 'متوازن ✓' : 'غير متوازن ✗' }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Totals KPI + توزيع مدين/دائن -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                sm="6"
                md="3"
              >
                <VCard
                  variant="tonal"
                  color="primary"
                  class="h-100"
                >
                  <VCardText class="pa-4">
                    <div class="text-caption text-medium-emphasis mb-1">
                      إجمالي المدين
                    </div>
                    <div class="text-h6 font-weight-bold">
                      {{ formatCurrency(tbDebit) }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                md="3"
              >
                <VCard
                  variant="tonal"
                  color="warning"
                  class="h-100"
                >
                  <VCardText class="pa-4">
                    <div class="text-caption text-medium-emphasis mb-1">
                      إجمالي الدائن
                    </div>
                    <div class="text-h6 font-weight-bold">
                      {{ formatCurrency(tbCredit) }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <VCard
                  v-if="tbDebitCreditSum > 0.01"
                  variant="outlined"
                  class="h-100"
                >
                  <VCardItem>
                    <VCardTitle class="text-subtitle-2 font-weight-bold">
                      نسب المدين والدائن (إجمالي الأعمدة)
                    </VCardTitle>
                  </VCardItem>
                  <VCardText class="pt-0">
                    <VueApexCharts
                      type="donut"
                      height="260"
                      :options="tbDonutOptions"
                      :series="tbDonutSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Accounts Table -->
            <VRow>
              <VCol cols="12">
                <VCard>
                  <VCardTitle>الحسابات</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <div class="report-table-wrap">
                      <VDataTable
                        class="no-sticky-actions-col"
                        :headers="[
                          { title: 'كود الحساب', key: 'account_code' },
                          { title: 'اسم الحساب', key: 'account_name' },
                          { title: 'نوع الحساب', key: 'account_type' },
                          { title: 'مدين', key: 'debit_balance', align: 'end' },
                          { title: 'دائن', key: 'credit_balance', align: 'end' },
                          { title: 'الرصيد', key: 'net_balance', align: 'end' },
                        ]"
                        :items="data.accounts"
                      >
                        <template #item.debit_balance="{ item }">
                          <span class="text-primary font-weight-medium">
                            {{ formatCurrency(item.debit_balance) }}
                          </span>
                        </template>
                        <template #item.credit_balance="{ item }">
                          <span class="text-warning font-weight-medium">
                            {{ formatCurrency(item.credit_balance) }}
                          </span>
                        </template>
                        <template #item.net_balance="{ item }">
                          <span
                            :class="item.net_balance >= 0 ? 'text-success' : 'text-error'"
                            class="font-weight-bold"
                          >
                            {{ formatCurrency(item.net_balance) }}
                          </span>
                        </template>
                        <template #bottom>
                          <tr class="font-weight-bold">
                            <td colspan="3">
                              <strong>الإجمالي</strong>
                            </td>
                            <td class="text-end text-primary">
                              <strong>{{ formatCurrency(data.total_debit) }}</strong>
                            </td>
                            <td class="text-end text-warning">
                              <strong>{{ formatCurrency(data.total_credit) }}</strong>
                            </td>
                            <td
                              :class="data.is_balanced ? 'text-success' : 'text-error'"
                              class="text-end"
                            >
                              <strong>{{ formatCurrency(data.total_debit - data.total_credit) }}</strong>
                            </td>
                          </tr>
                        </template>
                      </VDataTable>
                    </div>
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

<style scoped lang="scss">
.tb-hero {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  background: linear-gradient(
    145deg,
    rgba(var(--v-theme-primary), 0.12) 0%,
    rgba(var(--v-theme-surface), 0.98) 50%,
    rgba(var(--v-theme-primary), 0.04) 100%
  );
}

.panel-card {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12) !important;
  background: rgb(var(--v-theme-surface)) !important;
}

.trial-balance-report .report-table-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.trial-balance-report .report-table-wrap :deep(.v-table) {
  min-width: 640px;
}
</style>
