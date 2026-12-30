<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import AppPageHeader from '@/components/AppPageHeader.vue'
import { usePayBank } from '@/composables/usePayBank'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { paymentMethodLabel } from '@/constants/paymentMethods'

const props = defineProps<{
  request: {
    id: number
    user: { id: number; name: string; employee_code: string | null } | null
    amount: number
    reason: string
    payment_method?: string | null
    bank_account_id?: number | null
    repayment_type: string
    installment_months: number | null
    monthly_deduction: number | null
    expected_repayment_date: string | null
    status: string
    hr_notes: string | null
    admin_notes: string | null
    hr_reviewed_by: number | null
    hr_reviewed_at: string | null
    hrReviewer: { id: number; name: string } | null
    admin_reviewed_by: number | null
    admin_reviewed_at: string | null
    adminReviewer: { id: number; name: string } | null
    rejection_reason: string | null
    disbursement_date: string | null
    remaining_balance: number
    attachment: string | null
    repayment_start_date?: string | null
    created_at: string
  }
  canApprove: boolean
  schedule: { month: number; year: number; amount: number; status: 'paid' | 'due' | 'postponed'; locked: boolean }[]
  canPostpone: boolean
  canRequestPostpone: boolean
  postponeRequests: { id: number; month: number; year: number; status: 'pending' | 'approved' | 'rejected'; reason: string | null; rejection_reason: string | null }[]
}>()

const requestStatus = {
  pending: { label: 'بانتظار الاعتماد', color: 'warning' },
  approved: { label: 'مقبول', color: 'success' },
  rejected: { label: 'مرفوض', color: 'error' },
}

const isPending = (row: { month: number; year: number }) =>
  props.postponeRequests.some(r => r.status === 'pending' && r.month === row.month && r.year === row.year)

const startMonth = computed(() => {
  const [year, month] = (props.request.repayment_start_date ?? '').split('-').map(Number)

  return year ? `${month}/${year}` : ''
})

const endMonth = computed(() => {
  const last = props.schedule.at(-1)
  if (last)
    return `${last.month}/${last.year}`
  const [year, month] = (props.request.repayment_start_date ?? '').split('-').map(Number)
  if (!year || !props.request.installment_months)
    return ''
  const d = new Date(year, month - 1 + props.request.installment_months - 1, 1)

  return `${d.getMonth() + 1}/${d.getFullYear()}`
})

// نافذة السبب: طلب ترحيل شهر، أو رفض طلب
const reasonDialog = ref<{ title: string; url: string; data: Record<string, number>; field: string } | null>(null)
const reasonText = ref('')

function askPostpone(row: { month: number; year: number }) {
  reasonText.value = ''
  reasonDialog.value = { title: `طلب ترحيل قسط ${row.month}/${row.year}`, url: `/hr/salary-advance-requests/${props.request.id}/postpone-request`, data: { month: row.month, year: row.year }, field: 'reason' }
}

function askRejectPostpone(r: { id: number; month: number; year: number }) {
  reasonText.value = ''
  reasonDialog.value = { title: `رفض ترحيل قسط ${r.month}/${r.year}`, url: `/hr/salary-advance-requests/${props.request.id}/postponements/${r.id}/reject`, data: {}, field: 'rejection_reason' }
}

function sendPostpone(url: string, data: Record<string, any> = {}) {
  router.post(url, data, {
    preserveScroll: true,
    onStart: () => { processing.value = true },
    onFinish: () => { processing.value = false; reasonDialog.value = null },
  })
}

const scheduleStatus = {
  paid: { label: 'مدفوع', color: 'success' },
  due: { label: 'مستحق', color: 'warning' },
  postponed: { label: 'مرحّل', color: 'secondary' },
}

function togglePostpone(row: { month: number; year: number; status: string }) {
  const url = `/hr/salary-advance-requests/${props.request.id}/postpone`
  const data = { month: row.month, year: row.year }
  const options = {
    preserveScroll: true,
    onStart: () => { processing.value = true },
    onFinish: () => { processing.value = false },
  }
  if (row.status === 'postponed')
    router.delete(url, { data, ...options })
  else
    router.post(url, data, options)
}

