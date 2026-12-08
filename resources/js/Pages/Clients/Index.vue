<script setup lang="ts">
import { useBreakpoints, useDebounceFn } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { useDialogStore } from '@/stores/dialogStore'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import ClientCreateDialog from '@/components/ClientCreateDialog.vue'
import ClientAddActionDialog from '@/components/ClientAddActionDialog.vue'
import ClientRowActions from '@/components/ClientRowActions.vue'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { telHref, whatsappHref } from '@/utils/phoneLinks'
import { type ListExportFormat, goListExport } from '@/utils/listExport'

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
      status?: string
      branch_id?: string | number
      government_entity?: string
      lead_status_id?: string | number
      qualified?: string | number
      sort?: string
      direction?: string
    }
    governmentEntityFilterOptions?: string[]
    lead_statuses?: Array<{ id: number; key: string; name: string; label: string; color: string | null; sort_order: number; is_default: boolean; is_active: boolean; clients_count?: number; sub_statuses?: Array<{ id: number; name: string }> }>
    branches?: Array<{ id: number; name: string }>
    branch_selection_locked?: boolean
    locked_branch_id?: number | null
    sales_users?: Array<{ id: number; name: string }>
    activity_types?: string[]
    loss_reasons?: string[]
    sources?: string[]
    priorities?: string[]
    /** صلاحيات من الباكند (مصدر الحقيقة — السوبر أدمن يأخذ true من السيرفر) */
    can?: {
      create?: boolean
      edit?: boolean
      delete?: boolean
      manage_lead_statuses?: boolean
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
  },
)

const { showConfirmDelete } = useDialog()

// ‎/leads/create يحوّل إلى ‎/leads?new=1
const createOpen = ref(Boolean(props.can?.create) && /[?&]new=1/.test(usePage().url))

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
  initials?: string
  sort_order?: number | null
  assigned_to?: number | null
  assignee?: { id: number; name: string } | null
  source?: string | null
  priority?: string | null
}

/** رقم العميل المعروض (1-based) — نفس الرقم في التصدير وسجل العملاء */
function clientNumber(row: unknown): number {
  return Number(getClient(row).sort_order ?? 0) + 1
}

const { canCreate, canEdit, canDelete } = useCrudCan(
  { create: 'clients.create', edit: 'clients.edit', delete: 'clients.delete' },
  () => props.can,
)

const headers = [
  { title: 'رقم العميل', key: 'client_number', sortable: true, width: '110px', minWidth: '110px', maxWidth: '110px', align: 'start' },
  { title: 'العميل', key: 'name', sortable: true, width: '200px', minWidth: '200px', align: 'start' },
  { title: 'الفرع', key: 'branch', sortable: false, width: '130px', minWidth: '130px', align: 'start' },
  { title: 'البريد الإلكتروني', key: 'email', sortable: true, minWidth: '200px', align: 'start' },
  { title: 'الهاتف', key: 'phone', sortable: false, minWidth: '170px', align: 'start' },
  { title: 'الحالة', key: 'status', sortable: true, width: '120px', minWidth: '120px', align: 'start' },
  { title: 'مرحلة المتابعة', key: 'lead_status', sortable: false, minWidth: '230px', align: 'start' },
  { title: 'الإجراءات', key: 'actions', sortable: false, width: '200px', minWidth: '200px', align: 'start' },
]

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

/** يُملأ عندما يطلب الخادم سبب الخسارة (حسب إعدادات إدارة العملاء). */
const lossPrompt = ref<{ id: number; leadStatusId: number } | null>(null)
const lossReason = ref<string | null>(null)

function setLeadStatus(id: number, leadStatusId: number, reason?: string) {
  router.patch(`/leads/${id}/lead-status`, { lead_status_id: leadStatusId, loss_reason: reason }, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => { lossPrompt.value = null },
    onError: (errors) => {
      if (errors.loss_reason && !reason) {
        lossReason.value = null
        lossPrompt.value = { id, leadStatusId }
      }
      else {
        dialogs.showAlert(errors.lead_status_id || errors.loss_reason, 'error')
      }
    },
  })
}
const qualifiedOnly = ref(!!props.filters?.qualified)
const segment = ref(props.filters?.segment || '')
const dialogs = useDialogStore()

