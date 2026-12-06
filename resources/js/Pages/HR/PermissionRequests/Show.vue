<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { formatDate } from '@/utils/date'

const props = defineProps<{
  request: any
  canManage: boolean
}>()

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending: 'warning',
    approved: 'success',
    rejected: 'error',
    cancelled: 'secondary',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    pending: 'قيد الانتظار',
    approved: 'موافق عليه',
    rejected: 'مرفوض',
    cancelled: 'ملغي',
  }
  return labels[status] || 'غير محدد'
}

const isRejectModalOpen = ref(false)
const isApproveModalOpen = ref(false)
const rejectionReason = ref('')
const adminNotes = ref('')
const isSubmitting = ref(false)

function openRejectModal() {
  rejectionReason.value = ''
  adminNotes.value = ''
  isRejectModalOpen.value = true
}

function openApproveModal() {
  adminNotes.value = ''
  isApproveModalOpen.value = true
}

function handleReject() {
  isSubmitting.value = true
  router.post(`/hr/permission-requests/${props.request.id}/reject`, {
    rejection_reason: rejectionReason.value,
    admin_notes: adminNotes.value,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      isRejectModalOpen.value = false
      isSubmitting.value = false
    },
    onError: () => {
      isSubmitting.value = false
    },
  })
}

function handleApprove() {
  isSubmitting.value = true
  router.post(`/hr/permission-requests/${props.request.id}/approve`, {
    admin_notes: adminNotes.value,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      isApproveModalOpen.value = false
      isSubmitting.value = false
    },
    onError: () => {
      isSubmitting.value = false
    },
  })
}

function downloadAttachment() {
  if (props.request.id)
    window.open(`/hr/permission-requests/${props.request.id}/download-attachment`, '_blank')
}
</script>