const isApprovalDialogOpen = ref(false)
const isRejectionDialogOpen = ref(false)
const actionType = ref<'hr' | 'admin' | 'disburse' | ''>('')
const rejectionReason = ref('')
const processing = ref(false)

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending_hr_review: 'warning',
    pending_admin_review: 'info',
    approved: 'success',
    rejected: 'error',
    disbursed: 'primary',
    repaid: 'success',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    pending_hr_review: 'قيد مراجعة HR',
    pending_admin_review: 'قيد مراجعة Admin',
    approved: 'موافق عليه',
    rejected: 'مرفوض',
    disbursed: 'تم الصرف',
    repaid: 'تم السداد',
  }
  return labels[status] || 'غير محدد'
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount)
}

const { banks, needsBank, bankAccountId, payload } = usePayBank(() => props.request.payment_method, () => props.request.bank_account_id)

function openConfirmDialog(type: 'hr' | 'admin' | 'disburse') {
  actionType.value = type
  isApprovalDialogOpen.value = true
}

function openRejectDialog(type: 'hr' | 'admin') {
  actionType.value = type
  rejectionReason.value = ''
  isRejectionDialogOpen.value = true
}

function confirmAction() {
  processing.value = true
  let url = ''

  if (actionType.value === 'hr')
    url = `/hr/salary-advance-requests/${props.request.id}/approve-hr`
  else if (actionType.value === 'admin')
    url = `/hr/salary-advance-requests/${props.request.id}/approve-admin`
  else if (actionType.value === 'disburse')
    url = `/hr/salary-advance-requests/${props.request.id}/disburse`

  router.post(url, actionType.value === 'disburse' ? payload() : {}, {
    preserveScroll: true,
    onFinish: () => {
      processing.value = false
      isApprovalDialogOpen.value = false
    },
  })
}

function submitRejection() {
  processing.value = true
  let url = ''

  if (actionType.value === 'hr')
    url = `/hr/salary-advance-requests/${props.request.id}/reject-hr`
  else if (actionType.value === 'admin')
    url = `/hr/salary-advance-requests/${props.request.id}/reject-admin`

  router.post(url, {
    rejection_reason: rejectionReason.value.trim(),
  }, {
    preserveScroll: true,
    onFinish: () => {
      processing.value = false
      isRejectionDialogOpen.value = false
    },
  })
}
</script>

