<script setup lang="ts">
import { useBreakpoints, useDebounceFn } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { useDialogStore } from '@/stores/dialogStore'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import ClientCreateDialog from '@/components/ClientCreateDialog.vue'
import type { ClientForm } from '@/utils/clientForm'
import ClientAddActionDialog from '@/components/ClientAddActionDialog.vue'
import ClientRowActions from '@/components/ClientRowActions.vue'
import AssigneePicker from '@/components/AssigneePicker.vue'
import { assigneeIds, assigneePayload } from '@/utils/assignees'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { normalizePhoneDigits, telHref, whatsappHref } from '@/utils/phoneLinks'
import { type ListExportFormat, goListExport } from '@/utils/listExport'
import { formatDateTimeSmart } from '@/utils/date'

const props = withDefaults(
  defineProps<{
    clients: any
    stats: {
      total_clients: number
      active_clients: number
      inactive_clients: number
      prospect_clients: number
    }
    overview: {
      total: number
      stages: Record<string, number>
      segments: Record<string, { count: number; months: number[]; trend: number }>
    }
    filters: {
      segment?: string
      assigned_to?: string | number
      source?: string
      priority?: string
      created?: string
      search?: string
      potential?: string
      status?: string
      branch_id?: string | number
      government_entity?: string
      lead_status_id?: string | number
      qualified?: string | number
      area?: string
      stage?: string
      sort?: string
      direction?: string
    }
    governmentEntityFilterOptions?: string[]
    lead_statuses?: Array<{ id: number; key: string; name: string; label: string; color: string | null; sort_order: number; is_default: boolean; is_active: boolean; clients_count?: number; sub_statuses?: Array<{ id: number; name: string }> }>
    branches?: Array<{ id: number; name: string }>
    branch_selection_locked?: boolean
    locked_branch_id?: number | null
    sales_users?: Array<{ id: number; name: string }>
    default_assignee_id?: number | null
    edit_form?: any
    client_form: ClientForm
    activity_types?: string[]
    loss_reasons?: string[]
    sources?: string[]
    priorities?: string[]
    stage_options?: Array<{ title: string; value: string }>
    unit_types?: string[]
    unit_finishings?: string[]
    areas?: string[]
    /** صلاحيات من الباكند (مصدر الحقيقة — السوبر أدمن يأخذ true من السيرفر) */
    can?: {
      create?: boolean
      edit?: boolean
      delete?: boolean
      manage_lead_statuses?: boolean
      assign?: boolean
      helpers?: boolean
    }
  }>(),
  {
    can: () => ({ create: false, edit: false, delete: false }),
    governmentEntityFilterOptions: () => [],
    lead_statuses: () => [],
    sales_users: () => [],
    activity_types: () => [],
    loss_reasons: () => [],
    sources: () => [],
    priorities: () => [],
    stage_options: () => [],
    unit_types: () => [],
    unit_finishings: () => [],
  },
)

const { showConfirmDelete } = useDialog()

// ‎/leads/create يحوّل إلى ‎/leads?new=1
const createOpen = ref(Boolean(props.can?.create) && /[?&]new=1/.test(usePage().url))

function openEdit(id: number) {
  router.reload({ data: { edit: id }, only: ['edit_form'] })
}

/** توحيد breakpoint مع السايدبار والشريط السفلي (920px) */
const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

interface ClientRow {
  id: number
  name: string
  company?: string
  email: string
  phone?: string
  branch?: { id: number; name: string } | null
  status: string
  lead_status_id?: number | null
  lead_status?: { id: number; name: string; color: string | null } | null
  is_qualified?: boolean
  signed?: boolean
  initials?: string
  sort_order?: number | null
  assigned_to?: number | null
  assignee?: { id: number; name: string } | null
  helper_ids?: number[]
  source?: string | null
  priority?: string | null
  unit_type?: string | null
  unit_location?: string | null
  unit_finishing?: string | null
  unit_area?: string | null
  notes?: string | null
  follow_up_at?: string | null
  workflow_stage_label?: string | null
  visit_at?: string | null
}

const { canCreate, canEdit, canDelete } = useCrudCan(
  { create: 'clients.create', edit: 'clients.edit', delete: 'clients.delete' },
  () => props.can,
)
// نفس شرط الخادم على مسار الإسناد
const canAssign = computed(() => !!props.can?.assign)

const sourceLabel = (source?: string | null) => source === 'حملة' ? 'حملات إعلانية' : source

// ‎/leads?import=1 (من لوحة العملاء) يفتح نافذة الرفع مباشرة
const importOpen = ref(Boolean(props.can?.create) && /[?&]import=1/.test(usePage().url))
const importForm = useForm<{ file: File | null }>({ file: null })
const importResult = ref<{ created: number; merged: number; errors: string[] } | null>(null)

function openImport() {
  importForm.reset()
  importForm.clearErrors()
  importResult.value = null
  importOpen.value = true
}

function importClients() {
  importForm.post('/leads/import', {
    forceFormData: true,
    preserveScroll: true,
    preserveState: true,
    onSuccess: (response) => {
      importResult.value = (response.props.flash as any)?.import_result ?? null
      importForm.reset()
    },
  })
}

const fieldLabel = (key: string) => props.client_form.fields.find(f => f.key === key)!.label

const headers = [
  { title: 'العميل', key: 'name', sortable: true, width: '220px', minWidth: '220px', align: 'start' },
  { title: 'المرحلة', key: 'workflow_stage', sortable: false, width: '150px', minWidth: '150px', align: 'start' },
  { title: fieldLabel('unit_type'), key: 'unit_type', sortable: false, minWidth: '120px', align: 'start' },
  { title: fieldLabel('unit_location'), key: 'unit_location', sortable: false, minWidth: '160px', align: 'start' },
  { title: fieldLabel('unit_finishing'), key: 'unit_finishing', sortable: false, minWidth: '140px', align: 'start' },
  { title: fieldLabel('unit_area'), key: 'unit_area', sortable: false, minWidth: '140px', align: 'start' },
  { title: 'المسؤول', key: 'responsible', sortable: false, minWidth: '140px', align: 'start' },
  { title: 'المصدر', key: 'source', sortable: false, minWidth: '130px', align: 'start' },
  { title: 'الملاحظات', key: 'notes', sortable: false, minWidth: '220px', align: 'start' },
  { title: 'الإجراءات', key: 'actions', sortable: false, width: '200px', minWidth: '200px', align: 'start' },
]

const selectedIds = ref<number[]>([])
const clearSelection = () => { selectedIds.value = [] }

// كل نتائج الفلاتر الحالية عبر كل الصفحات
const selectingAll = ref(false)
function selectAllClients() {
  selectingAll.value = true
  router.reload({
    only: ['all_ids'],
    onSuccess: (p) => { selectedIds.value = p.props.all_ids as number[] },
    onFinish: () => { selectingAll.value = false },
  })
}

function bulkAssign(userIds: number[], mode: 'all' | 'distribute') {
  const assignment = mode === 'distribute' && userIds.length > 1 ? { user_ids: userIds, mode } : assigneePayload(userIds)
  router.patch('/leads/bulk/assign', { ids: selectedIds.value, ...assignment }, { preserveScroll: true, preserveState: true, onSuccess: clearSelection })
}

