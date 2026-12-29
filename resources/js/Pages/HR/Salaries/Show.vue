<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { usePayBank } from '@/composables/usePayBank'
import { paymentMethodLabel } from '@/constants/paymentMethods'
import { useCan } from '@/composables/useCan'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  salary: {
    id: number
    user: { id: number; name: string; employee_code: string | null; avatar_url?: string; department?: { name: string } }
    year: number
    month: number
    base_salary: number
    bonuses: number
    deductions: number
    overtime: number
    net_salary: number
    total: number
    status: string
    status_label: string
    payment_date: string | null
    notes: string | null
    payment_method?: string | null
    bank_account_id?: number | null
    breakdown: Array<{ key: string; value: number; type: 'income' | 'deduction' }> | null
    processor: { id: number; name: string } | null
    created_at: string
    updated_at: string
  }
  breakdown_details: any
  pay_basis: string | null
  changes: Array<{ id: number; by: string | null; at: string; reason: string | null; from: number | null; to: number | null }>
  cost_split: { posted: boolean; basis: string | null; rows: Array<{ name: string | null; amount: number }> }
}>()

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 0,
  }).format(amount)
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending: 'warning',
    approved: 'info',
    paid: 'success',
    cancelled: 'error',
  }
  return colors[status] || 'secondary'
}

