<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { useDebounceFn } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { useCrudCan } from '@/composables/useCrudCan'
import { useShowMobileCardsForNav } from '@/composables/useShowMobileCardsForNav'
import { useDialog } from '@/composables/useDialog'
import { type ListExportFormat, goListExport } from '@/utils/listExport'

const props = defineProps<{
  designations: any
  stats: {
    total: number
    active: number
    by_level: Record<string, number>
  }
  filters: {
    search?: string
    level?: string
    is_active?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()
const { t } = useI18n()
const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'hr.designations.create',
    edit: 'hr.designations.edit',
    delete: 'hr.designations.delete',
  },
  () => (props as { can?: { create?: boolean; edit?: boolean; delete?: boolean } }).can,
)
const { showConfirmDelete } = useDialog()

const showMobileCards = useShowMobileCardsForNav()

const LEVEL_ORDER = ['junior', 'mid', 'senior', 'lead', 'manager', 'director', 'executive'] as const

const headers = [
  { title: t('hr.designations.title'), key: 'name', align: 'start' as const },
  { title: t('hr.designations.jobGrade'), key: 'level', align: 'center' as const },
  { title: t('filters.department'), key: 'parent', align: 'start' as const },
  { title: t('hr.employees.title'), key: 'employees_count', align: 'center' as const },
  { title: t('filters.status'), key: 'is_active', align: 'center' as const },
  { title: t('Actions'), key: 'actions', sortable: false, align: 'end' as const },
]

const search = ref(props.filters?.search || '')
const selectedLevel = ref(props.filters?.level || '')
const selectedActive = ref(props.filters?.is_active ?? '')
const itemsPerPage = ref(props.designations?.per_page || 15)
const page = ref(props.designations?.current_page || 1)

watch(() => props.designations?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage
})

const designationsList = computed(() => props.designations?.data ?? [])
const totalDesignations = computed(() => props.designations?.total ?? 0)

const levelOptions = [
  { title: t('filters.all'), value: '' },
  { title: 'مبتدئ (Junior)', value: 'junior' },
  { title: 'متوسط (Mid)', value: 'mid' },
  { title: 'كبير (Senior)', value: 'senior' },
  { title: 'قائد (Lead)', value: 'lead' },
  { title: 'مدير (Manager)', value: 'manager' },
  { title: 'مدير عام (Director)', value: 'director' },
  { title: 'تنفيذي (Executive)', value: 'executive' },
]

const activeOptions = [
  { title: t('filters.all'), value: '' },
  { title: t('hr.employees.status.active'), value: '1' },
  { title: t('hr.employees.status.inactive'), value: '0' },
]

function refresh() {
  router.get('/hr/designations', {
    search: search.value || undefined,
    level: selectedLevel.value || undefined,
    is_active: selectedActive.value || undefined,
    page: page.value,
    per_page: itemsPerPage.value,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

function updateOptions(options: any) {
  if (
    page.value === options.page
    && itemsPerPage.value === options.itemsPerPage
    && search.value === (props.filters?.search || '')
    && selectedLevel.value === (props.filters?.level || '')
    && selectedActive.value === (props.filters?.is_active ?? '')
  ) return

  page.value = options.page
  itemsPerPage.value = options.itemsPerPage
  refresh()
}

function getLevelLabel(level: string) {
  const labels: Record<string, string> = {
    junior: 'مبتدئ',
    mid: 'متوسط',
    senior: 'كبير',
    lead: 'قائد',
    manager: 'مدير',
    director: 'مدير عام',
    executive: 'تنفيذي',
  }
  return labels[level] || level
}

function getLevelColor(level: string) {
  const colors: Record<string, string> = {
    junior: 'secondary',
    mid: 'info',
    senior: 'primary',
    lead: 'success',
    manager: 'warning',
    director: 'error',
    executive: 'primary',
  }
  return colors[level] || 'secondary'
}

const applyFiltersDebounced = useDebounceFn(() => {
  page.value = 1
  refresh()
}, 400)

watch([search, selectedLevel, selectedActive], applyFiltersDebounced)

function exportDesignations(format: ListExportFormat) {
  goListExport('/hr/designations/export', format, {
    search: search.value || undefined,
    level: selectedLevel.value || undefined,
    is_active: selectedActive.value !== '' ? selectedActive.value : undefined,
  })
}

async function deleteDesignation(designationId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا المسمى الوظيفي؟')) {
    router.delete(`/hr/designations/${designationId}`, {
      preserveScroll: true,
      onSuccess: () => router.reload(),
    })
  }
}

function getRow(row: unknown) {
  return row as {
    id: number
    name: string
    name_ar?: string
    level: string
    parent?: { name: string; name_ar?: string }
    is_active?: boolean
    employees_count?: number
  }
}

function updatePerPage(val: number) {
  itemsPerPage.value = val
  page.value = 1
}

const desigTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalDesignations.value / per))
})

