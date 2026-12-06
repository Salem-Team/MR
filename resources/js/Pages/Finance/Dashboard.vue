<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed, defineAsyncComponent, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { ROUTES } from '@/routes/app-paths'

const props = defineProps<{
  stats: {
    total_revenue: number
    total_payments_received?: number
    total_expenses: number
    net_profit: number
    pending_invoices: number
    overdue_invoices: number
    total_bank_balance: number
    pending_payments: number
    pending_expenses: number
  }
  counts: {
    invoices: number
    payments: number
    credit_notes: number
    expenses: number
    bank_accounts: number
  }
  recentInvoices: any[]
  recentPayments: any[]
  recentExpenses: any[]
  bankAccounts: any[]
  monthlyData: any[]
  recentTransactions?: any[]
  expenseBreakdown?: any[]
  recentJournalEntries?: Array<{
    id: number
    entry_number: string
    entry_date: string
    description: string
    status: string
    status_label: string
    total_debit: number
    creator_name?: string
  }>
  trialBalanceSummary?: Array<{
    account_code: string
    account_name: string
    account_type: string
    debit_balance: number
    credit_balance: number
    net_balance: number
  }>
  custodyStats?: Record<string, number>
  recentCustodies?: Array<{
    id: number
    code: string
    amount: number
    remaining_amount: number
    total_expenses: number
    employee_name?: string
    status: string
    status_label: string
    created_at: string
  }>
}>()

const { t } = useI18n()

// Lazy load chart if needed
const FinanceChart = defineAsyncComponent(() => import('@views/dashboards/crm/CrmRevenueGrowth.vue'))

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 0,
  }).format(amount)
}

// Welcome message
const greeting = computed(() => {
  const hour = new Date().getHours()
  if (hour < 12)
    return 'صباح الخير'
  if (hour < 17)
    return 'مساء الخير'
  return 'مساء الخير'
})

const quickActions = [
  { title: 'الذكاء المالي', icon: 'tabler-brain', color: 'primary', href: '/finance/ai-cfo' },
  { title: 'إنشاء فاتورة', icon: 'tabler-file-invoice', color: 'primary', href: '/finance/invoices/create' },
  { title: 'تسجيل دفعة', icon: 'tabler-currency-dollar', color: 'success', href: '/finance/payments/create' },
  { title: 'تسجيل مصروف', icon: 'tabler-receipt', color: 'error', href: '/finance/expenses/create' },
  { title: 'عهدة موظف', icon: 'tabler-wallet', color: 'info', href: '/custodies/create' },
  { title: 'دليل الحسابات', icon: 'tabler-chart-bar', color: 'warning', href: '/finance/chart-of-accounts' },
  { title: 'قيود اليومية', icon: 'tabler-book', color: 'info', href: '/finance/journal-entries' },
]

const kpiStats = computed(() => [
  {
    title: 'إجمالي الإيرادات',
    value: formatCurrency(props.stats?.total_revenue || 0),
    icon: 'tabler-currency-dollar',
    color: 'success',
    badge: 'نشط',
  },
  {
    title: 'إجمالي المصروفات',
    value: formatCurrency(props.stats?.total_expenses || 0),
    icon: 'tabler-receipt',
    color: 'error',
    badge: 'مدفوع',
  },
  {
    title: 'صافي الربح',
    value: formatCurrency(props.stats?.net_profit || 0),
    icon: 'tabler-trending-up',
    color: 'primary',
    badge: 'صافي',
  },
  {
    title: 'الفواتير المعلقة',
    value: props.stats?.pending_invoices || 0,
    icon: 'tabler-file-invoice',
    color: 'warning',
    badge: 'قيد الانتظار',
  },
])

/** Collections & liquidity — distinct from revenue (paid invoices) to avoid double-count confusion */
const liquidityStats = computed(() => [
  {
    title: 'إجمالي التحصيلات',
    subtitle: 'دفعات مكتملة',
    value: formatCurrency(props.stats?.total_payments_received ?? 0),
    icon: 'tabler-cash',
    color: 'info',
  },
  {
    title: 'رصيد البنوك',
    subtitle: 'حسابات نشطة',
    value: formatCurrency(props.stats?.total_bank_balance || 0),
    icon: 'tabler-building-bank',
    color: 'primary',
  },
  {
    title: 'دفعات معلقة',
    subtitle: 'بانتظار التسوية',
    value: formatCurrency(props.stats?.pending_payments || 0),
    icon: 'tabler-clock',
    color: 'warning',
  },
])