async function bulkDelete() {
  if (await showConfirmDelete(`هل أنت متأكد من حذف ${selectedIds.value.length} عميل؟ لا يمكن التراجع عن هذا الإجراء.`))
    router.delete('/leads/bulk', { data: { ids: selectedIds.value }, preserveScroll: true, preserveState: true, onSuccess: clearSelection })
}

const actionDialogOpen = ref(false)
const actionClient = ref<ClientRow | null>(null)
const actionInitialType = ref<string | null>(null)
const actionAutoDial = ref(false)
// الصف المحدّث بعد إعادة تحميل Inertia (إسناد من داخل اللوحة)
const actionRow = computed<ClientRow | null>(() =>
  (clientsList.value as ClientRow[]).find(c => c.id === actionClient.value?.id) ?? actionClient.value,
)

const actionStatuses = computed(() =>
  (props.lead_statuses || []).map(s => ({
    id: s.id,
    key: s.key,
    name: s.name,
    label: s.label || s.name,
    sub_statuses: s.sub_statuses,
  })),
)

function resolveActivityType(preferred?: string | null) {
  const types = props.activity_types || []
  if (preferred && types.includes(preferred))
    return preferred
  const callLike = types.find(t => /اتصال|مكالمة|call|phone|هاتف/i.test(t))
  return callLike || types[0] || preferred || null
}

function openAddAction(client: ClientRow, opts?: { initialType?: string; autoDial?: boolean }) {
  actionClient.value = client
  actionInitialType.value = resolveActivityType(
    opts?.autoDial ? (opts.initialType ?? 'اتصال') : (opts?.initialType ?? null),
  )
  actionAutoDial.value = !!opts?.autoDial
  actionDialogOpen.value = true
}

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const leadStatusFilter = ref(props.filters?.lead_status_id ? Number(props.filters.lead_status_id) : null)
const activeLeadStatuses = computed(() => props.lead_statuses.filter(s => s.is_active))

const qualifiedOnly = ref(!!props.filters?.qualified)
const segment = ref(props.filters?.segment || '')
const filterGovernmentEntity = ref(props.filters?.government_entity || '')
const selectedBranch = ref(
  props.locked_branch_id
  ?? (props.filters?.branch_id ? Number(props.filters.branch_id) : null),
)
const assignedTo = ref(props.filters?.assigned_to ? Number(props.filters.assigned_to) : null)
const sourceFilter = ref<string | null>(props.filters?.source || null)
const priorityFilter = ref(props.filters?.priority || '')
const createdFilter = ref(props.filters?.created || '')
const createdOptions = [
  { title: 'كل التواريخ', value: '' },
  { title: 'اليوم', value: 'today' },
  { title: 'آخر 7 أيام', value: 'week' },
  { title: 'هذا الشهر', value: 'month' },
  { title: 'الشهر السابق', value: 'last_month' },
]
const areaFilter = ref<string | null>(props.filters?.area || null)
const stageFilter = ref(props.filters?.stage || '')
const stageOptions = [
  { title: 'كل المراحل', value: '' },
  ...(props.stage_options ?? []),
  { title: 'مكتمل', value: 'done' },
]
const stageLabel = computed(() => stageFilter.value ? stageOptions.find(o => o.value === stageFilter.value)?.title : '')
const priorityOptions = computed(() => [{ title: 'كل الأولويات', value: '' }, ...props.priorities.map(name => ({ title: name, value: name }))])
const itemsPerPage = ref(props.clients?.per_page || 15)
const page = ref(props.clients?.current_page || 1)
const sortBy = ref()
const orderBy = ref()

watch(() => props.clients?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage
})

watch(() => props.clients?.per_page, (newPerPage) => {
  if (newPerPage)
    itemsPerPage.value = newPerPage
})

const clientsList = computed(() => props.clients?.data ?? [])
const totalClients = computed(() => props.clients?.total ?? 0)
const clientsTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalClients.value / per))
})

/** معاملات الاستعلام الموحدة لكل التنقلات والتصدير — مصدر واحد للحقيقة */
function buildQuery(overrides: Record<string, unknown> = {}) {
  return {
    potential: props.filters.potential || undefined,
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    lead_status_id: leadStatusFilter.value || undefined,
    qualified: qualifiedOnly.value ? 1 : undefined,
    segment: segment.value || undefined,
    branch_id: selectedBranch.value || undefined,
    government_entity: filterGovernmentEntity.value?.trim() || undefined,
    assigned_to: assignedTo.value || undefined,
    source: sourceFilter.value || undefined,
    priority: priorityFilter.value || undefined,
    created: createdFilter.value || undefined,
    area: areaFilter.value || undefined,
    stage: stageFilter.value || undefined,
    page: page.value,
    per_page: itemsPerPage.value,
    sort: sortBy.value,
    direction: orderBy.value,
    ...overrides,
  }
}

function navigate(overrides: Record<string, unknown> = {}) {
  router.get('/leads', buildQuery(overrides), { preserveState: true, preserveScroll: true })
}

function goToClientsPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value)
    return
  page.value = oneBased
  navigate({ page: oneBased })
}

function updateOptions(options: any) {
  if (options.sortBy?.length) {
    sortBy.value = options.sortBy[0]?.key
    orderBy.value = options.sortBy[0]?.order
  }
  page.value = options.page
  itemsPerPage.value = options.itemsPerPage
  navigate({ page: options.page, per_page: options.itemsPerPage })
}

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'نشط', value: 'active' },
  { title: 'غير نشط', value: 'inactive' },
  { title: 'قيد المراجعة', value: 'pending' },
  { title: 'عميل محتمل', value: 'prospect' },
]

const quickStatusFilters = [
  { title: 'الكل', value: '', icon: 'tabler-layout-grid', color: 'secondary' },
  { title: 'نشط', value: 'active', icon: 'tabler-user-check', color: 'success' },
  { title: 'غير نشط', value: 'inactive', icon: 'tabler-user-x', color: 'error' },
  { title: 'قيد المراجعة', value: 'pending', icon: 'tabler-user-pause', color: 'warning' },
  { title: 'محتمل', value: 'prospect', icon: 'tabler-user-star', color: 'info' },
]

const branchOptions = computed(() => [
  { title: 'كل الفروع', value: null as number | null },
  ...((props.branches || []).map(branch => ({
    title: branch.name,
    value: branch.id,
  }))),
])

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    active: 'success',
    inactive: 'error',
    pending: 'warning',
    prospect: 'info',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    active: 'نشط',
    inactive: 'غير نشط',
    pending: 'قيد المراجعة',
    prospect: 'عميل محتمل',
  }
  return labels[status] || 'غير محدد'
}

function formatFollowUp(value: string) {
  return new Date(value).toLocaleString('ar-EG', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })
}

function assignClient(clientId: number, userIds: number[]) {
  router.patch(`/leads/${clientId}/assign`, assigneePayload(userIds), { preserveScroll: true, preserveState: true })
}

