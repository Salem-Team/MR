<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import PmSelectionBar from '@/components/work/PmSelectionBar.vue'
import PmTabs from '@/components/work/PmTabs.vue'
import ProjectFormDialog from '@/components/work/ProjectFormDialog.vue'
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import { usePmSelection } from '@/components/work/usePmList'
import { PROJECT_STATUS, isLate, openRow } from '@/components/work/projectStatus'
import { useBreakpoints, useDebounceFn } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import PmNameCell from '@/components/work/PmNameCell.vue'
import { formatDate } from '@/utils/date'
import { formatMoney } from '@/components/finance/overviewFormat'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import { type ListExportFormat, goListExport } from '@/utils/listExport'
import { branchColorVars } from '@/utils/branchColors'
import DsTableCard from '@/components/DsTableCard.vue'

const props = defineProps<{
  projects: any
  /** null = لا يرى التكاليف؛ المفتاح = رقم المشروع */
  costs?: Record<number, ProjectCostRow> | null
  stats: {
    total: number
    planning: number
    in_progress: number
    completed: number
    on_hold: number
    cancelled: number
  }
  filters: {
    search?: string
    status?: string
    government_entity?: string
    city?: string
    branch_id?: number | string
    sort_by?: string
    sort_direction?: string
  }
  governmentEntityFilterOptions?: string[]
  cityFilterOptions?: string[]
  branchOptions?: { id: number; name: string }[]
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
  canExport?: boolean
  project_form?: any
}>()

const { showConfirmDelete } = useDialog()

/** توحيد breakpoint مع السايدبار والشريط السفلي (920px) */
const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

interface ProjectCostRow {
  currency: string
  actual: number
  estimate?: number | null
  remaining?: number | null
}

interface ProjectRow {
  id: number
  code: string
  name: string
  client?: { name?: string; company?: string; branch?: { id: number; name: string } | null }
  status: string
  progress: number
  start_date: string
  end_date?: string | null
}

const { canCreate, canEdit, canDelete } = useCrudCan(
  { create: 'work.projects.create', edit: 'work.projects.edit', delete: 'work.projects.delete' },
  () => props.can,
)

const showEstimate = computed(() => Object.values(props.costs ?? {}).some(c => 'estimate' in c))

/** أعمدة التكلفة لمن يراها فقط؛ التقديرية والمتبقي لمن يرى المقايسة */
const costColumns = computed(() => !props.costs ? [] : [
  ...(showEstimate.value ? [{ key: 'estimate' as const, title: 'التكلفة التقديرية' }] : []),
  { key: 'actual' as const, title: 'المصروف الفعلي' },
  ...(showEstimate.value ? [{ key: 'remaining' as const, title: 'المتبقي' }] : []),
])

function costText(row: unknown, key: 'estimate' | 'actual' | 'remaining') {
  const cost = props.costs?.[getProject(row).id]
  if (!cost || !(key in cost))
    return '—'

  return cost[key] == null ? 'لم تُحدد' : formatMoney(cost[key]!, cost.currency)
}

const isOverrun = (row: unknown, key: string) => key === 'remaining' && (props.costs?.[getProject(row).id]?.remaining ?? 0) < 0

const headers = computed(() => [
  { title: '#', key: 'index', sortable: false },
  { title: 'المشروع', key: 'name' },
  { title: 'العميل', key: 'client' },
  { title: 'الفرع', key: 'branch' },
  { title: 'الحالة', key: 'status' },
  { title: 'التقدم', key: 'progress' },
  { title: 'التواريخ', key: 'dates' },
  ...costColumns.value.map(c => ({ ...c, sortable: false })),
  { title: 'الإجراءات', key: 'actions', sortable: false },
])

// «رجوع للقائمة» من صفحة المشروع يعيد نفس الفلاتر والصفحة
const inertiaPage = usePage()
watch(() => inertiaPage.url, (value) => {
  const url = new URL(value, window.location.origin)

  if (url.pathname !== '/projects')
    return
  for (const key of ['create', 'edit', 'client_id'])
    url.searchParams.delete(key)
  sessionStorage.setItem('projects:list', url.pathname + url.search)
}, { immediate: true })

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const filterGovernmentEntity = ref(props.filters?.government_entity || '')
const filterCity = ref(props.filters?.city || '')
const selectedBranch = ref<number | null>(props.filters?.branch_id ? Number(props.filters.branch_id) : null)
const itemsPerPage = ref(props.projects?.per_page || 15)
const page = ref(props.projects?.current_page || 1)
const sortBy = ref(props.filters?.sort_by || '')
const sortDirection = ref(props.filters?.sort_direction || '')

const branchSelectItems = computed(() => [
  { title: 'كل الفروع', value: null as number | null },
  ...(props.branchOptions || []).map(b => ({ title: b.name, value: b.id })),
])

