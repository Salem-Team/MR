<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { tenantDeniesPath } from '@/utils/tenantModules'
import { formatDate } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'
import { authUserIsSuperAdmin, usePermissionStore } from '@/stores/permissionStore'

interface ClientFileType {
  id: number
  file_number: string
  client_id: number | null
  legal_entity: string | null
  ats: string | null
  period: string | null
  work_code: string | null
  qm: string | null
  activity: string | null
  client_phone: string | null
  phone_number: string | null
  funder_name: string | null
  funder_address: string | null
  mailing_address: string | null
  declaration_signature: string | null
  card_number: string | null
  notes: string | null
  honorarium_amount: number | null
  honorarium_notes: string | null
  honorarium_set_by: string | null
  honorarium_set_at: string | null
  client: { id: number; name: string; company: string | null; email: string; phone: string | null; address: string | null } | null
}

interface EmployeeSummary {
  employee_id: number
  employee_name: string
  employee_email: string
  total_fees: number
  total_expenses: number
  custodies_count: number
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
  created_by_name: string
  payments_count: number
}

const props = defineProps<{
  clientFile: ClientFileType
  entriesWithBalance: Array<{
    id: number; entry_date: string; description: string
    fees: number; charges: number; payment: number; balance: number
  }>
  runningBalance: number
  employeeSummary?: EmployeeSummary[]
  custodiesCount?: number
  totalFeesFromCustodies?: number
  totalExpensesFromCustodies?: number
  invoices?: InvoiceItem[]
  clientStatement?: {
    lines: Array<{
      date: string | null
      type: 'invoice' | 'payment'
      reference: string
      description: string
      debit: number
      credit: number
      balance: number
      status: string
      status_label: string
      status_color: string
      invoice_id: number
    }>
    total_billed: number
    total_paid: number
    total_remaining: number
    invoices_count: number
    paid_invoices: number
    partial_invoices: number
    unpaid_invoices: number
  }
  renewal?: {
    date: string | null
    title: string | null
    notes: string | null
    calendar_event_id: number | null
    days_remaining: number | null
  }
  profitability?: {
    total_billed: number
    total_collected: number
    total_remaining: number
    honorarium: number
    total_costs: number
    net_profit: number
    collection_rate: number
  }
}>()

const { showAlert } = useDialog()
const page = usePage()
const permissionStore = usePermissionStore()

const authUser = computed(() => (page.props as any).auth?.user ?? null)
const canSetHonorarium = computed(() => {
  const u = authUser.value
  if (!u) return false
  if (authUserIsSuperAdmin(u)) return true
  return permissionStore.hasPermission('finance.client_files.set_honorarium')
})
const canEditFile = computed(() => permissionStore.hasPermission('finance.client_files.edit') || authUserIsSuperAdmin(authUser.value))
const canCreateInvoice = computed(() => canEditFile.value)

