<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'
import { formatDate } from '@/utils/date'
import { useFinanceReportDownloads } from '@/composables/useFinanceReportDownloads'
import { usePermission } from '@/composables/usePermission'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import PeriodPresets from '@/components/finance/PeriodPresets.vue'
import OverviewColumnChart from '@/components/finance/OverviewColumnChart.vue'

const { displayName, logoUrl } = useBranding()

const props = defineProps<{
  office_logo_url?: string | null
  data: {
    client: {
      id: number
      name: string
      company: string | null
      email: string | null
      phone: string | null
      address: string | null
    }
    start_date: string
    end_date: string
    opening_balance: number
    transactions: Array<{
      date: string
      type: string
      reference: string
      description: string
      debit: number
      credit: number
      balance: number
    }>
    total_debit: number
    total_credit: number
    closing_balance: number
  } | null
  clients: Array<{ id: number; name: string; company: string | null }>
  filters: {
    client_id: string
    start_date: string
    end_date: string
  }
}>()
const page = usePage()
const { hasPermission } = usePermission()

const clientId = ref(props.filters?.client_id ?? '')
const startDate = ref(props.filters?.start_date ?? '')
const endDate = ref(props.filters?.end_date ?? '')

watch(
  () => props.filters,
  (f) => {
    if (f) {
      clientId.value = f.client_id ?? ''
      startDate.value = f.start_date ?? ''
      endDate.value = f.end_date ?? ''
    }
  },
  { deep: true },
)

const clientOptions = computed(() =>
  (props.clients || []).map(c => ({
    ...c,
    id: c.id,
    title: c.company ? `${c.name} — ${c.company}` : c.name,
    value: String(c.id),
  })),
)

function applyFilters() {
  router.get('/finance/reports/client-statement', {
    client_id: clientId.value || undefined,
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
  }, {
    preserveState: false,
    preserveScroll: false,
    replace: true,
  })
}

const canExport = computed(() => hasPermission('finance.reports.view'))

const exportQuery = computed(() => ({
  client_id: clientId.value || undefined,
  start_date: startDate.value || undefined,
  end_date: endDate.value || undefined,
}))

const {
  immediatePdfHref,
  immediateXlsxHref,
  exportBusy,
  queuePdf,
  queueXlsx,
} = useFinanceReportDownloads('client-statement', exportQuery, {
  enabled: computed(() => !!clientId.value && canExport.value),
})

function printStatement() {
  if (typeof window !== 'undefined')
    window.print()
}

const flashSuccess = computed(() => {
  const f = (page.props as { flash?: { success?: string | null } }).flash
  return f?.success && String(f.success).trim() !== '' ? String(f.success) : null
})

const flashExportHint = computed(() => {
  const s = flashSuccess.value
  if (!s)
    return false
  return s.includes('تصدير') || s.includes('جاهز') || s.toLowerCase().includes('export')
})

const brandName = computed(() =>
  String((page.props as { appName?: string }).appName || displayName.value),
)

const printedAtLabel = computed(() =>
  new Intl.DateTimeFormat('ar-EG', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  }).format(new Date()),
)

const periodTitle = computed(() => {
  const d = props.data
  if (!d)
    return 'كشف حساب عميل'
  const y1 = d.start_date?.slice(0, 4)
  const y2 = d.end_date?.slice(0, 4)
  if (y1 && y1 === y2)
    return `كشف حساب عميل — سنة ${y1}`
  return 'كشف حساب عميل'
})

function statementLine(row: { description: string; reference: string }) {
  const ref = row.reference ? ` — ${row.reference}` : ''
  return `${row.description}${ref}`
}

function cellFees(row: { debit: number }) {
  return row.debit > 0 ? row.debit : null
}

function cellPaid(row: { credit: number }) {
  return row.credit > 0 ? row.credit : null
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'decimal',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount)
}

const currencySuffix = ' ج.م'

function typeLabel(type: string) {
  const labels: Record<string, string> = {
    invoice: 'فاتورة',
    payment: 'مدفوعة',
    service: 'رسوم خدمة',
    credit_note: 'إشعار ائتمان',
  }
  return labels[type] ?? type
}

function typeColor(type: string) {
  const colors: Record<string, string> = {
    invoice: 'error',
    payment: 'success',
    service: 'error',
    credit_note: 'info',
  }
  return colors[type] ?? 'secondary'
}