function goToDesigPage(p: number) {
  if (p < 1 || p === page.value)
    return
  page.value = p
  refresh()
}

const hasDesigFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedLevel.value || selectedActive.value),
)

function resetDesigFilters() {
  search.value = ''
  selectedLevel.value = ''
  selectedActive.value = ''
  page.value = 1
  refresh()
}

const emptyDesigDescription = computed(() =>
  hasDesigFilters.value
    ? 'لم نجد مسميات تطابق البحث أو المستوى أو الحالة. جرّب مسح المرشحات.'
    : 'لا توجد مسميات وظيفية بعد. أضف مسمى لربط الموظفين بالهيكل والدرجات.',
)
</script>

<template>
  <div class="inertia-hr-page">
    <Head title="المسميات الوظيفية" />

    <div class="enterprise-dashboard" dir="rtl">
      <AppPageHeader
        :title="t('hr.designations.title')"
        icon="tabler-briefcase"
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
              <VListItem @click="exportDesignations('pdf')">
                <template #prepend>
                  <VIcon icon="tabler-file-type-pdf" color="error" class="me-2" />
                </template>
                <VListItemTitle>{{ t('Export') }} PDF</VListItemTitle>
              </VListItem>
              <VListItem @click="exportDesignations('excel')">
                <template #prepend>
                  <VIcon icon="tabler-file-spreadsheet" color="success" class="me-2" />
                </template>
                <VListItemTitle>{{ t('Export') }} Excel</VListItemTitle>
              </VListItem>
              <VListItem @click="exportDesignations('csv')">
                <template #prepend>
                  <VIcon icon="tabler-file-type-csv" color="primary" class="me-2" />
                </template>
                <VListItemTitle>{{ t('Export') }} CSV</VListItemTitle>
              </VListItem>
              <VListItem @click="exportDesignations('print')">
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
            @click="router.visit('/hr/designations/create')"
          >
            {{ t('hr.designations.add') }}
          </VBtn>
        </template>
      </AppPageHeader>

      <!-- Stats Section -->
      <VRow class="mb-6 stats-grid">
        <VCol cols="12" sm="6" md="3">
          <VCard class="glass-morph stat-card-compact" elevation="2">
            <div class="d-flex align-center gap-4 pa-4">
              <VAvatar color="primary" variant="tonal" size="48">
                <VIcon icon="tabler-briefcase" size="24" />
              </VAvatar>
              <div>
                <div class="text-caption text-medium-emphasis">
                  إجمالي المسميات
                </div>
                <div class="text-h5 font-weight-bold">
                  {{ stats?.total ?? 0 }}
                </div>
              </div>
            </div>
          </VCard>
        </VCol>

        <VCol cols="12" sm="6" md="3">
          <VCard class="glass-morph stat-card-compact" elevation="2">
            <div class="d-flex align-center gap-4 pa-4">
              <VAvatar color="success" variant="tonal" size="48">
                <VIcon icon="tabler-circle-check" size="24" />
              </VAvatar>
              <div>
                <div class="text-caption text-medium-emphasis">
                  نشط حالياً
                </div>
                <div class="text-h5 font-weight-bold">
                  {{ stats?.active ?? 0 }}
                </div>
              </div>
            </div>
          </VCard>
        </VCol>

        <VCol cols="12" md="6">
          <VCard class="glass-morph stat-card-compact" elevation="2">
            <div class="pa-4">
              <div class="text-caption text-medium-emphasis mb-2">
                تدرج المستويات
              </div>
              <div class="d-flex flex-wrap gap-2">
                <VChip
                  v-for="lev in LEVEL_ORDER"
                  :key="lev"
                  :color="getLevelColor(lev)"
                  size="x-small"
                  variant="tonal"
                  class="px-2"
                >
                  {{ getLevelLabel(lev) }}: {{ stats?.by_level?.[lev] ?? 0 }}
                </VChip>
              </div>
            </div>
          </VCard>
        </VCol>
      </VRow>

      <!-- Main Content Card -->
      <VCard class="glass-morph table-card overflow-hidden" elevation="4">
        <div class="table-toolbar px-6 py-4">
          <div class="d-flex align-center gap-4 flex-grow-1">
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
              v-model="selectedLevel"
              :items="levelOptions"
              density="comfortable"
              hide-details
              variant="outlined"
              :label="t('hr.designations.jobGrade')"
              class="filter-select designation-filter-level"
            />

            <VSelect
              v-model="selectedActive"
              :items="activeOptions"
              density="comfortable"
              hide-details
              variant="outlined"
              :label="t('filters.status')"
              class="filter-select designation-filter-status"
            />
          </div>

          <div class="d-flex align-center gap-2 per-page-wrap ms-auto">
            <span class="text-subtitle-2">{{ t('filters.view') }}</span>
            <VSelect
              :model-value="itemsPerPage"
              :items="[5, 15, 25, 50, 100]"
              density="compact"
              hide-details
              variant="outlined"
              class="per-page-select designation-per-page"
              @update:model-value="updatePerPage"
            />
            <span class="text-subtitle-2">{{ t('filters.perPage') }}</span>
          </div>
        </div>

        <div
          v-if="showMobileCards"
          class="px-4 pb-4"
        >
          <template v-if="designationsList.length">
            <VCard
              v-for="item in designationsList"
              :key="getRow(item).id"
              variant="outlined"
              class="desig-mobile-card mb-3"
              elevation="0"
            >
              <VCardText class="pa-4">
                <div class="d-flex align-start gap-3 mb-2">
                  <VAvatar
                    size="44"
                    color="primary"
                    variant="tonal"
                    class="flex-shrink-0"
                  >
                    <VIcon icon="tabler-id-badge" size="22" />
                  </VAvatar>
                  <div class="min-w-0 flex-grow-1">
                    <Link
                      :href="`/hr/designations/${getRow(item).id}`"
                      class="text-body-1 font-weight-bold text-high-emphasis text-decoration-none"
                    >
                      {{ getRow(item).name_ar || getRow(item).name }}
                    </Link>
                    <p
                      v-if="getRow(item).name_ar && getRow(item).name !== getRow(item).name_ar"
                      class="text-caption text-medium-emphasis mb-0 mt-1"
                    >
                      {{ getRow(item).name }}
                    </p>
                  </div>
                </div>
                <div class="d-flex flex-wrap align-center gap-2 mb-2">
                  <VChip
                    :color="getLevelColor(getRow(item).level)"
                    size="small"
                    variant="tonal"
                  >
                    {{ getLevelLabel(getRow(item).level) }}
                  </VChip>
                  <VChip
                    :color="getRow(item).is_active !== false ? 'success' : 'error'"
                    size="small"
                    variant="tonal"
                  >
                    {{ getRow(item).is_active !== false ? t('hr.employees.status.active') : t('hr.employees.status.inactive') }}
                  </VChip>
                </div>
                <div class="text-body-2 text-medium-emphasis mb-1">
                  <span v-if="getRow(item).parent">{{ getRow(item).parent?.name_ar || getRow(item).parent?.name }}</span>
                  <span v-else>عنوان رئيسي</span>
                </div>
                <div class="text-caption text-medium-emphasis mb-3">
                  <VIcon icon="tabler-users" size="14" class="me-1" />
                  {{ getRow(item).employees_count ?? 0 }} موظف
                </div>
                <div class="d-flex flex-wrap gap-2 pt-3 finance-card-actions">
                  <VBtn
                    size="small"
                    variant="tonal"
                    color="info"
                    prepend-icon="tabler-eye"
                    @click="router.visit(`/hr/designations/${getRow(item).id}`)"
                  >
                    عرض
                  </VBtn>
                  <VBtn
                    v-if="canEdit"
                    size="small"
                    variant="tonal"
                    color="warning"
                    prepend-icon="tabler-edit"
                    @click="router.visit(`/hr/designations/${getRow(item).id}/edit`)"
                  >
                    تعديل
                  </VBtn>
                  <VBtn
                    v-if="canDelete"
                    size="small"
                    variant="tonal"
                    color="error"
                    prepend-icon="tabler-trash"
                    @click="deleteDesignation(getRow(item).id)"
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
            title="لا توجد مسميات وظيفية"
            :description="emptyDesigDescription"
            icon="tabler-briefcase-off"
          >
            <VBtn
              v-if="hasDesigFilters"
              variant="tonal"
              color="secondary"
              @click="resetDesigFilters"
            >
              إعادة تعيين الفلاتر
            </VBtn>
            <VBtn
              v-else-if="canCreate"
              color="primary"
              prepend-icon="tabler-plus"
              @click="router.visit('/hr/designations/create')"
            >
              إضافة مسمى
            </VBtn>
          </DsEmptyState>
          <div
            v-if="designationsList.length && desigTotalPages > 1"
            class="d-flex justify-center pt-2"
          >
            <CrmPagination
              :model-value="page"
              :length="desigTotalPages"
              @update:model-value="goToDesigPage"
            />
          </div>
        </div>

        <VDataTableServer
          v-else
          v-model:items-per-page="itemsPerPage"
          v-model:page="page"
          :headers="headers"
          :items="designationsList"
          :items-length="totalDesignations"
          item-value="id"
          class="data-table-enhanced"
          hover
          @update:options="updateOptions"
        >
          <!-- Name Slot -->
          <template #item.name="{ item }">
            <div class="d-flex align-center gap-3 py-3">
              <VAvatar size="40" color="primary" variant="tonal" class="flex-shrink-0 elevation-2">
                <VIcon icon="tabler-id-badge" size="22" />
              </VAvatar>
              <div class="d-flex flex-column">
                <Link :href="`/hr/designations/${getRow(item).id}`" class="text-body-1 font-weight-bold text-high-emphasis text-decoration-none hover-link">
                  {{ getRow(item).name_ar || getRow(item).name }}
                </Link>
                <span v-if="getRow(item).name_ar && getRow(item).name !== getRow(item).name_ar" class="text-caption text-medium-emphasis opacity-70">
                  {{ getRow(item).name }}
                </span>
              </div>
            </div>
          </template>

          <!-- Level Slot -->
          <template #item.level="{ item }">
            <VChip
              :color="getLevelColor(getRow(item).level)"
              size="small"
              variant="tonal"
              class="px-4 font-weight-bold"
            >
              {{ getLevelLabel(getRow(item).level) }}
            </VChip>
          </template>

          <!-- Parent Slot -->
          <template #item.parent="{ item }">
            <div v-if="getRow(item).parent" class="d-flex align-center gap-2">
              <VIcon icon="tabler-corner-down-left" size="14" class="opacity-50" />
              <span class="text-body-2">{{ getRow(item).parent?.name_ar || getRow(item).parent?.name }}</span>
            </div>
            <span v-else class="text-caption text-medium-emphasis">عنوان رئيسي</span>
          </template>

          <!-- Employees Count -->
          <template #item.employees_count="{ item }">
            <div class="d-flex align-center gap-2 justify-center">
              <VIcon icon="tabler-users" size="16" class="opacity-50" />
              <span class="text-body-2 font-weight-bold">{{ getRow(item).employees_count ?? 0 }}</span>
            </div>
          </template>

          <!-- Is Active -->
          <template #item.is_active="{ item }">
            <VChip
              :color="getRow(item).is_active !== false ? 'success' : 'error'"
              size="small"
              variant="tonal"
              class="px-4 font-weight-medium"
            >
              <template #prepend>
                <VIcon icon="tabler-circle-filled" size="8" class="me-1" />
              </template>
              {{ getRow(item).is_active !== false ? t('hr.employees.status.active') : t('hr.employees.status.inactive') }}
            </VChip>
          </template>

          <!-- Actions Slot -->
          <template #item.actions="{ item }">
            <div class="d-flex gap-2 justify-end">
              <VTooltip text="عرض" location="top">
                <template #activator="{ props: tooltipProps }">
                  <VBtn v-bind="tooltipProps" icon size="small" variant="tonal" color="info" @click="router.visit(`/hr/designations/${getRow(item).id}`)">
                    <VIcon size="18" icon="tabler-eye" />
                  </VBtn>
                </template>
              </VTooltip>

              <VTooltip v-if="canEdit" text="تعديل" location="top">
                <template #activator="{ props: tooltipProps }">
                  <VBtn v-bind="tooltipProps" icon size="small" variant="tonal" color="warning" @click="router.visit(`/hr/designations/${getRow(item).id}/edit`)">
                    <VIcon size="18" icon="tabler-edit" />
                  </VBtn>
                </template>
              </VTooltip>

              <VTooltip v-if="canDelete" text="حذف" location="top">
                <template #activator="{ props: tooltipProps }">
                  <VBtn v-bind="tooltipProps" icon size="small" variant="tonal" color="error" @click="deleteDesignation(getRow(item).id)">
                    <VIcon size="18" icon="tabler-trash" />
                  </VBtn>
                </template>
              </VTooltip>
            </div>
          </template>

          <template #no-data>
            <DsEmptyState
              compact
              title="لا توجد مسميات وظيفية"
              :description="emptyDesigDescription"
              icon="tabler-briefcase-off"
            >
              <VBtn
                v-if="hasDesigFilters"
                variant="tonal"
                color="secondary"
                @click="resetDesigFilters"
              >
                إعادة تعيين الفلاتر
              </VBtn>
              <VBtn
                v-else-if="canCreate"
                color="primary"
                size="large"
                prepend-icon="tabler-plus"
                @click="router.visit('/hr/designations/create')"
              >
                إضافة مسمى وظيفي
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

  .stat-card-compact {
    transition: all 0.3s ease;
    &:hover {
      transform: translateY(-4px);
      box-shadow: 0 12px 24px rgba(0, 0, 0, 0.1) !important;
    }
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
        }
      }
    }
  }

  .max-w-500 {
    max-width: 500px;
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

@media (max-width: 960px) {
  .enterprise-dashboard {
    padding: 16px;

    .table-toolbar {
      flex-direction: column;
      align-items: stretch;
    }

    .per-page-wrap {
      justify-content: center;
    }
  }
}

@media (min-width: 640px) {
  .designation-filter-level { min-width: min(160px, 100%); }
  .designation-filter-status { min-width: min(120px, 100%); }
  .designation-per-page { width: 85px; min-width: 72px; }
}
@media (max-width: 639px) {
  .designation-filter-level,
  .designation-filter-status { min-width: 0 !important; flex: 1 1 100%; }
  .designation-per-page { width: auto !important; min-width: 72px; }
}

.desig-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
