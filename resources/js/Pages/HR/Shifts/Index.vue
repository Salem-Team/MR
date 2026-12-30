<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { useDebounceFn } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { usePermission } from '@/composables/usePermission'
import { useShowMobileCardsForNav } from '@/composables/useShowMobileCardsForNav'
import { useDialog } from '@/composables/useDialog'
import { type ListExportFormat, goListExport } from '@/utils/listExport'

const props = defineProps<{
  shifts: any
  filters: {
    search?: string
    shift_type?: string
    is_active?: string
  }
}>()
const { t } = useI18n()
const { hasPermission } = usePermission()
const canCreate = computed(() => hasPermission('hr.shifts.create') || hasPermission('hr.settings.manage'))
const canEdit = computed(() => hasPermission('hr.shifts.edit') || hasPermission('hr.settings.manage'))
const { showConfirmDelete } = useDialog()

const showMobileCards = useShowMobileCardsForNav()

interface ShiftRow {
  id: number
  name: string
  name_ar: string | null
  shift_type: string
  start_time: string
  end_time: string
  duration_minutes: number | null
  is_active: boolean
  active_employees_count: number
  color: string | null
}

const headers = [
  { title: t('hr.shifts.nameLabel'), key: 'name', align: 'start' as const },
  { title: t('hr.shifts.typeLabel'), key: 'shift_type', align: 'center' as const },
  { title: t('hr.shifts.startTime'), key: 'start_time', align: 'center' as const },
  { title: t('hr.shifts.endTime'), key: 'end_time', align: 'center' as const },
  { title: t('hr.employees.status.label'), key: 'is_active', align: 'center' as const },
  { title: t('Actions'), key: 'actions', sortable: false, align: 'end' as const },
]

const search = ref(props.filters?.search || '')
const selectedType = ref(props.filters?.shift_type || '')
const selectedStatus = ref(props.filters?.is_active || '')
const itemsPerPage = ref(props.shifts?.per_page || 15)
const page = ref(props.shifts?.current_page || 1)

watch(() => props.shifts?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage
})

const shiftsList = computed(() => props.shifts?.data ?? [])
const totalShifts = computed(() => props.shifts?.total ?? 0)

const shiftTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalShifts.value / per))
})

function goToShiftPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value)
    return
  page.value = oneBased
  refresh()
}

function getRow(item: unknown): ShiftRow {
  return item as ShiftRow
}

function updateOptions(options: any) {
  if (
    page.value === options.page
    && itemsPerPage.value === options.itemsPerPage
    && search.value === (props.filters?.search || '')
    && selectedType.value === (props.filters?.shift_type || '')
    && selectedStatus.value === (props.filters?.is_active || '')
  ) return

  page.value = options.page
  itemsPerPage.value = options.itemsPerPage
  refresh()
}