const hasFilters = computed(() => !!clientId.value)
const isEmpty = computed(() => props.filters?.client_id && !props.data)
const needsSelection = computed(() => !props.filters?.client_id)

const monthly = computed(() => {
  const months = new Map<string, { debit: number; credit: number }>()
  for (const t of props.data?.transactions ?? []) {
    const key = t.date.slice(0, 7)
    const sum = months.get(key) ?? { debit: 0, credit: 0 }
    months.set(key, { debit: sum.debit + Number(t.debit), credit: sum.credit + Number(t.credit) })
  }

  return [...months].sort(([a], [b]) => a.localeCompare(b))
})

/** زر العودة لصفحة العميل — يظهر عند وجود عميل محدد (سواء فتح من صفحة العميل أو من التقارير) */
const backToClientUrl = computed(() =>
  clientId.value ? `/leads/${clientId.value}` : '',
)
const showBackToClient = computed(() => !!clientId.value)
</script>

<template>
  <Head title="كشف حساب العميل" />

  <div class="client-statement-page" dir="rtl">
    <VAlert
      v-if="flashSuccess && flashExportHint"
      class="no-print cs-export-flash mb-4"
      type="success"
      variant="tonal"
      prominent
      border="start"
      closable
    >
      <div class="d-flex flex-column flex-sm-row align-sm-center ga-2">
        <VIcon icon="tabler-circle-check" size="22" />
        <div>
          <div class="text-subtitle-2 font-weight-bold">
            تم طلب التصدير
          </div>
          <div class="text-body-2 text-medium-emphasis">
            {{ flashSuccess }}
          </div>
          <div class="text-caption text-medium-emphasis mt-1">
            راقب أيقونة الإشعارات أعلى الشاشة — عند الجاهزية اضغط «تحميل» من الإشعار.
          </div>
        </div>
      </div>
    </VAlert>

    <AppPageHeader
      class="no-print"
      title="كشف حساب العميل"
      icon="tabler-report-money"
    >
      <template #icon>
        <VImg
          v-if="office_logo_url"
          :src="office_logo_url"
          alt=""
          class="cs-hero__logo-img"
          cover
        />
        <VIcon
          v-else
          icon="tabler-report-money"
          size="26"
        />
      </template>
      <template #meta>
        <p class="text-caption">
          {{ brandName }}
        </p>
      </template>
      <template #actions>
        <VBtn
          v-if="showBackToClient"
          color="primary"
          variant="flat"
          prepend-icon="tabler-user"
          class="cs-btn-pill"
          @click="router.visit(backToClientUrl)"
        >
          صفحة العميل
        </VBtn>
        <VBtn
          variant="tonal"
          color="primary"
          prepend-icon="tabler-layout-dashboard"
          class="cs-btn-pill"
          @click="router.visit('/reports')"
        >
          مركز التقارير
        </VBtn>
      </template>
    </AppPageHeader>

    <PeriodPresets />

    <section class="cs-filters-shell no-print">
      <VCard class="cs-filters-card" elevation="0">
        <VCardText class="pa-5 pa-md-6">
          <div class="d-flex align-center flex-wrap gap-2 mb-4">
            <VIcon icon="tabler-adjustments-horizontal" size="22" class="text-primary" />
            <h2 class="text-subtitle-1 font-weight-bold mb-0">
              معايير الكشف
            </h2>
            <VChip v-if="hasFilters" size="small" variant="tonal" color="primary" class="ms-auto">
              جاهز للعرض
            </VChip>
          </div>
          <VRow align="end">
            <VCol cols="12" sm="6" lg="4">
              <AppSelect
                v-model="clientId"
                :items="clientOptions"
                item-title="title"
                item-value="value"
                label="العميل"
                density="comfortable"
                hide-details
                clearable
                variant="outlined"
                :placeholder="clients.length ? 'اختر العميل' : 'لا يوجد عملاء'"
                class="cs-field"
              />
            </VCol>
            <VCol cols="12" sm="6" lg="3">
              <AppDateTimePicker
                v-model="startDate"
                label="من تاريخ"
                density="comfortable"
                hide-details
                variant="outlined"
                class="cs-field"
              />
            </VCol>
            <VCol cols="12" sm="6" lg="3">
              <AppDateTimePicker
                v-model="endDate"
                label="إلى تاريخ"
                density="comfortable"
                hide-details
                variant="outlined"
                class="cs-field"
              />
            </VCol>
            <VCol cols="12" sm="12" lg="2" class="d-flex flex-column gap-2">
              <VBtn
                block
                color="primary"
                size="large"
                class="cs-btn-primary"
                prepend-icon="tabler-search"
                @click="applyFilters"
              >
                عرض الكشف
              </VBtn>
            </VCol>
          </VRow>
          <VDivider class="my-5" />
          <div class="d-flex flex-column flex-md-row flex-wrap align-stretch gap-3">
            <p class="text-caption text-medium-emphasis mb-0 align-self-center flex-grow-1">
              تحميل فوري بصيغة PDF أو Excel؛ أو «طابور» للملفات الضخمة — ستصلك إشعاراً عند الجاهزية.
            </p>
            <div class="d-flex flex-wrap gap-2 justify-md-end">
              <VBtn
                v-if="hasFilters && data"
                variant="tonal"
                color="primary"
                prepend-icon="tabler-printer"
                class="cs-export-btn"
                @click="printStatement"
              >
                طباعة
              </VBtn>
              <VTooltip location="top" :disabled="canExport || !hasFilters">
                <template #activator="{ props: tip }">
                  <span v-bind="tip" class="d-inline-block">
                    <VBtn
                      v-if="immediatePdfHref"
                      color="primary"
                      variant="flat"
                      :href="immediatePdfHref"
                      tag="a"
                      prepend-icon="tabler-file-type-pdf"
                      class="cs-export-btn"
                    >
                      PDF فوري
                    </VBtn>
                  </span>
                </template>
                <span>لا تملك صلاحية عرض تقارير المالية</span>
              </VTooltip>
              <VTooltip location="top" :disabled="canExport || !hasFilters">
                <template #activator="{ props: tip }">
                  <span v-bind="tip" class="d-inline-block">
                    <VBtn
                      v-if="immediateXlsxHref"
                      color="success"
                      variant="tonal"
                      :href="immediateXlsxHref"
                      tag="a"
                      prepend-icon="tabler-file-spreadsheet"
                      class="cs-export-btn"
                    >
                      Excel فوري
                    </VBtn>
                  </span>
                </template>
                <span>لا تملك صلاحية عرض تقارير المالية</span>
              </VTooltip>
              <VTooltip location="top" :disabled="canExport || !hasFilters">
                <template #activator="{ props: tip }">
                  <span v-bind="tip" class="d-inline-block">
                    <VBtn
                      variant="outlined"
                      color="secondary"
                      :disabled="!hasFilters || !canExport"
                      :loading="exportBusy"
                      prepend-icon="tabler-clock-bolt"
                      class="cs-export-btn"
                      @click="queuePdf"
                    >
                      طابور PDF
                    </VBtn>
                  </span>
                </template>
                <span>لا تملك صلاحية عرض تقارير المالية</span>
              </VTooltip>
              <VTooltip location="top" :disabled="canExport || !hasFilters">
                <template #activator="{ props: tip }">
                  <span v-bind="tip" class="d-inline-block">
                    <VBtn
                      variant="outlined"
                      color="secondary"
                      :disabled="!hasFilters || !canExport"
                      :loading="exportBusy"
                      prepend-icon="tabler-clock-bolt"
                      class="cs-export-btn"
                      @click="queueXlsx"
                    >
                      طابور Excel
                    </VBtn>
                  </span>
                </template>
                <span>لا تملك صلاحية عرض تقارير المالية</span>
              </VTooltip>
            </div>
          </div>
        </VCardText>
      </VCard>
    </section>

    <!-- محتوى الكشف — تنسيق قريب من كشف الحساب الورقي مع تحسين رقمي -->
    <section v-if="data" class="cs-report">
      <OverviewColumnChart
        class="mb-4 no-print d-print-none"
        title="المدين والدائن شهرياً"
        :categories="monthly.map(m => m[0])"
        :series="[{ name: 'مدين', data: monthly.map(m => m[1].debit) }, { name: 'دائن', data: monthly.map(m => m[1].credit) }]"
        empty-text="لا توجد حركات في هذه الفترة."
      />
      <VCard class="cs-doc-card" elevation="0">
        <VCardText class="cs-doc-body pa-0">
          <div class="cs-doc-header pa-6 pa-md-8">
            <div class="cs-doc-header__top d-flex flex-column flex-lg-row gap-4 justify-space-between">
              <div class="min-w-0">
                <p class="text-overline text-medium-emphasis mb-1 letter-space">
                  {{ brandName }}
                </p>
                <h2 class="cs-doc-title text-h5 font-weight-bold mb-2">
                  {{ periodTitle }}
                </h2>
                <p class="text-body-2 text-medium-emphasis mb-0">
                  عن الفترة من <strong>{{ formatDate(data.start_date) }}</strong>
                  إلى <strong>{{ formatDate(data.end_date) }}</strong>
                </p>
              </div>
              <div class="cs-doc-meta">
                <div class="cs-meta-row">
                  <span class="cs-meta-k">ملف رقم</span>
                  <span class="cs-meta-v">{{ data.client.id }}</span>
                </div>
                <div class="cs-meta-row">
                  <span class="cs-meta-k">العميل</span>
                  <span class="cs-meta-v">{{ data.client.name }}<template v-if="data.client.company"> — {{ data.client.company }}</template></span>
                </div>
                <div class="cs-meta-row">
                  <span class="cs-meta-k">تاريخ طباعة الكشف</span>
                  <span class="cs-meta-v">{{ printedAtLabel }}</span>
                </div>
              </div>
            </div>
            <div
              v-if="data.client.email || data.client.phone || data.client.address"
              class="cs-doc-contact d-flex flex-wrap gap-x-6 gap-y-2 mt-5 pt-5"
            >
              <span v-if="data.client.phone" class="d-flex align-center gap-1 text-body-2">
                <VIcon icon="tabler-phone" size="16" />
                {{ data.client.phone }}
              </span>
              <span v-if="data.client.email" class="d-flex align-center gap-1 text-body-2">
                <VIcon icon="tabler-mail" size="16" />
                {{ data.client.email }}
              </span>
              <span v-if="data.client.address" class="d-flex align-center gap-1 text-body-2">
                <VIcon icon="tabler-map-pin" size="16" />
                {{ data.client.address }}
              </span>
            </div>
          </div>

          <div class="cs-summary-row px-6 px-md-8 pb-6">
            <VRow dense>
              <VCol cols="12" sm="4">
                <div class="cs-stat cs-stat--fees">
                  <span class="cs-stat__label">إجمالي الأتعاب (مدين)</span>
                  <span class="cs-stat__val">{{ formatCurrency(data.total_debit) }}{{ currencySuffix }}</span>
                </div>
              </VCol>
              <VCol cols="12" sm="4">
                <div class="cs-stat cs-stat--paid">
                  <span class="cs-stat__label">إجمالي المسدد (دائن)</span>
                  <span class="cs-stat__val">{{ formatCurrency(data.total_credit) }}{{ currencySuffix }}</span>
                </div>
              </VCol>
              <VCol cols="12" sm="4">
                <div class="cs-stat cs-stat--bal">
                  <span class="cs-stat__label">رصيد الفترة الختامي</span>
                  <span
                    class="cs-stat__val"
                    :class="data.closing_balance >= 0 ? 'text-error' : 'text-success'"
                  >
                    {{ formatCurrency(data.closing_balance) }}{{ currencySuffix }}
                  </span>
                </div>
              </VCol>
            </VRow>
          </div>

          <div class="cs-opening-banner px-6 px-md-8">
            <span class="cs-opening-banner__label">الرصيد الافتتاحي للفترة</span>
            <span
              class="cs-opening-banner__amt"
              :class="data.opening_balance >= 0 ? 'text-error' : 'text-success'"
            >
              {{ formatCurrency(data.opening_balance) }}{{ currencySuffix }}
            </span>
          </div>

          <div class="cs-table-wrap px-4 px-md-6 pb-6 pb-md-8">
            <div class="cs-table-scroll">
              <table class="cs-ledger-table">
                <thead>
                  <tr>
                    <th class="cs-col-date">
                      التاريخ
                    </th>
                    <th class="cs-col-desc">
                      بيان الأعمال
                    </th>
                    <th class="cs-col-num">
                      رسوم
                    </th>
                    <th class="cs-col-num">
                      أتعاب
                    </th>
                    <th class="cs-col-num">
                      المسدد
                    </th>
                    <th class="cs-col-num cs-col-balance">
                      الرصيد
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="!data.transactions.length">
                    <td colspan="6" class="pa-0">
                      <DsEmptyState
                        compact
                        title="لا حركات في الجدول"
                        description="لم تُسجّل فواتير أو مدفوعات في الجدول لهذه الفترة؛ الرصيد الافتتاحي والختامي يظهران أعلاه إن وُجد."
                        icon="tabler-list-details"
                      />
                    </td>
                  </tr>
                  <tr v-for="(row, idx) in data.transactions" :key="idx">
                    <td class="cs-col-date">
                      {{ formatDate(row.date) }}
                    </td>
                    <td class="cs-col-desc">
                      <span class="cs-line-main">{{ statementLine(row) }}</span>
                      <span class="cs-line-sub">
                        <VChip size="x-small" :color="typeColor(row.type)" variant="tonal" class="me-1">
                          {{ typeLabel(row.type) }}
                        </VChip>
                      </span>
                    </td>
                    <td class="cs-col-num">
                      <span class="cs-dash">—</span>
                    </td>
                    <td class="cs-col-num">
                      <span v-if="cellFees(row) != null" class="cs-amt cs-amt--debit">{{ formatCurrency(cellFees(row)!) }}</span>
                      <span v-else class="cs-dash">—</span>
                    </td>
                    <td class="cs-col-num">
                      <span v-if="cellPaid(row) != null" class="cs-amt cs-amt--credit">{{ formatCurrency(cellPaid(row)!) }}</span>
                      <span v-else class="cs-dash">—</span>
                    </td>
                    <td class="cs-col-num cs-col-balance">
                      <span
                        class="cs-balance"
                        :class="row.balance >= 0 ? 'cs-balance--debit' : 'cs-balance--credit'"
                      >
                        {{ formatCurrency(row.balance) }}
                      </span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p class="text-caption text-medium-emphasis mt-3 mb-0 px-2">
              عمود «رسوم» مخصص للمصاريف الحكومية والإدارية عند توفر تفصيلها لاحقاً في النظام؛ حالياً يظهر «—».
            </p>
          </div>

          <div class="cs-doc-footer pa-6 pa-md-8">
            <div class="cs-footer-totals">
              <div class="cs-footer-line">
                <span>إجمالي الأتعاب خلال الفترة</span>
                <strong class="text-error">{{ formatCurrency(data.total_debit) }}{{ currencySuffix }}</strong>
              </div>
              <div class="cs-footer-line">
                <span>إجمالي المسدد خلال الفترة</span>
                <strong class="text-success">{{ formatCurrency(data.total_credit) }}{{ currencySuffix }}</strong>
              </div>
              <VDivider class="my-3" />
              <div class="cs-footer-line cs-footer-line--grand">
                <span>الرصيد النهائي</span>
                <strong
                  :class="data.closing_balance >= 0 ? 'text-error' : 'text-success'"
                  class="text-h6"
                >
                  {{ formatCurrency(data.closing_balance) }}{{ currencySuffix }}
                </strong>
              </div>
            </div>
          </div>
        </VCardText>
      </VCard>
    </section>

    <section v-else-if="isEmpty" class="cs-empty">
      <VCard class="cs-empty-card" elevation="0">
        <VCardText class="py-8 px-6">
          <DsEmptyState
            title="لا توجد حركات في هذه الفترة"
            description="لا توجد فواتير أو مدفوعات أو إشعارات ائتمان مسجّلة للعميل ضمن التواريخ المحددة. جرّب توسيع نطاق التواريخ من مرشحات التقرير."
            icon="tabler-file-off"
          />
        </VCardText>
      </VCard>
    </section>

    <section v-else-if="needsSelection" class="cs-empty">
      <VCard class="cs-empty-card" elevation="0">
        <VCardText class="py-8 px-6">
          <DsEmptyState
            title="اختر عميلاً وعرض الكشف"
            description="حدد العميل والفترة الزمنية ثم اضغط «عرض الكشف» لإظهار الجدول والأرصدة."
            icon="tabler-user-search"
          />
        </VCardText>
      </VCard>
    </section>
  </div>
