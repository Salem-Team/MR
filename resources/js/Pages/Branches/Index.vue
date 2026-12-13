<script setup lang="ts">
import { useDebounceFn } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import { type ListExportFormat, goListExport } from '@/utils/listExport'

const props = defineProps<{
  branches: any
  filters: {
    search?: string
    is_active?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()
const { t } = useI18n()
const { showConfirmDelete } = useDialog()

interface BranchRow {
  id: number
  name: string
  code: string
  address: string | null
  phone: string | null
  email: string | null
  manager?: { name: string } | null
  manager_name: string | null
  users_count?: number
  clients_count?: number
  is_active: boolean
}

const { canCreate, canEdit, canDelete } = useCrudCan(
  { create: 'branches.create', edit: 'branches.edit', delete: 'branches.delete' },
  () => props.can,
)

const headers = [
  { title: 'الكود', key: 'code', sortable: true },
  { title: 'اسم الفرع', key: 'name', sortable: true },
  { title: 'المدير', key: 'manager', sortable: false },
  { title: 'الموظفون', key: 'users_count', sortable: false },
  { title: 'العملاء', key: 'clients_count', sortable: false },
  { title: 'العنوان', key: 'address', sortable: false },
  { title: 'الهاتف', key: 'phone', sortable: false },
  { title: 'البريد الإلكتروني', key: 'email', sortable: false },
  { title: 'الحالة', key: 'is_active', sortable: true },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.is_active || '')
const itemsPerPage = ref(props.branches?.per_page || 15)
const page = ref(props.branches?.current_page || 1)

watch(() => props.branches?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage
})

watch(() => props.branches?.per_page, (newPerPage) => {
  if (newPerPage)
    itemsPerPage.value = newPerPage
})

const branchesList = computed(() => props.branches?.data ?? [])
const totalBranches = computed(() => props.branches?.total ?? 0)

function updateOptions(options: any) {
  // Only trigger if state really changed to prevent loops
  if (
    page.value === options.page
    && itemsPerPage.value === options.itemsPerPage
    && search.value === (props.filters?.search || '')
    && selectedStatus.value === (props.filters?.is_active || '')
  ) return

  page.value = options.page
  itemsPerPage.value = options.itemsPerPage

  refresh()
}

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'نشط', value: '1' },
  { title: 'غير نشط', value: '0' },
]

