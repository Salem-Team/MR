<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { useDebounceFn } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import BulkApproveBar from '@/components/BulkApproveBar.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { useDialog } from '@/composables/useDialog'
import { useShowMobileCardsForNav } from '@/composables/useShowMobileCardsForNav'

const props = defineProps<{
  requests: any
  filters: {
    status?: string
    user_id?: string
    date_from?: string
    date_to?: string
    search?: string
  }
  canApprove: boolean
  canViewAll?: boolean
  employees: Array<{ id: number; name: string; employee_code: string | null }>
}>()
const inertiaPage = usePage()
const { showConfirmDelete } = useDialog()

const showMobileCards = useShowMobileCardsForNav()
const showMobileFilters = ref(false)

const authUser = computed(() => (inertiaPage.props as any).auth?.user)

function canDeleteRequest(item: { user_id?: number; status: string }) {
  const uid = authUser.value?.id
  if (!uid || item.user_id !== uid)
    return false
  return item.status === 'pending_hr_review' || item.status === 'pending'
}

async function deleteRequest(item: { id: number; user_id?: number; status: string }) {
  if (!canDeleteRequest(item))
    return
  if (!(await showConfirmDelete('هل أنت متأكد من حذف هذا الطلب؟ لا يمكن التراجع عن هذا الإجراء.')))
    return
  router.delete(`/hr/short-leave-requests/${item.id}`, { preserveScroll: true, onSuccess: () => router.reload() })
}

const headers = [
  { title: 'الكود', key: 'employee_code', sortable: false },
  { title: 'الموظف', key: 'user' },
  { title: 'الموبايل', key: 'phone', sortable: false },
  { title: 'التاريخ', key: 'date' },
  { title: 'من وقت', key: 'start_time' },
  { title: 'إلى وقت', key: 'end_time' },
  { title: 'المدة', key: 'duration' },
  { title: 'السبب', key: 'reason' },
  { title: 'الحالة', key: 'status' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedEmployee = ref(props.filters?.user_id || '')
const dateFrom = ref(props.filters?.date_from || '')
const dateTo = ref(props.filters?.date_to || '')
const itemsPerPage = ref(props.requests?.per_page || 15)
const currentPage = ref((props.requests?.current_page || 1) - 1)

watch(() => props.requests?.current_page, (newPage) => {
  if (newPage)
    currentPage.value = newPage - 1
})

const requestsList = computed(() => {
  if (!props.requests || !props.requests.data)
    return []
  return props.requests.data
})

const totalRequests = computed(() => {
  return props.requests?.total || 0
})

const shortLeaveTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalRequests.value / per))
})