function getClient(row: unknown): ClientRow {
  return row as ClientRow
}

// الضغط في أي مكان بالصف أو الكارت يفتح التفاصيل، عدا الأزرار والروابط والتحديد
function openClient(event: Event, id: number) {
  if ((event.target as Element).closest('a, button, input, label, .v-selection-control, td:has(.v-selection-control), td:has(.actions-cell)') || window.getSelection()?.toString())
    return
  router.visit(`/leads/${id}`)
}

async function deleteClient(clientId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا العميل؟ لا يمكن التراجع عن هذا الإجراء.'))
    router.delete(`/leads/${clientId}`, { preserveScroll: true, onSuccess: () => router.reload() })
}

// تغيير البحث أو الفلاتر يلغي التحديد حتى لا تُنفَّذ عملية على صفوف مخفية
watch(() => JSON.stringify(buildQuery({ page: 0, per_page: 0, sort: 0, direction: 0 })), clearSelection)

function applyFilters() {
  navigate({ page: 1 })
}

const applyFiltersDebounced = useDebounceFn(applyFilters, 500)
const applyEntityFilterDebounced = useDebounceFn(applyFilters, 400)

watch([search, selectedStatus, selectedBranch, assignedTo, sourceFilter, priorityFilter, createdFilter, areaFilter, stageFilter], applyFiltersDebounced)
watch(filterGovernmentEntity, applyEntityFilterDebounced)

watch(
  () => props.filters,
  (f) => {
    filterGovernmentEntity.value = (f?.government_entity as string) || ''
  },
  { deep: true },
)

const perPageItems = [
  { value: 5, title: '5 صف' },
  { value: 15, title: '15 صف' },
  { value: 25, title: '25 صف' },
  { value: 50, title: '50 صف' },
  { value: 100, title: '100 صف' },
]

function updatePerPage(val: number) {
  itemsPerPage.value = val
  navigate({ page: 1, per_page: val })
}

function exportClients(format: ListExportFormat) {
  goListExport('/leads/export', format, buildQuery({ page: undefined, per_page: undefined }))
}

const hasClientsFilters = computed(() =>
  !!(
    String(search.value || '').trim()
    || selectedStatus.value
    || selectedBranch.value
    || leadStatusFilter.value
    || segment.value
    || qualifiedOnly.value
    || panelFiltersCount.value
  ),
)
const panelFiltersCount = computed(() => [
  !props.branch_selection_locked && selectedBranch.value,
  String(filterGovernmentEntity.value || '').trim(),
  assignedTo.value,
  sourceFilter.value,
  priorityFilter.value,
  createdFilter.value,
  areaFilter.value,
  stageFilter.value,
].filter(Boolean).length)
const showFilters = ref(panelFiltersCount.value > 0)
const selectedStatusLabel = computed(() => {
  const found = statusOptions.find(item => item.value && item.value === selectedStatus.value)
  return found?.title || ''
})
const selectedBranchLabel = computed(() => {
  const found = branchOptions.value.find(item => item.value === selectedBranch.value)
  return selectedBranch.value ? found?.title || '' : ''
})
const assignedLabel = computed(() => props.sales_users.find(u => u.id === assignedTo.value)?.name || '')
const createdLabel = computed(() => createdFilter.value ? createdOptions.find(o => o.value === createdFilter.value)?.title : '')

function resetClientsFilters() {
  search.value = ''
  selectedStatus.value = ''
  filterGovernmentEntity.value = ''
  qualifiedOnly.value = false
  leadStatusFilter.value = null
  segment.value = ''
  selectedBranch.value = props.locked_branch_id ?? null
  assignedTo.value = null
  sourceFilter.value = null
  priorityFilter.value = ''
  createdFilter.value = ''
  areaFilter.value = null
  stageFilter.value = ''
  router.get('/leads', { potential: props.filters.potential || undefined, page: 1, per_page: itemsPerPage.value }, { preserveState: true, preserveScroll: true })
}

function setQuickStatus(value: string) {
  // النقر على الحالة المفعّلة مرة أخرى يلغيها (toggle)
  selectedStatus.value = selectedStatus.value === value && value !== '' ? '' : value
}

function clearSearchFilter() {
  search.value = ''
}

function clearStatusFilter() {
  selectedStatus.value = ''
}

function clearBranchFilter() {
  selectedBranch.value = props.locked_branch_id ?? null
}

function clearEntityFilter() {
  filterGovernmentEntity.value = ''
}

const isPotential = String(props.filters.potential ?? '') === '1'

const emptyClientsDescription = computed(() =>
  hasClientsFilters.value
    ? 'لا يوجد عملاء يطابقون البحث أو حالة التصفية الحالية. جرّب مسح المرشحات أو توسيع معايير البحث.'
    : 'لم يتم إضافة أي عملاء بعد. أنشئ أول ملف عميل لتتبع التواصل والفواتير والمشاريع من مكان واحد.',
)

/** شرائح المتابعة */
const segmentTabs = computed(() =>
  [
    { key: '', label: 'كل العملاء' },
    { key: 'unassigned', label: 'غير معيّن' },
    { key: 'overdue', label: 'متأخر' },
    { key: 'no_contact', label: 'بلا تواصل' },
    { key: 'no_action', label: 'بلا إجراء' },
    { key: 'duplicates', label: 'مكررون' },
  ].map(tab => ({ ...tab, count: tab.key ? props.overview.segments[tab.key].count : props.overview.total })),
)

const stageCards = computed(() => [
  { id: null as number | null, name: 'جميع العملاء', color: 'primary', count: props.overview.total },
  ...activeLeadStatuses.value.map(s => ({
    id: s.id as number | null,
    name: s.label || s.name,
    color: s.color || 'secondary',
    count: props.overview.stages[s.id] ?? 0,
  })),
])

function setStage(id: number | null) {
  leadStatusFilter.value = id
  page.value = 1
  navigate({ page: 1 })
}

function setSegment(value: unknown) {
  segment.value = String(value || '')
  page.value = 1
  navigate({ page: 1 })
}

function toggleQualifiedOnly() {
  qualifiedOnly.value = !qualifiedOnly.value
  page.value = 1
  navigate({ page: 1 })
}
</script>

