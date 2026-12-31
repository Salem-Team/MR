<script setup lang="ts">
import { useDebounceFn } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import BulkApproveBar from '@/components/BulkApproveBar.vue'
import { formatDate } from '@/utils/date'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import { type ListExportFormat, goListExport } from '@/utils/listExport'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { safeRoute } from '@/utils/route'
import { employeeLabel } from '@/utils/employeeLabel'

const props = defineProps<{
  leaves: any
  leaveTypes: Array<{ id: number; name: string; name_ar: string | null }>
  employees: Array<{ id: number; name: string }>
  filters: {
    search?: string
    status?: string
    leave_type_id?: string
    user_id?: string
  }
  stats: {
    total: number
    approved: number
    pending: number
    rejected: number
  }
  canManageAll: boolean
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()

const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'hr.leaves.create',
    edit: 'hr.leaves.edit',
    delete: 'hr.leaves.delete',
  },
  () => props.can,
)
const { showConfirmDelete, showAlert } = useDialog()

const headers = [
  { title: 'الكود', key: 'employee_code', sortable: false },
  { title: 'الموظف', key: 'user' },
  { title: 'الموبايل', key: 'phone', sortable: false },
  { title: 'نوع الإجازة', key: 'leave_type' },
  { title: 'المدة', key: 'duration' },
  { title: 'التواريخ', key: 'dates' },
  { title: 'الحالة', key: 'status' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedLeaveType = ref(props.filters?.leave_type_id || '')
const selectedEmployee = ref(props.filters?.user_id || '')
const itemsPerPage = ref(props.leaves?.per_page || 15)
const page = ref((props.leaves?.current_page || 1) - 1)

const applyLeaveFilters = useDebounceFn(() => {
  page.value = 0
  updateParams()
}, 380)

watch([search, selectedStatus, selectedLeaveType, selectedEmployee], () => {
  applyLeaveFilters()
})

function updateParams() {
  router.get(safeRoute('hr.leaves.index'), {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    leave_type_id: selectedLeaveType.value || undefined,
    user_id: selectedEmployee.value || undefined,
    page: page.value + 1,
    per_page: itemsPerPage.value,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

function updateOptions(options: any) {
  // If items per page changed, reset to page 1
  if (options.itemsPerPage !== itemsPerPage.value)
    page.value = 0
  else
    page.value = options.page - 1

  itemsPerPage.value = options.itemsPerPage
  updateParams()
}

const leavesList = computed(() => {
  const l = props.leaves
  if (!l)
    return []
  if (Array.isArray(l))
    return l
  return Array.isArray(l.data) ? l.data : []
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

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    pending: 'قيد الانتظار',
    approved: 'موافق عليه',
    rejected: 'مرفوض',
    cancelled: 'ملغي',
  }
  return labels[status] || 'غير محدد'
}

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'قيد الانتظار', value: 'pending' },
  { title: 'موافق عليه', value: 'approved' },
  { title: 'مرفوض', value: 'rejected' },
  { title: 'ملغي', value: 'cancelled' },
]

function exportLeaves(format: ListExportFormat) {
  goListExport('/hr/leaves/export', format, {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    leave_type_id: selectedLeaveType.value || undefined,
    user_id: selectedEmployee.value || undefined,
  })
}

async function deleteLeave(leaveId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا الطلب؟')) {
    router.delete(safeRoute('hr.leaves.destroy', { leave: leaveId }), {
      preserveScroll: true,
      onError: () => showAlert('تعذّر حذف الطلب. تحقق من الصلاحيات أو حالة الطلب.', 'error'),
    })
  }
}

const totalLeaves = computed(() => props.leaves?.total ?? 0)

const leavesTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalLeaves.value / per))
})

function setLeavePageFromPagination(oneBased: number) {
  page.value = oneBased - 1
  updateParams()
}

// Modal States
const isRejectModalOpen = ref(false)
const isApproveModalOpen = ref(false)
const currentLeaveId = ref<number | null>(null)
const rejectionReason = ref('')
const adminNotes = ref('')
const isSubmitting = ref(false)
const managerStage = ref(false)

function openRejectModal(item: any) {
  currentLeaveId.value = item.id
  managerStage.value = item.can_manager_approve
  rejectionReason.value = ''
  adminNotes.value = ''
  isRejectModalOpen.value = true
}