function goToShortLeavePage(oneBased: number) {
  if (oneBased < 1 || oneBased === currentPage.value + 1)
    return
  currentPage.value = oneBased - 1
  router.get('/hr/short-leave-requests', {
    search: search.value || undefined,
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
  { title: 'موافق عليه من HR', value: 'hr_approved' },
  { title: 'موافق عليه من Admin', value: 'approved' },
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

function refresh() {
  router.get('/hr/short-leave-requests', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    user_id: selectedEmployee.value || undefined,
    date_from: dateFrom.value || undefined,
    date_to: dateTo.value || undefined,
    page: currentPage.value + 1,
    per_page: itemsPerPage.value,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

function updateOptions(options: any) {
  if (currentPage.value === options.page - 1 && itemsPerPage.value === options.itemsPerPage)
    return
  currentPage.value = options.page - 1
  itemsPerPage.value = options.itemsPerPage
  refresh()
}

const applyFiltersDebounced = useDebounceFn(() => {
  currentPage.value = 0
  refresh()
}, 350)

watch([search, selectedStatus, selectedEmployee, dateFrom, dateTo], applyFiltersDebounced)

function clearFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedEmployee.value = ''
  dateFrom.value = ''
  dateTo.value = ''
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending: 'warning',
    hr_approved: 'info',
    approved: 'success',
    rejected: 'error',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    pending: 'قيد الانتظار',
    hr_approved: 'موافق عليه من HR',
    approved: 'موافق عليه',
    rejected: 'مرفوض',
  }
  return labels[status] || 'غير محدد'
}

function formatDuration(minutes: number) {
  if (!minutes)
    return '-'
  const hours = Math.floor(minutes / 60)
  const mins = minutes % 60
  return hours > 0 ? `${hours} س ${mins} د` : `${mins} د`
}

const hasShortLeaveFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value || selectedEmployee.value || dateFrom.value || dateTo.value),
)

function resetShortLeaveFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedEmployee.value = ''
  dateFrom.value = ''
  dateTo.value = ''
  currentPage.value = 0
  router.get('/hr/short-leave-requests', {
    page: 1,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyShortLeaveDescription = computed(() =>
  hasShortLeaveFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل الطلبات.'
    : 'لم يُسجَّل أي طلب إجازة قصيرة بعد. يمكنك تقديم أول طلب ومتابعة حالته من هذه القائمة.',
)

const selected = ref<number[]>([])
const approvableIds = computed<number[]>(() => props.canApprove
  ? requestsList.value.filter((r: any) => ['pending_hr_review', 'pending_admin_review'].includes(r.status)).map((r: any) => r.id)
  : [])
</script>

<template>
  <div class="inertia-hr-page">
    <Head title="طلبات الإجازات القصيرة" />

    <div class="enterprise-dashboard" dir="rtl">
      <!-- Flash messages -->
      <VAlert v-if="$page.props.flash?.success" type="success" variant="tonal" closable class="mb-4">
        {{ $page.props.flash.success }}
      </VAlert>
      <VAlert v-if="$page.props.flash?.error" type="error" variant="tonal" closable class="mb-4">
        {{ $page.props.flash.error }}
      </VAlert>

      <AppPageHeader
        title="طلبات الإجازات القصيرة"
        icon="tabler-clock-hour-4"
      >
        <template #actions>
          <VBtn
            color="primary"
            prepend-icon="tabler-plus"
            size="large"
            class="elevation-8 page-header-btn"
            @click="router.visit('/hr/short-leave-requests/create')"
          >
            إضافة جديد
          </VBtn>
        </template>
      </AppPageHeader>

      <VCard class="glass-morph table-card overflow-hidden" elevation="4">
        <div class="table-toolbar px-4 px-sm-6 py-4">
          <!-- Mobile filter toggle row -->
          <div class="mobile-filter-toggle d-flex align-center justify-space-between gap-2 mb-3">
            <div class="d-flex align-center gap-2">
              <VIcon icon="tabler-filter" color="primary" size="18" />
              <span class="text-body-2 font-weight-medium">البحث والتصفية</span>
              <VChip v-if="search || selectedStatus || selectedEmployee || dateFrom || dateTo" size="x-small" color="primary" variant="tonal">
                مفعّل
              </VChip>
            </div>
            <VBtn
              variant="tonal"
              color="primary"
              size="small"
              :prepend-icon="showMobileFilters ? 'tabler-filter-off' : 'tabler-filter'"
              class="mobile-filter-toggle-btn"
              @click="showMobileFilters = !showMobileFilters"
            >
              {{ showMobileFilters ? 'إخفاء' : 'بحث وتصفية' }}
            </VBtn>
          </div>

          <VExpandTransition>
            <div v-show="showMobileFilters" class="mobile-filter-body">
              <div class="d-flex align-end gap-3 gap-sm-4 flex-wrap flex-grow-1 short-leave-toolbar__filters">
                <VTextField
                  v-model="search"
                  placeholder="بحث بالسبب أو اسم الموظف"
                  density="comfortable"
                  hide-details
                  clearable
                  variant="outlined"
                  class="search-field flex-grow-1"
                  prepend-inner-icon="tabler-search"
                  bg-color="rgba(var(--v-theme-surface), 0.6)"
                />
                <AppSelect
                  v-model="selectedStatus"
                  :items="statusOptions"
                  density="comfortable"
                  hide-details
                  variant="outlined"
                  label="الحالة"
                  class="filter-select short-leave-filter-status"
                />
                <AppSelect
                  v-if="canViewAll"
                  v-model="selectedEmployee"
                  :items="employeeOptions"
                  density="comfortable"
                  hide-details
                  variant="outlined"
                  label="الموظف"
                  class="filter-select short-leave-filter-employee"
                />
                <AppDateTimePicker
                  v-model="dateFrom"
                  label="من تاريخ"
                  clearable
                  class="short-leave-date-filter"
                />
                <AppDateTimePicker
                  v-model="dateTo"
                  label="إلى تاريخ"
                  clearable
                  class="short-leave-date-filter"
                />
              </div>
              <div class="d-flex align-center gap-2 short-leave-toolbar__actions mt-2">
                <VBtn
                  v-if="search || selectedStatus || selectedEmployee || dateFrom || dateTo"
                  variant="tonal"
                  color="secondary"
                  prepend-icon="tabler-filter-off"
                  min-height="44"
                  @click="clearFilters"
                >
                  تصفير الفلاتر
                </VBtn>
              </div>
            </div>
          </VExpandTransition>

          <!-- Desktop filter row (always visible on desktop) -->
          <div class="desktop-filter-row d-flex align-end gap-3 gap-sm-4 flex-wrap flex-grow-1 short-leave-toolbar__filters">
            <VTextField
              v-model="search"
              placeholder="بحث بالسبب أو اسم الموظف"
              density="comfortable"
              hide-details
              clearable
              variant="outlined"
              class="search-field flex-grow-1"
              prepend-inner-icon="tabler-search"
              bg-color="rgba(var(--v-theme-surface), 0.6)"
            />
            <AppSelect
              v-model="selectedStatus"
              :items="statusOptions"
              density="comfortable"
              hide-details
              variant="outlined"
              label="الحالة"
              class="filter-select short-leave-filter-status"
            />
            <AppSelect
              v-if="canViewAll"
              v-model="selectedEmployee"
              :items="employeeOptions"
              density="comfortable"
              hide-details
              variant="outlined"
              label="الموظف"
              class="filter-select short-leave-filter-employee"
            />
            <AppDateTimePicker
              v-model="dateFrom"
              label="من تاريخ"
              clearable
              class="short-leave-date-filter"
            />
            <AppDateTimePicker
              v-model="dateTo"
              label="إلى تاريخ"
              clearable
              class="short-leave-date-filter"
            />
            <div class="d-flex align-center gap-2 short-leave-toolbar__actions">
              <VBtn
                v-if="search || selectedStatus || selectedEmployee || dateFrom || dateTo"
                variant="tonal"
                color="secondary"
                prepend-icon="tabler-filter-off"
                min-height="44"
                @click="clearFilters"
              >
                تصفير الفلاتر
              </VBtn>
            </div>
          </div>
        </div>

        <BulkApproveBar v-model="selected" reason-required :ids="approvableIds" url="/hr/short-leave-requests/bulk-approve" />
        <div
          v-if="showMobileCards"
          class="px-4 px-sm-6 pb-6"
        >
          <template v-if="requestsList.length">
            <VCard
              v-for="item in requestsList"
              :key="item.id"
              class="short-leave-mobile-card mb-3"
              variant="outlined"
              elevation="0"
            >
              <VCardText class="pa-4">
                <div class="d-flex justify-space-between align-start gap-2 mb-2">
                  <div class="min-width-0">
                    <div class="text-body-1 font-weight-bold text-high-emphasis text-truncate">
                      {{ item.user?.name || '-' }}
                      <div v-if="item.user?.employee_code" class="text-caption text-disabled">
                        {{ item.user?.employee_code }}
                      </div>
                      <div v-if="item.user?.email" class="text-caption text-medium-emphasis text-truncate">{{ item.user.email }}</div>
                      <div v-if="item.user?.phone" class="text-caption text-medium-emphasis"><bdi dir="ltr">{{ item.user.phone }}</bdi></div>
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      {{ item.date || '-' }}
                    </div>
                  </div>
                  <VChip
                    :color="getStatusColor(item.status)"
                    size="small"
                    variant="tonal"
                    class="font-weight-medium flex-shrink-0"
                  >
                    {{ getStatusLabel(item.status) }}
                  </VChip>
                </div>
                <div class="d-flex flex-wrap align-center gap-2 mb-2">
                  <VChip size="small" variant="tonal" color="primary">
                    من {{ item.start_time || '-' }}
                  </VChip>
                  <VChip size="small" variant="tonal" color="primary">
                    إلى {{ item.end_time || '-' }}
                  </VChip>
                  <VChip size="small" variant="tonal" color="secondary">
                    {{ formatDuration(item.duration_minutes) }}
                  </VChip>
                </div>
                <p class="text-body-2 text-medium-emphasis short-leave-reason-clamp mb-0">
                  {{ item.reason || 'لا يوجد سبب مذكور' }}
                </p>
                <div class="short-leave-card-actions d-flex flex-wrap gap-2 pt-3 mt-3">
                  <VCheckbox v-if="approvableIds.includes(item.id)" v-model="selected" :value="item.id" class="flex-grow-0" density="compact" hide-details aria-label="تحديد للموافقة" />
                  <VBtn size="small" variant="tonal" color="info" prepend-icon="tabler-eye" @click="router.visit(`/hr/short-leave-requests/${item.id}`)">
                    عرض
                  </VBtn>
                  <VBtn
                    v-if="canDeleteRequest(item)"
                    size="small"
                    variant="tonal"
                    color="warning"
                    prepend-icon="tabler-edit"
                    @click="router.visit(`/hr/short-leave-requests/${item.id}/edit`)"
                  >
                    تعديل
                  </VBtn>
                  <VBtn
                    v-if="canDeleteRequest(item)"
                    size="small"
                    variant="tonal"
                    color="error"
                    prepend-icon="tabler-trash"
                    @click="deleteRequest(item)"
                  >
                    حذف
                  </VBtn>
                </div>
              </VCardText>
            </VCard>
            <div
              v-if="shortLeaveTotalPages > 1"
              class="d-flex justify-center pt-2"
            >
              <CrmPagination
                :model-value="currentPage + 1"
                :length="shortLeaveTotalPages"
                @update:model-value="goToShortLeavePage"
              />
            </div>
          </template>
          <DsEmptyState
            v-else
            compact
            title="لا توجد طلبات إجازة قصيرة"
            :description="emptyShortLeaveDescription"
            icon="tabler-calendar-off"
          >
            <VBtn
              v-if="hasShortLeaveFilters"
              variant="tonal"
              color="secondary"
              @click="resetShortLeaveFilters"
            >
              مسح المرشحات
            </VBtn>
            <VBtn
              v-else
              color="primary"
              prepend-icon="tabler-plus"
              @click="router.visit('/hr/short-leave-requests/create')"
            >
              إضافة جديد
            </VBtn>
          </DsEmptyState>
        </div>

        <VDataTableServer
          v-else
          v-model:items-per-page="itemsPerPage"
          :page="currentPage + 1" @update:page="(v: number) => currentPage = v - 1"
          :headers="headers"
          :items="requestsList"
          :items-length="totalRequests"
          item-value="id"
          class="data-table-enhanced short-leave-data-table"
          hover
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

          <!-- Start Time -->
          <template #item.start_time="{ item }">
            <span class="text-body-2">{{ item.start_time || '-' }}</span>
          </template>

          <!-- End Time -->
          <template #item.end_time="{ item }">
            <span class="text-body-2">{{ item.end_time || '-' }}</span>
          </template>

          <!-- Duration -->
          <template #item.duration="{ item }">
            <span class="text-body-2">{{ formatDuration(item.duration_minutes) }}</span>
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
              <VTooltip text="عرض" location="top">
                <template #activator="{ props: tProps }">
                  <VBtn
                    v-bind="tProps"
                    icon
                    size="small"
                    variant="text"
                    color="primary"
                    @click="router.visit(`/hr/short-leave-requests/${item.id}`)"
                  >
                    <VIcon size="22" icon="tabler-eye" />
                  </VBtn>
                </template>
              </VTooltip>
              <VTooltip v-if="canDeleteRequest(item)" text="تعديل" location="top">
                <template #activator="{ props: tProps }">
                  <VBtn
                    v-bind="tProps"
                    icon
                    size="small"
                    variant="text"
                    color="info"
                    @click="router.visit(`/hr/short-leave-requests/${item.id}/edit`)"
                  >
                    <VIcon size="22" icon="tabler-edit" />
                  </VBtn>
                </template>
              </VTooltip>
              <VTooltip v-if="canDeleteRequest(item)" text="حذف" location="top">
                <template #activator="{ props: tProps }">
                  <VBtn
                    v-bind="tProps"
                    icon
                    size="small"
                    variant="text"
                    color="error"
                    @click="deleteRequest(item)"
                  >
                    <VIcon size="22" icon="tabler-trash" />
                  </VBtn>
                </template>
              </VTooltip>
            </div>
          </template>

          <template #no-data>
            <DsEmptyState
              compact
              title="لا توجد طلبات إجازة قصيرة"
              :description="emptyShortLeaveDescription"
              icon="tabler-calendar-off"
            >
              <VBtn
                v-if="hasShortLeaveFilters"
                variant="tonal"
                color="secondary"
                @click="resetShortLeaveFilters"
              >
                مسح المرشحات
              </VBtn>
              <VBtn
                v-else
                color="primary"
                prepend-icon="tabler-plus"
                @click="router.visit('/hr/short-leave-requests/create')"
              >
                إضافة جديد
              </VBtn>
            </DsEmptyState>
          </template>
        </VDataTableServer>
      </VCard>
    </div>
  </div>
</template>

<style scoped lang="scss">
.enterprise-dashboard {
  padding: 24px;
  background: transparent;
  min-height: 100vh;
}

.glass-morph {
  background: rgba(var(--v-theme-surface), 0.8) !important;
  backdrop-filter: blur(12px) !important;
  border: 1px solid rgba(255, 255, 255, 0.08) !important;
  border-radius: 20px !important;
}

.table-toolbar {
  background: rgba(var(--v-theme-on-surface), 0.02);
  display: flex;
  flex-direction: column;
  gap: 14px;
  border-bottom: 1px solid rgba(255, 255, 255, 0.05);
}

/* Mobile filter toggle: only on mobile */
.mobile-filter-toggle {
  display: flex;
  @media (min-width: 920px) {
    display: none !important;
  }
}

.mobile-filter-toggle-btn {
  min-height: 44px;
}

.mobile-filter-body {
  @media (min-width: 920px) {
    display: none !important;
  }
}

/* Desktop filter row: always on desktop, hidden on mobile */
.desktop-filter-row {
  display: none !important;
  @media (min-width: 920px) {
    display: flex !important;
  }
}

.data-table-enhanced {
  background: transparent !important;

  :deep(thead) {
    background: rgba(var(--v-theme-on-surface), 0.03);

    th {
      font-weight: 700 !important;
      font-size: 0.75rem !important;
      color: rgba(var(--v-theme-on-surface), 0.6) !important;
      height: 52px !important;
    }
  }

  :deep(tbody tr:hover) {
    background: rgba(var(--v-theme-primary), 0.04) !important;
  }
}

.short-leave-mobile-card {
  border-radius: 12px;
  border-color: rgba(var(--v-theme-on-surface), 0.1) !important;
  transition: box-shadow 0.2s ease;
  &:hover { box-shadow: 0 4px 16px rgba(0, 0, 0, 0.08) !important; }
}
.short-leave-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
.short-leave-reason-clamp {
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

@media (min-width: 640px) {
  .short-leave-filter-status { min-width: min(150px, 100%); }
  .short-leave-filter-employee { min-width: min(220px, 100%); }
  .short-leave-date-filter { min-width: min(180px, 100%); }
}

@media (max-width: 639px) {
  .short-leave-filter-status,
  .short-leave-filter-employee,
  .short-leave-date-filter {
    min-width: 0 !important;
    flex: 1 1 100%;
  }
  .short-leave-toolbar__actions {
    width: 100%;
    justify-content: flex-end;
  }
}

@media (max-width: 960px) {
  .enterprise-dashboard {
    padding: 16px;
  }
}
</style>