<template>
  <Head :title="isPotential ? 'عميل محتمل' : 'العملاء'" />

  <div class="index-page-layout" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        :title="isPotential ? 'العملاء المحتملين' : 'إدارة العملاء'"
        icon="tabler-users"
      >
        <template #actions>
          <div class="d-flex gap-2 flex-wrap align-center clients-header-actions">
            <VBtn
              v-if="canCreate"
              variant="tonal"
              color="white"
              size="default"
              class="header-btn"
              prepend-icon="tabler-upload"
              @click="openImport"
            >
              رفع Excel
            </VBtn>
            <VBtn
              v-if="canCreate"
              color="white"
              prepend-icon="tabler-plus"
              size="default"
              class="header-btn primary-btn-light"
              @click="createOpen = true"
            >
              إضافة عميل
            </VBtn>
          </div>
        </template>
      </AppPageHeader>
    </div>

    <!-- جدول العملاء: تمرير الصفحة مع عمود التطبيق فقط (نفس نمط صفحات القوائم الأخرى) -->
    <VCard class="glass-card table-wrapper-card clients-index-main-card v-card--table-scroll" variant="flat">
      <!-- شريط الجدول: العنوان ثم البحث والفلاتر فوق الجدول مباشرة -->
      <div class="d-flex flex-wrap align-center gap-3 pa-3">
        <div class="d-flex align-center gap-2 me-auto">
          <VIcon icon="tabler-table" color="primary" />
          <h2 class="text-h6 font-weight-bold mb-0">
            قائمة العملاء
          </h2>
        </div>
            <AppTextField
              v-model="search"
              placeholder="ابحث بالاسم، الشركة، أو البريد..."
              aria-label="بحث في العملاء"
              prepend-inner-icon="tabler-search"
              density="compact"
              class="clients-toolbar-search"
              hide-details
              clearable
            />
            <VBadge :model-value="panelFiltersCount > 0" :content="panelFiltersCount" color="error">
              <VBtn
                variant="tonal"
                color="secondary"
                prepend-icon="tabler-filter"
                :aria-expanded="showFilters"
                aria-controls="clients-filter-panel"
                @click="showFilters = !showFilters"
              >
                فلاتر
              </VBtn>
            </VBadge>
            <VMenu>
              <template #activator="{ props: menuProps }">
                <VBtn
                  v-bind="menuProps"
                  variant="outlined"
                  color="secondary"
                  prepend-icon="tabler-download"
                  append-icon="tabler-chevron-down"
                >
                  تصدير
                </VBtn>
              </template>
              <VList density="compact">
                <VListItem @click="exportClients('pdf')">
                  <template #prepend>
                    <VIcon icon="tabler-file-type-pdf" color="error" class="me-2" />
                  </template>
                  <VListItemTitle>تصدير PDF</VListItemTitle>
                </VListItem>
                <VListItem @click="exportClients('excel')">
                  <template #prepend>
                    <VIcon icon="tabler-file-spreadsheet" color="success" class="me-2" />
                  </template>
                  <VListItemTitle>تصدير Excel</VListItemTitle>
                </VListItem>
                <VListItem @click="exportClients('csv')">
                  <template #prepend>
                    <VIcon icon="tabler-file-type-csv" color="primary" class="me-2" />
                  </template>
                  <VListItemTitle>تصدير CSV</VListItemTitle>
                </VListItem>
                <VListItem @click="exportClients('print')">
                  <template #prepend>
                    <VIcon icon="tabler-printer" color="secondary" class="me-2" />
                  </template>
                  <VListItemTitle>طباعة</VListItemTitle>
                </VListItem>
              </VList>
            </VMenu>
      </div>
      <VDivider />
      <div v-show="showFilters" id="clients-filter-panel">
        <div class="pa-3">
          <div class="clients-filter-row">
            <AppSelect v-model="selectedBranch" :items="branchOptions" aria-label="الفرع" density="compact" hide-details :disabled="props.branch_selection_locked" />
            <!-- VCombobox treats '' as a selected value and hides the placeholder, so pass null -->
            <AppCombobox :model-value="filterGovernmentEntity || null" :items="governmentEntityFilterOptions" aria-label="الجهة (الشركة)" placeholder="كل الجهات" density="compact" hide-details clearable @update:model-value="filterGovernmentEntity = $event ?? ''" />
            <AppSelect v-model="assignedTo" :items="props.sales_users" item-title="name" item-value="id" aria-label="المسؤول" placeholder="كل المسؤولين" density="compact" hide-details clearable />
            <AppSelect v-model="sourceFilter" :items="props.sources" aria-label="المصدر" placeholder="كل المصادر" density="compact" hide-details clearable />
            <AppSelect v-model="priorityFilter" :items="priorityOptions" aria-label="الأولوية" density="compact" hide-details />
            <AppSelect v-model="createdFilter" :items="createdOptions" aria-label="تاريخ الإنشاء" density="compact" hide-details />
            <AppSelect v-model="areaFilter" :items="props.areas ?? []" aria-label="المنطقة" placeholder="كل المناطق" density="compact" hide-details clearable />
            <AppSelect v-model="stageFilter" :items="stageOptions" aria-label="المرحلة" density="compact" hide-details />
            <AppSelect :model-value="itemsPerPage" :items="perPageItems" aria-label="عدد الصفوف" density="compact" hide-details @update:model-value="updatePerPage" />
            <VBtn class="clients-filter-row__reset" variant="tonal" color="secondary" prepend-icon="tabler-filter-off" :disabled="!hasClientsFilters" @click="resetClientsFilters">
              مسح الفلاتر
            </VBtn>
          </div>
        </div>
        <VDivider />
      </div>
      <div v-if="hasClientsFilters" class="active-filters-row px-3 pt-3">
        <span class="active-filters-label">الفلاتر المطبقة:</span>
        <VChip v-if="segment" size="small" closable color="primary" variant="tonal" prepend-icon="tabler-filter" @click:close="setSegment('')">
          المتابعة: {{ segmentTabs.find(tab => tab.key === segment)?.label }}
        </VChip>
        <VChip
          v-if="String(search || '').trim()"
          size="small"
          closable
          color="primary"
          variant="tonal"
          prepend-icon="tabler-search"
          @click:close="clearSearchFilter"
        >
          بحث: {{ search }}
        </VChip>
        <VChip
          v-if="selectedStatusLabel"
          size="small"
          closable
          color="secondary"
          variant="tonal"
          prepend-icon="tabler-filter"
          @click:close="clearStatusFilter"
        >
          الحالة: {{ selectedStatusLabel }}
        </VChip>
        <VChip
          v-if="selectedBranchLabel"
          size="small"
          closable
          color="info"
          variant="tonal"
          prepend-icon="tabler-building"
          @click:close="clearBranchFilter"
        >
          الفرع: {{ selectedBranchLabel }}
        </VChip>
        <VChip
          v-if="String(filterGovernmentEntity || '').trim()"
          size="small"
          closable
          color="deep-purple"
          variant="tonal"
          prepend-icon="tabler-building-community"
          @click:close="clearEntityFilter"
        >
          الجهة: {{ filterGovernmentEntity }}
        </VChip>
        <VChip v-if="assignedLabel" size="small" closable variant="tonal" prepend-icon="tabler-user" @click:close="assignedTo = null">
          المسؤول: {{ assignedLabel }}
        </VChip>
        <VChip v-if="sourceFilter" size="small" closable variant="tonal" prepend-icon="tabler-speakerphone" @click:close="sourceFilter = null">
          المصدر: {{ sourceFilter }}
        </VChip>
        <VChip v-if="priorityFilter" size="small" closable variant="tonal" prepend-icon="tabler-flag" @click:close="priorityFilter = ''">
          الأولوية: {{ priorityFilter }}
        </VChip>
        <VChip v-if="createdLabel" size="small" closable variant="tonal" prepend-icon="tabler-calendar" @click:close="createdFilter = ''">
          تاريخ الإنشاء: {{ createdLabel }}
        </VChip>
        <VChip v-if="areaFilter" size="small" closable variant="tonal" prepend-icon="tabler-map-pin" @click:close="areaFilter = null">
          المنطقة: {{ areaFilter }}
        </VChip>
        <VChip v-if="stageLabel" size="small" closable variant="tonal" prepend-icon="tabler-route" @click:close="stageFilter = ''">
          المرحلة: {{ stageLabel }}
        </VChip>
      </div>

      <!-- مراحل المتابعة -->
      <div class="d-flex flex-wrap align-center gap-2 pa-3">
        <VChip
          v-for="card in stageCards"
          :key="card.id ?? 'all'"
          :color="card.color"
          :variant="leadStatusFilter === card.id ? 'flat' : 'tonal'"
          :aria-pressed="leadStatusFilter === card.id"
          @click="setStage(card.id)"
        >
          {{ card.name }} ({{ card.count }})
        </VChip>
      </div>

      <!-- تبويبات الشرائح + فلاتر الحالة والتأهيل -->
      <VDivider />
      <div class="d-flex flex-wrap align-center gap-2 pa-3">
        <VChip
          v-for="tab in segmentTabs"
          :key="tab.key"
          color="primary"
          :variant="segment === tab.key ? 'flat' : 'outlined'"
          :prepend-icon="segment === tab.key ? 'tabler-check' : undefined"
          :aria-pressed="segment === tab.key"
          @click="setSegment(tab.key)"
        >
          {{ tab.label }} ({{ tab.count }})
        </VChip>
        <VSpacer />
        <div v-if="!showMobileCards && selectedIds.length" class="d-flex flex-wrap align-center gap-2">
          <span class="text-body-2 font-weight-bold">محدد: {{ selectedIds.length }}</span>
          <VBtn v-if="selectedIds.length < Math.min(totalClients, 500)" size="small" variant="tonal" prepend-icon="tabler-checks" :loading="selectingAll" @click="selectAllClients">
            تحديد كل العملاء ({{ Math.min(totalClients, 500) }})
          </VBtn>
          <VMenu v-if="canAssign" :close-on-content-click="false">
            <template #activator="{ props: menuProps }">
              <VBtn v-bind="menuProps" size="small" variant="tonal" prepend-icon="tabler-user-plus">
                تعيين مسؤول
              </VBtn>
            </template>
            <template #default="{ isActive }">
              <AssigneePicker bulk :users="props.sales_users ?? []" :model-value="[]" @save="(ids, mode) => { isActive.value = false; bulkAssign(ids, mode) }" />
            </template>
          </VMenu>
          <VBtn v-if="canDelete" size="small" variant="tonal" color="error" prepend-icon="tabler-trash" @click="bulkDelete">
            حذف
          </VBtn>
          <VBtn size="small" variant="text" color="secondary" @click="clearSelection">
            إلغاء التحديد
          </VBtn>
        </div>
        <VMenu>
          <template #activator="{ props: menuProps }">
            <VBtn v-bind="menuProps" :variant="selectedStatus || qualifiedOnly ? 'tonal' : 'text'" append-icon="tabler-chevron-down">
              المزيد
            </VBtn>
          </template>
          <VList density="compact" min-width="200">
            <VListItem
              v-for="item in quickStatusFilters"
              :key="item.value || 'all'"
              :prepend-icon="item.icon"
              :title="item.title"
              :active="selectedStatus === item.value"
              @click="setQuickStatus(item.value)"
            />
            <VDivider />
            <VListItem prepend-icon="tabler-rosette-discount-check" title="المؤهلين فقط" :active="qualifiedOnly" @click="toggleQualifiedOnly" />
          </VList>
        </VMenu>
      </div>
      <VDivider />

      <!-- موبايل/تابلت: بطاقات بدل الجدول -->
      <div
        v-if="showMobileCards"
        class="clients-mobile-wrap pa-4 pa-md-6 pt-4"
      >
        <div
          v-if="clientsList.length"
          class="clients-mobile-stack"
          role="list"
          aria-label="قائمة العملاء"
        >
          <VCard
            v-for="row in clientsList"
            :key="getClient(row).id"
            class="client-mobile-card mb-3"
            variant="outlined"
            elevation="0"
            role="listitem"
            @click="(event: Event) => openClient(event, getClient(row).id)"
          >
            <VCardText class="pa-4">
              <div class="d-flex justify-space-between align-start gap-3">
                <div class="min-w-0">
                  <Link
                    :href="`/leads/${getClient(row).id}`"
                    class="text-high-emphasis font-weight-bold text-h6 text-decoration-none client-mobile-name"
                  >
                    {{ getClient(row).name }}
                  </Link>
                  <div v-if="getClient(row).phone" class="d-flex align-center gap-2 mt-1 text-body-2 text-medium-emphasis">
                    <span v-if="normalizePhoneDigits(getClient(row).phone)?.startsWith('20')" class="flag-eg" role="img" aria-label="مصر" />
                    <bdi dir="ltr">{{ getClient(row).phone }}</bdi>
                  </div>
                </div>
                <span v-if="!getClient(row).assigned_to" class="d-flex align-center gap-1 flex-shrink-0 text-body-2 text-warning">
                  <VIcon icon="tabler-point-filled" size="16" /> غير مسند
                </span>
              </div>
              <div class="d-flex flex-wrap gap-2 mt-3">
                <VChip variant="tonal" color="info" class="font-weight-bold">
                  {{ getClient(row).lead_status?.name || getStatusLabel(getClient(row).status) }}
                </VChip>
                <VChip v-if="getClient(row).workflow_stage_label" variant="tonal" color="primary" prepend-icon="tabler-route">
                  {{ getClient(row).workflow_stage_label }}
                </VChip>
                <VChip v-if="getClient(row).visit_at" variant="tonal" color="warning" prepend-icon="tabler-calendar-event">
                  المعاينة: {{ formatDateTimeSmart(getClient(row).visit_at) }}
                </VChip>
                <VChip v-if="getClient(row).priority" variant="tonal" color="warning" prepend-icon="tabler-antenna-bars-3">
                  {{ getClient(row).priority }}
                </VChip>
                <VChip v-if="getClient(row).is_qualified" variant="tonal" color="success">
                  مؤهل
                </VChip>
              </div>

              <VMenu location="bottom" :disabled="!canAssign" :close-on-content-click="false">
                <template #activator="{ props: menuProps }">
                  <button v-bind="menuProps" type="button" class="client-mobile-box mt-3">
                    <VIcon icon="tabler-user" size="20" class="opacity-70" />
                    <span class="text-medium-emphasis">المسؤول</span>
                    <span class="font-weight-bold text-truncate">{{ getClient(row).assignee?.name || 'غير معيّن' }}<template v-if="getClient(row).helper_ids?.length"> <bdi dir="ltr">+{{ getClient(row).helper_ids!.length }}</bdi></template></span>
                    <VIcon v-if="canAssign" icon="tabler-chevron-left" size="20" class="ms-auto opacity-70" />
                  </button>
                </template>
                <template #default="{ isActive }">
                  <AssigneePicker
                    :users="props.sales_users ?? []"
                    :model-value="assigneeIds(getClient(row).assigned_to, getClient(row).helper_ids)"
                    @save="(ids) => { isActive.value = false; assignClient(getClient(row).id, ids) }"
                  />
                </template>
              </VMenu>

              <div v-if="getClient(row).source" class="text-body-2 text-medium-emphasis mt-3">
                {{ sourceLabel(getClient(row).source) }}
              </div>

              <div class="client-mobile-box mt-2">
                <span class="text-medium-emphasis">التالي</span>
                <VIcon :icon="getClient(row).follow_up_at ? 'tabler-calendar-event' : 'tabler-alert-circle'" size="18" :color="getClient(row).follow_up_at ? 'primary' : 'warning'" />
                <span>{{ getClient(row).follow_up_at ? formatFollowUp(getClient(row).follow_up_at!) : '—' }}</span>
              </div>

              <div class="mt-3 pt-3 client-mobile-actions">
                <ClientRowActions
                  :client="getClient(row)"
                  :can-edit="canEdit"
                  :can-delete="canDelete"
                  dense
                  @view="router.visit(`/leads/${getClient(row).id}`)"
                  @edit="openEdit(getClient(row).id)"
                  @delete="deleteClient(getClient(row).id)"
                  @add-action="(opts) => openAddAction(getClient(row), opts)"
                />
              </div>
            </VCardText>
          </VCard>
        </div>
        <DsEmptyState
          v-else
          compact
          title="لا يوجد عملاء"
          :description="emptyClientsDescription"
          icon="tabler-users-group"
        >
          <VBtn
            v-if="hasClientsFilters"
            variant="tonal"
            color="secondary"
            @click="resetClientsFilters"
          >
            مسح المرشحات
          </VBtn>
          <VBtn
            v-else-if="canCreate"
            color="primary"
            prepend-icon="tabler-plus"
            @click="createOpen = true"
          >
            إضافة عميل
          </VBtn>
        </DsEmptyState>
        <div
          v-if="clientsList.length && clientsTotalPages > 1"
          class="d-flex justify-center pt-3 pb-2"
        >
          <CrmPagination
            :model-value="page"
            :length="clientsTotalPages"
            @update:model-value="goToClientsPage"
          />
        </div>
      </div>

      <template v-else>
      <VDataTableServer
        v-model:items-per-page="itemsPerPage"
        v-model:page="page"
        :headers="headers"
        :items="clientsList"
        :items-length="totalClients"
        item-value="id"
        v-model="selectedIds"
        show-select
        class="premium-table clients-index-data-table"
        @update:options="updateOptions"
        @click:row="(event: Event, { item }: { item: unknown }) => openClient(event, getClient(item).id)"
      >
        <!-- بدون حالة «−» عند التحديد الجزئي: المربع يتعلّم فقط لو كل صفوف الصفحة محددة -->
        <template #header.data-table-select="{ allSelected, selectAll }">
          <VCheckboxBtn :model-value="allSelected" @update:model-value="selectAll(!allSelected)" />
        </template>
        <template #item.name="{ item: row }">
          <div class="d-flex align-center gap-2 py-2 client-name-cell">
            <VAvatar
              size="32"
              :color="getStatusColor(getClient(row).status)"
              variant="tonal"
              class="font-weight-bold flex-shrink-0 text-caption"
            >
              {{ getClient(row).initials || String(getClient(row).name || '').substring(0, 2).toUpperCase() }}
            </VAvatar>
            <div class="d-flex flex-column client-name-text">
              <Link
                :href="`/leads/${getClient(row).id}`"
                class="text-primary font-weight-bold text-body-2 text-decoration-none hover-underline client-name-link"
                :title="getClient(row).name"
              >
                {{ getClient(row).name }}
              </Link>
              <VChip v-if="getClient(row).signed" color="success" size="x-small" class="align-self-start">تم التعاقد</VChip>
              <span class="text-caption opacity-70 client-company-line">{{ getClient(row).company || 'بدون شركة' }}</span>
              <template v-if="getClient(row).phone">
                <VMenu location="bottom">
                  <template #activator="{ props: menuProps }">
                    <VBtn
                      v-bind="menuProps"
                      size="x-small"
                      variant="text"
                      color="primary"
                      class="phone-actions-btn px-1 align-self-start"
                      append-icon="tabler-chevron-down"
                    >
                      <VIcon
                        icon="tabler-phone"
                        size="16"
                        class="me-1"
                      />
                      <bdi dir="ltr" class="text-body-2 text-no-wrap">{{ getClient(row).phone }}</bdi>
                    </VBtn>
                  </template>
                  <VList density="compact" min-width="180">
                    <VListItem
                      v-if="telHref(getClient(row).phone)"
                      prepend-icon="tabler-phone"
                      title="اتصال"
                      :href="telHref(getClient(row).phone)!"
                    />
                    <VListItem
                      v-if="whatsappHref(getClient(row).phone)"
                      prepend-icon="tabler-brand-whatsapp"
                      title="واتساب"
                      :href="whatsappHref(getClient(row).phone)!"
                      target="_blank"
                      rel="noopener"
                    />
                    <VListItem
                      v-if="canEdit"
                      prepend-icon="tabler-plus"
                      title="تسجيل إجراء"
                      @click="openAddAction(getClient(row), { initialType: 'اتصال' })"
                    />
                  </VList>
                </VMenu>
              </template>
            </div>
          </div>
        </template>

        <template #item.workflow_stage="{ item: row }">
          <div>{{ getClient(row).workflow_stage_label ?? '—' }}</div>
          <div v-if="getClient(row).visit_at" class="text-caption text-primary">
            المعاينة: {{ formatDateTimeSmart(getClient(row).visit_at) }}
          </div>
        </template>

        <template #item.responsible="{ item: row }">
          {{ row.assignee?.name ?? '—' }}
          <bdi v-if="getClient(row).helper_ids?.length" dir="ltr" class="text-medium-emphasis">+{{ getClient(row).helper_ids!.length }}</bdi>
        </template>

        <template #item.source="{ item: row }">
          {{ sourceLabel(getClient(row).source) }}
        </template>

        <template #item.notes="{ item: row }">
          <div class="text-truncate" style="max-inline-size: 240px" :title="getClient(row).notes || undefined">
            {{ getClient(row).notes || '—' }}
          </div>
        </template>

        <template #item.actions="{ item: row }">
          <div class="actions-cell d-flex align-center justify-center">
            <ClientRowActions
              :client="getClient(row)"
              :can-edit="canEdit"
              :can-delete="canDelete"
              :sales-users="props.sales_users"
              :can-assign="canAssign"
              @view="router.visit(`/leads/${getClient(row).id}`)"
              @edit="openEdit(getClient(row).id)"
              @delete="deleteClient(getClient(row).id)"
              @add-action="(opts) => openAddAction(getClient(row), opts)"
            />
          </div>
        </template>

        <template #no-data>
          <DsEmptyState
            compact
            title="لا يوجد عملاء"
            :description="emptyClientsDescription"
            icon="tabler-users-group"
          >
            <VBtn
              v-if="hasClientsFilters"
              variant="tonal"
              color="secondary"
              class="premium-btn"
              @click="resetClientsFilters"
            >
              مسح مرشحات البحث
            </VBtn>
            <VBtn
              v-if="canCreate"
              color="primary"
              class="premium-btn shadow-primary"
              prepend-icon="tabler-plus"
              @click="createOpen = true"
            >
              إضافة عميل جديد
            </VBtn>
          </DsEmptyState>
        </template>

        <template #bottom>
          <div
            v-if="clientsTotalPages > 1"
            class="d-flex justify-center pa-4"
          >
            <CrmPagination
              :model-value="page"
              :length="clientsTotalPages"
              @update:model-value="goToClientsPage"
            />
          </div>
        </template>
      </VDataTableServer>
      </template>
    </VCard>
    <ClientCreateDialog
      v-if="createOpen"
      :client_form="client_form"
      :branches="branches"
      :lead_statuses="lead_statuses.filter(s => s.is_active)"
      :sales_users="sales_users"
      :crm_options="{ lead_source: sources, priority: priorities, loss_reason: loss_reasons, unit_type: unit_types, unit_finishing: unit_finishings }"
      :branch_selection_locked="branch_selection_locked"
      :locked_branch_id="locked_branch_id"
      :default_assignee_id="default_assignee_id"
      :can_helpers="!!can?.helpers"
      @close="createOpen = false"
    />

    <ClientCreateDialog v-if="edit_form" :key="edit_form.client.id" v-bind="edit_form" />

    <VDialog v-model="importOpen" max-width="560" :persistent="importForm.processing">
      <VCard title="رفع ملف Excel">
        <VCardText>
          <VBtn variant="tonal" size="small" prepend-icon="tabler-download" href="/leads/import/template" class="mb-4">
            تحميل النموذج
          </VBtn>
          <!-- المفتاح يفرغ حقل الملف بعد كل رفع -->
          <VFileInput
            :key="importResult ? 'done' : 'new'"
            label="ملف العملاء"
            accept=".xlsx,.xls,.csv"
            :error-messages="importForm.errors.file"
            @update:model-value="(v: File | File[] | null) => importForm.file = Array.isArray(v) ? v[0] ?? null : v"
          />
          <div v-if="importResult" role="status" class="mt-4">
            <VAlert type="success" variant="tonal" density="compact">
              تم استيراد {{ importResult.created }} عميل، ودمج {{ importResult.merged }} مكرر
            </VAlert>
            <VAlert v-if="importResult.errors.length" type="warning" variant="tonal" density="compact" class="mt-2">
              <div style="max-block-size: 220px; overflow-y: auto">
                <div v-for="(error, i) in importResult.errors" :key="i">
                  {{ error }}
                </div>
              </div>
            </VAlert>
          </div>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" :disabled="importForm.processing" @click="importOpen = false">
            إغلاق
          </VBtn>
          <VBtn color="primary" variant="flat" :disabled="!importForm.file" :loading="importForm.processing" @click="importClients">
            استيراد
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <ClientAddActionDialog
      v-if="actionRow"
      v-model="actionDialogOpen"
      :client-id="actionRow.id"
      :client-name="actionRow.name"
      :client-phone="actionRow.phone"
      :statuses="actionStatuses"
      :activity-types="props.activity_types"
      :loss-reasons="props.loss_reasons"
      :current-status-id="actionRow.lead_status_id"
      :initial-type="actionInitialType"
      :auto-dial="actionAutoDial"
      :client-status="actionRow.status"
      :source="actionRow.source"
      :priority="actionRow.priority"
      :sources="props.sources"
      :priorities="props.priorities"
      :assigned-to="actionRow.assigned_to"
      :helper-ids="actionRow.helper_ids"
      :users="props.sales_users"
      :can-assign="canAssign"
    />
  </div>