const formatCurrency = (n: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP', minimumFractionDigits: 2 }).format(n ?? 0)

// ── Settlement entries ────────────────────────────────────────────────
const showAddEntry = ref(false)
const entryForm = useForm({
  entry_date: new Date().toLocaleDateString('en-CA'),
  description: '',
  fees: 0,
  charges: 0,
  payment: 0,
  notes: '',
})

function submitEntry() {
  if (!entryForm.description?.trim()) {
    showAlert('أدخل بيان الاعمال', 'error')
    return
  }
  entryForm.post(`/finance/client-files/${props.clientFile.id}/entries`, {
    preserveScroll: true,
    onSuccess: () => {
      showAddEntry.value = false
      entryForm.reset()
      entryForm.entry_date = new Date().toLocaleDateString('en-CA')
    },
  })
}

const clientDisplayName = computed(() => {
  const c = props.clientFile.client
  if (c) return c.company ? `${c.name} — ${c.company}` : c.name
  return props.clientFile.funder_name || '—'
})

// ── Honorarium ────────────────────────────────────────────────────────
const showHonorariumDialog = ref(false)
const honorariumForm = useForm({
  honorarium_amount: props.clientFile.honorarium_amount ?? 0,
  honorarium_notes: props.clientFile.honorarium_notes ?? '',
})

function submitHonorarium() {
  honorariumForm.post(`/finance/client-files/${props.clientFile.id}/honorarium`, {
    preserveScroll: true,
    onSuccess: () => {
      showHonorariumDialog.value = false
      showAlert('تم تحديث الأتعاب بنجاح', 'success')
    },
  })
}

// ── Invoice delete ────────────────────────────────────────────────────
const deletingInvoiceId = ref<number | null>(null)

function deleteInvoice(invoiceId: number) {
  if (!confirm('هل تريد حذف هذه الفاتورة؟')) return
  deletingInvoiceId.value = invoiceId
  router.delete(`/finance/client-files/${props.clientFile.id}/invoices/${invoiceId}`, {
    preserveScroll: true,
    onFinish: () => { deletingInvoiceId.value = null },
  })
}

// ── Tabs ─────────────────────────────────────────────────────────────
const activeTab = ref('overview')
const activeStatementTab = ref('unified')

// ── Stats ─────────────────────────────────────────────────────────────
const totalBilledFees      = computed(() => props.invoices?.filter(i => i.status !== 'cancelled').reduce((s, i) => s + i.fees_total, 0) ?? 0)
const totalBilledHonorarium= computed(() => props.invoices?.filter(i => i.status !== 'cancelled').reduce((s, i) => s + i.honorarium_total, 0) ?? 0)
// المحصّل الفعلي = مجموع paid_amount لكل فاتورة غير ملغاة (وليس فقط status=paid)
const paidTotal            = computed(() => props.invoices?.filter(i => i.status !== 'cancelled').reduce((s, i) => s + (i.paid_amount ?? 0), 0) ?? 0)
const totalRemaining       = computed(() => props.invoices?.filter(i => i.status !== 'cancelled').reduce((s, i) => s + (i.remaining_amount ?? 0), 0) ?? 0)

// ── Renewal ───────────────────────────────────────────────────────────
const showRenewalDialog = ref(false)
const renewalForm = useForm({
  renewal_date: props.renewal?.date ?? '',
  renewal_title: props.renewal?.title ?? '',
  renewal_notes: props.renewal?.notes ?? '',
})

function submitRenewal() {
  renewalForm.post(`/finance/client-files/${props.clientFile.id}/renewal`, {
    preserveScroll: true,
    onSuccess: () => {
      showRenewalDialog.value = false
      showAlert(renewalForm.renewal_date ? 'تم حفظ موعد التجديد وإضافته للتقويم' : 'تم إلغاء موعد التجديد', 'success')
    },
  })
}

const renewalStatus = computed(() => {
  const d = props.renewal?.days_remaining
  if (d === null || d === undefined) return null
  if (d < 0) return { color: 'error',   label: `متأخر ${Math.abs(d)} يوم`, icon: 'tabler-alert-circle' }
  if (d === 0) return { color: 'error',   label: 'اليوم!',                  icon: 'tabler-alarm' }
  if (d <= 7)  return { color: 'error',   label: `بعد ${d} يوم`,            icon: 'tabler-clock-exclamation' }
  if (d <= 30) return { color: 'warning', label: `بعد ${d} يوم`,            icon: 'tabler-clock' }
  if (d <= 90) return { color: 'info',    label: `بعد ${d} يوم`,            icon: 'tabler-calendar-event' }
  return         { color: 'success',   label: `بعد ${d} يوم`,            icon: 'tabler-calendar-check' }
})
</script>

<template>
  <Head :title="`ملف ${clientFile.file_number} — ${clientDisplayName}`" />
  <div class="client-file-show" dir="rtl">

    <!-- ─── Page Header ───────────────────────────────────────────────── -->
    <VCard class="header-card mb-5" elevation="0">
      <VCardText class="pa-5">
        <div class="d-flex align-center justify-space-between flex-wrap gap-4">
          <div class="d-flex align-center gap-4">
            <VBtn icon variant="tonal" color="primary" size="large" href="/finance/client-files">
              <VIcon icon="tabler-arrow-right" />
            </VBtn>
            <VAvatar color="primary" variant="tonal" size="52" rounded="lg">
              <VIcon icon="tabler-file-report" size="28" />
            </VAvatar>
            <div>
              <h1 class="text-h5 font-weight-bold mb-1">
                ملف رقم: <span class="text-primary">{{ clientFile.file_number }}</span>
              </h1>
              <p class="text-body-2 text-medium-emphasis mb-0">
                {{ clientDisplayName }}
              </p>
                <div class="d-flex gap-2 mt-1 flex-wrap">
                  <VChip v-if="clientFile.legal_entity" size="x-small" color="info" variant="tonal">{{ clientFile.legal_entity }}</VChip>
                  <VChip v-if="clientFile.activity" size="x-small" color="secondary" variant="tonal">{{ clientFile.activity }}</VChip>
                  <VChip size="x-small" :color="(custodiesCount ?? 0) > 0 ? 'success' : 'default'" variant="tonal">
                    <VIcon icon="tabler-users" start size="12" />
                    {{ custodiesCount ?? 0 }} موظف
                  </VChip>
                  <VChip
                    v-if="renewal?.date && renewalStatus"
                    size="x-small"
                    :color="renewalStatus.color"
                    variant="tonal"
                    :prepend-icon="renewalStatus.icon"
                    @click="activeTab = 'renewal'"
                    class="cursor-pointer"
                  >
                    تجديد: {{ renewalStatus.label }}
                  </VChip>
                </div>
            </div>
          </div>
          <div class="d-flex gap-2 flex-wrap">
            <VBtn
              v-if="canCreateInvoice"
              color="primary"
              variant="elevated"
              prepend-icon="tabler-file-invoice"
              :href="`/finance/client-files/${clientFile.id}/invoices/create`"
            >
              فاتورة جديدة
            </VBtn>
            <VBtn variant="tonal" color="secondary" prepend-icon="tabler-plus" @click="showAddEntry = true">
              إضافة حركة
            </VBtn>
            <VBtn variant="tonal" :href="`/finance/client-files/${clientFile.id}/edit`" prepend-icon="tabler-edit">
              تعديل
            </VBtn>
          </div>
        </div>
      </VCardText>
    </VCard>

    <!-- ─── KPI Stats Row ─────────────────────────────────────────────── -->
    <VRow class="mb-4">
      <VCol cols="6" sm="3">
        <VCard class="stat-card" elevation="0">
          <VCardText class="text-center pa-4">
            <VIcon icon="tabler-wallet" size="28" color="error" class="mb-2" />
            <div class="text-h6 font-weight-bold text-error">{{ formatCurrency(totalFeesFromCustodies ?? 0) }}</div>
            <div class="text-caption text-medium-emphasis">إجمالي الرسوم (عهد)</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard class="stat-card" elevation="0">
          <VCardText class="text-center pa-4">
            <VIcon icon="tabler-star" size="28" color="warning" class="mb-2" />
            <div class="text-h6 font-weight-bold text-warning">{{ formatCurrency(clientFile.honorarium_amount ?? 0) }}</div>
            <div class="text-caption text-medium-emphasis">الأتعاب المحددة</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard class="stat-card" elevation="0">
          <VCardText class="text-center pa-4">
            <VIcon icon="tabler-file-invoice" size="28" color="info" class="mb-2" />
            <div class="text-h6 font-weight-bold text-info">{{ invoices?.length ?? 0 }}</div>
            <div class="text-caption text-medium-emphasis">عدد الفواتير</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard class="stat-card" elevation="0">
          <VCardText class="text-center pa-4">
            <VIcon icon="tabler-check-circle" size="28" color="success" class="mb-2" />
            <div class="text-h6 font-weight-bold text-success">{{ formatCurrency(paidTotal) }}</div>
            <div class="text-caption text-medium-emphasis">المحصّل</div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- ─── Tabs ──────────────────────────────────────────────────────── -->
    <VTabs v-model="activeTab" class="mb-4 tabs-bar" density="comfortable">
      <VTab value="overview">
        <VIcon icon="tabler-layout-dashboard" start />
        نظرة عامة
      </VTab>
      <VTab value="renewal">
        <VIcon icon="tabler-calendar-event" start />
        موعد التجديد
        <VBadge v-if="renewalStatus" :color="renewalStatus.color" dot inline class="ms-1" />
      </VTab>
      <VTab value="employees">
        <VIcon icon="tabler-users" start />
        الموظفون والعهد
        <VBadge v-if="(custodiesCount ?? 0) > 0" :content="custodiesCount" color="primary" inline class="ms-1" />
      </VTab>
      <VTab value="invoices">
        <VIcon icon="tabler-file-invoice" start />
        الفواتير
        <VBadge v-if="(invoices?.length ?? 0) > 0" :content="invoices!.length" color="success" inline class="ms-1" />
      </VTab>
      <VTab value="entries">
        <VIcon icon="tabler-table" start />
        كشف الحساب
      </VTab>
    </VTabs>

    <VWindow v-model="activeTab">
      <!-- ─── Tab: Overview ──────────────────────────────────────────── -->
      <VWindowItem value="overview">        <VRow>
          <!-- File Info -->
          <VCol cols="12" md="6">
            <VCard class="content-card h-100" elevation="0">
              <VCardTitle class="section-title pa-4 pb-2">
                <VIcon icon="tabler-info-circle" start color="primary" />
                بيانات الملف
              </VCardTitle>
              <VDivider />
              <VCardText class="pa-4">
                <VList density="compact" class="info-list">
                  <VListItem>
                    <template #prepend><VIcon icon="tabler-hash" size="16" color="medium-emphasis" /></template>
                    <VListItemTitle class="text-body-2"><strong>رقم الملف:</strong> {{ clientFile.file_number }}</VListItemTitle>
                  </VListItem>
                  <VListItem>
                    <template #prepend><VIcon icon="tabler-building" size="16" color="medium-emphasis" /></template>
                    <VListItemTitle class="text-body-2"><strong>العميل:</strong> {{ clientDisplayName }}</VListItemTitle>
                  </VListItem>
                  <VListItem v-if="clientFile.legal_entity">
                    <template #prepend><VIcon icon="tabler-scale" size="16" color="medium-emphasis" /></template>
                    <VListItemTitle class="text-body-2"><strong>الكيان القانونى:</strong> {{ clientFile.legal_entity }}</VListItemTitle>
                  </VListItem>
                  <VListItem v-if="clientFile.activity">
                    <template #prepend><VIcon icon="tabler-activity" size="16" color="medium-emphasis" /></template>
                    <VListItemTitle class="text-body-2"><strong>النشاط:</strong> {{ clientFile.activity }}</VListItemTitle>
                  </VListItem>
                  <VListItem v-if="clientFile.client_phone || clientFile.client?.phone">
                    <template #prepend><VIcon icon="tabler-phone" size="16" color="medium-emphasis" /></template>
                    <VListItemTitle class="text-body-2"><strong>الهاتف:</strong> {{ clientFile.client_phone || clientFile.client?.phone }}</VListItemTitle>
                  </VListItem>
                  <VListItem v-if="clientFile.notes">
                    <template #prepend><VIcon icon="tabler-notes" size="16" color="medium-emphasis" /></template>
                    <VListItemTitle class="text-body-2"><strong>ملاحظات:</strong> {{ clientFile.notes }}</VListItemTitle>
                  </VListItem>
                </VList>
              </VCardText>
            </VCard>
          </VCol>

          <!-- Honorarium -->
          <VCol cols="12" md="6">
            <VCard class="content-card h-100" elevation="0">
              <VCardTitle class="section-title pa-4 pb-2 d-flex align-center justify-space-between">
                <div>
                  <VIcon icon="tabler-star" start color="warning" />
                  الأتعاب (الربح)
                </div>
                <VBtn
                  v-if="canSetHonorarium"
                  size="small"
                  variant="tonal"
                  color="warning"
                  prepend-icon="tabler-edit"
                  @click="showHonorariumDialog = true"
                >
                  تحديد
                </VBtn>
              </VCardTitle>
              <VDivider />
              <VCardText class="pa-4">
                <div class="honorarium-amount-display mb-3">
                  <span class="text-h4 font-weight-bold text-warning">
                    {{ formatCurrency(clientFile.honorarium_amount ?? 0) }}
                  </span>
                </div>
                <VAlert v-if="!clientFile.honorarium_amount" type="warning" variant="tonal" density="compact" rounded="lg" icon="tabler-alert-triangle">
                  لم يتم تحديد الأتعاب بعد.
                  <template v-if="canSetHonorarium"> انقر «تحديد» لإضافتها.</template>
                </VAlert>
                <div v-if="clientFile.honorarium_set_by" class="text-caption text-medium-emphasis mt-2">
                  <VIcon icon="tabler-user-check" size="14" class="me-1" />
                  تم التحديد بواسطة: {{ clientFile.honorarium_set_by }}
                  <span v-if="clientFile.honorarium_set_at"> — {{ formatDate(clientFile.honorarium_set_at) }}</span>
                </div>
                <div v-if="clientFile.honorarium_notes" class="text-body-2 text-medium-emphasis mt-2">
                  {{ clientFile.honorarium_notes }}
                </div>

                <VDivider class="my-3" />

                <!-- Financial Summary -->
                <div class="financial-summary">
                  <div class="summary-row">
                    <span class="label">الرسوم من العهد</span>
                    <span class="value text-error">{{ formatCurrency(totalFeesFromCustodies ?? 0) }}</span>
                  </div>
                  <div class="summary-row">
                    <span class="label">مصروفات التشغيل</span>
                    <span class="value text-warning">{{ formatCurrency(totalExpensesFromCustodies ?? 0) }}</span>
                  </div>
                  <div class="summary-row">
                    <span class="label">الأتعاب</span>
                    <span class="value text-warning">{{ formatCurrency(clientFile.honorarium_amount ?? 0) }}</span>
                  </div>
                  <VDivider class="my-1" />
                  <div class="summary-row font-weight-bold">
                    <span class="label">إجمالي الفاتورة المتوقع</span>
                    <span class="value text-primary text-h6">
                      {{ formatCurrency((totalFeesFromCustodies ?? 0) + (clientFile.honorarium_amount ?? 0)) }}
                    </span>
                  </div>
                  <div class="summary-row mt-1">
                    <span class="label text-success">المحصّل</span>
                    <span class="value text-success font-weight-bold">{{ formatCurrency(paidTotal) }}</span>
                  </div>
                </div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>
      </VWindowItem>

      <!-- ─── Tab: Renewal ──────────────────────────────────────────── -->
      <VWindowItem value="renewal">
        <VRow>
          <!-- Renewal Status Card -->
          <VCol cols="12" md="5">
            <VCard class="content-card renewal-status-card h-100" elevation="0">
              <VCardTitle class="section-title pa-4 pb-2 d-flex align-center justify-space-between">
                <div>
                  <VIcon icon="tabler-calendar-event" start color="info" />
                  موعد التجديد
                </div>
                <VBtn
                  v-if="canEditFile"
                  size="small"
                  :color="renewal?.date ? 'info' : 'primary'"
                  variant="tonal"
                  :prepend-icon="renewal?.date ? 'tabler-edit' : 'tabler-calendar-plus'"
                  @click="() => {
                    renewalForm.renewal_date = renewal?.date ?? ''
                    renewalForm.renewal_title = renewal?.title ?? ''
                    renewalForm.renewal_notes = renewal?.notes ?? ''
                    showRenewalDialog = true
                  }"
                >
                  {{ renewal?.date ? 'تعديل' : 'تحديد الموعد' }}
                </VBtn>
              </VCardTitle>
              <VDivider />
              <VCardText class="pa-4">
                <!-- No date yet -->
                <div v-if="!renewal?.date" class="renewal-empty text-center py-6">
                  <VIcon icon="tabler-calendar-off" size="56" color="medium-emphasis" class="mb-3" />
                  <p class="text-h6 text-medium-emphasis mb-2">لم يُحدَّد موعد تجديد بعد</p>
                  <p class="text-body-2 text-medium-emphasis mb-4">حدّد موعداً ليظهر في التقويم ويُرسل إشعاراً تلقائياً</p>
                  <VBtn
                    v-if="canEditFile"
                    color="primary"
                    variant="elevated"
                    prepend-icon="tabler-calendar-plus"
                    @click="showRenewalDialog = true"
                  >
                    تحديد موعد التجديد
                  </VBtn>
                </div>

                <!-- Date set -->
                <template v-else>
                  <!-- Countdown ring -->
                  <div class="renewal-countdown-wrap text-center mb-4">
                    <div
                      class="renewal-ring"
                      :class="`ring-${renewalStatus?.color ?? 'success'}`"
                    >
                      <VIcon :icon="renewalStatus?.icon ?? 'tabler-calendar-check'" size="36" :color="renewalStatus?.color" class="mb-1" />
                      <div class="text-h4 font-weight-bold" :style="`color: rgb(var(--v-theme-${renewalStatus?.color ?? 'success'}))`">
                        {{ renewalStatus?.label }}
                      </div>
                    </div>
                  </div>

                  <VAlert
                    :type="(renewalStatus?.color as any) ?? 'success'"
                    variant="tonal"
                    density="comfortable"
                    rounded="lg"
                    class="mb-4"
                    :icon="renewalStatus?.icon"
                  >
                    <div class="d-flex align-center justify-space-between flex-wrap gap-2">
                      <div>
                        <div class="font-weight-bold">
                          {{ renewal.title || `تجديد ملف ${clientFile.file_number}` }}
                        </div>
                        <div class="text-body-2 mt-1">
                          <VIcon icon="tabler-calendar" size="14" class="me-1" />
                          {{ formatDate(renewal.date!) }}
                        </div>
                      </div>
                      <VChip :color="renewalStatus?.color" size="small" variant="elevated">
                        {{ renewalStatus?.label }}
                      </VChip>
                    </div>
                  </VAlert>

                  <VList density="compact" class="info-list">
                    <VListItem v-if="renewal.title">
                      <template #prepend><VIcon icon="tabler-tag" size="16" color="medium-emphasis" /></template>
                      <VListItemTitle class="text-body-2"><strong>العنوان:</strong> {{ renewal.title }}</VListItemTitle>
                    </VListItem>
                    <VListItem>
                      <template #prepend><VIcon icon="tabler-calendar-due" size="16" color="medium-emphasis" /></template>
                      <VListItemTitle class="text-body-2"><strong>التاريخ:</strong> {{ formatDate(renewal.date!) }}</VListItemTitle>
                    </VListItem>
                    <VListItem v-if="renewal.notes">
                      <template #prepend><VIcon icon="tabler-notes" size="16" color="medium-emphasis" /></template>
                      <VListItemTitle class="text-body-2"><strong>ملاحظات:</strong> {{ renewal.notes }}</VListItemTitle>
                    </VListItem>
                    <VListItem v-if="renewal.calendar_event_id">
                      <template #prepend><VIcon icon="tabler-calendar-check" size="16" color="success" /></template>
                      <VListItemTitle class="text-body-2 text-success">
                        <strong>التقويم:</strong> تم إضافة الحدث للتقويم
                        <a v-if="!tenantDeniesPath('/calendar')" href="/calendar" class="text-primary ms-1">عرض التقويم</a>
                      </VListItemTitle>
                    </VListItem>
                  </VList>

                  <div v-if="canEditFile" class="d-flex gap-2 mt-4">
                    <VBtn
                      variant="tonal"
                      color="info"
                      size="small"
                      prepend-icon="tabler-edit"
                      @click="() => {
                        renewalForm.renewal_date = renewal?.date ?? ''
                        renewalForm.renewal_title = renewal?.title ?? ''
                        renewalForm.renewal_notes = renewal?.notes ?? ''
                        showRenewalDialog = true
                      }"
                    >
                      تعديل
                    </VBtn>
                    <VBtn
                      variant="tonal"
                      color="error"
                      size="small"
                      prepend-icon="tabler-calendar-x"
                      @click="() => {
                        renewalForm.renewal_date = ''
                        renewalForm.renewal_title = ''
                        renewalForm.renewal_notes = ''
                        renewalForm.post(`/finance/client-files/${clientFile.id}/renewal`, { preserveScroll: true })
                      }"
                    >
                      إلغاء الموعد
                    </VBtn>
                  </div>
                </template>
              </VCardText>
            </VCard>
          </VCol>

          <!-- How it works card -->
          <VCol cols="12" md="7">
            <VCard class="content-card h-100" elevation="0">
              <VCardTitle class="section-title pa-4 pb-2">
                <VIcon icon="tabler-info-circle" start color="primary" />
                كيف يعمل نظام التجديد؟
              </VCardTitle>
              <VDivider />
              <VCardText class="pa-4">
                <VTimeline side="end" align="start" density="compact" truncate-line="start">
                  <VTimelineItem dot-color="primary" size="small">
                    <template #opposite>
                      <span class="text-caption font-weight-bold">الخطوة 1</span>
                    </template>
                    <div>
                      <p class="font-weight-bold mb-1">تحديد موعد التجديد</p>
                      <p class="text-body-2 text-medium-emphasis mb-0">اختر تاريخ التجديد وأضف عنواناً وملاحظات.</p>
                    </div>
                  </VTimelineItem>

                  <VTimelineItem dot-color="info" size="small">
                    <template #opposite>
                      <span class="text-caption font-weight-bold">الخطوة 2</span>
                    </template>
                    <div>
                      <p class="font-weight-bold mb-1">التقويم تلقائياً</p>
                      <p class="text-body-2 text-medium-emphasis mb-0">يُضاف الحدث للتقويم فوراً عند الحفظ ويظهر لجميع من لديهم صلاحية عرض التقويم.</p>
                    </div>
                  </VTimelineItem>

                  <VTimelineItem dot-color="warning" size="small">
                    <template #opposite>
                      <span class="text-caption font-weight-bold">الخطوة 3</span>
                    </template>
                    <div>
                      <p class="font-weight-bold mb-1">إشعار قبل 7 أيام</p>
                      <p class="text-body-2 text-medium-emphasis mb-0">يُرسَل إشعار تلقائي لجميع مستخدمي «ملفات العملاء» قبل أسبوع من الموعد.</p>
                    </div>
                  </VTimelineItem>

                  <VTimelineItem dot-color="error" size="small">
                    <template #opposite>
                      <span class="text-caption font-weight-bold">الخطوة 4</span>
                    </template>
                    <div>
                      <p class="font-weight-bold mb-1">إشعار يوم الاستحقاق</p>
                      <p class="text-body-2 text-medium-emphasis mb-0">إشعار إضافي في يوم التجديد للتذكير بالاتخاذ الإجراء اللازم.</p>
                    </div>
                  </VTimelineItem>

                  <VTimelineItem dot-color="success" size="small">
                    <template #opposite>
                      <span class="text-caption font-weight-bold">تحديث</span>
                    </template>
                    <div>
                      <p class="font-weight-bold mb-1">تغيير الموعد يُعيد الإشعارات</p>
                      <p class="text-body-2 text-medium-emphasis mb-0">أي تعديل على التاريخ يُعيد تعيين سجل الإشعارات ويُحدّث حدث التقويم تلقائياً.</p>
                    </div>
                  </VTimelineItem>
                </VTimeline>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>
      </VWindowItem>

      <!-- ─── Tab: Employees ─────────────────────────────────────────── -->
      <VWindowItem value="employees">
        <VCard class="content-card" elevation="0">
          <VCardTitle class="section-title pa-4 pb-2 d-flex align-center justify-space-between">
            <div>
              <VIcon icon="tabler-users" start color="primary" />
              الموظفون المعيّنون على الملف
            </div>
            <VBtn
              variant="tonal"
              color="primary"
              size="small"
              prepend-icon="tabler-plus"
              href="/custodies/create"
            >
              تعيين عهدة جديدة
            </VBtn>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-4">
            <VAlert v-if="!employeeSummary?.length" type="info" variant="tonal" density="compact" rounded="lg">
              لا يوجد موظفون معيّنون لهذا الملف بعد.
              <br>
              لتعيين موظف، أنشئ عهدة وارتبطها بهذا الملف.
            </VAlert>

            <VRow v-else>
              <VCol v-for="emp in employeeSummary" :key="emp.employee_id" cols="12" sm="6" lg="4">
                <VCard class="employee-card" elevation="0">
                  <VCardText class="pa-4">
                    <div class="d-flex align-center gap-3 mb-3">
                      <VAvatar color="primary" variant="tonal" size="40">
                        <VIcon icon="tabler-user" size="22" />
                      </VAvatar>
                      <div class="min-w-0">
                        <div class="font-weight-bold text-body-1 text-truncate">{{ emp.employee_name }}</div>
                        <div class="text-caption text-medium-emphasis text-truncate">{{ emp.employee_email }}</div>
                      </div>
                    </div>

                    <VDivider class="mb-3" />

                    <div class="employee-stats">
                      <div class="stat-row">
                        <span class="stat-label">عدد العهد</span>
                        <VChip size="x-small" color="info">{{ emp.custodies_count }}</VChip>
                      </div>
                      <div class="stat-row">
                        <span class="stat-label">الرسوم</span>
                        <span class="text-error font-weight-medium text-body-2">{{ formatCurrency(emp.total_fees) }}</span>
                      </div>
                      <div class="stat-row">
                        <span class="stat-label">مصروفات</span>
                        <span class="text-warning font-weight-medium text-body-2">{{ formatCurrency(emp.total_expenses) }}</span>
                      </div>
                      <VDivider class="my-1" />
                      <div class="stat-row font-weight-bold">
                        <span class="stat-label">الإجمالي</span>
                        <span class="text-primary font-weight-bold">{{ formatCurrency(emp.total_fees + emp.total_expenses) }}</span>
                      </div>
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Total row -->
            <VCard v-if="employeeSummary?.length" class="mt-4 totals-summary-card" color="primary" variant="tonal" elevation="0">
              <VCardText class="pa-4">
                <VRow align="center">
                  <VCol cols="12" sm="4" class="text-center">
                    <div class="text-caption text-medium-emphasis">إجمالي الرسوم</div>
                    <div class="text-h6 font-weight-bold text-error">{{ formatCurrency(totalFeesFromCustodies ?? 0) }}</div>
                  </VCol>
                  <VCol cols="12" sm="4" class="text-center">
                    <div class="text-caption text-medium-emphasis">إجمالي المصروفات</div>
                    <div class="text-h6 font-weight-bold text-warning">{{ formatCurrency(totalExpensesFromCustodies ?? 0) }}</div>
                  </VCol>
                  <VCol cols="12" sm="4" class="text-center">
                    <div class="text-caption text-medium-emphasis">الإجمالي الكلي</div>
                    <div class="text-h5 font-weight-bold text-primary">
                      {{ formatCurrency((totalFeesFromCustodies ?? 0) + (totalExpensesFromCustodies ?? 0)) }}
                    </div>
                  </VCol>
                </VRow>
              </VCardText>
            </VCard>
          </VCardText>
        </VCard>
      </VWindowItem>

      <!-- ─── Tab: Invoices ──────────────────────────────────────────── -->
      <VWindowItem value="invoices">
        <!-- Profitability Summary Row -->
        <VRow v-if="profitability" class="mb-4">
          <VCol cols="6" sm="3">
            <VCard class="profit-stat-card" elevation="0">
              <VCardText class="pa-3 text-center">
                <VIcon icon="tabler-file-invoice" size="22" color="primary" class="mb-1" />
                <div class="text-h6 font-weight-bold text-primary">{{ formatCurrency(profitability.total_billed) }}</div>
                <div class="text-caption text-medium-emphasis">إجمالي مُفوتَر</div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol cols="6" sm="3">
            <VCard class="profit-stat-card" elevation="0" color="success" variant="tonal">
              <VCardText class="pa-3 text-center">
                <VIcon icon="tabler-check-circle" size="22" color="success" class="mb-1" />
                <div class="text-h6 font-weight-bold text-success">{{ formatCurrency(profitability.total_collected) }}</div>
                <div class="text-caption">محصّل</div>
                <VProgressLinear
                  :model-value="profitability.collection_rate"
                  color="success" height="4" rounded
                  class="mt-1"
                />
                <div class="text-caption text-success">{{ profitability.collection_rate }}%</div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol cols="6" sm="3">
            <VCard class="profit-stat-card" elevation="0" color="error" variant="tonal">
              <VCardText class="pa-3 text-center">
                <VIcon icon="tabler-clock" size="22" color="error" class="mb-1" />
                <div class="text-h6 font-weight-bold text-error">{{ formatCurrency(profitability.total_remaining) }}</div>
                <div class="text-caption">باقي على العميل</div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol cols="6" sm="3">
            <VCard class="profit-stat-card" elevation="0" :color="profitability.net_profit >= 0 ? 'success' : 'error'" variant="tonal">
              <VCardText class="pa-3 text-center">
                <VIcon :icon="profitability.net_profit >= 0 ? 'tabler-trending-up' : 'tabler-trending-down'" size="22" :color="profitability.net_profit >= 0 ? 'success' : 'error'" class="mb-1" />
                <div class="text-h6 font-weight-bold" :class="profitability.net_profit >= 0 ? 'text-success' : 'text-error'">{{ formatCurrency(profitability.net_profit) }}</div>
                <div class="text-caption">صافي الربح</div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>

        <VCard class="content-card" elevation="0">
          <VCardTitle class="section-title pa-4 pb-2 d-flex align-center justify-space-between">
            <div>
              <VIcon icon="tabler-file-invoice" start color="success" />
              فواتير الملف
            </div>
            <div class="d-flex gap-2">
              <VBtn
                size="small"
                variant="tonal"
                color="info"
                prepend-icon="tabler-external-link"
                :href="`/finance/client-files/${clientFile.id}/invoices`"
              >
                إدارة الدفعات
              </VBtn>
              <VBtn
                v-if="canCreateInvoice"
                color="primary"
                variant="elevated"
                size="small"
                prepend-icon="tabler-plus"
                :href="`/finance/client-files/${clientFile.id}/invoices/create`"
              >
                فاتورة جديدة
              </VBtn>
            </div>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-4">
            <VAlert v-if="!invoices?.length" type="info" variant="tonal" density="compact" rounded="lg">
              لا توجد فواتير لهذا الملف بعد.
            </VAlert>

            <!-- Invoice cards with payment progress -->
            <div v-else class="invoice-cards-list">
              <VCard
                v-for="inv in invoices"
                :key="inv.id"
                class="invoice-item-card mb-3"
                elevation="0"
              >
                <VCardText class="pa-4">
                  <div class="d-flex align-start justify-space-between flex-wrap gap-2 mb-3">
                    <div class="d-flex align-center gap-2">
                      <VAvatar :color="inv.status_color" variant="tonal" size="36" rounded="lg">
                        <VIcon icon="tabler-file-invoice" size="18" />
                      </VAvatar>
                      <div>
                        <div class="font-weight-bold text-body-1 text-primary">{{ inv.invoice_number }}</div>
                        <div class="text-caption text-medium-emphasis">{{ inv.invoice_date ? formatDate(inv.invoice_date) : '—' }}</div>
                      </div>
                    </div>
                    <div class="d-flex align-center gap-2">
                      <VChip size="small" :color="inv.status_color" variant="tonal">{{ inv.status_label }}</VChip>
                      <VBtn
                        v-if="canEditFile"
                        icon size="x-small" variant="text" color="error"
                        :loading="deletingInvoiceId === inv.id"
                        @click="deleteInvoice(inv.id)"
                      >
                        <VIcon icon="tabler-trash" size="15" />
                      </VBtn>
                    </div>
                  </div>

                  <!-- Amounts row -->
                  <VRow dense class="mb-3">
                    <VCol cols="6" sm="3">
                      <div class="text-caption text-medium-emphasis">الرسوم</div>
                      <div class="text-body-2 font-weight-bold text-error">{{ formatCurrency(inv.fees_total) }}</div>
                    </VCol>
                    <VCol cols="6" sm="3">
                      <div class="text-caption text-medium-emphasis">الأتعاب</div>
                      <div class="text-body-2 font-weight-bold text-warning">{{ formatCurrency(inv.honorarium_total) }}</div>
                    </VCol>
                    <VCol cols="6" sm="3">
                      <div class="text-caption text-medium-emphasis">الإجمالي</div>
                      <div class="text-body-2 font-weight-bold">{{ formatCurrency(inv.total_amount) }}</div>
                    </VCol>
                    <VCol cols="6" sm="3">
                      <div class="text-caption text-medium-emphasis">منشئ</div>
                      <div class="text-caption">{{ inv.created_by_name }}</div>
                    </VCol>
                  </VRow>

                  <!-- Payment progress -->
                  <div class="payment-progress-section pa-3 rounded-lg">
                    <div class="d-flex justify-space-between align-center mb-1">
                      <span class="text-caption font-weight-bold">تقدم التحصيل</span>
                      <span class="text-caption font-weight-bold text-success">{{ inv.payment_percent }}%</span>
                    </div>
                    <VProgressLinear
                      :model-value="inv.payment_percent"
                      :color="inv.payment_percent >= 100 ? 'success' : inv.payment_percent > 0 ? 'warning' : 'error'"
                      height="8"
                      rounded
                      class="mb-2"
                    />
                    <div class="d-flex justify-space-between flex-wrap gap-2">
                      <div class="text-caption">
                        <VIcon icon="tabler-check-circle" size="13" color="success" class="me-1" />
                        محصّل: <strong class="text-success">{{ formatCurrency(inv.paid_amount) }}</strong>
                      </div>
                      <div v-if="inv.remaining_amount > 0" class="text-caption">
                        <VIcon icon="tabler-clock" size="13" color="error" class="me-1" />
                        باقي: <strong class="text-error">{{ formatCurrency(inv.remaining_amount) }}</strong>
                      </div>
                      <div class="text-caption text-medium-emphasis">
                        <VIcon icon="tabler-receipt" size="13" class="me-1" />
                        {{ inv.payments_count }} دفعة
                      </div>
                    </div>
                  </div>
                </VCardText>
              </VCard>
            </div>
          </VCardText>
        </VCard>
      </VWindowItem>

      <!-- ─── Tab: كشف الحساب الموحّد ──────────────────────────────────── -->
      <VWindowItem value="entries">

        <!-- Summary Cards -->
        <VRow v-if="clientStatement" class="mb-4">
          <VCol cols="6" sm="3">
            <VCard class="stat-card" elevation="0">
              <VCardText class="pa-3 text-center">
                <VIcon icon="tabler-file-invoice" size="22" color="primary" class="mb-1" />
                <div class="text-h6 font-weight-bold text-primary">{{ formatCurrency(clientStatement.total_billed) }}</div>
                <div class="text-caption text-medium-emphasis">إجمالي الفواتير</div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol cols="6" sm="3">
            <VCard class="stat-card" elevation="0" color="success" variant="tonal">
              <VCardText class="pa-3 text-center">
                <VIcon icon="tabler-check-circle" size="22" color="success" class="mb-1" />
                <div class="text-h6 font-weight-bold text-success">{{ formatCurrency(clientStatement.total_paid) }}</div>
                <div class="text-caption">المدفوع</div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol cols="6" sm="3">
            <VCard class="stat-card" elevation="0" :color="clientStatement.total_remaining > 0 ? 'error' : 'success'" variant="tonal">
              <VCardText class="pa-3 text-center">
                <VIcon :icon="clientStatement.total_remaining > 0 ? 'tabler-clock' : 'tabler-check'" size="22" :color="clientStatement.total_remaining > 0 ? 'error' : 'success'" class="mb-1" />
                <div class="text-h6 font-weight-bold" :class="clientStatement.total_remaining > 0 ? 'text-error' : 'text-success'">
                  {{ formatCurrency(clientStatement.total_remaining) }}
                </div>
                <div class="text-caption">المتبقي على العميل</div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol cols="6" sm="3">
            <VCard class="stat-card" elevation="0">
              <VCardText class="pa-3 text-center">
                <VIcon icon="tabler-receipt" size="22" color="info" class="mb-1" />
                <div class="d-flex justify-center gap-2 flex-wrap">
                  <VChip size="x-small" color="success">{{ clientStatement.paid_invoices }} مدفوعة</VChip>
                  <VChip v-if="clientStatement.partial_invoices" size="x-small" color="orange">{{ clientStatement.partial_invoices }} جزئي</VChip>
                  <VChip v-if="clientStatement.unpaid_invoices" size="x-small" color="error">{{ clientStatement.unpaid_invoices }} معلقة</VChip>
                </div>
                <div class="text-caption text-medium-emphasis mt-1">{{ clientStatement.invoices_count }} فاتورة</div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>

        <!-- Tabs inside: Unified Statement | Manual Entries -->
        <VCard class="content-card" elevation="0">
          <VCardTitle class="section-title pa-4 pb-0 d-flex align-center justify-space-between">
            <div>
              <VIcon icon="tabler-table" start color="info" />
              كشف الحساب الشامل
            </div>
            <VBtn variant="tonal" color="info" size="small" prepend-icon="tabler-plus" @click="showAddEntry = true">
              إضافة حركة يدوية
            </VBtn>
          </VCardTitle>

          <VTabs v-model="activeStatementTab" density="compact" class="px-4 mt-2">
            <VTab value="unified">
              <VIcon icon="tabler-list-details" start size="16" />
              كشف الفواتير والدفعات
            </VTab>
            <VTab value="manual">
              <VIcon icon="tabler-pencil" start size="16" />
              حركات يدوية
              <VBadge v-if="entriesWithBalance.length" :content="entriesWithBalance.length" color="info" inline class="ms-1" />
            </VTab>
          </VTabs>
          <VDivider />

          <VWindow v-model="activeStatementTab">

            <!-- ── كشف الفواتير والدفعات الموحّد ── -->
            <VWindowItem value="unified">
              <VCardText class="pa-4">
                <VAlert v-if="!clientStatement?.lines?.length" type="info" variant="tonal" density="compact" rounded="lg" class="mb-3">
                  لم تُصدَر فواتير بعد. أنشئ فاتورة من تبويب «الفواتير».
                </VAlert>
                <div v-else class="statement-table-wrap rounded-lg overflow-hidden">
                  <VTable density="compact" class="statement-table">
                    <thead>
                      <tr>
                        <th>التاريخ</th>
                        <th>المرجع</th>
                        <th>البيان</th>
                        <th class="text-end">مدين (فاتورة)</th>
                        <th class="text-end">دائن (دفعة)</th>
                        <th class="text-end">الرصيد</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="(line, idx) in clientStatement.lines"
                        :key="idx"
                        :class="line.type === 'payment' ? 'payment-line' : 'invoice-line'"
                      >
                        <td class="text-caption">{{ line.date ? formatDate(line.date) : '—' }}</td>
                        <td>
                          <div class="d-flex align-center gap-1">
                            <VIcon :icon="line.type === 'invoice' ? 'tabler-file-invoice' : 'tabler-cash'" size="14" :color="line.type === 'invoice' ? 'primary' : 'success'" />
                            <span class="text-caption font-weight-bold" :class="line.type === 'invoice' ? 'text-primary' : 'text-success'">
                              {{ line.reference }}
                            </span>
                          </div>
                        </td>
                        <td class="text-caption">{{ line.description }}</td>
                        <td class="text-end">
                          <span v-if="line.debit > 0" class="text-error font-weight-bold text-body-2">
                            {{ formatCurrency(line.debit) }}
                          </span>
                          <span v-else class="text-caption text-medium-emphasis">—</span>
                        </td>
                        <td class="text-end">
                          <span v-if="line.credit > 0" class="text-success font-weight-bold text-body-2">
                            {{ formatCurrency(line.credit) }}
                          </span>
                          <span v-else class="text-caption text-medium-emphasis">—</span>
                        </td>
                        <td class="text-end font-weight-bold" :class="line.balance > 0 ? 'text-error' : line.balance < 0 ? 'text-success' : 'text-success'">
                          {{ formatCurrency(line.balance) }}
                        </td>
                      </tr>
                    </tbody>
                    <tfoot>
                      <tr class="statement-total-row">
                        <td colspan="3" class="font-weight-bold">الإجمالي</td>
                        <td class="text-end text-error font-weight-bold">{{ formatCurrency(clientStatement?.total_billed ?? 0) }}</td>
                        <td class="text-end text-success font-weight-bold">{{ formatCurrency(clientStatement?.total_paid ?? 0) }}</td>
                        <td class="text-end font-weight-bold" :class="(clientStatement?.total_remaining ?? 0) > 0 ? 'text-error' : 'text-success'">
                          {{ formatCurrency(clientStatement?.total_remaining ?? 0) }}
                        </td>
                      </tr>
                    </tfoot>
                  </VTable>
                </div>

                <!-- Closing balance banner -->
                <div v-if="(clientStatement?.total_remaining ?? 0) !== null" class="d-flex justify-end mt-4">
                  <VCard
                    :color="(clientStatement?.total_remaining ?? 0) > 0 ? 'error' : 'success'"
                    variant="tonal" elevation="0" rounded="lg" class="closing-banner pa-4"
                  >
                    <div class="d-flex align-center gap-3">
                      <VIcon :icon="(clientStatement?.total_remaining ?? 0) > 0 ? 'tabler-clock' : 'tabler-check-circle'" size="28" />
                      <div>
                        <div class="text-caption font-weight-bold">
                          {{ (clientStatement?.total_remaining ?? 0) > 0 ? 'المبلغ المتبقي على العميل' : 'تم التسديد بالكامل' }}
                        </div>
                        <div class="text-h5 font-weight-bold">
                          {{ formatCurrency(clientStatement?.total_remaining ?? 0) }}
                        </div>
                      </div>
                    </div>
                  </VCard>
                </div>
              </VCardText>
            </VWindowItem>

            <!-- ── حركات يدوية (التسوية القديمة) ── -->
            <VWindowItem value="manual">
              <VCardText class="pa-4">
                <VAlert type="info" variant="tonal" density="compact" rounded="lg" class="mb-3" icon="tabler-info-circle">
                  هذه حركات التسوية اليدوية — مستقلة عن نظام الفواتير الرسمي.
                </VAlert>
                <p class="text-body-2 text-primary font-weight-bold mb-3">
                  المعادلة: أتعاب + رسوم - الدفعة = الرصيد
                </p>
                <div class="settlement-table-wrap rounded-lg overflow-hidden mb-4">
                  <VTable density="comfortable">
                    <thead>
                      <tr>
                        <th>التاريخ</th>
                        <th>بيان الأعمال</th>
                        <th class="text-end">رسوم</th>
                        <th class="text-end">أتعاب</th>
                        <th class="text-end">الدفعات</th>
                        <th class="text-end">الرصيد</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-if="!entriesWithBalance.length">
                        <td colspan="6" class="text-center text-medium-emphasis pa-6">لا توجد حركات يدوية بعد</td>
                      </tr>
                      <tr v-for="e in entriesWithBalance" :key="e.id">
                        <td class="text-caption">{{ formatDate(e.entry_date) }}</td>
                        <td class="text-body-2">{{ e.description }}</td>
                        <td class="text-end text-error font-weight-medium">{{ formatCurrency(e.charges) }}</td>
                        <td class="text-end text-error font-weight-medium">{{ formatCurrency(e.fees) }}</td>
                        <td class="text-end text-success font-weight-medium">{{ formatCurrency(e.payment) }}</td>
                        <td class="text-end font-weight-bold" :class="e.balance >= 0 ? 'text-error' : 'text-success'">{{ formatCurrency(e.balance) }}</td>
                      </tr>
                    </tbody>
                  </VTable>
                </div>
                <div class="d-flex justify-end">
                  <div class="closing-balance-box pa-4 rounded-lg">
                    <span class="text-body-1 font-weight-bold text-primary">الرصيد النهائي:</span>
                    <span class="text-h5 font-weight-bold ms-2" :class="runningBalance >= 0 ? 'text-error' : 'text-success'">
                      {{ formatCurrency(runningBalance) }}
                    </span>
                  </div>
                </div>
              </VCardText>
            </VWindowItem>

          </VWindow>
        </VCard>
      </VWindowItem>
    </VWindow>

    <!-- ─── Add Entry Dialog ──────────────────────────────────────────── -->
    <VDialog v-model="showAddEntry" max-width="600" persistent>
      <VCard>
        <VCardTitle class="d-flex align-center gap-2 pa-4">
          <VIcon icon="tabler-plus" color="info" />
          إضافة حركة تسوية
        </VCardTitle>
        <VDivider />
        <VCardText class="pa-4">
          <VRow>
            <VCol cols="12" sm="6">
              <AppDateTimePicker v-model="entryForm.entry_date" label="التاريخ *" />
            </VCol>
            <VCol cols="12">
              <AppTextField v-model="entryForm.description" label="بيان الاعمال *" placeholder="وصف الخدمة أو الحركة" />
            </VCol>
            <VCol cols="12" sm="4">
              <AppTextField v-model.number="entryForm.fees" label="اتعاب *" type="number" min="0" step="0.01" />
            </VCol>
            <VCol cols="12" sm="4">
              <AppTextField v-model.number="entryForm.charges" label="رسوم *" type="number" min="0" step="0.01" />
            </VCol>
            <VCol cols="12" sm="4">
              <AppTextField v-model.number="entryForm.payment" label="الدفعات *" type="number" min="0" step="0.01" />
            </VCol>
            <VCol cols="12">
              <AppTextarea v-model="entryForm.notes" label="ملاحظات" rows="2" />
            </VCol>
          </VRow>
        </VCardText>
        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn variant="text" @click="showAddEntry = false">إلغاء</VBtn>
          <VBtn color="primary" :loading="entryForm.processing" @click="submitEntry">إضافة</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- ─── Honorarium Dialog ─────────────────────────────────────────── -->
    <VDialog v-model="showHonorariumDialog" max-width="480" persistent>
      <VCard>
        <VCardTitle class="d-flex align-center gap-2 pa-4">
          <VIcon icon="tabler-star" color="warning" />
          تحديد الأتعاب
        </VCardTitle>
        <VDivider />
        <VCardText class="pa-4">
          <VAlert type="warning" variant="tonal" density="compact" rounded="lg" class="mb-4">
            الأتعاب هي الربح الذي تحصّله الشركة، وتظهر في الفواتير الصادرة للعميل.
          </VAlert>
          <AppTextField
            v-model.number="honorariumForm.honorarium_amount"
            label="مبلغ الأتعاب *"
            type="number"
            min="0"
            step="0.01"
            suffix="ج.م"
            :error-messages="honorariumForm.errors.honorarium_amount"
          />
          <AppTextarea
            v-model="honorariumForm.honorarium_notes"
            label="ملاحظات الأتعاب"
            rows="2"
            class="mt-3"
          />
        </VCardText>
        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn variant="text" @click="showHonorariumDialog = false">إلغاء</VBtn>
          <VBtn color="warning" :loading="honorariumForm.processing" @click="submitHonorarium">حفظ</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- ─── Renewal Dialog ────────────────────────────────────────────── -->
    <VDialog v-model="showRenewalDialog" max-width="520" persistent>
      <VCard>
        <VCardTitle class="d-flex align-center gap-2 pa-4">
          <VIcon icon="tabler-calendar-event" color="info" />
          {{ renewal?.date ? 'تعديل موعد التجديد' : 'تحديد موعد تجديد الملف' }}
        </VCardTitle>
        <VDivider />
        <VCardText class="pa-4">
          <VAlert type="info" variant="tonal" density="compact" rounded="lg" class="mb-4">
            <div class="text-body-2">
              سيُضاف الموعد تلقائياً للتقويم ويُرسَل إشعار لكل مستخدمي الملفات قبل <strong>7 أيام</strong> ويوم الاستحقاق.
            </div>
          </VAlert>

          <VRow>
            <VCol cols="12">
              <AppDateTimePicker
                v-model="renewalForm.renewal_date"
                label="تاريخ التجديد *"
                :min="new Date().toLocaleDateString('en-CA')"
                :error-messages="renewalForm.errors.renewal_date"
              />
            </VCol>
            <VCol cols="12">
              <AppTextField
                v-model="renewalForm.renewal_title"
                label="عنوان الحدث في التقويم"
                :placeholder="`تجديد ملف ${clientFile.file_number} — ${clientDisplayName}`"
                :error-messages="renewalForm.errors.renewal_title"
                hint="اتركه فارغاً لاستخدام العنوان الافتراضي"
                persistent-hint
              />
            </VCol>
            <VCol cols="12">
              <AppTextarea
                v-model="renewalForm.renewal_notes"
                label="ملاحظات التجديد"
                rows="3"
                placeholder="أي تعليمات أو معلومات تخص هذا التجديد..."
                :error-messages="renewalForm.errors.renewal_notes"
              />
            </VCol>
          </VRow>

          <!-- Preview -->
          <VAlert
            v-if="renewalForm.renewal_date"
            type="success"
            variant="tonal"
            density="compact"
            rounded="lg"
            class="mt-3"
            icon="tabler-calendar-check"
          >
            سيظهر في التقويم بتاريخ:
            <strong>{{ renewalForm.renewal_date }}</strong>
            <template v-if="renewalForm.renewal_title"> — {{ renewalForm.renewal_title }}</template>
          </VAlert>
        </VCardText>
        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn variant="text" @click="showRenewalDialog = false">إلغاء</VBtn>
          <VBtn
            color="info"
            :loading="renewalForm.processing"
            :disabled="!renewalForm.renewal_date"
            prepend-icon="tabler-device-floppy"
            @click="submitRenewal"
          >
            حفظ وإضافة للتقويم
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style lang="scss" scoped>
.client-file-show {
  padding: 12px;
  max-width: 100%;

  @media (min-width: 600px) { padding: 16px; }
  @media (min-width: 960px) {
    padding: 20px;
    max-width: min(1200px, var(--app-content-max-width, 100%));
    margin-inline: auto;
  }
}

