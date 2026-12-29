<script setup lang="ts">
import { ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { formatDate } from '@/utils/date'

const props = defineProps<{
  request: {
    id: number
    user: { id: number; name: string; employee_code: string | null } | null
    date: string
    start_time: string | null
    end_time: string | null
    duration_minutes: number
    type: string
    reason: string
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
    attachment: string | null
    created_at: string
  }
  canApprove: boolean
}>()

const isApprovalDialogOpen = ref(false)
const isRejectionDialogOpen = ref(false)
const actionType = ref<'hr' | 'admin' | ''>('')
const rejectionReason = ref('')
const processing = ref(false)

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending: 'warning',
    pending_hr_review: 'warning',
    hr_approved: 'info',
    pending_admin_review: 'info',
    approved: 'success',
    rejected: 'error',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    pending: 'قيد الانتظار',
    pending_hr_review: 'قيد مراجعة HR',
    hr_approved: 'موافق عليه من HR',
    pending_admin_review: 'قيد اعتماد الإدارة',
    approved: 'موافق عليه',
    rejected: 'مرفوض',
  }
  return labels[status] || 'غير محدد'
}

function getTypeLabel(type: string) {
  const labels: Record<string, string> = {
    half_day: 'نصف يوم',
    early_leave: 'خروج مبكر',
    late_arrival: 'تأخر عن الحضور',
    other: 'أخرى',
  }
  return labels[type] || type
}

function formatDuration(minutes: number) {
  if (!minutes)
    return '-'
  const hours = Math.floor(minutes / 60)
  const mins = minutes % 60
  if (hours > 0 && mins > 0)
    return `${hours} ساعة ${mins} دقيقة`
  else if (hours > 0)
    return `${hours} ساعة`
  else
    return `${mins} دقيقة`
}