const expenseBreakdownDenominator = computed(() => {
  const t = props.stats?.total_expenses ?? 0
  return t > 0 ? t : 1
})

function getTransactionIcon(type: string) {
  if (type.includes('invoice'))
    return 'tabler-file-invoice'
  if (type.includes('payment'))
    return 'tabler-currency-dollar'
  return 'tabler-receipt'
}

function getTransactionColor(type: string) {
  if (type.includes('invoice'))
    return 'warning'
  if (type.includes('payment'))
    return 'success'
  return 'error'
}
</script>

<template>
  <Head :title="t('Finance Dashboard')" />

  <div class="enterprise-finance">
    <AppPageHeader
      variant="gradient"
      class="finance-dashboard-header mb-4 mb-sm-6"
      title="المركز المالي الاستراتيجي"
      :subtitle="`${greeting} — إليك ملخص حي للنقدية والعمليات.`"
      icon="tabler-building-bank"
    >
      <template #title-append>
        <div class="status-badge-inline">
          <span class="pulse-dot-sm" />
          <span class="badge-text-sm">مباشر</span>
        </div>
      </template>
      <template #actions>
        <div class="d-flex gap-2 flex-wrap finance-hero-quick">
          <VBtn
            v-for="action in quickActions"
            :key="action.title"
            variant="flat"
            class="glass-btn-compact finance-hero-glass"
            size="small"
            @click="router.visit(action.href)"
          >
            <VIcon :icon="action.icon" start size="16" />
            {{ action.title }}
          </VBtn>
        </div>
      </template>
    </AppPageHeader>

    <!-- 📊 Key Financial Figures -->
    <VRow class="mb-4 mb-sm-6">
      <VCol v-for="stat in kpiStats" :key="stat.title" cols="12" sm="6" md="3">
        <VCard class="finance-kpi-card glass-morph" elevation="0">
          <VCardText class="pa-4 pa-sm-5">
            <div class="d-flex align-center justify-space-between mb-4">
              <div class="kpi-icon-box" :class="`bg-${stat.color}-transparent`">
                <VIcon :icon="stat.icon" size="24" :color="stat.color" />
              </div>
              <VChip size="x-small" :color="stat.color" variant="tonal" class="font-weight-bold">
                {{ stat.badge }}
              </VChip>
            </div>
            <div class="kpi-content">
              <p class="text-subtitle-2 text-medium-emphasis mb-1 uppercase tracking-wider">
                {{ stat.title }}
              </p>
              <h3 class="text-h4 font-weight-black">
                {{ stat.value }}
              </h3>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- تحصيلات وسيولة (لا تُجمع مع الإيرادات المعروضة أعلاه — الفواتير المدفوعة) -->
    <VRow class="mb-4 mb-sm-6">
      <VCol v-for="liq in liquidityStats" :key="liq.title" cols="12" sm="4">
        <VCard class="finance-liquidity-card glass-morph border-0" elevation="0">
          <VCardText class="pa-4 d-flex align-center gap-3">
            <div class="kpi-icon-box" :class="`bg-${liq.color}-transparent`">
              <VIcon :icon="liq.icon" size="22" :color="liq.color" />
            </div>
            <div class="min-w-0 flex-grow-1">
              <p class="text-caption text-medium-emphasis mb-0">
                {{ liq.subtitle }}
              </p>
              <p class="text-subtitle-2 font-weight-bold mb-1 text-truncate">
                {{ liq.title }}
              </p>
              <p class="text-h6 font-weight-black mb-0">
                {{ liq.value }}
              </p>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- 💹 Data Visualization & Breakdown -->
    <VRow class="match-height mb-8">
      <!-- Recent Transactions -->
      <VCol cols="12" lg="8">
        <VCard class="glass-morph h-100 border-0 overflow-hidden">
          <VCardItem class="pb-2">
            <VCardTitle class="text-h6 font-weight-bold">
              المعاملات الأخيرة
            </VCardTitle>
            <template #append>
              <VBtn variant="tonal" size="x-small" color="primary" @click="router.visit('/finance/reports/general-ledger')">
                عرض الكل
              </VBtn>
            </template>
          </VCardItem>
          <VDivider class="opacity-10" />
          <VCardText class="pa-0">
            <VTable class="transparent-table">
              <thead>
                <tr>
                  <th class="text-start">
                    المرجع
                  </th>
                  <th class="text-start">
                    التفاصيل
                  </th>
                  <th class="text-start">
                    القيمة
                  </th>
                  <th class="text-center">
                    الحالة
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(tr, i) in props.recentTransactions" :key="i">
                  <td>
                    <div class="d-flex align-center gap-3">
                      <VAvatar size="32" :color="getTransactionColor(tr.invoice_number ? 'invoice' : tr.payment_number ? 'payment' : 'expense')" variant="tonal">
                        <VIcon :icon="getTransactionIcon(tr.invoice_number ? 'invoice' : tr.payment_number ? 'payment' : 'expense')" size="16" />
                      </VAvatar>
                      <span class="font-weight-medium text-body-2">
                        {{ tr.invoice_number || tr.payment_number || tr.expense_number || `TR-${i}` }}
                      </span>
                    </div>
                  </td>
                  <td>
                    <p class="text-caption mb-0 text-truncate max-w-200">
                      {{ tr.client_name || tr.category || tr.description || 'بدون تفاصيل' }}
                    </p>
                  </td>
                  <td>
                    <span class="font-weight-bold">
                      {{ formatCurrency(tr.total || tr.amount || 0) }}
                    </span>
                  </td>
                  <td class="text-center">
                    <VChip size="x-small" :color="getTransactionColor(tr.invoice_number ? 'invoice' : tr.payment_number ? 'payment' : 'expense')" variant="tonal">
                      {{ tr.status_label || tr.status || 'مكتمل' }}
                    </VChip>
                  </td>
                </tr>
                <tr v-if="!props.recentTransactions?.length">
                  <td colspan="4" class="pa-0">
                    <DsEmptyState
                      compact
                      title="لا توجد معاملات حديثة"
                      description="ستظهر هنا آخر الفواتير والمدفوعات والمصروفات عند تسجيلها."
                      icon="tabler-arrows-exchange"
                    />
                  </td>
                </tr>
              </tbody>
            </VTable>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Expense Breakdown -->
      <VCol cols="12" lg="4">
        <VCard class="glass-morph h-100 border-0">
          <VCardItem>
            <VCardTitle class="text-h6 font-weight-bold">
              توزيع المصروفات
            </VCardTitle>
          </VCardItem>
          <VCardText>
            <div v-if="props.expenseBreakdown?.length" class="expense-list">
              <div v-for="(item, i) in props.expenseBreakdown" :key="i" class="expense-item mb-4">
                <div class="d-flex justify-space-between align-center mb-1">
                  <span class="text-body-2 font-weight-medium">{{ item.category }}</span>
                  <span class="text-caption font-weight-bold">{{ formatCurrency(item.amount) }}</span>
                </div>
                <VProgressLinear
                  :model-value="(item.amount / expenseBreakdownDenominator) * 100"
                  height="6"
                  rounded
                  color="error"
                  background-opacity="0.1"
                />
              </div>
            </div>
            <DsEmptyState
              v-else
              compact
              title="لا يوجد توزيع مصروفات"
              description="عند تسجيل مصروفات مصنّفة سيظهر التوزيع حسب الفئات هنا."
              icon="tabler-chart-pie"
            />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Accounting: Recent Journal Entries & Trial Balance Summary -->
    <VRow v-if="(props.recentJournalEntries?.length || props.trialBalanceSummary?.length)" class="mb-6">
      <VCol cols="12" lg="7">
        <VCard class="glass-morph border-0 overflow-hidden">
          <VCardItem class="pb-2">
            <VCardTitle class="text-h6 font-weight-bold">
              أحدث القيود المحاسبية
            </VCardTitle>
            <template #append>
              <VBtn variant="tonal" size="x-small" color="primary" @click="router.visit('/finance/journal-entries')">
                عرض الكل
              </VBtn>
            </template>
          </VCardItem>
          <VDivider class="opacity-10" />
          <VCardText class="pa-0">
            <VTable class="transparent-table">
              <thead>
                <tr>
                  <th class="text-start">
                    رقم القيد
                  </th>
                  <th class="text-start">
                    التاريخ
                  </th>
                  <th class="text-start">
                    البيان
                  </th>
                  <th class="text-end">
                    المبلغ
                  </th>
                  <th class="text-center">
                    الحالة
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="je in props.recentJournalEntries" :key="je.id">
                  <td>
                    <span
                      role="button"
                      tabindex="0"
                      class="text-primary text-decoration-none font-weight-medium cursor-pointer"
                      @click="router.visit(`/finance/journal-entries/${je.id}`)"
                      @keydown.enter="router.visit(`/finance/journal-entries/${je.id}`)"
                    >
                      {{ je.entry_number }}
                    </span>
                  </td>
                  <td class="text-body-2">
                    {{ je.entry_date }}
                  </td>
                  <td class="text-body-2 text-truncate max-w-200">
                    {{ je.description }}
                  </td>
                  <td class="text-end font-weight-medium">
                    {{ formatCurrency(je.total_debit) }}
                  </td>
                  <td class="text-center">
                    <VChip size="x-small" :color="je.status === 'posted' ? 'success' : 'warning'" variant="tonal">
                      {{ je.status_label }}
                    </VChip>
                  </td>
                </tr>
                <tr v-if="!props.recentJournalEntries?.length">
                  <td colspan="5" class="pa-0">
                    <DsEmptyState
                      compact
                      title="لا توجد قيود حديثة"
                      description="أحدث القيود اليومية المسجّلة تظهر هنا للمراجعة السريعة."
                      icon="tabler-book"
                    />
                  </td>
                </tr>
              </tbody>
            </VTable>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" lg="5">
        <VCard class="glass-morph border-0">
          <VCardItem>
            <VCardTitle class="text-h6 font-weight-bold">
              ملخص ميزان المراجعة
            </VCardTitle>
            <template #append>
              <VBtn variant="tonal" size="x-small" color="primary" @click="router.visit('/finance/reports/trial-balance')">
                التقرير
              </VBtn>
            </template>
          </VCardItem>
          <VCardText>
            <div v-if="props.trialBalanceSummary?.length" class="balance-list">
              <div v-for="(acc, i) in props.trialBalanceSummary" :key="i" class="balance-summary-row d-flex justify-space-between align-center py-2">
                <span class="text-body-2">{{ acc.account_code }} - {{ acc.account_name }}</span>
                <span class="font-weight-bold" :class="(acc.net_balance || 0) >= 0 ? 'text-success' : 'text-error'">
                  {{ formatCurrency(acc.net_balance || 0) }}
                </span>
              </div>
            </div>
            <DsEmptyState
              v-else
              compact
              title="لا يوجد ملخص أرصدة"
              description="يُعرض هنا ملخص ميزان المراجعة عند توفر بيانات للفترة الحالية."
              icon="tabler-scale"
            />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Employee Custody (عهد الموظفين) - visible when user can view custodies -->
    <VRow v-if="props.custodyStats && Object.keys(props.custodyStats).length" class="mb-6">
      <VCol cols="12">
        <VCard class="glass-morph border-0 overflow-hidden">
          <VCardItem class="pb-2">
            <VCardTitle class="text-h6 font-weight-bold">
              العهد (عهدة الموظفين)
            </VCardTitle>
            <template #append>
              <VBtn variant="tonal" size="x-small" color="primary" @click="router.visit(ROUTES.CUSTODIES_INDEX)">
                عرض الكل
              </VBtn>
            </template>
          </VCardItem>
          <VDivider class="opacity-10" />
          <VCardText>
            <div class="d-flex flex-wrap gap-2 mb-4">
              <VChip size="small" color="primary" variant="tonal">
                الإجمالي: {{ props.custodyStats.total ?? 0 }}
              </VChip>
              <VChip size="small" color="warning" variant="tonal">
                انتظار محاسب: {{ props.custodyStats.pending_accountant ?? 0 }}
              </VChip>
              <VChip size="small" color="warning" variant="tonal">
                انتظار أدمن: {{ props.custodyStats.pending_admin ?? 0 }}
              </VChip>
              <VChip size="small" color="success" variant="tonal">
                معتمدة: {{ props.custodyStats.approved ?? 0 }}
              </VChip>
              <VChip size="small" color="info" variant="tonal">
                مغلقة: {{ props.custodyStats.closed ?? 0 }}
              </VChip>
              <VChip size="small" variant="tonal">
                مسواة: {{ props.custodyStats.settled ?? 0 }}
              </VChip>
            </div>
            <VTable class="transparent-table">
              <thead>
                <tr>
                  <th class="text-start">
                    الكود
                  </th>
                  <th class="text-start">
                    الموظف
                  </th>
                  <th class="text-end">
                    المبلغ
                  </th>
                  <th class="text-end">
                    المصروف
                  </th>
                  <th class="text-end">
                    المتبقي
                  </th>
                  <th class="text-center">
                    الحالة
                  </th>
                  <th class="text-start">
                    التاريخ
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="c in props.recentCustodies" :key="c.id">
                  <td>
                    <span
                      role="button"
                      tabindex="0"
                      class="text-primary text-decoration-none font-weight-medium cursor-pointer"
                      @click="router.visit(`/custodies/${c.id}`)"
                      @keydown.enter="router.visit(`/custodies/${c.id}`)"
                    >{{ c.code }}</span>
                  </td>
                  <td class="text-body-2">
                    {{ c.employee_name || '—' }}
                  </td>
                  <td class="text-end font-weight-medium">
                    {{ formatCurrency(c.amount) }}
                  </td>
                  <td class="text-end">
                    {{ formatCurrency(c.total_expenses) }}
                  </td>
                  <td class="text-end" :class="(c.remaining_amount || 0) >= 0 ? 'text-success' : 'text-error'">
                    {{ formatCurrency(c.remaining_amount ?? 0) }}
                  </td>
                  <td class="text-center">
                    <VChip size="x-small" :color="c.status === 'approved' ? 'success' : c.status === 'closed' || c.status === 'settled' ? 'info' : 'warning'" variant="tonal">
                      {{ c.status_label }}
                    </VChip>
                  </td>
                  <td class="text-body-2">
                    {{ c.created_at }}
                  </td>
                </tr>
                <tr v-if="!props.recentCustodies?.length">
                  <td colspan="7" class="pa-0">
                    <DsEmptyState
                      compact
                      title="لا يوجد عهد حديث"
                      description="آخر عهد الموظفين المسجّلة تظهر هنا عند توفرها."
                      icon="tabler-wallet"
                    />
                  </td>
                </tr>
              </tbody>
            </VTable>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style lang="scss" scoped>
