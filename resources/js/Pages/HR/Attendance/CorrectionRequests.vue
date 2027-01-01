<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import AppPageHeader from '@/components/AppPageHeader.vue'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import BulkApproveBar from '@/components/BulkApproveBar.vue'
import { useCan } from '@/composables/useCan'
import { useDialog } from '@/composables/useDialog'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { useShowMobileCardsForNav } from '@/composables/useShowMobileCardsForNav'

const props = defineProps<{
  requests: any
  filters: {
    status?: string
    user_id?: string
    date_from?: string
    date_to?: string
  }
  employees: Array<{ id: number; name: string; employee_code: string | null }>
  canManageAll: boolean
}>()

const showMobileCards = useShowMobileCardsForNav()

const headers = [
  { title: 'الكود', key: 'employee_code', sortable: false },
  { title: 'الموظف', key: 'user' },
  { title: 'الموبايل', key: 'phone', sortable: false },
  { title: 'التاريخ', key: 'date' },
  { title: 'نوع الطلب', key: 'request_type' },
  { title: 'وقت الحضور المطلوب', key: 'requested_check_in' },
  { title: 'وقت الانصراف المطلوب', key: 'requested_check_out' },
  { title: 'السبب', key: 'reason' },
  { title: 'الحالة', key: 'status' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const selectedStatus = ref(props.filters?.status || '')
const selectedEmployee = ref(props.filters?.user_id || '')
const dateFrom = ref(props.filters?.date_from || '')
const dateTo = ref(props.filters?.date_to || '')
const itemsPerPage = ref(props.requests?.per_page || 20)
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

const correctionTotalPages = computed(() => {
  const per = itemsPerPage.value || 20
  return Math.max(1, Math.ceil(totalRequests.value / per))
})

function goToCorrectionPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  router.get('/hr/attendance/correction-requests', {
    status: selectedStatus.value || undefined,
    user_id: selectedEmployee.value || undefined,
    date_from: dateFrom.value || undefined,
    date_to: dateTo.value || undefined,
    page: oneBased,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'قيد الانتظار', value: 'pending' },
  { title: 'موافق عليه', value: 'approved' },
  { title: 'مرفوض', value: 'rejected' },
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
  page.value = options.page - 1
  itemsPerPage.value = options.itemsPerPage

  router.get('/hr/attendance/correction-requests', {
    status: selectedStatus.value || undefined,
    user_id: selectedEmployee.value || undefined,
    date_from: dateFrom.value || undefined,
    date_to: dateTo.value || undefined,
    page: options.page,
    per_page: options.itemsPerPage,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

function applyFilters() {
  router.get('/hr/attendance/correction-requests', {
    status: selectedStatus.value || undefined,
    user_id: selectedEmployee.value || undefined,
    date_from: dateFrom.value || undefined,
    date_to: dateTo.value || undefined,
    page: 1,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const hasCorrectionFilters = computed(() =>
  !!(
    selectedStatus.value
    || selectedEmployee.value
    || dateFrom.value
    || dateTo.value
  ),
)

function resetCorrectionFilters() {
  selectedStatus.value = ''
  selectedEmployee.value = ''
  dateFrom.value = ''
  dateTo.value = ''
  applyFilters()
}

const emptyCorrectionDescription = computed(() =>
  hasCorrectionFilters.value
    ? 'لم نجد طلبات تطابق الحالة أو الموظف أو الفترة. جرّب مسح المرشحات.'
    : 'لا توجد طلبات تصحيح حضور مسجّلة حالياً.',
)

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending: 'warning',
    approved: 'success',
    rejected: 'error',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    pending: 'قيد الانتظار',
    approved: 'موافق عليه',
    rejected: 'مرفوض',
  }
  return labels[status] || 'غير محدد'
}

function getRequestTypeLabel(type: string) {
  const labels: Record<string, string> = {
    correction: 'تصحيح',
    missing_entry: 'إدخال مفقود',
  }
  return labels[type] || type
}

const { showConfirm } = useDialog()

function approveRequest(requestId: number) {
  showConfirm({ title: 'تأكيد الموافقة', message: 'هل أنت متأكد من الموافقة على هذا الطلب؟', confirmText: 'موافق', variant: 'primary' }).then((ok) => {
    if (ok) {
      router.post(`/hr/attendance/correction-requests/${requestId}/approve`, {}, {
        preserveScroll: true,
        onSuccess: () => {
          router.reload()
        },
      })
    }
  })
}

function rejectRequest(requestId: number) {
  const reason = prompt('يرجى إدخال سبب الرفض:')
  if (reason) {
    router.post(`/hr/attendance/correction-requests/${requestId}/reject`, {
      rejection_reason: reason,
    }, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload()
      },
    })
  }
}

const { can } = useCan()
const selected = ref<number[]>([])
const approvableIds = computed<number[]>(() => can('hr.attendance.edit')
  ? requestsList.value.filter((r: any) => r.status === 'pending' && props.canManageAll).map((r: any) => r.id)
  : [])
</script>

<template>
  <div class="inertia-hr-page">
    <Head title="تصحيحات الحضور" />

    <AppPageHeader
      title="تصحيحات الحضور"
      icon="tabler-clock-edit"
    >
      <template #actions>
        <VBtn
          prepend-icon="tabler-plus"
          @click="router.visit('/hr/attendance/correction-requests/create')"
        >
          إضافة جديد
        </VBtn>
      </template>
    </AppPageHeader>

    <VRow>
      <VCol cols="12">
        <VCard>
          <!-- Filters -->
          <VCardText>
            <VRow>
              <VCol
                cols="12"
                md="3"
              >
                <AppSelect
                  v-model="selectedStatus"
                  :items="statusOptions"
                  label="الحالة"
                  clearable
                  @update:model-value="applyFilters"
                />
              </VCol>
              <VCol
                v-if="canManageAll"
                cols="12"
                md="3"
              >
                <AppSelect
                  v-model="selectedEmployee"
                  :items="employeeOptions"
                  label="الموظف"
                  clearable
                  @update:model-value="applyFilters"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="dateFrom"
                  label="من تاريخ"
                  clearable
                  @update:model-value="applyFilters"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="dateTo"
                  label="إلى تاريخ"
                  clearable
                  @update:model-value="applyFilters"
                />
              </VCol>
            </VRow>
          </VCardText>

          <VDivider />

          <BulkApproveBar v-model="selected" reason-required :ids="approvableIds" url="/hr/attendance/correction-requests/bulk-approve" />
          <div
            v-if="showMobileCards"
            class="correction-req-mobile-wrap pa-3"
          >
            <template v-if="requestsList.length">
              <VCard
                v-for="item in requestsList"
                :key="item.id"
                variant="outlined"
                class="correction-req-mobile-card mb-3"
              >
                <VCardText class="pa-4">
                  <div class="d-flex justify-space-between align-start gap-2 mb-2">
                    <div class="font-weight-bold text-body-1 min-width-0">
                      {{ item.user?.name || '—' }}
                      <div v-if="item.user?.employee_code" class="text-caption text-disabled">
                        {{ item.user?.employee_code }}
                      </div>
                      <div v-if="item.user?.email" class="text-caption text-medium-emphasis">{{ item.user.email }}</div>
                      <div v-if="item.user?.phone" class="text-caption text-medium-emphasis"><bdi dir="ltr">{{ item.user.phone }}</bdi></div>
                    </div>
                    <VChip
                      :color="getStatusColor(item.status)"
                      size="small"
                      variant="tonal"
                      class="flex-shrink-0"
                    >
                      {{ getStatusLabel(item.status) }}
                    </VChip>
                  </div>
                  <div class="text-caption text-medium-emphasis mb-2">
                    <VIcon
                      icon="tabler-calendar"
                      size="14"
                      class="me-1 opacity-70"
                    />
                    {{ item.date || '—' }}
                  </div>
                  <VChip
                    size="small"
                    variant="tonal"
                    class="mb-2"
                  >
                    {{ getRequestTypeLabel(item.request_type) }}
                  </VChip>
                  <div class="text-body-2 text-medium-emphasis mb-1">
                    <span class="font-weight-medium">حضور:</span>
                    {{ item.requested_check_in || '—' }}
                    <span class="mx-1">·</span>
                    <span class="font-weight-medium">انصراف:</span>
                    {{ item.requested_check_out || '—' }}
                  </div>
                  <p
                    v-if="item.reason"
                    class="text-body-2 text-medium-emphasis correction-req-reason-clamp mb-0"
                  >
                    {{ item.reason }}
                  </p>
                  <div
                    v-if="item.status === 'pending' && canManageAll"
                    class="d-flex flex-wrap gap-2 mt-4 pt-3 correction-req-card-actions"
                  >
                    <VCheckbox v-if="approvableIds.includes(item.id)" v-model="selected" :value="item.id" class="flex-grow-0" density="compact" hide-details aria-label="تحديد للموافقة" />
                    <VBtn
                      size="small"
                      variant="tonal"
                      color="success"
                      prepend-icon="tabler-check"
                      @click="approveRequest(item.id)"
                    >
                      موافقة
                    </VBtn>
                    <VBtn
                      size="small"
                      variant="tonal"
                      color="error"
                      prepend-icon="tabler-x"
                      @click="rejectRequest(item.id)"
                    >
                      رفض
                    </VBtn>
                  </div>
                </VCardText>
              </VCard>
            </template>
            <DsEmptyState
              v-else
              compact
              title="لا توجد طلبات تصحيح"
              :description="emptyCorrectionDescription"
              icon="tabler-calendar-time"
            >
              <VBtn
                v-if="hasCorrectionFilters"
                variant="tonal"
                color="secondary"
                @click="resetCorrectionFilters"
              >
                إعادة تعيين الفلاتر
              </VBtn>
            </DsEmptyState>
            <div
              v-if="requestsList.length && correctionTotalPages > 1"
              class="d-flex justify-center pt-2"
            >
              <CrmPagination
                :model-value="page + 1"
                :length="correctionTotalPages"
                @update:model-value="goToCorrectionPage"
              />
            </div>
          </div>

          <VDataTableServer
            v-else
            v-model:items-per-page="itemsPerPage"
            :page="page + 1" @update:page="(v: number) => page = v - 1"
            :headers="headers"
            :items="requestsList"
            :items-length="totalRequests"
            item-value="id"
            class="text-no-wrap"
            @update:options="updateOptions"
          >
            <!-- User -->
            <template #item.employee_code="{ item }">
              <span class="text-body-2">{{ item.user?.employee_code || '—' }}</span>
            </template>
            <template #item.user="{ item }">
              <span class="text-body-2">{{ item.user?.name || '-' }}</span>
              <div v-if="item.user?.email" class="text-caption text-disabled">
                {{ item.user?.email }}
              </div>
            </template>
            <template #item.phone="{ item }">
              <bdi dir="ltr" class="text-body-2">{{ item.user?.phone || '—' }}</bdi>
            </template>

            <!-- Date -->
            <template #item.date="{ item }">
              <span class="text-body-2">{{ item.date || '-' }}</span>
            </template>

            <!-- Request Type -->
            <template #item.request_type="{ item }">
              <VChip
                size="small"
                variant="tonal"
              >
                {{ getRequestTypeLabel(item.request_type) }}
              </VChip>
            </template>

            <!-- Requested Check In -->
            <template #item.requested_check_in="{ item }">
              <span class="text-body-2">{{ item.requested_check_in || '-' }}</span>
            </template>

            <!-- Requested Check Out -->
            <template #item.requested_check_out="{ item }">
              <span class="text-body-2">{{ item.requested_check_out || '-' }}</span>
            </template>

            <!-- Reason -->
            <template #item.reason="{ item }">
              <span class="text-body-2">{{ item.reason ? (item.reason.length > 50 ? `${item.reason.substring(0, 50)}...` : item.reason) : '-' }}</span>
            </template>

            <!-- Status -->
            <template #item.status="{ item }">
              <VChip
                :color="getStatusColor(item.status)"
                size="small"
                variant="tonal"
              >
                {{ getStatusLabel(item.status) }}
              </VChip>
            </template>

            <!-- Actions -->
            <template #item.actions="{ item }">
              <div class="d-flex gap-2">
                <VCheckbox v-if="approvableIds.includes(item.id)" v-model="selected" :value="item.id" class="flex-grow-0" density="compact" hide-details aria-label="تحديد للموافقة" />
                <VBtn
                  v-if="item.status === 'pending' && canManageAll"
                  icon
                  size="small"
                  color="success"
                  variant="text"
                  @click="approveRequest(item.id)"
                >
                  <VIcon
                    size="22"
                    icon="tabler-check"
                  />
                </VBtn>
                <VBtn
                  v-if="item.status === 'pending' && canManageAll"
                  icon
                  size="small"
                  color="error"
                  variant="text"
                  @click="rejectRequest(item.id)"
                >
                  <VIcon
                    size="22"
                    icon="tabler-x"
                  />
                </VBtn>
              </div>
            </template>

            <template #no-data>
              <DsEmptyState
                compact
                title="لا توجد طلبات تصحيح"
                :description="emptyCorrectionDescription"
                icon="tabler-calendar-time"
              >
                <VBtn
                  v-if="hasCorrectionFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetCorrectionFilters"
                >
                  إعادة تعيين الفلاتر
                </VBtn>
              </DsEmptyState>
            </template>
          </VDataTableServer>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.correction-req-mobile-card {
  border-radius: 12px;
}
.correction-req-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
.correction-req-reason-clamp {
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
</style>
