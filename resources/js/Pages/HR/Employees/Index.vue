<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { useDebounceFn } from '@vueuse/core'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppCrudActions from '@/components/AppCrudActions.vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { useCrudCan } from '@/composables/useCrudCan'
import { useShowMobileCardsForNav } from '@/composables/useShowMobileCardsForNav'
import { useDialog } from '@/composables/useDialog'
import { type ListExportFormat, goListExport } from '@/utils/listExport'
import { SUPERADMIN_EMAIL_FALLBACK } from '@/utils/permissionShared'
import { hrEmployeeDestroyUrl } from '@/utils/route'

const props = defineProps<{
  employees: any
  departments: Array<{ id: number; name: string }>
  branches?: Array<{ id: number; name: string }>
  filters: {
    search?: string
    status?: string
    department_id?: string
    branch_id?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()
const { t } = useI18n()
const { showConfirmDelete, showAlert } = useDialog()

const showMobileCards = useShowMobileCardsForNav()
const EMPLOYEES_VIEW_MODE_STORAGE_KEY = 'hr.employees.viewMode'
const viewMode = ref<'table' | 'cards'>('table')
const showCards = computed(() => viewMode.value === 'cards')

onMounted(() => {
  try {
    const saved = window.localStorage.getItem(EMPLOYEES_VIEW_MODE_STORAGE_KEY)
    if (saved === 'table' || saved === 'cards') {
      viewMode.value = saved
      return
    }
  }
  catch {
    /* noop */
  }
  viewMode.value = showMobileCards.value ? 'cards' : 'table'
})

watch(viewMode, (mode) => {
  try {
    window.localStorage.setItem(EMPLOYEES_VIEW_MODE_STORAGE_KEY, mode)
  }
  catch {
    /* noop */
  }
})

interface EmployeeRow {
  id: number
  name: string
  email: string | null
  status: string
  branch?: { name: string } | null
  department?: { name: string } | null
  designation?: { name: string; name_ar?: string } | null
  avatar?: string
}

const { canCreate, canEdit, canDelete } = useCrudCan(
  { create: 'hr.employees.create', edit: 'hr.employees.edit', delete: 'hr.employees.delete' },
  () => props.can,
)

const headers = [
  { title: t('hr.employees.title'), key: 'name', align: 'start' as const, minWidth: '220px' },
  { title: 'الفرع', key: 'branch', align: 'start' as const, minWidth: '140px' },
  { title: t('hr.employees.departments'), key: 'department', align: 'start' as const, minWidth: '140px' },
  { title: t('hr.employees.designations'), key: 'designation', align: 'start' as const, minWidth: '140px' },
  { title: t('filters.status'), key: 'status', align: 'center' as const, width: '130px' },
  {
    title: t('Actions'),
    key: 'actions',
    sortable: false,
    align: 'end' as const,
    width: '144px',
    minWidth: '144px',
  },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedDepartment = ref(props.filters?.department_id || '')
const selectedBranch = ref(props.filters?.branch_id || '')
const itemsPerPage = ref(props.employees?.per_page || 15)
const page = ref(props.employees?.current_page || 1)

watch(
  () => props.employees,
  (emp) => {
    if (!emp || typeof emp !== 'object' || Array.isArray(emp))
      return
    if (typeof emp.current_page === 'number' && emp.current_page > 0)
      page.value = emp.current_page
    if (typeof emp.per_page === 'number' && emp.per_page > 0)
      itemsPerPage.value = emp.per_page
  },
  { deep: true },
)

const employeesList = computed(() => {
  const p = props.employees
  if (Array.isArray(p))
    return p
  return Array.isArray(p?.data) ? p.data : []
})
const totalEmployees = computed(() => props.employees?.total ?? 0)

const employeesTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalEmployees.value / per))
})

function goToEmployeesPage(p: number) {
  if (p < 1 || p === page.value)
    return
  page.value = p
  refresh()
}

function getRow(item: unknown): EmployeeRow {
  return item as EmployeeRow
}