<template>
  <Head :title="`تفاصيل السلفة - ${request.user?.name || ''}`" />

  <div class="salary-advance-show" dir="rtl">
    <AppPageHeader
      title="تفاصيل طلب السلفة"
      icon="tabler-report-money"
    >
      <template #meta>
        <p>رقم الطلب #{{ request.id }}</p>
      </template>
      <template #actions>
        <VBtn
          variant="tonal"
          color="secondary"
          prepend-icon="tabler-history"
          @click="router.visit('/hr/salary-advance-requests')"
        >
          سجل الطلبات
        </VBtn>
      </template>
    </AppPageHeader>

    <VRow>
      <!-- Left Column: Details -->
      <VCol cols="12" lg="8">
        <VCard class="mb-6">
          <VCardTitle class="pa-6 border-bottom d-flex align-center gap-3">
            <VIcon icon="tabler-info-circle" color="primary" />
            <span>معلومات الطلب</span>
            <VSpacer />
            <VChip :color="getStatusColor(request.status)" variant="tonal" class="font-weight-bold">
              {{ getStatusLabel(request.status) }}
            </VChip>
          </VCardTitle>

          <VCardText class="pa-6">
            <VRow>
              <VCol cols="12" sm="6">
                <div class="detail-item">
                  <span class="text-caption text-medium-emphasis d-block mb-1">الموظف</span>
                  <div class="d-flex align-center gap-3">
                    <VAvatar color="primary" variant="tonal" size="40">
                      {{ request.user?.name?.charAt(0) }}
                    </VAvatar>
                    <div>
                      <p class="text-body-1 font-weight-bold mb-0">
                        {{ request.user?.name }}
                      </p>
                      <p class="text-caption text-medium-emphasis mb-0">
                        {{ request.user?.employee_code || '---' }}
                      </p>
                    </div>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="6">
                <div class="detail-item text-end">
                  <span class="text-caption text-medium-emphasis d-block mb-1">المبلغ المطلوب</span>
                  <h3 class="text-h4 font-weight-black text-primary">
                    {{ formatCurrency(request.amount) }}
                  </h3>
                </div>
              </VCol>

              <VCol cols="12">
                <VDivider class="my-4 opacity-50" />
              </VCol>

              <VCol cols="12" sm="4">
                <div class="detail-item">
                  <span class="text-caption text-medium-emphasis d-block mb-1">نوع السداد</span>
                  <div class="d-flex align-center gap-2">
                    <VIcon :icon="request.repayment_type === 'installments' ? 'tabler-calendar-stats' : 'tabler-cash-banknote'" size="20" class="text-primary" />
                    <span class="text-body-1 font-weight-medium">{{ request.repayment_type === 'single' ? 'دفعة واحدة' : 'أقساط' }}</span>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="4">
                <div class="detail-item">
                  <span class="text-caption text-medium-emphasis d-block mb-1">طريقة الدفع</span>
                  <p class="text-body-1">{{ paymentMethodLabel(request.payment_method) }}</p>
                </div>
              </VCol>

              <VCol v-if="request.repayment_type === 'installments'" cols="12" sm="4">
                <div class="detail-item">
                  <span class="text-caption text-medium-emphasis d-block mb-1">عدد الأقساط</span>
                  <p class="text-body-1 font-weight-medium">
                    {{ request.installment_months }} شهر
                  </p>
                </div>
              </VCol>

              <VCol v-if="request.repayment_type === 'installments'" cols="12" sm="4">
                <div class="detail-item">
                  <span class="text-caption text-medium-emphasis d-block mb-1">القسط الشهري</span>
                  <p class="text-body-1 font-weight-bold text-success">
                    {{ formatCurrency(request.monthly_deduction || 0) }}
                  </p>
                </div>
              </VCol>

              <VCol v-if="request.repayment_type === 'installments' && (startMonth || endMonth)" cols="12" sm="4">
                <div class="detail-item">
                  <span class="text-caption text-medium-emphasis d-block mb-1">بداية الخصم / آخر قسط</span>
                  <p class="text-body-1 font-weight-medium">
                    {{ startMonth || 'شهر الصرف' }}<template v-if="endMonth"> — {{ endMonth }}</template>
                  </p>
                </div>
              </VCol>

              <VCol v-if="request.repayment_type === 'single'" cols="12" sm="8">
                <div class="detail-item">
                  <span class="text-caption text-medium-emphasis d-block mb-1">تاريخ السداد المتوقع</span>
                  <p class="text-body-1 font-weight-medium">
                    {{ formatDate(request.expected_repayment_date) }}
                  </p>
                </div>
              </VCol>

              <VCol cols="12">
                <div class="detail-item rounded-lg bg-light-surface pa-4 border mt-2">
                  <span class="text-caption text-medium-emphasis d-block mb-2">سبب الطلب</span>
                  <p class="text-body-1 mb-0 leading-relaxed">
                    {{ request.reason }}
                  </p>
                </div>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>

        <VCard v-if="schedule.length" class="mb-6">
          <VCardTitle class="pa-6 border-bottom">
            جدول السداد
          </VCardTitle>
          <VTable>
            <thead>
              <tr>
                <th>الشهر</th>
                <th>المبلغ</th>
                <th>الحالة</th>
                <th />
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in schedule" :key="`${row.year}-${row.month}`">
                <td>{{ row.month }}/{{ row.year }}</td>
                <td>{{ formatCurrency(row.amount) }}</td>
                <td>
                  <VChip size="small" variant="tonal" :color="scheduleStatus[row.status].color">
                    {{ scheduleStatus[row.status].label }}
                  </VChip>
                </td>
                <td class="text-end">
                  <VBtn
                    v-if="canPostpone && row.status !== 'paid' && !row.locked"
                    size="small"
                    variant="text"
                    :disabled="processing"
                    @click="togglePostpone(row)"
                  >
                    {{ row.status === 'postponed' ? 'إلغاء الترحيل' : 'ترحيل' }}
                  </VBtn>
                  <VBtn
                    v-if="canRequestPostpone && row.status === 'due' && !row.locked && !isPending(row)"
                    size="small"
                    variant="text"
                    :disabled="processing"
                    @click="askPostpone(row)"
                  >
                    طلب ترحيل
                  </VBtn>
                </td>
              </tr>
            </tbody>
          </VTable>
        </VCard>

        <VCard v-if="postponeRequests.some(r => r.status !== 'approved' || r.reason)" class="mb-6">
          <VCardTitle class="pa-6 border-bottom">
            طلبات الترحيل
          </VCardTitle>
          <VTable>
            <tbody>
              <tr v-for="r in postponeRequests" :key="r.id">
                <td>{{ r.month }}/{{ r.year }}</td>
                <td>
                  <VChip size="small" variant="tonal" :color="requestStatus[r.status].color">
                    {{ requestStatus[r.status].label }}
                  </VChip>
                </td>
                <td>
                  {{ r.reason }}
                  <div v-if="r.rejection_reason" class="text-error">
                    سبب الرفض: {{ r.rejection_reason }}
                  </div>
                </td>
                <td class="text-end">
                  <template v-if="canPostpone && r.status === 'pending'">
                    <VBtn size="small" variant="tonal" color="success" class="ma-1" :disabled="processing" @click="sendPostpone(`/hr/salary-advance-requests/${request.id}/postponements/${r.id}/approve`)">
                      قبول
                    </VBtn>
                    <VBtn size="small" variant="tonal" color="error" class="ma-1" :disabled="processing" @click="askRejectPostpone(r)">
                      رفض
                    </VBtn>
                  </template>
                </td>
              </tr>
            </tbody>
          </VTable>
        </VCard>

        <!-- Attachment Section -->
        <VCard v-if="request.attachment" class="mb-6">
          <VCardTitle class="pa-6 border-bottom d-flex align-center gap-3">
            <VIcon icon="tabler-paperclip" size="20" color="primary" />
            <span>المرفقات</span>
          </VCardTitle>
          <VCardText class="pa-6">
            <div class="d-flex align-center pa-4 rounded-lg bg-light-surface border">
              <VIcon icon="tabler-file-pdf" size="40" color="error" class="me-4" />
              <div>
                <p class="text-body-1 font-weight-medium mb-1">
                  مستند داعم للطلب
                </p>
                <VBtn
                  variant="text"
                  color="primary"
                  size="small"
                  class="px-0"
                  prepend-icon="tabler-external-link"
                  :href="`/storage/${request.attachment}`"
                  target="_blank"
                >
                  عرض المرفق
                </VBtn>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Right Column: Approval Status & Summary -->
      <VCol cols="12" lg="4">
        <!-- Progress Summary -->
        <VCard v-if="request.status === 'disbursed' || request.status === 'repaid'" class="mb-6 overflow-hidden">
          <VCardText class="pa-6">
            <h6 class="text-subtitle-1 font-weight-bold mb-4">
              حالة السداد
            </h6>
            <div class="d-flex align-center justify-space-between mb-2">
              <span class="text-caption text-medium-emphasis">الرصيد المتبقي</span>
              <span class="text-body-1 font-weight-bold text-error">{{ formatCurrency(request.remaining_balance) }}</span>
            </div>
            <VProgressLinear
              :model-value="((request.amount - request.remaining_balance) / request.amount) * 100"
              height="8"
              rounded
              color="success"
              class="mb-4"
            />
            <div class="d-flex align-center justify-space-between text-caption">
              <span>تم سداد: {{ formatCurrency(request.amount - request.remaining_balance) }}</span>
              <span>الإجمالي: {{ formatCurrency(request.amount) }}</span>
            </div>
          </VCardText>
        </VCard>

        <!-- Approval Workflow -->
        <VCard class="mb-6">
          <VCardTitle class="pa-6 border-bottom">
            حالة الاعتمادات
          </VCardTitle>
          <VCardText class="pa-6">
            <div class="workflow-timeline position-relative ps-6">
              <!-- HR Review -->
              <div class="timeline-item mb-8 position-relative">
                <div :class="`timeline-marker ${request.hr_reviewed_at ? 'bg-success' : 'bg-warning'}`" />
                <h6 class="text-subtitle-2 font-weight-bold mb-1">
                  مراجعة الموارد البشرية (HR)
                </h6>
                <div v-if="request.hrReviewer" class="d-flex align-center gap-2 mb-2">
                  <VAvatar size="24" color="secondary" variant="tonal">
                    {{ request.hrReviewer.name.charAt(0) }}
                  </VAvatar>
                  <span class="text-caption">{{ request.hrReviewer.name }}</span>
                  <VSpacer />
                  <span class="text-caption text-medium-emphasis">{{ formatDate(request.hr_reviewed_at) }}</span>
                </div>
                <VAlert v-if="request.hr_notes" size="x-small" density="compact" variant="tonal" class="mt-2 text-caption">
                  {{ request.hr_notes }}
                </VAlert>
                <div v-if="!request.hr_reviewed_at" class="text-caption text-warning d-flex align-center gap-1 mt-1">
                  <VIcon icon="tabler-clock" size="14" />
                  بانتظار المراجعة
                </div>
              </div>

              <!-- Admin Review -->
              <div class="timeline-item position-relative">
                <div :class="`timeline-marker ${request.admin_reviewed_at ? 'bg-success' : request.hr_reviewed_at ? 'bg-warning' : 'bg-light'}`" />
                <h6 class="text-subtitle-2 font-weight-bold mb-1">
                  اعتماد الإدارة العامة
                </h6>
                <div v-if="request.adminReviewer" class="d-flex align-center gap-2 mb-2">
                  <VAvatar size="24" color="secondary" variant="tonal">
                    {{ request.adminReviewer.name.charAt(0) }}
                  </VAvatar>
                  <span class="text-caption">{{ request.adminReviewer.name }}</span>
                  <VSpacer />
                  <span class="text-caption text-medium-emphasis">{{ formatDate(request.admin_reviewed_at) }}</span>
                </div>
                <VAlert v-if="request.admin_notes" size="x-small" density="compact" variant="tonal" class="mt-2 text-caption">
                  {{ request.admin_notes }}
                </VAlert>
                <div v-if="!request.admin_reviewed_at && request.hr_reviewed_at && request.status !== 'rejected'" class="text-caption text-warning d-flex align-center gap-1 mt-1">
                  <VIcon icon="tabler-clock" size="14" />
                  بانتظار الاعتماد النهائي
                </div>
              </div>
            </div>

            <!-- Rejection Reason if any -->
            <VAlert v-if="request.rejection_reason" color="error" variant="tonal" class="mt-6 border-0">
              <h6 class="text-subtitle-2 font-weight-bold mb-1">
                سبب الرفض:
              </h6>
              <p class="text-body-2 mb-0">
                {{ request.rejection_reason }}
              </p>
            </VAlert>
          </VCardText>
        </VCard>

        <!-- Actions Card -->
        <VCard v-if="canApprove" class="border-primary-left">
          <VCardText class="pa-6">
            <h6 class="text-subtitle-1 font-weight-bold mb-4">
              إجراءات المدير
            </h6>
            <div class="d-flex flex-column gap-3">
              <!-- HR Actions -->
              <template v-if="request.status === 'pending_hr_review'">
                <VBtn
                  block
                  color="success"
                  prepend-icon="tabler-check"
                  @click="openConfirmDialog('hr')"
                >
                  موافقة HR
                </VBtn>
                <VBtn
                  block
                  variant="outlined"
                  color="error"
                  prepend-icon="tabler-x"
                  @click="openRejectDialog('hr')"
                >
                  رفض الطلب
                </VBtn>
              </template>

              <!-- Admin Actions -->
              <template v-if="request.status === 'pending_admin_review'">
                <VBtn
                  block
                  color="success"
                  prepend-icon="tabler-shield-check"
                  @click="openConfirmDialog('admin')"
                >
                  اعتماد نهائي
                </VBtn>
                <VBtn
                  block
                  variant="outlined"
                  color="error"
                  prepend-icon="tabler-x"
                  @click="openRejectDialog('admin')"
                >
                  رفض نهائي
                </VBtn>
              </template>

              <!-- Disbursement -->
              <template v-if="request.status === 'approved'">
                <VBtn
                  block
                  color="primary"
                  prepend-icon="tabler-cash"
                  @click="openConfirmDialog('disburse')"
                >
                  تسجيل صرف السلفة
                </VBtn>
              </template>

              <div
                v-if="!['pending_hr_review', 'pending_admin_review', 'approved'].includes(request.status)"
                class="pa-2 dashed-border rounded-lg"
              >
                <DsEmptyState
                  compact
                  :premium="false"
                  title="لا إجراءات متاحة"
                  description="حالة الطلب الحالية لا تتطلب موافقة أو صرفاً من هذه الشاشة."
                  icon="tabler-lock"
                />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Dialogs -->
    <VDialog :model-value="!!reasonDialog" max-width="500" @update:model-value="reasonDialog = null">
      <VCard v-if="reasonDialog">
        <VCardTitle>{{ reasonDialog.title }}</VCardTitle>
        <VCardText>
          <AppTextarea v-model="reasonText" label="السبب (اختياري)" maxlength="500" rows="3" />
        </VCardText>
        <VCardActions class="justify-end">
          <VBtn variant="text" color="secondary" @click="reasonDialog = null">
            إلغاء
          </VBtn>
          <VBtn color="primary" :loading="processing" @click="sendPostpone(reasonDialog.url, { ...reasonDialog.data, [reasonDialog.field]: reasonText.trim() })">
            تأكيد
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
    <!-- Approval Confirmation -->
    <VDialog v-model="isApprovalDialogOpen" max-width="500">
      <VCard class="pa-4 shadow-xl">
        <VCardTitle class="text-center text-h5 font-weight-bold pt-6">
          تأكيد الموافقة
        </VCardTitle>
        <VCardText class="text-center py-6">
          <div class="mb-4 rounded-circle bg-light-success d-inline-flex pa-4 mx-auto">
            <VIcon icon="tabler-check" size="40" color="success" />
          </div>
          <p class="text-body-1">
            هل أنت متأكد من رغبتك في الموافقة على هذا الطلب؟
          </p>
          <p v-if="actionType === 'disburse'" class="text-warning text-caption font-weight-bold">
            سيتم تسجيل صرف المبلغ للموظف وتغيير حالة الطلب
          </p>
          <AppSelect
            v-if="actionType === 'disburse' && needsBank"
            v-model="bankAccountId"
            :items="banks"
            label="الحساب البنكي *"
            class="mt-4 text-start"
          />
        </VCardText>
        <VCardActions class="pb-6 justify-center gap-4">
          <VBtn variant="tonal" color="secondary" size="large" @click="isApprovalDialogOpen = false">
            إلغاء
          </VBtn>
          <VBtn color="success" size="large" :loading="processing" :disabled="actionType === 'disburse' && needsBank && !bankAccountId" @click="confirmAction">
            نعم، موافق
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Rejection Dialog -->
    <VDialog v-model="isRejectionDialogOpen" max-width="500">
      <VCard class="pa-4 shadow-xl">
        <VCardTitle class="text-h5 font-weight-bold pt-6">
          رفض الطلب
        </VCardTitle>
        <VCardText class="py-4">
          <p class="text-body-2 mb-4">
            يرجى توضيح سبب الرفض ليظهر للموظف: (اختياري)
          </p>
          <AppTextarea
            v-model="rejectionReason"
            placeholder="سبب الرفض..."
            rows="3"
            auto-grow
            class="mb-2"
          />
        </VCardText>
        <VCardActions class="pb-6 justify-end gap-2">
          <VBtn variant="text" color="secondary" @click="isRejectionDialogOpen = false">
            إلغاء
          </VBtn>
          <VBtn
            color="error"
            class="px-8"
            :loading="processing"
            @click="submitRejection"
          >
            تأكيد الرفض
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped>
.border-bottom {
  border-bottom: 1px solid rgba(var(--v-border-color), 0.1) !important;
}

.border-primary-left {
  border-left: 4px solid rgb(var(--v-theme-primary)) !important;
}

.bg-light-surface {
  background-color: rgba(var(--v-theme-on-surface), 0.03) !important;
}

.bg-light-success {
  background-color: rgba(var(--v-theme-success), 0.1) !important;
}

.workflow-timeline::before {
  content: '';
  position: absolute;
  top: 0;
  bottom: 0;
  left: 0;
  width: 2px;
  background: rgba(var(--v-border-color), 0.1);
}

.timeline-marker {
  position: absolute;
  left: -20px;
  top: 8px;
  width: 12px;
  height: 12px;
  border-radius: 50%;
  border: 2px solid rgb(var(--v-theme-surface));
  z-index: 1;
}

.dashed-border {
  border: 1px dashed rgba(var(--v-border-color), 0.3) !important;
}

.leading-relaxed { line-height: 1.6; }
</style>
