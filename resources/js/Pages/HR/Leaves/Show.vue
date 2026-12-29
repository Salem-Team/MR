<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { formatDate, formatDateTime } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  leave: {
    id: number
    user: { id: number; name: string; employee_code?: string; email?: string } | null
    leaveType: { id: number; name: string; name_ar: string | null } | null
    start_date: string
    end_date: string
    total_days: number
    reason: string
    attachment: string | null
    status: string
    status_label?: string
    is_paid: boolean
    approved_by: number | null
    approved_at: string | null
    approver: { id: number; name: string } | null
    rejection_reason: string | null
    admin_notes: string | null
    created_at: string
    awaits_manager?: boolean
    replaces_leave_id?: number | null
    pending_change_id?: number | null
  }
  canManage?: boolean
  canModify?: boolean
  canManagerApprove?: boolean
  canHrApprove?: boolean
}>()

const { showConfirm } = useDialog()

const statusLabel = computed(() => {
  if (props.leave.status_label)
    return props.leave.status_label

  const labels: Record<string, string> = {
    pending: 'قيد الانتظار',
    approved: 'موافق عليها',
    rejected: 'مرفوضة',
    cancelled: 'ملغاة',
  }
  return labels[props.leave.status] || props.leave.status || 'غير معروف'
})

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending: 'warning',
    approved: 'success',
    rejected: 'error',
    cancelled: 'secondary',
  }
  return colors[status] || 'secondary'
}