function refresh() {
  router.get('/hr/shifts', {
    search: search.value || undefined,
    shift_type: selectedType.value || undefined,
    is_active: selectedStatus.value || undefined,
    page: page.value,
    per_page: itemsPerPage.value,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

const shiftTypeOptions = [
  { title: t('filters.all'), value: '' },
  { title: t('hr.shifts.types.regular'), value: 'regular' },
  { title: t('hr.shifts.types.night'), value: 'night' },
  { title: t('hr.shifts.types.flexible'), value: 'flexible' },
  { title: t('hr.shifts.types.split'), value: 'split' },
]

const statusOptions = [
  { title: t('filters.all'), value: '' },
  { title: t('hr.shifts.status.active'), value: 'true' },
  { title: t('hr.shifts.status.inactive'), value: 'false' },
]

const applyFiltersDebounced = useDebounceFn(() => {
  page.value = 1
  refresh()
}, 400)

watch([search, selectedType, selectedStatus], applyFiltersDebounced)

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
}

function exportShifts(format: ListExportFormat) {
  goListExport('/hr/shifts/export', format, {
    search: search.value || undefined,
    shift_type: selectedType.value || undefined,
    is_active: selectedStatus.value || undefined,
  })
}

function getShiftTypeLabel(type: string) {
  const labels: Record<string, string> = {
    regular: t('hr.shifts.types.regular'),
    night: t('hr.shifts.types.night'),
    flexible: t('hr.shifts.types.flexible'),
    split: t('hr.shifts.types.split'),
  }
  return labels[type] || type
}

async function deleteShift(shiftId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذه الوردية؟')) {
    router.delete(`/hr/shifts/${shiftId}`, {
      preserveScroll: true,
      onSuccess: () => router.reload(),
    })
  }
}
</script>

<template>
  <div class="inertia-hr-page">
    <Head :title="t('hr.shifts.title')" />

    <div class="enterprise-dashboard" dir="rtl">
      <AppPageHeader
        :title="t('hr.shifts.title')"
        icon="tabler-clock-hour-4"
      >
        <template #actions>
          <VMenu>
            <template #activator="{ props: menuProps }">
              <VBtn
                v-bind="menuProps"
                variant="tonal"
                color="secondary"
                size="large"
                class="glass-btn-compact"
                prepend-icon="tabler-download"
              >
                {{ t('Export') }}
              </VBtn>
            </template>
            <VList class="glass-list">
              <VListItem @click="exportShifts('pdf')">
                <template #prepend>
                  <VIcon icon="tabler-file-type-pdf" color="error" class="me-2" />
                </template>
                <VListItemTitle>{{ t('Export') }} PDF</VListItemTitle>
              </VListItem>
              <VListItem @click="exportShifts('excel')">
                <template #prepend>
                  <VIcon icon="tabler-file-spreadsheet" color="success" class="me-2" />
                </template>
                <VListItemTitle>{{ t('Export') }} Excel</VListItemTitle>
              </VListItem>
              <VListItem @click="exportShifts('csv')">
                <template #prepend>
                  <VIcon icon="tabler-file-type-csv" color="primary" class="me-2" />
                </template>
                <VListItemTitle>{{ t('Export') }} CSV</VListItemTitle>
              </VListItem>
              <VListItem @click="exportShifts('print')">
                <template #prepend>
                  <VIcon icon="tabler-printer" color="secondary" class="me-2" />
                </template>
                <VListItemTitle>طباعة</VListItemTitle>
              </VListItem>
            </VList>
          </VMenu>

          <VBtn
            v-if="canCreate"
            color="primary"
            prepend-icon="tabler-plus"
            size="large"
            class="elevation-8 page-header-btn"
            @click="router.visit('/hr/shifts/create')"
          >
            {{ t('hr.shifts.add') }}
          </VBtn>
        </template>
      </AppPageHeader>

      <!-- Main Content Card -->
      <VCard class="glass-morph table-card overflow-hidden" elevation="4">
        <div class="table-toolbar px-6 py-4">
          <div class="d-flex align-center gap-4 flex-wrap flex-grow-1">
            <VTextField
              v-model="search"
              :placeholder="t('filters.search')"
              density="comfortable"
              hide-details
              clearable
              variant="outlined"
              class="search-field flex-grow-1"
              prepend-inner-icon="tabler-search"
              bg-color="rgba(var(--v-theme-surface), 0.6)"
            />

            <VSelect
              v-model="selectedType"
              :items="shiftTypeOptions"
              density="comfortable"
              hide-details
              variant="outlined"
              :label="t('hr.shifts.typeLabel')"
              class="filter-select shifts-filter-type"
            />

            <VSelect
              v-model="selectedStatus"
              :items="statusOptions"
              density="comfortable"
              hide-details
              variant="outlined"
              :label="t('filters.status')"
              class="filter-select shifts-filter-status"
            />
          </div>

          <div class="d-flex align-center gap-2 per-page-wrap ms-auto mt-4 mt-md-0">
            <span class="text-subtitle-2">{{ t('filters.view') }}</span>
            <VSelect
              :model-value="itemsPerPage"
              :items="perPageItems"
              density="compact"
              hide-details
              variant="outlined"
              class="per-page-select"
              @update:model-value="updatePerPage"
            />
            <span class="text-subtitle-2">{{ t('filters.perPage') }}</span>
          </div>
        </div>

        <div
          v-if="showMobileCards"
          class="px-4 pb-4"
        >
          <template v-if="shiftsList.length">
            <VCard
              v-for="row in shiftsList"
              :key="getRow(row).id"
              variant="outlined"
              class="shift-mobile-card mb-3"
              elevation="0"
            >
              <VCardText class="pa-4">
                <div class="d-flex align-start gap-3 mb-2">
                  <VAvatar
                    size="44"
                    :color="getRow(row).color || 'primary'"
                    variant="tonal"
                    class="flex-shrink-0"
                  >
                    <VIcon icon="tabler-clock" size="22" />
                  </VAvatar>
                  <div class="min-w-0 flex-grow-1">
                    <Link
                      :href="`/hr/shifts/${getRow(row).id}`"
                      class="text-body-1 font-weight-bold text-high-emphasis text-decoration-none"
                    >
                      {{ getRow(row).name_ar || getRow(row).name }}
                    </Link>
                    <p class="text-caption text-medium-emphasis mb-0">
                      {{ getShiftTypeLabel(getRow(row).shift_type) }}
                      · {{ getRow(row).active_employees_count }} موظف
                    </p>
                  </div>
                </div>
                <div class="text-body-2 text-medium-emphasis mb-2">
                  <VIcon icon="tabler-login-2" size="16" class="me-1 text-success" />
                  {{ getRow(row).start_time }}
                  <span class="mx-2">—</span>
                  <VIcon icon="tabler-logout-2" size="16" class="me-1 text-error" />
                  {{ getRow(row).end_time }}
                </div>
                <VChip
                  :color="getRow(row).is_active ? 'success' : 'error'"
                  size="small"
                  variant="tonal"
                  class="mb-3"
                >
                  {{ getRow(row).is_active ? t('hr.shifts.status.active') : t('hr.shifts.status.inactive') }}
                </VChip>
                <div class="d-flex flex-wrap gap-2 pt-3 finance-card-actions">
                  <VBtn
                    size="small"
                    variant="tonal"
                    color="info"
                    prepend-icon="tabler-eye"
                    @click="router.visit(`/hr/shifts/${getRow(row).id}`)"
                  >
                    {{ t('Preview') }}
                  </VBtn>
                  <VBtn
                    v-if="canEdit"
                    size="small"
                    variant="tonal"
                    color="warning"
                    prepend-icon="tabler-edit"
                    @click="router.visit(`/hr/shifts/${getRow(row).id}/edit`)"
                  >
                    {{ t('Edit') }}
                  </VBtn>
                  <VBtn
                    v-if="hasPermission('hr.shifts.delete')"
                    size="small"
                    variant="tonal"
                    color="error"
                    prepend-icon="tabler-trash"
                    @click="deleteShift(getRow(row).id)"
                  >
                    {{ t('Delete') }}
                  </VBtn>
                </div>
              </VCardText>
            </VCard>
          </template>
          <DsEmptyState
            v-else
            :title="(search || selectedType || selectedStatus) ? 'لم نجد ورديات تطابق البحث.' : 'لا توجد ورديات.'"
            icon="tabler-clock-off"
          >
            <VBtn
              v-if="canCreate && !search && !selectedType && !selectedStatus"
              color="primary"
              prepend-icon="tabler-plus"
              @click="router.visit('/hr/shifts/create')"
            >
              {{ t('hr.shifts.add') }}
            </VBtn>
          </DsEmptyState>
          <div
            v-if="shiftsList.length && shiftTotalPages > 1"
            class="d-flex justify-center pt-2"
          >
            <CrmPagination
              :model-value="page"
              :length="shiftTotalPages"
              @update:model-value="goToShiftPage"
            />
          </div>
        </div>

        <VDataTableServer
          v-else
          v-model:items-per-page="itemsPerPage"
          v-model:page="page"
          :headers="headers"
          :items="shiftsList"
          :items-length="totalShifts"
          item-value="id"
          class="data-table-enhanced"
          hover
          @update:options="updateOptions"
        >
          <!-- Name Slot -->
          <template #item.name="{ item }">
            <div class="d-flex align-center gap-3 py-3">
              <VAvatar size="38" :color="getRow(item).color || 'primary'" variant="tonal" class="flex-shrink-0 elevation-2">
                <VIcon icon="tabler-clock" size="20" />
              </VAvatar>
              <div class="d-flex flex-column">
                <Link :href="`/hr/shifts/${getRow(item).id}`" class="text-body-1 font-weight-bold text-high-emphasis text-decoration-none hover-link">
                  {{ getRow(item).name_ar || getRow(item).name }}
                </Link>
                <span class="text-caption text-medium-emphasis">#ID: {{ getRow(item).id }}</span>
              </div>
            </div>
          </template>

          <!-- Shift Type Slot -->
          <template #item.shift_type="{ item }">
            <VChip
              size="small"
              variant="tonal"
              class="font-weight-medium"
            >
              {{ getShiftTypeLabel(getRow(item).shift_type) }}
            </VChip>
          </template>

          <!-- Times -->
          <template #item.start_time="{ item }">
            <div class="d-flex align-center gap-1 justify-center">
              <VIcon icon="tabler-login-2" size="14" color="success" />
              <span class="text-body-2">{{ getRow(item).start_time }}</span>
            </div>
          </template>

          <template #item.end_time="{ item }">
            <div class="d-flex align-center gap-1 justify-center">
              <VIcon icon="tabler-logout-2" size="14" color="error" />
              <span class="text-body-2">{{ getRow(item).end_time }}</span>
            </div>
          </template>

          <!-- Status Slot -->
          <template #item.is_active="{ item }">
            <VChip
              :color="getRow(item).is_active ? 'success' : 'error'"
              size="small"
              variant="tonal"
              class="px-4 font-weight-medium"
            >
              <template #prepend>
                <VIcon icon="tabler-circle-filled" size="8" class="me-1" />
              </template>
              {{ getRow(item).is_active ? t('hr.shifts.status.active') : t('hr.shifts.status.inactive') }}
            </VChip>
          </template>

          <!-- Actions Slot -->
          <template #item.actions="{ item }">
            <div class="d-flex gap-2 justify-end">
              <VTooltip :text="t('Preview')" location="top">
                <template #activator="{ props: tooltipProps }">
                  <VBtn v-bind="tooltipProps" icon size="small" variant="tonal" color="info" @click="router.visit(`/hr/shifts/${getRow(item).id}`)">
                    <VIcon size="18" icon="tabler-eye" />
                  </VBtn>
                </template>
              </VTooltip>

              <VTooltip v-if="canEdit" :text="t('Edit')" location="top">
                <template #activator="{ props: tooltipProps }">
                  <VBtn v-bind="tooltipProps" icon size="small" variant="tonal" color="warning" @click="router.visit(`/hr/shifts/${getRow(item).id}/edit`)">
                    <VIcon size="18" icon="tabler-edit" />
                  </VBtn>
                </template>
              </VTooltip>

              <VTooltip v-if="hasPermission('hr.shifts.delete')" :text="t('Delete')" location="top">
                <template #activator="{ props: tooltipProps }">
                  <VBtn v-bind="tooltipProps" icon size="small" variant="tonal" color="error" @click="deleteShift(getRow(item).id)">
                    <VIcon size="18" icon="tabler-trash" />
                  </VBtn>
                </template>
              </VTooltip>
            </div>
          </template>

          <template #no-data>
            <DsEmptyState
              title="لا توجد ورديات حالياً"
              :description="(search || selectedType || selectedStatus) ? 'لم نجد أي ورديات تطابق معايير البحث.' : 'ابدأ بإضافة أول وردية من الزر أدناه.'"
              icon="tabler-clock-off"
            >
              <div class="d-flex gap-3 justify-center flex-wrap">
                <VBtn
                  v-if="canCreate && !search && !selectedType && !selectedStatus"
                  color="primary"
                  size="large"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/hr/shifts/create')"
                >
                  إضافة وردية
                </VBtn>
                <VBtn v-if="search || selectedType || selectedStatus" variant="outlined" color="primary" @click="search = ''; selectedType = ''; selectedStatus = ''">
                  إعادة تعيين الفلاتر
                </VBtn>
              </div>
            </DsEmptyState>
          </template>
        </VDataTableServer>
      </VCard>
    </div>
  </div>
</template>

<style lang="scss" scoped>
.enterprise-dashboard {
  padding: 24px;
  background: transparent;
  min-height: 100vh;

  .glass-morph {
    background: rgba(var(--v-theme-surface), 0.8) !important;
    backdrop-filter: blur(12px) !important;
    border: 1px solid rgba(255, 255, 255, 0.08) !important;
    border-radius: 20px !important;
  }

  .glass-list {
    background: rgba(var(--v-theme-surface), 0.9) !important;
    backdrop-filter: blur(10px) !important;
    border: 1px solid rgba(255, 255, 255, 0.1) !important;
  }

  .table-toolbar {
    background: rgba(var(--v-theme-on-surface), 0.02);
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 16px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.05);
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

  .search-field {
    :deep(.v-field__input) {
      min-height: 44px !important;
      font-size: 0.9rem !important;
    }
  }

  .hover-link {
    transition: color 0.2s ease;
    &:hover {
      color: rgb(var(--v-theme-primary)) !important;
    }
  }

  .data-table-enhanced {
    background: transparent !important;

    :deep(thead) {
      background: rgba(var(--v-theme-on-surface), 0.03);

      th {
        font-weight: 700 !important;
        text-transform: uppercase;
        font-size: 0.75rem !important;
        letter-spacing: 0.05em;
        color: rgba(var(--v-theme-on-surface), 0.6) !important;
        height: 52px !important;
      }
    }

    :deep(tbody) {
      tr {
        transition: all 0.2s ease;
        &:hover {
          background: rgba(var(--v-theme-primary), 0.04) !important;
          transform: scale(0.998);
        }
      }
    }
  }

}
@media (min-width: 640px) {
  .shifts-filter-type {
    min-width: min(160px, 100%);
  }
  .shifts-filter-status {
    min-width: min(140px, 100%);
  }
  .per-page-select {
    width: 85px;
    min-width: 72px;
  }
}
@media (max-width: 639px) {
  .filter-select {
    min-width: 0 !important;
    flex: 1 1 100%;
  }
  .per-page-select {
    min-width: 72px !important;
    width: auto !important;
  }
}

.glass-btn-compact {
  backdrop-filter: blur(4px);
  border: 1px solid rgba(255, 255, 255, 0.1);
  background: rgba(255, 255, 255, 0.05);
}

@media (max-width: 960px) {
  .enterprise-dashboard {
    padding: 16px;
  }
}

.shift-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
