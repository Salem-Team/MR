<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import axios from 'axios'
import { formatDate } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

type ScheduleRow = {
  id?: number | null
  title: string
  percentage: number | null
  amount: number | null
  amountFromPct?: boolean
  due_date: string | null
  milestone: string | null
  status: string
  status_label?: string
  sort_order?: number
  saved_paid?: boolean
  payment_method?: string | null
  bank_account_id?: number | null
}

const props = defineProps<{
  contract: {
    id: number
    contract_number: string
    subject: string
    execution_type?: string | null
    title?: string | null
    location_link?: string | null
    location_type?: string | null
    location_source_label?: string | null
    client: { id: number; name: string; company: string | null; email?: string | null } | null
    party_type?: string | null
    party_display_name?: string | null
    party_context_label?: string
    party_name?: string | null
    type: string
    value: number | null
    currency: string
    start_date: string
    end_date: string | null
    status: string
    status_label: string
    description: string | null
    terms: string | null
    created_at: string
    updated_at: string
    price_quote?: { id: number; quote_number: string } | null
    project?: { id: number; code: string } | null
    payment_schedules?: ScheduleRow[]
    payment_schedule_total?: number
    payment_schedule_matches_value?: boolean
    attachments?: Array<{
      id: number
      original_filename: string
      file_size: number
      mime_type: string
      view_url: string
      download_url: string
    }>
  }
  can?: { activate?: boolean; open_project?: boolean; edit?: boolean; boq_document?: boolean }
  quote_mismatch?: { quote_number: string; total: number; value: number } | null
}>()

const attachments = () => props.contract.attachments ?? []
const canEdit = computed(() => Boolean(props.can?.edit))
const { showConfirm, showAlert } = useDialog()

const scheduleStatusOptions = [
  { value: 'pending', title: 'قيد الانتظار' },
  { value: 'due', title: 'مستحق' },
  { value: 'paid', title: 'مدفوع' },
  { value: 'cancelled', title: 'ملغي' },
]

function cloneSchedule(rows?: ScheduleRow[]): ScheduleRow[] {
  return (rows ?? []).map(r => ({
    id: r.id ?? null,
    title: r.title ?? '',
    percentage: r.percentage ?? null,
    amount: r.amount ?? null,
    due_date: r.due_date ?? null,
    milestone: r.milestone ?? null,
    status: r.status || 'pending',
    status_label: r.status_label,
    saved_paid: r.status === 'paid',
    payment_method: 'cash',
    bank_account_id: null,
  }))
}

const scheduleRows = ref<ScheduleRow[]>(cloneSchedule(props.contract.payment_schedules))
const isSavingSchedule = ref(false)
const scheduleErrors = ref<Record<string, string>>({})

// compared by value: a failed save reloads the same rows and must not discard what was typed
watch(() => JSON.stringify(props.contract.payment_schedules), () => {
  scheduleRows.value = cloneSchedule(props.contract.payment_schedules)
})

const scheduleErrorText = computed(() => Object.entries(scheduleErrors.value)
  .map(([key, message]) => {
    const row = key.match(/^rows\.(\d+)/)
    return row ? `الدفعة ${Number(row[1]) + 1}: ${message}` : message
  })
  .join(' — '))

const scheduleDraftTotal = computed(() =>
  Math.round(scheduleRows.value.reduce((sum, row) => sum + (Number(row.amount) || 0), 0) * 100) / 100,
)

function onPercentageInput(row: ScheduleRow, value: unknown) {
  const contractValue = Number(props.contract.value)
  if (value === '' || value === null || !contractValue)
    return
  row.amount = Math.round(contractValue * Number(value)) / 100
  row.amountFromPct = true
}

function onAmountInput(row: ScheduleRow, value: unknown) {
  row.amountFromPct = false
  const contractValue = Number(props.contract.value)
  if (value === '' || value === null || !contractValue)
    return
  row.percentage = Math.round((Number(value) / contractValue) * 1000000) / 10000
}

function addScheduleRow() {
  scheduleRows.value.push({
    id: null,
    title: '',
    percentage: null,
    amount: null,
    due_date: null,
    milestone: null,
    status: 'pending',
    payment_method: 'cash',
    bank_account_id: null,
  })
}

async function removeScheduleRow(index: number) {
  const row = scheduleRows.value[index]
  if (row?.saved_paid) {
    showAlert('لا يمكن حذف دفعة مدفوعة.', 'warning')
    return
  }
  if (!(await showConfirm({
    title: 'حذف دفعة',
    message: 'هل تريد إزالة هذا الصف من جدول الدفعات؟',
    confirmText: 'حذف',
    cancelText: 'إلغاء',
    variant: 'danger',
  })))
    return
  scheduleRows.value.splice(index, 1)
}

function saveSchedule() {
  isSavingSchedule.value = true
  scheduleErrors.value = {}
  router.put(`/work/contracts/${props.contract.id}/payment-schedule`, {
    rows: scheduleRows.value.map(row => ({
      id: row.id || null,
      title: row.title,
      percentage: row.percentage,
      // null lets the server derive it from the percentage and absorb rounding cents
      amount: row.amountFromPct ? null : row.amount,
      due_date: row.due_date || null,
      milestone: row.milestone || null,
      status: row.status,
      payment_method: row.payment_method,
      bank_account_id: row.bank_account_id,
    })),
  }, {
    preserveScroll: true,
    onError: (errors) => {
      scheduleErrors.value = errors as Record<string, string>
    },
    onFinish: () => {
      isSavingSchedule.value = false
    },
  })
}

