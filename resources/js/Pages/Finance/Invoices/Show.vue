<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { formatDate } from '@/utils/date'
import { openExportInNewTab } from '@/utils/listExport'
import { useDialog } from '@/composables/useDialog'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { paymentMethodLabel } from '@/constants/paymentMethods'

const props = defineProps<{
  invoice: {
    id: number
    invoice_number: string
    client_id: number | null
    client_name: string
    client_email: string | null
    client_phone: string | null
    client_address: string | null
    is_tax_invoice: boolean
    client_tax_number: string | null
    client_commercial_register: string | null
    retention_percent: number
    retention_amount: number
    contract_id: number | null
    contract_number: string | null
    contract_subject: string | null
    project_id: number | null
    project_code: string | null
    project_name: string | null
    items: Array<{ description: string; details?: string | null; quantity: number; rate: number; amount: number }>
    subtotal: number
    tax_rate: number
    tax_amount: number
    total: number
    credit_notes: Array<{ number: string; amount: number }>
    paid: number
    payments: Array<{ id: number; number: string; amount: number; date: string | null; payment_method: string | null }>
    amount_due: number
    currency: string
    exchange_rate: number
    status: string
    status_label: string
    invoice_date: string
    due_date: string | null
    paid_date: string | null
    description: string | null
    notes: string | null
    created_at: string
    created_at_formatted: string
    creator_name?: string | null
    is_overdue?: boolean
    overdue_days?: number
    attachments?: Array<{
      id: number
      original_filename: string
      file_size: number
      mime_type: string
      view_url: string
      download_url: string
    }>
  }
  can?: {
    edit?: boolean
    delete?: boolean
    export?: boolean
  }
}>()

const { showConfirmDelete } = useDialog()

/** صلاحيات الواجهة من الباك إند — لا أزرار وهمية لمن لا يملك الصلاحية */
const canEdit = computed(() => props.can?.edit === true)
const canDelete = computed(() => props.can?.delete === true)
const canExport = computed(() => props.can?.export !== false)

const isOverdue = computed(() => props.invoice.is_overdue === true)
const overdueDays = computed(() => props.invoice.overdue_days ?? 0)
const isPaid = computed(() => props.invoice.status === 'paid')

const attachmentsList = computed(() => props.invoice.attachments ?? [])

const isUploadDialogVisible = ref(false)
const attachmentForm = useForm({ file: null as File | null })

const uploadUrl = () => `/finance/invoices/${props.invoice.id}/attachments`

function submitAttachment() {
  let file = attachmentForm.file
  if (Array.isArray(file))
    file = file[0]
  if (!file)
    return
  attachmentForm.file = file
  attachmentForm.post(uploadUrl(), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      isUploadDialogVisible.value = false
      attachmentForm.reset()
      router.reload()
    },
  })
}

async function deleteAttachment(attachmentId: number) {
  if (!(await showConfirmDelete('حذف هذا المرفق؟')))
    return
  router.delete(`/finance/invoices/${props.invoice.id}/attachments/${attachmentId}`, {
    preserveScroll: true,
    onSuccess: () => router.reload(),
  })
}

const isImage = (mime: string) => mime?.startsWith('image/')
const isPdf = (mime: string) => mime === 'application/pdf'

const showPreview = ref(false)
const previewAtt = ref<{ view_url: string; mime_type: string; original_filename: string } | null>(null)
function openPreview(att: { view_url: string; mime_type: string; original_filename: string }) {
  previewAtt.value = att
  showPreview.value = true
}

function formatCurrency(amount: number, currency: string = 'EGP') {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
  }).format(amount)
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    draft: 'secondary',
    sent: 'info',
    paid: 'success',
    partially_paid: 'warning',
    overdue: 'error',
    cancelled: 'default',
  }
  return colors[status] || 'default'
}

