<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useDebounceFn } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { useCrudCan } from '@/composables/useCrudCan'
import { useShowMobileCardsForNav } from '@/composables/useShowMobileCardsForNav'
import { useDialog } from '@/composables/useDialog'
import { type ListExportFormat, goListExport } from '@/utils/listExport'

const props = defineProps<{
  departments: any
  filters: {
    search?: string
    is_active?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()
const { t } = useI18n()
const { showConfirmDelete } = useDialog()

interface DepartmentRow {
  id: number
  name: string
  code: string
  is_active: boolean
  description?: string
  color?: string
  icon?: string
}

const { canCreate, canEdit, canDelete } = useCrudCan(
  { create: 'hr.departments.create', edit: 'hr.departments.edit', delete: 'hr.departments.delete' },
  () => props.can,
)

const showMobileCards = useShowMobileCardsForNav()

const headers = [
  { title: t('hr.departments.title'), key: 'name', align: 'start' as const },
  { title: t('Code'), key: 'code', align: 'start' as const },
  { title: t('filters.status'), key: 'is_active', align: 'center' as const },
  { title: t('Actions'), key: 'actions', sortable: false, align: 'end' as const },
]

const search = ref(props.filters?.search || '')
const selectedActive = ref(props.filters?.is_active || '')
const itemsPerPage = ref(props.departments?.per_page || 15)
const page = ref(props.departments?.current_page || 1)

watch(() => props.departments?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage
})

const departmentsList = computed(() => props.departments?.data ?? [])
const totalDepartments = computed(() => props.departments?.total ?? 0)

const deptTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalDepartments.value / per))
})

function goToDeptPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value)
    return
  page.value = oneBased
  refresh()
}

function getRow(item: unknown): DepartmentRow {
  return item as DepartmentRow
}

function updateOptions(options: any) {
  if (
    page.value === options.page
    && itemsPerPage.value === options.itemsPerPage
    && search.value === (props.filters?.search || '')
    && selectedActive.value === (props.filters?.is_active || '')
  ) return

  page.value = options.page
  itemsPerPage.value = options.itemsPerPage
  refresh()
}

function refresh() {
  router.get('/hr/departments', {
    search: search.value || undefined,
    is_active: selectedActive.value || undefined,
    page: page.value,
    per_page: itemsPerPage.value,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

const activeOptions = [
  { title: t('filters.all'), value: '' },
  { title: t('hr.employees.status.active'), value: '1' },
  { title: t('hr.employees.status.inactive'), value: '0' },
]

const applyFiltersDebounced = useDebounceFn(() => {
  page.value = 1
  refresh()
}, 400)

watch([search, selectedActive], applyFiltersDebounced)

function exportDepartments(format: ListExportFormat) {
  goListExport('/hr/departments/export', format, {
    search: search.value || undefined,
    is_active: selectedActive.value !== '' ? selectedActive.value : undefined,
  })
}

async function deleteDepartment(departmentId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا القسم؟')) {
    router.delete(`/hr/departments/${departmentId}`, {
      preserveScroll: true,
      onSuccess: () => router.reload(),
    })
  }
}

function updatePerPage(val: number) {
  itemsPerPage.value = val
  page.value = 1
}

const hasDeptFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedActive.value),
)

function resetDeptFilters() {
  search.value = ''
  selectedActive.value = ''
  page.value = 1
  refresh()
}

const emptyDeptDescription = computed(() =>
  hasDeptFilters.value
    ? 'لم نجد أقساماً تطابق البحث أو حالة التفعيل. جرّب مسح المرشحات.'
    : 'لا توجد أقسام بعد. أنشئ أول قسماً لربط الموظفين والمسميات بالهيكل التنظيمي.',
)
</script>