</template>

<style scoped>
.clients-index-data-table :deep(tbody tr),
.client-mobile-card {
  cursor: pointer;
}

.client-name-link {
  font-weight: 600;
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
  transition: color 0.2s ease;
}

.client-name-link:hover {
  color: rgba(var(--v-theme-primary), 0.85);
  text-decoration: underline;
}

.email-link {
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
  font-size: 0.875rem;
}

.email-link:hover {
  text-decoration: underline;
}

.actions-cell {
  opacity: 0.85;
}

.clients-mobile-wrap {
  max-width: 100%;
}

.clients-mobile-stack {
  display: grid;
  gap: 0.9rem;
}

.client-mobile-card {
  border-radius: 18px !important;
  border-color: rgba(var(--v-border-color), 0.2) !important;
  background: linear-gradient(180deg, rgba(var(--v-theme-surface), 1) 0%, rgba(var(--v-theme-surface), 0.96) 100%);
  box-shadow: 0 10px 28px rgba(var(--v-theme-on-surface), 0.05);
  transition: transform 0.2s ease, box-shadow 0.2s ease;
  &:hover {
    transform: translateY(-2px);
    box-shadow: 0 12px 30px rgba(var(--v-theme-on-surface), 0.08);
  }
}
.client-mobile-name {
  word-break: break-word;
  line-height: 1.45;
}
.client-mobile-box {
  display: flex;
  align-items: center;
  gap: 8px;
  width: 100%;
  min-height: 48px;
  padding: 8px 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 14px;
  text-align: start;
}
.client-mobile-actions {
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.flag-eg {
  width: 20px;
  height: 14px;
  border-radius: 3px;
  background: radial-gradient(circle, #c09300 2px, transparent 2.5px), linear-gradient(#ce1126 33%, #fff 33% 66%, #000 66%);
}

/* لون الهوية مُفتَّح في الوضع الداكن، والزر أبيض */
:global(html.dark-brand-fix .v-theme--dark .primary-btn-light) { color: rgb(var(--v-theme-on-primary)) !important; }
.primary-btn-light {
  color: rgb(var(--v-theme-primary)) !important;
}

.active-filters-row {
  display: flex;
  align-items: center;
  gap: 0.45rem;
  flex-wrap: wrap;
  border: 1px dashed rgba(var(--v-theme-primary), 0.32);
  border-radius: 14px;
  padding: 0.55rem 0.65rem;
  background: rgba(var(--v-theme-primary), 0.035);
}

.active-filters-row :deep(.v-chip) {
  max-width: 100%;
}

.active-filters-label {
  font-size: 0.76rem;
  font-weight: 700;
  color: rgba(var(--v-theme-on-surface), 0.72);
}

/* الجدول يتبع ارتفاع المحتوى؛ التمرير العمودي على `.v3-main-frame` فقط */
.clients-index-main-card {
  overflow: visible !important;
  width: 100%;
}
.clients-index-main-card :deep(.clients-index-data-table.v-data-table-server),
.clients-index-main-card :deep(.clients-index-data-table .v-data-table__wrapper) {
  height: auto !important;
  max-height: none !important;
}
.clients-index-main-card :deep(.clients-index-data-table .v-table__wrapper) {
  max-height: none !important;
  overflow-x: auto !important;
  overflow-y: visible !important;
}

.clients-index-main-card :deep(.clients-index-data-table table) {
  width: max-content;
  min-width: 100%;
  border-collapse: separate;
  border-spacing: 0;
}

.clients-index-main-card :deep(.v-data-table thead th),
.clients-index-main-card :deep(.v-data-table tbody td) {
  vertical-align: middle;
  box-sizing: border-box;
}

.clients-index-main-card :deep(.v-data-table thead th) {
  background: rgb(var(--v-theme-grey-100));
  font-weight: 700;
  color: rgba(var(--v-theme-on-surface), 0.78);
  white-space: nowrap;
}

.clients-index-main-card :deep(.v-data-table tbody tr) {
  transition: background-color 0.2s ease;
}

.clients-index-main-card :deep(.v-data-table tbody tr:hover td:not(:nth-child(-n+3)):not(:last-child)) {
  background: rgba(var(--v-theme-primary), 0.045);
}

/*
 * تثبيت أعمدة الاختيار + المرحلة + الاسم عند التمرير الأفقي (بداية الجدول منطقياً).
 * خلفية صلبة حتى لا يظهر المحتوى المتحرك من تحتها.
 */
.clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(1)),
.clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(1)),
.clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(n+2):nth-child(-n+3)),
.clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(n+2):nth-child(-n+3)) {
  position: sticky;
  background-clip: padding-box !important;
  background-origin: padding-box !important;
  isolation: isolate;
}

.clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(1)),
.clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(1)) {
  inset-inline-start: 0;
  width: 48px;
  min-width: 48px;
  max-width: 48px;
  padding-inline: 8px !important;
}

.clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(2)),
.clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(2)) {
  inset-inline-start: 48px;
  width: 220px;
  min-width: 220px;
  max-width: 220px;
}

.clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(3)),
.clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(3)) {
  inset-inline-start: 268px;
  width: 150px;
  min-width: 150px;
  max-width: 150px;
}

.clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(1)) {
  z-index: 81;
  background: rgb(var(--v-theme-grey-100)) !important;
}

.clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(n+2):nth-child(-n+3)) {
  z-index: 82;
  background: rgb(var(--v-theme-grey-100)) !important;
  /* LTR: sticky على اليسار → الظل يمين على المحتوى المتحرك */
  box-shadow: 8px 0 14px -10px rgba(0, 0, 0, 0.18);
}

.clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(1)) {
  z-index: 71;
  background: rgb(var(--v-theme-surface)) !important;
}

.clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(n+2):nth-child(-n+3)) {
  z-index: 72;
  background: rgb(var(--v-theme-surface)) !important;
  box-shadow: 8px 0 14px -10px rgba(0, 0, 0, 0.18);
}

