<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { formatDate, formatDateTime } from '@/utils/date'

const props = defineProps<{
  timesheet: {
    id: number
    user: { id: number; name: string } | null
    project: { id: number; name: string } | null
    task: { id: number; name: string } | null
    date: string
    due_date: string | null
    start_time: string
    end_time: string | null
    hours: number
    description: string | null
    progress_percentage: number | null
    status: string
    is_delayed: boolean
    delay_notes: string | null
    approver: { id: number; name: string } | null
    approved_at: string | null
    created_at: string
    updated_at: string
  }
}>()

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    draft: 'info',
    pending: 'warning',
    approved: 'success',
    rejected: 'error',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    draft: 'مسودة',
    pending: 'قيد الانتظار',
    approved: 'موافق عليه',
    rejected: 'مرفوض',
  }
  return labels[status] || 'غير محدد'
}

function approve() {
  router.post(`/work/timesheet/${props.timesheet.id}/approve`, {
    preserveScroll: true,
    onSuccess: () => {
      router.reload()
    },
  })
}

function reject() {
  router.post(`/work/timesheet/${props.timesheet.id}/reject`, {
    preserveScroll: true,
    onSuccess: () => {
      router.reload()
    },
  })
}
</script>

<template>
  <Head title="تفاصيل سجل الوقت" />

  <div class="show-page-layout timesheet-show-page" dir="rtl">
    <!-- Header -->
    <VCard class="timesheet-header mb-6" elevation="2">
      <VCardText class="pa-6">
        <div class="d-flex align-center justify-space-between flex-wrap gap-4">
          <div class="d-flex align-center gap-4">
            <VBtn
              icon
              variant="tonal"
              color="primary"
              size="large"
              href="/work/timesheet"
              class="timesheet-back-btn"
            >
              <VIcon icon="tabler-arrow-right" size="24" />
            </VBtn>
            <VAvatar
              size="72"
              color="primary"
              variant="tonal"
              class="timesheet-avatar"
            >
              <VIcon icon="tabler-clock" size="40" />
            </VAvatar>
            <div>
              <h1 class="text-h4 font-weight-bold mb-1 text-primary">
                سجل الوقت #{{ timesheet.id }}
              </h1>
              <p class="text-body-1 text-medium-emphasis mb-2">
                {{ timesheet.user?.name || '—' }} · {{ formatDate(timesheet.date) }}
              </p>
              <VChip
                :color="getStatusColor(timesheet.status)"
                size="small"
                variant="flat"
                class="font-weight-medium"
              >
                {{ getStatusLabel(timesheet.status) }}
              </VChip>
              <VChip
                v-if="timesheet.is_delayed"
                color="error"
                size="small"
                variant="flat"
                class="ms-2 font-weight-medium"
              >
                متأخر
              </VChip>
            </div>
          </div>
          <div class="d-flex gap-2 flex-shrink-0">
            <VBtn
              v-if="timesheet.status === 'pending'"
              color="success"
              prepend-icon="tabler-check"
              @click="approve"
            >
              موافقة
            </VBtn>
            <VBtn
              v-if="timesheet.status === 'pending'"
              color="error"
              prepend-icon="tabler-x"
              variant="tonal"
              @click="reject"
            >
              رفض
            </VBtn>
            <VBtn
              :href="`/work/timesheet/${timesheet.id}/edit`"
              prepend-icon="tabler-edit"
              color="primary"
              variant="tonal"
            >
              تعديل
            </VBtn>
          </div>
        </div>
      </VCardText>
    </VCard>

    <!-- Quick stats -->
    <VRow class="mb-6">
      <VCol cols="12" sm="6" md="3">
        <VCard variant="tonal" color="primary" class="stat-card h-100">
          <VCardText class="d-flex align-center gap-3">
            <VAvatar color="primary" size="48" variant="flat">
              <VIcon icon="tabler-clock-hour-4" size="28" />
            </VAvatar>
            <div>
              <p class="text-body-2 text-medium-emphasis mb-0">
                الساعات
              </p>
              <p class="text-h5 font-weight-bold mb-0">
                {{ timesheet.hours }}
              </p>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol v-if="timesheet.progress_percentage != null" cols="12" sm="6" md="3">
        <VCard variant="tonal" color="success" class="stat-card h-100">
          <VCardText class="d-flex align-center gap-3">
            <VAvatar color="success" size="48" variant="flat">
              <VIcon icon="tabler-chart-pie" size="28" />
            </VAvatar>
            <div>
              <p class="text-body-2 text-medium-emphasis mb-0">
                نسبة الانجاز
              </p>
              <p class="text-h5 font-weight-bold mb-0">
                {{ timesheet.progress_percentage }}%
              </p>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard variant="tonal" color="info" class="stat-card h-100">
          <VCardText class="d-flex align-center gap-3">
            <VAvatar color="info" size="48" variant="flat">
              <VIcon icon="tabler-folder" size="28" />
            </VAvatar>
            <div class="text-truncate">
              <p class="text-body-2 text-medium-emphasis mb-0">
                المشروع
              </p>
              <p class="text-body-1 font-weight-medium mb-0 text-truncate">
                {{ timesheet.project?.name || '—' }}
              </p>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard variant="tonal" color="secondary" class="stat-card h-100">
          <VCardText class="d-flex align-center gap-3">
            <VAvatar color="secondary" size="48" variant="flat">
              <VIcon icon="tabler-list-check" size="28" />
            </VAvatar>
            <div class="text-truncate">
              <p class="text-body-2 text-medium-emphasis mb-0">
                المهمة
              </p>
              <p class="text-body-1 font-weight-medium mb-0 text-truncate">
                {{ timesheet.task?.name || '—' }}
              </p>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VRow>
      <!-- معلومات التوقيت -->
      <VCol cols="12" md="6">
        <VCard class="h-100">
          <VCardTitle class="d-flex align-center gap-2">
            <VIcon icon="tabler-clock" size="22" />
            التوقيت
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VRow dense>
              <VCol cols="12" sm="6">
                <p class="text-body-2 text-medium-emphasis mb-1">
                  التاريخ
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ formatDate(timesheet.date) }}
                </p>
              </VCol>
              <VCol cols="12" sm="6">
                <p class="text-body-2 text-medium-emphasis mb-1">
                  وقت البدء
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ timesheet.start_time }}
                </p>
              </VCol>
              <VCol cols="12" sm="6">
                <p class="text-body-2 text-medium-emphasis mb-1">
                  وقت الانتهاء
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ timesheet.end_time || '—' }}
                </p>
              </VCol>
              <VCol v-if="timesheet.due_date" cols="12" sm="6">
                <p class="text-body-2 text-medium-emphasis mb-1">
                  تاريخ الاستحقاق
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ formatDate(timesheet.due_date) }}
                </p>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>

      <!-- الانجاز والتأخير -->
      <VCol cols="12" md="6">
        <VCard class="h-100">
          <VCardTitle class="d-flex align-center gap-2">
            <VIcon icon="tabler-chart-bar" size="22" />
            الانجاز والتأخير
          </VCardTitle>
          <VDivider />
          <VCardText>
            <template v-if="timesheet.progress_percentage != null">
              <p class="text-body-2 text-medium-emphasis mb-2">
                نسبة الانجاز
              </p>
              <div class="d-flex align-center gap-3 mb-4">
                <VProgressLinear
                  :model-value="timesheet.progress_percentage"
                  color="primary"
                  height="10"
                  rounded
                  class="flex-grow-1"
                />
                <span class="text-body-1 font-weight-bold">{{ timesheet.progress_percentage }}%</span>
              </div>
            </template>
            <template v-else>
              <p class="text-body-2 text-medium-emphasis mb-1">
                نسبة الانجاز
              </p>
              <p class="text-body-1">
                —
              </p>
            </template>
            <template v-if="timesheet.is_delayed">
              <VChip color="error" size="small" variant="tonal" class="mb-2">
                متأخر
              </VChip>
              <p v-if="timesheet.delay_notes" class="text-body-2 text-medium-emphasis mb-1">
                ملاحظات التأخير
              </p>
              <p v-if="timesheet.delay_notes" class="text-body-1">
                {{ timesheet.delay_notes }}
              </p>
            </template>
          </VCardText>
        </VCard>
      </VCol>

      <!-- الموافقة -->
      <VCol v-if="timesheet.approver || timesheet.approved_at" cols="12" md="6">
        <VCard class="h-100">
          <VCardTitle class="d-flex align-center gap-2">
            <VIcon icon="tabler-user-check" size="22" />
            الموافقة
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VRow dense>
              <VCol v-if="timesheet.approver" cols="12" sm="6">
                <p class="text-body-2 text-medium-emphasis mb-1">
                  الموافق
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ timesheet.approver.name }}
                </p>
              </VCol>
              <VCol v-if="timesheet.approved_at" cols="12" sm="6">
                <p class="text-body-2 text-medium-emphasis mb-1">
                  تاريخ الموافقة
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ formatDateTime(timesheet.approved_at) }}
                </p>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>

      <!-- الوصف -->
      <VCol cols="12" md="6">
        <VCard class="h-100">
          <VCardTitle class="d-flex align-center gap-2">
            <VIcon icon="tabler-notes" size="22" />
            الوصف
          </VCardTitle>
          <VDivider />
          <VCardText>
            <p class="text-body-1 mb-0">
              {{ timesheet.description || '—' }}
            </p>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
