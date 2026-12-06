<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useTheme } from 'vuetify'
import VueApexCharts from 'vue3-apexcharts'
import { visitBinaryDownload } from '@/utils/listExport'
import { safeRoute } from '@/utils/route'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  dashboard: {
    analysis: {
      total_revenue: number
      total_expenses: number
      net_profit_loss: number
      cash_balance: number
      outstanding_payments: number
      custody_balances: { total_disbursed: number; total_spent: number; total_remaining: number }
      employee_expense_totals: Array<{ user_name: string; total: number }>
      as_of?: string
    }
    audit: {
      findings_count: number
      critical_count: number
      warning_count: number
      findings: Array<{ type: string; severity: string; title: string; message: string; reference_type: string | null; reference_id: number | null }>
    }
    profit_loss_summary: {
      total_revenue: number
      total_expenses: number
      net_income: number
      expense_by_category: Array<{ category: string; amount: number }>
      expense_by_employee: Array<{ employee_name: string; amount: number }>
    }
    predictions: {
      next_month_expected_revenue: number
      next_month_expected_expenses: number
      next_month_expected_profit: number
      revenue_trend_pct: number
      expense_trend_pct: number
      based_on_months: number
    }
    alerts: Array<{
      code: string
      severity: string
      title: string
      message: string
      action_url: string
      action_label: string
    }>
    charts: {
      monthly_performance: Array<{ month: string; revenue: number; expenses: number; profit: number }>
      top_spending_categories: Array<{ category: string; amount: number }>
      employee_expense_tracking: Array<{ user_name: string; total: number }>
      custody_distribution: Record<string, number>
    }
    generated_at?: string
  }
}>()

const vuetifyTheme = useTheme()

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', { style: 'currency', currency: 'EGP', minimumFractionDigits: 0 }).format(amount)
}

const a = computed(() => props.dashboard?.analysis ?? {})
const pl = computed(() => props.dashboard?.profit_loss_summary ?? {})
const pred = computed(() => props.dashboard?.predictions ?? {})
const monthly = computed(() => props.dashboard?.charts?.monthly_performance ?? [])
const categories = computed(() => props.dashboard?.charts?.top_spending_categories ?? [])
const employeeExp = computed(() => props.dashboard?.charts?.employee_expense_tracking ?? [])
const custodyDist = computed(() => props.dashboard?.charts?.custody_distribution ?? {})
const totalExpensesForPct = computed(() => pl.value.total_expenses || 1)

// Revenue vs Expenses bar chart
const revenueVsExpSeries = computed(() => [
  { name: 'الإيرادات', data: monthly.value.map(m => m.revenue) },
  { name: 'المصروفات', data: monthly.value.map(m => m.expenses) },
])
const revenueVsExpOptions = computed(() => {
  const c = vuetifyTheme.current.value.colors
  return {
    chart: { type: 'bar', toolbar: { show: false }, stacked: false },
    plotOptions: { bar: { horizontal: false, columnWidth: '55%', borderRadius: 6 } },
    colors: [c.success ?? '#16A34A', c.error ?? '#DC2626'],
    dataLabels: { enabled: false },
    xaxis: { categories: monthly.value.map(m => m.month) },
    yaxis: { labels: { formatter: (v: number) => (v >= 1000 ? `${(v / 1000).toFixed(0)}k` : String(v)) } },
    legend: { position: 'top' },
    grid: { borderColor: 'rgba(var(--v-border-color), 0.2)', strokeDashArray: 4 },
  }
})

// Monthly profit line (optional small chart)
const profitSeries = computed(() => [{ name: 'صافي الربح', data: monthly.value.map(m => m.profit) }])
const profitChartOptions = computed(() => {
  const c = vuetifyTheme.current.value.colors
  return {
    chart: { type: 'area', toolbar: { show: false }, sparkline: { enabled: false } },
    stroke: { curve: 'smooth', width: 2 },
    fill: { type: 'gradient', gradient: { opacityFrom: 0.4, opacityTo: 0.05 } },
    colors: [c.primary ?? '#1C75BC'],
    xaxis: { categories: monthly.value.map(m => m.month) },
    dataLabels: { enabled: false },
    tooltip: { y: { formatter: (v: number) => formatCurrency(v) } },
  }
})