<template>
  <div class="inertia-hr-page">
    <Head title="الأقسام" />

    <div class="enterprise-dashboard" dir="rtl">
      <AppPageHeader
        :title="t('hr.departments.title')"
        icon="tabler-hierarchy-2"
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
              <VListItem @click="exportDepartments('pdf')">
                <template #prepend>
                  <VIcon icon="tabler-file-type-pdf" color="error" class="me-2" />
                </template>
                <VListItemTitle>{{ t('Export') }} PDF</VListItemTitle>
              </VListItem>
              <VListItem @click="exportDepartments('excel')">
                <template #prepend>
                  <VIcon icon="tabler-file-spreadsheet" color="success" class="me-2" />
                </template>
                <VListItemTitle>{{ t('Export') }} Excel</VListItemTitle>
              </VListItem>
              <VListItem @click="exportDepartments('csv')">
                <template #prepend>
                  <VIcon icon="tabler-file-type-csv" color="primary" class="me-2" />
                </template>
                <VListItemTitle>{{ t('Export') }} CSV</VListItemTitle>
              </VListItem>
              <VListItem @click="exportDepartments('print')">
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
            @click="router.visit('/hr/departments/create')"
          >
            {{ t('hr.departments.add') }}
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
              v-model="selectedActive"
              :items="activeOptions"
              density="comfortable"
              hide-details
              variant="outlined"
              :label="t('hr.departments.status')"
              class="filter-select dept-filter-status"
            />
          </div>

          <div class="d-flex align-center gap-2 per-page-wrap ms-auto mt-4 mt-md-0">
            <span class="text-subtitle-2">{{ t('filters.view') }}</span>
            <VSelect
              :model-value="itemsPerPage"
              :items="[5, 15, 25, 50, 100]"
              density="compact"
              hide-details
              variant="outlined"
              class="per-page-select dept-per-page"
              @update:model-value="updatePerPage"
            />
            <span class="text-subtitle-2">{{ t('filters.perPage') }}</span>
          </div>
        </div>

        <div
          v-if="showMobileCards"
          class="px-4 pb-4"
        >
          <template v-if="departmentsList.length">
            <VCard
              v-for="row in departmentsList"
              :key="getRow(row).id"
              variant="outlined"
              class="dept-mobile-card mb-3"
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
                    <VIcon :icon="getRow(row).icon || 'tabler-building'" size="22" />
                  </VAvatar>
                  <div class="min-w-0 flex-grow-1">
                    <Link
                      :href="`/hr/departments/${getRow(row).id}`"
                      class="text-body-1 font-weight-bold text-high-emphasis text-decoration-none"
                    >
                      {{ getRow(row).name }}
                    </Link>
                    <p
                      v-if="getRow(row).description"
                      class="text-caption text-medium-emphasis text-truncate mb-0 mt-1"
                    >
                      {{ getRow(row).description }}
                    </p>
                  </div>
                </div>
                <div class="d-flex flex-wrap align-center gap-2 mb-3">
                  <VChip
                    variant="tonal"
                    size="small"
                    color="secondary"
                    class="font-weight-bold"
                  >
                    {{ getRow(row).code }}
                  </VChip>
                  <VChip
                    :color="getRow(row).is_active ? 'success' : 'error'"
                    size="small"
                    variant="tonal"
                  >
                    {{ getRow(row).is_active ? t('hr.employees.status.active') : t('hr.employees.status.inactive') }}
                  </VChip>
                </div>
                <div class="d-flex flex-wrap gap-2 pt-3 finance-card-actions">
                  <VBtn
                    size="small"
                    variant="tonal"
                    color="info"
                    prepend-icon="tabler-eye"
                    @click="router.visit(`/hr/departments/${getRow(row).id}`)"
                  >
                    عرض
                  </VBtn>
                  <VBtn
                    v-if="canEdit"
                    size="small"
                    variant="tonal"
                    color="warning"
                    prepend-icon="tabler-edit"
                    @click="router.visit(`/hr/departments/${getRow(row).id}/edit`)"
                  >
                    تعديل
                  </VBtn>
                  <VBtn
                    v-if="canDelete"
                    size="small"
                    variant="tonal"
                    color="error"
                    prepend-icon="tabler-trash"
                    @click="deleteDepartment(getRow(row).id)"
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
            title="لا يوجد أقسام"
            :description="emptyDeptDescription"
            icon="tabler-hierarchy-off"
          >
            <VBtn
              v-if="hasDeptFilters"
              variant="tonal"
              color="secondary"
              @click="resetDeptFilters"
            >
              إعادة تعيين الفلاتر
            </VBtn>
            <VBtn
              v-else-if="canCreate"
              color="primary"
              prepend-icon="tabler-plus"
              @click="router.visit('/hr/departments/create')"
            >
              إضافة قسم
            </VBtn>
          </DsEmptyState>
          <div
            v-if="departmentsList.length && deptTotalPages > 1"
            class="d-flex justify-center pt-2"
          >
            <CrmPagination
              :model-value="page"
              :length="deptTotalPages"
              @update:model-value="goToDeptPage"
            />
          </div>
        </div>

        <VDataTableServer
          v-else
          v-model:items-per-page="itemsPerPage"
          v-model:page="page"
          :headers="headers"
          :items="departmentsList"
          :items-length="totalDepartments"
          item-value="id"
          class="data-table-enhanced"
          hover
          @update:options="updateOptions"
        >
          <!-- Name Slot -->
          <template #item.name="{ item }">
            <div class="d-flex align-center gap-3 py-3">
              <VAvatar size="40" :color="getRow(item).color || 'primary'" variant="tonal" class="flex-shrink-0 elevation-2">
                <VIcon :icon="getRow(item).icon || 'tabler-building'" size="22" />
              </VAvatar>
              <div class="d-flex flex-column">
                <Link :href="`/hr/departments/${getRow(item).id}`" class="text-body-1 font-weight-bold text-high-emphasis text-decoration-none hover-link">
                  {{ getRow(item).name }}
                </Link>
                <span v-if="getRow(item).description" class="text-caption text-medium-emphasis text-truncate max-w-200">
                  {{ getRow(item).description }}
                </span>
              </div>
            </div>
          </template>

          <!-- Code Slot -->
          <template #item.code="{ item }">
            <VChip variant="tonal" size="small" color="secondary" class="font-weight-bold px-3">
              {{ getRow(item).code }}
            </VChip>
          </template>

          <!-- Is Active Slot -->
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
              {{ getRow(item).is_active ? t('hr.employees.status.active') : t('hr.employees.status.inactive') }}
            </VChip>
          </template>

          <!-- Actions Slot -->
          <template #item.actions="{ item }">
            <div class="d-flex gap-2 justify-end">
              <VTooltip text="عرض التفاصيل" location="top">
                <template #activator="{ props: tooltipProps }">
                  <VBtn v-bind="tooltipProps" icon size="small" variant="tonal" color="info" @click="router.visit(`/hr/departments/${getRow(item).id}`)">
                    <VIcon size="18" icon="tabler-eye" />
                  </VBtn>
                </template>
              </VTooltip>

              <VTooltip v-if="canEdit" text="تعديل" location="top">
                <template #activator="{ props: tooltipProps }">
                  <VBtn v-bind="tooltipProps" icon size="small" variant="tonal" color="warning" @click="router.visit(`/hr/departments/${getRow(item).id}/edit`)">
                    <VIcon size="18" icon="tabler-edit" />
                  </VBtn>
                </template>
              </VTooltip>

              <VTooltip v-if="canDelete" text="حذف" location="top">
                <template #activator="{ props: tooltipProps }">
                  <VBtn v-bind="tooltipProps" icon size="small" variant="tonal" color="error" @click="deleteDepartment(getRow(item).id)">
                    <VIcon size="18" icon="tabler-trash" />
                  </VBtn>
                </template>
              </VTooltip>
            </div>
          </template>

          <template #no-data>
            <DsEmptyState
              compact
              title="لا يوجد أقسام"
              :description="emptyDeptDescription"
              icon="tabler-hierarchy-off"
            >
              <VBtn
                v-if="hasDeptFilters"
                variant="tonal"
                color="secondary"
                @click="resetDeptFilters"
              >
                إعادة تعيين الفلاتر
              </VBtn>
              <VBtn
                v-else-if="canCreate"
                color="primary"
                size="large"
                prepend-icon="tabler-plus"
                @click="router.visit('/hr/departments/create')"
              >
                إضافة قسم
              </VBtn>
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

  .max-w-500 {
    max-width: min(500px, 100%);
    width: 100%;
  }

  .max-w-200 {
    max-width: min(200px, 100%);
    width: 100%;
  }
}

.glass-btn-compact {
  backdrop-filter: blur(4px);
  border: 1px solid rgba(255, 255, 255, 0.1);
  background: rgba(255, 255, 255, 0.05);
}

.glass-list {
  background: rgba(var(--v-theme-surface), 0.9) !important;
  backdrop-filter: blur(10px) !important;
  border: 1px solid rgba(255, 255, 255, 0.1) !important;
}

@media (min-width: 640px) {
  .dept-filter-status { min-width: min(140px, 100%); }
  .dept-per-page { width: 85px; min-width: 72px; }
}
@media (max-width: 639px) {
  .dept-filter-status { min-width: 0 !important; flex: 1 1 100%; }
  .dept-per-page { width: auto !important; min-width: 72px; }
}

@media (max-width: 960px) {
  .enterprise-dashboard {
    padding: 16px;
  }
}

.dept-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