<template>
  <Head title="تفاصيل طلب الإذن" />

  <div class="permission-request-show" dir="rtl">
    <!-- Header/Back Navigation -->
    <div class="d-flex align-center gap-4 mb-6">
      <VBtn
        icon="tabler-arrow-right"
        variant="tonal"
        color="secondary"
        rounded="lg"
        @click="router.visit('/hr/permission-requests')"
      />
      <div>
        <h2 class="text-h4 font-weight-bold mb-0">
          تفاصيل طلب الإذن
        </h2>
        <div class="d-flex align-center gap-2 text-medium-emphasis">
          <span>طلب رقم #{{ request.id }}</span>
          <VIcon icon="tabler-circle-filled" size="4" color="disabled" />
          <span>{{ formatDate(request.created_at) }}</span>
        </div>
      </div>
    </div>

    <VRow>
      <!-- Main Content -->
      <VCol cols="12" md="8">
        <VCard class="glass-card mb-6">
          <VCardText>
            <div class="d-flex align-center justify-space-between mb-6">
              <h3 class="text-h5 font-weight-bold">
                {{ request.title }}
              </h3>
              <VChip
                :color="getStatusColor(request.status)"
                variant="tonal"
                rounded="xl"
                class="font-weight-bold px-4"
              >
                {{ getStatusLabel(request.status) }}
              </VChip>
            </div>

            <p class="text-body-1 mb-8 lh-18 ws-pre-wrap">
              {{ request.description }}
            </p>

            <VRow class="mb-6">
              <VCol cols="12" sm="6">
                <div class="info-item p-4 rounded-lg bg-light-primary border-primary-subs">
                  <div class="d-flex align-center gap-3 mb-2">
                    <VIcon icon="tabler-calendar" color="primary" />
                    <span class="text-subtitle-2 font-weight-bold">تاريخ الطلب</span>
                  </div>
                  <div class="text-body-1 pr-9">
                    {{ formatDate(request.start_date) }}
                    <template v-if="request.end_date && request.end_date !== request.start_date">
                      - {{ formatDate(request.end_date) }}
                    </template>
                  </div>
                </div>
              </VCol>

              <VCol v-if="request.start_time" cols="12" sm="6">
                <div class="info-item p-4 rounded-lg bg-light-info border-info-subs">
                  <div class="d-flex align-center gap-3 mb-2">
                    <VIcon icon="tabler-clock" color="info" />
                    <span class="text-subtitle-2 font-weight-bold">توقيت الإذن</span>
                  </div>
                  <div class="text-body-1 pr-9">
                    {{ request.start_time }} - {{ request.end_time || '-' }}
                  </div>
                </div>
              </VCol>
            </VRow>

            <!-- Attachment -->
            <div v-if="request.attachment" class="mt-6">
              <h4 class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center gap-2">
                <VIcon icon="tabler-paperclip" size="20" />
                المرفقات
              </h4>

              <!-- Image Preview -->
              <div v-if="request.is_image" class="mb-4 rounded-lg overflow-hidden border">
                <VImg
                  :src="request.attachment_url"
                  max-height="400"
                  class="bg-light"
                  cover
                >
                  <template #placeholder>
                    <div class="d-flex align-center justify-center fill-height">
                      <VProgressCircular indeterminate color="primary" />
                    </div>
                  </template>
                </VImg>
              </div>

              <VBtn
                variant="tonal"
                prepend-icon="tabler-download"
                color="primary"
                @click="downloadAttachment"
              >
                تحميل المرفق
              </VBtn>
            </div>
          </VCardText>
        </VCard>

        <!-- Admin History / Notes -->
        <VCard v-if="request.status !== 'pending'" class="glass-card">
          <VCardText>
            <h4 class="text-h6 font-weight-bold mb-4 d-flex align-center gap-2">
              <VIcon :icon="request.status === 'approved' ? 'tabler-circle-check' : 'tabler-circle-x'" :color="getStatusColor(request.status)" />
              قرار الإدارة
            </h4>

            <div class="d-flex align-center gap-3 mb-4">
              <VAvatar size="40" variant="tonal" color="primary">
                {{ request.approver?.name?.charAt(0) }}
              </VAvatar>
              <div class="d-flex flex-column">
                <span class="text-body-1 font-weight-medium">{{ request.approver?.name }}</span>
                <span class="text-caption text-medium-emphasis">تمت المعالجة في {{ formatDate(request.updated_at) }}</span>
              </div>
            </div>

            <template v-if="request.status === 'rejected'">
              <div class="rejection-reason-box p-4 rounded-lg bg-light-error">
                <h5 class="text-subtitle-2 font-weight-bold text-error mb-1">
                  سبب الرفض:
                </h5>
                <p class="text-body-2 mb-0">
                  {{ request.rejection_reason }}
                </p>
              </div>
            </template>

            <div v-if="request.admin_notes" class="mt-4">
              <h5 class="text-subtitle-2 font-weight-bold mb-1">
                ملاحظات إضافية:
              </h5>
              <p class="text-body-2 mb-0">
                {{ request.admin_notes }}
              </p>
            </div>
          </VCardText>
        </VCard>

        <!-- Actions for Admin -->
        <div v-if="request.status === 'pending' && canManage" class="mt-6 d-flex gap-4">
          <VBtn
            prepend-icon="tabler-check"
            color="success"
            size="large"
            block
            variant="flat"
            class="elevated-btn"
            @click="openApproveModal"
          >
            الموافقة على الطلب
          </VBtn>
          <VBtn
            prepend-icon="tabler-x"
            color="error"
            size="large"
            block
            variant="tonal"
            @click="openRejectModal"
          >
            رفض الطلب
          </VBtn>
        </div>
      </VCol>

      <!-- Sidebar Info -->
      <VCol cols="12" md="4">
        <VCard class="glass-card mb-6">
          <VCardText>
            <h4 class="text-subtitle-1 font-weight-bold mb-6">
              بيانات الموظف
            </h4>

            <div class="d-flex align-center gap-4 mb-6">
              <VAvatar size="64" variant="tonal" color="primary">
                <VImg v-if="request.user?.avatar" :src="request.user.avatar" />
                <span v-else class="text-h5">{{ request.user?.name?.charAt(0) }}</span>
              </VAvatar>
              <div>
                <h4 class="text-h6 font-weight-bold mb-0">
                  {{ request.user?.name }}
                </h4>
                <div class="text-caption text-medium-emphasis">
                  كود الموظف: {{ request.user?.employee_code }}
                </div>
              </div>
            </div>

            <VDivider class="mb-6" />

            <div class="d-flex flex-column gap-4">
              <div class="d-flex align-center justify-space-between">
                <span class="text-medium-emphasis">نوع الطلب</span>
                <span class="font-weight-medium">{{ request.type_label || request.type }}</span>
              </div>
              <div class="d-flex align-center justify-space-between">
                <span class="text-medium-emphasis">تاريخ التقديم</span>
                <span class="font-weight-medium">{{ formatDate(request.created_at) }}</span>
              </div>
              <div v-if="request.department" class="d-flex align-center justify-space-between">
                <span class="text-medium-emphasis">القسم</span>
                <span class="font-weight-medium">{{ request.department }}</span>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Reject Modal -->
    <VDialog v-model="isRejectModalOpen" max-width="500">
      <VCard class="glass-card">
        <VCardTitle class="pa-6 d-flex align-center gap-2">
          <VIcon icon="tabler-circle-x" color="error" />
          <span>رفض طلب الإذن</span>
        </VCardTitle>

        <VCardText class="px-6 pb-6">
          <div class="mb-4 text-body-2 text-medium-emphasis">
            هل أنت متأكد من رفض هذا الطلب؟ يمكنك إضافة سبب الرفض أو ملاحظات اختيارية.
          </div>

          <AppTextarea
            v-model="rejectionReason"
            label="سبب الرفض (اختياري)"
            placeholder="أدخل سبب الرفض هنا..."
            class="mb-4"
            auto-grow
            rows="2"
          />

          <AppTextarea
            v-model="adminNotes"
            label="ملاحظات إضافية"
            placeholder="أدخل أي ملاحظات إدارية هنا..."
            auto-grow
            rows="2"
          />
        </VCardText>

        <VCardText class="d-flex justify-end gap-3 pa-6 pt-0">
          <VBtn color="secondary" variant="tonal" @click="isRejectModalOpen = false">
            إلغاء
          </VBtn>
          <VBtn color="error" :loading="isSubmitting" @click="handleReject">
            تأكيد الرفض
          </VBtn>
        </VCardText>
      </VCard>
    </VDialog>

    <!-- Approve Modal -->
    <VDialog v-model="isApproveModalOpen" max-width="500">
      <VCard class="glass-card">
        <VCardTitle class="pa-6 d-flex align-center gap-2">
          <VIcon icon="tabler-circle-check" color="success" />
          <span>الموافقة على الطلب</span>
        </VCardTitle>

        <VCardText class="px-6 pb-6">
          <div class="mb-4 text-body-2 text-medium-emphasis">
            هل أنت متأكد من الموافقة على هذا الطلب؟ يمكنك إضافة ملاحظات إدارية اختيارية.
          </div>

          <AppTextarea
            v-model="adminNotes"
            label="ملاحظات إدارية"
            placeholder="أدخل أي ملاحظات إدارية هنا..."
            auto-grow
            rows="2"
          />
        </VCardText>

        <VCardText class="d-flex justify-end gap-3 pa-6 pt-0">
          <VBtn color="secondary" variant="tonal" @click="isApproveModalOpen = false">
            إلغاء
          </VBtn>
          <VBtn color="success" :loading="isSubmitting" @click="handleApprove">
            تأكيد الموافقة
          </VBtn>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped lang="scss">
.glass-card {
  background: rgba(var(--v-theme-surface), 0.7) !important;
  backdrop-filter: blur(12px) saturate(180%) !important;
  -webkit-backdrop-filter: blur(12px) saturate(180%) !important;
  border: 1px solid rgba(255, 255, 255, 0.1) !important;
  border-radius: 20px !important;
  box-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.08) !important;
}

.bg-light-primary { background: rgba(var(--v-theme-primary), 0.08); }
.bg-light-info { background: rgba(var(--v-theme-info), 0.08); }
.bg-light-error { background: rgba(var(--v-theme-error), 0.08); }

.border-primary-subs { border: 1px solid rgba(var(--v-theme-primary), 0.1); }
.border-info-subs { border: 1px solid rgba(var(--v-theme-info), 0.1); }

.elevated-btn {
  box-shadow: 0 4px 14px 0 rgba(var(--v-theme-success), 0.39) !important;
}
</style>