async function toggleQualified(id: number, qualified: boolean) {
  const message = qualified ? 'إلغاء تأهيل هذا العميل؟' : 'تأكيد تأهيل هذا العميل؟'
  if (!await dialogs.showConfirm({ message, variant: qualified ? 'warning' : 'success' }))
    return
  router.visit(`/leads/${id}/qualify`, { method: qualified ? 'delete' : 'post', preserveScroll: true, preserveState: true })
}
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
const priorityOptions = computed(() => [{ title: 'كل الأولويات', value: '' }, ...props.priorities.map(name => ({ title: name, value: name }))])
const itemsPerPage = ref(props.clients?.per_page || 15)
const page = ref((props.clients?.current_page || 1) - 1)
const sortBy = ref()
const orderBy = ref()

watch(() => props.clients?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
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
    page: page.value + 1,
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
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  navigate({ page: oneBased })
}

function updateOptions(options: any) {
  if (options.sortBy?.length) {
    const key = options.sortBy[0]?.key
    // عمود «رقم العميل» يفرز على عمود sort_order الفعلي في القاعدة
    sortBy.value = key === 'client_number' ? 'sort_order' : key
    orderBy.value = options.sortBy[0]?.order
  }
  page.value = options.page
  itemsPerPage.value = options.itemsPerPage
  navigate({ page: options.page + 1, per_page: options.itemsPerPage })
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

function getClient(row: unknown): ClientRow {
  return row as ClientRow
}

async function deleteClient(clientId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا العميل؟ لا يمكن التراجع عن هذا الإجراء.'))
    router.delete(`/leads/${clientId}`, { preserveScroll: true, onSuccess: () => router.reload() })
}

function applyFilters() {
  navigate({ page: 1 })
}

const applyFiltersDebounced = useDebounceFn(applyFilters, 500)
const applyEntityFilterDebounced = useDebounceFn(applyFilters, 400)

watch([search, selectedStatus, selectedBranch, assignedTo, sourceFilter, priorityFilter, createdFilter], applyFiltersDebounced)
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
].filter(Boolean).length)
const showFilters = ref(panelFiltersCount.value > 0)
const selectedStatusLabel = computed(() => {
  const found = statusOptions.find(item => item.value === selectedStatus.value)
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
  router.get('/leads', { page: 1, per_page: itemsPerPage.value }, { preserveState: true, preserveScroll: true })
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

const emptyClientsDescription = computed(() =>
  hasClientsFilters.value
    ? 'لا يوجد عملاء يطابقون البحث أو حالة التصفية الحالية. جرّب مسح المرشحات أو توسيع معايير البحث.'
    : 'لم يتم إضافة أي عملاء بعد. أنشئ أول ملف عميل لتتبع التواصل والفواتير والمشاريع من مكان واحد.',
)

/** شرائح المتابعة — مصدر واحد لبطاقات المؤشرات والتبويبات */
const segmentCards = computed(() => [
  { key: 'no_action', label: 'بلا إجراء', icon: 'tabler-player-pause', color: 'warning' },
  { key: 'unassigned', label: 'غير معيّن', icon: 'tabler-user-question', color: 'info' },
  { key: 'overdue', label: 'متأخر', icon: 'tabler-clock-exclamation', color: 'error' },
  { key: 'no_contact', label: 'بلا تواصل', icon: 'tabler-phone-off', color: 'secondary' },
  { key: 'duplicates', label: 'مكررون', icon: 'tabler-copy', color: 'primary' },
].map(card => ({ ...card, ...props.overview.segments[card.key] })))

const segmentTabs = computed(() =>
  ['unassigned', 'overdue', 'no_contact', 'no_action', 'duplicates']
    .map(key => segmentCards.value.find(card => card.key === key)!),
)

const stageCards = computed(() => [
  { id: null as number | null, name: 'جميع العملاء', color: 'primary', icon: 'tabler-users', count: props.overview.total },
  ...activeLeadStatuses.value.map(s => ({
    id: s.id as number | null,
    name: s.label || s.name,
    color: s.color || 'secondary',
    icon: 'tabler-flag',
    count: props.overview.stages[s.id] ?? 0,
  })),
])

function percentOfTotal(count: number) {
  return props.overview.total ? Math.round((count / props.overview.total) * 100) : 0
}

const selectedStageCount = computed(() =>
  stageCards.value.find(card => card.id === leadStatusFilter.value)?.count ?? props.overview.total,
)

function setStage(id: number | null) {
  leadStatusFilter.value = id
  page.value = 0
  navigate({ page: 1 })
}

function setSegment(value: unknown) {
  segment.value = String(value || '')
  page.value = 0
  navigate({ page: 1 })
}

function toggleQualifiedOnly() {
  qualifiedOnly.value = !qualifiedOnly.value
  page.value = 0
  navigate({ page: 1 })
}
</script>

<template>
  <Head title="العملاء" />

  <div class="index-page-layout" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        title="إدارة العملاء"
        subtitle="عرض وإدارة قاعدة بيانات العملاء والشركات"
        icon="tabler-users"
      >
        <template #actions>
          <div class="d-flex gap-2 flex-wrap align-center clients-header-actions">
            <AppTextField
              v-model="search"
              placeholder="ابحث بالاسم، الشركة، أو البريد..."
              aria-label="بحث في العملاء"
              prepend-inner-icon="tabler-search"
              class="clients-header-search"
              hide-details
              clearable
            />
            <VBadge :model-value="panelFiltersCount > 0" :content="panelFiltersCount" color="error">
              <VBtn
                variant="tonal"
                color="white"
                class="header-btn"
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
                  variant="tonal"
                  color="white"
                  size="default"
                  class="header-btn"
                  prepend-icon="tabler-download"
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

    <VCard v-show="showFilters" id="clients-filter-panel" class="mb-4">
      <VCardText class="pa-3">
        <div class="clients-filter-row">
          <AppSelect v-model="selectedBranch" :items="branchOptions" aria-label="الفرع" density="compact" hide-details :disabled="props.branch_selection_locked" />
          <!-- VCombobox treats '' as a selected value and hides the placeholder, so pass null -->
          <AppCombobox :model-value="filterGovernmentEntity || null" :items="governmentEntityFilterOptions" aria-label="الجهة (الشركة)" placeholder="الجهة (الشركة)" density="compact" hide-details clearable @update:model-value="filterGovernmentEntity = $event ?? ''" />
          <AppSelect v-model="assignedTo" :items="props.sales_users" item-title="name" item-value="id" aria-label="المسؤول" placeholder="المسؤول" density="compact" hide-details clearable />
          <AppSelect v-model="sourceFilter" :items="props.sources" aria-label="المصدر" placeholder="المصدر" density="compact" hide-details clearable />
          <AppSelect v-model="priorityFilter" :items="priorityOptions" aria-label="الأولوية" density="compact" hide-details />
          <AppSelect v-model="createdFilter" :items="createdOptions" aria-label="تاريخ الإنشاء" density="compact" hide-details />
          <AppSelect :model-value="itemsPerPage" :items="perPageItems" aria-label="عدد الصفوف" density="compact" hide-details @update:model-value="updatePerPage" />
          <VBtn class="clients-filter-row__reset" variant="tonal" color="secondary" prepend-icon="tabler-filter-off" :disabled="!hasClientsFilters" @click="resetClientsFilters">
            مسح الفلاتر
          </VBtn>
        </div>
      </VCardText>
    </VCard>
    <div v-if="hasClientsFilters" class="active-filters-row mb-4">
      <span class="active-filters-label">الفلاتر المطبقة:</span>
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
    </div>

    <!-- مؤشرات المتابعة: النقر يطبّق الشريحة -->
    <div class="clients-kpi-grid mb-4">
      <VCard
        v-for="card in segmentCards"
        :key="card.key"
        tag="button"
        type="button"
        class="clients-pick-card pa-4"
        :class="{ 'clients-pick-card--active': segment === card.key }"
        :aria-pressed="segment === card.key"
        @click="setSegment(segment === card.key ? '' : card.key)"
      >
        <div class="d-flex align-center gap-3">
          <VAvatar :color="card.color" variant="tonal" size="42">
            <VIcon :icon="card.icon" size="22" />
          </VAvatar>
          <div>
            <div class="text-body-2 text-medium-emphasis">
              {{ card.label }}
            </div>
            <div class="text-h5 font-weight-bold">
              {{ card.count }}
            </div>
          </div>
        </div>
        <div class="text-caption mt-2" :class="card.trend > 0 ? 'text-error' : card.trend < 0 ? 'text-success' : 'text-medium-emphasis'">
          <bdi dir="ltr">{{ card.trend > 0 ? '+' : '' }}{{ card.trend }}%</bdi> مقابل الشهر السابق
        </div>
        <VSparkline :model-value="card.months" :color="card.color" :line-width="4" :height="50" smooth aria-hidden="true" />
      </VCard>
    </div>

    <!-- مراحل المتابعة -->
    <div class="d-flex align-center gap-3 mb-2">
      <span class="text-subtitle-2 font-weight-bold text-no-wrap">إجمالي العملاء: {{ props.overview.total }}</span>
      <VProgressLinear
        :model-value="percentOfTotal(selectedStageCount)"
        color="primary"
        height="4"
        rounded
        aria-label="نسبة المرحلة المحددة من الإجمالي"
      />
    </div>
    <div class="clients-stage-strip mb-4">
      <VCard
        v-for="card in stageCards"
        :key="card.id ?? 'all'"
        tag="button"
        type="button"
        class="clients-pick-card clients-stage-card pa-3"
        :class="{ 'clients-pick-card--active': leadStatusFilter === card.id }"
        :aria-pressed="leadStatusFilter === card.id"
        @click="setStage(card.id)"
      >
        <VAvatar :color="card.color" variant="tonal" size="34" class="mb-2">
          <VIcon :icon="card.icon" size="18" />
        </VAvatar>
        <div class="text-body-2 text-no-wrap">
          {{ card.name }}
        </div>
        <div class="text-h6 font-weight-bold">
          {{ card.count }}
        </div>
        <div class="text-caption text-medium-emphasis">
          {{ percentOfTotal(card.count) }}%
        </div>
      </VCard>
    </div>

    <!-- تبويبات الشرائح + فلاتر الحالة والتأهيل -->
    <div class="d-flex align-center gap-2">
      <VTabs :model-value="segment || 'all'" show-arrows class="flex-grow-1 min-w-0" @update:model-value="(v: unknown) => setSegment(v === 'all' ? '' : v)">
        <VTab value="all">
          كل العملاء ({{ props.overview.total }})
        </VTab>
        <VTab v-for="tab in segmentTabs" :key="tab.key" :value="tab.key">
          {{ tab.label }} ({{ tab.count }})
        </VTab>
      </VTabs>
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

    <!-- جدول العملاء: تمرير الصفحة مع عمود التطبيق فقط (نفس نمط صفحات القوائم الأخرى) -->
    <VCard class="glass-card table-wrapper-card clients-index-main-card v-card--table-scroll mt-4" variant="flat">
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
          >
            <VCardText class="pa-4">
              <div class="d-flex justify-space-between align-start gap-3 mb-3">
                <VAvatar
                  size="52"
                  :color="getStatusColor(getClient(row).status)"
                  variant="tonal"
                  class="font-weight-bold text-h6 flex-shrink-0"
                >
                  {{ getClient(row).initials || String(getClient(row).name || '').substring(0, 2).toUpperCase() }}
                </VAvatar>
                <div class="d-flex align-center gap-2 flex-shrink-0">
                  <span class="client-number-badge client-number-badge--sm">{{ clientNumber(row) }}</span>
                  <VChip
                    :color="getStatusColor(getClient(row).status)"
                    size="small"
                    class="font-weight-bold flex-shrink-0"
                    variant="elevated"
                  >
                    {{ getStatusLabel(getClient(row).status) }}
                  </VChip>
                  <VChip v-if="getClient(row).lead_status" size="small" variant="elevated" :color="getClient(row).lead_status?.color || undefined">
                    {{ getClient(row).lead_status?.name }}
                  </VChip>
                  <VChip v-if="getClient(row).is_qualified" size="small" color="success" variant="tonal">
                    مؤهل
                  </VChip>
                </div>
              </div>
              <Link
                :href="`/leads/${getClient(row).id}`"
                class="text-primary font-weight-bold text-h6 text-decoration-none client-mobile-name"
              >
                {{ getClient(row).name }}
              </Link>
              <p class="text-body-2 text-medium-emphasis mt-1 mb-0">
                {{ getClient(row).company || 'بدون شركة' }}
              </p>
              <div class="mt-2">
                <BranchChip :branch="getClient(row).branch" sm fallback="بدون فرع" />
              </div>
              <div class="d-flex align-center gap-2 mt-3 text-body-2">
                <VIcon icon="tabler-mail" size="18" class="opacity-50 flex-shrink-0" />
                <a
                  :href="`mailto:${getClient(row).email}`"
                  class="text-primary text-decoration-none text-truncate client-mobile-mail"
                >
                  {{ getClient(row).email }}
                </a>
              </div>
              <div class="d-flex align-center gap-2 mt-2 text-body-2 text-medium-emphasis">
                <VIcon icon="tabler-phone" size="18" class="opacity-50 flex-shrink-0" />
                <span>{{ getClient(row).phone || '—' }}</span>
              </div>
              <div class="d-flex flex-wrap gap-2 mt-4 pt-3 client-mobile-actions align-center">
                <ClientRowActions
                  :client="getClient(row)"
                  :can-edit="canEdit"
                  :can-delete="canDelete"
                  :sales-users="props.sales_users"
                  dense
                  @view="router.visit(`/leads/${getClient(row).id}`)"
                  @edit="router.visit(`/leads/${getClient(row).id}/edit`)"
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
            :model-value="page + 1"
            :length="clientsTotalPages"
            @update:model-value="goToClientsPage"
          />
        </div>
      </div>

      <VDataTableServer
        v-else
        v-model:items-per-page="itemsPerPage"
        v-model:page="page"
        :headers="headers"
        :items="clientsList"
        :items-length="totalClients"
        item-value="id"
        class="premium-table clients-index-data-table no-sticky-actions-col"
        @update:options="updateOptions"
      >
        <!-- رقم العميل: نفس رقم سجل العملاء المستخدم في التصدير -->
        <template #item.client_number="{ item: row }">
          <span class="client-number-badge">{{ clientNumber(row) }}</span>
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
              <span class="text-caption opacity-70 client-company-line">{{ getClient(row).company || 'بدون شركة' }}</span>
            </div>
          </div>
        </template>

        <!-- الفرع: شارة ملونة موحّدة على مستوى النظام -->
        <template #item.branch="{ item: row }">
          <BranchChip :branch="getClient(row).branch" />
        </template>

        <template #item.email="{ item: row }">
          <div class="d-flex align-center text-no-wrap">
            <VIcon
              icon="tabler-mail"
              size="16"
              class="me-2 opacity-50 flex-shrink-0"
            />
            <a
              :href="`mailto:${getClient(row).email}`"
              class="text-body-1 text-primary text-decoration-none hover-underline text-no-wrap"
            >
              {{ getClient(row).email }}
            </a>
          </div>
        </template>

        <template #item.phone="{ item: row }">
          <div class="d-flex align-center">
            <template v-if="getClient(row).phone">
              <VMenu location="bottom">
                <template #activator="{ props: menuProps }">
                  <VBtn
                    v-bind="menuProps"
                    size="small"
                    variant="text"
                    color="primary"
                    class="phone-actions-btn px-2"
                    append-icon="tabler-chevron-down"
                  >
                    <VIcon
                      icon="tabler-phone"
                      size="16"
                      class="me-1"
                    />
                    <span class="text-body-2 text-no-wrap">{{ getClient(row).phone }}</span>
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
            <span
              v-else
              class="text-body-1 text-medium-emphasis"
            >—</span>
          </div>
        </template>

        <template #item.status="{ item: row }">
          <VChip
            :color="getStatusColor(getClient(row).status)"
            size="small"
            class="status-chip font-weight-bold"
            variant="elevated"
          >
            {{ getStatusLabel(getClient(row).status) }}
          </VChip>
        </template>

        <template #item.lead_status="{ item: row }">
          <div class="d-flex align-center gap-2">
            <VSelect
              v-if="canEdit"
              :model-value="getClient(row).lead_status_id"
              :items="activeLeadStatuses"
              item-title="label"
              item-value="id"
              density="compact"
              variant="outlined"
              hide-details
              placeholder="—"
              style="min-inline-size: 150px"
              @update:model-value="(v: number) => setLeadStatus(getClient(row).id, v)"
            />
            <VChip v-else-if="getClient(row).lead_status" size="small" variant="elevated" :color="getClient(row).lead_status?.color || undefined">
              {{ getClient(row).lead_status?.name }}
            </VChip>
            <VChip v-if="getClient(row).is_qualified" size="small" color="success" variant="tonal" :closable="canEdit" close-label="إلغاء التأهيل" @click:close="toggleQualified(getClient(row).id, true)">
              مؤهل
            </VChip>
            <VBtn v-else-if="canEdit" size="x-small" variant="tonal" color="success" @click="toggleQualified(getClient(row).id, false)">
              تأهيل
            </VBtn>
          </div>
        </template>

        <template #item.actions="{ item: row }">
          <div class="actions-cell d-flex align-center justify-end">
            <ClientRowActions
              :client="getClient(row)"
              :can-edit="canEdit"
              :can-delete="canDelete"
              :sales-users="props.sales_users"
              @view="router.visit(`/leads/${getClient(row).id}`)"
              @edit="router.visit(`/leads/${getClient(row).id}/edit`)"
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
              :model-value="page + 1"
              :length="clientsTotalPages"
              @update:model-value="goToClientsPage"
            />
          </div>
        </template>
      </VDataTableServer>
    </VCard>
    <ClientCreateDialog
      v-if="createOpen"
      :branches="branches"
      :lead_statuses="lead_statuses.filter(s => s.is_active)"
      :sales_users="sales_users"
      :crm_options="{ lead_source: sources, priority: priorities, loss_reason: loss_reasons }"
      :branch_selection_locked="branch_selection_locked"
      :locked_branch_id="locked_branch_id"
      @close="createOpen = false"
    />

    <VDialog :model-value="!!lossPrompt" max-width="460" @update:model-value="lossPrompt = null">
      <VCard title="سبب الخسارة">
        <VCardText>
          <AppCombobox v-model="lossReason" :items="props.loss_reasons" label="سبب الخسارة *" />
        </VCardText>
        <VCardActions>
          <VBtn color="primary" variant="elevated" :disabled="!lossReason?.trim()" @click="setLeadStatus(lossPrompt!.id, lossPrompt!.leadStatusId, lossReason!)">
            حفظ
          </VBtn>
          <VSpacer />
          <VBtn variant="text" @click="lossPrompt = null">
            إلغاء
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
      :users="props.sales_users"
    />
  </div>
</template>

<style scoped>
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

.clients-kpi-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 0.75rem;
}

.clients-stage-strip {
  display: flex;
  gap: 0.75rem;
  overflow-x: auto;
  padding-block: 4px 8px;
}

.clients-stage-card {
  flex: 0 0 auto;
  min-width: 130px;
}

.clients-pick-card {
  text-align: start;
  border: 1px solid rgba(var(--v-border-color), 0.2);
  cursor: pointer;
}

.clients-pick-card:focus-visible,
.clients-pick-card--active {
  border-color: rgb(var(--v-theme-primary));
  box-shadow: 0 0 0 2px rgba(var(--v-theme-primary), 0.35) !important;
}

/* شارة رقم العميل: نفس أسلوب كود الملف في صفحة الملفات */
.client-number-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 44px;
  padding: 4px 11px;
  font-size: 0.8rem;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  letter-spacing: 0.02em;
  background: rgba(var(--v-theme-primary), 0.1);
  color: rgb(var(--v-theme-primary));
  border-radius: 8px;
  white-space: nowrap;
  border: 1px solid rgba(var(--v-theme-primary), 0.18);
}

