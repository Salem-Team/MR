<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import AppPageHeader from '@/components/AppPageHeader.vue'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import BulkApproveBar from '@/components/BulkApproveBar.vue'
import { useCan } from '@/composables/useCan'
import { formatDate } from '@/utils/date'

const props = defineProps<{
  requests: any
  stats: {
    total: number
    pending: number
    approved: number
    rejected: number
  }
  requestTypes: Record<string, string>
  employees: Array<{ id: number; name: string; employee_code: string | null; avatar?: string }>
  filters: {
    user_id?: string
    status?: string
    type?: string
    start_date?: string
    end_date?: string
  }
  canManageAll: boolean
}>()

const headers = [
  { title: 'الكود', key: 'employee_code', sortable: false },
  { title: 'الموظف', key: 'user' },
  { title: 'الموبايل', key: 'phone', sortable: false },
  { title: 'نوع الإذن', key: 'type' },
  { title: 'العنوان', key: 'title' },
  { title: 'الفترة', key: 'period' },
  { title: 'المرفق', key: 'attachment', sortable: false },
  { title: 'الحالة', key: 'status' },
  { title: 'الإجراءات', key: 'actions', sortable: false, align: 'end' as const },
] as const

const search = ref('')
const selectedStatus = ref(props.filters?.status || '')
const selectedType = ref(props.filters?.type || '')
const selectedEmployee = ref(props.filters?.user_id || '')
const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')
const itemsPerPage = ref(props.requests?.per_page || 15)
const page = ref((props.requests?.current_page || 1) - 1)

watch(() => props.requests?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const requestsList = computed(() => {
  if (!props.requests || !props.requests.data)
    return []
  return props.requests.data
})

const totalRequests = computed(() => {
  return props.requests?.total || 0
})

const requestTypeOptions = computed(() => {
  return [
    { title: 'الكل', value: '' },
    ...Object.entries(props.requestTypes).map(([value, title]) => ({
      title,
      value,
    })),
  ]
})

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'قيد الانتظار', value: 'pending' },
  { title: 'موافق عليه', value: 'approved' },
  { title: 'مرفوض', value: 'rejected' },
  { title: 'ملغي', value: 'cancelled' },
]

const employeeOptions = computed(() => {
  return [
    { title: 'الكل', value: '' },
    ...props.employees.map(e => ({
      title: `${e.name}${e.employee_code ? ` (${e.employee_code})` : ''}`,
      value: e.id.toString(),
    })),
  ]
})

function updateOptions(options: any) {
  // If items per page changed or "All" is selected, reset to page 1
  const targetPage = (options.itemsPerPage === -1 || options.itemsPerPage !== itemsPerPage.value) ? 1 : options.page

  router.get('/hr/permission-requests', {
    status: selectedStatus.value || undefined,
    type: selectedType.value || undefined,
    user_id: selectedEmployee.value || undefined,
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    page: targetPage,
    per_page: options.itemsPerPage,
  }, {
    preserveState: true,
    preserveScroll: true,
  })

  itemsPerPage.value = options.itemsPerPage
}