.header-card,
.content-card,
.stat-card,
.employee-card {
  border: 1px solid rgba(var(--v-border-color), 0.2);
  border-radius: 14px !important;
}

.header-card {
  background: linear-gradient(135deg,
    rgba(var(--v-theme-primary), 0.06) 0%,
    rgba(var(--v-theme-surface), 1) 60%
  );
}

.stat-card {
  transition: transform 0.2s, box-shadow 0.2s;
  &:hover { transform: translateY(-2px); box-shadow: 0 4px 16px rgba(0,0,0,0.08) !important; }
}

.tabs-bar {
  border-bottom: 1px solid rgba(var(--v-border-color), 0.15);
}

.section-title {
  font-size: 0.9rem;
  font-weight: 700;
}

.info-list :deep(.v-list-item) {
  padding-inline: 0;
  min-height: 32px;
}

.honorarium-amount-display {
  padding: 12px;
  background: rgba(var(--v-theme-warning), 0.06);
  border-radius: 10px;
  border: 1px solid rgba(var(--v-theme-warning), 0.2);
}

.financial-summary {
  .summary-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 4px 0;
    .label { color: rgba(var(--v-theme-on-surface), 0.65); font-size: 0.875rem; }
    .value { font-size: 0.875rem; }
  }
}

.employee-card {
  transition: box-shadow 0.2s;
  &:hover { box-shadow: 0 2px 12px rgba(0,0,0,0.08) !important; }

  .employee-stats {
    .stat-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 3px 0;
      .stat-label { font-size: 0.8rem; color: rgba(var(--v-theme-on-surface), 0.6); }
    }
  }
}