.balance-summary-row {
  border-bottom: 1px solid rgba(var(--v-border-color), 0.25);
  &:last-child {
    border-bottom: none;
  }
}

.enterprise-finance {
  padding: 16px;
  background-color: transparent;
  min-height: 100vh;
  font-family: 'IBM Plex Sans Arabic', sans-serif;
}

@media (min-width: 600px) {
  .enterprise-finance {
    padding: 24px;
  }
}

@media (min-width: 960px) {
  .enterprise-finance {
    padding: 32px;
  }
}

.enterprise-finance :deep(.app-page-header--gradient .status-badge-inline) {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  background: rgba(255, 255, 255, 0.2);
  border-radius: 20px;
  border: 1px solid rgba(255, 255, 255, 0.35);
}

.enterprise-finance :deep(.app-page-header--gradient .pulse-dot-sm) {
  width: 6px;
  height: 6px;
  background: #fff;
  border-radius: 50%;
  animation: pulse 2s infinite;
}

.enterprise-finance :deep(.app-page-header--gradient .badge-text-sm) {
  font-size: 0.6rem;
  font-weight: 700;
  letter-spacing: 1px;
  color: #fff;
}

.enterprise-finance :deep(.finance-hero-glass) {
  background: rgba(255, 255, 255, 0.18) !important;
  border: 1px solid rgba(255, 255, 255, 0.25);
  color: #fff !important;
  font-weight: 600;
  font-size: 0.8125rem;
  border-radius: 8px;
  backdrop-filter: blur(10px);
  transition: all 0.2s ease;
  padding: 8px 14px;
  min-height: 40px;
}