</template>

<style lang="scss" scoped>
.client-statement-page {
  --cs-page-bg: rgb(var(--v-theme-surface));
  --cs-border: rgba(var(--v-border-color), 0.22);
  --cs-border-strong: rgba(var(--v-border-color), 0.38);
  --cs-muted: rgba(var(--v-theme-on-surface), 0.62);
  --cs-primary: rgb(var(--v-theme-primary));
  min-height: 100%;
  padding-bottom: 2.5rem;
  background: linear-gradient(
    180deg,
    rgba(var(--v-theme-primary), 0.06) 0%,
    var(--cs-page-bg) 220px
  );
}

.cs-hero {
  padding: 1.25rem 1rem 0.5rem;
}

.cs-hero__inner {
  max-width: min(1140px, var(--app-content-max-width, 100%));
  margin: 0 auto;
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 1rem;
}

.cs-hero__brand {
  display: flex;
  gap: 1rem;
  align-items: flex-start;
  min-width: 0;
}

.cs-hero__logo {
  width: 52px;
  height: 52px;
  border-radius: 16px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(var(--v-theme-primary), 0.12);
  color: var(--cs-primary);
  flex-shrink: 0;
  overflow: hidden;
}

.cs-hero__logo-img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  padding: 4px;
}

.cs-export-flash {
  max-width: min(1140px, var(--app-content-max-width, 100%));
}