const refresh = () => router.get(safeRoute('finance.ai-cfo.index'), { refresh: 1 })

function downloadAiCfoExport(format: 'xlsx' | 'pdf') {
  visitBinaryDownload(`${safeRoute('finance.ai-cfo.export')}?format=${format}`)
}

function visitAlertAction(url: string) {
  if (!url?.trim())
    return
  const u = url.trim()
  if (/^https?:\/\//i.test(u)) {
    window.location.assign(u)
    return
  }
  router.visit(u)
}
</script>

<template>
  <Head title="الذكاء المالي" />

  <div class="enterprise-finance ai-cfo-dashboard">
    <AppPageHeader
      variant="gradient"
      class="mb-4 mb-sm-6"
      title="الذكاء المالي"
      subtitle="تحليل مالي مستمر، مراجعة تلقائية، وتوقعات وإشعارات استراتيجية."
      icon="tabler-brain"
    >
      <template #actions>
        <div class="d-flex flex-wrap gap-2 align-center">
          <VBtn variant="flat" class="glass-btn-compact ai-cfo-glass" size="small" @click="refresh">
            <VIcon icon="tabler-refresh" start /> تحديث
          </VBtn>
          <VBtn variant="flat" class="glass-btn-compact ai-cfo-glass" size="small" @click="downloadAiCfoExport('xlsx')">
            <VIcon icon="tabler-file-spreadsheet" start /> Excel
          </VBtn>
          <VBtn variant="flat" class="glass-btn-compact ai-cfo-glass" size="small" @click="downloadAiCfoExport('pdf')">
            <VIcon icon="tabler-file-text" start /> PDF
          </VBtn>
          <VBtn variant="flat" size="small" class="ai-cfo-glass-tonal" @click="router.visit(safeRoute('finance.index'))">
            لوحة المالية
          </VBtn>
        </div>
      </template>
      <template #after>
        <div class="d-flex flex-wrap gap-1 align-center">
          <VChip
            size="small"
            variant="tonal"
            class="ai-cfo-nav-chip ai-cfo-nav-chip--click"
            role="link"
            tabindex="0"
            @click="router.visit('/ai-erp-brain')"
            @keydown.enter="router.visit('/ai-erp-brain')"
          >
            الذكاء العام
          </VChip>
          <VChip
            size="small"
            variant="tonal"
            class="ai-cfo-nav-chip ai-cfo-nav-chip--click"
            role="link"
            tabindex="0"
            @click="router.visit('/autonomous-system')"
            @keydown.enter="router.visit('/autonomous-system')"
          >
            المنصة المستقلة
          </VChip>
          <VChip size="small" variant="flat" color="primary" class="ai-cfo-nav-chip-active">
            الذكاء المالي
          </VChip>
        </div>
      </template>
    </AppPageHeader>

    <!-- Alerts -->
    <VAlert
      v-for="(alert, idx) in dashboard.alerts"
      :key="idx"
      :type="alert.severity === 'error' ? 'error' : alert.severity === 'warning' ? 'warning' : 'info'"
      variant="tonal"
      class="mb-3"
      closable
    >
      <VAlertTitle>{{ alert.title }}</VAlertTitle>
      {{ alert.message }}
      <template #append>
        <VBtn size="small" variant="text" class="min-touch-target-ai-alert" @click="visitAlertAction(alert.action_url)">
          {{ alert.action_label }}
        </VBtn>
      </template>
    </VAlert>

    <!-- KPIs -->
    <VRow class="mb-4">
      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-morph finance-kpi-card">
          <VCardText class="pa-4">
            <div class="d-flex align-center justify-space-between mb-2">
              <div class="kpi-icon-box bg-success-transparent">
                <VIcon icon="tabler-currency-dollar" color="success" size="24" />
              </div>
            </div>
            <p class="text-subtitle-2 text-medium-emphasis mb-1">
              إجمالي الإيرادات
            </p>
            <h3 class="text-h5 font-weight-bold">
              {{ formatCurrency(a.total_revenue || 0) }}
            </h3>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-morph finance-kpi-card">
          <VCardText class="pa-4">
            <div class="d-flex align-center justify-space-between mb-2">
              <div class="kpi-icon-box bg-error-transparent">
                <VIcon icon="tabler-receipt" color="error" size="24" />
              </div>
            </div>
            <p class="text-subtitle-2 text-medium-emphasis mb-1">
              إجمالي المصروفات
            </p>
            <h3 class="text-h5 font-weight-bold">
              {{ formatCurrency(a.total_expenses || 0) }}
            </h3>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-morph finance-kpi-card">
          <VCardText class="pa-4">
            <div class="d-flex align-center justify-space-between mb-2">
              <div class="kpi-icon-box bg-primary-transparent">
                <VIcon icon="tabler-trending-up" color="primary" size="24" />
              </div>
            </div>
            <p class="text-subtitle-2 text-medium-emphasis mb-1">
              صافي الربح/الخسارة
            </p>
            <h3 class="text-h5 font-weight-bold" :class="(a.net_profit_loss || 0) >= 0 ? 'text-success' : 'text-error'">
              {{ formatCurrency(a.net_profit_loss || 0) }}
            </h3>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-morph finance-kpi-card">
          <VCardText class="pa-4">
            <div class="d-flex align-center justify-space-between mb-2">
              <div class="kpi-icon-box bg-info-transparent">
                <VIcon icon="tabler-wallet" color="info" size="24" />
              </div>
            </div>
            <p class="text-subtitle-2 text-medium-emphasis mb-1">
              الرصيد النقدي
            </p>
            <h3 class="text-h5 font-weight-bold">
              {{ formatCurrency(a.cash_balance || 0) }}
            </h3>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Revenue vs Expenses + Monthly performance -->
    <VRow class="mb-4">
      <VCol cols="12" lg="8">
        <VCard class="glass-morph">
          <VCardItem>
            <VCardTitle class="text-h6">
              الإيرادات مقابل المصروفات — الأداء الشهري
            </VCardTitle>
          </VCardItem>
          <VCardText>
            <VueApexCharts
              v-if="monthly.length"
              type="bar"
              height="320"
              :options="revenueVsExpOptions"
              :series="revenueVsExpSeries"
            />
            <DsEmptyState
              v-else
              compact
              title="لا توجد بيانات شهرية"
              description="عند توفر إيرادات ومصروفات موزعة على الأشهر سيظهر الرسم البياني هنا."
              icon="tabler-chart-bar"
            />
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" lg="4">
        <VCard class="glass-morph">
          <VCardItem>
            <VCardTitle class="text-h6">
              التوقعات المالية
            </VCardTitle>
          </VCardItem>
          <VCardText>
            <p class="text-body-2 mb-2">
              الشهر القادم (تقدير من آخر {{ pred.based_on_months || 6 }} أشهر):
            </p>
            <div class="d-flex justify-space-between mb-2">
              <span>الإيرادات المتوقعة</span>
              <strong>{{ formatCurrency(pred.next_month_expected_revenue || 0) }}</strong>
            </div>
            <div class="d-flex justify-space-between mb-2">
              <span>المصروفات المتوقعة</span>
              <strong>{{ formatCurrency(pred.next_month_expected_expenses || 0) }}</strong>
            </div>
            <div class="d-flex justify-space-between mb-2">
              <span>صافي الربح المتوقع</span>
              <strong :class="(pred.next_month_expected_profit || 0) >= 0 ? 'text-success' : 'text-error'">
                {{ formatCurrency(pred.next_month_expected_profit || 0) }}
              </strong>
            </div>
            <VDivider class="my-3" />
            <div class="d-flex justify-space-between">
              <span>اتجاه الإيرادات</span>
              <VChip size="x-small" :color="(pred.revenue_trend_pct || 0) >= 0 ? 'success' : 'error'" variant="tonal">
                {{ (pred.revenue_trend_pct || 0) >= 0 ? '+' : '' }}{{ pred.revenue_trend_pct || 0 }}%
              </VChip>
            </div>
            <div class="d-flex justify-space-between mt-1">
              <span>اتجاه المصروفات</span>
              <VChip size="x-small" :color="(pred.expense_trend_pct || 0) <= 0 ? 'success' : 'warning'" variant="tonal">
                {{ (pred.expense_trend_pct || 0) >= 0 ? '+' : '' }}{{ pred.expense_trend_pct || 0 }}%
              </VChip>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Top spending + Employee expense + Custody -->
    <VRow class="mb-4">
      <VCol cols="12" md="4">
        <VCard class="glass-morph h-100">
          <VCardItem>
            <VCardTitle class="text-h6">
              أعلى فئات المصروفات
            </VCardTitle>
          </VCardItem>
          <VCardText>
            <div v-for="(item, i) in categories.slice(0, 8)" :key="i" class="mb-3">
              <div class="d-flex justify-space-between align-center mb-1">
                <span class="text-body-2">{{ item.category || '—' }}</span>
                <span class="font-weight-medium">{{ formatCurrency(item.amount) }}</span>
              </div>
              <VProgressLinear
                :model-value="(item.amount / totalExpensesForPct) * 100"
                height="6"
                rounded
                color="error"
                class="opacity-80"
              />
            </div>
            <DsEmptyState
              v-if="!categories.length"
              compact
              title="لا توجد فئات مصروفات"
              description="لا توجد مصروفات مصنّفة في الفترة الحالية لعرض أعلى الفئات."
              icon="tabler-receipt-off"
            />
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" md="4">
        <VCard class="glass-morph h-100">
          <VCardItem>
            <VCardTitle class="text-h6">
              مصروفات الموظفين
            </VCardTitle>
          </VCardItem>
          <VCardText>
            <div v-if="employeeExp.length" class="ai-cfo-table-scroll">
              <VTable class="transparent-table ai-cfo-mini-table" density="compact">
                <tbody>
                  <tr v-for="(row, i) in employeeExp.slice(0, 8)" :key="i">
                    <td class="text-body-2">
                      {{ row.user_name || '—' }}
                    </td>
                    <td class="text-end font-weight-medium">
                      {{ formatCurrency(row.total) }}
                    </td>
                  </tr>
                </tbody>
              </VTable>
            </div>
            <DsEmptyState
              v-else
              compact
              title="لا توجد مصروفات موظفين"
              description="تظهر هنا مجاميع مصروفات الموظفين عند تسجيلها وربطها بالعهدة أو المصروفات."
              icon="tabler-users-group"
            />
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" md="4">
        <VCard class="glass-morph h-100">
          <VCardItem>
            <VCardTitle class="text-h6">
              توزيع العهد
            </VCardTitle>
          </VCardItem>
          <VCardText>
            <div class="d-flex justify-space-between mb-2">
              <span>معتمدة</span>
              <strong>{{ custodyDist.approved ?? 0 }}</strong>
            </div>
            <div class="d-flex justify-space-between mb-2">
              <span>مغلقة</span>
              <strong>{{ custodyDist.closed ?? 0 }}</strong>
            </div>
            <div class="d-flex justify-space-between mb-2">
              <span>مسوية</span>
              <strong>{{ custodyDist.settled ?? 0 }}</strong>
            </div>
            <div class="d-flex justify-space-between mb-2">
              <span>قيد الانتظار</span>
              <strong>{{ custodyDist.pending ?? 0 }}</strong>
            </div>
            <VDivider class="my-2" />
            <div class="d-flex justify-space-between">
              <span>المتبقي من العهد</span>
              <strong class="text-primary">{{ formatCurrency(a.custody_balances?.total_remaining ?? 0) }}</strong>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Audit findings -->
    <VRow>
      <VCol cols="12" lg="6">
        <VCard class="glass-morph">
          <VCardItem>
            <VCardTitle class="text-h6">
              المراجعة المالية التلقائية
            </VCardTitle>
            <template #append>
              <VChip v-if="dashboard.audit?.critical_count" size="x-small" color="error">
                {{ dashboard.audit.critical_count }} حرجة
              </VChip>
              <VChip v-if="dashboard.audit?.warning_count" size="x-small" color="warning">
                {{ dashboard.audit.warning_count }} تحذير
              </VChip>
            </template>
          </VCardItem>
          <VCardText>
            <div v-if="dashboard.audit?.findings?.length" class="ai-cfo-table-scroll">
              <VTable class="transparent-table ai-cfo-mini-table" density="compact">
                <thead>
                  <tr>
                    <th class="text-start">
                      النوع
                    </th>
                    <th class="text-start">
                      الخطورة
                    </th>
                    <th class="text-start">
                      البيان
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(f, i) in dashboard.audit.findings.slice(0, 8)" :key="i">
                    <td class="text-body-2">
                      {{ f.type }}
                    </td>
                    <td>
                      <VChip size="x-small" :color="f.severity === 'critical' ? 'error' : f.severity === 'warning' ? 'warning' : 'info'" variant="tonal">
                        {{ f.severity }}
                      </VChip>
                    </td>
                    <td class="text-body-2 text-truncate max-w-200">
                      {{ f.message }}
                    </td>
                  </tr>
                </tbody>
              </VTable>
            </div>
            <DsEmptyState
              v-else
              compact
              title="لا توجد ملاحظات حرجة"
              description="لم يُرصد في المراجعة التلقائية معالم خطرة ضمن العينة المعروضة."
              icon="tabler-circle-check"
            />
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" lg="6">
        <VCard class="glass-morph">
          <VCardItem>
            <VCardTitle class="text-h6">
              مستحقات ومعلقات
            </VCardTitle>
          </VCardItem>
          <VCardText>
            <div class="d-flex justify-space-between mb-3">
              <span>فواتير مستحقة (غير مدفوعة)</span>
              <strong class="text-warning">{{ formatCurrency(a.outstanding_payments || 0) }}</strong>
            </div>
            <p class="text-caption text-medium-emphasis mb-0">
              آخر تحديث: {{ dashboard.generated_at ? new Date(dashboard.generated_at).toLocaleString('ar-SA') : '—' }}
            </p>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style lang="scss" scoped>