.enterprise-finance :deep(.finance-hero-glass:hover) {
  background: rgba(255, 255, 255, 0.28) !important;
  border-color: rgba(255, 255, 255, 0.4);
  transform: translateY(-2px);
}

@media (max-width: 599px) {
  .enterprise-finance :deep(.finance-hero-quick) {
    width: 100%;
  }
}

/* Cards: use theme surface so light/dark work */
.enterprise-finance .glass-morph {
  background: rgb(var(--v-theme-surface)) !important;
  backdrop-filter: blur(16px) saturate(140%);
  border: 1px solid rgba(var(--v-border-color), 0.2) !important;
  border-radius: 16px !important;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

@media (min-width: 600px) {
  .enterprise-finance .glass-morph {
    border-radius: 20px !important;
  }
}

.enterprise-finance .glass-morph:hover {
  border-color: rgba(var(--v-theme-primary), 0.35) !important;
  transform: translateY(-2px);
  box-shadow: 0 12px 28px rgba(var(--v-theme-on-surface), 0.08) !important;
}

.enterprise-finance .finance-kpi-card .kpi-content p,
.enterprise-finance .finance-kpi-card .kpi-content h3 {
  color: rgb(var(--v-theme-on-surface));
}

.enterprise-finance .finance-kpi-card .kpi-icon-box {
  width: 44px;
  height: 44px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 2px 8px rgba(var(--v-theme-on-surface), 0.06);
}

@media (min-width: 600px) {
  .enterprise-finance .finance-kpi-card .kpi-icon-box {
    width: 48px;
    height: 48px;
  }
}

.enterprise-finance .finance-kpi-card .kpi-icon-box.bg-primary-transparent {
  color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.1);
}