.cs-btn-pill {
  border-radius: 12px !important;
}

.cs-filters-shell {
  max-width: min(1140px, var(--app-content-max-width, 100%));
  margin: 0.75rem auto 0;
  padding: 0 1rem;
}

.cs-filters-card {
  border-radius: 20px !important;
  border: 1px solid var(--cs-border);
  background: rgba(var(--v-theme-surface), 0.92) !important;
  backdrop-filter: blur(10px);
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.06);
}

.cs-field :deep(.v-field) {
  border-radius: 12px !important;
}

.cs-btn-primary {
  border-radius: 12px !important;
  font-weight: 700 !important;
  letter-spacing: 0.02em;
}

.cs-export-btn {
  border-radius: 12px !important;
  min-width: 108px;
}

.cs-report {
  max-width: min(1140px, var(--app-content-max-width, 100%));
  margin: 1.5rem auto 0;
  padding: 0 1rem;
}

.cs-doc-card {
  border-radius: 20px !important;
  border: 1px solid var(--cs-border);
  overflow: hidden;
  background: rgb(var(--v-theme-surface)) !important;
  box-shadow: 0 4px 24px rgba(0, 0, 0, 0.06);
}

.cs-doc-header {
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-primary), 0.07) 0%,
    rgba(var(--v-theme-surface), 1) 55%
  );
  border-bottom: 1px solid var(--cs-border);
}