function refresh() {
  page.value = 1
  router.get('/branches', {
    search: search.value || undefined,
    is_active: selectedStatus.value || undefined,
    page: 1,
    per_page: itemsPerPage.value,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

const applyFiltersDebounced = useDebounceFn(() => {
  page.value = 1
  refresh()
}, 400)
watch([search, selectedStatus], applyFiltersDebounced)

const perPageItems = [
  { value: 5, title: '5' },
  { value: 15, title: '15' },
  { value: 25, title: '25' },
  { value: 50, title: '50' },
  { value: 100, title: '100' },
]

/** قوائم منسدلة: عرض متناسق مع الحقل على الشاشات الواسعة + حد أقصى للعرض */
const toolbarSelectMenuProps = {
  location: 'bottom' as const,
  offset: 8,
  scrollStrategy: 'close' as const,
  maxHeight: 320,
  contentClass: 'branches-toolbar-select-overlay',
}

function updatePerPage(val: number) {
  itemsPerPage.value = val
  page.value = 1
  // refresh() will be triggered by @update:options on the table
}

async function deleteBranch(branch: any) {
  if (await showConfirmDelete(`هل أنت متأكد من حذف الفرع "${branch.name}"؟ لا يمكن التراجع عن هذا الإجراء.`))
    router.delete(`/branches/${branch.id}`, { preserveScroll: true })
}

function exportBranches(format: ListExportFormat) {
  goListExport('/branches/export', format, {
    search: search.value || undefined,
    is_active: selectedStatus.value || undefined,
  })
}

const navigateTo = (url: string) => router.visit(url)
const createBranch = () => navigateTo('/branches/create')
const editBranch = (id: number) => navigateTo(`/branches/${id}/edit`)
const viewBranch = (id: number) => navigateTo(`/branches/${id}`)

function getBranch(item: unknown): BranchRow {
  return item as BranchRow
}

const hasBranchesFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value),
)

function resetBranchesFilters() {
  search.value = ''
  selectedStatus.value = ''
  page.value = 1
  router.get('/branches', {
    page: 1,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true, replace: true })
}

const emptyBranchesDescription = computed(() =>
  hasBranchesFilters.value
    ? 'لم نجد فروعاً تطابق البحث أو حالة التصفية. جرّب مسح المرشحات.'
    : 'لا توجد فروع مسجّلة بعد. أضف أول فرع لربط الموظفين والعهد والعمليات بالمواقع.',
)
</script>

<template>
  <Head :title="t('Branches')" />

  <div class="index-page-layout" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        title="إدارة الفروع"
        icon="tabler-building"
      >
        <template #actions>
          <VMenu
            location="bottom end"
            :close-on-content-click="true"
            scroll-strategy="close"
          >
            <template #activator="{ props: menuProps }">
              <VBtn
                v-bind="menuProps"
                variant="tonal"
                color="white"
                size="large"
                prepend-icon="tabler-download"
                class="header-btn branches-export-btn"
              >
                تصدير
              </VBtn>
            </template>
            <VList density="comfortable" class="export-list branches-export-list">
              <VListItem @click="exportBranches('pdf')">
                <template #prepend>
                  <VIcon icon="tabler-file-type-pdf" color="error" class="me-2" />
                </template>
                <VListItemTitle>تصدير PDF</VListItemTitle>
              </VListItem>
              <VListItem @click="exportBranches('excel')">
                <template #prepend>
                  <VIcon icon="tabler-file-spreadsheet" color="success" class="me-2" />
                </template>
                <VListItemTitle>تصدير Excel</VListItemTitle>
              </VListItem>
              <VListItem @click="exportBranches('csv')">
                <template #prepend>
                  <VIcon icon="tabler-file-type-csv" color="primary" class="me-2" />
                </template>
                <VListItemTitle>تصدير CSV</VListItemTitle>
              </VListItem>
              <VListItem @click="exportBranches('print')">
                <template #prepend>
                  <VIcon icon="tabler-printer" color="secondary" class="me-2" />
                </template>
                <VListItemTitle>طباعة</VListItemTitle>
              </VListItem>
            </VList>
          </VMenu>

          <VBtn
            v-if="canCreate"
            color="white"
            prepend-icon="tabler-plus"
            size="large"
            class="header-btn primary-btn-light"
            @click="createBranch"
          >
            إضافة فرع جديد
          </VBtn>
        </template>
      </AppPageHeader>
    </div>

    <!-- Stats Overview -->
    <VRow class="mb-6 px-1">
      <VCol cols="12" sm="6" md="3">
        <VCard class="glass-card stat-card" variant="flat">
          <VCardText class="pa-6">
            <div class="d-flex align-center gap-4">
              <div class="stat-icon-wrap bg-primary-alpha">
                <VIcon icon="tabler-building" color="primary" />
              </div>
              <div>
                <div class="text-h4 font-weight-bold">
                  {{ totalBranches }}
                </div>
                <div class="text-body-2 text-medium-emphasis">
                  إجمالي الفروع
                </div>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Table Section -->
    <VCard class="glass-card table-card overflow-hidden" variant="flat">
      <!-- Toolbar -->
      <div class="table-toolbar pa-4 pa-md-6 border-b">
        <div class="branches-toolbar-grid">
          <div class="branches-toolbar-search">
            <VTextField
              v-model="search"
              placeholder="البحث في الفروع (الاسم، الكود، العنوان)..."
              density="comfortable"
              hide-details
              clearable
              class="search-field branches-search-field"
              prepend-inner-icon="tabler-search"
            />
          </div>
          <div class="branches-toolbar-status">
            <VSelect
              v-model="selectedStatus"
              :items="statusOptions"
              item-title="title"
              item-value="value"
              density="comfortable"
              hide-details
              variant="outlined"
              label="الحالة"
              :menu-props="toolbarSelectMenuProps"
              class="filter-select branches-filter-status"
            />
          </div>
          <div class="branches-toolbar-pagesize d-flex align-center gap-2 flex-wrap">
            <span class="text-body-2 text-medium-emphasis text-no-wrap">عدد الصفوف</span>
            <VSelect
              v-model="itemsPerPage"
              :items="perPageItems"
              item-title="title"
              item-value="value"
              density="compact"
              hide-details
              variant="outlined"
              :menu-props="toolbarSelectMenuProps"
              class="branches-per-page-select"
              @update:model-value="updatePerPage"
            />
          </div>
        </div>
      </div>

      <VDataTableServer v-mobile-cards
        v-model:page="page"
        v-model:items-per-page="itemsPerPage"
        :headers="headers"
        :items="branchesList"
        :items-length="totalBranches"
        item-value="id"
        class="custom-data-table"
        hover
        @update:options="updateOptions"
      >
        <!-- Custom Code Slot -->
        <template #item.code="{ item }">
          <div class="font-weight-bold text-primary">
            {{ getBranch(item).code }}
          </div>
        </template>

        <!-- Name Slot: شارة الفرع الملونة الموحّدة على مستوى النظام -->
        <template #item.name="{ item }">
          <div class="d-flex align-center gap-3">
            <VAvatar color="primary" variant="tonal" size="32">
              <VIcon icon="tabler-building" size="18" />
            </VAvatar>
            <BranchChip :branch-id="getBranch(item).id" :name="getBranch(item).name" />
          </div>
        </template>

        <!-- Manager Slot -->
        <template #item.manager="{ item }">
          <div class="d-flex align-center gap-2">
            <VIcon icon="tabler-user-circle" size="18" color="medium-emphasis" />
            <span v-if="getBranch(item).manager">{{ getBranch(item).manager?.name }}</span>
            <span v-else class="text-medium-emphasis">{{ getBranch(item).manager_name || '-' }}</span>
          </div>
        </template>

        <template #item.users_count="{ item }">
          <VChip size="small" color="primary" variant="tonal">
            {{ getBranch(item).users_count ?? 0 }}
          </VChip>
        </template>

        <template #item.clients_count="{ item }">
          <VChip size="small" color="info" variant="tonal">
            {{ getBranch(item).clients_count ?? 0 }}
          </VChip>
        </template>

        <!-- Status Slot -->
        <template #item.is_active="{ item }">
          <VChip
            :color="getBranch(item).is_active ? 'success' : 'error'"
            size="small"
            variant="tonal"
            :prepend-icon="getBranch(item).is_active ? 'tabler-circle-check' : 'tabler-circle-x'"
            class="px-4"
          >
            {{ getBranch(item).is_active ? 'نشط' : 'غير نشط' }}
          </VChip>
        </template>

        <!-- Actions Slot -->
        <template #item.actions="{ item }">
          <div class="d-flex gap-2">
            <VTooltip text="عرض" location="top">
              <template #activator="{ props: tooltipProps }">
                <VBtn v-bind="tooltipProps" icon size="small" variant="tonal" color="info" @click="viewBranch(getBranch(item).id)">
                  <VIcon size="18" icon="tabler-eye" />
                </VBtn>
              </template>
            </VTooltip>

            <VTooltip v-if="canEdit" text="تعديل" location="top">
              <template #activator="{ props: tooltipProps }">
                <VBtn v-bind="tooltipProps" icon size="small" variant="tonal" color="warning" @click="editBranch(getBranch(item).id)">
                  <VIcon size="18" icon="tabler-edit" />
                </VBtn>
              </template>
            </VTooltip>

            <VTooltip v-if="canDelete" text="حذف" location="top">
              <template #activator="{ props: tooltipProps }">
                <VBtn v-bind="tooltipProps" icon size="small" variant="tonal" color="error" @click="deleteBranch(getBranch(item))">
                  <VIcon size="18" icon="tabler-trash" />
                </VBtn>
              </template>
            </VTooltip>
          </div>
        </template>

        <template #no-data>
          <DsEmptyState
            compact
            title="لا توجد فروع"
            :description="emptyBranchesDescription"
            icon="tabler-building-off"
          >
            <VBtn
              v-if="hasBranchesFilters"
              variant="tonal"
              color="secondary"
              @click="resetBranchesFilters"
            >
              مسح الفلاتر
            </VBtn>
            <VBtn
              v-else-if="canCreate"
              color="primary"
              prepend-icon="tabler-plus"
              @click="createBranch"
            >
              إضافة فرع
            </VBtn>
          </DsEmptyState>
        </template>
      </VDataTableServer>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
.stat-icon-wrap {
  width: 48px;
  min-width: 40px;
  height: 48px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.bg-primary-alpha {
  background: rgba(var(--v-theme-primary), 0.1);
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

.per-page-wrap {
  span {
    font-weight: 500;
    color: rgba(var(--v-theme-on-surface), 0.7) !important;
  }
}

.branches-toolbar-grid {
  display: grid;
  gap: 12px 16px;
  align-items: center;
  grid-template-columns: 1fr;
}

.branches-toolbar-search {
  min-width: 0;
}

.branches-search-field {
  width: 100%;
}

.branches-toolbar-pagesize {
  min-width: 0;
}

.branches-filter-status,
.branches-per-page-select {
  width: 100%;
}

.branches-per-page-select {
  max-width: 104px;
}

@media (min-width: 600px) {
  .branches-toolbar-grid {
    grid-template-columns: 1fr minmax(160px, 220px);
  }

  .branches-toolbar-pagesize {
    grid-column: 1 / -1;
    justify-content: flex-end;
  }
}

@media (min-width: 960px) {
  .branches-toolbar-grid {
    grid-template-columns: minmax(200px, 1fr) minmax(168px, 220px) auto;
  }

  .branches-toolbar-pagesize {
    grid-column: auto;
    justify-self: end;
  }
}

@media (min-width: 1280px) {
  .branches-toolbar-grid {
    grid-template-columns: minmax(260px, 520px) minmax(176px, 220px) auto;
  }
}

@media (max-width: 599px) {
  .branches-per-page-select {
    max-width: none;
    flex: 1 1 auto;
    min-width: 80px;
  }
}

.custom-data-table {
  background: transparent !important;

  :deep(th) {
    background: rgba(var(--v-theme-on-surface), 0.02) !important;
    text-transform: none !important;
    font-weight: 700 !important;
    color: rgba(var(--v-theme-on-surface), 0.8) !important;
    border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.05) !important;
    padding: 1rem !important;
  }

  :deep(td) {
    padding: 1rem !important;
    border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.03) !important;
  }

  :deep(tr:hover) {
    background: rgba(var(--v-theme-primary), 0.02) !important;
  }
}

.empty-icon-box {
  width: min(80px, 20vw);
  height: min(80px, 20vw);
  min-width: 56px;
  min-height: 56px;
  margin: 0 auto;
  background: rgba(var(--v-theme-on-surface), 0.03);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
}

/* لون الهوية مُفتَّح في الوضع الداكن، والزر أبيض */
:global(html.dark-brand-fix .v-theme--dark .primary-btn-light) { color: rgb(var(--v-theme-on-primary)) !important; }
.primary-btn-light {
  color: rgb(var(--v-theme-primary)) !important;
}

.branches-export-list {
  min-width: min(220px, calc(100vw - 1.5rem));
  max-width: min(280px, calc(100vw - 1.25rem));
}

.branches-export-btn {
  flex-shrink: 0;
}
</style>
