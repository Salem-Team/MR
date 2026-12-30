<script setup lang="ts">
import { accountTypes } from '@/components/finance/overviewFormat'
import { computed, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useDisplay, useTheme } from 'vuetify'
import { getBarChartConfig } from '@core/libs/apex-chart/apexCharConfig'
import ReportApplyFiltersButton from '@/components/reports/ReportApplyFiltersButton.vue'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import AccountAnalysisSelect from '@/components/finance/AccountAnalysisSelect.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { useFinanceReportDownloads } from '@/composables/useFinanceReportDownloads'
import VueApexCharts from '@/shims/SafeVueApexCharts.vue'
import PeriodPresets from '@/components/finance/PeriodPresets.vue'

const props = defineProps<{
  data: {
    account: {
      id: number
      account_code: string
      account_name: string
      account_type: string
      normal_balance?: string
    }
    period?: { id: number; name: string; fiscal_year: number; period_number: number } | null
    start_date: string
    end_date: string
    analysis_label?: string | null
    opening_balance: number
    entries: Array<{
      entry_id: number
      date: string
      entry_number: string
      description: string
      account?: string | null
      payment_method?: string | null
      debit: number
      credit: number
      balance: number
    }>
    total_debit: number
    total_credit: number
    closing_balance: number
  } | null
  periods: Array<{ id: number; fiscal_year: number; period_number: number; name?: string }>
  accounts: Array<{ id: number; account_code: string; account_name: string; account_type: string }>
  analyses?: Array<{ id: number; account_id: number; label: string }>
  costCenters: Array<{ id: number; code: string; name: string }>
  suppliers: Array<{ id: number; name: string }>
  clients: Array<{ id: number; name: string }>
  filters: {
    cost_center_id?: number | null
    supplier_id?: number | null
    client_id?: number | null
    account_id?: string
    analysis_id?: number | null
    period_id?: string
    start_date?: string
    end_date?: string
  }
}>()
const vuetifyTheme = useTheme()
const { mdAndDown } = useDisplay()

const selectedAccount = ref(props.filters?.account_id || '')
const selectedAnalysis = ref<number | null>(props.filters?.analysis_id ?? null)
const selectedPeriod = ref(props.filters?.period_id || '')
const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')
const costCenter = ref<number | null>(props.filters?.cost_center_id ?? null)
const supplier = ref<number | null>(props.filters?.supplier_id ?? null)
const client = ref<number | null>(props.filters?.client_id ?? null)
const partyQuery = () => ({
  cost_center_id: costCenter.value || undefined,
  supplier_id: supplier.value || undefined,
  client_id: client.value || undefined,
})