.letter-space {
  letter-spacing: 0.08em;
}

.cs-doc-title {
  color: rgb(var(--v-theme-on-surface));
}

.cs-doc-meta {
  min-width: min(100%, 320px);
  padding: 1rem 1.25rem;
  border-radius: 14px;
  background: rgba(var(--v-theme-on-surface), 0.04);
  border: 1px solid var(--cs-border);
}

.cs-meta-row {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  padding: 0.35rem 0;
  border-bottom: 1px dashed var(--cs-border);
  font-size: 0.8125rem;
}

.cs-meta-row:last-child {
  border-bottom: none;
  padding-bottom: 0;
}

.cs-meta-k {
  color: var(--cs-muted);
  font-weight: 600;
}

.cs-meta-v {
  font-weight: 600;
  word-break: break-word;
}

.cs-doc-contact {
  border-top: 1px solid var(--cs-border);
  color: var(--cs-muted);
}

.cs-stat {
  border-radius: 14px;
  padding: 1rem 1.15rem;
  height: 100%;
  border: 1px solid var(--cs-border);
  background: rgba(var(--v-theme-on-surface), 0.03);
}

.cs-stat__label {
  display: block;
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--cs-muted);
  margin-bottom: 0.35rem;
}

.cs-stat__val {
  font-size: 1.05rem;
  font-weight: 800;
  letter-spacing: 0.01em;
}

