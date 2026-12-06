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
    date: string
    period?: { id: number; name: string } | null
    assets: {
      current: Array<any>
      fixed: Array<any>
      total: number
    }
    liabilities: {
      current: Array<any>
      total: number
    }
    equity: {
      accounts: Array<any>
      retained_earnings: number
      total: number
    }
    total_liabilities_equity: number
    is_balanced: boolean
  }
  periods: Array<{ id: number; fiscal_year: number; period_number: number; name: string }>
  filters: {
    period_id?: string
    date?: string
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()

const selectedPeriod = ref(props.filters?.period_id || '')
const date = ref(props.filters?.date || '')

const exportQuery = computed(() => ({
  period_id: selectedPeriod.value || undefined,
  date: date.value || undefined,
}))

const {
  immediatePdfHref,
  immediateXlsxHref,
  exportBusy,
  queuePdf,
  queueXlsx,
} = useFinanceReportDownloads('balance-sheet', exportQuery)

function applyFilters() {
  router.get('/finance/reports/balance-sheet', {
    period_id: selectedPeriod.value || undefined,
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

const periodOptions = computed(() => {
  const options = [{ title: 'اختر الفترة', value: '' }]
  props.periods.forEach((period) => {
    options.push({ title: period.name || `${period.fiscal_year} - ${period.period_number}`, value: period.id.toString() })
  })
  return options
})

const assetsTotal = computed(() => Number(props.data?.assets?.total ?? 0))
const liabilitiesTotal = computed(() => Number(props.data?.liabilities?.total ?? 0))
const equityTotal = computed(() => Number(props.data?.equity?.total ?? 0))
const bsCompositionSum = computed(() => Math.abs(assetsTotal.value) + Math.abs(liabilitiesTotal.value) + Math.abs(equityTotal.value))

const bsDonutSeries = computed(() => [
  Math.abs(assetsTotal.value),
  Math.abs(liabilitiesTotal.value),
  Math.abs(equityTotal.value),
])

const bsDonutOptions = computed(() => ({
  ...getDonutChartConfig(vuetifyTheme.current.value),
  labels: ['الأصول', 'الخصوم', 'حقوق الملكية'],
}))
</script>

<template>
  <Head :title="t('Balance Sheet')" />

  <div class="index-page-layout reports-page-layout bs-page" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="bs-hero mb-4" rounded="xl" elevation="0">
          <VCardText class="pa-5 pa-md-6">
            <div class="d-flex flex-column flex-md-row justify-space-between align-md-start ga-4">
              <div class="min-w-0">
                <div class="d-flex flex-wrap align-center gap-2 mb-2">
                  <h1 class="text-h5 text-sm-h4 font-weight-bold mb-0">
                    الميزانية العمومية
                  </h1>
                  <VChip size="small" color="primary" variant="flat">
                    Balance Sheet
                  </VChip>
                </div>
                <p class="text-body-2 text-medium-emphasis mb-0" style="max-width: 42rem;">
                  الأصول والخصوم وحقوق الملكية في لحظة محاسبية محددة — لرؤية المركز المالي للمنشأة.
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

        <VCard class="balance-sheet-report reports-page-card bs-panel">
          <ReportPageToolbar title="معايير التقرير" back-to="/finance" back-label="المالية">
            <template #actions />
          </ReportPageToolbar>

          <VDivider />

          <VCardText>
            <!-- Filters -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="4"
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
                md="4"
              >
                <AppDateTimePicker
                  v-model="date"
                  label="التاريخ"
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
                >
                  تطبيق
                </ReportApplyFiltersButton>
              </VCol>
            </VRow>

            <!-- Structure chart (مقادير الأصول / الخصوم / حقوق الملكية — بيانات التقرير) -->
            <VRow
              v-if="bsCompositionSum > 0.01"
              class="mb-4"
            >
              <VCol cols="12">
                <VCard
                  variant="outlined"
                >
                  <VCardItem>
                    <VCardTitle class="text-subtitle-1 font-weight-bold">
                      هيكل الميزانية (نسب تقريبية)
                    </VCardTitle>
                  </VCardItem>
                  <VCardText class="pt-0">
                    <VueApexCharts
                      type="donut"
                      height="280"
                      :options="bsDonutOptions"
                      :series="bsDonutSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Summary -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="6"
              >
                <VCard
                  variant="tonal"
                  color="primary"
                >
                  <VCardText>
                    <div class="text-body-2 text-medium-emphasis mb-1">
                      إجمالي الأصول
                    </div>
                    <div class="text-h4 text-primary">
                      {{ formatCurrency(data.assets.total) }}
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
                  color="success"
                >
                  <VCardText>
                    <div class="text-body-2 text-medium-emphasis mb-1">
                      إجمالي الخصوم وحقوق الملكية
                    </div>
                    <div class="text-h4 text-success">
                      {{ formatCurrency(data.total_liabilities_equity) }}
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Balance Sheet Content -->
            <VRow>
              <!-- Assets -->
              <VCol
                cols="12"
                md="6"
              >
                <VCard>
                  <VCardTitle class="text-primary">
                    الأصول
                  </VCardTitle>
                  <VDivider />
                  <VCardText>
                    <!-- Current Assets -->
                    <div class="mb-4">
                      <h6 class="text-h6 mb-2">
                        الأصول المتداولة
                      </h6>
                      <div class="report-table-wrap">
                        <VTable>
                          <tbody>
                            <tr
                              v-for="asset in data.assets.current"
                              :key="asset.account_code"
                            >
                              <td>{{ asset.account_name }}</td>
                              <td class="text-end">
                                {{ formatCurrency(asset.net_balance) }}
                              </td>
                            </tr>
                          </tbody>
                          <tfoot>
                            <tr class="font-weight-bold">
                              <td>إجمالي الأصول المتداولة</td>
                              <td class="text-end">
                                {{ formatCurrency(data.assets.current.reduce((sum, a) => sum + a.net_balance, 0)) }}
                              </td>
                            </tr>
                          </tfoot>
                        </VTable>
                      </div>
                    </div>

                    <!-- Fixed Assets -->
                    <div class="mb-4">
                      <h6 class="text-h6 mb-2">
                        الأصول الثابتة
                      </h6>
                      <div class="report-table-wrap">
                        <VTable>
                          <tbody>
                            <tr
                              v-for="asset in data.assets.fixed"
                              :key="asset.account_code"
                            >
                              <td>{{ asset.account_name }}</td>
                              <td class="text-end">
                                {{ formatCurrency(asset.net_balance) }}
                              </td>
                            </tr>
                          </tbody>
                          <tfoot>
                            <tr class="font-weight-bold">
                              <td>إجمالي الأصول الثابتة</td>
                              <td class="text-end">
                                {{ formatCurrency(data.assets.fixed.reduce((sum, a) => sum + a.net_balance, 0)) }}
                              </td>
                            </tr>
                          </tfoot>
                        </VTable>
                      </div>
                    </div>

                    <VDivider class="my-4" />
                    <div class="text-h6 text-primary font-weight-bold d-flex justify-space-between">
                      <span>إجمالي الأصول</span>
                      <span>{{ formatCurrency(data.assets.total) }}</span>
                    </div>
                  </VCardText>
                </VCard>
              </VCol>

              <!-- Liabilities & Equity -->
              <VCol
                cols="12"
                md="6"
              >
                <VCard>
                  <VCardTitle class="text-error">
                    الخصوم وحقوق الملكية
                  </VCardTitle>
                  <VDivider />
                  <VCardText>
                    <!-- Liabilities -->
                    <div class="mb-4">
                      <h6 class="text-h6 mb-2">
                        الخصوم المتداولة
                      </h6>
                      <div class="report-table-wrap">
                        <VTable>
                          <tbody>
                            <tr
                              v-for="liability in data.liabilities.current"
                              :key="liability.account_code"
                            >
                              <td>{{ liability.account_name }}</td>
                              <td class="text-end">
                                {{ formatCurrency(liability.net_balance) }}
                              </td>
                            </tr>
                          </tbody>
                          <tfoot>
                            <tr class="font-weight-bold">
                              <td>إجمالي الخصوم</td>
                              <td class="text-end">
                                {{ formatCurrency(data.liabilities.total) }}
                              </td>
                            </tr>
                          </tfoot>
                        </VTable>
                      </div>
                    </div>

                    <!-- Equity -->
                    <div class="mb-4">
                      <h6 class="text-h6 mb-2">
                        حقوق الملكية
                      </h6>
                      <div class="report-table-wrap">
                        <VTable>
                          <tbody>
                            <tr
                              v-for="equity in data.equity.accounts"
                              :key="equity.account_code"
                            >
                              <td>{{ equity.account_name }}</td>
                              <td class="text-end">
                                {{ formatCurrency(equity.net_balance) }}
                              </td>
                            </tr>
                            <tr v-if="data.equity.retained_earnings !== 0">
                              <td>الأرباح المحتجزة</td>
                              <td class="text-end">
                                {{ formatCurrency(data.equity.retained_earnings) }}
                              </td>
                            </tr>
                          </tbody>
                          <tfoot>
                            <tr class="font-weight-bold">
                              <td>إجمالي حقوق الملكية</td>
                              <td class="text-end">
                                {{ formatCurrency(data.equity.total) }}
                              </td>
                            </tr>
                          </tfoot>
                        </VTable>
                      </div>
                    </div>

                    <VDivider class="my-4" />
                    <div class="text-h6 text-success font-weight-bold d-flex justify-space-between">
                      <span>إجمالي الخصوم وحقوق الملكية</span>
                      <span>{{ formatCurrency(data.total_liabilities_equity) }}</span>
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Balance Status -->
            <VRow class="mt-4">
              <VCol cols="12">
                <VAlert
                  :type="data.is_balanced ? 'success' : 'error'"
                  variant="tonal"
                >
                  <div class="text-h6">
                    {{ data.is_balanced ? '✓ الميزانية متوازنة' : '✗ الميزانية غير متوازنة' }}
                  </div>
                  <div class="text-body-2 mt-2">
                    الفرق: {{ formatCurrency(Math.abs(data.assets.total - data.total_liabilities_equity)) }}
                  </div>
                </VAlert>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.bs-hero {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  background: linear-gradient(
    145deg,
    rgba(var(--v-theme-primary), 0.12) 0%,
    rgba(var(--v-theme-surface), 0.98) 50%,
    rgba(var(--v-theme-primary), 0.04) 100%
  );
}

.bs-panel {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12) !important;
  background: rgb(var(--v-theme-surface)) !important;
}

.balance-sheet-report .report-table-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.balance-sheet-report .report-table-wrap :deep(table) {
  min-width: 280px;
}
</style>