.ai-cfo-dashboard {
  padding: 16px;
  min-height: 100vh;
}
@media (min-width: 600px) { .ai-cfo-dashboard { padding: 24px; } }
@media (min-width: 960px) { .ai-cfo-dashboard { padding: 32px; } }

.ai-cfo-dashboard :deep(.ai-cfo-glass) {
  background: rgba(255, 255, 255, 0.18) !important;
  border: 1px solid rgba(255, 255, 255, 0.25);
  color: #fff !important;
  border-radius: 8px;
  font-weight: 600;
}

.ai-cfo-dashboard :deep(.ai-cfo-glass-tonal) {
  background: rgba(255, 255, 255, 0.95) !important;
  color: rgb(var(--v-theme-primary)) !important;
  font-weight: 600;
  border-radius: 8px;
}

.ai-cfo-dashboard :deep(.ai-cfo-nav-chip) {
  border: 1px solid rgba(255, 255, 255, 0.35);
  color: rgba(255, 255, 255, 0.95) !important;
}

.ai-cfo-dashboard :deep(.ai-cfo-nav-chip-active) {
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.12);
}
.ai-cfo-dashboard .glass-morph {
  background: rgb(var(--v-theme-surface)) !important;
  border: 1px solid rgba(var(--v-border-color), 0.2) !important;
  border-radius: 16px !important;
}
/* موبايل: تمرير أفقي للمخطط والجداول الضيقة دون كسر التخطيط */
.ai-cfo-chart-scroll {
  width: 100%;
  min-width: 0;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}
.ai-cfo-table-scroll {
  width: 100%;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}
.ai-cfo-mini-table {
  min-width: 240px;
}
.ai-cfo-nav-chip--click {
  cursor: pointer;
}

.min-touch-target-ai-alert {
  min-height: 40px;
  min-width: 44px;
}
.ai-cfo-dashboard .finance-kpi-card .kpi-icon-box {
  width: 44px; height: 44px; border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
}
.ai-cfo-dashboard .transparent-table { background: transparent !important; }
.ai-cfo-dashboard .max-w-200 { max-width: min(200px, 100%); width: 100%; }
</style>