/** معاملات الاستعلام الموحدة لكل التنقلات والتصدير — مصدر واحد للحقيقة */
function buildQuery(overrides: Record<string, unknown> = {}) {
  return {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    government_entity: filterGovernmentEntity.value?.trim() || undefined,
    city: filterCity.value?.trim() || undefined,
    branch_id: selectedBranch.value || undefined,
    page: page.value,
    per_page: itemsPerPage.value,
    sort_by: sortBy.value || undefined,
    sort_direction: sortDirection.value || undefined,
    ...overrides,
  }
}

watch(() => props.projects?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage
})

watch(() => props.projects?.per_page, (newPerPage) => {
  if (newPerPage)
    itemsPerPage.value = newPerPage
})

const projectsList = computed(() => {
  const p = props.projects
  if (Array.isArray(p))
    return p
  return p?.data ?? []
})
const totalProjects = computed(() => props.projects?.total ?? 0)
const totalPages = computed(() => {
  const per = itemsPerPage.value || 15
  const t = totalProjects.value
  return Math.max(1, Math.ceil(t / per))
})

// تغيّر الفلاتر يلغي التحديد؛ تقليب الصفحات لا يلغيه
const selection = usePmSelection(() => projectsList.value.map((row: any) => getProject(row).id), () => JSON.stringify([search.value, selectedStatus.value, filterGovernmentEntity.value, filterCity.value, selectedBranch.value]))
const selectedIds = selection.selected

function goToPage(newPage: number) {
  if (newPage < 1 || newPage === page.value)
    return
  page.value = newPage
  router.get('/projects', buildQuery({ page: newPage }), { preserveState: true, preserveScroll: true })
}

function updateOptions(options: any) {
  // Only navigate if the options actually changed from what we currently have in props/URL
  const currentSortBy = props.filters?.sort_by || ''
  const currentSortDir = currentSortBy ? props.filters?.sort_direction || 'desc' : ''
  const newSortBy = options.sortBy?.[0]?.key || ''
  const newSortDir = options.sortBy?.[0]?.order || ''

  const hasChanged
    = options.page !== props.projects?.current_page
    || options.itemsPerPage !== props.projects?.per_page
    || newSortBy !== currentSortBy
    || newSortDir !== currentSortDir

  if (!hasChanged)
    return

  page.value = options.page
  itemsPerPage.value = options.itemsPerPage
  sortBy.value = newSortBy
  sortDirection.value = newSortDir

  router.get('/projects', buildQuery({ page: options.page, per_page: options.itemsPerPage }), { preserveState: true, preserveScroll: true })
}

function openForm(data: Record<string, unknown>) {
  router.reload({ data, only: ['project_form'] })
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    planning: 'info',
    in_progress: 'primary',
    on_hold: 'warning',
    completed: 'success',
    cancelled: 'error',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    planning: 'قيد التخطيط',
    in_progress: 'قيد التنفيذ',
    on_hold: 'متوقف',
    completed: 'مكتمل',
    cancelled: 'ملغي',
  }
  return labels[status] || 'غير محدد'
}

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'قيد التخطيط', value: 'planning' },
  { title: 'قيد التنفيذ', value: 'in_progress' },
  { title: 'متوقف', value: 'on_hold' },
  { title: 'مكتمل', value: 'completed' },
  { title: 'ملغي', value: 'cancelled' },
  { title: 'متأخر', value: 'late' },
]

function applyFilters() {
  router.get('/projects', buildQuery({ page: 1 }), { preserveState: true, preserveScroll: true })
}

const applyFiltersDebounced = useDebounceFn(applyFilters, 500)
let entityFilterTimeout: ReturnType<typeof setTimeout> | null = null
function scheduleEntityFilterRefresh() {
  if (entityFilterTimeout)
    clearTimeout(entityFilterTimeout)
  entityFilterTimeout = setTimeout(() => applyFilters(), 400)
}

watch([search, selectedStatus, selectedBranch], applyFiltersDebounced)
watch(filterGovernmentEntity, () => {
  scheduleEntityFilterRefresh()
})
watch(filterCity, () => {
  scheduleEntityFilterRefresh()
})

watch(
  () => props.filters,
  (f) => {
    filterGovernmentEntity.value = (f?.government_entity as string) || ''
    filterCity.value = (f?.city as string) || ''
  },
  { deep: true },
)

const hasProjectsFilters = computed(() =>
  !!(
    String(search.value || '').trim()
    || selectedStatus.value
    || selectedBranch.value
    || String(filterGovernmentEntity.value || '').trim()
    || String(filterCity.value || '').trim()
  ),
)

function resetProjectsFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedBranch.value = null
  filterGovernmentEntity.value = ''
  filterCity.value = ''
  page.value = 1
  router.get('/projects', {
    page: 1,
    per_page: itemsPerPage.value,
    sort_by: sortBy.value || undefined,
    sort_direction: sortDirection.value || undefined,
  }, { preserveState: true, preserveScroll: true })
}

const emptyProjectsDescription = computed(() =>
  hasProjectsFilters.value
    ? 'لم نجد مشاريع تطابق البحث أو حالة المشروع. جرّب مسح الفلاتر.'
    : 'لا توجد مشاريع بعد. أنشئ مشروعاً جديداً لبدء المتابعة والعمل.',
)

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
  router.get('/projects', buildQuery({ page: 1, per_page: val }), { preserveState: true, preserveScroll: true })
}