.clients-index-main-card :deep(.clients-index-data-table tbody tr:nth-child(even) td:nth-child(1)),
.clients-index-main-card :deep(.clients-index-data-table tbody tr:nth-child(even) td:nth-child(n+2):nth-child(-n+3)) {
  background: rgb(var(--v-theme-grey-50)) !important;
}

.clients-index-main-card :deep(.clients-index-data-table tbody tr:hover td:nth-child(1)),
.clients-index-main-card :deep(.clients-index-data-table tbody tr:hover td:nth-child(n+2):nth-child(-n+3)) {
  background: rgb(var(--v-theme-grey-50)) !important;
}

/* RTL: sticky على اليمين → الظل يسار على المحتوى المتحرك */
[dir="rtl"] .clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(n+2):nth-child(-n+3)),
[dir="rtl"] .clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(n+2):nth-child(-n+3)) {
  box-shadow: -8px 0 14px -10px rgba(0, 0, 0, 0.18);
}

.v-theme--dark .clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(1)),
.v-theme--dark .clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(n+2):nth-child(-n+3)) {
  background: rgb(var(--v-theme-surface)) !important;
}

.v-theme--dark .clients-index-main-card :deep(.clients-index-data-table tbody tr:nth-child(even) td:nth-child(1)),
.v-theme--dark .clients-index-main-card :deep(.clients-index-data-table tbody tr:nth-child(even) td:nth-child(n+2):nth-child(-n+3)),
.v-theme--dark .clients-index-main-card :deep(.clients-index-data-table tbody tr:hover td:nth-child(1)),
.v-theme--dark .clients-index-main-card :deep(.clients-index-data-table tbody tr:hover td:nth-child(n+2):nth-child(-n+3)) {
  background: color-mix(in srgb, rgb(var(--v-theme-surface)) 88%, rgb(var(--v-theme-primary)) 12%) !important;
}

