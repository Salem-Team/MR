<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { formatDate } from '@/utils/date'
import { authUserIsSuperAdmin, usePermissionStore } from '@/stores/permissionStore'

interface Payment {
  id: number
  payment_number: string
  amount: number
  payment_date: string
  payment_method: string
  method_label: string
  reference_number: string | null
  notes: string | null
  created_by_name: string
}

interface InvoiceItem {
  id: number
  invoice_number: string
  fees_total: number
  honorarium_total: number
  total_amount: number
  paid_amount: number
  remaining_amount: number
  payment_percent: number
  status: string
  status_label: string
  status_color: string
  invoice_date: string | null
  due_date: string | null
  notes: string | null
  created_by_name: string
  payments: Payment[]
}

interface ClientFileType {
  id: number
  file_number: string
  funder_name: string | null
  honorarium_amount: number | null
  client: { id: number; name: string; company: string | null; email: string; phone: string | null } | null
}

interface EmployeeSummary {
  employee_id: number
  employee_name: string
  employee_email: string
  total_fees: number
  total_expenses: number
  total_amount: number
  custodies: Array<{ id: number; code: string; amount: number; total_expenses: number; status: string; status_label: string; fees: number; expenses: number }>
}

const props = defineProps<{
  costCenters?: { id: number; code: string; name: string }[]
  clientFile: ClientFileType
  collectableCustodies: { value: number; title: string }[]
  invoices: InvoiceItem[]
  employeeSummary: EmployeeSummary[]
  totals: {
    total_fees: number
    total_expenses: number
    total_custody_amount: number
    honorarium_amount: number
    billed_fees: number
    billed_honorarium: number
    unbilled_fees: number
    unbilled_honorarium: number
    grand_total: number
  }
  profitability: {
    total_billed: number
    total_collected: number
    total_remaining: number
    honorarium: number
    total_costs: number
    gross_profit: number
    net_profit: number
    margin_percent: number
    collection_rate: number
  }
}>()

const page = usePage()
const permissionStore = usePermissionStore()
const authUser = computed(() => (page.props as any).auth?.user ?? null)
const canEdit = computed(() => authUserIsSuperAdmin(authUser.value) || permissionStore.hasPermission('finance.client_files.edit'))
const canDelete = computed(() => authUserIsSuperAdmin(authUser.value) || permissionStore.hasPermission('finance.client_files.delete'))