.enterprise-finance .finance-kpi-card .kpi-icon-box.bg-success-transparent {
  color: rgb(var(--v-theme-success));
  background: rgba(var(--v-theme-success), 0.1);
}

.enterprise-finance .finance-kpi-card .kpi-icon-box.bg-error-transparent {
  color: rgb(var(--v-theme-error));
  background: rgba(var(--v-theme-error), 0.1);
}

.enterprise-finance .finance-kpi-card .kpi-icon-box.bg-warning-transparent {
  color: rgb(var(--v-theme-warning));
  background: rgba(var(--v-theme-warning), 0.1);
}

.enterprise-finance .finance-liquidity-card .kpi-icon-box.bg-info-transparent {
  color: rgb(var(--v-theme-info));
  background: rgba(var(--v-theme-info), 0.1);
}

.enterprise-finance .finance-liquidity-card .text-h6,
.enterprise-finance .finance-liquidity-card .text-subtitle-2 {
  color: rgb(var(--v-theme-on-surface));
}

/* Tables: theme-aware + horizontal scroll on small screens */
.enterprise-finance .glass-morph .v-card-text {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.enterprise-finance .transparent-table {
  background: transparent !important;
  min-width: 520px;
}

.enterprise-finance .transparent-table :deep(thead) tr th {
  background: rgba(var(--v-theme-on-surface), 0.04) !important;
  color: rgba(var(--v-theme-on-surface), 0.7) !important;
  font-weight: 600 !important;
  border-bottom: 1px solid rgba(var(--v-border-color), 0.3) !important;
  padding: 10px 12px !important;
}

@media (min-width: 600px) {
  .enterprise-finance .transparent-table :deep(thead) tr th {
    padding: 12px 16px !important;
  }
}

.enterprise-finance .transparent-table :deep(tbody) tr {
  transition: background 0.15s ease;
}

.enterprise-finance .transparent-table :deep(tbody) tr:hover {
  background: rgba(var(--v-theme-on-surface), 0.04) !important;
}

.enterprise-finance .transparent-table :deep(tbody) td {
  border-bottom: 1px solid rgba(var(--v-border-color), 0.12) !important;
  padding: 10px 12px !important;
  min-height: 44px;
  vertical-align: middle;
  color: rgb(var(--v-theme-on-surface));
}

@media (min-width: 600px) {
  .enterprise-finance .transparent-table :deep(tbody) td {
    padding: 12px 16px !important;
  }
}

.enterprise-finance .max-w-200 {
  max-width: min(200px, 100%);
  width: 100%;
}

.enterprise-finance .match-height > .v-col > .v-card {
  height: 100%;
}

/* Expense list / balance list text */
.enterprise-finance .expense-list .text-body-2,
.enterprise-finance .expense-list .text-caption,
.enterprise-finance .balance-list .text-body-2 {
  color: rgb(var(--v-theme-on-surface));
}

@keyframes pulse {
  0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(255, 255, 255, 0.5); }
  70% { transform: scale(1); box-shadow: 0 0 0 10px rgba(255, 255, 255, 0); }
  100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(255, 255, 255, 0); }
}
</style>