function getMonthName(month: number) {
  const months = ['', 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر']
  return months[month] || month
}

const { can } = useCan()
const { showConfirm } = useDialog()
const cancelDialog = ref(false)
const cancelReason = ref('')

// راتب بلا طريقة دفع محفوظة: تُختار لحظة الصرف
const payMethod = ref<string | null>('cash')
const { banks, needsBank, bankAccountId, payload } = usePayBank(() => props.salary.payment_method || payMethod.value, () => props.salary.bank_account_id)
const payDialog = ref(false)

function pay() {
  if (props.salary.payment_method && !needsBank.value)
    return act('mark-as-paid', 'صرف هذا الراتب وإنشاء قيده المحاسبي؟')
  payDialog.value = true
}

function payFromBank() {
  router.post(`/hr/salaries/${props.salary.id}/mark-as-paid`, { ...payload(), payment_method: props.salary.payment_method || payMethod.value }, {
    preserveScroll: true,
    onFinish: () => { payDialog.value = false },
  })
}

async function act(action: 'approve' | 'mark-as-paid', message: string) {
  if (await showConfirm(message))
    router.post(`/hr/salaries/${props.salary.id}/${action}`, {}, { preserveScroll: true })
}

function cancelSalary() {
  router.post(`/hr/salaries/${props.salary.id}/cancel`, { reason: cancelReason.value }, {
    preserveScroll: true,
    onSuccess: () => { cancelDialog.value = false },
  })
}

// Compute total additions for stats
const totalAdditions = props.salary.bonuses + props.salary.overtime + (props.salary.breakdown?.filter(i => i.type === 'income').reduce((sum, i) => sum + i.value, 0) || 0)
// salary.deductions إجمالي يشمل بنود الخصم فلا يُجمعان
const totalDeductionsTotal = props.breakdown_details?._totals?.total_deductions ?? props.salary.deductions
</script>

<template>
  <Head :title="`راتب ${salary.user.name}`" />

  <div class="enterprise-dashboard" dir="rtl">
    <!-- Hero Section -->
    <div class="dashboard-hero mb-6">
      <div class="hero-mesh" />
      <div class="hero-content">
        <div class="d-flex flex-column flex-md-row justify-space-between align-md-center gap-4">
          <div class="greeting-zone">
            <div class="d-flex align-center gap-3 mb-2">
              <VAvatar size="48" class="glass-avatar">
                <VImg v-if="salary.user.avatar_url" :src="salary.user.avatar_url" />
                <span v-else class="text-h6 font-weight-bold">{{ salary.user.name.charAt(0) }}</span>
              </VAvatar>
              <div>
                <h1 class="text-h4 font-weight-bold mb-0">
                  راتب {{ salary.user.name }}
                </h1>
                <div class="d-flex align-center gap-2 mt-1">
                  <span class="text-body-2 opacity-80">
                    {{ getMonthName(salary.month) }} {{ salary.year }}
                  </span>
                  <span v-if="salary.user.employee_code" class="text-caption opacity-60 font-family-monospace">
                    | {{ salary.user.employee_code }}
                  </span>
                </div>
              </div>
            </div>
          </div>

          <div class="quick-access">
            <div class="d-flex flex-wrap gap-2 align-center">
              <div class="status-badge-inline me-3">
                <span class="pulse-dot-sm" :class="`bg-${getStatusColor(salary.status)}`" />
                <span class="badge-text-sm" :class="`text-${getStatusColor(salary.status)}`">{{ salary.status_label }}</span>
              </div>

              <VBtn
                v-if="salary.status === 'pending' && can('hr.salaries.approve')"
                color="info"
                variant="flat"
                @click="act('approve', 'اعتماد هذا الراتب؟')"
              >
                <VIcon icon="tabler-check" start size="16" />
                اعتماد
              </VBtn>

              <VBtn
                v-if="salary.status === 'approved' && can('hr.salaries.approve')"
                color="success"
                variant="flat"
                @click="pay"
              >
                <VIcon icon="tabler-cash" start size="16" />
                صرف
              </VBtn>

              <VBtn
                v-if="['pending', 'approved'].includes(salary.status) && can('hr.salaries.delete')"
                color="error"
                variant="flat"
                @click="cancelDialog = true"
              >
                <VIcon icon="tabler-x" start size="16" />
                إلغاء الراتب
              </VBtn>

              <VBtn
                v-if="salary.status === 'pending'"
                color="primary"
                variant="flat"
                class="enterprise-btn-primary"
                @click="router.visit(`/hr/salaries/${salary.id}/edit`)"
              >
                <VIcon icon="tabler-edit" start size="16" />
                تعديل
              </VBtn>

              <VBtn
                variant="flat"
                class="glass-btn-compact"
                @click="router.visit('/hr/salaries')"
              >
                <VIcon icon="tabler-arrow-back-up" start size="16" />
                رجوع
              </VBtn>
            </div>
          </div>
        </div>
      </div>
    </div>

    <VDialog v-model="payDialog" max-width="440">
      <VCard title="صرف الراتب">
        <VCardText>
          <p class="mb-4">
            صرف هذا الراتب وإنشاء قيده المحاسبي.
          </p>
          <PaymentMethodSelect v-if="!salary.payment_method" v-model="payMethod" basic class="mb-4" label="طريقة الدفع *" />
          <AppSelect v-if="needsBank" v-model="bankAccountId" :items="banks" label="الحساب البنكي *" />
        </VCardText>
        <VCardActions class="justify-end">
          <VBtn variant="text" @click="payDialog = false">
            تراجع
          </VBtn>
          <VBtn color="success" :disabled="needsBank ? !bankAccountId : !(salary.payment_method || payMethod)" @click="payFromBank">
            صرف
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="cancelDialog" max-width="440">
      <VCard title="إلغاء الراتب">
        <VCardText>
          <VTextarea v-model="cancelReason" label="سبب الإلغاء *" rows="3" maxlength="500" />
        </VCardText>
        <VCardActions class="justify-end">
          <VBtn variant="text" @click="cancelDialog = false">
            تراجع
          </VBtn>
          <VBtn color="error" :disabled="!cancelReason.trim()" @click="cancelSalary">
            تأكيد الإلغاء
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Stats Row -->
    <VRow class="mb-6">
      <VCol cols="12" sm="6" lg="3">
        <VCard class="kpi-card glass-morph h-100" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex justify-space-between align-start mb-4">
              <div class="kpi-icon-box bg-primary-transparent">
                <VIcon icon="tabler-wallet" size="24" color="primary" />
              </div>
              <span class="text-caption text-medium-emphasis">الصافي</span>
            </div>
            <h3 class="text-h4 font-weight-black mb-1 overflow-hidden text-truncate">
              {{ formatCurrency(salary.net_salary) }}
            </h3>
            <p class="text-caption text-medium-emphasis mb-0">
              المبلغ المستحق الدفع
            </p>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" lg="3">
        <VCard class="kpi-card glass-morph h-100" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex justify-space-between align-start mb-4">
              <div class="kpi-icon-box bg-info-transparent">
                <VIcon icon="tabler-cash" size="24" color="info" />
              </div>
              <span class="text-caption text-medium-emphasis">الأساسي</span>
            </div>
            <h3 class="text-h4 font-weight-black mb-1 overflow-hidden text-truncate">
              {{ formatCurrency(salary.base_salary) }}
            </h3>
            <p class="text-caption text-medium-emphasis mb-0">
              {{ pay_basis ?? 'الراتب الأساسي' }}
            </p>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" lg="3">
        <VCard class="kpi-card glass-morph h-100" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex justify-space-between align-start mb-4">
              <div class="kpi-icon-box bg-success-transparent">
                <VIcon icon="tabler-plus" size="24" color="success" />
              </div>
              <span class="text-caption text-medium-emphasis">الإضافات</span>
            </div>
            <h3 class="text-h4 font-weight-black mb-1 overflow-hidden text-truncate text-success">
              +{{ formatCurrency(totalAdditions) }}
            </h3>
            <p class="text-caption text-medium-emphasis mb-0">
              مكافآت + إضافي
            </p>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" lg="3">
        <VCard class="kpi-card glass-morph h-100" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex justify-space-between align-start mb-4">
              <div class="kpi-icon-box bg-error-transparent">
                <VIcon icon="tabler-minus" size="24" color="error" />
              </div>
              <span class="text-caption text-medium-emphasis">الخصومات</span>
            </div>
            <h3 class="text-h4 font-weight-black mb-1 overflow-hidden text-truncate text-error">
              -{{ formatCurrency(totalDeductionsTotal) }}
            </h3>
            <p class="text-caption text-medium-emphasis mb-0">
              إجمالي الاستقطاعات
            </p>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VRow>
      <!-- Breakdown Details -->
      <VCol cols="12" lg="8">
        <VCard class="glass-morph h-100" elevation="0">
          <VCardItem class="pb-2">
            <VCardTitle class="text-h6 font-weight-bold d-flex align-center gap-2">
              <VIcon icon="tabler-report-money" size="20" color="primary" />
              تفاصيل الراتب
            </VCardTitle>
          </VCardItem>
          <VDivider class="mx-4 my-2 opacity-20" />
          <VCardText>
            <VList class="bg-transparent pa-0">
              <!-- تفاصيل المرتب من breakdown_details (مرتب أساسي، مكافآت، بدل نقل، خصم تأخير، خصم سلف، خصم إجازة، خصم سوء سلوك، إلخ) -->
              <template v-for="(item, key) in breakdown_details" :key="key">
                <VListItem v-if="key !== '_totals' && item && typeof item === 'object' && item.label != null && item.value != null && item.value !== 0" class="py-3 px-2 border-bottom-dashed">
                  <template #prepend>
                    <VIcon :icon="item.type === 'income' ? 'tabler-plus' : 'tabler-minus'" size="20" :color="item.type === 'income' ? 'success' : 'error'" class="me-3" />
                  </template>
                  <VListItemTitle class="font-weight-medium">
                    {{ item.label }}
                  </VListItemTitle>
                  <template #append>
                    <span class="text-body-1 font-weight-bold" :class="[item.type === 'income' ? 'text-success' : 'text-error']">
                      {{ item.type === 'income' ? '+' : '-' }}{{ formatCurrency(Number(item.value)) }}
                    </span>
                  </template>
                </VListItem>
              </template>

              <!-- المرتب النهائي -->
              <VListItem class="py-4 px-2 mt-2 bg-primary-transparent rounded-lg">
                <template #prepend>
                  <VIcon icon="tabler-calculator" size="24" color="primary" class="me-3" />
                </template>
                <VListItemTitle class="text-h6 font-weight-bold text-primary">
                  المرتب النهائي
                </VListItemTitle>
                <template #append>
                  <span class="text-h5 font-weight-black text-primary">{{ formatCurrency(breakdown_details?._totals?.net_salary ?? salary.net_salary) }}</span>
                </template>
              </VListItem>
            </VList>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Sidebar Info -->
      <VCol cols="12" lg="4">
        <div class="d-flex flex-column gap-4 h-100">
          <!-- Payment Info Card -->
          <VCard class="glass-morph" elevation="0">
            <VCardItem class="pb-2">
              <VCardTitle class="text-h6 font-weight-bold d-flex align-center gap-2">
                <VIcon icon="tabler-info-circle" size="20" color="warning" />
                معلومات الدفع
              </VCardTitle>
            </VCardItem>
            <VDivider class="mx-4 my-2 opacity-20" />
            <VCardText>
              <VList class="bg-transparent pa-0">
                <VListItem class="px-0 py-2">
                  <VListItemSubtitle class="mb-1 text-caption">
                    تاريخ الدفع
                  </VListItemSubtitle>
                  <div class="d-flex align-center gap-2">
                    <VIcon icon="tabler-calendar-event" size="18" color="medium-emphasis" />
                    <span class="text-body-2 font-weight-medium">{{ salary.payment_date || 'غير محدد' }}</span>
                  </div>
                </VListItem>

                <VListItem class="px-0 py-2">
                  <VListItemSubtitle class="mb-1 text-caption">
                    المعالج
                  </VListItemSubtitle>
                  <div class="d-flex align-center gap-2">
                    <VIcon icon="tabler-user-check" size="18" color="medium-emphasis" />
                    <span class="text-body-2 font-weight-medium">{{ salary.processor?.name || '-' }}</span>
                  </div>
                </VListItem>

                <VListItem class="px-0 py-2">
                  <VListItemSubtitle class="mb-1 text-caption">
                    تاريخ الإنشاء
                  </VListItemSubtitle>
                  <div class="d-flex align-center gap-2">
                    <VIcon icon="tabler-clock" size="18" color="medium-emphasis" />
                    <span class="text-body-2 font-weight-medium">{{ salary.created_at }}</span>
                  </div>
                </VListItem>
              </VList>
            </VCardText>
          </VCard>

          <VCard class="glass-morph" elevation="0">
            <VCardText>
              <span class="text-caption text-medium-emphasis d-block mb-1">طريقة الدفع</span>
              <p class="text-body-1 mb-0">{{ paymentMethodLabel(salary.payment_method) }}</p>
            </VCardText>
          </VCard>

          <VCard class="glass-morph" elevation="0">
            <VCardText>
              <span class="text-caption text-medium-emphasis d-block mb-2">
                مراكز التكلفة {{ cost_split.posted ? '(حسب القيد)' : cost_split.basis === 'days' ? '(متوقع باليومية)' : '(متوقع حسب الساعات المعتمدة)' }}
              </span>
              <div v-for="(row, i) in cost_split.rows" :key="i" class="d-flex justify-space-between gap-2 mb-1">
                <span :class="{ 'text-error': !row.name }">{{ row.name ?? 'بدون مركز تكلفة' }}</span>
                <strong>{{ formatCurrency(row.amount) }}</strong>
              </div>
            </VCardText>
          </VCard>

          <VCard v-if="changes.length" class="glass-morph" elevation="0">
            <VCardText>
              <span class="text-caption text-medium-emphasis d-block mb-2">سجل تعديلات الراتب</span>
              <div v-for="log in changes" :key="log.id" class="mb-3">
                <div>الصافي من {{ formatCurrency(log.from ?? 0) }} إلى <strong>{{ formatCurrency(log.to ?? 0) }}</strong></div>
                <div class="text-caption text-medium-emphasis">{{ log.by ?? 'النظام' }} · <bdi>{{ log.at }}</bdi></div>
                <div v-if="log.reason" class="text-caption">{{ log.reason }}</div>
              </div>
            </VCardText>
          </VCard>

          <!-- Notes Card -->
          <VCard v-if="salary.notes" class="glass-morph flex-grow-1" elevation="0">
            <VCardItem class="pb-2">
              <VCardTitle class="text-h6 font-weight-bold d-flex align-center gap-2">
                <VIcon icon="tabler-notes" size="20" />
                ملاحظات
              </VCardTitle>
            </VCardItem>
            <VDivider class="mx-4 my-2 opacity-20" />
            <VCardText>
              <div class="pa-3 bg-background-transparent rounded border-dashed">
                <p class="text-body-2 mb-0 lh-16">
                  {{ salary.notes }}
                </p>
              </div>
            </VCardText>
          </VCard>
        </div>
      </VCol>
    </VRow>
  </div>
</template>

<style lang="scss" scoped>
.enterprise-dashboard {
  padding: 24px;
  background-color: transparent;
  min-height: 100vh;

  // Hero Section
  .dashboard-hero {
    position: relative;
    padding: 32px 40px;
    border-radius: 20px;
    background: var(--ds-background);
    border: 1px solid rgba(255, 255, 255, 0.05);
    overflow: hidden;
    box-shadow: 0 10px 30px -10px rgba(0, 0, 0, 0.3);

    .hero-mesh {
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background:
        radial-gradient(circle at 10% 20%, rgba(var(--brand-primary-rgb), 0.15) 0%, transparent 40%),
        radial-gradient(circle at 90% 80%, rgba(16, 185, 129, 0.1) 0%, transparent 40%);
      opacity: 0.8;
      pointer-events: none;
    }

    .hero-content {
      position: relative;
      z-index: 2;
    }

    .status-badge-inline {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 4px 10px;
      background: rgba(255, 255, 255, 0.05);
      border-radius: 20px;
      border: 1px solid rgba(255, 255, 255, 0.1);

      .pulse-dot-sm {
        width: 6px;
        height: 6px;
        border-radius: 50%;

        &.bg-success { background: #10B981; box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); animation: pulse-success 2s infinite; }
        &.bg-warning { background: #F59E0B; box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.7); animation: pulse-warning 2s infinite; }
        &.bg-error { background: #EF4444; }
      }

      .badge-text-sm {
        font-size: 0.75rem;
        font-weight: 700;

        &.text-success { color: #10B981; }
        &.text-warning { color: #F59E0B; }
        &.text-error { color: #EF4444; }
      }
    }

    .glass-avatar {
      border: 2px solid rgba(var(--v-theme-on-surface), 0.2);
      background: rgba(var(--v-theme-on-surface), 0.08);
    }

    .glass-btn-compact {
      background: rgba(255, 255, 255, 0.1);
      color: #fff;
      border: 1px solid rgba(255, 255, 255, 0.2);
      backdrop-filter: blur(4px);
      transition: all 0.2s ease;

      &:hover {
        background: rgba(255, 255, 255, 0.2);
        transform: translateY(-1px);
      }
    }

    .enterprise-btn-primary {
       box-shadow: 0 4px 12px rgba(var(--brand-primary-rgb), 0.4);
       font-weight: 700;
    }
  }

  // Cards & Glassmorphism
  .glass-morph {
    background: rgb(var(--v-theme-surface)) !important;
    backdrop-filter: blur(12px);
    border: 1px solid rgba(var(--v-theme-on-surface), 0.08) !important;
    border-radius: 16px !important;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
  }

  .kpi-card {
    &:hover {
      transform: translateY(-4px);
      box-shadow: 0 12px 24px -10px rgba(0, 0, 0, 0.3);
      background: rgb(var(--v-theme-surface)) !important;
    }

    .kpi-icon-box {
      width: 48px;
      height: 48px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;

      &.bg-primary-transparent { background: rgba(var(--brand-primary-rgb), 0.1); }
      &.bg-success-transparent { background: rgba(16, 185, 129, 0.1); }
      &.bg-info-transparent { background: rgba(59, 130, 246, 0.1); }
      &.bg-warning-transparent { background: rgba(245, 158, 11, 0.1); }
      &.bg-error-transparent { background: rgba(239, 68, 68, 0.1); }
    }
  }

  .bg-primary-transparent {
    background: rgba(var(--brand-primary-rgb), 0.1);
  }

  .bg-background-transparent {
    background: rgba(255, 255, 255, 0.03);
  }

  .border-bottom-dashed {
    border-bottom: 1px dashed rgba(var(--v-theme-on-surface), 0.15);

    &:last-child {
      border-bottom: none;
    }
  }

  @keyframes pulse {
    0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
    70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); }
    100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
  }

  @keyframes pulse-success {
    0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
    70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); }
    100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
  }

  @keyframes pulse-warning {
    0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.7); }
    70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(245, 158, 11, 0); }
    100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(245, 158, 11, 0); }
  }
}
</style>
