<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { openExportInNewTab } from '@/utils/listExport'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  creditNote: {
    id: number
    credit_note_number: string
    client_name: string
    invoice_number: string | null
    amount: number
    currency: string
    exchange_rate: number
    status: string
    status_label: string
    issue_date: string
    reason: string | null
    description: string | null
    created_at: string
    approved_at: string | null
    rejection_reason: string | null
    creator: { name: string } | null
    invoice: { id: number; invoice_number: string; total: number; currency: string } | null
  }
}>()
const { showAlert, showConfirm } = useDialog()

function formatCurrency(amount: number, currency: string = 'EGP') {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
  }).format(amount)
}

function statusColor() {
  const map: Record<string, string> = {
    draft: 'secondary',
    pending: 'warning',
    approved: 'success',
    rejected: 'error',
    applied: 'info',
  }
  return map[props.creditNote.status] || 'default'
}

function downloadPdf() {
  openExportInNewTab(`/finance/credit-notes/${props.creditNote.id}/export`, {})
}

function printCreditNote() {
  openExportInNewTab(`/finance/credit-notes/${props.creditNote.id}/export`, {
    format: 'print',
    autoprint: 1,
  })
}

async function applyNote() {
  if (!await showConfirm('اعتماد الإشعار وتطبيقه؟ سيتم إنشاء القيد المحاسبي ولن يمكن تعديله بعدها.'))
    return
  router.post(`/finance/credit-notes/${props.creditNote.id}/apply`, {}, {
    preserveScroll: true,
    onError: errors => showAlert(Object.values(errors).join(' '), 'error'),
  })
}

function notifyClient() {
  router.post(`/finance/credit-notes/${props.creditNote.id}/notify-client`, {}, {
    preserveScroll: true,
    onSuccess: () => {
      showAlert('تم إرسال إشعار للعميل داخل النظام مع رابط PDF.', 'success')
    },
  })
}
</script>

<template>
  <Head :title="`إشعار ائتمان ${creditNote.credit_note_number}`" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-3">
          <div class="d-flex align-center gap-3">
            <VAvatar color="primary" variant="tonal" size="48">
              <VIcon icon="tabler-file-invoice" size="24" />
            </VAvatar>
            <div>
              <h2 class="text-h5 mb-1">
                {{ creditNote.credit_note_number }}
              </h2>
              <p class="text-body-2 text-medium-emphasis mb-0">
                {{ creditNote.client_name }} — {{ creditNote.issue_date }}
              </p>
            </div>
          </div>
          <div class="d-flex gap-2">
            <VBtn variant="text" @click="router.visit('/finance/credit-notes')">
              <VIcon icon="tabler-arrow-right" start />
              رجوع
            </VBtn>
            <VBtn color="success" variant="tonal" @click="downloadPdf">
              <VIcon icon="tabler-download" start />
              تحميل PDF
            </VBtn>
            <VBtn color="secondary" variant="tonal" @click="printCreditNote">
              <VIcon icon="tabler-printer" start />
              طباعة
            </VBtn>
            <VBtn color="info" variant="tonal" @click="notifyClient">
              <VIcon icon="tabler-bell-ringing" start />
              إشعار العميل
            </VBtn>
            <VBtn
              v-if="['pending', 'approved'].includes(creditNote.status)"
              color="success"
              @click="applyNote"
            >
              <VIcon icon="tabler-check" start />
              اعتماد وتطبيق
            </VBtn>
            <VBtn
              v-if="['draft', 'pending'].includes(creditNote.status)"
              color="primary"
              variant="tonal"
              @click="router.visit(`/finance/credit-notes/${creditNote.id}/edit`)"
            >
              <VIcon icon="tabler-edit" start />
              تعديل
            </VBtn>
          </div>
        </VCardTitle>

        <VDivider />

        <VCardText>
          <VAlert
            v-if="creditNote.status === 'draft'"
            type="info"
            variant="tonal"
            density="compact"
            class="mb-4"
          >
            الإشعار مسودة ولا يؤثر على الفاتورة. غيّر حالته إلى «صادرة» من التعديل ليظهر زر «اعتماد وتطبيق».
          </VAlert>
          <VRow>
            <VCol cols="12" md="6">
              <div class="text-caption text-medium-emphasis mb-1">
                العميل
              </div>
              <p class="text-body-1 font-weight-medium">
                {{ creditNote.client_name }}
              </p>
            </VCol>
            <VCol cols="12" md="3">
              <div class="text-caption text-medium-emphasis mb-1">
                الحالة
              </div>
              <VChip :color="statusColor()" size="small" label>
                {{ creditNote.status_label }}
              </VChip>
            </VCol>
            <VCol cols="12" md="3">
              <div class="text-caption text-medium-emphasis mb-1">
                تاريخ الإصدار
              </div>
              <p class="text-body-1">
                {{ creditNote.issue_date }}
              </p>
            </VCol>
          </VRow>

          <VRow class="mt-4">
            <VCol cols="12" md="4">
              <div class="text-caption text-medium-emphasis mb-1">
                الفاتورة المرتبطة
              </div>
              <p class="text-body-1">
                <template v-if="creditNote.invoice">
                  <span
                    role="button"
                    tabindex="0"
                    class="text-primary text-decoration-none cursor-pointer"
                    @click="router.visit(`/finance/invoices/${creditNote.invoice.id}`)"
                    @keydown.enter="router.visit(`/finance/invoices/${creditNote.invoice.id}`)"
                  >
                    {{ creditNote.invoice_number || creditNote.invoice.invoice_number }}
                  </span>
                </template>
                <template v-else>
                  {{ creditNote.invoice_number || '—' }}
                </template>
              </p>
            </VCol>
            <VCol cols="12" md="4">
              <div class="text-caption text-medium-emphasis mb-1">
                المبلغ
              </div>
              <p class="text-h6 font-weight-bold">
                {{ formatCurrency(creditNote.amount, creditNote.currency) }}
              </p>
              <span v-if="creditNote.currency !== 'EGP'" class="text-caption">سعر الصرف {{ creditNote.exchange_rate }} (المعادل {{ formatCurrency(creditNote.amount * creditNote.exchange_rate, 'EGP') }})</span>
            </VCol>
            <VCol cols="12" md="4">
              <div class="text-caption text-medium-emphasis mb-1">
                أنشئ بواسطة
              </div>
              <p class="text-body-1">
                {{ creditNote.creator?.name ?? '—' }}
              </p>
            </VCol>
          </VRow>

          <template v-if="creditNote.reason">
            <div class="text-caption text-medium-emphasis mt-4 mb-1">
              سبب الإشعار
            </div>
            <p class="text-body-2">
              {{ creditNote.reason }}
            </p>
          </template>

          <template v-if="creditNote.description">
            <div class="text-caption text-medium-emphasis mt-3 mb-1">
              الوصف
            </div>
            <p class="text-body-2">
              {{ creditNote.description }}
            </p>
          </template>

          <template v-if="creditNote.rejection_reason">
            <VAlert type="error" variant="tonal" class="mt-4">
              سبب الرفض: {{ creditNote.rejection_reason }}
            </VAlert>
          </template>

          <p class="text-caption text-medium-emphasis mt-4 mb-0">
            تاريخ الإنشاء: {{ creditNote.created_at }}
            <template v-if="creditNote.approved_at">
              — تاريخ الموافقة: {{ creditNote.approved_at }}
            </template>
          </p>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>