function updateOptions(options: any) {
  if (
    page.value === options.page
    && itemsPerPage.value === options.itemsPerPage
    && search.value === (props.filters?.search || '')
    && selectedStatus.value === (props.filters?.status || '')
    && selectedDepartment.value === (props.filters?.department_id || '')
    && selectedBranch.value === (props.filters?.branch_id || '')
  ) return

  page.value = options.page
  itemsPerPage.value = options.itemsPerPage
  refresh()
}

function refresh() {
  router.get('/hr/employees', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    department_id: selectedDepartment.value || undefined,
    branch_id: selectedBranch.value || undefined,
    page: page.value,
    per_page: itemsPerPage.value,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

const statusOptions = [
  { title: t('filters.all'), value: '' },
  { title: t('hr.employees.status.active'), value: 'active' },
  { title: t('hr.employees.status.inactive'), value: 'inactive' },
  { title: t('hr.employees.status.on_leave'), value: 'on_leave' },
  { title: t('hr.employees.status.terminated'), value: 'terminated' },
]

const departmentOptions = computed(() => [
  { title: t('filters.all'), value: '' },
  ...(Array.isArray(props.departments) ? props.departments : [])
    .filter(d => d != null && Number.isFinite(Number((d as { id?: unknown }).id)))
    .map((d: { id: number; name: string }) => ({ title: d.name ?? '', value: String(d.id) })),
])
const branchOptions = computed(() => [
  { title: t('filters.all'), value: '' },
  ...(Array.isArray(props.branches) ? props.branches : [])
    .filter(b => b != null && Number.isFinite(Number((b as { id?: unknown }).id)))
    .map((b: { id: number; name: string }) => ({ title: b.name ?? '', value: String(b.id) })),
])

const applyFiltersDebounced = useDebounceFn(() => {
  page.value = 1
  refresh()
}, 400)

watch([search, selectedStatus, selectedDepartment, selectedBranch], applyFiltersDebounced)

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

function exportEmployees(format: ListExportFormat) {
  goListExport('/hr/employees/export', format, {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    department_id: selectedDepartment.value || undefined,
    branch_id: selectedBranch.value || undefined,
  })
}

const importDialog = ref(false)
const importForm = useForm<{ file: File | null }>({ file: null })

function importEmployees() {
  importForm.post('/hr/employees/import', {
    preserveScroll: true,
    onSuccess: () => {
      importDialog.value = false
      importForm.reset()
    },
  })
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    active: 'success',
    inactive: 'error',
    on_leave: 'warning',
    terminated: 'secondary',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    active: t('hr.employees.status.active'),
    inactive: t('hr.employees.status.inactive'),
    on_leave: t('hr.employees.status.on_leave'),
    terminated: t('hr.employees.status.terminated'),
  }
  return labels[status] || 'غير محدد'
}

/** نص السؤال فقط؛ سطر «لا يمكن التراجع» يُعرض تلقائياً في الحوار الموحد (variant danger). */
const employeeDeleteConfirm
  = 'سيتم حذف الموظف من قائمة الكادر وإلغاء وصوله للنظام. هل تريد المتابعة؟'

/** يطابق الباكند: superadmin@admin.com فقط لا يُحذف من HR */
function isPrimaryProtectedEmployeeEmail(email: string | null | undefined): boolean {
  return (email ?? '').toString().toLowerCase().trim() === SUPERADMIN_EMAIL_FALLBACK
}

/** أثناء طلب الحذف من بطاقات الموبايل — تعطيل الأزرار وإظهار التحميل */
const deletingEmployeeId = ref<number | null>(null)

async function deleteEmployee(employeeId: number, evt?: MouseEvent) {
  evt?.stopPropagation()
  const id = Number(employeeId)
  if (!Number.isFinite(id) || id <= 0) {
    showAlert('معرّف الموظف غير صالح.', 'error')
    return
  }
  if (!(await showConfirmDelete(employeeDeleteConfirm)))
    return
  await nextTick()
  deletingEmployeeId.value = id
  router.delete(hrEmployeeDestroyUrl(id), {
    preserveScroll: true,
    preserveState: false,
    onFinish: () => {
      deletingEmployeeId.value = null
    },
    onError: (errs) => {
      const flat = errs && typeof errs === 'object'
        ? Object.values(errs as Record<string, unknown>).flat().filter(v => typeof v === 'string').join(' ')
        : ''
      showAlert(
        flat || 'تعذّر إتمام الحذف. تحقق من الصلاحيات، أو أن الموظف خارج فرعك، أو حدّث الصفحة.',
        'error',
      )
    },
  })
}

/** ضغطة الموبايل: لا نستخدم .prevent على VBtn — نمرّر الحدث بعد stop فقط */
function onMobileDeleteClick(employeeId: number, evt: MouseEvent) {
  evt.stopPropagation()
  void deleteEmployee(employeeId, evt)
}

const hasEmployeesFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value || selectedDepartment.value || selectedBranch.value),
)

function resetEmployeesFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedDepartment.value = ''
  selectedBranch.value = ''
  page.value = 1
  refresh()
}

const emptyEmployeesDescription = computed(() =>
  hasEmployeesFilters.value
    ? 'لم نجد موظفين يطابقون البحث أو الحالة أو القسم. جرّب مسح المرشحات أو توسيع معايير البحث.'
    : 'لا يوجد موظفون مسجّلون بعد. أضف أول موظف لإدارة الملفات والحضور والرواتب من مكان واحد.',
)

const crudCanFlags = computed(() => ({
  edit: canEdit.value,
  delete: canDelete.value,
}))

if (import.meta.env.DEV) {
  onMounted(() => {
    console.debug('[HR/Employees/Index] Inertia props.employees:', props.employees)
  })
  watch(
    () => props.employees,
    emp => console.debug('[HR/Employees/Index] employees updated:', emp),
    { deep: true },
  )
}
</script>

<template>
  <div class="inertia-hr-page page-content-shell">
    <Head title="الموظفين" />

    <div class="enterprise-dashboard enterprise-dashboard--hr" dir="rtl">
      <AppPageHeader
        :title="t('hr.employees.title')"
        icon="tabler-users"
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
              <VListItem @click="exportEmployees('pdf')">
                <template #prepend>
                  <VIcon icon="tabler-file-type-pdf" color="error" class="me-2" />
                </template>
                <VListItemTitle>{{ t('Export') }} PDF</VListItemTitle>
              </VListItem>
              <VListItem @click="exportEmployees('excel')">
                <template #prepend>
                  <VIcon icon="tabler-file-spreadsheet" color="success" class="me-2" />
                </template>
                <VListItemTitle>{{ t('Export') }} Excel</VListItemTitle>
              </VListItem>
              <VListItem @click="exportEmployees('csv')">
                <template #prepend>
                  <VIcon icon="tabler-file-type-csv" color="primary" class="me-2" />
                </template>
                <VListItemTitle>{{ t('Export') }} CSV</VListItemTitle>
              </VListItem>
              <VListItem @click="exportEmployees('print')">
                <template #prepend>
                  <VIcon icon="tabler-printer" color="secondary" class="me-2" />
                </template>
                <VListItemTitle>طباعة</VListItemTitle>
              </VListItem>
            </VList>
          </VMenu>

          <VBtn
            v-if="canCreate"
            variant="tonal"
            color="secondary"
            size="large"
            class="glass-btn-compact"
            prepend-icon="tabler-upload"
            @click="importDialog = true"
          >
            استيراد Excel
          </VBtn>

          <VBtn
            v-if="canCreate"
            color="primary"
            prepend-icon="tabler-plus"
            size="large"
            class="elevation-8 page-header-btn"
            @click="router.visit('/hr/employees/create')"
          >
            {{ t('hr.employees.add') }}
          </VBtn>
        </template>
      </AppPageHeader>

      <VDialog
        v-model="importDialog"
        max-width="520"
      >
        <VCard title="استيراد الموظفين من Excel">
          <VCardText>
            <p class="mb-4">
              حمّل النموذج، املأ بيانات الموظفين، ثم ارفع الملف.
            </p>
            <VBtn
              variant="text"
              prepend-icon="tabler-file-spreadsheet"
              href="/hr/employees/import/template"
              class="mb-4"
            >
              تحميل النموذج
            </VBtn>
            <VFileInput
              label="ملف الموظفين *"
              accept=".xlsx,.xls,.csv"
              :error-messages="importForm.errors.file"
              @update:model-value="(v: File | File[] | null) => importForm.file = Array.isArray(v) ? v[0] ?? null : v"
            />
          </VCardText>
          <VCardActions>
            <VSpacer />
            <VBtn
              variant="text"
              @click="importDialog = false"
            >
              إلغاء
            </VBtn>
            <VBtn
              color="primary"
              variant="flat"
              :disabled="!importForm.file"
              :loading="importForm.processing"
              @click="importEmployees"
            >
              استيراد
            </VBtn>
          </VCardActions>
        </VCard>
      </VDialog>

      <!-- Main Content Card: overflow-hidden يُقصّ مناطق اللمس داخل بطاقات الموبايل — نعرضه فقط مع الجدول -->
      <VCard
        class="glass-morph table-card employees-index-card"
        :class="showCards ? 'employees-index-card--mobile-list' : 'overflow-hidden'"
        elevation="4"
      >
        <div class="table-toolbar px-4 px-sm-6 py-4">
          <div class="d-flex align-center gap-3 gap-sm-4 flex-wrap flex-grow-1 employees-index-toolbar__filters">
            <VTextField
              v-model="search"
              :placeholder="t('filters.search')"
              density="comfortable"
              hide-details
              clearable
              variant="outlined"
              class="search-field flex-grow-1 employees-filter-search"
              prepend-inner-icon="tabler-search"
              bg-color="rgba(var(--v-theme-surface), 0.6)"
            />

            <VSelect
              v-model="selectedStatus"
              :items="statusOptions"
              density="comfortable"
              hide-details
              variant="outlined"
              :label="t('filters.status')"
              class="filter-select employees-filter-status"
            />

            <VSelect
              v-model="selectedDepartment"
              :items="departmentOptions"
              density="comfortable"
              hide-details
              variant="outlined"
              :label="t('filters.department')"
              class="filter-select employees-filter-dept"
            />

            <VSelect
              v-model="selectedBranch"
              :items="branchOptions"
              density="comfortable"
              hide-details
              variant="outlined"
              label="الفرع"
              class="filter-select employees-filter-branch"
            />
          </div>

          <div class="d-flex align-center gap-2 employees-index-toolbar__view">
            <VBtnToggle
              v-model="viewMode"
              mandatory
              color="primary"
              density="comfortable"
              divided
              class="employees-view-toggle"
            >
              <VBtn value="table" size="small" prepend-icon="tabler-table">
                جدول
              </VBtn>
              <VBtn value="cards" size="small" prepend-icon="tabler-layout-cards">
                بطاقات
              </VBtn>
            </VBtnToggle>
          </div>

          <div class="d-flex align-center gap-2 per-page-wrap employees-index-toolbar__perpage">
            <span class="text-subtitle-2 text-medium-emphasis">{{ t('filters.view') }}</span>
            <VSelect
              :model-value="itemsPerPage"
              :items="perPageItems"
              density="compact"
              hide-details
              variant="outlined"
              class="per-page-select employees-per-page"
              @update:model-value="updatePerPage"
            />
            <span class="text-subtitle-2 text-medium-emphasis">{{ t('filters.perPage') }}</span>
          </div>
        </div>

        <div
          v-if="showCards"
          class="ds-mobile-list-wrap employees-mobile-list-wrap px-4 px-sm-6 pb-6"
        >
          <div
            v-if="employeesList.length"
            role="list"
            :aria-label="t('hr.employees.title')"
          >
            <VCard
              v-for="item in employeesList"
              :key="getRow(item).id"
              class="ds-mobile-list-card employees-mobile-card mb-3"
              variant="outlined"
              elevation="0"
              role="listitem"
            >
              <VCardText class="pa-4">
                <div class="d-flex justify-space-between align-start gap-2 mb-2">
                  <BranchChip :branch="getRow(item).branch" />
                  <VChip
                    :color="getStatusColor(getRow(item).status)"
                    size="small"
                    variant="tonal"
                    class="font-weight-medium flex-shrink-0"
                  >
                    {{ getStatusLabel(getRow(item).status) }}
                  </VChip>
                </div>
                <div class="d-flex align-center gap-3">
                  <VAvatar size="44" color="primary" variant="tonal">
                    <span v-if="!getRow(item).avatar">{{ getRow(item).name?.charAt(0) || 'U' }}</span>
                    <VImg v-else :src="getRow(item).avatar" />
                  </VAvatar>
                  <div class="min-width-0">
                    <Link
                      :href="`/hr/employees/${getRow(item).id}`"
                      class="text-body-1 font-weight-bold text-high-emphasis text-decoration-none ds-mobile-list-card__title hover-link"
                    >
                      {{ getRow(item).name }}
                    </Link>
                    <div v-if="getRow(item).employee_code" class="text-caption text-disabled">
                      {{ getRow(item).employee_code }}
                    </div>
                    <div class="text-caption text-medium-emphasis text-truncate">
                      {{ getRow(item).email || '—' }}
                    </div>
                  </div>
                </div>
                <div class="d-flex align-center gap-2 mt-3 text-body-2">
                  <VIcon icon="tabler-building" size="16" class="opacity-60 flex-shrink-0" />
                  <BranchChip :branch="getRow(item).branch" sm />
                </div>
                <div class="d-flex align-center gap-2 mt-1 text-body-2">
                  <VIcon icon="tabler-hierarchy-2" size="16" class="opacity-60 flex-shrink-0" />
                  <span>{{ getRow(item).department?.name || '—' }}</span>
                </div>
                <div class="d-flex align-center gap-2 mt-1 text-body-2">
                  <VIcon icon="tabler-briefcase" size="16" class="opacity-60 flex-shrink-0" />
                  <span>{{ getRow(item).designation?.name_ar || getRow(item).designation?.name || '—' }}</span>
                </div>
                <div class="ds-mobile-list-card__actions d-flex flex-wrap gap-2">
                  <VBtn size="small" variant="tonal" color="info" prepend-icon="tabler-eye" @click="router.visit(`/hr/employees/${getRow(item).id}`)">
                    عرض
                  </VBtn>
                  <VBtn
                    v-if="canEdit"
                    size="small"
                    variant="tonal"
                    color="warning"
                    prepend-icon="tabler-edit"
                    @click="router.visit(`/hr/employees/${getRow(item).id}/edit`)"
                  >
                    تعديل
                  </VBtn>
                  <VBtn
                    v-if="canDelete && !isPrimaryProtectedEmployeeEmail(getRow(item).email)"
                    type="button"
                    size="small"
                    variant="tonal"
                    color="error"
                    :ripple="false"
                    prepend-icon="tabler-trash"
                    class="employees-mobile-delete-btn"
                    :loading="deletingEmployeeId === getRow(item).id"
                    :disabled="deletingEmployeeId !== null"
                    @click.stop="onMobileDeleteClick(getRow(item).id, $event)"
                  >
                    حذف
                  </VBtn>
                </div>
              </VCardText>
            </VCard>
          </div>
          <DsEmptyState
            v-else
            compact
            title="لا يوجد موظفون"
            :description="emptyEmployeesDescription"
            icon="tabler-users"
          >
            <VBtn
              v-if="hasEmployeesFilters"
              variant="tonal"
              color="secondary"
              @click="resetEmployeesFilters"
            >
              إعادة تعيين الفلاتر
            </VBtn>
            <VBtn
              v-else-if="canCreate"
              color="primary"
              prepend-icon="tabler-plus"
              @click="router.visit('/hr/employees/create')"
            >
              إضافة موظف
            </VBtn>
          </DsEmptyState>
          <div
            v-if="employeesList.length && employeesTotalPages > 1"
            class="d-flex justify-center pt-2"
          >
            <CrmPagination
              :model-value="page"
              :length="employeesTotalPages"
              @update:model-value="goToEmployeesPage"
            />
          </div>
        </div>

        <VDataTableServer
          v-else
          v-model:items-per-page="itemsPerPage"
          v-model:page="page"
          :headers="headers"
          :items="employeesList"
          :items-length="totalEmployees"
          item-value="id"
          class="data-table-enhanced employees-data-table"
          hover
          @update:options="updateOptions"
        >
          <!-- Employee/Name Slot -->
          <template #item.name="{ item }">
            <div class="d-flex align-center gap-3 py-3">
              <VAvatar size="40" color="primary" variant="tonal" class="flex-shrink-0 elevation-2">
                <span v-if="!getRow(item).avatar">{{ getRow(item).name?.charAt(0) || 'U' }}</span>
                <VImg v-else :src="getRow(item).avatar" />
              </VAvatar>
              <div class="d-flex flex-column">
                <Link :href="`/hr/employees/${getRow(item).id}`" class="text-body-1 font-weight-bold text-high-emphasis text-decoration-none hover-link">
                  {{ getRow(item).name }}
                </Link>
                <div v-if="getRow(item).employee_code" class="text-caption text-disabled">
                  {{ getRow(item).employee_code }}
                </div>
                <span class="text-caption text-medium-emphasis">{{ getRow(item).email }}</span>
              </div>
            </div>
          </template>

          <!-- Branch Slot: شارة ملونة موحّدة على مستوى النظام -->
          <template #item.branch="{ item }">
            <BranchChip :branch="getRow(item).branch" />
          </template>

          <!-- Department Slot -->
          <template #item.department="{ item }">
            <div class="d-flex align-center gap-2">
              <VIcon icon="tabler-hierarchy-2" size="16" color="primary" class="opacity-70" />
              <span class="text-body-2">{{ getRow(item).department?.name || '-' }}</span>
            </div>
          </template>

          <!-- Designation Slot -->
          <template #item.designation="{ item }">
            <div class="d-flex align-center gap-2">
              <VIcon icon="tabler-briefcase" size="16" color="secondary" class="opacity-70" />
              <span class="text-body-2">{{ getRow(item).designation?.name_ar || getRow(item).designation?.name || '-' }}</span>
            </div>
          </template>

          <!-- Status Slot -->
          <template #item.status="{ item }">
            <VChip
              :color="getStatusColor(getRow(item).status)"
              size="small"
              variant="tonal"
              class="px-4 font-weight-medium"
            >
              <template #prepend>
                <VIcon icon="tabler-circle-filled" size="8" class="me-1" />
              </template>
              {{ getStatusLabel(getRow(item).status) }}
            </VChip>
          </template>

          <!-- Actions Slot: أيقونات فقط (موحّد مع AppCrudActions) -->
          <template #item.actions="{ item }">
            <div class="employees-actions-cell" role="group" :aria-label="t('Actions')">
              <AppCrudActions
                toolbar
                :show-url="`/hr/employees/${getRow(item).id}`"
                :edit-url="`/hr/employees/${getRow(item).id}/edit`"
                :delete-url="isPrimaryProtectedEmployeeEmail(getRow(item).email) ? undefined : hrEmployeeDestroyUrl(getRow(item).id)"
                :can="crudCanFlags"
                permission-show="hr.employees.view"
                permission-edit="hr.employees.edit"
                permission-delete="hr.employees.delete"
                :delete-confirm-message="employeeDeleteConfirm"
              />
            </div>
          </template>

          <template #no-data>
            <DsEmptyState
              compact
              title="لا يوجد موظفون"
              :description="emptyEmployeesDescription"
              icon="tabler-users"
            >
              <VBtn
                v-if="hasEmployeesFilters"
                variant="tonal"
                color="secondary"
                @click="resetEmployeesFilters"
              >
                إعادة تعيين الفلاتر
              </VBtn>
              <VBtn
                v-else-if="canCreate"
                color="primary"
                size="large"
                prepend-icon="tabler-plus"
                @click="router.visit('/hr/employees/create')"
              >
                إضافة موظف
              </VBtn>
            </DsEmptyState>
          </template>
        </VDataTableServer>
      </VCard>
    </div>
  </div>
