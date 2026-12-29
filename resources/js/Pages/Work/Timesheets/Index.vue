<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { useBreakpoints } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { formatDate } from '@/utils/date'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'
import { type ListExportFormat, goListExport } from '@/utils/listExport'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import DsTableCard from '@/components/DsTableCard.vue'

const props = defineProps<{
  timesheets: any
  stats: {
    total: number
    pending: number
    approved: number
    delayed: number
  }
  filters: { status?: string }
}>()
const { hasPermission } = usePermission()
const { showConfirmDelete } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

interface TimesheetRow {
  id: number
  date: string
  user?: { name: string }
  project?: { name: string }
  task?: { name: string }
  start_time: string
  end_time?: string | null
  hours: number
  progress_percentage?: number | null
  is_delayed?: boolean
  status: string
}

const headers = [
  { title: 'التاريخ', key: 'date' },
  { title: 'المسند إليه', key: 'user' },
  { title: 'المشروع', key: 'project' },
  { title: 'المهمة', key: 'task' },
  { title: 'وقت البدء', key: 'start_time' },
  { title: 'وقت الانتهاء', key: 'end_time' },
  { title: 'الساعات', key: 'hours' },
  { title: 'الانجاز', key: 'progress_percentage' },
  { title: 'التأخير', key: 'is_delayed' },
  { title: 'الحالة', key: 'status' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const selectedStatus = ref(props.filters?.status || '')
const itemsPerPage = ref(props.timesheets?.per_page || 15)
const page = ref(props.timesheets?.current_page || 1)

// Centralized refresh function
function refresh() {
  router.get('/work/timesheet', {
    status: selectedStatus.value || undefined,
    page: page.value,
    per_page: itemsPerPage.value,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

// Watcher for automatic status filtering
watch(selectedStatus, () => {
  page.value = 1 // Reset to page 1 on filter change
  refresh()
})

watch(() => props.timesheets?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage
})

watch(() => props.timesheets?.per_page, (newPerPage) => {
  if (newPerPage)
    itemsPerPage.value = newPerPage
})

const timesheetsList = computed(() => props.timesheets?.data ?? [])
const totalTimesheets = computed(() => props.timesheets?.total ?? 0)

const timesheetTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalTimesheets.value / per))
})

function goToTimesheetPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value)
    return
  page.value = oneBased
  refresh()
}

const hasTimesheetFilters = computed(() => !!selectedStatus.value)

function resetTimesheetFilters() {
  selectedStatus.value = ''
}

const emptyTimesheetsDescription = computed(() =>
  hasTimesheetFilters.value
    ? 'لم نجد سجلات وقت تطابق حالة الفلتر. جرّب اختيار «الكل».'
    : 'لا توجد سجلات وقت بعد. سجّل ساعات العمل لربطها بالمهام والمشاريع.',
)

function updateOptions(options: any) {
  // options.page is 1-indexed for Vuetify 3 if standard setup
  page.value = options.page
  itemsPerPage.value = options.itemsPerPage
  refresh()
}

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

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'مسودة', value: 'draft' },
  { title: 'قيد الانتظار', value: 'pending' },
  { title: 'موافق عليه', value: 'approved' },
  { title: 'مرفوض', value: 'rejected' },
]

const perPageItems = [
  { value: 5, title: '5' },
  { value: 15, title: '15' },
  { value: 25, title: '25' },
  { value: 50, title: '50' },
  { value: 100, title: '100' },
]

function updatePerPage(val: number) {
  itemsPerPage.value = val
  page.value = 1
  refresh()
}

function getRow(row: unknown): TimesheetRow {
  return row as TimesheetRow
}

async function deleteTimesheet(id: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا السجل؟'))
    router.delete(`/work/timesheet/${id}`, { preserveScroll: true, onSuccess: () => router.reload() })
}

function exportTimesheets(format: ListExportFormat) {
  goListExport('/work/timesheet/export', format, {
    status: selectedStatus.value || undefined,
  })
}

const navigateTo = (url: string) => router.visit(url)
const createTimesheet = () => router.visit('/work/timesheet/create')
const editTimesheet = (id: number) => router.visit(`/work/timesheet/${id}/edit`)
const viewTimesheet = (id: number) => router.visit(`/work/timesheet/${id}`)