async function deleteInvoice() {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه الفاتورة؟')) {
    router.delete(`/finance/invoices/${props.invoice.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.visit('/finance/invoices')
      },
    })
  }
}

function downloadPdf() {
  openExportInNewTab(`/finance/invoices/${props.invoice.id}/export`, {})
}

function openPrintView() {
  openExportInNewTab(`/finance/invoices/${props.invoice.id}/export`, {
    format: 'print',
    autoprint: 1,
  })
}
</script>

<template>
  <Head :title="`فاتورة ${invoice.invoice_number}`" />

  <div class="premium-page-container show-page-layout invoice-show-page" dir="rtl">
    <!-- Page header -->
    <div class="page-header-wrapper mb-6">
      <VCard class="glass-card premium-header-card">
        <VCardText class="pa-6">
          <div class="d-flex align-center justify-space-between flex-wrap gap-4">
            <div class="d-flex align-center gap-4">
              <VBtn
                icon
                variant="tonal"
                color="secondary"
                size="large"
                class="premium-back-btn"
                @click="router.visit('/finance/invoices')"
              >
                <VIcon icon="tabler-arrow-right" size="24" />
              </VBtn>
              <div class="stat-icon-wrapper secondary-gradient">
                <VIcon icon="tabler-file-invoice" size="32" />
              </div>
              <div>
                <div class="d-flex align-center gap-2 mb-1">
                  <h1 class="text-h3 font-weight-bold">
                    {{ invoice.invoice_number }}
                  </h1>
                  <VChip
                    :color="getStatusColor(invoice.status)"
                    size="small"
                    variant="elevated"
                    class="status-chip-bold"
                  >
                    {{ invoice.status_label }}
                  </VChip>
                  <VChip v-if="invoice.is_tax_invoice" size="small" color="primary" variant="tonal">
                    فاتورة ضريبية
                  </VChip>
                  <VChip
                    v-if="isOverdue"
                    color="error"
                    size="small"
                    variant="tonal"
                    prepend-icon="tabler-alert-triangle"
                  >
                    متأخرة {{ overdueDays }} {{ overdueDays === 1 ? 'يوم' : 'أيام' }}
                  </VChip>
                </div>
                <p class="text-h6 text-medium-emphasis mb-0 d-flex align-center">
                  <VIcon icon="tabler-user" size="18" class="me-2 opacity-70" />
                  {{ invoice.client_name }}
                </p>
              </div>
            </div>

            <div class="d-flex gap-2 flex-wrap invoice-header-actions">
              <VBtn
                v-if="canExport"
                color="success"
                variant="elevated"
                prepend-icon="tabler-download"
                class="premium-btn"
                @click="downloadPdf"
              >
                تحميل PDF
              </VBtn>
              <VBtn
                v-if="canExport"
                color="secondary"
                variant="tonal"
                prepend-icon="tabler-printer"
                class="premium-btn"
                @click="openPrintView"
              >
                طباعة
              </VBtn>
              <VBtn
                v-if="canEdit"
                color="primary"
                variant="tonal"
                prepend-icon="tabler-edit"
                class="premium-btn"
                @click="router.visit(`/finance/invoices/${invoice.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                v-if="canDelete && !(invoice.is_tax_invoice && invoice.status !== 'draft')"
                color="error"
                variant="tonal"
                prepend-icon="tabler-trash"
                class="premium-btn"
                @click="deleteInvoice"
              >
                حذف
              </VBtn>
            </div>
          </div>
        </VCardText>
      </VCard>
    </div>

    <!-- Quick stats -->
    <VRow class="match-height mb-2">
      <VCol cols="12" sm="6" xl="3">
        <VCard class="glass-card stat-card primary-gradient">
          <VCardText>
            <div class="d-flex align-center justify-space-between">
              <div>
                <p class="text-overline mb-1 opacity-70">
                  إجمالي الفاتورة
                </p>
                <h3 class="text-h4 font-weight-bold">
                  {{ formatCurrency(invoice.total, invoice.currency) }}
                </h3>
              </div>
              <div class="stat-icon-wrapper">
                <VIcon icon="tabler-currency-pound" size="32" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" xl="3">
        <VCard class="glass-card stat-card info-gradient">
          <VCardText>
            <div class="d-flex align-center justify-space-between">
              <div>
                <p class="text-overline mb-1 opacity-70">
                  قيمة الضريبة{{ Number(invoice.tax_rate) > 0 ? ` (${invoice.tax_rate}%)` : '' }}
                </p>
                <h3 class="text-h4 font-weight-bold">
                  {{ formatCurrency(invoice.tax_amount, invoice.currency) }}
                </h3>
              </div>
              <div class="stat-icon-wrapper">
                <VIcon icon="tabler-percentage" size="32" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" xl="3">
        <VCard class="glass-card stat-card success-gradient">
          <VCardText>
            <div class="d-flex align-center justify-space-between">
              <div>
                <p class="text-overline mb-1 opacity-70">
                  تاريخ الفاتورة
                </p>
                <h3 class="text-h5 font-weight-bold d-flex align-center">
                  <VIcon icon="tabler-calendar" size="18" class="me-2 opacity-70" />
                  {{ formatDate(invoice.invoice_date) }}
                </h3>
              </div>
              <div class="stat-icon-wrapper">
                <VIcon icon="tabler-calendar-event" size="32" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" xl="3">
        <VCard
          class="glass-card stat-card"
          :class="isPaid ? 'success-gradient' : isOverdue ? 'error-gradient' : 'warning-gradient'"
        >
          <VCardText>
            <div class="d-flex align-center justify-space-between">
              <div>
                <p class="text-overline mb-1 opacity-70">
                  {{ isPaid ? 'تاريخ السداد' : 'تاريخ الاستحقاق' }}
                </p>
                <h3 class="text-h5 font-weight-bold d-flex align-center">
                  <VIcon icon="tabler-calendar-time" size="18" class="me-2 opacity-70" />
                  {{ isPaid ? formatDate(invoice.paid_date ?? invoice.due_date) : formatDate(invoice.due_date) }}
                </h3>
                <p v-if="isOverdue" class="text-caption mb-0 mt-1 font-weight-bold">
                  متأخرة {{ overdueDays }} {{ overdueDays === 1 ? 'يوم' : 'أيام' }}
                </p>
              </div>
              <div class="stat-icon-wrapper">
                <VIcon :icon="isPaid ? 'tabler-circle-check' : isOverdue ? 'tabler-alert-triangle' : 'tabler-clock'" size="32" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Client & Invoice info -->
    <VRow>
      <VCol cols="12" md="6">
        <VCard class="glass-card h-100">
          <VCardItem>
            <template #prepend>
              <VIcon icon="tabler-user-circle" size="24" class="text-primary me-2" />
            </template>
            <VCardTitle class="text-h6 font-weight-bold">
              معلومات العميل
            </VCardTitle>
          </VCardItem>
          <VDivider class="opacity-10" />
          <VCardText>
            <div class="premium-info-list mt-2">
              <div class="info-item d-flex align-center mb-4">
                <div class="info-icon-small secondary-gradient me-3">
                  <VIcon icon="tabler-user" size="16" />
                </div>
                <div class="d-flex flex-column">
                  <span class="text-caption opacity-60">الاسم الكامل</span>
                  <span class="text-body-1 font-weight-bold">{{ invoice.client_name }}</span>
                </div>
              </div>

              <div v-if="invoice.client_email" class="info-item d-flex align-center mb-4">
                <div class="info-icon-small primary-gradient me-3">
                  <VIcon icon="tabler-mail" size="16" />
                </div>
                <div class="d-flex flex-column">
                  <span class="text-caption opacity-60">البريد الإلكتروني</span>
                  <a :href="`mailto:${invoice.client_email}`" class="text-body-1 font-weight-bold text-primary text-decoration-none">
                    {{ invoice.client_email }}
                  </a>
                </div>
              </div>

              <div v-if="invoice.client_phone" class="info-item d-flex align-center mb-4">
                <div class="info-icon-small success-gradient me-3">
                  <VIcon icon="tabler-phone" size="16" />
                </div>
                <div class="d-flex flex-column">
                  <span class="text-caption opacity-60">رقم الهاتف</span>
                  <a :href="`tel:${invoice.client_phone}`" class="text-body-1 font-weight-bold text-success text-decoration-none">
                    {{ invoice.client_phone }}
                  </a>
                </div>
              </div>

              <div v-if="invoice.client_tax_number" class="info-item d-flex align-center mb-4">
                <div class="info-icon-small primary-gradient me-3">
                  <VIcon icon="tabler-receipt-tax" size="16" />
                </div>
                <div class="d-flex flex-column">
                  <span class="text-caption opacity-60">الرقم الضريبي</span>
                  <span class="text-body-1 font-weight-medium">{{ invoice.client_tax_number }}</span>
                </div>
              </div>

              <div v-if="invoice.client_address" class="info-item d-flex align-center">
                <div class="info-icon-small info-gradient me-3">
                  <VIcon icon="tabler-map-pin" size="16" />
                </div>
                <div class="d-flex flex-column">
                  <span class="text-caption opacity-60">العنوان</span>
                  <span class="text-body-1 font-weight-medium">{{ invoice.client_address }}</span>
                </div>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="6">
        <VCard class="glass-card h-100">
          <VCardItem>
            <template #prepend>
              <VIcon icon="tabler-briefcase" size="24" class="text-info me-2" />
            </template>
            <VCardTitle class="text-h6 font-weight-bold">
              تفاصيل المشروع والارتباطات
            </VCardTitle>
          </VCardItem>
          <VDivider class="opacity-10" />
          <VCardText>
            <div class="premium-info-list mt-2">
              <div v-if="invoice.project_id" class="info-item d-flex align-center mb-4">
                <div class="info-icon-small info-gradient me-3">
                  <VIcon icon="tabler-folder" size="16" />
                </div>
                <div class="d-flex flex-column">
                  <span class="text-caption opacity-60">المشروع المرتبط</span>
                  <a
                    class="text-body-1 font-weight-bold text-info text-decoration-none cursor-pointer"
                    @click.prevent="router.visit(`/projects/${invoice.project_id}`)"
                  >
                    {{ invoice.project_name }} ({{ invoice.project_code }})
                  </a>
                </div>
              </div>

              <div v-if="invoice.contract_id" class="info-item d-flex align-center mb-4">
                <div class="info-icon-small success-gradient me-3">
                  <VIcon icon="tabler-file-signature" size="16" />
                </div>
                <div class="d-flex flex-column">
                  <span class="text-caption opacity-60">العقد المرتبط</span>
                  <span class="text-body-1 font-weight-bold text-success">
                    #{{ invoice.contract_number }} - {{ invoice.contract_subject }}
                  </span>
                </div>
              </div>

              <div class="info-item d-flex align-center mb-4">
                <div class="info-icon-small primary-gradient me-3">
                  <VIcon icon="tabler-id" size="16" />
                </div>
                <div class="d-flex flex-column">
                  <span class="text-caption opacity-60">رقم الفاتورة النظامي</span>
                  <span class="text-body-1 font-weight-bold">{{ invoice.invoice_number }}</span>
                </div>
              </div>

              <div class="info-item d-flex align-center mb-4">
                <div class="info-icon-small secondary-gradient me-3">
                  <VIcon icon="tabler-cash-banknote" size="16" />
                </div>
                <div class="d-flex flex-column">
                  <span class="text-caption opacity-60">عملة الفاتورة</span>
                  <span class="text-body-1 font-weight-bold text-primary">{{ invoice.currency }}</span>
                  <span v-if="invoice.currency !== 'EGP'" class="text-caption">سعر الصرف {{ invoice.exchange_rate }} (المعادل {{ formatCurrency(invoice.total * invoice.exchange_rate, 'EGP') }})</span>
                </div>
              </div>

              <div class="info-item d-flex align-center">
                <div class="info-icon-small info-gradient me-3">
                  <VIcon icon="tabler-user-plus" size="16" />
                </div>
                <div class="d-flex flex-column">
                  <span class="text-caption opacity-60">أُنشئت بواسطة</span>
                  <span class="text-body-1 font-weight-medium">
                    {{ invoice.creator_name || '—' }}
                    <span v-if="invoice.created_at_formatted" class="text-caption opacity-60 ms-1">({{ invoice.created_at_formatted }})</span>
                  </span>
                </div>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Line items table -->
    <VCard class="glass-card mt-6">
      <VCardItem>
        <template #prepend>
          <VIcon icon="tabler-list-details" size="24" class="text-primary me-2" />
        </template>
        <VCardTitle class="text-h6 font-weight-bold">
          بنود الفاتورة التفصيلية
        </VCardTitle>
      </VCardItem>
      <VDivider class="opacity-10" />
      <VCardText class="pa-0">
        <VTable class="premium-show-table">
          <thead>
            <tr>
              <th class="text-right">
                الوصف
              </th>
              <th class="text-center">
                الكمية
              </th>
              <th class="text-left">
                سعر الوحدة
              </th>
              <th class="text-left">
                المبلغ الإجمالي
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(item, index) in invoice.items" :key="index" class="hover-row">
              <td class="text-right font-weight-medium">
                {{ item.description }}
                <div v-if="item.details" class="text-caption text-medium-emphasis">{{ item.details }}</div>
              </td>
              <td class="text-center">
                <VChip size="small" variant="tonal" color="secondary" label>
                  {{ item.quantity }}
                </VChip>
              </td>
              <td class="text-left">
                {{ formatCurrency(item.rate, invoice.currency) }}
              </td>
              <td class="text-left font-weight-bold text-primary">
                {{ formatCurrency(item.amount, invoice.currency) }}
              </td>
            </tr>
            <tr v-if="!invoice.items.length">
              <td colspan="4" class="text-center py-6 text-medium-emphasis">
                <VIcon icon="tabler-list-details" size="20" class="me-1 opacity-60" />
                لا توجد بنود مسجلة على هذه الفاتورة
              </td>
            </tr>
          </tbody>
        </VTable>
      </VCardText>
    </VCard>

    <VRow class="mt-4 align-start">
      <VCol cols="12" md="7">
        <div class="d-flex flex-column gap-4 text-right">
          <VCard v-if="invoice.description" class="glass-card">
            <VCardItem class="pb-2">
              <VCardTitle class="text-subtitle-1 font-weight-bold d-flex align-center gap-2">
                <VIcon icon="tabler-notes" size="20" color="primary" />
                الوصف والملاحظات الإضافية
              </VCardTitle>
            </VCardItem>
            <VCardText class="text-body-1 lh-relaxed opacity-90">
              {{ invoice.description }}
            </VCardText>
          </VCard>

          <VCard v-if="invoice.notes" class="glass-card">
            <VCardItem class="pb-2">
              <VCardTitle class="text-subtitle-1 font-weight-bold d-flex align-center gap-2">
                <VIcon icon="tabler-message" size="20" color="info" />
                ملاحظات العميل / الدفع
              </VCardTitle>
            </VCardItem>
            <VCardText class="text-body-1 lh-relaxed opacity-90">
              {{ invoice.notes }}
            </VCardText>
          </VCard>
        </div>
      </VCol>

      <VCol cols="12" md="5">
        <VCard class="glass-card totals-breakdown-card">
          <VCardText class="pa-6">
            <div class="d-flex justify-space-between mb-4">
              <span class="text-body-1 opacity-70">المجموع قبل الضريبة</span>
              <span class="text-h6 font-weight-medium text-no-wrap">{{ formatCurrency(invoice.subtotal, invoice.currency) }}</span>
            </div>
            <div class="d-flex justify-space-between mb-4">
              <div class="d-flex flex-column">
                <span class="text-body-1 opacity-70">ضريبة القيمة المضافة</span>
                <span v-if="Number(invoice.tax_rate) > 0" class="text-caption text-info">{{ invoice.tax_rate }}%</span>
              </div>
              <span class="text-h6 font-weight-medium text-info text-no-wrap">{{ formatCurrency(invoice.tax_amount, invoice.currency) }}</span>
            </div>
            <div v-if="invoice.retention_amount > 0" class="d-flex justify-space-between mb-4">
              <span class="text-body-1 opacity-70">خصم ضمان أعمال ({{ invoice.retention_percent }}%)</span>
              <span class="text-h6 font-weight-medium text-no-wrap" dir="ltr">- {{ formatCurrency(invoice.retention_amount, invoice.currency) }}</span>
            </div>
            <VDivider class="my-4 dashed-divider" />
            <template v-if="invoice.credit_notes.length || invoice.paid > 0">
              <div class="d-flex justify-space-between mb-4">
                <span class="text-body-1 opacity-70">إجمالي الفاتورة</span>
                <span class="text-h6 font-weight-medium text-no-wrap">{{ formatCurrency(invoice.total, invoice.currency) }}</span>
              </div>
              <div
                v-for="note in invoice.credit_notes"
                :key="note.number"
                class="d-flex justify-space-between mb-4"
              >
                <span class="text-body-1 opacity-70">إشعار ائتمان <bdi>{{ note.number }}</bdi></span>
                <span class="text-h6 font-weight-medium text-no-wrap" dir="ltr">- {{ formatCurrency(note.amount, invoice.currency) }}</span>
              </div>
              <div v-if="invoice.paid > 0" class="d-flex justify-space-between mb-4">
                <span class="text-body-1 opacity-70">المدفوع</span>
                <span class="text-h6 font-weight-medium text-success text-no-wrap" dir="ltr">- {{ formatCurrency(invoice.paid, invoice.currency) }}</span>
              </div>
              <div v-for="p in invoice.payments" :key="p.id" class="d-flex justify-space-between text-body-2 text-medium-emphasis mb-2">
                <span><bdi>{{ p.number }}</bdi> · {{ paymentMethodLabel(p.payment_method) }}<template v-if="p.date"> · {{ formatDate(p.date) }}</template></span>
                <span class="text-no-wrap">{{ formatCurrency(p.amount, invoice.currency) }}</span>
              </div>
              <VDivider class="my-4 dashed-divider" />
            </template>
            <div class="d-flex flex-wrap ga-2 justify-space-between align-center">
              <span class="text-h5 font-weight-bold">المبلغ المطلوب سداده</span>
              <span class="text-h4 font-weight-black text-primary text-no-wrap">{{ formatCurrency(invoice.amount_due, invoice.currency) }}</span>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- مرفقات الفاتورة -->
    <VCard class="glass-card attachments-card mt-6">
      <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2 py-4">
        <span class="text-subtitle-1 font-weight-bold d-flex align-center gap-2">
          <VIcon icon="tabler-paperclip" size="22" class="text-primary" />
          مرفقات الفاتورة
          <VChip v-if="attachmentsList.length" size="x-small" variant="tonal" color="primary">
            {{ attachmentsList.length }}
          </VChip>
        </span>
        <VBtn
          v-if="canEdit"
          size="small"
          color="primary"
          variant="flat"
          prepend-icon="tabler-upload"
          class="upload-btn"
          @click="isUploadDialogVisible = true"
        >
          رفع صورة/ملف
        </VBtn>
      </VCardTitle>
      <VDivider class="opacity-10" />
      <VCardText class="pt-4">
        <!-- Empty state: upload zone -->
        <div
          v-if="attachmentsList.length === 0"
          class="upload-zone"
          :class="{ 'upload-zone--disabled': !canEdit }"
          @click="canEdit && (isUploadDialogVisible = true)"
        >
          <DsEmptyState
            compact
            :premium="false"
            :title="canEdit ? 'لا مرفقات بعد' : 'لا مرفقات'"
            :description="canEdit ? 'اضغط هنا لرفع صور الفاتورة أو ملفات PDF.' : 'لم يتم رفع أي مرفقات على هذه الفاتورة.'"
            icon="tabler-cloud-upload"
          />
        </div>
        <!-- Attachment grid -->
        <div v-else class="attachment-grid">
          <div
            v-for="att in attachmentsList"
            :key="att.id"
            class="attachment-tile"
          >
            <div class="attachment-tile-preview" @click="openPreview(att)">
              <img
                v-if="isImage(att.mime_type)"
                :src="att.view_url"
                :alt="att.original_filename"
                class="attachment-thumb"
              >
              <div v-else class="attachment-tile-placeholder">
                <VIcon :icon="isPdf(att.mime_type) ? 'tabler-file-type-pdf' : 'tabler-file'" size="40" />
              </div>
            </div>
            <div class="attachment-tile-info">
              <span class="attachment-tile-name text-truncate d-block" :title="att.original_filename">{{ att.original_filename }}</span>
              <span class="text-caption text-medium-emphasis">{{ (att.file_size / 1024).toFixed(1) }} KB</span>
            </div>
            <div class="attachment-tile-actions">
              <VBtn icon size="x-small" variant="tonal" :href="att.view_url" target="_blank" class="tile-action" title="معاينة">
                <VIcon icon="tabler-eye" size="18" />
              </VBtn>
              <VBtn icon size="x-small" variant="tonal" :href="att.download_url" download class="tile-action" title="تحميل">
                <VIcon icon="tabler-download" size="18" />
              </VBtn>
              <VBtn
                v-if="canEdit"
                icon
                size="x-small"
                variant="tonal"
                color="error"
                class="tile-action"
                title="حذف"
                @click.stop="deleteAttachment(att.id)"
              >
                <VIcon icon="tabler-trash" size="18" />
              </VBtn>
            </div>
          </div>
        </div>
      </VCardText>
    </VCard>

    <!-- رفع مرفق -->
    <VDialog
      v-model="isUploadDialogVisible"
      max-width="420"
      persistent
      content-class="upload-dialog"
    >
      <VCard class="rounded-xl">
        <VCardTitle class="d-flex align-center gap-2 pb-2">
          <VIcon icon="tabler-cloud-upload" size="24" />
          رفع صورة الفاتورة
        </VCardTitle>
        <VCardText class="pt-0">
          <VFileInput
            v-model="attachmentForm.file"
            label="اختر ملف (PDF أو صورة) *"
            accept=".pdf,image/*"
            prepend-icon=""
            prepend-inner-icon="tabler-upload"
            :error-messages="attachmentForm.errors.file"
            clearable
            variant="outlined"
            density="comfortable"
            class="mt-2"
          />
        </VCardText>
        <VCardActions class="pt-0 px-4 pb-4">
          <VSpacer />
          <VBtn variant="text" @click="isUploadDialogVisible = false">
            إلغاء
          </VBtn>
          <VBtn color="primary" variant="flat" :loading="attachmentForm.processing" @click="submitAttachment">
            رفع
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- معاينة -->
    <VDialog
      v-model="showPreview"
      max-width="90vw"
      max-height="90vh"
      persistent
      @click:outside="showPreview = false"
    >
      <VCard v-if="previewAtt">
        <VCardTitle class="d-flex align-center justify-space-between">
          <span>{{ previewAtt.original_filename }}</span>
          <VBtn icon variant="text" @click="showPreview = false">
            <VIcon icon="tabler-x" />
          </VBtn>
        </VCardTitle>
        <VCardText>
          <img
            v-if="isImage(previewAtt.mime_type)"
            :src="previewAtt.view_url"
            :alt="previewAtt.original_filename"
            class="w-100 invoice-attachment-preview-img"
          >
          <iframe
            v-else-if="isPdf(previewAtt.mime_type)"
            :src="previewAtt.view_url"
            class="w-100 invoice-attachment-preview-iframe"
          />
          <p v-else class="text-body-2">
            <a :href="previewAtt.view_url" target="_blank" rel="noopener">فتح الملف</a>
          </p>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>

<style lang="scss" scoped>
.invoice-show-page {
  // أيقونات قائمة المعلومات: مربع متدرج صغير بزوايا ناعمة (الكلاس كان بلا تعريف)
  .info-icon-small {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 auto;
    inline-size: 34px;
    block-size: 34px;
    border-radius: 10px;
  }

  // جدول البنود: هيدر مميز + صفوف متناوبة + hover
  .premium-show-table {
    :deep(thead th) {
      background: rgba(var(--v-theme-primary), 0.08);
      padding: 0.875rem 1.25rem;
      font-size: 0.8125rem;
      font-weight: 700;
      color: rgb(var(--v-theme-on-surface));
      border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
      white-space: nowrap;
    }
    :deep(tbody td) {
      padding: 0.875rem 1.25rem;
      border-bottom: 1px solid rgba(var(--v-border-color), 0.4);
      vertical-align: middle;
    }
    :deep(tbody tr:nth-child(even)) {
      background: rgba(var(--v-theme-on-surface), 0.02);
    }
    :deep(tbody tr.hover-row:hover) {
      background: rgba(var(--v-theme-primary), 0.06);
    }
  }

  // بطاقة الإجماليات: إبراز بحدود وخلفية مشتقة من اللون الأساسي (تعمل في الثيمين)
  .totals-breakdown-card {
    border: 1px solid rgba(var(--v-theme-primary), 0.25) !important;
    background:
      linear-gradient(135deg, rgba(var(--v-theme-primary), 0.08) 0%, rgba(var(--v-theme-primary), 0.02) 100%),
      rgb(var(--v-theme-surface)) !important;
  }
  .dashed-divider {
    border-style: dashed;
    border-color: rgba(var(--v-theme-primary), 0.35);
  }

  .status-chip-bold {
    font-weight: 700;
  }

  // Attachments
  .attachments-card {
    border-radius: 16px;
  }
  .upload-zone {
    border: 2px dashed rgba(var(--v-theme-primary), 0.4);
    border-radius: 14px;
    padding: 2.5rem 1.5rem;
    text-align: center;
    cursor: pointer;
    transition: border-color 0.2s, background-color 0.2s;
  }
  .upload-zone:hover {
    border-color: rgb(var(--v-theme-primary));
    background: rgba(var(--v-theme-primary), 0.04);
  }
  .upload-zone--disabled {
    cursor: default;
    pointer-events: none;
    opacity: 0.8;
  }
  .attachment-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 1rem;
  }
  .attachment-tile {
    border-radius: 12px;
    border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
    overflow: hidden;
    background: rgba(var(--v-theme-surface-variant), 0.2);
    transition: box-shadow 0.2s, border-color 0.2s;
  }
  .attachment-tile:hover {
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    border-color: rgba(var(--v-theme-primary), 0.3);
  }
  .attachment-tile-preview {
    aspect-ratio: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    overflow: hidden;
    background: rgba(var(--v-theme-surface-variant), 0.4);
  }
  .attachment-thumb {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }
  .attachment-tile-placeholder {
    color: rgb(var(--v-theme-primary));
    opacity: 0.7;
  }
  .attachment-tile-info {
    padding: 0.5rem 0.75rem;
  }
  .attachment-tile-name {
    font-size: 0.8125rem;
    font-weight: 600;
    margin-bottom: 0.15rem;
  }
  .attachment-tile-actions {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.35rem 0.5rem;
    border-top: 1px solid rgba(var(--v-border-color), 0.5);
  }
  .tile-action {
    opacity: 0.85;
  }
  .tile-action:hover {
    opacity: 1;
  }

  .invoice-attachment-preview-img {
    max-height: min(80vh, 85dvh);
    object-fit: contain;
  }
  .invoice-attachment-preview-iframe {
    height: min(80vh, 85dvh);
    min-height: 200px;
    border: none;
  }

  // موبايل: أزرار الهيدر بعرض كامل وملمس مريح + عنوان أصغر + شبكة مرفقات أكثف
  @media (max-width: 599px) {
    .invoice-header-actions {
      inline-size: 100%;

      .v-btn {
        flex: 1 1 calc(50% - 0.5rem);
        min-inline-size: 0;
      }
    }

    h1.text-h3 {
      font-size: 1.5rem !important;
    }

    .attachment-grid {
      grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
      gap: 0.75rem;
    }
  }
}
</style>