function getProject(row: unknown): ProjectRow {
  return row as ProjectRow
}

// عند الحالة "مكتمل" نعرض 100% حتى لا يظهر تناقض بين الحالة ونسبة الإنجاز
function displayProgress(project: ProjectRow): number {
  if (project.status === 'completed')
    return 100
  return Math.min(100, Math.max(0, project.progress ?? 0))
}

async function deleteProject(projectId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا المشروع؟ لا يمكن التراجع عن هذا الإجراء.'))
    router.delete(`/projects/${projectId}`, { preserveScroll: true, onSuccess: () => router.reload() })
}

function exportProjects(format: ListExportFormat) {
  const { page: _page, ...query } = buildQuery()
  goListExport('/projects/export', format, query)
}

const kpiStats = computed(() => [
  { key: 'total', status: '', title: 'إجمالي المشاريع', value: props.stats?.total ?? 0 },
  { key: 'active', status: 'in_progress', title: 'قيد التنفيذ', value: props.stats?.in_progress ?? 0 },
  { key: 'completed', status: 'completed', title: 'مكتملة', value: props.stats?.completed ?? 0 },
  { key: 'planning', status: 'planning', title: 'قيد التخطيط', value: props.stats?.planning ?? 0 },
  { key: 'hold', status: 'on_hold', title: 'متوقف', value: props.stats?.on_hold ?? 0 },
  { key: 'cancelled', status: 'cancelled', title: 'ملغي', value: props.stats?.cancelled ?? 0 },
])