function applyFilters() {
  router.get('/hr/permission-requests', {
    status: selectedStatus.value || undefined,
    type: selectedType.value || undefined,
    user_id: selectedEmployee.value || undefined,
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    page: 1,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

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

function getTypeLabel(type: string) {
  return props.requestTypes[type] || type
}

// Modal States
const isRejectModalOpen = ref(false)
const isApproveModalOpen = ref(false)
const currentRequestId = ref<number | null>(null)
const rejectionReason = ref('')
const adminNotes = ref('')
const isSubmitting = ref(false)

function openRejectModal(id: number) {
  currentRequestId.value = id
  rejectionReason.value = ''
  adminNotes.value = ''
  isRejectModalOpen.value = true
}

function openApproveModal(id: number) {
  currentRequestId.value = id
  adminNotes.value = ''
  isApproveModalOpen.value = true
}

function handleReject() {
  if (!currentRequestId.value)
    return

  isSubmitting.value = true
  router.post(`/hr/permission-requests/${currentRequestId.value}/reject`, {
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
  if (!currentRequestId.value)
    return

  isSubmitting.value = true
  router.post(`/hr/permission-requests/${currentRequestId.value}/approve`, {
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

// Stats cards data
const permReqTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalRequests.value / per))
})

function goToPermReqPage(oneBased: number) {
  page.value = oneBased - 1
  router.get('/hr/permission-requests', {
    status: selectedStatus.value || undefined,
    type: selectedType.value || undefined,
    user_id: selectedEmployee.value || undefined,
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    page: oneBased,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const hasPermissionRequestsFilters = computed(() =>
  !!(selectedStatus.value || selectedType.value || selectedEmployee.value
    || startDate.value || endDate.value),
)

function resetPermissionRequestsFilters() {
  selectedStatus.value = ''
  selectedType.value = ''
  selectedEmployee.value = ''
  startDate.value = ''
  endDate.value = ''
  page.value = 0
  router.get('/hr/permission-requests', {
    page: 1,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyPermissionRequestsDescription = computed(() =>
  hasPermissionRequestsFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع الفترة أو مسح المرشحات لإظهار كل طلبات الأذونات.'
    : 'لم يُسجَّل أي طلب إذن بعد. يمكنك تقديم طلب جديد ومتابعة حالته من هذه القائمة.',
)

const statsCards = computed(() => [
  {
    title: 'إجمالي الطلبات',
    value: props.stats.total,
    icon: 'tabler-file-description',
    color: 'primary',
    trend: 'الكل',
  },
  {
    title: 'قيد الانتظار',
    value: props.stats.pending,
    icon: 'tabler-clock',
    color: 'warning',
    trend: 'في انتظار المراجعة',
  },
  {
    title: 'تمت الموافقة',
    value: props.stats.approved,
    icon: 'tabler-circle-check',
    color: 'success',
    trend: 'طلبات مكتملة',
  },
  {
    title: 'تم الرفض',
    value: props.stats.rejected,
    icon: 'tabler-circle-x',
    color: 'error',
    trend: 'طلبات غير مقبولة',
  },
])

const { can } = useCan()
const selected = ref<number[]>([])
const approvableIds = computed<number[]>(() => can('hr.permission_requests.approve')
  ? requestsList.value.filter((r: any) => r.status === 'pending').map((r: any) => r.id)
  : [])
</script>

<template>
  <Head title="طلبات الأذونات" />

  <div class="permission-requests-container" dir="rtl">
    <AppPageHeader
      title="طلبات الأذونات"
      icon="tabler-file-check"
    >
      <template #meta>
        <p>إدارة وتتبع طلبات التصاريح والأذونات الخاصة بالموظفين</p>
      </template>
      <template #actions>
        <VBtn
          prepend-icon="tabler-plus"
          @click="router.visit('/hr/permission-requests/create')"
        >
          تقديم طلب جديد
        </VBtn>
      </template>
    </AppPageHeader>

    <!-- Stats Section -->
    <VRow class="mb-8">
      <VCol
        v-for="card in statsCards"
        :key="card.title"
        cols="12"
        sm="6"
        lg="3"
      >
        <VCard class="stats-card h-100 overflow-visible">
          <VCardText class="d-flex align-center gap-4">
            <div :class="`icon-box bg-light-${card.color} text-${card.color}`">
              <VIcon :icon="card.icon" size="28" />
            </div>
            <div>
              <p class="text-caption text-medium-emphasis mb-0">
                {{ card.title }}
              </p>
              <h4 class="text-h4 font-weight-bold mb-0">
                {{ card.value }}
              </h4>
              <span class="text-caption text-medium-emphasis">{{ card.trend }}</span>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Filters Section -->
    <VCard class="filters-card mb-8">
      <VCardText>
        <div class="d-flex align-center gap-2 mb-4">
          <VIcon icon="tabler-filter" color="primary" />
          <h3 class="text-h6 font-weight-medium">
            تصفية النتائج
          </h3>
        </div>
        <VRow>
          <VCol cols="12" md="2">
            <AppSelect
              v-model="selectedStatus"
              :items="statusOptions"
              label="الحالة"
              placeholder="اختر الحالة"
              clearable
              base-color="primary"
              @update:model-value="applyFilters"
            />
          </VCol>
          <VCol cols="12" md="2">
            <AppSelect
              v-model="selectedType"
              :items="requestTypeOptions"
              label="نوع الإذن"
              placeholder="اختر النوع"
              clearable
              @update:model-value="applyFilters"
            />
          </VCol>
          <VCol v-if="canManageAll" cols="12" md="4">
            <AppSelect
              v-model="selectedEmployee"
              :items="employeeOptions"
              label="الموظف"
              placeholder="اختر الموظف"
              clearable
              @update:model-value="applyFilters"
            />
          </VCol>
          <VCol cols="12" md="2">
            <AppDateTimePicker
              v-model="startDate"
              label="الفترة من"
              placeholder="تاريخ البدء"
              clearable
              :config="{ dateFormat: 'Y-m-d' }"
              @update:model-value="applyFilters"
            />
          </VCol>
          <VCol cols="12" md="2">
            <AppDateTimePicker
              v-model="endDate"
              label="الفترة إلى"
              placeholder="تاريخ الانتهاء"
              clearable
              :config="{ dateFormat: 'Y-m-d' }"
              @update:model-value="applyFilters"
            />
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <!-- Content Card -->
    <VCard class="table-card overflow-hidden">
      <BulkApproveBar v-model="selected" :ids="approvableIds" url="/hr/permission-requests/bulk-approve" param="request_ids" />
      <div class="permreq-mobile-records pa-3">
        <template v-if="requestsList.length">
          <VCard
            v-for="item in requestsList"
            :key="item.id"
            variant="outlined"
            class="permreq-mobile-card mb-3"
          >
            <VCardText class="pa-3">
              <div class="d-flex align-center justify-space-between gap-2 mb-2">
                <div class="d-flex align-center min-width-0">
                  <VAvatar size="36" class="me-2 flex-shrink-0" color="primary" variant="tonal">
                    <span class="text-caption font-weight-bold">{{ item.user?.name?.charAt(0) || '؟' }}</span>
                  </VAvatar>
                  <div class="min-width-0">
                    <div class="font-weight-bold text-body-2 text-truncate">
                      {{ item.user?.name || '—' }}
                    </div>
                    <div class="text-caption text-disabled">
                      {{ item.user?.employee_code || '' }}
                    </div>
                    <div v-if="item.user?.email" class="text-caption text-medium-emphasis text-truncate">{{ item.user.email }}</div>
                    <div v-if="item.user?.phone" class="text-caption text-medium-emphasis"><bdi dir="ltr">{{ item.user.phone }}</bdi></div>
                  </div>
                </div>
                <VChip
                  :color="getStatusColor(item.status)"
                  size="small"
                  variant="tonal"
                  class="font-weight-bold flex-shrink-0"
                >
                  {{ getStatusLabel(item.status) }}
                </VChip>
              </div>
              <div class="d-flex align-center gap-2 mb-2">
                <div class="type-indicator flex-shrink-0" :class="item.type" />
                <span class="text-body-2 font-weight-medium">{{ getTypeLabel(item.type) }}</span>
              </div>
              <p class="text-body-2 mb-1 font-weight-medium">
                {{ item.title || '—' }}
              </p>
              <p v-if="item.description" class="text-caption text-medium-emphasis mb-2">
                {{ item.description }}
              </p>
              <div class="text-caption text-medium-emphasis mb-2">
                <VIcon icon="tabler-calendar-event" size="14" class="me-1" />
                {{ formatDate(item.start_date) }}
                <template v-if="item.end_date && item.end_date !== item.start_date">
                  — {{ formatDate(item.end_date) }}
                </template>
                <template v-if="item.start_time">
                  <br>
                  <VIcon icon="tabler-clock" size="14" class="me-1" />
                  {{ item.start_time }} — {{ item.end_time || '…' }}
                </template>
              </div>
              <div v-if="item.attachment_url" class="mb-3">
                <VBtn size="small" variant="tonal" color="secondary" @click="(window as any).open(item.attachment_url, '_blank')">
                  <VIcon icon="tabler-paperclip" start size="18" />
                  المرفق
                </VBtn>
              </div>
              <div class="d-flex flex-wrap gap-2 justify-end">
                <VBtn size="small" variant="tonal" color="primary" @click="router.visit(`/hr/permission-requests/${item.id}`)">
                  <VIcon icon="tabler-eye" start size="18" />
                  عرض
                </VBtn>
                <template v-if="item.status === 'pending' && canManageAll">
                  <VCheckbox v-if="approvableIds.includes(item.id)" v-model="selected" :value="item.id" class="flex-grow-0" density="compact" hide-details aria-label="تحديد للموافقة" />
                  <VBtn size="small" variant="tonal" color="success" @click="openApproveModal(item.id)">
                    <VIcon icon="tabler-check" start size="18" />
                    موافقة
                  </VBtn>
                  <VBtn size="small" variant="tonal" color="error" @click="openRejectModal(item.id)">
                    <VIcon icon="tabler-x" start size="18" />
                    رفض
                  </VBtn>
                </template>
              </div>
            </VCardText>
          </VCard>
          <div v-if="permReqTotalPages > 1" class="d-flex justify-center pb-2">
            <CrmPagination
              :model-value="page + 1"
              :length="permReqTotalPages"
              @update:model-value="goToPermReqPage"
            />
          </div>
        </template>
        <DsEmptyState
          v-else
          compact
          title="لا توجد طلبات أذونات"
          :description="emptyPermissionRequestsDescription"
          icon="tabler-file-off"
        >
          <VBtn
            v-if="hasPermissionRequestsFilters"
            variant="tonal"
            color="secondary"
            @click="resetPermissionRequestsFilters"
          >
            مسح المرشحات
          </VBtn>
          <VBtn
            v-else
            color="primary"
            prepend-icon="tabler-plus"
            @click="router.visit('/hr/permission-requests/create')"
          >
            تقديم طلب جديد
          </VBtn>
        </DsEmptyState>
      </div>

      <div class="permreq-desktop-table">
        <VDataTableServer
          v-model:items-per-page="itemsPerPage"
          :page="page + 1" @update:page="(v: number) => page = v - 1"
          :headers="headers"
          :items="requestsList"
          :items-length="totalRequests"
          item-value="id"
          class="custom-table"
          @update:options="updateOptions"
        >
          <!-- User -->
          <template #item.employee_code="{ item }">
            <span class="text-no-wrap">{{ item.user?.employee_code || '—' }}</span>
          </template>
          <template #item.phone="{ item }">
            <bdi dir="ltr" class="text-no-wrap">{{ item.user?.phone || '—' }}</bdi>
          </template>
          <template #item.user="{ item }">
            <div class="d-flex align-center py-2">
              <VAvatar
                size="40"
                class="me-3 elevation-2"
                :color="item.user?.avatar ? '' : 'primary'"
                variant="tonal"
              >
                <VImg v-if="item.user?.avatar" :src="item.user.avatar" />
                <span v-else class="text-subtitle-2 font-weight-bold">{{ item.user?.name?.charAt(0) }}</span>
              </VAvatar>
              <div class="d-flex flex-column">
                <span class="text-body-1 font-weight-medium text-high-emphasis">{{ item.user?.name || '-' }}</span>
                <span class="text-caption text-medium-emphasis">{{ item.user?.email }}</span>
              </div>
            </div>
          </template>

          <!-- Type -->
          <template #item.type="{ item }">
            <div class="d-flex align-center">
              <div class="type-indicator me-2" :class="item.type" />
              <span class="text-body-2 font-weight-medium text-high-emphasis">{{ getTypeLabel(item.type) }}</span>
            </div>
          </template>

          <!-- Title -->
          <template #item.title="{ item }">
            <div class="d-flex flex-column permission-request-title-cell">
              <span class="text-body-2 font-weight-medium text-truncate mb-0">{{ item.title || '-' }}</span>
              <span class="text-caption text-medium-emphasis text-truncate">{{ item.description }}</span>
            </div>
          </template>

          <!-- Period -->
          <template #item.period="{ item }: any">
            <div class="d-flex flex-column">
              <div class="d-flex align-center gap-1">
                <VIcon icon="tabler-calendar-event" size="14" class="text-medium-emphasis" />
                <span class="text-body-2 text-high-emphasis">
                  {{ formatDate(item.start_date) }}
                  <template v-if="item.end_date && item.end_date !== item.start_date">
                    - {{ formatDate(item.end_date) }}
                  </template>
                </span>
              </div>
              <div v-if="item.start_time" class="d-flex align-center gap-1 mt-1">
                <VIcon icon="tabler-clock" size="14" class="text-medium-emphasis" />
                <span class="text-caption text-medium-emphasis">{{ item.start_time }} - {{ item.end_time || '...' }}</span>
              </div>
            </div>
          </template>

          <!-- Attachment Preview -->
          <template #item.attachment="{ item }: any">
            <div v-if="item.attachment_url" class="d-flex align-center">
              <template v-if="item.is_image">
                <VAvatar
                  size="40"
                  rounded="lg"
                  class="cursor-pointer elevation-1 preview-thumbnail"
                  @click="(window as any).open(item.attachment_url, '_blank')"
                >
                  <VImg :src="item.attachment_url" cover />
                  <VTooltip activator="parent" location="top" class="preview-tooltip">
                    <VImg :src="item.attachment_url" width="200" rounded="lg" />
                  </VTooltip>
                </VAvatar>
              </template>
              <template v-else>
                <VBtn
                  icon
                  size="32"
                  variant="text"
                  color="secondary"
                  @click="(window as any).open(item.attachment_url, '_blank')"
                >
                  <VIcon size="20" icon="tabler-file-text" />
                </VBtn>
              </template>
            </div>
            <span v-else class="text-caption text-disabled">-</span>
          </template>

          <!-- Status -->
          <template #item.status="{ item }">
            <VChip
              :color="getStatusColor(item.status)"
              size="small"
              variant="tonal"
              class="font-weight-bold px-3"
              rounded="xl"
            >
              <template #prepend>
                <VIcon
                  start
                  size="12"
                  :icon="item.status === 'approved' ? 'tabler-circle-check' : (item.status === 'pending' ? 'tabler-clock' : 'tabler-circle-x')"
                />
              </template>
              {{ getStatusLabel(item.status) }}
            </VChip>
          </template>

          <!-- Actions -->
          <template #item.actions="{ item }">
            <div class="d-flex justify-end gap-1">
              <VCheckbox v-if="approvableIds.includes(item.id)" v-model="selected" :value="item.id" class="flex-grow-0" density="compact" hide-details aria-label="تحديد للموافقة" />
              <VTooltip text="عرض التفاصيل" location="top">
                <template #activator="{ props }">
                  <VBtn
                    v-bind="props"
                    icon
                    size="32"
                    variant="text"
                    color="primary"
                    class="action-btn"
                    @click="router.visit(`/hr/permission-requests/${item.id}`)"
                  >
                    <VIcon size="20" icon="tabler-eye" />
                  </VBtn>
                </template>
              </VTooltip>

              <template v-if="item.status === 'pending' && canManageAll">
                <VTooltip text="موافقة" location="top">
                  <template #activator="{ props }">
                    <VBtn
                      v-bind="props"
                      icon
                      size="32"
                      variant="text"
                      color="success"
                      class="action-btn"
                      @click="openApproveModal(item.id)"
                    >
                      <VIcon size="20" icon="tabler-check" />
                    </VBtn>
                  </template>
                </VTooltip>

                <VTooltip text="رفض" location="top">
                  <template #activator="{ props }">
                    <VBtn
                      v-bind="props"
                      icon
                      size="32"
                      variant="text"
                      color="error"
                      class="action-btn"
                      @click="openRejectModal(item.id)"
                    >
                      <VIcon size="20" icon="tabler-x" />
                    </VBtn>
                  </template>
                </VTooltip>
              </template>
            </div>
          </template>

          <template #no-data>
            <DsEmptyState
              compact
              title="لا توجد طلبات أذونات"
              :description="emptyPermissionRequestsDescription"
              icon="tabler-file-off"
            >
              <VBtn
                v-if="hasPermissionRequestsFilters"
                variant="tonal"
                color="secondary"
                @click="resetPermissionRequestsFilters"
              >
                مسح المرشحات
              </VBtn>
              <VBtn
                v-else
                color="primary"
                prepend-icon="tabler-plus"
                @click="router.visit('/hr/permission-requests/create')"
              >
                تقديم طلب جديد
              </VBtn>
            </DsEmptyState>
          </template>
        </VDataTableServer>
      </div>
    </VCard>

    <!-- Reject Modal -->
    <VDialog v-model="isRejectModalOpen" max-width="500">
      <VCard>
        <VCardTitle class="pa-6 d-flex align-center gap-2">
          <VIcon icon="tabler-circle-x" color="error" />
          <span>رفض طلب الإذن #{{ currentRequestId }}</span>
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
      <VCard>
        <VCardTitle class="pa-6 d-flex align-center gap-2">
          <VIcon icon="tabler-circle-check" color="success" />
          <span>الموافقة على الطلب #{{ currentRequestId }}</span>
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
.permission-requests-container {
  padding: 1.5rem;
  background: transparent;
}

.stats-card {
  &:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 40px 0 rgba(0, 0, 0, 0.12) !important;
  }

  .icon-box {
    padding: 12px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;

    &.bg-light-primary { background: rgba(var(--v-theme-primary), 0.12); }
    &.bg-light-warning { background: rgba(var(--v-theme-warning), 0.12); }
    &.bg-light-success { background: rgba(var(--v-theme-success), 0.12); }
    &.bg-light-error { background: rgba(var(--v-theme-error), 0.12); }
  }
}

.filters-card {
  padding: 8px;
}

.glass-button {
  background: rgba(var(--v-theme-primary), 0.9) !important;
  backdrop-filter: blur(4px) !important;
  color: white !important;
  border-radius: 12px !important;
  text-transform: none !important;
  font-weight: 600 !important;
  letter-spacing: 0.5px !important;

  &.elevated {
    box-shadow: 0 4px 14px 0 rgba(var(--v-theme-primary), 0.39) !important;
  }

  &:hover {
    background: rgb(var(--v-theme-primary)) !important;
    transform: translateY(-2px);
  }
}

.custom-table {
  background: transparent !important;

  :deep(thead) {
    background: rgba(var(--v-theme-primary), 0.05);

    th {
      font-weight: 600 !important;
      text-transform: uppercase;
      font-size: 0.75rem !important;
      letter-spacing: 1px;
      color: rgba(var(--v-theme-on-surface), 0.7) !important;
      height: 56px !important;
    }
  }

  :deep(tbody) {
    tr {
      transition: background-color 0.2s ease;
      &:hover {
        background-color: rgba(var(--v-theme-primary), 0.02) !important;
      }
    }
    td {
      height: 72px !important;
      border-bottom: 1px solid rgba(var(--v-theme-primary), 0.05) !important;
    }
  }
}

.type-indicator {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background-color: var(--v-theme-primary);

  &.early_leave { background-color: #ff4d4f; }
  &.late_arrival { background-color: #ffa940; }
  &.work_from_home { background-color: #52c41a; }
  &.overtime { background-color: #722ed1; }
  &.meeting_permission { background-color: #13c2c2; }
  &.training { background-color: #2f54eb; }
  &.personal { background-color: #eb2f96; }
  &.medical { background-color: #f5222d; }
  &.other { background-color: #8c8c8c; }
}

.action-btn {
  border-radius: 8px !important;
  transition: all 0.2s ease;

  &:hover {
    background: rgba(var(--v-theme-on-surface), 0.08) !important;
    transform: scale(1.1);
  }
}

.preview-thumbnail {
  border: 1px solid rgba(var(--v-theme-primary), 0.1);
  transition: all 0.2s ease;

  &:hover {
    transform: scale(1.1) rotate(2deg);
    box-shadow: 0 4px 12px 0 rgba(0, 0, 0, 0.15) !important;
  }
}

.preview-tooltip {
  :deep(.v-overlay__content) {
    background: transparent !important;
    box-shadow: none !important;
    padding: 0 !important;
  }
}

.permission-request-title-cell {
  max-width: min(250px, 100%);
}

.permreq-mobile-records {
  display: none;
  @media (max-width: 919px) {
    display: block;
  }
}

.permreq-desktop-table {
  @media (max-width: 919px) {
    display: none !important;
  }
}

.permreq-mobile-card {
  border-radius: 12px !important;
}
</style>