const stageLabel = computed(() => {
  if (props.leave.status !== 'pending')
    return null

  return props.leave.awaits_manager ? 'بانتظار المدير' : 'بانتظار HR'
})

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
  router.post(`/hr/leaves/${props.leave.id}/${props.canManagerApprove ? 'manager-reject' : 'reject'}`, {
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
  router.post(`/hr/leaves/${props.leave.id}/${props.canManagerApprove ? 'manager-approve' : 'approve'}`, {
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

function cancelLeave() {
  showConfirm({ title: 'تأكيد الإلغاء', message: 'هل أنت متأكد من إلغاء هذا الطلب؟', confirmText: 'نعم، إلغاء', variant: 'warning' }).then((ok) => {
    if (ok)
      router.post(`/hr/leaves/${props.leave.id}/cancel`)
  })
}
</script>

<template>
  <Head :title="`تفاصيل طلب إجازة - ${leave.user?.name || ''}`" />

  <div class="show-page-wrapper" dir="rtl">
    <!-- Breadcrumbs/Back -->
    <div class="mb-6">
      <VBtn
        variant="text"
        color="secondary"
        prepend-icon="tabler-arrow-left"
        @click="router.visit('/hr/leaves')"
      >
        العودة للقائمة
      </VBtn>
    </div>

    <VRow>
      <!-- Main Details -->
      <VCol cols="12" md="8">
        <VAlert
          v-if="leave.pending_change_id || leave.replaces_leave_id"
          type="info"
          variant="tonal"
          class="mb-4"
        >
          {{ leave.pending_change_id ? 'يوجد طلب تعديل لهذه الإجازة بانتظار الاعتماد، وهي سارية كما هي.' : 'هذا طلب تعديل لإجازة معتمدة.' }}
          <VBtn
            variant="text"
            size="small"
            @click="router.visit(`/hr/leaves/${leave.pending_change_id || leave.replaces_leave_id}`)"
          >
            {{ leave.pending_change_id ? 'عرض التعديل' : 'عرض الأصلية' }}
          </VBtn>
        </VAlert>

        <VCard class="premium-card mb-6" elevation="0">
          <VCardTitle class="px-6 pt-6 d-flex justify-space-between align-center">
            <div class="d-flex align-center gap-3">
              <VAvatar size="48" color="primary" variant="tonal">
                <span class="text-h6">{{ leave.user?.name?.charAt(0) || 'U' }}</span>
              </VAvatar>
              <div>
                <div class="text-h6">
                  {{ leave.user?.name || 'مستخدم غير معروف' }}
                </div>
                <div class="text-caption text-medium-emphasis">
                  {{ leave.user?.employee_code || leave.user?.email || 'Employee' }}
                </div>
              </div>
            </div>
            <VChip :color="getStatusColor(leave.status)" variant="tonal" class="font-weight-bold">
              {{ statusLabel }}
              <template v-if="stageLabel">
                - {{ stageLabel }}
              </template>
            </VChip>
          </VCardTitle>

          <VDivider class="my-4" />

          <VCardText class="px-6 pb-6">
            <VRow>
              <VCol cols="12" sm="6">
                <div class="detail-item mb-4">
                  <div class="label text-caption text-medium-emphasis mb-1">
                    نوع الإجازة
                  </div>
                  <div class="value text-body-1 font-weight-medium">
                    {{ leave.leaveType?.name_ar || leave.leaveType?.name || '-' }}
                    <VChip size="x-small" label class="ms-2" :color="leave.is_paid ? 'success' : 'warning'" variant="outlined">
                      {{ leave.is_paid ? 'مدفوعة' : 'غير مدفوعة' }}
                    </VChip>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="6">
                <div class="detail-item mb-4">
                  <div class="label text-caption text-medium-emphasis mb-1">
                    مدة الإجازة
                  </div>
                  <div class="value text-body-1 font-weight-medium">
                    {{ leave.total_days || 0 }} يوم
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="6">
                <div class="detail-item mb-4">
                  <div class="label text-caption text-medium-emphasis mb-1">
                    من تاريخ
                  </div>
                  <div class="value text-body-1 font-weight-medium d-flex align-center gap-2">
                    <VIcon icon="tabler-calendar" size="18" class="text-medium-emphasis" />
                    {{ formatDate(leave.start_date) || '-' }}
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="6">
                <div class="detail-item mb-4">
                  <div class="label text-caption text-medium-emphasis mb-1">
                    إلى تاريخ
                  </div>
                  <div class="value text-body-1 font-weight-medium d-flex align-center gap-2">
                    <VIcon icon="tabler-calendar" size="18" class="text-medium-emphasis" />
                    {{ formatDate(leave.end_date) || '-' }}
                  </div>
                </div>
              </VCol>

              <VCol cols="12">
                <div class="detail-item">
                  <div class="label text-caption text-medium-emphasis mb-1">
                    السبب
                  </div>
                  <div class="value text-body-1 bg-var-theme-background pa-4 rounded-lg">
                    {{ leave.reason || '-' }}
                  </div>
                </div>
              </VCol>

              <VCol v-if="leave.attachment" cols="12" class="mt-2">
                <div class="detail-item">
                  <div class="label text-caption text-medium-emphasis mb-1">
                    المرفقات
                  </div>
                  <VBtn
                    variant="outlined"
                    color="primary"
                    prepend-icon="tabler-download"
                    :href="`/storage/${leave.attachment}`"
                    target="_blank"
                    class="mt-1"
                  >
                    تحميل المرفق
                  </VBtn>
                </div>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>

        <!-- Approval Details Card -->
        <VCard v-if="leave.status !== 'pending' && leave.status !== 'cancelled'" class="premium-card mb-6" elevation="0" border>
          <VCardText class="px-6 py-4">
            <h6 class="text-h6 mb-4">
              تفاصيل القرار
            </h6>
            <VRow>
              <VCol v-if="leave.approver" cols="12" sm="6">
                <div class="detail-item mb-2">
                  <div class="label text-caption text-medium-emphasis mb-1">
                    بواسطة
                  </div>
                  <div class="value text-body-1 font-weight-medium">
                    {{ leave.approver.name }}
                  </div>
                </div>
              </VCol>
              <VCol v-if="leave.approved_at" cols="12" sm="6">
                <div class="detail-item mb-2">
                  <div class="label text-caption text-medium-emphasis mb-1">
                    تاريخ القرار
                  </div>
                  <div class="value text-body-1 font-weight-medium">
                    {{ formatDateTime(leave.approved_at) }}
                  </div>
                </div>
              </VCol>
              <VCol v-if="leave.rejection_reason" cols="12">
                <div class="detail-item mt-2">
                  <div class="label text-caption text-medium-emphasis mb-1">
                    سبب الرفض
                  </div>
                  <div class="value text-body-1 text-error bg-error-subtle pa-3 rounded">
                    {{ leave.rejection_reason }}
                  </div>
                </div>
              </VCol>
              <VCol v-if="leave.admin_notes" cols="12">
                <div class="detail-item mt-2">
                  <div class="label text-caption text-medium-emphasis mb-1">
                    ملاحظات إدارية
                  </div>
                  <div class="value text-body-1 bg-var-theme-background pa-3 rounded">
                    {{ leave.admin_notes }}
                  </div>
                </div>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Sidebar Actions -->
      <VCol cols="12" md="4">
        <VCard class="premium-card" elevation="0">
          <VCardTitle class="px-6 pt-6">
            الإجراءات
          </VCardTitle>
          <VCardText class="px-6 pb-6">
            <div class="d-flex flex-column gap-3">
              <template v-if="leave.status === 'pending'">
                <template v-if="canManagerApprove || canHrApprove">
                  <VBtn
                    block
                    color="success"
                    variant="flat"
                    prepend-icon="tabler-check"
                    @click="openApproveModal"
                  >
                    موافقة على الطلب
                  </VBtn>

                  <VBtn
                    block
                    color="error"
                    variant="flat"
                    prepend-icon="tabler-x"
                    @click="openRejectModal"
                  >
                    رفض الطلب
                  </VBtn>
                </template>

                <VDivider v-if="canModify" class="my-2" />

                <VBtn
                  v-if="canModify"
                  block
                  variant="tonal"
                  color="primary"
                  prepend-icon="tabler-edit"
                  @click="router.visit(`/hr/leaves/${leave.id}/edit`)"
                >
                  تعديل الطلب
                </VBtn>
              </template>

              <VBtn
                v-if="leave.status === 'approved' && canModify"
                block
                variant="tonal"
                color="primary"
                prepend-icon="tabler-edit"
                @click="router.visit(`/hr/leaves/${leave.id}/edit`)"
              >
                طلب تعديل الإجازة
              </VBtn>

              <VBtn
                v-if="leave.status === 'pending' && !canManage"
                block
                color="error"
                variant="text"
                prepend-icon="tabler-ban"
                @click="cancelLeave"
              >
                إلغاء الطلب
              </VBtn>

              <div v-if="leave.status !== 'pending'" class="text-center py-4">
                <VIcon icon="tabler-lock" class="text-medium-emphasis mb-2" />
                <div class="text-caption text-medium-emphasis">
                  لا يمكن اتخاذ إجراءات على هذا الطلب لأنه {{ statusLabel }}
                </div>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Reject Modal -->
    <VDialog v-model="isRejectModalOpen" max-width="500">
      <VCard class="premium-card">
        <VCardTitle class="pa-6 d-flex align-center gap-2">
          <VIcon icon="tabler-circle-x" color="error" />
          <span>رفض طلب الإجازة</span>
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
      <VCard class="premium-card">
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

<style lang="scss" scoped>
.premium-card {
  border-radius: 16px;
  box-shadow: 0 4px 18px -4px rgba(var(--v-theme-on-surface), 0.05) !important;
}

.bg-error-subtle {
    background-color: rgba(var(--v-theme-error), 0.1);
}
</style>
