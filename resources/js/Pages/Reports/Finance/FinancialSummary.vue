<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useDisplay, useTheme } from 'vuetify'
import ReportApplyFiltersButton from '@/components/reports/ReportApplyFiltersButton.vue'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import VueApexCharts from '@/shims/SafeVueApexCharts.vue'
import { formatDate } from '@/utils/date'
import { buildReportDonutOptions, buildReportHorizontalBarOptions } from '@/utils/reportCharts'

const props = defineProps<{
  data: {
    start_date: string
    end_date: string
    revenue: {
      total_invoices: number
      total_amount: number
      paid_amount: number
      pending_amount: number
      invoices: Array<{
        id: number
        invoice_number: string
        client_name: string
        invoice_date: string
        total: number
        status: string
        paid_amount: number
      }>
    }
    expenses: {
      total_expenses: number
      total_amount: number
      approved_amount: number
      paid_amount: number
      expenses: Array<{
        id: number
        expense_number: string
        description: string
        category: string
        project_name: string
        client_name: string
        expense_date: string
        amount: number
        status: string
      }>
      by_category: Array<{
        category: string
        count: number
        total: number
      }>
    }
    payments: {
      total_payments: number
      total_amount: number
      payments: Array<{
        id: number
        payment_number: string
        invoice_number: string
        bank_account: string
        payment_date: string
        amount: number
        payment_method: string
        status: string
      }>
    }
    net_income: number
  }
  filters: {
    start_date?: string
    end_date?: string
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()
const display = useDisplay()

const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')

function applyFilters() {
  router.get('/reports/finance/financial-summary', {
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

function getStatusColor(status: string) {
  const statusMap: Record<string, string> = {
    paid: 'success',
    approved: 'success',
    pending: 'warning',
    sent: 'info',
    partially_paid: 'warning',
    draft: 'default',
    rejected: 'error',
  }
  return statusMap[status] || 'default'
}

function getStatusLabel(status: string) {
  const statusMap: Record<string, string> = {
    paid: 'مدفوع',
    approved: 'معتمد',
    pending: 'قيد الانتظار',
    sent: 'مرسل',
    partially_paid: 'مدفوع جزئياً',
    draft: 'مسودة',
    rejected: 'مرفوض',
  }
  return statusMap[status] || 'غير محدد'
}

const invoiceHeaders = [
  { title: 'رقم الفاتورة', key: 'invoice_number', align: 'start' },
  { title: 'العميل', key: 'client_name', align: 'start' },
  { title: 'التاريخ', key: 'invoice_date', align: 'start' },
  { title: 'المبلغ الإجمالي', key: 'total', align: 'end' },
  { title: 'المدفوع', key: 'paid_amount', align: 'end' },
  { title: 'الحالة', key: 'status', align: 'center' },
]

const expenseHeaders = [
  { title: 'رقم المصروف', key: 'expense_number', align: 'start' },
  { title: 'الوصف', key: 'description', align: 'start' },
  { title: 'الفئة', key: 'category', align: 'start' },
  { title: 'المشروع', key: 'project_name', align: 'start' },
  { title: 'العميل', key: 'client_name', align: 'start' },
  { title: 'التاريخ', key: 'expense_date', align: 'start' },
  { title: 'المبلغ', key: 'amount', align: 'end' },
  { title: 'الحالة', key: 'status', align: 'center' },
]

const paymentHeaders = [
  { title: 'رقم الدفعة', key: 'payment_number', align: 'start' },
  { title: 'رقم الفاتورة', key: 'invoice_number', align: 'start' },
  { title: 'الحساب البنكي', key: 'bank_account', align: 'start' },
  { title: 'التاريخ', key: 'payment_date', align: 'start' },
  { title: 'المبلغ', key: 'amount', align: 'end' },
  { title: 'طريقة الدفع', key: 'payment_method', align: 'start' },
  { title: 'الحالة', key: 'status', align: 'center' },
]

const expenseCategoryTableHeaders = [
  { title: 'الفئة', key: 'category', align: 'start' as const },
  { title: 'العدد', key: 'count', align: 'center' as const },
  { title: 'الإجمالي', key: 'total', align: 'end' as const },
]

const revenuePaidPendingSeries = computed(() => [
  Math.max(0, Number(props.data.revenue.paid_amount ?? 0)),
  Math.max(0, Number(props.data.revenue.pending_amount ?? 0)),
])
const revenuePaidPendingOptions = computed(() =>
  buildReportDonutOptions(vuetifyTheme.current.value, ['مدفوع', 'معلق']),
)

const expenseCategorySlice = computed(() =>
  [...(props.data.expenses?.by_category ?? [])].sort((a, b) => b.total - a.total).slice(0, 10),
)
const expenseCategoryBarSeries = computed(() => [
  { name: 'مصروف', data: expenseCategorySlice.value.map(c => c.total) },
])
const expenseCategoryBarOptions = computed(() => {
  const base = buildReportHorizontalBarOptions(
    vuetifyTheme.current.value,
    expenseCategorySlice.value.map(c =>
      c.category && c.category.length > 22 ? `${c.category.slice(0, 22)}…` : (c.category || '—'),
    ),
  )
  return {
    ...base,
    colors: ['rgb(var(--v-theme-error))'],
    xaxis: {
      ...(base.xaxis as Record<string, unknown>),
      labels: { formatter: (val: string) => formatCurrency(Number(val)) },
    },
  }
})

const donutHeight = computed(() => (display.xs.value ? 240 : 280))
const expenseCategoryChartHeight = computed(() =>
  Math.min(420, Math.max(220, expenseCategorySlice.value.length * 40 + 100)),
)
</script>

<template>
  <Head :title="t('Financial Summary Report')" />

  <div class="index-page-layout reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="reports-page-card">
          <ReportPageToolbar title="ملخص مالي شامل" />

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
                <ReportApplyFiltersButton
                  block
                  @apply="applyFilters"
                />
              </VCol>
            </VRow>

            <!-- Period Info -->
            <VAlert
              type="info"
              variant="tonal"
              class="mb-4"
            >
              الفترة: من {{ formatDate(data.start_date) }} إلى {{ formatDate(data.end_date) }}
            </VAlert>

            <!-- Charts -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="5"
              >
                <VCard
                  variant="outlined"
                  class="report-chart-card"
                >
                  <VCardTitle class="text-subtitle-1">
                    الفواتير: مدفوع مقابل معلق
                  </VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="donut"
                      :height="donutHeight"
                      :options="revenuePaidPendingOptions"
                      :series="revenuePaidPendingSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="7"
              >
                <VCard
                  variant="outlined"
                  class="report-chart-card"
                >
                  <VCardTitle class="text-subtitle-1">
                    المصروفات حسب الفئة (أعلى 10)
                  </VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="expenseCategoryChartHeight"
                      :options="expenseCategoryBarOptions"
                      :series="expenseCategoryBarSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Revenue Section -->
            <VRow class="mb-4">
              <VCol cols="12">
                <VCard
                  variant="tonal"
                  color="success"
                >
                  <VCardTitle class="text-success">
                    الإيرادات
                  </VCardTitle>
                  <VDivider />
                  <VCardText>
                    <VRow class="mb-4">
                      <VCol
                        cols="12"
                        md="3"
                      >
                        <div class="text-h6 mb-1">
                          {{ data.revenue.total_invoices }}
                        </div>
                        <div class="text-body-2 text-medium-emphasis">
                          إجمالي الفواتير
                        </div>
                      </VCol>
                      <VCol
                        cols="12"
                        md="3"
                      >
                        <div class="text-h6 mb-1 text-success">
                          {{ formatCurrency(data.revenue.total_amount) }}
                        </div>
                        <div class="text-body-2 text-medium-emphasis">
                          إجمالي المبلغ
                        </div>
                      </VCol>
                      <VCol
                        cols="12"
                        md="3"
                      >
                        <div class="text-h6 mb-1 text-success">
                          {{ formatCurrency(data.revenue.paid_amount) }}
                        </div>
                        <div class="text-body-2 text-medium-emphasis">
                          المدفوع
                        </div>
                      </VCol>
                      <VCol
                        cols="12"
                        md="3"
                      >
                        <div class="text-h6 mb-1 text-warning">
                          {{ formatCurrency(data.revenue.pending_amount) }}
                        </div>
                        <div class="text-body-2 text-medium-emphasis">
                          المعلق
                        </div>
                      </VCol>
                    </VRow>

                    <!-- Invoices Table -->
                    <VDataTable
                      :headers="invoiceHeaders"
                      :items="data.revenue.invoices || []"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                      class="elevation-0 no-sticky-actions-col"
                    >
                      <template #item.total="{ item }">
                        <span class="font-weight-bold">
                          {{ formatCurrency(item.total) }}
                        </span>
                      </template>
                      <template #item.paid_amount="{ item }">
                        <span class="text-success">
                          {{ formatCurrency(item.paid_amount) }}
                        </span>
                      </template>
                      <template #item.status="{ item }">
                        <VChip
                          :color="getStatusColor(item.status)"
                          size="small"
                        >
                          {{ getStatusLabel(item.status) }}
                        </VChip>
                      </template>
                    </VDataTable>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Expenses Section -->
            <VRow class="mb-4">
              <VCol cols="12">
                <VCard
                  variant="tonal"
                  color="error"
                >
                  <VCardTitle class="text-error">
                    المصروفات
                  </VCardTitle>
                  <VDivider />
                  <VCardText>
                    <VRow class="mb-4">
                      <VCol
                        cols="12"
                        md="3"
                      >
                        <div class="text-h6 mb-1">
                          {{ data.expenses.total_expenses }}
                        </div>
                        <div class="text-body-2 text-medium-emphasis">
                          إجمالي المصروفات
                        </div>
                      </VCol>
                      <VCol
                        cols="12"
                        md="3"
                      >
                        <div class="text-h6 mb-1 text-error">
                          {{ formatCurrency(data.expenses.total_amount) }}
                        </div>
                        <div class="text-body-2 text-medium-emphasis">
                          إجمالي المبلغ
                        </div>
                      </VCol>
                      <VCol
                        cols="12"
                        md="3"
                      >
                        <div class="text-h6 mb-1 text-warning">
                          {{ formatCurrency(data.expenses.approved_amount) }}
                        </div>
                        <div class="text-body-2 text-medium-emphasis">
                          المعتمد
                        </div>
                      </VCol>
                      <VCol
                        cols="12"
                        md="3"
                      >
                        <div class="text-h6 mb-1 text-error">
                          {{ formatCurrency(data.expenses.paid_amount) }}
                        </div>
                        <div class="text-body-2 text-medium-emphasis">
                          المدفوع
                        </div>
                      </VCol>
                    </VRow>

                    <!-- Expenses by Category -->
                    <VCard
                      variant="outlined"
                      class="mb-4"
                    >
                      <VCardTitle class="text-h6">
                        المصروفات حسب الفئة
                      </VCardTitle>
                      <VDivider />
                      <VCardText>
                        <VDataTable
                          :headers="expenseCategoryTableHeaders"
                          :items="data.expenses.by_category || []"
                          mobile-breakpoint="md"
                          class="elevation-0 no-sticky-actions-col"
                        >
                          <template #item.total="{ item }">
                            <span class="text-error font-weight-bold">
                              {{ formatCurrency(item.total) }}
                            </span>
                          </template>
                        </VDataTable>
                      </VCardText>
                    </VCard>

                    <!-- Expenses Table -->
                    <VDataTable
                      :headers="expenseHeaders"
                      :items="data.expenses.expenses || []"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                      class="elevation-0 no-sticky-actions-col"
                    >
                      <template #item.amount="{ item }">
                        <span class="text-error font-weight-bold">
                          {{ formatCurrency(item.amount) }}
                        </span>
                      </template>
                      <template #item.status="{ item }">
                        <VChip
                          :color="getStatusColor(item.status)"
                          size="small"
                        >
                          {{ getStatusLabel(item.status) }}
                        </VChip>
                      </template>
                    </VDataTable>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Payments Section -->
            <VRow class="mb-4">
              <VCol cols="12">
                <VCard variant="tonal">
                  <VCardTitle>المدفوعات</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <VRow class="mb-4">
                      <VCol
                        cols="12"
                        md="6"
                      >
                        <div class="text-h6 mb-1">
                          {{ data.payments.total_payments }}
                        </div>
                        <div class="text-body-2 text-medium-emphasis">
                          إجمالي المدفوعات
                        </div>
                      </VCol>
                      <VCol
                        cols="12"
                        md="6"
                      >
                        <div class="text-h6 mb-1 text-primary">
                          {{ formatCurrency(data.payments.total_amount) }}
                        </div>
                        <div class="text-body-2 text-medium-emphasis">
                          إجمالي المبلغ
                        </div>
                      </VCol>
                    </VRow>

                    <!-- Payments Table -->
                    <VDataTable
                      :headers="paymentHeaders"
                      :items="data.payments.payments || []"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                      class="elevation-0 no-sticky-actions-col"
                    >
                      <template #item.amount="{ item }">
                        <span class="text-primary font-weight-bold">
                          {{ formatCurrency(item.amount) }}
                        </span>
                      </template>
                      <template #item.status="{ item }">
                        <VChip
                          :color="getStatusColor(item.status)"
                          size="small"
                        >
                          {{ getStatusLabel(item.status) }}
                        </VChip>
                      </template>
                    </VDataTable>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Net Income -->
            <VRow>
              <VCol cols="12">
                <VCard
                  variant="tonal"
                  :color="data.net_income >= 0 ? 'success' : 'error'"
                >
                  <VCardTitle
                    :class="data.net_income >= 0 ? 'text-success' : 'text-error'"
                  >
                    صافي الدخل
                  </VCardTitle>
                  <VDivider />
                  <VCardText>
                    <div
                      :class="data.net_income >= 0 ? 'text-success' : 'text-error'"
                      class="text-h3 text-center mb-2"
                    >
                      {{ formatCurrency(data.net_income) }}
                    </div>
                    <div class="text-body-2 text-center text-medium-emphasis">
                      الإيرادات - المصروفات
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