.client-number-badge--sm {
  min-width: 36px;
  padding: 2px 8px;
  font-size: 0.72rem;
  border-radius: 6px;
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
.client-mobile-mail {
  min-width: 0;
}
.client-mobile-actions {
  border-top: 1px solid rgba(var(--v-border-color), 0.35);
  padding-top: 0.2rem;
}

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
  text-align: start !important;
  vertical-align: middle;
  box-sizing: border-box;
}

.clients-index-main-card :deep(.v-data-table thead th) {
  background: rgb(var(--v-theme-grey-100));
  font-weight: 700;
  color: rgba(var(--v-theme-on-surface), 0.78);
  white-space: nowrap;
}

/* العنوان يبدأ من نفس حافة البيانات (الثيم العام يوسّطه ويعكسه في RTL) */
.clients-index-main-card :deep(.clients-index-data-table.v-data-table > .v-table__wrapper > table thead tr th .v-data-table-header__content) {
  flex-direction: row;
  justify-content: flex-start !important;
}

/* no-sticky-actions-col يجعل خلفية آخر عنوان شفافة */
.clients-index-main-card :deep(.clients-index-data-table.v-data-table > .v-table__wrapper > table thead tr th:last-child) {
  background: rgb(var(--v-theme-grey-100)) !important;
}