function openApproveModal(item: any) {
  currentLeaveId.value = item.id
  managerStage.value = item.can_manager_approve
  adminNotes.value = ''
  isApproveModalOpen.value = true
}

const hasLeavesFilters = computed(() =>
  !!(
    String(search.value || '').trim()
    || selectedStatus.value
    || selectedLeaveType.value
    || selectedEmployee.value
  ),
)

function resetLeavesFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedLeaveType.value = ''
  selectedEmployee.value = ''
  page.value = 0
  updateParams()
}

const emptyLeavesDescription = computed(() =>
  hasLeavesFilters.value
    ? 'لم نجد طلبات إجازة تطابق البحث أو المرشحات. جرّب مسح الفلاتر.'
    : 'لم يُسجّل أي طلب إجازة بعد. يمكنك تقديم طلب جديد عند الحاجة.',
)

function handleReject() {
  if (!currentLeaveId.value)
    return

  isSubmitting.value = true
  router.post(safeRoute(managerStage.value ? 'hr.leaves.manager-reject' : 'hr.leaves.reject', { leave: currentLeaveId.value }), {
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
  if (!currentLeaveId.value)
    return

  isSubmitting.value = true
  router.post(safeRoute(managerStage.value ? 'hr.leaves.manager-approve' : 'hr.leaves.approve', { leave: currentLeaveId.value }), {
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

const selected = ref<number[]>([])
const approvableIds = computed<number[]>(() => leavesList.value.filter((r: any) => r.status === 'pending' && (r.can_manager_approve || r.can_hr_approve)).map((r: any) => r.id))
</script>

<template>
  <Head title="الإجازات" />

  <div class="leaves-page-wrapper" dir="rtl">
    <AppPageHeader
      title="سجل الإجازات"
      icon="tabler-calendar"
    >
      <template #actions>
        <VMenu location="bottom end">
          <template #activator="{ props }">
            <VBtn
              v-bind="props"
              variant="tonal"
              color="secondary"
              prepend-icon="tabler-download"
            >
              تصدير
              <VIcon icon="tabler-chevron-down" end />
            </VBtn>
          </template>
          <VList min-width="140">
            <VListItem prepend-icon="tabler-file-type-pdf" title="PDF" @click="exportLeaves('pdf')" />
            <VListItem prepend-icon="tabler-file-type-xls" title="Excel" @click="exportLeaves('excel')" />
            <VListItem prepend-icon="tabler-file-type-csv" title="CSV" @click="exportLeaves('csv')" />
            <VListItem prepend-icon="tabler-printer" title="طباعة" @click="exportLeaves('print')" />
          </VList>
        </VMenu>

        <VBtn
          v-if="canCreate"
          prepend-icon="tabler-plus"
          color="primary"
          @click="router.visit(safeRoute('hr.leaves.create'))"
        >
          طلب إجازة جديد
        </VBtn>
      </template>
    </AppPageHeader>

    <!-- Stats Cards -->
    <VRow class="mb-6">
      <VCol cols="12" sm="6" md="3">
        <VCard class="stats-card total-card">
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-subtitle-2 mb-1 text-medium-emphasis">
                إجمالي الطلبات
              </div>
              <div class="ds-number text-h4 font-weight-bold">
                {{ props.stats?.total || 0 }}
              </div>
            </div>
            <VAvatar color="primary" variant="tonal" rounded size="48">
              <VIcon icon="tabler-files" size="28" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" md="3">
        <VCard class="stats-card approved-card">
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-subtitle-2 mb-1 text-medium-emphasis">
                موافق عليه
              </div>
              <div class="ds-number text-h4 font-weight-bold text-success">
                {{ props.stats?.approved || 0 }}
              </div>
            </div>
            <VAvatar color="success" variant="tonal" rounded size="48">
              <VIcon icon="tabler-check" size="28" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" md="3">
        <VCard class="stats-card pending-card">
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-subtitle-2 mb-1 text-medium-emphasis">
                قيد الانتظار
              </div>
              <div class="ds-number text-h4 font-weight-bold text-warning">
                {{ props.stats?.pending || 0 }}
              </div>
            </div>
            <VAvatar color="warning" variant="tonal" rounded size="48">
              <VIcon icon="tabler-clock" size="28" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" md="3">
        <VCard class="stats-card rejected-card">
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-subtitle-2 mb-1 text-medium-emphasis">
                مرفوض
              </div>
              <div class="ds-number text-h4 font-weight-bold text-error">
                {{ props.stats?.rejected || 0 }}
              </div>
            </div>
            <VAvatar color="error" variant="tonal" rounded size="48">
              <VIcon icon="tabler-x" size="28" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VCard>
      <!-- Filters -->
      <div class="pa-6">
        <VRow>
          <VCol cols="12" md="4" lg="3">
            <AppTextField
              v-model="search"
              placeholder="بحث باسم الموظف..."
              prepend-inner-icon="tabler-search"
              clearable
              density="compact"
              class="premium-input"
            />
          </VCol>
          <VCol cols="12" md="4" lg="3">
            <AppSelect
              v-model="selectedStatus"
              :items="statusOptions"
              placeholder="تصفية حسب الحالة"
              prepend-inner-icon="tabler-filter"
              clearable
              density="compact"
              class="premium-input"
            />
          </VCol>
          <VCol cols="12" md="4" lg="3">
            <AppSelect
              v-model="selectedLeaveType"
              :items="leaveTypes.map(lt => ({ title: lt.name_ar || lt.name, value: lt.id }))"
              placeholder="نوع الإجازة"
              prepend-inner-icon="tabler-category"
              clearable
              density="compact"
              class="premium-input"
            />
          </VCol>
          <VCol v-if="canManageAll" cols="12" md="4" lg="3">
            <AppSelect
              v-model="selectedEmployee"
              :items="employees.map(e => ({ title: employeeLabel(e), value: e.id }))"
              placeholder="الموظف"
              prepend-inner-icon="tabler-user"
              clearable
              density="compact"
              class="premium-input"
            />
          </VCol>
        </VRow>
      </div>

      <BulkApproveBar v-model="selected" :ids="approvableIds" url="/hr/leaves/bulk-approve" />
      <!-- موبايل: بطاقات (≤919px) — نفس breakpoint السايدبار والشريط السفلي -->
      <div class="leaves-mobile-records px-4 pb-4">
        <template v-if="leavesList.length">
          <VCard
            v-for="item in leavesList"
            :key="item.id"
            variant="outlined"
            class="leaves-mobile-card mb-3"
          >
            <VCardText class="pa-3">
              <div class="d-flex align-center justify-space-between gap-2 mb-2">
                <div class="d-flex align-center min-width-0">
                  <VAvatar size="36" class="me-2 flex-shrink-0" color="primary" variant="tonal">
                    <span class="text-xs">{{ item.user?.name?.charAt(0) || 'U' }}</span>
                  </VAvatar>
                  <div class="min-width-0">
                    <div class="font-weight-bold text-body-2 text-truncate">
                      {{ item.user?.name || '—' }}
                    </div>
                    <div v-if="item.user?.employee_code" class="text-caption text-disabled">
                      {{ item.user.employee_code }}
                    </div>
                    <div v-if="item.user?.email" class="text-caption text-medium-emphasis text-truncate">{{ item.user.email }}</div>
                    <div v-if="item.user?.phone" class="text-caption text-medium-emphasis"><bdi dir="ltr">{{ item.user.phone }}</bdi></div>
                  </div>
                </div>
                <VChip
                  :color="getStatusColor(item.status)"
                  size="small"
                  class="font-weight-bold flex-shrink-0"
                >
                  {{ getStatusLabel(item.status) }}<template v-if="item.status === 'pending'"> - {{ item.awaits_manager ? 'بانتظار المدير' : 'بانتظار HR' }}</template><template v-if="item.replaces_leave_id && item.status === 'pending'"> (تعديل)</template><template v-if="item.pending_change_id"> (تعديل معلق)</template>
                </VChip>
              </div>
              <VChip size="small" label variant="outlined" color="primary" class="mb-2">
                {{ item.leave_type?.name_ar || item.leave_type?.name || '—' }}
              </VChip>
              <div class="leaves-mobile-meta text-caption text-medium-emphasis">
                <div><span class="text-high-emphasis font-weight-medium">المدة:</span> {{ item.total_days }} أيام</div>
                <div class="mt-1">
                  <VIcon icon="tabler-calendar-plus" size="14" class="text-success me-1" />
                  من {{ formatDate(item.start_date) }}
                </div>
                <div class="mt-1">
                  <VIcon icon="tabler-calendar-minus" size="14" class="text-error me-1" />
                  إلى {{ formatDate(item.end_date) }}
                </div>
              </div>
              <div class="d-flex flex-wrap gap-1 justify-end mt-3">
                <VBtn size="small" variant="tonal" color="default" @click="router.visit(safeRoute('hr.leaves.show', { leave: item.id }))">
                  <VIcon icon="tabler-eye" start size="18" />
                  عرض
                </VBtn>
                <template v-if="item.status === 'pending'">
                  <template v-if="item.can_manager_approve || item.can_hr_approve">
                    <VCheckbox v-if="approvableIds.includes(item.id)" v-model="selected" :value="item.id" class="flex-grow-0" density="compact" hide-details aria-label="تحديد للموافقة" />
                    <VBtn size="small" variant="tonal" color="success" @click="openApproveModal(item)">
                      <VIcon icon="tabler-check" start size="18" />
                      موافقة
                    </VBtn>
                    <VBtn size="small" variant="tonal" color="error" @click="openRejectModal(item)">
                      <VIcon icon="tabler-x" start size="18" />
                      رفض
                    </VBtn>
                  </template>
                  <VBtn v-if="canEdit" size="small" variant="tonal" color="primary" @click="router.visit(safeRoute('hr.leaves.edit', { leave: item.id }))">
                    <VIcon icon="tabler-edit" start size="18" />
                    تعديل
                  </VBtn>
                  <VBtn v-if="canDelete" size="small" variant="tonal" color="error" @click="deleteLeave(item.id)">
                    <VIcon icon="tabler-trash" start size="18" />
                    حذف
                  </VBtn>
                </template>
              </div>
            </VCardText>
          </VCard>
          <div v-if="leavesTotalPages > 1" class="d-flex justify-center pb-2">
            <CrmPagination
              :model-value="page + 1"
              :length="leavesTotalPages"
              @update:model-value="setLeavePageFromPagination"
            />
          </div>
        </template>
        <DsEmptyState
          v-else
          compact
          title="لا توجد طلبات إجازة"
          :description="emptyLeavesDescription"
          icon="tabler-calendar-off"
        >
          <VBtn
            v-if="hasLeavesFilters"
            variant="tonal"
            color="secondary"
            @click="resetLeavesFilters"
          >
            إعادة تعيين الفلاتر
          </VBtn>
          <VBtn
            v-else-if="canCreate"
            color="primary"
            prepend-icon="tabler-plus"
            @click="router.visit(safeRoute('hr.leaves.create'))"
          >
            طلب إجازة
          </VBtn>
        </DsEmptyState>
      </div>

      <!-- سطح المكتب: جدول -->
      <div class="leaves-desktop-table">
        <VDataTableServer
          v-model:items-per-page="itemsPerPage"
          :page="page + 1" @update:page="(v: number) => page = v - 1"
          :headers="headers"
          :items="leavesList"
          :items-length="props.leaves?.total ?? 0"
          item-value="id"
          class="premium-table text-no-wrap"
          hover
          @update:options="updateOptions"
        >
          <!-- User Column -->
          <template #item.employee_code="{ item }">
            {{ item.user?.employee_code || '—' }}
          </template>
          <template #item.user="{ item }">
            <div class="d-flex align-center">
              <VAvatar size="32" class="me-2" color="primary" variant="tonal">
                <span class="text-xs">{{ item.user?.name?.charAt(0) || 'U' }}</span>
              </VAvatar>
              <div class="d-flex flex-column">
                <span class="font-weight-medium text-body-1">{{ item.user?.name || '-' }}</span>
                <span class="text-caption text-disabled">{{ item.user?.email }}</span>
              </div>
            </div>
          </template>
          <template #item.phone="{ item }">
            <bdi dir="ltr">{{ item.user?.phone || '—' }}</bdi>
          </template>

          <!-- Leave Type -->
          <template #item.leave_type="{ item }">
            <VChip size="small" label variant="outlined" color="primary">
              {{ item.leave_type?.name_ar || item.leave_type?.name || '-' }}
            </VChip>
          </template>

          <!-- Duration -->
          <template #item.duration="{ item }">
            <span class="font-weight-medium">{{ item.total_days }}</span> <span class="text-muted text-caption">أيام</span>
          </template>

          <!-- Dates -->
          <template #item.dates="{ item }">
            <div class="d-flex flex-column">
              <div class="d-flex align-center gap-1">
                <VIcon icon="tabler-calendar-plus" size="14" class="text-success" />
                <span class="text-caption">من: {{ formatDate(item.start_date) }}</span>
              </div>
              <div class="d-flex align-center gap-1 mt-1">
                <VIcon icon="tabler-calendar-minus" size="14" class="text-error" />
                <span class="text-caption">إلى: {{ formatDate(item.end_date) }}</span>
              </div>
            </div>
          </template>

          <!-- Status -->
          <template #item.status="{ item }">
            <VChip
              :color="getStatusColor(item.status)"
              size="small"
              class="font-weight-bold"
            >
              {{ getStatusLabel(item.status) }}<template v-if="item.status === 'pending'"> - {{ item.awaits_manager ? 'بانتظار المدير' : 'بانتظار HR' }}</template><template v-if="item.replaces_leave_id && item.status === 'pending'"> (تعديل)</template><template v-if="item.pending_change_id"> (تعديل معلق)</template>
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
                    size="small"
                    variant="text"
                    color="default"
                    @click="router.visit(safeRoute('hr.leaves.show', { leave: item.id }))"
                  >
                    <VIcon size="20" icon="tabler-eye" />
                  </VBtn>
                </template>
              </VTooltip>

              <template v-if="item.status === 'pending'">
                <template v-if="item.can_manager_approve || item.can_hr_approve">
                  <VTooltip text="موافقة" location="top">
                    <template #activator="{ props }">
                      <VBtn
                        v-bind="props"
                        icon
                        size="small"
                        variant="text"
                        color="success"
                        @click="openApproveModal(item)"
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
                        size="small"
                        variant="text"
                        color="error"
                        @click="openRejectModal(item)"
                      >
                        <VIcon size="20" icon="tabler-x" />
                      </VBtn>
                    </template>
                  </VTooltip>
                </template>

                <VTooltip v-if="canEdit" text="تعديل" location="top">
                  <template #activator="{ props }">
                    <VBtn
                      v-bind="props"
                      icon
                      size="small"
                      variant="text"
                      color="primary"
                      @click="router.visit(safeRoute('hr.leaves.edit', { leave: item.id }))"
                    >
                      <VIcon size="20" icon="tabler-edit" />
                    </VBtn>
                  </template>
                </VTooltip>

                <VTooltip v-if="canDelete" text="حذف" location="top">
                  <template #activator="{ props }">
                    <VBtn
                      v-bind="props"
                      icon
                      size="small"
                      variant="text"
                      color="error"
                      @click="deleteLeave(item.id)"
                    >
                      <VIcon size="20" icon="tabler-trash" />
                    </VBtn>
                  </template>
                </VTooltip>
              </template>
            </div>
          </template>

          <template #no-data>
            <DsEmptyState
              compact
              title="لا توجد طلبات إجازة"
              :description="emptyLeavesDescription"
              icon="tabler-calendar-off"
            >
              <VBtn
                v-if="hasLeavesFilters"
                variant="tonal"
                color="secondary"
                @click="resetLeavesFilters"
              >
                إعادة تعيين الفلاتر
              </VBtn>
              <VBtn
                v-else-if="canCreate"
                color="primary"
                prepend-icon="tabler-plus"
                @click="router.visit(safeRoute('hr.leaves.create'))"
              >
                طلب إجازة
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
          <span>رقم طلب رفض #{{ currentLeaveId }}</span>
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
          <span>الموافقة على الطلب #{{ currentLeaveId }}</span>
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
.stats-card {
  transition: transform 0.2s ease, box-shadow 0.2s ease;
  border-radius: 12px;
  border: 1px solid rgba(var(--v-border-color), 0.05);

  &:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 24px -10px rgba(var(--v-theme-on-surface), 0.1) !important;
  }
}

.premium-input {
  :deep(.v-field) {
    border-radius: 8px;
  }
}

.premium-table {
  :deep(thead) {
    background: rgba(var(--v-theme-on-surface), 0.02);

    th {
      font-weight: 600 !important;
      text-transform: uppercase;
      font-size: 0.75rem;
      letter-spacing: 0.5px;
    }
  }

  :deep(tbody tr) {
    transition: background-color 0.15s ease;

    &:hover {
      background-color: rgba(var(--v-theme-primary), 0.02) !important;
    }
  }
}

.leaves-mobile-records {
  display: none;
  @media (max-width: 919px) {
    display: block;
  }
}

.leaves-desktop-table {
  @media (max-width: 919px) {
    display: none !important;
  }
}

.leaves-mobile-card {
  border-radius: 12px !important;
}
</style>