const isUploadDialogVisible = ref(false)
const attachmentUploadForm = useForm({
  file: null as File | null,
})

const uploadUrl = () => `/work/contracts/${props.contract.id}/attachments`

function submitAttachment() {
  let file = attachmentUploadForm.file
  if (Array.isArray(file))
    file = file[0]
  if (!file)
    return
  attachmentUploadForm.file = file
  attachmentUploadForm.post(uploadUrl(), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      isUploadDialogVisible.value = false
      attachmentUploadForm.reset()
      router.reload()
    },
  })
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    draft: 'info',
    active: 'success',
    completed: 'primary',
    cancelled: 'error',
    expired: 'warning',
  }
  return colors[status] || 'secondary'
}

function getTypeLabel(type: string) {
  const labels: Record<string, string> = {
    service: 'خدمة',
    maintenance: 'صيانة',
    consulting: 'استشارة',
    support: 'دعم',
    other: 'أخرى',
  }
  return labels[type] || type
}

const showPreviewDialog = ref(false)
const previewAttachment = ref<{ view_url: string; mime_type: string; original_filename: string } | null>(null)

function openPreview(att: { view_url: string; mime_type: string; original_filename: string }) {
  previewAttachment.value = att
  showPreviewDialog.value = true
}

const isImage = (mime: string) => mime?.startsWith('image/')
const isPdf = (mime: string) => mime === 'application/pdf'

function getFileIcon(mimeType: string) {
  if (mimeType.includes('pdf'))
    return 'tabler-file-type-pdf'
  if (mimeType.includes('image'))
    return 'tabler-photo'
  if (mimeType.includes('word'))
    return 'tabler-file-type-doc'
  if (mimeType.includes('excel') || mimeType.includes('sheet'))
    return 'tabler-file-type-xls'
  return 'tabler-file-text'
}

// Quick Actions
const isPrinting = ref(false)
function printContract() {
  isPrinting.value = true
  // Create a temporary link to download the PDF
  const link = document.createElement('a')
  link.href = `/work/contracts/${props.contract.id}/print`
  link.target = '_blank'
  document.body.appendChild(link)
  link.click()
  document.body.removeChild(link)
  setTimeout(() => {
    isPrinting.value = false
  }, 1000)
}

// Activities Dialog
const isActivitiesDialogVisible = ref(false)
const activities = ref<Array<{
  id: number
  type: string
  action: string
  description: string
  user_name: string
  old_value: string | null
  new_value: string | null
  created_at: string
}>>([])
const isLoadingActivities = ref(false)

async function openActivitiesDialog() {
  isActivitiesDialogVisible.value = true
  isLoadingActivities.value = true
  try {
    const response = await axios.get(`/work/contracts/${props.contract.id}/activities`)
    activities.value = response.data.activities
  }
  catch (error) {
    console.error('Failed to load activities:', error)
  }
  finally {
    isLoadingActivities.value = false
  }
}

function getActivityIcon(action: string) {
  const icons: Record<string, string> = {
    contract_created: 'tabler-file-plus',
    contract_updated: 'tabler-edit',
    contract_emailed: 'tabler-mail',
    created: 'tabler-plus',
    updated: 'tabler-edit',
    deleted: 'tabler-trash',
  }
  return icons[action] || icons[action.split('_')[1]] || 'tabler-circle'
}

function getActivityColor(action: string) {
  const colors: Record<string, string> = {
    contract_created: 'success',
    contract_updated: 'info',
    contract_emailed: 'primary',
    created: 'success',
    updated: 'info',
    deleted: 'error',
  }
  return colors[action] || colors[action.split('_')[1]] || 'secondary'
}

const openingProject = ref(false)

function openProject() {
  router.post(`/work/contracts/${props.contract.id}/open-project`, {}, {
    onStart: () => { openingProject.value = true },
    onFinish: () => { openingProject.value = false },
  })
}

const activating = ref(false)

async function activateContract() {
  if (!(await showConfirm({
    title: 'تفعيل العقد',
    message: 'هل تريد تفعيل هذا العقد؟',
    confirmText: 'تفعيل',
    cancelText: 'إلغاء',
  })))
    return
  router.post(`/work/contracts/${props.contract.id}/activate`, {}, {
    preserveScroll: true,
    onStart: () => { activating.value = true },
    onFinish: () => { activating.value = false },
  })
}
</script>