const filterChips = computed(() => [
  selectedStatus.value && { label: `الحالة: ${statusOptions.find(i => i.value === selectedStatus.value)?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = '' } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head title="سجلات الأوقات" />

  <div class="index-page-layout" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader
        title="سجلات الأوقات"
        icon="tabler-clock"
      >
        <template #actions>
          <VMenu v-if="hasPermission('work.timesheets.export')">
            <template #activator="{ props: menuProps }">
              <VBtn
                v-bind="menuProps"
                variant="tonal"
                color="secondary"
                size="large"
                prepend-icon="tabler-download"
              >
                تصدير
              </VBtn>
            </template>
            <VList>
              <VListItem @click="exportTimesheets('pdf')">
                <VListItemTitle>تصدير PDF</VListItemTitle>
              </VListItem>
              <VListItem @click="exportTimesheets('excel')">
                <VListItemTitle>تصدير Excel</VListItemTitle>
              </VListItem>
              <VListItem @click="exportTimesheets('csv')">
                <VListItemTitle>تصدير CSV</VListItemTitle>
              </VListItem>
              <VListItem @click="exportTimesheets('print')">
                <VListItemTitle>طباعة</VListItemTitle>
              </VListItem>
            </VList>
          </VMenu>

          <VBtn
            color="primary"
            prepend-icon="tabler-plus"
            size="large"
            class="page-header-btn"
            @click="router.visit('/work/timesheet/create')"
          >
            إضافة سجل
          </VBtn>
        </template>
      </AppPageHeader>
    </div>

    <VRow class="stats-row">
      <VCol cols="6" sm="6" md="3">
        <VCard variant="flat" class="stat-card stat-card-primary fill-height" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex align-center gap-4">
              <div class="stat-icon-wrap stat-icon-primary">
                <VIcon icon="tabler-clock" size="28" />
              </div>
              <div class="flex-grow-1 min-w-0">
                <p class="text-body-2 text-medium-emphasis mb-1">
                  إجمالي السجلات
                </p>
                <p class="text-h4 font-weight-bold mb-0 stat-number">
                  {{ stats?.total ?? 0 }}
                </p>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="6" md="3">
        <VCard variant="flat" class="stat-card stat-card-warning fill-height" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex align-center gap-4">
              <div class="stat-icon-wrap stat-icon-warning">
                <VIcon icon="tabler-hourglass" size="28" />
              </div>
              <div class="flex-grow-1 min-w-0">
                <p class="text-body-2 text-medium-emphasis mb-1">
                  قيد الانتظار
                </p>
                <p class="text-h4 font-weight-bold mb-0 stat-number">
                  {{ stats?.pending ?? 0 }}
                </p>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="6" md="3">
        <VCard variant="flat" class="stat-card stat-card-success fill-height" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex align-center gap-4">
              <div class="stat-icon-wrap stat-icon-success">
                <VIcon icon="tabler-circle-check" size="28" />
              </div>
              <div class="flex-grow-1 min-w-0">
                <p class="text-body-2 text-medium-emphasis mb-1">
                  موافق عليه
                </p>
                <p class="text-h4 font-weight-bold mb-0 stat-number">
                  {{ stats?.approved ?? 0 }}
                </p>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="6" md="3">
        <VCard variant="flat" class="stat-card stat-card-error fill-height" elevation="0">
          <VCardText class="pa-5">
            <div class="d-flex align-center gap-4">
              <div class="stat-icon-wrap stat-icon-error">
                <VIcon icon="tabler-alert-triangle" size="28" />
              </div>
              <div class="flex-grow-1 min-w-0">
                <p class="text-body-2 text-medium-emphasis mb-1">
                  متأخر
                </p>
                <p class="text-h4 font-weight-bold mb-0 stat-number">
                  {{ stats?.delayed ?? 0 }}
                </p>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <DsTableCard
      title="سجلات الوقت"
      class="table-card"
      :chips="filterChips"
      @reset="resetTimesheetFilters"
      body-class="pa-0"
    >
      <template #tools>
        <div class="d-flex align-center gap-2 per-page-wrap">
          <span class="text-body-2 text-medium-emphasis">عرض</span>
          <VSelect
            :model-value="itemsPerPage"
            :items="perPageItems"
            density="comfortable"
            hide-details
            class="per-page-select"
            @update:model-value="updatePerPage"
          />
          <span class="text-body-2 text-medium-emphasis">في الصفحة</span>
        </div>
      </template>
      <template #filters>
        <VSelect
          v-model="selectedStatus"
          :items="statusOptions"
          density="comfortable"
          hide-details
          variant="outlined"
          placeholder="الحالة"
          class="filter-select status-select timesheets-filter-status"
          bg-color="rgba(var(--v-theme-surface), 0.6)"
        />
      </template>
      <div
        v-if="showMobileCards"
        class="pa-3"
      >
        <template v-if="timesheetsList.length">
          <VCard
            v-for="row in timesheetsList"
            :key="getRow(row).id"
            variant="outlined"
            class="timesheet-mobile-card mb-3"
            elevation="0"
          >
            <VCardText class="pa-4">
              <div class="d-flex justify-space-between align-start gap-2 mb-2">
                <span class="text-body-1 font-weight-bold">{{ formatDate(getRow(row).date) }}</span>
                <VChip
                  :color="getStatusColor(getRow(row).status)"
                  size="small"
                  variant="tonal"
                >
                  {{ getStatusLabel(getRow(row).status) }}
                </VChip>
              </div>
              <div class="text-body-2 mb-1">
                <span class="text-medium-emphasis">المسند:</span>
                {{ getRow(row).user?.name || '—' }}
              </div>
              <div class="text-body-2 text-medium-emphasis mb-1 text-truncate">
                {{ getRow(row).project?.name || '—' }}
                <template v-if="getRow(row).task?.name">
                  · {{ getRow(row).task?.name }}
                </template>
              </div>
              <div class="text-caption text-medium-emphasis mb-2">
                {{ getRow(row).start_time || '—' }}
                <template v-if="getRow(row).end_time">
                  — {{ getRow(row).end_time }}
                </template>
                · {{ getRow(row).hours }} س
              </div>
              <VChip
                v-if="getRow(row).is_delayed"
                color="error"
                size="x-small"
                variant="tonal"
                class="mb-2"
                prepend-icon="tabler-alert-triangle"
              >
                متأخر
              </VChip>
              <div
                v-if="getRow(row).progress_percentage != null"
                class="d-flex align-center gap-2 mb-2"
              >
                <VProgressLinear
                  :model-value="getRow(row).progress_percentage ?? 0"
                  color="primary"
                  height="6"
                  class="flex-grow-1 progress-bar-cell"
                />
                <span class="text-caption">{{ getRow(row).progress_percentage }}%</span>
              </div>
              <div class="d-flex flex-wrap gap-2 pt-3 finance-card-actions">
                <VBtn
                  color="primary"
                  size="small"
                  variant="tonal"
                  prepend-icon="tabler-eye"
                  @click="viewTimesheet(getRow(row).id)"
                >
                  عرض
                </VBtn>
                <VBtn
                  v-if="hasPermission('work.timesheets.edit')"
                  size="small"
                  variant="tonal"
                  color="info"
                  prepend-icon="tabler-edit"
                  @click="editTimesheet(getRow(row).id)"
                >
                  تعديل
                </VBtn>
                <VBtn
                  v-if="hasPermission('work.timesheets.delete')"
                  size="small"
                  variant="tonal"
                  color="error"
                  prepend-icon="tabler-trash"
                  @click="deleteTimesheet(getRow(row).id)"
                >
                  حذف
                </VBtn>
              </div>
            </VCardText>
          </VCard>
        </template>
        <DsEmptyState
          v-else
          compact
          title="لا توجد سجلات وقت"
          :description="emptyTimesheetsDescription"
          icon="tabler-clock-off"
        >
          <VBtn
            v-if="hasTimesheetFilters"
            variant="tonal"
            color="secondary"
            @click="resetTimesheetFilters"
          >
            إعادة تعيين الفلاتر
          </VBtn>
          <VBtn
            v-else-if="hasPermission('work.timesheets.create')"
            color="primary"
            prepend-icon="tabler-plus"
            @click="createTimesheet"
          >
            إضافة سجل
          </VBtn>
        </DsEmptyState>
        <div
          v-if="timesheetsList.length && timesheetTotalPages > 1"
          class="d-flex justify-center pt-2"
        >
          <CrmPagination
            :model-value="page"
            :length="timesheetTotalPages"
            @update:model-value="goToTimesheetPage"
          />
        </div>
      </div>

      <VDataTableServer
        v-else
        v-model:items-per-page="itemsPerPage"
        v-model:page="page"
        :headers="headers"
        :items="timesheetsList"
        :items-length="totalTimesheets"
        item-value="id"
        class="data-table-enhanced"
        density="comfortable"
        @update:options="updateOptions"
      >
        <template #item.date="{ item: row }">
          <span class="text-body-2">{{ formatDate(getRow(row).date) }}</span>
        </template>
        <template #item.user="{ item: row }">
          <span class="text-body-2 font-weight-medium">{{ getRow(row).user?.name || '-' }}</span>
        </template>
        <template #item.project="{ item: row }">
          <span class="text-body-2">{{ getRow(row).project?.name || '-' }}</span>
        </template>
        <template #item.task="{ item: row }">
          <span class="text-body-2">{{ getRow(row).task?.name || '-' }}</span>
        </template>
        <template #item.start_time="{ item: row }">
          <span class="text-body-2">{{ getRow(row).start_time || '—' }}</span>
        </template>
        <template #item.end_time="{ item: row }">
          <span class="text-body-2">{{ getRow(row).end_time || '-' }}</span>
        </template>
        <template #item.hours="{ item: row }">
          <span class="text-body-2 font-weight-medium">{{ getRow(row).hours }} س</span>
        </template>
        <template #item.progress_percentage="{ item: row }">
          <template v-if="getRow(row).progress_percentage != null">
            <div class="d-flex align-center gap-2">
              <VProgressLinear
                :model-value="getRow(row).progress_percentage ?? 0"
                color="primary"
                height="6"
                class="progress-bar-cell"
              />
              <span class="text-body-2">{{ getRow(row).progress_percentage }}%</span>
            </div>
          </template>
          <span v-else class="text-body-2 text-medium-emphasis">—</span>
        </template>
        <template #item.is_delayed="{ item: row }">
          <VChip
            v-if="getRow(row).is_delayed"
            color="error"
            size="small"
            variant="tonal"
            prepend-icon="tabler-alert-triangle"
          >
            متأخر
          </VChip>
          <span v-else class="text-body-2 text-medium-emphasis">—</span>
        </template>
        <template #item.status="{ item: row }">
          <VChip
            :color="getStatusColor(getRow(row).status)"
            size="small"
            variant="tonal"
            :prepend-icon="getRow(row).status === 'approved' ? 'tabler-circle-check' : (getRow(row).status === 'pending' ? 'tabler-hourglass' : (getRow(row).status === 'rejected' ? 'tabler-circle-x' : 'tabler-pencil-plus'))"
          >
            {{ getStatusLabel(getRow(row).status) }}
          </VChip>
        </template>
        <template #item.actions="{ item: row }">
          <div class="d-flex gap-2">
            <VBtn
              class="rounded-lg"
              color="primary"
              icon
              size="small"
              variant="tonal"
              @click="router.visit(`/work/timesheet/${getRow(row).id}`)"
            >
              <VIcon size="20" icon="tabler-eye" />
            </VBtn>
            <VBtn
              class="rounded-lg"
              color="info"
              v-if="hasPermission('work.timesheets.edit')"
              icon
              size="small"
              variant="tonal"
              @click="router.visit(`/work/timesheet/${getRow(row).id}/edit`)"
            >
              <VIcon size="20" icon="tabler-edit" />
            </VBtn>
            <VBtn
              class="rounded-lg"
              v-if="hasPermission('work.timesheets.delete')"
              icon
              size="small"
              color="error"
              variant="tonal"
              @click="deleteTimesheet(getRow(row).id)"
            >
              <VIcon size="20" icon="tabler-trash" />
            </VBtn>
          </div>
        </template>

        <template #no-data>
          <DsEmptyState
            compact
            title="لا توجد سجلات وقت"
            :description="emptyTimesheetsDescription"
            icon="tabler-clock-off"
          >
            <VBtn
              v-if="hasTimesheetFilters"
              variant="tonal"
              color="secondary"
              @click="resetTimesheetFilters"
            >
              إعادة تعيين الفلاتر
            </VBtn>
            <VBtn
              v-else-if="hasPermission('work.timesheets.create')"
              color="primary"
              prepend-icon="tabler-plus"
              @click="createTimesheet"
            >
              إضافة سجل
            </VBtn>
          </DsEmptyState>
        </template>
      </VDataTableServer>
    </DsTableCard>
  </div>
</template>

<style scoped lang="scss">
.index-page-layout {
  padding: 1.5rem;
  background: radial-gradient(circle at top right, rgba(var(--v-theme-primary), 0.05) 0%, transparent 40%),
              radial-gradient(circle at bottom left, rgba(var(--v-theme-secondary), 0.05) 0%, transparent 40%);
  min-height: 100vh;
}

.page-header-wrapper {
  margin-bottom: 2rem;
}

.page-header-btn {
  box-shadow: 0 4px 12px rgba(var(--v-theme-primary), 0.25);
  text-transform: none;
  font-weight: 600;
}

.stats-row {
  margin-bottom: 2rem;
}

.stat-card {
  border-radius: 1.25rem !important;
  border: 1px solid rgba(255, 255, 255, 0.5) !important;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  background: rgba(var(--v-theme-surface), 0.6) !important;
  backdrop-filter: blur(8px);

  &:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 24px rgba(0, 0, 0, 0.08) !important;
  }

  .stat-icon-wrap {
    width: 48px;
    min-width: 40px;
    height: 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 0.85rem;
    transition: transform 0.3s ease;
  }

  &:hover .stat-icon-wrap {
    transform: scale(1.1) rotate(5deg);
  }

  .stat-icon-primary { background: rgba(var(--v-theme-primary), 0.1); color: rgb(var(--v-theme-primary)); }
  .stat-icon-success { background: rgba(var(--v-theme-success), 0.1); color: rgb(var(--v-theme-success)); }
  .stat-icon-info { background: rgba(var(--v-theme-info), 0.1); color: rgb(var(--v-theme-info)); }
  .stat-icon-warning { background: rgba(var(--v-theme-warning), 0.1); color: rgb(var(--v-theme-warning)); }
  .stat-icon-error { background: rgba(var(--v-theme-error), 0.1); color: rgb(var(--v-theme-error)); }

  .stat-number {
    letter-spacing: -0.5px;
    background: linear-gradient(135deg, rgba(var(--v-theme-on-surface), 1) 0%, rgba(var(--v-theme-on-surface), 0.7) 100%);
    background-clip: text;
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }
}

.table-card {
  background: rgba(var(--v-theme-surface), 0.8) !important;
  backdrop-filter: blur(12px);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  border-radius: 1.5rem !important;
  overflow: hidden;
  box-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.04) !important;
}

.table-toolbar {
  padding: 1.5rem;
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 1.5rem;
  background: rgba(var(--v-theme-surface), 0.3);
}

.filter-select, .per-page-select {
  :deep(.v-field) {
    border-radius: 0.85rem !important;
  }
}

.filter-select {
  :deep(.v-field__input) {
    padding-top: 0 !important;
    padding-bottom: 0 !important;
    min-height: 44px !important;
    display: flex !important;
    align-items: center !important;
    font-size: 0.9rem !important;
  }

  :deep(.v-select__selection) {
    margin-top: 0 !important;
    margin-bottom: 0 !important;
    line-height: 1.2 !important;
    padding-top: 2px;
  }

  :deep(.v-label.v-field-label) {
    font-size: 0.85rem !important;
    top: 50% !important;
    transform: translateY(-50%) !important;

    &.v-field-label--floating {
      top: 0 !important;
      transform: translateY(-50%) scale(0.85) !important;
      background: rgb(var(--v-theme-surface));
      padding: 0 4px;
    }
  }
}

.data-table-enhanced {
  background: transparent !important;

  :deep(thead) {
    background: rgba(var(--v-theme-on-surface), 0.02);

    th {
      font-weight: 600 !important;
      color: rgba(var(--v-theme-on-surface), 0.6) !important;
      text-transform: uppercase;
      font-size: 0.75rem !important;
      letter-spacing: 0.5px;
      height: 48px !important;
    }
  }

  :deep(tbody tr) {
    transition: background-color 0.2s ease;

    &:hover {
      background-color: rgba(var(--v-theme-primary), 0.02) !important;
    }
  }
}

.empty-state-inner {
  padding: 4rem 2rem;
  text-align: center;

  .empty-state-icon {
    color: rgba(var(--v-theme-on-surface), 0.1);
    animation: floating 3s ease-in-out infinite;
  }
}

@keyframes floating {
  0% { transform: translateY(0px); }
  50% { transform: translateY(-10px); }
  100% { transform: translateY(0px); }
}

@media (min-width: 640px) {
  .timesheets-filter-status {
    min-width: min(160px, 100%);
  }
  .per-page-select {
    width: 72px;
    min-width: 64px;
  }
}
@media (max-width: 639px) {
  .filter-select.timesheets-filter-status {
    min-width: 0 !important;
    flex: 1 1 100%;
  }
  .per-page-select {
    width: auto !important;
    min-width: 64px;
  }
}
.progress-bar-cell {
  min-width: min(50px, 12vw);
}

[dir="rtl"] {
  .ms-4 { margin-left: 0 !important; margin-right: 1rem !important; }
}

.timesheet-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