.totals-summary-card { border-radius: 12px !important; }

.invoices-table-wrap {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.invoices-table :deep(thead tr) { background: rgba(var(--v-theme-success), 0.07); }
.invoices-table :deep(thead th) { font-weight: 700; color: rgba(var(--v-theme-on-surface), 0.8); }
.invoices-table :deep(tbody td), .invoices-table :deep(thead th), .invoices-table :deep(tfoot td) {
  text-align: right;
}
.invoices-table :deep(tbody tr:nth-child(even)) { background: rgba(var(--v-theme-surface-variant), 0.15); }
.invoices-total-row { background: rgba(var(--v-theme-primary), 0.05) !important; font-weight: bold; }

.settlement-table-wrap {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  :deep(thead tr) { background: rgba(var(--v-theme-primary), 0.08); }
  :deep(thead th) { font-weight: 700; color: rgb(var(--v-theme-primary)); text-align: right; }
  :deep(tbody td) { text-align: right; }
  :deep(tbody tr:nth-child(even)) { background: rgba(var(--v-theme-surface-variant), 0.2); }
}

.closing-balance-box {
  background: rgba(var(--v-theme-primary), 0.08);
  border: 2px solid rgb(var(--v-theme-primary));
}

// ── Invoices tab ─────────────────────────────────────────────────
.profit-stat-card {
  border: 1px solid rgba(var(--v-border-color), 0.18);
  border-radius: 12px !important;
}

.invoice-item-card {
  border: 1px solid rgba(var(--v-border-color), 0.18);
  border-radius: 12px !important;
  transition: box-shadow 0.2s;
  &:hover { box-shadow: 0 2px 12px rgba(0,0,0,0.07) !important; }
}

.payment-progress-section {
  background: rgba(var(--v-theme-surface-variant), 0.12);
  border: 1px solid rgba(var(--v-border-color), 0.1);
}

// ── Renewal ──────────────────────────────────────────────────────────
.renewal-status-card { overflow: visible !important; }

// ── Unified client statement ─────────────────────────────────────────
.statement-table-wrap {
  border: 1px solid rgba(var(--v-border-color), 0.18);
  border-radius: 10px;
  overflow: hidden;
}

.statement-table {
  :deep(thead tr) { background: rgba(var(--v-theme-primary), 0.07); }
  :deep(thead th) { font-weight: 700; font-size: 0.8rem; }
  :deep(tbody td) { font-size: 0.82rem; }
  :deep(.invoice-line) { background: rgba(var(--v-theme-primary), 0.02); }
  :deep(.payment-line) { background: rgba(var(--v-theme-success), 0.03); }
  :deep(.payment-line:hover) { background: rgba(var(--v-theme-success), 0.07) !important; }
  :deep(.invoice-line:hover) { background: rgba(var(--v-theme-primary), 0.06) !important; }
}

.statement-total-row {
  background: rgba(var(--v-theme-primary), 0.06) !important;
  border-top: 2px solid rgba(var(--v-theme-primary), 0.2);
}

.closing-banner {
  min-width: 260px;
  border: 2px solid currentColor;
}
.renewal-countdown-wrap {
  display: flex;
  justify-content: center;
}

.renewal-ring {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  width: 160px;
  height: 160px;
  border-radius: 50%;
  border-width: 4px;
  border-style: solid;
  padding: 16px;

  &.ring-success { border-color: rgba(var(--v-theme-success), 0.6); background: rgba(var(--v-theme-success), 0.06); }
  &.ring-info    { border-color: rgba(var(--v-theme-info), 0.6);    background: rgba(var(--v-theme-info), 0.06); }
  &.ring-warning { border-color: rgba(var(--v-theme-warning), 0.6); background: rgba(var(--v-theme-warning), 0.06); }
  &.ring-error   { border-color: rgba(var(--v-theme-error), 0.6);   background: rgba(var(--v-theme-error), 0.06); }
}

.renewal-empty { opacity: 0.9; }
</style>