</template>

<style lang="scss" scoped>
/* يطابق _responsive-pages.scss: داخل .v3-main-frame (flex + min-height:0) تجنب انهيار ارتفاع المحتوى في الإنتاج */
.enterprise-dashboard {
  padding: 24px;
  background: transparent;
  min-width: 0;
  max-width: 100%;
  box-sizing: border-box;
  overflow-x: hidden;
  min-height: auto;
  flex-shrink: 0;

  &.enterprise-dashboard--hr {
    border-radius: 0;

    @media (min-width: 960px) {
      padding-inline: clamp(1rem, 2vw, 1.75rem);
    }
  }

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
        transition: background-color 0.2s ease;
        &:hover {
          background: rgba(var(--v-theme-primary), 0.05) !important;
        }
      }
    }
  }

  .employees-index-card {
    border-radius: 20px;
  }

  /* بطاقات الموبايل: لا نخفي overflow — يتعارض مع .table-card (visible) وقد يفسد النقر على الأزرار السفلية */
  .employees-index-card--mobile-list {
    overflow: visible !important;
  }

  /* يتجاوز _responsive-pages .ds-mobile-list-wrap { overflow: hidden } الذي يضيّق منطقة اللمس */
  .employees-mobile-list-wrap {
    overflow: visible;
  }

  .employees-mobile-list-wrap :deep(.ds-mobile-list-card__actions) {
    position: relative;
    z-index: 2;
    isolation: isolate;
  }

  .employees-mobile-delete-btn {
    position: relative;
    z-index: 3;
    touch-action: manipulation;
  }

  .employees-mobile-delete-btn :deep(.v-btn__overlay),
  .employees-mobile-delete-btn :deep(.v-btn__underlay) {
    pointer-events: none;
  }

  .employees-index-toolbar__filters {
    min-width: 0;
  }

  .employees-index-toolbar__view {
    flex: 0 0 auto;
  }

  .employees-index-toolbar__perpage {
    flex: 0 0 auto;
  }

  .employees-view-toggle {
    :deep(.v-btn) {
      min-inline-size: 92px;
      font-weight: 600;
    }
  }

  @media (max-width: 959px) {
    .table-toolbar {
      align-items: stretch;
      gap: 12px;
      border-radius: 18px 18px 0 0;
      background: linear-gradient(
        180deg,
        rgba(var(--v-theme-primary), 0.05),
        rgba(var(--v-theme-on-surface), 0.015)
      );
    }

    .employees-index-toolbar__filters {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 10px;
      width: 100%;
    }

    .employees-index-toolbar__filters .search-field {
      grid-column: 1 / -1;
    }

    .employees-index-toolbar__view {
      width: 100%;
      justify-content: space-between;
      margin-top: 2px;
      padding-top: 10px;
      border-top: 1px dashed rgba(var(--v-theme-on-surface), 0.12);
    }

    .employees-index-toolbar__perpage {
      width: 100%;
      justify-content: space-between;
      margin-top: 0;
      padding-top: 10px;
      border-top: 1px dashed rgba(var(--v-theme-on-surface), 0.12);
    }
  }

  .employees-data-table {
    :deep(.v-table__wrapper) {
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
      border-radius: 0 0 20px 20px;
    }
  }

  @media (min-width: 960px) {
    .employees-data-table {
      :deep(thead th) {
        text-align: center !important;
      }

      :deep(thead th .v-data-table-header__content) {
        justify-content: center !important;
        text-align: center !important;
        width: 100%;
      }
    }
  }

  .employees-actions-cell {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    min-height: 44px;
  }

  .employees-mobile-card {
    border-radius: 16px !important;
    border-color: rgba(var(--v-theme-on-surface), 0.1) !important;
  }

  .employees-mobile-card__actions {
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
    display: flex;
    justify-content: flex-end;
    width: 100%;
  }

  .max-w-500 {
    max-width: min(500px, 100%);
    width: 100%;
  }
}

.glass-btn-compact {
  backdrop-filter: blur(4px);
  border: 1px solid rgba(255, 255, 255, 0.1);
  background: rgba(255, 255, 255, 0.05);
}

@media (min-width: 640px) {
  .employees-filter-status { min-width: min(140px, 100%); }
  .employees-filter-dept { min-width: min(180px, 100%); }
  .employees-filter-branch { min-width: min(180px, 100%); }
  .employees-per-page { width: 85px; min-width: 72px; }
}
@media (max-width: 639px) {
  .employees-filter-search { width: 100% !important; flex: 1 1 100% !important; }
  .employees-filter-status,
  .employees-filter-dept,
  .employees-filter-branch { min-width: 0 !important; flex: 1 1 100%; }
  .employees-view-toggle { width: 100%; }
  .employees-view-toggle :deep(.v-btn) { min-inline-size: 0; }
  .employees-per-page { width: auto !important; min-width: 72px; }
}

@media (max-width: 960px) {
  .enterprise-dashboard {
    padding: 16px;
  }
}
</style>