.cs-stat--fees {
  border-color: rgba(var(--v-theme-error), 0.22);
  background: rgba(var(--v-theme-error), 0.04);
}

.cs-stat--paid {
  border-color: rgba(var(--v-theme-success), 0.22);
  background: rgba(var(--v-theme-success), 0.04);
}

.cs-stat--bal {
  border-color: rgba(var(--v-theme-primary), 0.25);
  background: rgba(var(--v-theme-primary), 0.05);
}

.cs-opening-banner {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  margin: 0 0 0.5rem;
  padding-top: 0.25rem;
  padding-bottom: 0.25rem;
}

.cs-opening-banner__label {
  font-weight: 700;
  font-size: 0.9rem;
}

.cs-opening-banner__amt {
  font-size: 1.05rem;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
}

.cs-table-scroll {
  overflow-x: auto;
  border-radius: 14px;
  border: 1px solid var(--cs-border-strong);
  background: rgba(var(--v-theme-on-surface), 0.02);
}

.cs-ledger-table {
  width: 100%;
  min-width: 720px;
  border-collapse: separate;
  border-spacing: 0;
  font-size: 0.875rem;
}

.cs-ledger-table th,
.cs-ledger-table td {
  padding: 0.85rem 1rem;
  text-align: right;
  vertical-align: top;
  border-bottom: 1px solid var(--cs-border);
}