<template>
  <Head :title="`عقد: ${contract.subject}`" />

  <div class="premium-page-container" dir="rtl">
    <!-- Header Card -->
    <AppPageHeader :title="contract.subject" icon="tabler-signature">
      <template #eyebrow>
        <VBtn variant="text" color="white" size="small" prepend-icon="tabler-arrow-right" @click="router.visit('/work/contracts')">
          العقود
        </VBtn>
      </template>
      <template #title-append>
        <VChip :color="getStatusColor(contract.status)" size="small" variant="elevated" class="status-chip-bold">
          {{ contract.status_label }}
        </VChip>
      </template>
      <template #meta>
        <p>#{{ contract.contract_number }}</p>
      </template>
      <template #actions>
        <VBtn
          v-if="can?.boq_document"
          variant="tonal"
          color="secondary"
          size="large"
          prepend-icon="tabler-file-text"
          class="premium-btn"
          @click="router.visit(`/work/contracts/${contract.id}/boq-document`)"
        >
          {{ contract.execution_type === 'cost_plus' ? 'عقد Cost Plus' : 'عقد المقايسة' }}
        </VBtn>
        <VBtn
          v-if="can?.activate"
          variant="flat"
          color="primary"
          size="large"
          prepend-icon="tabler-circle-check"
          class="premium-btn"
          :loading="activating"
          :disabled="activating"
          @click="activateContract"
        >
          تفعيل العقد
        </VBtn>
        <VBtn
          v-if="can?.open_project"
          variant="flat"
          color="primary"
          size="large"
          prepend-icon="tabler-folder-plus"
          class="premium-btn"
          :loading="openingProject"
          :disabled="openingProject"
          @click="openProject"
        >
          فتح مشروع
        </VBtn>
        <VBtn
          v-else-if="contract.project"
          variant="tonal"
          color="primary"
          size="large"
          prepend-icon="tabler-folder"
          class="premium-btn"
          @click="router.visit(`/projects/${contract.project.id}`)"
        >
          المشروع {{ contract.project.code }}
        </VBtn>
        <VBtn
          v-if="canEdit"
          variant="tonal"
          color="white"
          prepend-icon="tabler-edit"
          @click="router.visit(`/work/contracts/${contract.id}/edit`)"
        >
          تعديل العقد
        </VBtn>
      </template>
    </AppPageHeader>

    <!-- Highlighted Stats -->
    <VRow class="mb-8">
      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-card h-100 stat-hover-card">
          <VCardText class="pa-6">
            <div class="d-flex align-center gap-4">
              <div class="info-icon-wrapper primary-gradient shadow-sm">
                <VIcon icon="tabler-currency-dollar" size="24" color="white" />
              </div>
              <div>
                <div class="text-caption font-weight-bold opacity-60">
                  قيمة العقد
                </div>
                <div class="text-h4 font-weight-bold tracking-tight text-primary">
                  <template v-if="contract.value != null && contract.value !== ''">
                    {{ new Intl.NumberFormat('ar-SA').format(Number(contract.value)) }}
                    <span class="text-body-2">{{ contract.currency }}</span>
                  </template>
                  <span v-else class="text-body-1 text-medium-emphasis">—</span>
                </div>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-card h-100 stat-hover-card">
          <VCardText class="pa-6">
            <div class="d-flex align-center gap-4">
              <div class="info-icon-wrapper info-gradient shadow-sm">
                <VIcon icon="tabler-calendar-event" size="24" color="white" />
              </div>
              <div>
                <div class="text-caption font-weight-bold opacity-60">
                  تاريخ البدء
                </div>
                <div class="text-h5 font-weight-bold">
                  {{ formatDate(contract.start_date) }}
                </div>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-card h-100 stat-hover-card">
          <VCardText class="pa-6">
            <div class="d-flex align-center gap-4">
              <div class="info-icon-wrapper warning-gradient shadow-sm">
                <VIcon icon="tabler-calendar-due" size="24" color="white" />
              </div>
              <div>
                <div class="text-caption font-weight-bold opacity-60">
                  تاريخ الانتهاء
                </div>
                <div class="text-h5 font-weight-bold" :class="{ 'text-error': contract.end_date && new Date(contract.end_date) < new Date() }">
                  {{ formatDate(contract.end_date) }}
                </div>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-card h-100 stat-hover-card">
          <VCardText class="pa-6">
            <div class="d-flex align-center gap-4">
              <div class="info-icon-wrapper success-gradient shadow-sm">
                <VIcon icon="tabler-category" size="24" color="white" />
              </div>
              <div>
                <div class="text-caption font-weight-bold opacity-60">
                  نوع العقد
                </div>
                <div class="text-h5 font-weight-bold">
                  {{ getTypeLabel(contract.type) }}
                </div>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VRow>
      <!-- Main Information -->
      <VCol cols="12" lg="8">
        <!-- Overview Card -->
        <VCard class="glass-card mb-8 overflow-hidden">
          <VCardText class="pa-8">
            <div class="premium-section-header mb-8">
              <VIcon icon="tabler-info-square" class="me-2 text-primary" />
              <span class="text-h5 font-weight-bold tracking-normal">معلومات التعاقد</span>
            </div>

            <VRow class="mb-8">
              <VCol cols="12" md="6">
                <div class="info-item-box pa-4">
                  <div class="text-caption font-weight-bold opacity-50 mb-1 uppercase tracking-widest">
                    سياق العقد
                  </div>
                  <VChip
                    v-if="contract.party_context_label"
                    size="small"
                    color="primary"
                    variant="tonal"
                    class="mb-3"
                  >
                    {{ contract.party_context_label }}
                  </VChip>
                  <div class="text-caption font-weight-bold opacity-50 mb-1 uppercase tracking-widest">
                    الطرف الثاني
                  </div>
                  <div class="d-flex align-center gap-3">
                    <VAvatar color="primary" variant="tonal" size="40">
                      <VIcon
                        :icon="contract.party_type === 'employee' ? 'tabler-user' : contract.party_type === 'template' ? 'tabler-template' : contract.party_type === 'other' ? 'tabler-users-plus' : 'tabler-building-store'"
                        size="20"
                      />
                    </VAvatar>
                    <div class="text-h5 font-weight-bold">
                      {{
                        contract.party_type === 'template'
                          ? '— قالب (بدون طرف محدد) —'
                          : (contract.party_display_name || contract.party_name || contract.client?.company || contract.client?.name || '—')
                      }}
                    </div>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" md="6">
                <div class="info-item-box pa-4">
                  <div class="d-flex align-center flex-wrap gap-2 mb-1">
                    <span class="text-caption font-weight-bold opacity-50 uppercase tracking-widest">
                      مقر التعاقد / الموقع
                    </span>
                    <VChip
                      v-if="contract.location_source_label"
                      :color="contract.location_type === 'manual' ? 'secondary' : 'primary'"
                      variant="tonal"
                      size="x-small"
                      label
                    >
                      {{ contract.location_source_label }}
                    </VChip>
                  </div>
                  <div class="d-flex align-center gap-3">
                    <VAvatar color="secondary" variant="tonal" size="40">
                      <VIcon icon="tabler-map-pin" size="20" />
                    </VAvatar>
                    <div class="text-h5 font-weight-bold">
                      {{ contract.title || 'غير محدد' }}
                    </div>
                    <VBtn
                      v-if="contract.location_link"
                      icon="tabler-external-link"
                      variant="text"
                      color="primary"
                      size="small"
                      :href="contract.location_link"
                      target="_blank"
                    />
                  </div>
                </div>
              </VCol>
            </VRow>

            <div
              v-if="contract.price_quote"
              class="mb-8"
            >
              <div class="text-caption font-weight-bold opacity-50 mb-4 uppercase tracking-widest">
                عرض السعر المرتبط
              </div>
              <VBtn
                color="info"
                variant="tonal"
                prepend-icon="tabler-file-text"
                class="premium-btn"
                @click="router.visit(`/finance/price-quotes/${contract.price_quote.id}`)"
              >
                {{ contract.price_quote.quote_number }}
              </VBtn>
            </div>

            <div class="mb-8">
              <div class="text-caption font-weight-bold opacity-50 mb-4 uppercase tracking-widest">
                وصف العقد والنطاق
              </div>
              <VCard class="notes-paper-card pa-6">
                <p class="text-h6 line-height-relaxed opacity-90 whitespace-pre-wrap mb-0">
                  {{ contract.description || 'لا يوجد وصف تفصيلي مسجل لهذا العقد.' }}
                </p>
              </VCard>
            </div>

            <div>
              <div class="text-caption font-weight-bold opacity-50 mb-4 uppercase tracking-widest">
                الشروط والأحكام الخاصة
              </div>
              <VCard class="terms-card pa-6" variant="outlined">
                <p class="text-h6 line-height-relaxed opacity-90 whitespace-pre-wrap mb-0">
                  {{ contract.terms || 'لا توجد شروط خاصة إضافية مسجلة.' }}
                </p>
              </VCard>
            </div>
          </VCardText>
        </VCard>

        <!-- Payment schedule -->
        <VCard class="glass-card mb-8">
          <VCardText class="pa-8">
            <div class="d-flex align-center justify-space-between mb-6 flex-wrap gap-4">
              <div class="premium-section-header">
                <VIcon icon="tabler-calendar-dollar" class="me-2 text-primary" />
                <span class="text-h5 font-weight-bold tracking-normal">جدول الدفعات</span>
              </div>
              <div
                v-if="canEdit"
                class="d-flex flex-wrap gap-2"
              >
                <VBtn
                  color="secondary"
                  variant="tonal"
                  prepend-icon="tabler-plus"
                  class="premium-btn"
                  @click="addScheduleRow"
                >
                  إضافة دفعة
                </VBtn>
                <VBtn
                  color="primary"
                  prepend-icon="tabler-device-floppy"
                  class="premium-btn"
                  :loading="isSavingSchedule"
                  @click="saveSchedule"
                >
                  حفظ الجدول
                </VBtn>
              </div>
            </div>

            <VAlert
              v-if="quote_mismatch"
              type="warning"
              variant="tonal"
              class="mb-4"
              border="start"
            >
              تنبيه: قيمة العقد {{ quote_mismatch.value.toLocaleString('en-US') }} لا تطابق إجمالي عرض السعر {{ quote_mismatch.quote_number }} وهو {{ quote_mismatch.total.toLocaleString('en-US') }}.
            </VAlert>

            <VAlert
              v-if="contract.payment_schedules?.length && contract.payment_schedule_matches_value === false"
              type="warning"
              variant="tonal"
              class="mb-4"
              border="start"
            >
              تنبيه: مجموع جدول الدفعات لا يطابق قيمة العقد الحالية. راجع الجدول بعد تغيير قيمة العقد.
            </VAlert>

            <VAlert
              v-if="scheduleErrorText"
              type="error"
              variant="tonal"
              class="mb-4"
            >
              {{ scheduleErrorText }}
            </VAlert>

            <div
              v-if="scheduleRows.length === 0"
              class="mb-2"
            >
              <DsEmptyState
                title="لا يوجد جدول دفعات"
                description="أضف دفعات بنسبة أو مبلغ مع تاريخ استحقاق أو معلم."
              />
            </div>

            <div
              v-else
              class="table-responsive"
            >
              <VTable class="schedule-table">
                <thead>
                  <tr>
                    <th>العنوان</th>
                    <th>النسبة %</th>
                    <th>المبلغ</th>
                    <th>تاريخ الاستحقاق</th>
                    <th>المعلم</th>
                    <th>الحالة</th>
                    <th v-if="canEdit" />
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="(row, index) in scheduleRows"
                    :key="row.id ?? `new-${index}`"
                  >
                    <td style="min-width: 140px">
                      <VTextField
                        v-if="canEdit && !row.saved_paid"
                        v-model="row.title"
                        density="compact"
                        hide-details
                        placeholder="عنوان الدفعة"
                      />
                      <span v-else>{{ row.title }}</span>
                    </td>
                    <td style="min-width: 100px">
                      <VTextField
                        v-if="canEdit && !row.saved_paid"
                        v-model.number="row.percentage"
                        type="number"
                        @update:model-value="onPercentageInput(row, $event)"
                        density="compact"
                        hide-details
                      />
                      <span v-else>{{ row.percentage ?? '—' }}</span>
                    </td>
                    <td style="min-width: 120px">
                      <VTextField
                        v-if="canEdit && !row.saved_paid"
                        v-model.number="row.amount"
                        type="number"
                        @update:model-value="onAmountInput(row, $event)"
                        density="compact"
                        hide-details
                      />
                      <span v-else>{{ row.amount != null ? new Intl.NumberFormat('ar-SA', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(row.amount) : '—' }}</span>
                    </td>
                    <td style="min-width: 140px">
                      <VTextField
                        v-if="canEdit && !row.saved_paid"
                        v-model="row.due_date"
                        type="date"
                        density="compact"
                        hide-details
                      />
                      <span v-else>{{ row.due_date ? formatDate(row.due_date) : '—' }}</span>
                    </td>
                    <td style="min-width: 120px">
                      <VTextField
                        v-if="canEdit && !row.saved_paid"
                        v-model="row.milestone"
                        density="compact"
                        hide-details
                        placeholder="معلم"
                      />
                      <span v-else>{{ row.milestone || '—' }}</span>
                    </td>
                    <td style="min-width: 140px">
                      <VSelect
                        v-if="canEdit && !row.saved_paid"
                        v-model="row.status"
                        :items="scheduleStatusOptions"
                        item-title="title"
                        item-value="value"
                        density="compact"
                        hide-details
                        :menu-props="{ maxHeight: 240 }"
                      >
                        <template #selection="{ item }">
                          {{ item.title }}
                        </template>
                      </VSelect>
                      <VChip
                        v-else
                        size="small"
                        label
                        :color="row.status === 'paid' ? 'success' : row.status === 'due' ? 'warning' : 'secondary'"
                      >
                        {{ row.status_label || scheduleStatusOptions.find(s => s.value === row.status)?.title || row.status }}
                      </VChip>
                      <PaymentMethodSelect
                        v-if="canEdit && row.status === 'paid' && !row.saved_paid"
                        v-model="row.payment_method"
                        v-model:bank-account-id="row.bank_account_id"
                        class="mt-2"
                        label="حُصّلت بـ"
                      />
                    </td>
                    <td
                      v-if="canEdit"
                      class="text-center"
                    >
                      <VBtn
                        v-if="!row.saved_paid"
                        icon="tabler-trash"
                        variant="text"
                        color="error"
                        size="small"
                        @click="removeScheduleRow(index)"
                      />
                    </td>
                  </tr>
                </tbody>
              </VTable>
            </div>

            <div class="d-flex justify-space-between flex-wrap gap-2 mt-4 text-body-1">
              <span>مجموع الجدول: <strong>{{ new Intl.NumberFormat('ar-SA', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(scheduleDraftTotal) }} {{ contract.currency }}</strong></span>
              <span>قيمة العقد: <strong>{{ contract.value != null ? new Intl.NumberFormat('ar-SA', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(contract.value)) : '—' }} {{ contract.currency }}</strong></span>
            </div>
          </VCardText>
        </VCard>

        <!-- Attachments Section -->
        <VCard class="glass-card mb-8">
          <VCardText class="pa-8">
            <div class="d-flex align-center justify-space-between mb-8 flex-wrap gap-4">
              <div class="premium-section-header">
                <VIcon icon="tabler-paperclip" class="me-2 text-success" />
                <span class="text-h5 font-weight-bold tracking-normal">المرفقات والوثائق الرسمية</span>
              </div>
              <VBtn
                color="primary"
                prepend-icon="tabler-upload"
                class="premium-btn shadow-primary"
                size="large"
                @click="isUploadDialogVisible = true"
              >
                رفع وثيقة جديدة
              </VBtn>
            </div>

            <DsEmptyState
              v-if="!attachments().length"
              class="py-8 py-md-10 border-dashed rounded-xl border-secondary"
              title="لا توجد وثائق مرفقة"
              description="لم يُرفع بعد أي ملف لهذا العقد. ارفع نسخة العقد الموقعة أو الملاحق الرسمية."
              icon="tabler-file-off"
            >
              <VBtn
                color="primary"
                prepend-icon="tabler-upload"
                @click="isUploadDialogVisible = true"
              >
                رفع وثيقة
              </VBtn>
            </DsEmptyState>

            <div v-else class="attachments-grid">
              <VCard
                v-for="att in attachments()"
                :key="att.id"
                class="attachment-glass-item pa-4 mb-4"
                variant="outlined"
              >
                <div class="d-flex align-center gap-4 flex-wrap">
                  <div class="doc-avatar success-gradient shadow-xs">
                    <VIcon :icon="getFileIcon(att.mime_type)" size="24" color="white" />
                  </div>
                  <div class="flex-grow-1 min-w-0">
                    <div class="text-h6 font-weight-bold text-truncate">
                      {{ att.original_filename }}
                    </div>
                    <div class="text-caption opacity-60">
                      حجم الملف: {{ (att.file_size / 1024).toFixed(1) }} KB • {{ att.mime_type }}
                    </div>
                  </div>
                  <div class="d-flex gap-2">
                    <VBtn
                      icon="tabler-eye"
                      variant="tonal"
                      color="primary"
                      size="small"
                      @click="openPreview(att)"
                    />
                    <VBtn
                      icon="tabler-download"
                      variant="tonal"
                      color="success"
                      size="small"
                      :href="att.download_url"
                    />
                  </div>
                </div>
              </VCard>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Sidebar -->
      <VCol cols="12" lg="4">
        <!-- Metadata Sidebar -->
        <VCard class="glass-card shadow-lg pa-6 mb-8">
          <div class="premium-section-header mb-6 w-100">
            <VIcon icon="tabler-clock" class="me-2 text-info" />
            <span class="text-h5 font-weight-bold">توقيتات السجل</span>
          </div>

          <div class="timeline-simple">
            <div class="timeline-point mb-6">
              <div class="text-caption font-weight-bold text-info uppercase tracking-widest mb-1">
                تاريخ الإنشاء
              </div>
              <div class="d-flex align-center justify-space-between">
                <span class="text-body-1 font-weight-medium">{{ formatDate(contract.created_at) }}</span>
                <VChip size="x-small" variant="tonal" color="info">
                  تلقائي
                </VChip>
              </div>
            </div>

            <VDivider class="mb-6 opacity-10" />

            <div class="timeline-point mb-6">
              <div class="text-caption font-weight-bold text-secondary uppercase tracking-widest mb-1">
                آخر تحديث
              </div>
              <div class="d-flex align-center justify-space-between">
                <span class="text-body-1 font-weight-medium">{{ formatDate(contract.updated_at) }}</span>
              </div>
            </div>

            <VDivider class="mb-6 opacity-10" />

            <div class="timeline-point">
              <div class="text-caption font-weight-bold text-warning uppercase tracking-widest mb-1">
                أرشفة العقد
              </div>
              <p class="text-body-2 opacity-60">
                سيتم تنبيه النظام عند اقتراب تاريخ الانتهاء بـ 30 يوماً.
              </p>
            </div>
          </div>
        </VCard>

        <!-- Actions Sidebar -->
        <VCard class="actions-card shadow-lg pa-6">
          <div class="actions-header mb-6 w-100">
            <VIcon icon="tabler-wand" class="me-2" />
            <span class="text-h5 font-weight-bold">إجراءات سريعة</span>
          </div>

          <VBtn
            block
            variant="flat"
            color="primary"
            prepend-icon="tabler-printer"
            class="action-btn action-btn-print mb-4"
            size="large"
            :loading="isPrinting"
            @click="printContract"
          >
            طباعة مسودة العقد
          </VBtn>

          <VBtn
            block
            variant="flat"
            color="secondary"
            prepend-icon="tabler-clock"
            class="action-btn action-btn-history"
            size="large"
            @click="openActivitiesDialog"
          >
            سجل التعديلات
          </VBtn>
        </VCard>
      </VCol>
    </VRow>

    <!-- Dialogs -->
    <VDialog v-model="isUploadDialogVisible" max-width="500" content-class="premium-dialog">
      <VCard class="glass-card">
        <VCardTitle class="pa-6 primary-gradient text-h4 font-weight-bold">
          رفع وثيقة تعاقدية
        </VCardTitle>
        <VCardText class="pa-6">
          <AppFileInput
            v-model="attachmentUploadForm.file"
            label="اختر ملف الوثيقة *"
            variant="outlined"
            class="premium-input-file"
            accept=".pdf,image/*"
            prepend-inner-icon="tabler-file-upload"
            required
            :error-messages="attachmentUploadForm.errors.file"
          />
          <div class="d-flex gap-3 justify-end mt-6">
            <VBtn variant="tonal" color="secondary" @click="isUploadDialogVisible = false">
              إلغاء
            </VBtn>
            <VBtn color="primary" shadow-primary :loading="attachmentUploadForm.processing" @click="submitAttachment">
              بدء الرفع
            </VBtn>
          </div>
        </VCardText>
      </VCard>
    </VDialog>

    <!-- Preview dialog -->
    <VDialog v-model="showPreviewDialog" max-width="1200" content-class="preview-dialog">
      <VCard class="glass-card overflow-hidden">
        <VCardTitle class="pa-4 bg-surface d-flex align-center justify-space-between">
          <div class="d-flex align-center gap-3">
            <VIcon icon="tabler-eye" color="primary" />
            <span class="font-weight-bold">{{ previewAttachment?.original_filename }}</span>
          </div>
          <VBtn icon="tabler-x" variant="text" size="small" @click="showPreviewDialog = false" />
        </VCardTitle>
        <VDivider />
        <VCardText class="pa-0 preview-container">
          <div v-if="previewAttachment && isImage(previewAttachment.mime_type)" class="image-preview pa-4">
            <img :src="previewAttachment.view_url" :alt="previewAttachment.original_filename || 'معاينة مرفق العقد'" class="rounded-lg shadow-sm w-100" loading="lazy" decoding="async">
          </div>
          <iframe
            v-else-if="previewAttachment && isPdf(previewAttachment.mime_type)"
            :src="previewAttachment.view_url"
            class="pdf-preview-iframe"
          />
          <DsEmptyState
            v-else
            class="pa-8 pa-md-12"
            title="لا معاينة مدمجة"
            description="نوع الملف لا يدعم المعاينة داخل النافذة — افتحه في تبويب جديد."
            icon="tabler-file-alert"
          >
            <VBtn
              :href="previewAttachment?.view_url"
              target="_blank"
              rel="noopener noreferrer"
              color="primary"
              variant="tonal"
            >
              فتح في نافذة جديدة
            </VBtn>
          </DsEmptyState>
        </VCardText>
      </VCard>
    </VDialog>

    <!-- Activities Dialog -->
    <VDialog v-model="isActivitiesDialogVisible" max-width="650" content-class="premium-dialog">
      <VCard class="glass-card">
        <VCardTitle class="pa-6 bg-surface text-h5 font-weight-bold d-flex align-center gap-3">
          <VIcon icon="tabler-history" color="secondary" />
          سجل التعديلات
          <VSpacer />
          <VChip size="small" color="primary" variant="tonal">
            {{ contract.contract_number }}
          </VChip>
        </VCardTitle>
        <VDivider />
        <VCardText class="pa-6">
          <div v-if="isLoadingActivities" class="text-center py-8">
            <VProgressCircular indeterminate color="primary" size="48" />
            <div class="mt-4 text-body-1">
              جاري تحميل السجل...
            </div>
          </div>
          <DsEmptyState
            v-else-if="activities.length === 0"
            compact
            class="py-4"
            title="لا سجلات تعديل بعد"
            description="لم يُسجّل أي نشاط تدقيق لهذا العقد في النظام حتى الآن."
            icon="tabler-history-off"
          />
          <VTimeline v-else side="end" align="start" truncate-line="both" class="activities-timeline">
            <VTimelineItem
              v-for="activity in activities"
              :key="activity.id"
              :dot-color="getActivityColor(activity.action)"
              size="small"
            >
              <template #icon>
                <VIcon :icon="getActivityIcon(activity.action)" size="16" color="white" />
              </template>
              <VCard variant="flat" class="activity-card mb-3">
                <VCardText class="pa-4">
                  <div class="d-flex align-center gap-2 mb-2">
                    <VAvatar size="24" :color="getActivityColor(activity.action)" class="me-1">
                      <VIcon :icon="getActivityIcon(activity.action)" size="14" color="white" />
                    </VAvatar>
                    <span class="text-caption font-weight-bold" :class="`text-${getActivityColor(activity.action)}`">
                      {{ activity.user_name }}
                    </span>
                    <span class="text-caption opacity-50">•</span>
                    <span class="text-caption opacity-60">{{ formatDate(activity.created_at) }}</span>
                  </div>
                  <div class="text-body-2 font-weight-medium mb-2">
                    {{ activity.description }}
                  </div>

                  <!-- Show changes if old/new values exist -->
                  <div v-if="activity.old_value || activity.new_value" class="mt-3 pa-3 bg-surface-variant rounded-lg">
                    <div v-if="activity.old_value" class="d-flex align-center gap-2 mb-1">
                      <VIcon icon="tabler-arrow-left" size="14" color="error" />
                      <span class="text-caption text-error">قبل:</span>
                      <span class="text-caption text-truncate">{{ activity.old_value }}</span>
                    </div>
                    <div v-if="activity.new_value" class="d-flex align-center gap-2">
                      <VIcon icon="tabler-arrow-right" size="14" color="success" />
                      <span class="text-caption text-success">بعد:</span>
                      <span class="text-caption text-truncate">{{ activity.new_value }}</span>
                    </div>
                  </div>
                </VCardText>
              </VCard>
            </VTimelineItem>
          </VTimeline>
        </VCardText>
        <VDivider />
        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn variant="tonal" color="secondary" @click="isActivitiesDialogVisible = false">
            إغلاق
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style lang="scss" scoped>
.premium-page-container {
  max-width: min(1440px, var(--app-content-max-width, 100%));
width: 100%;
  margin: 0 auto;
  padding: 2rem 1.5rem;
  animation: fadeIn 0.8s cubic-bezier(0.4, 0, 0.2, 1);
}

@keyframes fadeIn {
  from { opacity: 0; transform: translateY(20px); }
  to { opacity: 1; transform: translateY(0); }
}

.glass-card {
  background: rgba(var(--v-theme-surface), 0.7) !important;
  backdrop-filter: blur(12px) saturate(180%) !important;
  -webkit-backdrop-filter: blur(12px) saturate(180%) !important;
  border: 1px solid rgba(255, 255, 255, 0.08) !important;
  border-radius: 28px !important;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.08) !important;
}

.primary-gradient { background: linear-gradient(135deg, var(--brand-primary) 0%, var(--brand-secondary) 100%) !important; }
.info-gradient { background: linear-gradient(135deg, var(--brand-accent) 0%, var(--brand-primary) 100%) !important; }
.success-gradient { background: linear-gradient(135deg, #10b981 0%, #047857 100%) !important; }
.warning-gradient { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important; }

.info-icon-wrapper {
  width: 48px;
  height: 48px;
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.premium-section-header {
  display: flex;
  align-items: center;
  border-bottom: 2px solid rgba(var(--v-theme-primary), 0.1);
  padding-bottom: 0.5rem;
  width: fit-content;
}

.info-item-box {
  background: rgba(var(--v-theme-surface), 0.4);
  border: 1px solid rgba(var(--v-border-color), 0.05);
  border-radius: 20px;
}

.notes-paper-card {
  background: linear-gradient(to bottom right, rgba(var(--v-theme-primary), 0.02), rgba(var(--v-theme-surface), 0.5)) !important;
  border: 1px dashed rgba(var(--v-theme-primary), 0.2) !important;
  border-radius: 20px;
}

.terms-card {
  border: 1px solid rgba(var(--v-border-color), 0.1) !important;
  background: rgba(var(--v-theme-surface), 0.2) !important;
  border-radius: 20px;
}

.attachment-glass-item {
  background: rgba(var(--v-theme-surface), 0.4);
  border: 1px solid rgba(var(--v-border-color), 0.08) !important;
  border-radius: 16px;
  transition: all 0.2s ease;
  &:hover {
    background: rgba(var(--v-theme-surface), 0.8);
    border-color: rgba(var(--v-theme-primary), 0.3) !important;
  }
}

.doc-avatar {
  width: 48px;
  height: 48px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.preview-container {
  min-height: 600px;
  background: #f8fafc;
}

.pdf-preview-iframe {
  width: 100%;
  height: 800px;
  border: none;
}

.premium-btn {
  font-weight: 700;
  border-radius: 16px;
}

.status-chip-bold {
  font-weight: 700;
  letter-spacing: 0.5px;
}

.line-height-relaxed { line-height: 1.8; }
.shadow-primary { box-shadow: 0 8px 20px rgba(var(--brand-primary-rgb), 0.3) !important; }
.shadow-xs { box-shadow: 0 2px 8px rgba(0,0,0,0.05); }

.stat-hover-card {
  transition: all 0.3s ease;
  &:hover {
    transform: translateY(-8px);
    box-shadow: 0 12px 30px rgba(0,0,0,0.1) !important;
  }
}

.premium-input-file {
  :deep(.v-field) {
    border-radius: 16px !important;
    background: rgba(var(--v-theme-surface), 0.5) !important;
  }
}

.premium-input {
  :deep(.v-field) {
    border-radius: 12px !important;
    background: rgba(var(--v-theme-surface), 0.5) !important;
  }
}

.premium-dialog {
  .v-overlay__content {
    border-radius: 32px !important;
    overflow: hidden;
  }
}

.activities-timeline {
  :deep(.v-timeline-divider__dot) {
    border-radius: 50% !important;
  }
}

.activity-card {
  background: rgba(var(--v-theme-surface), 0.5) !important;
  border-radius: 12px;
  border: 1px solid rgba(var(--v-border-color), 0.08);
}

/* Actions Sidebar Styling — Design System (لوجو) */
.actions-card {
  background: linear-gradient(145deg, var(--brand-secondary) 0%, #111827 100%) !important;
  border: 1px solid rgba(var(--brand-primary-rgb), 0.2) !important;
  border-radius: 20px !important;
  box-shadow: 0 10px 40px rgba(0, 0, 0, 0.4) !important;
}

.actions-header {
  display: flex;
  align-items: center;
  padding-bottom: 0.75rem;
  border-bottom: 1px solid rgba(255, 255, 255, 0.08);
  color: rgba(255, 255, 255, 0.92);
}

.action-btn {
  font-weight: 600 !important;
  border-radius: 12px !important;
  text-transform: none !important;
  letter-spacing: 0 !important;
  height: 48px !important;
  font-size: 15px !important;
  transition: all 0.2s ease !important;
}

.action-btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 8px 20px rgba(0, 0, 0, 0.3) !important;
}

/* Print Button - Purple */
.action-btn-print {
  background: linear-gradient(135deg, var(--brand-primary) 0%, var(--brand-secondary) 100%) !important;
  color: white !important;
  box-shadow: 0 4px 15px rgba(var(--brand-primary-rgb), 0.4) !important;
}

.action-btn-print:hover {
  box-shadow: 0 6px 20px rgba(var(--brand-primary-rgb), 0.4) !important;
}

/* Email Button — Accent (لوجو) */
.action-btn-email {
  background: linear-gradient(135deg, var(--brand-accent) 0%, var(--brand-primary) 100%) !important;
  color: #fff !important;
  box-shadow: 0 4px 15px rgba(var(--brand-accent-rgb), 0.3) !important;
}

.action-btn-email:hover {
  background: linear-gradient(135deg, var(--brand-primary) 0%, var(--brand-secondary) 100%) !important;
  box-shadow: 0 6px 20px rgba(var(--brand-primary-rgb), 0.4) !important;
}

/* History Button — محايد */
.action-btn-history {
  background: rgba(255, 255, 255, 0.05) !important;
  color: rgba(255, 255, 255, 0.7) !important;
  border: 1px solid rgba(255, 255, 255, 0.1) !important;
}

.action-btn-history:hover {
  background: rgba(255, 255, 255, 0.08) !important;
  color: rgba(255, 255, 255, 0.92) !important;
}
</style>