function applyFilters() {
  router.get('/finance/reports/general-ledger', {
    account_id: selectedAccount.value || undefined,
    analysis_id: selectedAnalysis.value || undefined,
    period_id: selectedPeriod.value || undefined,
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    ...partyQuery(),
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-EG', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(Number(amount || 0))
}

const periodOptions = computed(() => {
  const options = [{ title: 'اختر الفترة', value: '' }]
  props.periods.forEach((period) => {
    options.push({
      title: period.name || `${period.fiscal_year} - ${period.period_number}`,
      value: period.id.toString(),
    })
  })
  return options
})

const accountOptions = computed(() => {
  const options = [{ title: 'اختر الحساب', value: '' }]
  props.accounts.forEach((acc) => {
    options.push({
      title: `${acc.account_code} - ${acc.account_name}`,
      value: acc.id.toString(),
    })
  })
  return options
})

const periodLabel = computed(() => {
  if (!props.data)
    return 'غير محدد'
  if (props.data.period)
    return props.data.period.name || `${props.data.period.fiscal_year} - ${props.data.period.period_number}`

  return `${props.data.start_date} → ${props.data.end_date}`
})

const normalBalanceLabel = computed(() => {
  const nb = props.data?.account?.normal_balance
  if (nb === 'Debit')
    return 'مدين طبيعي'
  if (nb === 'Credit')
    return 'دائن طبيعي'
  return '—'
})

const exportQuery = computed(() => ({
  account_id: selectedAccount.value || undefined,
  analysis_id: selectedAnalysis.value || undefined,
  // نطاق التاريخ يغلب الفترة كما في الشاشة
  period_id: startDate.value && endDate.value ? undefined : selectedPeriod.value || undefined,
  start_date: startDate.value || undefined,
  end_date: endDate.value || undefined,
  ...partyQuery(),
}))

const {
  immediatePdfHref,
  immediateXlsxHref,
  exportBusy,
  queuePdf,
  queueXlsx,
} = useFinanceReportDownloads('general-ledger', exportQuery, {
  enabled: computed(() => !!selectedAccount.value),
})

/** شرح الرصيد التراكمي حسب طبيعة الحساب (مدين/دائن) */
const balanceLogicHint = computed(() => {
  const nb = props.data?.account?.normal_balance
  if (nb === 'Debit')
    return 'الرصيد التراكمي = الرصيد الافتتاحي + مجموع المدين − مجموع الدائن (حساب مدين طبيعي).'

  if (nb === 'Credit')
    return 'الرصيد التراكمي = الرصيد الافتتاحي + مجموع الدائن − مجموع المدين (حساب دائن طبيعي).'

  return 'يُحسب الرصيد سطراً بسطر من القيود المرحّلة ضمن نطاق التواريخ أو الفترة المختارة.'
})

const glBarOptions = computed(() => {
  const base = getBarChartConfig(vuetifyTheme.current.value)
  return {
    ...base,
    chart: { ...base.chart, id: 'gl-debit-credit-bar', toolbar: { show: false } },
    plotOptions: {
      bar: { borderRadius: 8, columnWidth: '45%', horizontal: false },
    },
    colors: ['rgb(var(--v-theme-primary))', 'rgb(var(--v-theme-warning))'],
    xaxis: {
      ...base.xaxis,
      categories: ['المدين', 'الدائن'],
    },
  }
})

const glBarSeries = computed(() => {
  const d = props.data
  if (!d)
    return [{ name: 'الحركة', data: [0, 0] }]

  return [
    {
      name: 'الحركة',
      data: [Number(d.total_debit ?? 0), Number(d.total_credit ?? 0)],
    },
  ]
})

const tableHeaders = [
  { title: 'التاريخ', key: 'date', width: '110px' },
  { title: 'رقم القيد', key: 'entry_number', width: '120px' },
  { title: 'البيان', key: 'description', minWidth: '200px' },
  { title: 'طريقة الدفع', key: 'payment_method', width: '110px' },
  { title: 'مدين', key: 'debit', align: 'end' as const },
  { title: 'دائن', key: 'credit', align: 'end' as const },
  { title: 'الرصيد التراكمي', key: 'balance', align: 'end' as const },
]

const tableRows = computed(() => {
  if (!props.data)
    return []
  const rows: Array<Record<string, unknown>> = []
  rows.push({
    id: 'opening',
    _rowKind: 'opening',
    date: '—',
    entry_number: '—',
    description: 'الرصيد الافتتاحي',
    debit: null,
    credit: null,
    balance: props.data.opening_balance,
  })
  props.data.entries.forEach((e, idx) => {
    rows.push({
      id: `e-${idx}`,
      _rowKind: 'entry',
      ...e,
      description: [e.account, e.description].filter(Boolean).join(' — '),
    })
  })
  rows.push({
    id: 'closing',
    _rowKind: 'closing',
    date: '—',
    entry_number: '—',
    description: 'الإجمالي / الرصيد الختامي',
    debit: props.data.total_debit,
    credit: props.data.total_credit,
    balance: props.data.closing_balance,
  })
  return rows
})
</script>

<template>
  <Head title="دفتر الأستاذ العام" />

  <div class="gl-page index-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <!-- Hero -->
        <AppPageHeader
          title="دفتر الأستاذ العام"
          icon="tabler-book"
        >
          <template #actions>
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
            <VBtn
              v-if="selectedAccount"
              variant="outlined"
              color="secondary"
              class="text-none"
              :loading="exportBusy"
              prepend-icon="tabler-clock-bolt"
              @click="queuePdf"
            >
              طابور PDF
            </VBtn>
            <VBtn
              v-if="immediateXlsxHref"
              variant="outlined"
              color="secondary"
              class="text-none"
              :loading="exportBusy"
              prepend-icon="tabler-clock-bolt"
              @click="queueXlsx"
            >
              طابور Excel
            </VBtn>
          </template>
        </AppPageHeader>

        <PeriodPresets />

        <VCard class="gl-card panel" rounded="xl" elevation="0">
          <ReportPageToolbar title="الفلاتر والنطاق" back-to="/finance" back-label="المالية">
            <template #actions />
          </ReportPageToolbar>

          <VDivider />

          <VCardText>
            <VRow class="mb-2" dense>
              <VCol cols="12" md="4">
                <AppSelect
                  v-model="selectedAccount"
                  :items="accountOptions"
                  label="الحساب"
                  density="compact"
                  @update:model-value="selectedAnalysis = null"
                />
              </VCol>
              <VCol cols="12" md="4">
                <AccountAnalysisSelect
                  v-model="selectedAnalysis"
                  :account-id="Number(selectedAccount) || null"
                  :analyses="analyses"
                  density="compact"
                />
              </VCol>
              <VCol cols="12" md="4">
                <AppSelect
                  v-model="selectedPeriod"
                  :items="periodOptions"
                  label="الفترة المالية"
                  density="compact"
                />
              </VCol>
              <VCol cols="12" md="4">
                <CostCenterSelect
                  v-model="costCenter"
                  :cost-centers="costCenters"
                  density="compact"
                />
              </VCol>
              <VCol cols="12" md="4">
                <AppAutocomplete
                  v-model="supplier"
                  :items="suppliers"
                  item-title="name"
                  item-value="id"
                  label="المورد"
                  density="compact"
                  clearable
                />
              </VCol>
              <VCol cols="12" md="4">
                <AppAutocomplete
                  v-model="client"
                  :items="clients"
                  item-title="name"
                  item-value="id"
                  label="العميل"
                  density="compact"
                  clearable
                />
              </VCol>
              <VCol cols="12" md="5">
                <AppDateTimePicker
                  v-model="startDate"
                  label="من تاريخ"
                  density="compact"
                />
              </VCol>
              <VCol cols="12" md="5">
                <AppDateTimePicker
                  v-model="endDate"
                  label="إلى تاريخ"
                  density="compact"
                />
              </VCol>
              <VCol cols="12" md="2">
                <ReportApplyFiltersButton block @apply="applyFilters">
                  تطبيق
                </ReportApplyFiltersButton>
              </VCol>
            </VRow>

            <template v-if="data">
              <VAlert
                v-if="balanceLogicHint"
                type="info"
                variant="tonal"
                density="comfortable"
                rounded="lg"
                class="mb-4 gl-logic-alert"
                border="start"
              >
                <div class="text-body-2">
                  <span class="font-weight-bold">المنطق المحاسبي:</span>
                  {{ balanceLogicHint }}
                </div>
              </VAlert>

              <!-- Account strip -->
              <VCard class="gl-account-strip mb-4" variant="tonal" rounded="lg">
                <VCardText class="d-flex flex-column flex-sm-row flex-wrap justify-space-between align-sm-center ga-3 py-4">
                  <div>
                    <div class="text-caption text-medium-emphasis mb-1">
                      الحساب
                    </div>
                    <div class="text-h6 font-weight-bold">
                      {{ data.account.account_code }} — {{ data.account.account_name }}
                    </div>
                    <div
                      v-if="data.analysis_label"
                      class="text-body-2 mt-1"
                    >
                      التحليل: {{ data.analysis_label }}
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                      <VChip size="small" variant="outlined" color="primary">
                        {{ accountTypes[data.account.account_type] ?? data.account.account_type }}
                      </VChip>
                      <VChip size="small" variant="tonal" color="secondary">
                        {{ normalBalanceLabel }}
                      </VChip>
                    </div>
                  </div>
                  <div class="text-sm-end">
                    <div class="text-caption text-medium-emphasis mb-1">
                      نطاق التقرير
                    </div>
                    <div class="text-body-1 font-weight-medium">
                      {{ periodLabel }}
                    </div>
                  </div>
                </VCardText>
              </VCard>

              <!-- KPIs -->
              <VRow class="mb-4" dense>
                <VCol cols="6" sm="3">
                  <VCard class="gl-kpi h-100" variant="tonal" rounded="lg">
                    <VCardText class="pa-3 pa-sm-4">
                      <div class="gl-kpi-icon mb-2">
                        <VIcon icon="tabler-scale" size="22" color="primary" />
                      </div>
                      <div class="text-caption text-medium-emphasis mb-1">
                        رصيد افتتاحي
                      </div>
                      <div class="text-subtitle-1 font-weight-bold tabular-nums">
                        {{ formatCurrency(data.opening_balance) }}
                      </div>
                    </VCardText>
                  </VCard>
                </VCol>
                <VCol cols="6" sm="3">
                  <VCard class="gl-kpi h-100" variant="tonal" color="primary" rounded="lg">
                    <VCardText class="pa-3 pa-sm-4">
                      <div class="gl-kpi-icon mb-2">
                        <VIcon icon="tabler-arrow-bar-up" size="22" />
                      </div>
                      <div class="text-caption mb-1" style="opacity: 0.9;">
                        إجمالي مدين
                      </div>
                      <div class="text-subtitle-1 font-weight-bold tabular-nums">
                        {{ formatCurrency(data.total_debit) }}
                      </div>
                    </VCardText>
                  </VCard>
                </VCol>
                <VCol cols="6" sm="3">
                  <VCard class="gl-kpi h-100" variant="tonal" color="warning" rounded="lg">
                    <VCardText class="pa-3 pa-sm-4">
                      <div class="gl-kpi-icon mb-2">
                        <VIcon icon="tabler-arrow-bar-down" size="22" />
                      </div>
                      <div class="text-caption mb-1" style="opacity: 0.9;">
                        إجمالي دائن
                      </div>
                      <div class="text-subtitle-1 font-weight-bold tabular-nums">
                        {{ formatCurrency(data.total_credit) }}
                      </div>
                    </VCardText>
                  </VCard>
                </VCol>
                <VCol cols="6" sm="3">
                  <VCard class="gl-kpi h-100" variant="tonal" color="success" rounded="lg">
                    <VCardText class="pa-3 pa-sm-4">
                      <div class="gl-kpi-icon mb-2">
                        <VIcon icon="tabler-wallet" size="22" />
                      </div>
                      <div class="text-caption mb-1" style="opacity: 0.9;">
                        رصيد ختامي
                      </div>
                      <div class="text-subtitle-1 font-weight-bold tabular-nums">
                        {{ formatCurrency(data.closing_balance) }}
                      </div>
                    </VCardText>
                  </VCard>
                </VCol>
              </VRow>

              <VCard class="mb-4" variant="outlined" rounded="lg">
                <VCardItem class="pb-0">
                  <VCardTitle class="text-subtitle-1 font-weight-bold">
                    حجم الحركة — مدين مقابل دائن
                  </VCardTitle>
                </VCardItem>
                <VCardText class="pt-2">
                  <VueApexCharts
                    type="bar"
                    height="240"
                    :options="glBarOptions"
                    :series="glBarSeries"
                  />
                </VCardText>
              </VCard>

              <div class="d-flex flex-wrap align-center justify-space-between gap-2 mb-3">
                <div class="text-subtitle-1 font-weight-bold">
                  تفاصيل القيود
                </div>
                <VChip size="small" variant="outlined" color="primary">
                  {{ data.entries.length }} حركة في النطاق
                </VChip>
              </div>
              <VDataTable
                v-if="!mdAndDown"
                :headers="tableHeaders"
                :items="tableRows"
                :item-value="(r: any) => r.id"
                class="gl-table bg-transparent"
                density="comfortable"
                hover
              >
                <template #item.entry_number="{ item }: { item: any }">
                  <Link v-if="item.entry_id" :href="`/finance/journal-entries/${item.entry_id}`" class="text-primary text-no-wrap">
                    {{ item.entry_number }}
                  </Link>
                  <span v-else>{{ item.entry_number }}</span>
                </template>
                <template #item.debit="{ item }: { item: any }">
                  <span v-if="item._rowKind === 'closing'" class="text-primary font-weight-bold tabular-nums">{{ formatCurrency(item.debit) }}</span>
                  <span v-else-if="item.debit != null && Number(item.debit) > 0" class="tabular-nums">{{ formatCurrency(Number(item.debit)) }}</span>
                  <span v-else class="text-disabled">—</span>
                </template>
                <template #item.credit="{ item }: { item: any }">
                  <span v-if="item._rowKind === 'closing'" class="text-warning font-weight-bold tabular-nums">{{ formatCurrency(item.credit) }}</span>
                  <span v-else-if="item.credit != null && Number(item.credit) > 0" class="tabular-nums">{{ formatCurrency(Number(item.credit)) }}</span>
                  <span v-else class="text-disabled">—</span>
                </template>
                <template #item.balance="{ item }: { item: any }">
                  <span class="font-weight-medium tabular-nums">{{ formatCurrency(Number(item.balance)) }}</span>
                </template>
              </VDataTable>

              <div v-else class="d-flex flex-column ga-3">
                <VCard
                  v-for="row in tableRows"
                  :key="String(row.id)"
                  variant="outlined"
                  rounded="lg"
                  :class="{ 'gl-row--emphasis': row._rowKind === 'opening' || row._rowKind === 'closing' }"
                >
                  <VCardText class="pa-3">
                    <div class="text-caption text-medium-emphasis">
                      {{ row.date }} · {{ row.entry_number }}{{ row.payment_method ? ` · ${row.payment_method}` : '' }}
                    </div>
                    <div class="font-weight-medium mb-2">
                      {{ row.description }}
                    </div>
                    <VRow dense>
                      <VCol cols="4">
                        <div class="text-caption text-medium-emphasis">
                          مدين
                        </div>
                        <div v-if="row.debit != null && Number(row.debit) > 0" class="tabular-nums">
                          {{ formatCurrency(Number(row.debit)) }}
                        </div>
                        <div v-else-if="row._rowKind === 'closing'" class="text-primary font-weight-bold tabular-nums">
                          {{ formatCurrency(Number(row.debit)) }}
                        </div>
                        <span v-else class="text-disabled">—</span>
                      </VCol>
                      <VCol cols="4">
                        <div class="text-caption text-medium-emphasis">
                          دائن
                        </div>
                        <div v-if="row.credit != null && Number(row.credit) > 0" class="tabular-nums">
                          {{ formatCurrency(Number(row.credit)) }}
                        </div>
                        <div v-else-if="row._rowKind === 'closing'" class="text-warning font-weight-bold tabular-nums">
                          {{ formatCurrency(Number(row.credit)) }}
                        </div>
                        <span v-else class="text-disabled">—</span>
                      </VCol>
                      <VCol cols="4">
                        <div class="text-caption text-medium-emphasis">
                          رصيد
                        </div>
                        <div class="font-weight-bold tabular-nums">
                          {{ formatCurrency(Number(row.balance)) }}
                        </div>
                      </VCol>
                    </VRow>
                  </VCardText>
                </VCard>
              </div>
            </template>

            <DsEmptyState
              v-else
              class="mt-2"
              title="اختر حساباً ونطاقاً"
              description="حدد حساباً من دليل الحسابات، وإما فترة مالية أو نطاق تواريخ، ثم اضغط «تطبيق» لعرض حركة دفتر الأستاذ والرصيد التراكمي."
              icon="tabler-book"
            />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.gl-page {
  max-width: 1480px;
  margin-inline: auto;
  padding: 16px;
}

@media (min-width: 960px) {
  .gl-page {
    padding: 22px;
  }
}

.gl-logic-alert {
  border-color: rgba(var(--v-theme-primary), 0.25) !important;
}

.gl-hero {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  background: linear-gradient(
    145deg,
    rgba(var(--v-theme-primary), 0.14) 0%,
    rgba(var(--v-theme-surface), 0.96) 42%,
    rgba(var(--v-theme-primary), 0.05) 100%
  );
  box-shadow: 0 1px 0 rgba(var(--v-theme-on-surface), 0.06);
}

.panel {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12) !important;
  background: rgb(var(--v-theme-surface)) !important;
}

.gl-account-strip {
  border: 1px solid rgba(var(--v-theme-primary), 0.2) !important;
}

.gl-kpi-icon {
  width: 40px;
  height: 40px;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(var(--v-theme-on-surface), 0.06);
}

.gl-kpi {
  transition: box-shadow 0.15s ease;
}

.gl-kpi:hover {
  box-shadow: 0 6px 18px rgba(0, 0, 0, 0.06);
}

.gl-table :deep(.v-table) {
  font-variant-numeric: tabular-nums;
}

.gl-row--emphasis {
  background: rgba(var(--v-theme-primary), 0.06) !important;
}

.tabular-nums {
  font-variant-numeric: tabular-nums;
}
</style>