.clients-index-main-card :deep(.v-data-table tbody tr) {
  transition: background-color 0.2s ease;
}

.clients-index-main-card :deep(.v-data-table tbody tr:hover td:not(:nth-child(1)):not(:nth-child(2)):not(:last-child)) {
  background: rgba(var(--v-theme-primary), 0.045);
}

/*
 * تثبيت عمودي رقم العميل + الاسم عند التمرير الأفقي (بداية الجدول منطقياً).
 * خلفية صلبة حتى لا يظهر المحتوى المتحرك من تحتها.
 */
.clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(1)),
.clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(1)),
.clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(2)),
.clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(2)) {
  position: sticky;
  background-clip: padding-box !important;
  background-origin: padding-box !important;
  isolation: isolate;
}

.clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(1)),
.clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(1)) {
  inset-inline-start: 0;
  width: 110px;
  min-width: 110px;
  max-width: 110px;
}

.clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(2)),
.clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(2)) {
  inset-inline-start: 110px;
  width: 200px;
  min-width: 200px;
  max-width: 200px;
}

.clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(1)) {
  z-index: 81;
  background: rgb(var(--v-theme-grey-100)) !important;
}

.clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(2)) {
  z-index: 82;
  background: rgb(var(--v-theme-grey-100)) !important;
  /* LTR: sticky على اليسار → الظل يمين على المحتوى المتحرك */
  box-shadow: 8px 0 14px -10px rgba(0, 0, 0, 0.18);
}

.clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(1)) {
  z-index: 71;
  background: rgb(var(--v-theme-surface)) !important;
}

.clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(2)) {
  z-index: 72;
  background: rgb(var(--v-theme-surface)) !important;
  box-shadow: 8px 0 14px -10px rgba(0, 0, 0, 0.18);
}

.clients-index-main-card :deep(.clients-index-data-table tbody tr:nth-child(even) td:nth-child(1)),
.clients-index-main-card :deep(.clients-index-data-table tbody tr:nth-child(even) td:nth-child(2)) {
  background: rgb(var(--v-theme-grey-50)) !important;
}

.clients-index-main-card :deep(.clients-index-data-table tbody tr:hover td:nth-child(1)),
.clients-index-main-card :deep(.clients-index-data-table tbody tr:hover td:nth-child(2)) {
  background: rgb(var(--v-theme-grey-50)) !important;
}

/* RTL: sticky على اليمين → الظل يسار على المحتوى المتحرك */
[dir="rtl"] .clients-index-main-card :deep(.clients-index-data-table thead th:nth-child(2)),
[dir="rtl"] .clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(2)) {
  box-shadow: -8px 0 14px -10px rgba(0, 0, 0, 0.18);
}

.v-theme--dark .clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(1)),
.v-theme--dark .clients-index-main-card :deep(.clients-index-data-table tbody td:nth-child(2)) {
  background: rgb(var(--v-theme-surface)) !important;
}