const filterChips = computed(() => [
  String(search.value || '').trim() && { label: `بحث: ${search.value}`, search: true, clear: () => { search.value = '' } },
  selectedStatus.value && { label: `الحالة: ${statusOptions.find(i => i.value === selectedStatus.value)?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = '' } },
  selectedBranch.value && { label: `الفرع: ${branchSelectItems.value.find(i => i.value === selectedBranch.value)?.title ?? selectedBranch.value}`, clear: () => { selectedBranch.value = null } },
  String(filterGovernmentEntity.value || '').trim() && { label: `الجهة: ${filterGovernmentEntity.value}`, clear: () => { filterGovernmentEntity.value = '' } },
  String(filterCity.value || '').trim() && { label: `المدينة: ${filterCity.value}`, clear: () => { filterCity.value = '' } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head title="المشاريع" />

  <div class="enterprise-projects page-content-theme" dir="rtl">
    <AppPageHeader
      variant="gradient"
      title="المشاريع"
      icon="tabler-folder"
    >
      <template #actions>
        <div class="d-flex flex-wrap gap-2">
          <VMenu v-if="canExport">
            <template #activator="{ props: menuProps }">
              <VBtn
                v-bind="menuProps"
                variant="tonal"
                color="white"
                size="small"
                class="btn-compact"
              >
                <VIcon icon="tabler-download" start size="18" />
                تصدير
              </VBtn>
            </template>
            <VList density="compact">
              <VListItem @click="exportProjects('pdf')">
                <VListItemTitle>PDF</VListItemTitle>
              </VListItem>
              <VListItem @click="exportProjects('excel')">
                <VListItemTitle>Excel</VListItemTitle>
              </VListItem>
              <VListItem @click="exportProjects('csv')">
                <VListItemTitle>CSV</VListItemTitle>
              </VListItem>
              <VListItem @click="exportProjects('print')">
                <VListItemTitle>طباعة</VListItemTitle>
              </VListItem>
            </VList>
          </VMenu>
          <TechnicalOfficeImportButton
            v-if="canCreate"
            url="/projects/import"
            template-url="/projects/import-template"
            color="white"
            size="small"
            class="btn-compact"
          />
          <VBtn
            v-if="canCreate"
            color="white"
            variant="flat"
            size="small"
            class="btn-compact primary-btn-light"
            @click="openForm({ create: 1 })"
          >
            <VIcon icon="tabler-plus" start size="18" />
            إضافة مشروع
          </VBtn>
        </div>
      </template>
    </AppPageHeader>

    <PmTabs group="projects" active="list" />

    <ProjectFormDialog v-if="project_form" :key="project_form.project?.id ?? 'new'" v-bind="project_form" />

    <!-- إحصائيات مضغوطة: الضغط على البطاقة يفلتر الجدول بحالتها -->
    <VRow class="stats-row mb-4" dense>
      <VCol v-for="stat in kpiStats" :key="stat.key" cols="4" lg="2">
        <VCard
          tag="button"
          type="button"
          class="project-stat-card h-100 w-100"
          :class="[`project-stat-card--${stat.key}`, { 'project-stat-card--on': stat.status && selectedStatus === stat.status }]"
          :aria-pressed="selectedStatus === stat.status"
          variant="flat"
          elevation="0"
          @click="selectedStatus = stat.status"
        >
          <VCardText class="pa-2 pa-sm-3 text-center project-stat-card__body">
            <p class="stat-title text-caption mb-1 font-weight-medium">
              {{ stat.title }}
            </p>
            <h3 class="stat-value text-h6 font-weight-black">
              {{ stat.value }}
            </h3>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- فلتر وبحث: عمودي على الموبايل، أفقي من 600px، مريح حتى 1300px -->
    <DsTableCard
      title="جدول المشاريع"
      class="table-wrapper-card projects-surface-card"
      :chips="filterChips"
      @reset="resetProjectsFilters"
      body-class="pa-0"
    >
      <template #search>
        <VTextField
          v-model="search"
          placeholder="بحث بالكود، الاسم، أو العميل..."
          density="compact"
          variant="outlined"
          hide-details
          clearable
          class="search-field"
          prepend-inner-icon="tabler-search"
        />
      </template>
      <template #tools>
        <div class="d-flex align-center gap-2">
          <span class="text-caption text-medium-emphasis">عرض:</span>
          <VSelect
            v-model="itemsPerPage"
            :items="perPageItems"
            density="compact"
            variant="outlined"
            hide-details
            class="per-page-select"
            @update:model-value="updatePerPage"
          />
        </div>
      </template>
      <template #filters>
        <div style="flex: 1 1 220px; max-inline-size: 300px">
          <VSelect
            v-model="selectedStatus"
            :items="statusOptions"
            density="compact"
            variant="outlined"
            hide-details
            class="status-select"
            prepend-inner-icon="tabler-filter"
          />
        </div>
        <div style="flex: 1 1 220px; max-inline-size: 300px">
          <VSelect
            v-model="selectedBranch"
            :items="branchSelectItems"
            density="compact"
            variant="outlined"
            hide-details
            class="branch-select"
            prepend-inner-icon="tabler-git-branch"
          >
            <template #item="{ props: itemProps, item }">
              <VListItem v-bind="itemProps">
                <template #prepend>
                  <span
                    v-if="item.value"
                    class="branch-dot"
                    :style="branchColorVars(item.value as number)"
                  />
                  <VIcon v-else icon="tabler-world" size="14" class="me-1 opacity-60" />
                </template>
              </VListItem>
            </template>
          </VSelect>
        </div>
        <div style="flex: 1 1 220px; max-inline-size: 300px">
          <VCombobox
            v-model="filterGovernmentEntity"
            :items="governmentEntityFilterOptions || []"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            prepend-inner-icon="tabler-building"
            placeholder="تصفية حسب الجهة…"
            persistent-placeholder
            class="projects-entity-combobox"
          />
        </div>
        <div style="flex: 1 1 220px; max-inline-size: 300px">
          <VCombobox
            v-model="filterCity"
            :items="cityFilterOptions || []"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            prepend-inner-icon="tabler-map-pin"
            placeholder="تصفية حسب المدينة…"
            persistent-placeholder
            class="projects-entity-combobox"
          />
        </div>
      </template>
      <VCard v-if="canExport && selectedIds.length" class="ma-3" variant="outlined">
        <PmSelectionBar
          :selected="selectedIds"
          :total="totalProjects"
          export-url="/projects/export"
          :formats="[{ value: 'excel', title: 'تصدير Excel' }, { value: 'pdf', title: 'تصدير PDF' }]"
          @select-all="selection.selectAllMatching"
          @clear="selectedIds = []"
        />
      </VCard>
      <div
        v-if="showMobileCards"
        class="projects-mobile-wrap"
      >
        <VCardText class="pa-3 pa-sm-4">
          <div
            v-if="projectsList.length"
            class="projects-mobile-stack"
            role="list"
            aria-label="قائمة المشاريع"
          >
            <VCard
              v-for="row in projectsList"
              :key="getProject(row).id"
              class="project-mobile-card mb-3"
              variant="flat"
              elevation="0"
              role="listitem"
            >
              <VCardText class="pa-4">
                <div class="d-flex flex-wrap align-center gap-2 mb-2">
                  <div class="d-flex align-center gap-1">
                    <VCheckboxBtn v-if="canExport" :model-value="selectedIds.includes(getProject(row).id)" :aria-label="`تحديد ${getProject(row).name}`" @update:model-value="selection.toggle(getProject(row).id)" />
                    <span class="project-code-badge">{{ getProject(row).code }}</span>
                  </div>
                  <VChip
                    :color="getStatusColor(getProject(row).status)"
                    size="small"
                    variant="tonal"
                    class="font-weight-bold flex-shrink-0"
                  >
                    {{ getStatusLabel(getProject(row).status) }}
                  </VChip>
                  <VChip v-if="isLate(getProject(row))" color="error" size="small" variant="tonal" prepend-icon="tabler-alert-triangle">
                    متأخر
                  </VChip>
                </div>
                <Link
                  :href="`/projects/${getProject(row).id}`"
                  class="project-name-link project-mobile-title"
                >
                  {{ getProject(row).name }}
                </Link>
                <div class="d-flex align-center flex-wrap gap-2 mt-2 text-body-2 text-medium-emphasis">
                  <VAvatar size="22" color="secondary" variant="tonal">
                    <VIcon icon="tabler-user" size="12" />
                  </VAvatar>
                  <span class="text-truncate">
                    {{ getProject(row).client?.name || getProject(row).client?.company || '—' }}
                  </span>
                  <BranchChip
                    v-if="getProject(row).client?.branch"
                    :branch="getProject(row).client?.branch"
                    sm
                  />
                </div>
                <div class="mt-3">
                  <div class="project-mobile-progress">
                    <span class="text-caption text-medium-emphasis">نسبة الإنجاز</span>
                    <span class="text-caption font-weight-bold">{{ displayProgress(getProject(row)) }}%</span>
                  </div>
                  <VProgressLinear
                    :model-value="displayProgress(getProject(row))"
                    :color="getProject(row).status === 'completed' ? 'success' : 'primary'"
                    height="8"
                    rounded
                    background-opacity="0.12"
                  />
                </div>
                <div class="dates-cell d-flex flex-column gap-1 mt-3">
                  <div class="d-flex align-center gap-1">
                    <VIcon icon="tabler-calendar-event" size="14" class="opacity-50 flex-shrink-0" />
                    <span class="text-caption">{{ formatDate(getProject(row).start_date) }}</span>
                  </div>
                  <div v-if="getProject(row).end_date" class="d-flex align-center gap-1">
                    <VIcon icon="tabler-calendar-check" size="14" class="opacity-50 flex-shrink-0" />
                    <span class="text-caption">{{ formatDate(getProject(row).end_date) }}</span>
                  </div>
                </div>
                <div v-if="costColumns.length" class="d-flex flex-column gap-1 mt-3">
                  <div v-for="c in costColumns" :key="c.key" class="d-flex justify-space-between text-caption">
                    <span class="text-medium-emphasis">{{ c.title }}</span>
                    <strong :class="{ 'text-error': isOverrun(row, c.key) }">{{ costText(row, c.key) }}</strong>
                  </div>
                </div>
                <div class="d-flex justify-end mt-4 pt-2 project-mobile-actions">
                  <div class="row-actions">
                    <VBtn
                      class="rounded-lg"
                      color="primary"
                      icon
                      size="44"
                      variant="tonal"
                      aria-label="عرض"
                      title="عرض"
                      @click="router.visit(`/projects/${getProject(row).id}`)"
                    >
                      <VIcon size="18" icon="tabler-eye" />
                    </VBtn>
                    <VBtn
                      class="rounded-lg"
                      color="info"
                      v-if="canEdit"
                      icon
                      size="44"
                      variant="tonal"
                      aria-label="تعديل"
                      title="تعديل"
                      @click="openForm({ edit: getProject(row).id })"
                    >
                      <VIcon size="18" icon="tabler-edit" />
                    </VBtn>
                    <VBtn
                      class="rounded-lg"
                      v-if="canDelete"
                      icon
                      size="44"
                      variant="tonal" color="error"
                      aria-label="حذف"
                      title="حذف"
                      @click="deleteProject(getProject(row).id)"
                    >
                      <VIcon size="18" icon="tabler-trash" />
                    </VBtn>
                  </div>
                </div>
              </VCardText>
            </VCard>
          </div>
          <DsEmptyState
            v-else
            compact
            title="لا توجد مشاريع"
            :description="emptyProjectsDescription"
            icon="tabler-folder-off"
          >
            <VBtn
              v-if="hasProjectsFilters"
              variant="tonal"
              color="secondary"
              @click="resetProjectsFilters"
            >
              إعادة تعيين الفلاتر
            </VBtn>
            <VBtn
              v-else-if="canCreate"
              color="primary"
              prepend-icon="tabler-plus"
              @click="openForm({ create: 1 })"
            >
              إنشاء مشروع جديد
            </VBtn>
          </DsEmptyState>
          <div
            v-if="projectsList.length && totalPages > 1"
            class="d-flex justify-center pt-2"
          >
            <CrmPagination
              :model-value="page"
              :length="totalPages"
              @update:model-value="goToPage"
            />
          </div>
        </VCardText>
      </div>
      <div
        v-else
        class="data-table-card projects-table-card"
      >
        <div class="table-scroll-wrap" role="region" aria-label="جدول المشاريع">
          <VDataTableServer
            v-model="selectedIds"
            :show-select="canExport"
            v-model:items-per-page="itemsPerPage"
            v-model:page="page"
            :headers="headers"
            :items="projectsList"
            :items-length="totalProjects"
            item-value="id"
            class="projects-data-table"
            @update:options="updateOptions"
            @click:row="(e: Event, { item }: any) => openRow(e, `/projects/${getProject(item).id}`)"
            hover
          >
            <template #item.index="{ index }">
              <span class="text-medium-emphasis">{{ (page - 1) * itemsPerPage + index + 1 }}</span>
            </template>

            <!-- المشروع: الاسم وتحته الكود، مثل باقي جداول الموديول -->
            <template #item.name="{ item: row }">
              <PmNameCell class="project-name-cell" :name="getProject(row).name" icon="tabler-briefcase" :sub="getProject(row).code" :href="`/projects/${getProject(row).id}`" />
            </template>

            <!-- Client Column -->
            <template #item.client="{ item: row }">
              <div class="d-flex align-center gap-2">
                <VAvatar size="24" color="secondary" variant="tonal">
                  <VIcon icon="tabler-user" size="14" />
                </VAvatar>
                <span>
                  {{ getProject(row).client?.name || getProject(row).client?.company || '-' }}
                </span>
              </div>
            </template>

            <!-- الفرع: شارة ملونة موحّدة على مستوى النظام -->
            <template #item.branch="{ item: row }">
              <BranchChip :branch="getProject(row).client?.branch" />
            </template>

            <!-- Status Column -->
            <template #item.status="{ item: row }">
              <VChip
                :color="getStatusColor(getProject(row).status)"
                :prepend-icon="PROJECT_STATUS[getProject(row).status]?.icon"
                size="small"
                variant="tonal"
                class="font-weight-bold"
              >
                {{ getStatusLabel(getProject(row).status) }}
              </VChip>
              <VChip v-if="isLate(getProject(row))" color="error" size="small" variant="tonal" prepend-icon="tabler-alert-triangle" class="ms-1">
                متأخر
              </VChip>
            </template>

            <!-- Progress Column: مكتمل = 100% عرضاً لتفادي التناقض -->
            <template #item.progress="{ item: row }">
              <div class="d-flex flex-column gap-1 progress-cell">
                <div class="d-flex justify-space-between align-center">
                  <span class="text-caption text-medium-emphasis">نسبة الإنجاز</span>
                  <span class="text-caption font-weight-bold">{{ displayProgress(getProject(row)) }}%</span>
                </div>
                <VProgressLinear
                  :model-value="displayProgress(getProject(row))"
                  :color="getProject(row).status === 'completed' ? 'success' : 'primary'"
                  height="6"
                  rounded
                  background-opacity="0.1"
                />
              </div>
            </template>

            <!-- Dates Column: تواريخ كاملة بدون قص -->
            <template #item.dates="{ item: row }">
              <div class="dates-cell d-flex flex-column">
                <div class="d-flex align-center gap-1 mb-1">
                  <VIcon icon="tabler-calendar-event" size="12" class="opacity-50 flex-shrink-0" />
                  <span class="text-body-2 text-no-wrap">{{ formatDate(getProject(row).start_date) }}</span>
                </div>
                <div v-if="getProject(row).end_date" class="d-flex align-center gap-1">
                  <VIcon icon="tabler-calendar-check" size="12" class="opacity-50 flex-shrink-0" />
                  <span class="text-body-2 text-no-wrap">{{ formatDate(getProject(row).end_date) }}</span>
                </div>
              </div>
            </template>

            <template v-for="c in costColumns" :key="c.key" #[`item.${c.key}`]="{ item: row }">
              <span class="text-body-2 text-no-wrap" :class="{ 'text-error font-weight-bold': isOverrun(row, c.key) }">{{ costText(row, c.key) }}</span>
            </template>

            <!-- Actions Column -->
            <template #item.actions="{ item: row }">
              <div class="row-actions">
                <VBtn
                  class="rounded-lg"
                  icon
                  size="small"
                  variant="tonal"
                  color="primary"
                  title="عرض"
                  @click="router.visit(`/projects/${getProject(row).id}`)"
                >
                  <VIcon size="20" icon="tabler-eye" />
                </VBtn>
                <VBtn
                  class="rounded-lg"
                  v-if="canEdit"
                  icon
                  size="small"
                  variant="tonal"
                  color="info"
                  title="تعديل"
                  @click="openForm({ edit: getProject(row).id })"
                >
                  <VIcon size="20" icon="tabler-edit" />
                </VBtn>
                <VBtn
                  class="rounded-lg"
                  v-if="canDelete"
                  icon
                  size="small"
                  color="error"
                  variant="tonal"
                  title="حذف"
                  @click="deleteProject(getProject(row).id)"
                >
                  <VIcon size="20" icon="tabler-trash" />
                </VBtn>
              </div>
            </template>

            <template #bottom>
              <div v-if="totalPages > 1" class="d-flex justify-center pa-4">
                <CrmPagination :model-value="page" :length="totalPages" @update:model-value="goToPage" />
              </div>
            </template>

            <template #no-data>
              <DsEmptyState
                compact
                title="لا توجد مشاريع"
                :description="emptyProjectsDescription"
                icon="tabler-folder-off"
              >
                <VBtn
                  v-if="hasProjectsFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetProjectsFilters"
                >
                  إعادة تعيين الفلاتر
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="openForm({ create: 1 })"
                >
                  إنشاء مشروع جديد
                </VBtn>
              </DsEmptyState>
            </template>
          </VDataTableServer>
        </div>
      </div>
    </DsTableCard>
  </div>
</template>

<style lang="scss" scoped>
.page-content-theme {
  background: rgb(var(--v-theme-background));
  color: rgb(var(--v-theme-on-surface));
}

/* خلفية خفيفة + عمق بصري متناسق مع الداشبورد */
.projects-index-shell {
  position: relative;
  isolation: isolate;
  &::before {
    content: '';
    position: fixed;
    inset: 0 0 auto 0;
    height: min(42vh, 380px);
    pointer-events: none;
    z-index: -1;
    background:
      radial-gradient(ellipse 120% 80% at 50% -20%, rgba(var(--v-theme-primary), 0.09), transparent 55%),
      radial-gradient(ellipse 70% 50% at 100% 0%, rgba(var(--v-theme-success), 0.04), transparent 45%);
    opacity: 1;
  }
}

.v-theme--dark .projects-index-shell::before {
  background:
    radial-gradient(ellipse 120% 80% at 50% -20%, rgba(var(--v-theme-primary), 0.14), transparent 55%),
    radial-gradient(ellipse 70% 50% at 100% 0%, rgba(var(--v-theme-info), 0.06), transparent 45%);
}

.enterprise-projects {
  padding: 12px;
  min-height: 60vh;
  max-width: 100%;
  overflow-x: hidden;
  box-sizing: border-box;
}
@media (min-width: 600px) {
  .enterprise-projects { padding: 16px 20px; }
}
@media (min-width: 960px) {
  .enterprise-projects { padding: 20px 24px; }
}
@media (min-width: 1280px) {
  .enterprise-projects { padding: 24px 28px; }
}
@media (min-width: 1300px) {
  .enterprise-projects { padding: 28px 32px; }
}

.btn-compact { font-weight: 600; }

.primary-btn-light {
  color: rgb(var(--v-theme-primary)) !important;
  background: rgba(255, 255, 255, 0.96) !important;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.06);
}

.v-theme--dark .primary-btn-light {
  background: rgba(30, 30, 35, 0.92) !important;
  color: #fff !important;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.35);
}

/* بطاقات سطح موحّدة */
.projects-surface-card {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  background: rgb(var(--v-theme-surface)) !important;
  box-shadow:
    0 1px 2px rgba(0, 0, 0, 0.04),
    0 8px 24px -12px rgba(0, 0, 0, 0.08);
}

.v-theme--dark .projects-surface-card {
  border-color: rgba(var(--v-theme-on-surface), 0.1);
  box-shadow: 0 8px 32px -12px rgba(0, 0, 0, 0.45);
}

/* إحصائيات — لون مميز لكل بطاقة + شريط علوي */
.stats-row {
  --stats-gap: 8px;
}
@media (min-width: 600px) {
  .stats-row { --stats-gap: 12px; }
}
@media (min-width: 1300px) {
  .stats-row { --stats-gap: 16px; }
}

.project-stat-card {
  min-width: 0;
  border-radius: 14px !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.07);
  background: rgb(var(--v-theme-surface)) !important;
  box-shadow: 0 2px 12px rgba(0, 0, 0, 0.04);
  overflow: hidden;
  transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
  position: relative;

  &::before {
    content: '';
    position: absolute;
    inset: 0 0 auto 0;
    height: 3px;
    border-radius: 14px 14px 0 0;
    opacity: 0.95;
  }

  &--on { border-color: rgb(var(--v-theme-primary)); }

  &:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 28px -8px rgba(0, 0, 0, 0.12);
    border-color: rgba(var(--v-theme-primary), 0.18);
  }
}

.v-theme--dark .project-stat-card {
  border-color: rgba(var(--v-theme-on-surface), 0.1);
  box-shadow: 0 4px 20px rgba(0, 0, 0, 0.35);
  &:hover {
    border-color: rgba(var(--v-theme-primary), 0.28);
  }
}

.project-stat-card__body {
  padding-top: 14px !important;
}

.stat-title {
  color: rgba(var(--v-theme-on-surface), 0.62);
  letter-spacing: 0.01em;
}

.stat-value {
  color: rgb(var(--v-theme-on-surface));
  font-variant-numeric: tabular-nums;
}

/* ألوان مميزة لكل KPI */
.project-stat-card--total::before {
  background: linear-gradient(90deg, rgb(var(--v-theme-primary)), rgba(var(--v-theme-primary), 0.55));
}

.project-stat-card--active::before {
  background: linear-gradient(90deg, #0d9488, #14b8a6);
}

.project-stat-card--completed::before {
  background: linear-gradient(90deg, rgb(var(--v-theme-success)), rgba(var(--v-theme-success), 0.6));
}

.project-stat-card--planning::before {
  background: linear-gradient(90deg, rgb(var(--v-theme-info)), rgba(var(--v-theme-info), 0.55));
}

.project-stat-card--hold::before {
  background: linear-gradient(90deg, #d97706, #f59e0b);
}

.project-stat-card--cancelled::before {
  background: linear-gradient(90deg, rgb(var(--v-theme-error)), rgba(var(--v-theme-error), 0.55));
}

/* فلتر */
.projects-filter-card {
  border-radius: 16px !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  background: linear-gradient(
    165deg,
    rgba(var(--v-theme-surface), 1) 0%,
    rgba(var(--v-theme-primary), 0.03) 100%
  ) !important;
  box-shadow: 0 2px 16px rgba(0, 0, 0, 0.05);
}

.v-theme--dark .projects-filter-card {
  background: linear-gradient(
    165deg,
    rgb(var(--v-theme-surface)) 0%,
    rgba(var(--v-theme-primary), 0.08) 100%
  ) !important;
  border-color: rgba(var(--v-theme-on-surface), 0.1);
}

.filter-row {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
@media (min-width: 600px) {
  .filter-row { flex-direction: row; flex-wrap: wrap; align-items: center; gap: 16px; }
}
.search-field { flex: 1 1 100%; min-width: 0; }
@media (min-width: 600px) {
  .search-field { flex: 1 1 240px; max-width: 360px; }
}
.status-select { min-width: 0; }
@media (min-width: 600px) {
  .status-select { min-width: 170px; }
}
.branch-select { min-width: 0; }
@media (min-width: 600px) {
  .branch-select { min-width: 175px; }
}
.per-page-wrap {
  display: flex;
  align-items: center;
  gap: 8px;
}
.per-page-label { font-weight: 600; }
.per-page-select { width: 84px; flex-shrink: 0; }

.projects-entity-filter-block {
  padding: 12px 14px;
  border-radius: 14px;
  background: rgba(var(--v-theme-primary), 0.05);
  border: 1px solid rgba(var(--v-theme-primary), 0.14);
}
.projects-entity-combobox {
  width: 100%;
  max-width: min(720px, 100%);
}
.projects-entity-combobox :deep(.v-field) {
  border-radius: 12px;
}

/* جدول */
.table-wrapper-card { overflow: hidden; max-width: 100%; }

.projects-table-card :deep(.v-card-text) {
  padding: 0;
}

.table-scroll-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  min-width: 0;
  max-width: 100%;
}

@media (max-width: 1299.98px) {
  .table-scroll-wrap :deep(.v-data-table) {
    min-width: 800px;
  }
}
@media (max-width: 599.98px) {
  .table-scroll-wrap :deep(.v-data-table) {
    min-width: 560px;
  }
}
@media (min-width: 1300px) {
  .table-scroll-wrap :deep(.v-data-table) {
    min-width: 100%;
  }
}

.project-name-link {
  font-weight: 600;
  text-decoration: none;
  color: rgb(var(--v-theme-primary));
  word-break: break-word;
  display: block;
  transition: color 0.2s ease, opacity 0.2s ease;
}
.project-name-link:hover {
  color: rgb(var(--v-theme-primary));
  opacity: 0.88;
  text-decoration: underline;
  text-underline-offset: 3px;
}
.project-name-cell { min-width: 0; }

/* كود الملف: هادئ، يعتمد على primary بدل التحذير */
.project-code-badge {
  display: inline-flex;
  align-items: center;
  padding: 4px 11px;
  font-size: 0.72rem;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  letter-spacing: 0.02em;
  background: rgba(var(--v-theme-primary), 0.1);
  color: rgb(var(--v-theme-primary));
  border-radius: 8px;
  white-space: nowrap;
  border: 1px solid rgba(var(--v-theme-primary), 0.18);
}

/* نقطة لون الفرع داخل قائمة فلتر الفروع */
.branch-dot {
  display: inline-block;
  width: 7px;
  height: 7px;
  border-radius: 50%;
  flex-shrink: 0;
  margin-inline-end: 8px;
  --branch-color: var(--branch-light, #64748b);
  background: var(--branch-color);
  box-shadow: 0 0 0 2.5px color-mix(in srgb, var(--branch-color) 22%, transparent);
}

.v-theme--dark .branch-dot {
  --branch-color: var(--branch-dark);
}

.progress-cell { min-width: 100px; max-width: 160px; }

.projects-mobile-wrap {
  overflow: hidden;
  max-width: 100%;
}

.project-mobile-card {
  border-radius: 14px !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08) !important;
  background: rgb(var(--v-theme-surface)) !important;
  box-shadow: 0 2px 12px rgba(0, 0, 0, 0.04);
  transition: box-shadow 0.22s ease, transform 0.22s ease, border-color 0.22s ease;
  &:hover {
    box-shadow: 0 10px 28px -10px rgba(0, 0, 0, 0.12);
    border-color: rgba(var(--v-theme-primary), 0.2) !important;
    transform: translateY(-2px);
  }
}

.v-theme--dark .project-mobile-card:hover {
  box-shadow: 0 12px 32px -8px rgba(0, 0, 0, 0.5);
}

.project-mobile-title {
  font-size: 1.0625rem;
  line-height: 1.35;
  display: inline-block;
}

/* بلا d-flex: القاعدة العامة تحوّل justify-space-between إلى عمود على الموبايل */
.project-mobile-progress {
  display: flex;
  justify-content: space-between;
  margin-block-end: 4px;
}

.project-mobile-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