const formatCurrency = (n: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP', minimumFractionDigits: 2 }).format(n ?? 0)
const clientName = computed(() => {
  const c = props.clientFile.client
  if (c) return c.company ? `${c.name} — ${c.company}` : c.name
  return props.clientFile.funder_name || '—'
})

// ── Active invoice for payment dialog ─────────────────────────────
const paymentDialog = ref(false)
const activeInvoice = ref<InvoiceItem | null>(null)
const expandedInvoice = ref<number | null>(null)
const deletingPaymentId = ref<number | null>(null)
const deletingInvoiceId = ref<number | null>(null)

const paymentForm = useForm({
  cost_center_id: null as number | null,
  amount: '' as string,
  payment_date: new Date().toLocaleDateString('en-CA'),
  payment_method: 'cash' as string,
  bank_account_id: null as number | null,
  custody_id: null as number | null,
  reference_number: '',
  notes: '',
})

function openPaymentDialog(inv: InvoiceItem) {
  activeInvoice.value = inv
  paymentForm.reset()
  paymentForm.payment_date = new Date().toLocaleDateString('en-CA')
  paymentForm.amount = String(inv.remaining_amount)
  paymentDialog.value = true
}

function submitPayment() {
  if (!activeInvoice.value) return
  paymentForm.post(
    `/finance/client-files/${props.clientFile.id}/invoices/${activeInvoice.value.id}/payments`,
    {
      preserveScroll: true,
      onSuccess: () => {
        paymentDialog.value = false
        activeInvoice.value = null
      },
    },
  )
}

function deletePayment(invoiceId: number, paymentId: number) {
  if (!confirm('هل تريد حذف هذه الدفعة؟')) return
  deletingPaymentId.value = paymentId
  router.delete(
    `/finance/client-files/${props.clientFile.id}/invoices/${invoiceId}/payments/${paymentId}`,
    { preserveScroll: true, onFinish: () => { deletingPaymentId.value = null } },
  )
}

function deleteInvoice(invoiceId: number) {
  if (!confirm('هل تريد حذف هذه الفاتورة؟')) return
  deletingInvoiceId.value = invoiceId
  router.delete(
    `/finance/client-files/${props.clientFile.id}/invoices/${invoiceId}`,
    { preserveScroll: true, onFinish: () => { deletingInvoiceId.value = null } },
  )
}

const methodIcons: Record<string, string> = {
  cash: 'tabler-cash',
  bank_transfer: 'tabler-building-bank',
  instapay: 'tabler-device-mobile',
  cheque: 'tabler-writing',
  online: 'tabler-credit-card',
  custody: 'tabler-briefcase',
  other: 'tabler-dots',
}

// ── Tabs ──────────────────────────────────────────────────────────
const activeTab = ref('invoices')

// ── Employee accordion ────────────────────────────────────────────
const expandedEmployee = ref<number | null>(null)
</script>

<template>
  <Head :title="`إدارة فواتير ومدفوعات — ملف ${clientFile.file_number}`" />
  <div class="invoices-mgmt-page" dir="rtl">

    <!-- ─── Header ─────────────────────────────────────────────────── -->
    <VCard class="header-card mb-5" elevation="0">
      <VCardText class="pa-5">
        <div class="d-flex align-center justify-space-between flex-wrap gap-4">
          <div class="d-flex align-center gap-4">
            <VBtn icon variant="tonal" color="primary" :href="`/finance/client-files/${clientFile.id}`">
              <VIcon icon="tabler-arrow-right" />
            </VBtn>
            <VAvatar color="success" variant="tonal" size="52" rounded="lg">
              <VIcon icon="tabler-cash-register" size="28" />
            </VAvatar>
            <div>
              <h1 class="text-h5 font-weight-bold mb-1">
                فواتير ومدفوعات — <span class="text-primary">{{ clientFile.file_number }}</span>
              </h1>
              <p class="text-body-2 text-medium-emphasis mb-0">{{ clientName }}</p>
            </div>
          </div>
          <VBtn v-if="canEdit" color="primary" variant="elevated" prepend-icon="tabler-plus"
            :href="`/finance/client-files/${clientFile.id}/invoices/create`">
            فاتورة جديدة
          </VBtn>
        </div>
      </VCardText>
    </VCard>

    <!-- ─── Profitability Dashboard ──────────────────────────────────── -->
    <VCard class="profitability-card mb-5" elevation="0">
      <VCardTitle class="section-title pa-4 pb-2">
        <VIcon icon="tabler-chart-bar" start color="primary" />
        لوحة الأداء المالي للملف
      </VCardTitle>
      <VDivider />
      <VCardText class="pa-4">
        <VRow>
          <!-- Billed -->
          <VCol cols="6" sm="4" md="2">
            <div class="kpi-block">
              <div class="kpi-icon-wrap primary">
                <VIcon icon="tabler-file-invoice" size="20" />
              </div>
              <div class="kpi-value text-primary">{{ formatCurrency(profitability.total_billed) }}</div>
              <div class="kpi-label">إجمالي مُفوتَر</div>
            </div>
          </VCol>
          <!-- Collected -->
          <VCol cols="6" sm="4" md="2">
            <div class="kpi-block">
              <div class="kpi-icon-wrap success">
                <VIcon icon="tabler-check-circle" size="20" />
              </div>
              <div class="kpi-value text-success">{{ formatCurrency(profitability.total_collected) }}</div>
              <div class="kpi-label">محصّل</div>
            </div>
          </VCol>
          <!-- Remaining -->
          <VCol cols="6" sm="4" md="2">
            <div class="kpi-block">
              <div class="kpi-icon-wrap error">
                <VIcon icon="tabler-clock" size="20" />
              </div>
              <div class="kpi-value text-error">{{ formatCurrency(profitability.total_remaining) }}</div>
              <div class="kpi-label">باقي على العميل</div>
            </div>
          </VCol>
          <!-- Costs -->
          <VCol cols="6" sm="4" md="2">
            <div class="kpi-block">
              <div class="kpi-icon-wrap warning">
                <VIcon icon="tabler-wallet" size="20" />
              </div>
              <div class="kpi-value text-warning">{{ formatCurrency(profitability.total_costs) }}</div>
              <div class="kpi-label">تكاليف العهد</div>
            </div>
          </VCol>
          <!-- Net Profit -->
          <VCol cols="6" sm="4" md="2">
            <div class="kpi-block">
              <div :class="`kpi-icon-wrap ${profitability.net_profit >= 0 ? 'success' : 'error'}`">
                <VIcon :icon="profitability.net_profit >= 0 ? 'tabler-trending-up' : 'tabler-trending-down'" size="20" />
              </div>
              <div :class="`kpi-value ${profitability.net_profit >= 0 ? 'text-success' : 'text-error'}`">
                {{ formatCurrency(profitability.net_profit) }}
              </div>
              <div class="kpi-label">صافي الربح</div>
            </div>
          </VCol>
          <!-- Collection Rate -->
          <VCol cols="6" sm="4" md="2">
            <div class="kpi-block text-center">
              <div class="collection-ring" :class="profitability.collection_rate >= 80 ? 'ring-success' : profitability.collection_rate >= 40 ? 'ring-warning' : 'ring-error'">
                <span class="text-h6 font-weight-bold">{{ profitability.collection_rate }}%</span>
              </div>
              <div class="kpi-label mt-2">معدل التحصيل</div>
            </div>
          </VCol>
        </VRow>

        <!-- Progress bar overall -->
        <div class="mt-4">
          <div class="d-flex justify-space-between mb-1">
            <span class="text-caption font-weight-bold">تقدم التحصيل الكلي</span>
            <span class="text-caption font-weight-bold">{{ formatCurrency(profitability.total_collected) }} / {{ formatCurrency(profitability.total_billed) }}</span>
          </div>
          <VProgressLinear
            :model-value="profitability.collection_rate"
            :color="profitability.collection_rate >= 100 ? 'success' : profitability.collection_rate >= 50 ? 'warning' : 'error'"
            height="10" rounded bg-color="surface-variant"
          />
        </div>
      </VCardText>
    </VCard>

    <!-- ─── Tabs ──────────────────────────────────────────────────────── -->
    <VTabs v-model="activeTab" class="mb-4" density="comfortable">
      <VTab value="invoices">
        <VIcon icon="tabler-file-invoice" start />
        الفواتير والدفعات
        <VBadge v-if="invoices.length" :content="invoices.length" color="primary" inline class="ms-1" />
      </VTab>
      <VTab value="client-view">
        <VIcon icon="tabler-user" start />
        عرض العميل
      </VTab>
      <VTab value="employees">
        <VIcon icon="tabler-users" start />
        الموظفون والعهد
      </VTab>
    </VTabs>

    <VWindow v-model="activeTab">

      <!-- ─── Invoices & Payments ──────────────────────────────────────── -->
      <VWindowItem value="invoices">
        <VAlert v-if="!invoices.length" type="info" variant="tonal" density="compact" rounded="lg" class="mb-4">
          لا توجد فواتير بعد. انقر «فاتورة جديدة» لإصدار أول فاتورة.
        </VAlert>

        <div v-else class="invoice-list">
          <VCard
            v-for="inv in invoices"
            :key="inv.id"
            class="invoice-card mb-4"
            elevation="0"
          >
            <VCardText class="pa-4">
              <!-- Invoice header -->
              <div class="d-flex align-start justify-space-between flex-wrap gap-3 mb-3">
                <div class="d-flex align-center gap-3">
                  <VAvatar :color="inv.status_color" variant="tonal" size="44" rounded="lg">
                    <VIcon icon="tabler-file-invoice" size="22" />
                  </VAvatar>
                  <div>
                    <div class="font-weight-bold text-body-1 text-primary">{{ inv.invoice_number }}</div>
                    <div class="d-flex gap-2 mt-1">
                      <VChip size="x-small" :color="inv.status_color" variant="tonal">{{ inv.status_label }}</VChip>
                      <span class="text-caption text-medium-emphasis">{{ inv.invoice_date ? formatDate(inv.invoice_date) : '—' }}</span>
                      <span v-if="inv.due_date" class="text-caption text-medium-emphasis">| تستحق: {{ formatDate(inv.due_date) }}</span>
                    </div>
                  </div>
                </div>
                <div class="d-flex align-center gap-2">
                  <VBtn
                    v-if="canEdit && inv.remaining_amount > 0"
                    size="small" color="success" variant="elevated"
                    prepend-icon="tabler-cash"
                    @click="openPaymentDialog(inv)"
                  >
                    تسجيل دفعة
                  </VBtn>
                  <VBtn
                    size="x-small" variant="tonal" color="info"
                    :icon="expandedInvoice === inv.id ? 'tabler-chevron-up' : 'tabler-chevron-down'"
                    @click="expandedInvoice = expandedInvoice === inv.id ? null : inv.id"
                  />
                  <VBtn v-if="canDelete" icon size="x-small" variant="text" color="error"
                    :loading="deletingInvoiceId === inv.id"
                    @click="deleteInvoice(inv.id)">
                    <VIcon icon="tabler-trash" size="16" />
                  </VBtn>
                </div>
              </div>

              <!-- Amount breakdown -->
              <VRow dense class="mb-3">
                <VCol cols="4">
                  <div class="amount-block">
                    <div class="amount-label">الرسوم</div>
                    <div class="amount-value text-error">{{ formatCurrency(inv.fees_total) }}</div>
                  </div>
                </VCol>
                <VCol cols="4">
                  <div class="amount-block">
                    <div class="amount-label">الأتعاب</div>
                    <div class="amount-value text-warning">{{ formatCurrency(inv.honorarium_total) }}</div>
                  </div>
                </VCol>
                <VCol cols="4">
                  <div class="amount-block">
                    <div class="amount-label">الإجمالي</div>
                    <div class="amount-value font-weight-bold">{{ formatCurrency(inv.total_amount) }}</div>
                  </div>
                </VCol>
              </VRow>

              <!-- Payment progress -->
              <div class="payment-progress-bar mb-1">
                <div class="d-flex justify-space-between mb-1">
                  <span class="text-caption">
                    <VIcon icon="tabler-check-circle" size="13" color="success" class="me-1" />
                    محصّل: <strong class="text-success">{{ formatCurrency(inv.paid_amount) }}</strong>
                  </span>
                  <span class="text-caption">
                    باقي: <strong :class="inv.remaining_amount > 0 ? 'text-error' : 'text-success'">{{ formatCurrency(inv.remaining_amount) }}</strong>
                  </span>
                  <span class="text-caption font-weight-bold" :class="inv.payment_percent >= 100 ? 'text-success' : 'text-warning'">
                    {{ inv.payment_percent }}%
                  </span>
                </div>
                <VProgressLinear
                  :model-value="inv.payment_percent"
                  :color="inv.payment_percent >= 100 ? 'success' : inv.payment_percent > 0 ? 'warning' : 'grey'"
                  height="6" rounded bg-color="surface-variant"
                />
              </div>

              <!-- Payments detail (expandable) -->
              <VExpandTransition>
                <div v-if="expandedInvoice === inv.id" class="payments-detail mt-3">
                  <VDivider class="mb-3" />
                  <div class="d-flex align-center justify-space-between mb-2">
                    <span class="text-body-2 font-weight-bold">
                      <VIcon icon="tabler-list" size="16" class="me-1" />
                      سجل الدفعات ({{ inv.payments.length }})
                    </span>
                  </div>

                  <div v-if="!inv.payments.length" class="text-center py-3 text-medium-emphasis text-caption">
                    لا توجد دفعات مسجّلة على هذه الفاتورة بعد.
                  </div>

                  <div v-else class="payments-list">
                    <div
                      v-for="pmt in inv.payments"
                      :key="pmt.id"
                      class="payment-row d-flex align-center gap-3 pa-3 rounded-lg mb-2"
                    >
                      <VAvatar color="success" variant="tonal" size="36" rounded="lg">
                        <VIcon :icon="methodIcons[pmt.payment_method] || 'tabler-cash'" size="18" />
                      </VAvatar>
                      <div class="flex-1 min-w-0">
                        <div class="d-flex align-center gap-2 flex-wrap">
                          <span class="font-weight-bold text-success">{{ formatCurrency(pmt.amount) }}</span>
                          <VChip size="x-small" color="success" variant="tonal">{{ pmt.method_label }}</VChip>
                          <span class="text-caption text-medium-emphasis">{{ pmt.payment_date ? formatDate(pmt.payment_date) : '—' }}</span>
                        </div>
                        <div class="text-caption text-medium-emphasis">
                          {{ pmt.payment_number }}
                          <span v-if="pmt.reference_number"> | مرجع: {{ pmt.reference_number }}</span>
                          <span v-if="pmt.notes"> | {{ pmt.notes }}</span>
                        </div>
                        <div class="text-caption text-medium-emphasis">بواسطة: {{ pmt.created_by_name }}</div>
                      </div>
                      <VBtn
                        v-if="canDelete"
                        icon size="x-small" variant="text" color="error"
                        :loading="deletingPaymentId === pmt.id"
                        @click="deletePayment(inv.id, pmt.id)"
                      >
                        <VIcon icon="tabler-trash" size="15" />
                        <VTooltip activator="parent">حذف الدفعة</VTooltip>
                      </VBtn>
                    </div>
                  </div>
                </div>
              </VExpandTransition>
            </VCardText>
          </VCard>
        </div>
      </VWindowItem>

      <!-- ─── Client View ──────────────────────────────────────────────── -->
      <VWindowItem value="client-view">
        <VCard class="content-card" elevation="0">
          <VCardTitle class="section-title pa-4 pb-2">
            <VIcon icon="tabler-user" start color="info" />
            كشف حساب العميل — {{ clientName }}
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-4">
            <VAlert type="info" variant="tonal" density="compact" rounded="lg" class="mb-4" icon="tabler-eye">
              هذه هي المعلومات التي ترى العميل في بوابته الخاصة أو في أي تقرير مُرسَل له.
            </VAlert>

            <!-- Client summary -->
            <VRow class="mb-4">
              <VCol cols="12" sm="4">
                <VCard color="primary" variant="tonal" elevation="0" rounded="lg" class="pa-3 text-center">
                  <VIcon icon="tabler-file-invoice" size="24" class="mb-1" />
                  <div class="text-h6 font-weight-bold">{{ formatCurrency(profitability.total_billed) }}</div>
                  <div class="text-caption">إجمالي الفواتير</div>
                </VCard>
              </VCol>
              <VCol cols="12" sm="4">
                <VCard color="success" variant="tonal" elevation="0" rounded="lg" class="pa-3 text-center">
                  <VIcon icon="tabler-check-circle" size="24" class="mb-1" />
                  <div class="text-h6 font-weight-bold text-success">{{ formatCurrency(profitability.total_collected) }}</div>
                  <div class="text-caption">إجمالي المدفوع</div>
                </VCard>
              </VCol>
              <VCol cols="12" sm="4">
                <VCard :color="profitability.total_remaining > 0 ? 'error' : 'success'" variant="tonal" elevation="0" rounded="lg" class="pa-3 text-center">
                  <VIcon :icon="profitability.total_remaining > 0 ? 'tabler-clock' : 'tabler-check'" size="24" class="mb-1" />
                  <div class="text-h6 font-weight-bold" :class="profitability.total_remaining > 0 ? 'text-error' : 'text-success'">
                    {{ formatCurrency(profitability.total_remaining) }}
                  </div>
                  <div class="text-caption">{{ profitability.total_remaining > 0 ? 'المبلغ المتبقي' : 'تم التسديد كاملاً' }}</div>
                </VCard>
              </VCol>
            </VRow>

            <!-- Per-invoice client view -->
            <div class="client-invoices-table-wrap rounded-lg overflow-hidden">
              <VTable density="comfortable">
                <thead>
                  <tr>
                    <th>رقم الفاتورة</th>
                    <th>التاريخ</th>
                    <th>المبلغ الكلي</th>
                    <th>المدفوع</th>
                    <th>المتبقي</th>
                    <th>الحالة</th>
                    <th>التقدم</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="!invoices.length">
                    <td colspan="7" class="text-center text-medium-emphasis pa-6">لا توجد فواتير</td>
                  </tr>
                  <tr v-for="inv in invoices.filter(i => i.status !== 'cancelled')" :key="inv.id">
                    <td class="font-weight-bold text-primary">{{ inv.invoice_number }}</td>
                    <td class="text-body-2">{{ inv.invoice_date ? formatDate(inv.invoice_date) : '—' }}</td>
                    <td class="font-weight-bold">{{ formatCurrency(inv.total_amount) }}</td>
                    <td class="text-success font-weight-bold">{{ formatCurrency(inv.paid_amount) }}</td>
                    <td :class="inv.remaining_amount > 0 ? 'text-error font-weight-bold' : 'text-success'">
                      {{ formatCurrency(inv.remaining_amount) }}
                    </td>
                    <td>
                      <VChip :color="inv.status_color" size="small" variant="tonal">{{ inv.status_label }}</VChip>
                    </td>
                    <td style="min-width: 100px">
                      <div class="d-flex align-center gap-1">
                        <VProgressLinear
                          :model-value="inv.payment_percent"
                          :color="inv.payment_percent >= 100 ? 'success' : 'warning'"
                          height="6" rounded style="width:60px"
                        />
                        <span class="text-caption">{{ inv.payment_percent }}%</span>
                      </div>
                    </td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr class="client-total-row">
                    <td colspan="2" class="font-weight-bold">الإجمالي</td>
                    <td class="font-weight-bold text-primary">{{ formatCurrency(profitability.total_billed) }}</td>
                    <td class="font-weight-bold text-success">{{ formatCurrency(profitability.total_collected) }}</td>
                    <td class="font-weight-bold" :class="profitability.total_remaining > 0 ? 'text-error' : 'text-success'">
                      {{ formatCurrency(profitability.total_remaining) }}
                    </td>
                    <td colspan="2" />
                  </tr>
                </tfoot>
              </VTable>
            </div>
          </VCardText>
        </VCard>
      </VWindowItem>

      <!-- ─── Employees ─────────────────────────────────────────────────── -->
      <VWindowItem value="employees">
        <VCard class="content-card" elevation="0">
          <VCardTitle class="section-title pa-4 pb-2">
            <VIcon icon="tabler-users" start color="primary" />
            الموظفون المعيّنون والعهد
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-3">
            <VAlert v-if="!employeeSummary.length" type="info" variant="tonal" density="compact" rounded="lg">لا يوجد موظفون.</VAlert>
            <div v-else class="employee-accordion">
              <div v-for="emp in employeeSummary" :key="emp.employee_id" class="emp-item mb-2">
                <div class="emp-header d-flex align-center gap-3 pa-3 cursor-pointer rounded-lg"
                  @click="expandedEmployee = expandedEmployee === emp.employee_id ? null : emp.employee_id">
                  <VAvatar color="primary" variant="tonal" size="36">
                    <VIcon icon="tabler-user" size="18" />
                  </VAvatar>
                  <div class="flex-1 min-w-0">
                    <div class="font-weight-bold text-body-2 text-truncate">{{ emp.employee_name }}</div>
                    <div class="text-caption text-success">{{ formatCurrency(emp.total_amount) }}</div>
                  </div>
                  <VIcon :icon="expandedEmployee === emp.employee_id ? 'tabler-chevron-up' : 'tabler-chevron-down'" size="16" />
                </div>
                <VExpandTransition>
                  <div v-if="expandedEmployee === emp.employee_id" class="emp-details px-3 pb-3">
                    <div class="d-flex gap-4 flex-wrap mt-2">
                      <div><div class="text-caption text-medium-emphasis">الرسوم</div><div class="text-error font-weight-bold">{{ formatCurrency(emp.total_fees) }}</div></div>
                      <div><div class="text-caption text-medium-emphasis">المصروفات</div><div class="text-warning font-weight-bold">{{ formatCurrency(emp.total_expenses) }}</div></div>
                    </div>
                    <div class="custody-list mt-2">
                      <div v-for="c in emp.custodies" :key="c.id"
                        class="d-flex align-center justify-space-between pa-2 rounded mb-1 custody-mini">
                        <div>
                          <a :href="`/custodies/${c.id}`" class="text-caption font-weight-bold text-primary">{{ c.code }}</a>
                          <VChip size="x-small" :color="c.status === 'approved' ? 'success' : 'warning'" class="ms-1" variant="tonal">{{ c.status_label }}</VChip>
                        </div>
                        <span class="text-caption font-weight-bold">{{ formatCurrency(c.total_expenses) }}</span>
                      </div>
                    </div>
                  </div>
                </VExpandTransition>
              </div>
            </div>
            <VCard class="mt-3" color="primary" variant="tonal" elevation="0" rounded="lg">
              <VCardText class="pa-3">
                <div class="d-flex justify-space-between align-center">
                  <span class="font-weight-bold text-body-2">إجمالي التكاليف</span>
                  <span class="text-h6 font-weight-bold text-primary">{{ formatCurrency(profitability.total_costs) }}</span>
                </div>
                <div class="d-flex justify-space-between align-center mt-1">
                  <span class="font-weight-bold text-body-2">الأتعاب المُفوترة</span>
                  <span class="font-weight-bold text-warning">{{ formatCurrency(profitability.honorarium) }}</span>
                </div>
                <VDivider class="my-2" />
                <div class="d-flex justify-space-between align-center">
                  <span class="font-weight-bold">صافي الربح</span>
                  <span class="text-h5 font-weight-bold" :class="profitability.net_profit >= 0 ? 'text-success' : 'text-error'">
                    {{ formatCurrency(profitability.net_profit) }}
                  </span>
                </div>
              </VCardText>
            </VCard>
          </VCardText>
        </VCard>
      </VWindowItem>
    </VWindow>

    <!-- ─── Payment Dialog ────────────────────────────────────────────── -->
    <VDialog v-model="paymentDialog" max-width="480" persistent>
      <VCard v-if="activeInvoice">
        <VCardTitle class="d-flex align-center gap-2 pa-4">
          <VIcon icon="tabler-cash" color="success" />
          تسجيل دفعة — {{ activeInvoice.invoice_number }}
        </VCardTitle>
        <VDivider />
        <VCardText class="pa-4">
          <!-- Invoice summary -->
          <VCard color="success" variant="tonal" rounded="lg" class="mb-4 pa-3">
            <div class="d-flex justify-space-between flex-wrap gap-2">
              <div>
                <div class="text-caption text-medium-emphasis">الإجمالي</div>
                <div class="font-weight-bold">{{ formatCurrency(activeInvoice.total_amount) }}</div>
              </div>
              <div>
                <div class="text-caption text-medium-emphasis">محصّل</div>
                <div class="font-weight-bold text-success">{{ formatCurrency(activeInvoice.paid_amount) }}</div>
              </div>
              <div>
                <div class="text-caption text-medium-emphasis">باقي</div>
                <div class="font-weight-bold text-error">{{ formatCurrency(activeInvoice.remaining_amount) }}</div>
              </div>
            </div>
          </VCard>

          <VRow>
            <VCol cols="12" sm="6">
              <AppTextField
                v-model="paymentForm.amount"
                label="مبلغ الدفعة *"
                type="number" step="0.01" min="0.01"
                :max="activeInvoice.remaining_amount"
                suffix="ج.م"
                :error-messages="paymentForm.errors.amount"
              />
            </VCol>
            <VCol cols="12" sm="6">
              <AppDateTimePicker v-model="paymentForm.payment_date" label="تاريخ الدفعة *" :error-messages="paymentForm.errors.payment_date" />
            </VCol>
            <VCol cols="12">
              <PaymentMethodSelect
                v-model="paymentForm.payment_method"
                v-model:bank-account-id="paymentForm.bank_account_id"
                :bank-error-messages="paymentForm.errors.bank_account_id"
                v-model:custody-id="paymentForm.custody_id"
                :custodies="collectableCustodies"
                label="طريقة الدفع *"
                :error-messages="paymentForm.errors.payment_method"
                :custody-error-messages="paymentForm.errors.custody_id"
              />
            </VCol>
            <VCol cols="12">
              <AppTextField v-model="paymentForm.reference_number" label="رقم مرجعي" placeholder="رقم الشيك أو التحويل..." :error-messages="paymentForm.errors.reference_number" />
            </VCol>
            <VCol cols="12">
              <CostCenterSelect
                v-model="paymentForm.cost_center_id"
                :centers="costCenters"
                :error-messages="paymentForm.errors.cost_center_id"
              />
            </VCol>
            <VCol cols="12">
              <AppTextarea v-model="paymentForm.notes" label="ملاحظات" rows="2" :error-messages="paymentForm.errors.notes" />
            </VCol>
          </VRow>
        </VCardText>
        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn variant="text" @click="paymentDialog = false">إلغاء</VBtn>
          <VBtn color="success" :loading="paymentForm.processing" :disabled="!paymentForm.amount" prepend-icon="tabler-check" @click="submitPayment">
            تأكيد الدفعة
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped lang="scss">
.invoices-mgmt-page {
  padding: 12px;
  @media (min-width: 600px) { padding: 16px; }
  @media (min-width: 960px) {
    padding: 20px;
    max-width: min(1200px, var(--app-content-max-width, 100%));
    margin-inline: auto;
  }
}

.header-card, .content-card, .invoice-card, .profitability-card {
  border: 1px solid rgba(var(--v-border-color), 0.2);
  border-radius: 14px !important;
}

.header-card {
  background: linear-gradient(135deg, rgba(var(--v-theme-success), 0.06) 0%, rgba(var(--v-theme-surface), 1) 60%);
}

.section-title { font-size: 0.9rem; font-weight: 700; }

// ── KPIs ──────────────────────────────────────────────────────────
.kpi-block {
  display: flex; flex-direction: column; align-items: center;
  padding: 8px; border-radius: 12px;
  background: rgba(var(--v-theme-surface-variant), 0.1);
  border: 1px solid rgba(var(--v-border-color), 0.12);
}
.kpi-icon-wrap {
  width: 40px; height: 40px; border-radius: 10px;
  display: flex; align-items: center; justify-content: center;
  margin-bottom: 6px;
  &.primary { background: rgba(var(--v-theme-primary), 0.15); color: rgb(var(--v-theme-primary)); }
  &.success { background: rgba(var(--v-theme-success), 0.15); color: rgb(var(--v-theme-success)); }
  &.error   { background: rgba(var(--v-theme-error), 0.15);   color: rgb(var(--v-theme-error)); }
  &.warning { background: rgba(var(--v-theme-warning), 0.15); color: rgb(var(--v-theme-warning)); }
}
.kpi-value { font-size: 0.95rem; font-weight: 700; }
.kpi-label { font-size: 0.7rem; color: rgba(var(--v-theme-on-surface), 0.55); text-align: center; }

.collection-ring {
  width: 60px; height: 60px; border-radius: 50%;
  border-width: 3px; border-style: solid;
  display: flex; align-items: center; justify-content: center;
  margin: 0 auto;
  &.ring-success { border-color: rgb(var(--v-theme-success)); background: rgba(var(--v-theme-success), 0.08); }
  &.ring-warning { border-color: rgb(var(--v-theme-warning)); background: rgba(var(--v-theme-warning), 0.08); }
  &.ring-error   { border-color: rgb(var(--v-theme-error));   background: rgba(var(--v-theme-error), 0.08); }
}

// ── Invoice cards ──────────────────────────────────────────────────
.invoice-card { transition: box-shadow 0.2s; &:hover { box-shadow: 0 2px 12px rgba(0,0,0,0.08) !important; } }

.amount-block {
  padding: 6px 8px; border-radius: 8px;
  background: rgba(var(--v-theme-surface-variant), 0.08);
  .amount-label { font-size: 0.7rem; color: rgba(var(--v-theme-on-surface), 0.55); }
  .amount-value { font-size: 0.85rem; }
}

.payment-row {
  background: rgba(var(--v-theme-success), 0.04);
  border: 1px solid rgba(var(--v-theme-success), 0.15);
}

// ── Client table ──────────────────────────────────────────────────
.client-invoices-table-wrap {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  :deep(thead tr) { background: rgba(var(--v-theme-info), 0.07); }
  :deep(thead th), :deep(tbody td), :deep(tfoot td) { text-align: right; }
  :deep(tbody tr:nth-child(even)) { background: rgba(var(--v-theme-surface-variant), 0.12); }
}
.client-total-row { background: rgba(var(--v-theme-primary), 0.05) !important; font-weight: bold; }

// ── Employee accordion ────────────────────────────────────────────
.employee-accordion {
  .emp-item { border: 1px solid rgba(var(--v-border-color), 0.15); border-radius: 10px; overflow: hidden; }
  .emp-header { background: rgba(var(--v-theme-surface-variant), 0.1); transition: background 0.15s; &:hover { background: rgba(var(--v-theme-primary), 0.05); } }
  .custody-mini { background: rgba(var(--v-theme-surface-variant), 0.12); border: 1px solid rgba(var(--v-border-color), 0.1); }
}
</style>