.v-theme--dark .clients-index-main-card :deep(.clients-index-data-table tbody tr:nth-child(even) td:nth-child(1)),
.v-theme--dark .clients-index-main-card :deep(.clients-index-data-table tbody tr:nth-child(even) td:nth-child(2)),
.v-theme--dark .clients-index-main-card :deep(.clients-index-data-table tbody tr:hover td:nth-child(1)),
.v-theme--dark .clients-index-main-card :deep(.clients-index-data-table tbody tr:hover td:nth-child(2)) {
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
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
  align-items: center;
  gap: 0.75rem;
}

.clients-header-search {
  inline-size: 220px;
}

/* !important: الثيم الفاتح يفرض خلفية شبه شفافة على .v-field فتختفي الخانة فوق الهيدر الغامق */
.clients-header-search :deep(.v-field) {
  background: rgb(var(--v-theme-surface)) !important;
}

@media (max-width: 959px) {
  .clients-header-actions {
    width: 100%;
  }

  .clients-header-actions > .clients-header-search {
    flex-basis: 100%;
  }

  .clients-header-actions > * {
    flex: 1 1 calc(50% - 0.5rem);
    min-width: 0;
  }

  .clients-header-actions :deep(.v-btn) {
    width: 100%;
  }

  .active-filters-row {
    margin-block-end: 0.85rem !important;
  }

  .client-mobile-card {
    border-radius: 16px !important;
    border-color: rgba(var(--v-border-color), 0.24) !important;
  }

  .client-mobile-actions > * {
    flex: 1 1 calc(50% - 0.5rem);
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

  .client-mobile-card :deep(.v-btn) {
    width: 100%;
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

  .client-mobile-actions > * {
    flex-basis: 100%;
  }
}
</style>