function openConfirmDialog(type: 'hr' | 'admin') {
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
    url = `/hr/short-leave-requests/${props.request.id}/approve-hr`
  else if (actionType.value === 'admin')
    url = `/hr/short-leave-requests/${props.request.id}/approve-admin`

  router.post(url, {}, {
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
    url = `/hr/short-leave-requests/${props.request.id}/reject-hr`
  else if (actionType.value === 'admin')
    url = `/hr/short-leave-requests/${props.request.id}/reject-admin`

  router.post(url, {
    reason: rejectionReason.value.trim(),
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
  <Head :title="`تفاصيل الإجازة القصيرة - ${request.user?.name || ''}`" />

  <div class="short-leave-show" dir="rtl">
    <!-- Header -->
    <div class="d-flex justify-space-between align-center mb-6">
      <div>
        <div class="d-flex align-center gap-2 mb-1">
          <VBtn
            icon="tabler-arrow-right"
            variant="text"
            size="small"
            color="secondary"
            @click="router.visit('/hr/short-leave-requests')"
          />
          <h4 class="text-h4 font-weight-bold">
            تفاصيل الإجازة القصيرة
          </h4>
        </div>
        <p class="text-subtitle-1 text-medium-emphasis ms-10 mb-0">
          رقم الطلب #{{ request.id }}
        </p>
      </div>

      <div class="d-flex gap-3">
        <VBtn
          variant="tonal"
          color="secondary"
          prepend-icon="tabler-list"
          @click="router.visit('/hr/short-leave-requests')"
        >
          قائمة الطلبات
        </VBtn>
      </div>
    </div>

    <VRow>
      <!-- Left Column: Details -->
      <VCol cols="12" lg="8">
        <VCard class="glass-card border-0 shadow-sm mb-6">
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
                  <span class="text-caption text-medium-emphasis d-block mb-1">نوع الإجازة</span>
                  <h3 class="text-h5 font-weight-bold text-primary">
                    {{ getTypeLabel(request.type) }}
                  </h3>
                </div>
              </VCol>

              <VCol cols="12">
                <VDivider class="my-4 opacity-50" />
              </VCol>

              <VCol cols="12" sm="4">
                <div class="detail-item">
                  <span class="text-caption text-medium-emphasis d-block mb-1">التاريخ</span>
                  <div class="d-flex align-center gap-2">
                    <VIcon icon="tabler-calendar" size="20" class="text-primary" />
                    <span class="text-body-1 font-weight-medium">{{ formatDate(request.date) }}</span>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="4">
                <div class="detail-item">
                  <span class="text-caption text-medium-emphasis d-block mb-1">الوقت</span>
                  <div class="d-flex align-center gap-2">
                    <VIcon icon="tabler-clock" size="20" class="text-info" />
                    <span class="text-body-1 font-weight-medium">
                      {{ request.start_time || '-' }} - {{ request.end_time || '-' }}
                    </span>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="4">
                <div class="detail-item">
                  <span class="text-caption text-medium-emphasis d-block mb-1">المدة</span>
                  <div class="d-flex align-center gap-2">
                    <VIcon icon="tabler-hourglass" size="20" class="text-success" />
                    <span class="text-body-1 font-weight-bold text-success">{{ formatDuration(request.duration_minutes) }}</span>
                  </div>
                </div>
              </VCol>

              <VCol cols="12">
                <div class="detail-item rounded-lg bg-light-surface pa-4 border mt-2">
                  <span class="text-caption text-medium-emphasis d-block mb-2">السبب</span>
                  <p class="text-body-1 mb-0 leading-relaxed">
                    {{ request.reason }}
                  </p>
                </div>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>

        <!-- Attachment Section -->
        <VCard v-if="request.attachment" class="glass-card border-0 shadow-sm mb-6">
          <VCardTitle class="pa-6 border-bottom d-flex align-center gap-3">
            <VIcon icon="tabler-paperclip" size="20" color="primary" />
            <span>المرفقات</span>
          </VCardTitle>
          <VCardText class="pa-6">
            <div class="d-flex align-center pa-4 rounded-lg bg-light-surface border">
              <VIcon icon="tabler-file" size="40" color="primary" class="me-4" />
              <div>
                <p class="text-body-1 font-weight-medium mb-1">
                  مرفق الطلب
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

      <!-- Right Column: Approval Status -->
      <VCol cols="12" lg="4">
        <!-- Approval Workflow -->
        <VCard class="glass-card border-0 shadow-sm mb-6">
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
        <VCard v-if="canApprove" class="glass-card border-0 shadow-sm border-primary-left">
          <VCardText class="pa-6">
            <h6 class="text-subtitle-1 font-weight-bold mb-4">
              إجراءات المدير
            </h6>
            <div class="d-flex flex-column gap-3">
              <!-- HR Actions -->
              <template v-if="request.status === 'pending' || request.status === 'pending_hr_review'">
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
              <template v-if="request.status === 'hr_approved' || request.status === 'pending_admin_review'">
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

              <div
                v-if="!['pending', 'pending_hr_review', 'hr_approved', 'pending_admin_review'].includes(request.status)"
                class="pa-2 dashed-border rounded-lg"
              >
                <DsEmptyState
                  compact
                  :premium="false"
                  title="لا إجراءات متاحة"
                  description="حالة الطلب الحالية لا تتطلب موافقة من هذه الشاشة."
                  icon="tabler-lock"
                />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Dialogs -->
    <!-- Approval Confirmation -->
    <VDialog v-model="isApprovalDialogOpen" max-width="500">
      <VCard class="pa-4 glass-card border-0 shadow-xl">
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
          <p v-if="actionType === 'hr'" class="text-info text-caption font-weight-bold">
            سيتم إرسال الطلب للإدارة للاعتماد النهائي
          </p>
          <p v-if="actionType === 'admin'" class="text-success text-caption font-weight-bold">
            سيتم اعتماد الطلب بشكل نهائي
          </p>
        </VCardText>
        <VCardActions class="pb-6 justify-center gap-4">
          <VBtn variant="tonal" color="secondary" size="large" @click="isApprovalDialogOpen = false">
            إلغاء
          </VBtn>
          <VBtn color="success" size="large" :loading="processing" @click="confirmAction">
            نعم، موافق
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Rejection Dialog -->
    <VDialog v-model="isRejectionDialogOpen" max-width="500">
      <VCard class="pa-4 glass-card border-0 shadow-xl">
        <VCardTitle class="text-h5 font-weight-bold pt-6">
          رفض الطلب
        </VCardTitle>
        <VCardText class="py-4">
          <p class="text-body-2 mb-4">
            يرجى توضيح سبب الرفض ليظهر للموظف: <span class="required-star">*</span>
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
.glass-card {
  background: rgba(var(--v-theme-surface), 0.8) !important;
  backdrop-filter: blur(12px) !important;
  border: 1px solid rgba(var(--v-border-color), 0.1) !important;
}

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