/* الاسم والشركة في سطر واحد لكل منهما؛ الطويل يُقص بـ … */
.clients-index-main-card :deep(.client-name-cell) {
  white-space: nowrap;
}

.clients-index-main-card :deep(.client-name-text) {
  white-space: nowrap;
  min-width: 0;
}

.clients-index-main-card :deep(.client-name-link),
.clients-index-main-card :deep(.client-company-line) {
  display: block;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.clients-index-main-card :deep(.status-chip) {
  min-inline-size: 92px;
  justify-content: center;
}

/* grid وليس سطرًا واحدًا: لكل قائمة Vuetify حد أدنى 128px فتتداخل عند ضيق الشاشة */
.clients-filter-row {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(190px, calc(50% - 0.375rem)), 1fr));
  align-items: center;
  gap: 0.75rem;
}

/* Empty filters read as "كل ..." in the same ink as the chosen ones */
.clients-filter-row :deep(input::placeholder) {
  color: rgba(var(--v-theme-on-surface), var(--v-high-emphasis-opacity)) !important;
  opacity: 1 !important;
}

.page-header-wrapper :deep(.app-page-header__actions) {
  align-self: center;
}

.clients-toolbar-search {
  flex: 0 1 320px;
}

@media (max-width: 959px) {
  .page-header-wrapper :deep(.app-page-header__actions),
  .clients-header-actions {
    width: 100%;
  }

  .clients-header-actions > * {
    flex: 1 1 calc(50% - 0.5rem);
    min-width: 0;
  }

  .clients-header-actions :deep(.v-btn) {
    width: 100%;
  }

  .clients-toolbar-search {
    flex-basis: 100%;
  }

  .active-filters-row {
    margin-block-end: 0.85rem !important;
  }

  .client-mobile-card {
    border-radius: 16px !important;
    border-color: rgba(var(--v-border-color), 0.24) !important;
  }
}

@media (max-width: 600px) {
  .active-filters-row {
    flex-direction: column;
    align-items: stretch;
    padding: 0.52rem;
    gap: 0.38rem;
  }

  .active-filters-label {
    font-size: 0.74rem;
  }

  .clients-mobile-wrap {
    padding-inline: 0.85rem !important;
  }

  .client-mobile-card :deep(.v-card-text) {
    padding: 1rem !important;
  }
}

@media (max-width: 420px) {
  .active-filters-row {
    align-items: stretch;
  }

  .active-filters-row :deep(.v-chip) {
    max-width: 100%;
    width: 100%;
    justify-content: space-between;
  }
}
</style>