.cs-ledger-table th {
  background: rgba(var(--v-theme-primary), 0.1);
  color: var(--cs-primary);
  font-weight: 700;
  font-size: 0.78rem;
  text-transform: none;
  letter-spacing: 0.02em;
  position: sticky;
  top: 0;
  z-index: 1;
}

.cs-ledger-table tbody tr {
  transition: background 0.15s ease;
}

.cs-ledger-table tbody tr:hover {
  background: rgba(var(--v-theme-primary), 0.04);
}

.cs-col-num {
  text-align: left !important;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
  width: 1%;
}

.cs-col-date {
  white-space: nowrap;
  width: 1%;
  font-weight: 600;
}

.cs-col-desc {
  min-width: 200px;
  max-width: 380px;
}

.cs-line-main {
  display: block;
  font-weight: 600;
  line-height: 1.45;
  word-break: break-word;
}

.cs-line-sub {
  display: block;
  margin-top: 0.35rem;
}

.cs-dash {
  color: var(--cs-muted);
  opacity: 0.65;
}

.cs-amt {
  font-weight: 700;
}

.cs-amt--debit {
  color: rgb(var(--v-theme-error));
}

.cs-amt--credit {
  color: rgb(var(--v-theme-success));
}

.cs-balance {
  font-weight: 800;
}

.cs-balance--debit {
  color: rgb(var(--v-theme-error));
}

.cs-balance--credit {
  color: rgb(var(--v-theme-success));
}

.cs-doc-footer {
  background: rgba(var(--v-theme-on-surface), 0.03);
  border-top: 1px solid var(--cs-border);
}

.cs-footer-totals {
  max-width: 420px;
  margin-inline-start: auto;
}

.cs-footer-line {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 1rem;
  font-size: 0.9rem;
  padding: 0.25rem 0;
}

.cs-footer-line--grand {
  padding-top: 0.5rem;
  font-size: 1rem;
}

.cs-empty {
  max-width: min(1140px, var(--app-content-max-width, 100%));
  margin: 1.5rem auto 0;
  padding: 0 1rem;
}

.cs-empty-card {
  border-radius: 20px !important;
  border: 1px dashed var(--cs-border-strong);
  background: rgba(var(--v-theme-surface), 0.9) !important;
}

.cs-empty-icon {
  width: 80px;
  height: 80px;
  margin-inline: auto;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(var(--v-theme-on-surface), 0.06);
  color: var(--cs-muted);
}

@media (max-width: 600px) {
  .cs-ledger-table th,
  .cs-ledger-table td {
    padding: 0.65rem 0.75rem;
    font-size: 0.8125rem;
  }

  .cs-footer-totals {
    margin-inline-start: 0;
    max-width: none;
  }
}

@media print {
  .no-print {
    display: none !important;
  }

  .client-statement-page {
    background: #fff !important;
    padding: 0.5rem 0 0 !important;
  }

  .cs-report {
    max-width: none !important;
    margin: 0 auto !important;
    padding: 0 0.5rem !important;
  }

  .cs-doc-card {
    box-shadow: none !important;
    border: 1px solid #e2e8f0 !important;
  }

  .cs-ledger-table th {
    print-color-adjust: exact;
    -webkit-print-color-adjust: exact;
  }
}
</style>
