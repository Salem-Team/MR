<script setup lang="ts">
import { useDialogStore } from '@/stores/dialogStore'
import { useBreakpoints, useDebounceFn } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import LeadStatusesDialog from '@/components/LeadStatusesDialog.vue'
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
    filters: {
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
  },
)

const { showConfirmDelete } = useDialog()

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
  { title: 'العميل', key: 'name', sortable: true, minWidth: '260px', align: 'start' },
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
  const callLike = types.find(t => /اتصال|call|phone|هاتف/i.test(t))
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
// ?manage=stages من صفحة الإعدادات يفتح نافذة المراحل مباشرة
const showLeadStatuses = ref(typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('manage') === 'stages')
const activeLeadStatuses = computed(() => props.lead_statuses.filter(s => s.is_active))

/** يُملأ عندما يطلب الخادم سبب الخسارة (حسب إعدادات إدارة العملاء). */
const lossPrompt = ref<{ id: number; leadStatusId: number } | null>(null)
const lossReason = ref<string | null>(null)

function setLeadStatus(id: number, leadStatusId: number, reason?: string) {
  router.patch(`/clients/${id}/lead-status`, { lead_status_id: leadStatusId, loss_reason: reason }, {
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
const dialogs = useDialogStore()

async function toggleQualified(id: number, qualified: boolean) {
  const message = qualified ? 'إلغاء تأهيل هذا العميل؟' : 'تأكيد تأهيل هذا العميل؟'
  if (!await dialogs.showConfirm({ message, variant: qualified ? 'warning' : 'success' }))
    return
  router.visit(`/clients/${id}/qualify`, { method: qualified ? 'delete' : 'post', preserveScroll: true, preserveState: true })
}
const filterGovernmentEntity = ref(props.filters?.government_entity || '')
const selectedBranch = ref(
  props.locked_branch_id
  ?? (props.filters?.branch_id ? Number(props.filters.branch_id) : null),
)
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
    branch_id: selectedBranch.value || undefined,
    government_entity: filterGovernmentEntity.value?.trim() || undefined,
    page: page.value + 1,
    per_page: itemsPerPage.value,
    sort: sortBy.value,
    direction: orderBy.value,
    ...overrides,
  }
}

function navigate(overrides: Record<string, unknown> = {}) {
  router.get('/clients', buildQuery(overrides), { preserveState: true, preserveScroll: true })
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
    router.delete(`/clients/${clientId}`, { preserveScroll: true, onSuccess: () => router.reload() })
}

function applyFilters() {
  navigate({ page: 1 })
}

const applyFiltersDebounced = useDebounceFn(applyFilters, 500)
const applyEntityFilterDebounced = useDebounceFn(applyFilters, 400)

watch([search, selectedStatus, selectedBranch], applyFiltersDebounced)
watch(filterGovernmentEntity, applyEntityFilterDebounced)

watch(
  () => props.filters,
  (f) => {
    filterGovernmentEntity.value = (f?.government_entity as string) || ''
  },
  { deep: true },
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
  navigate({ page: 1, per_page: val })
}

function exportClients(format: ListExportFormat) {
  goListExport('/clients/export', format, buildQuery({ page: undefined, per_page: undefined }))
}

const hasClientsFilters = computed(() =>
  !!(
    String(search.value || '').trim()
    || selectedStatus.value
    || selectedBranch.value
    || String(filterGovernmentEntity.value || '').trim()
  ),
)
const activeFiltersCount = computed(() => {
  let count = 0
  if (String(search.value || '').trim())
    count += 1
  if (selectedStatus.value)
    count += 1
  if (selectedBranch.value !== null && selectedBranch.value !== undefined)
    count += 1
  if (String(filterGovernmentEntity.value || '').trim())
    count += 1
  return count
})
const selectedStatusLabel = computed(() => {
  const found = statusOptions.find(item => item.value === selectedStatus.value)
  return found?.title || ''
})
const selectedBranchLabel = computed(() => {
  const found = branchOptions.value.find(item => item.value === selectedBranch.value)
  return found?.title || ''
})

function resetClientsFilters() {
  search.value = ''
  selectedStatus.value = ''
  filterGovernmentEntity.value = ''
  qualifiedOnly.value = false
  selectedBranch.value = props.locked_branch_id ?? null
  router.get('/clients', { page: 1, per_page: itemsPerPage.value }, { preserveState: true, preserveScroll: true })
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

/** بطاقات الإحصاءات — مصدر واحد بدل أربع كتل HTML مكررة */
const statCards = computed(() => [
  { key: 'total', label: 'إجمالي العملاء', value: props.stats.total_clients, icon: 'tabler-users', gradient: 'primary-gradient', filter: '' },
  { key: 'active', label: 'نشطون', value: props.stats.active_clients, icon: 'tabler-user-check', gradient: 'success-gradient', filter: 'active' },
  { key: 'inactive', label: 'غير نشطين', value: props.stats.inactive_clients, icon: 'tabler-user-x', gradient: 'error-gradient', filter: 'inactive' },
  { key: 'prospect', label: 'محتملون', value: props.stats.prospect_clients, icon: 'tabler-user-star', gradient: 'info-gradient', filter: 'prospect' },
])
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
          <div class="d-flex gap-2 flex-wrap clients-header-actions">
            <VBtn
              v-if="props.can?.manage_lead_statuses"
              variant="tonal"
              color="white"
              class="header-btn"
              prepend-icon="tabler-list-details"
              @click="showLeadStatuses = true"
            >
              مراحل المتابعة
            </VBtn>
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
              @click="router.visit('/clients/create')"
            >
              إضافة عميل
            </VBtn>
          </div>
        </template>
      </AppPageHeader>
    </div>

    <!-- Stats: بطاقات قابلة للنقر تطبّق فلتر الحالة مباشرة -->
    <VRow class="match-height mb-4 clients-stats-row">
      <VCol
        v-for="card in statCards"
        :key="card.key"
        cols="6"
        md="3"
      >
        <VCard
          class="stat-card"
          :class="[card.gradient, { 'stat-card--active': selectedStatus === card.filter }]"
          role="button"
          :aria-label="`تصفية: ${card.label}`"
          tabindex="0"
          @click="setQuickStatus(card.filter)"
          @keydown.enter="setQuickStatus(card.filter)"
        >
          <VCardText class="stat-card-body">
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 stat-label">
                  {{ card.label }}
                </p>
                <h3 class="text-h4 font-weight-bold counter-value stat-number">
                  {{ card.value }}
                </h3>
              </div>
              <div class="stat-icon-wrapper">
                <VIcon :icon="card.icon" size="32" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- جدول العملاء: تمرير الصفحة مع عمود التطبيق فقط (نفس نمط صفحات القوائم الأخرى) -->
    <VCard class="glass-card table-wrapper-card clients-index-main-card v-card--table-scroll mt-4" variant="flat">
      <div class="clients-index-toolbar table-toolbar filter-glass-container pa-4 pa-md-6">
        <div class="clients-filters-shell">
        <div class="clients-filters-head mb-4">
          <div class="filters-head-meta">
            <div class="filters-title-group">
              <div class="filters-title-row">
                <VIcon icon="tabler-adjustments-horizontal" size="20" class="opacity-70" />
                <span class="text-subtitle-2 font-weight-bold">فلاتر العملاء</span>
              </div>
              <div class="filters-head-badges">
                <VChip size="small" variant="tonal" color="primary">
                  النتائج: {{ totalClients }}
                </VChip>
                <VChip
                  v-if="activeFiltersCount"
                  size="small"
                  variant="tonal"
                  color="secondary"
                  prepend-icon="tabler-filter"
                >
                  فلاتر فعالة: {{ activeFiltersCount }}
                </VChip>
              </div>
            </div>
          </div>
          <VBtn
            v-if="hasClientsFilters"
            size="small"
            variant="tonal"
            color="secondary"
            prepend-icon="tabler-filter-off"
            class="filters-reset-btn"
            @click="resetClientsFilters"
          >
            مسح الفلاتر
          </VBtn>
        </div>
        <p class="filters-subtitle mb-4">
          بحث وحالة وفرع مع تحديث تلقائي، وتصفية حسب الجهة (الشركة) بنفس تجربة صفحة المهام.
        </p>
        <div class="quick-status-wrap mb-4">
          <div class="quick-status-header">
            <span class="quick-status-label">تصفية سريعة بالحالة</span>
          </div>
          <VSlideGroup class="quick-status-slide" :show-arrows="!showMobileCards">
            <VSlideGroupItem
              v-for="item in quickStatusFilters"
              :key="item.value || 'all'"
            >
              <VBtn
                :color="selectedStatus === item.value ? item.color : 'default'"
                :variant="selectedStatus === item.value ? 'elevated' : 'outlined'"
                rounded="xl"
                size="small"
                class="quick-status-btn"
                :prepend-icon="item.icon"
                @click="setQuickStatus(item.value)"
              >
                {{ item.title }}
              </VBtn>
            </VSlideGroupItem>
          </VSlideGroup>
        </div>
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
        </div>
        <div class="filters-controls-grid">
          <div class="filter-field filter-search">
            <label class="filter-label">
              <VIcon icon="tabler-search" size="15" class="filter-label-icon" />
              <span>بحث سريع</span>
            </label>
            <AppTextField
              v-model="search"
              placeholder="ابحث بالاسم، الشركة، أو البريد الإلكتروني..."
              prepend-inner-icon="tabler-search"
              class="premium-search filter-control"
              variant="outlined"
              density="comfortable"
              hide-details
              clearable
            />
          </div>
          <div class="filter-field">
            <label class="filter-label">
              <VIcon icon="tabler-building" size="15" class="filter-label-icon" />
              <span>الفرع</span>
            </label>
            <AppSelect
              v-model="selectedBranch"
              :items="branchOptions"
              placeholder="كل الفروع"
              prepend-inner-icon="tabler-building"
              class="filter-control"
              variant="outlined"
              density="comfortable"
              hide-details
              :disabled="props.branch_selection_locked"
            />
          </div>
          <div class="filter-field">
            <label class="filter-label">
              <VIcon icon="tabler-list-details" size="15" class="filter-label-icon" />
              <span>مرحلة المتابعة</span>
            </label>
            <AppSelect
              v-model="leadStatusFilter"
              :items="activeLeadStatuses"
              item-title="label"
              item-value="id"
              placeholder="الكل"
              class="filter-control"
              variant="outlined"
              density="comfortable"
              hide-details
              clearable
              @update:model-value="() => { page = 0; navigate({ page: 1 }) }"
            />
          </div>
          <div class="filter-field">
            <VSwitch
              v-model="qualifiedOnly"
              label="المؤهلين فقط"
              color="success"
              hide-details
              @update:model-value="() => { page = 0; navigate({ page: 1 }) }"
            />
          </div>
          <div class="filter-field">
            <label class="filter-label">
              <VIcon icon="tabler-list-details" size="15" class="filter-label-icon" />
              <span>عدد الصفوف</span>
            </label>
            <AppSelect
              :model-value="itemsPerPage"
              :items="perPageItems"
              class="filter-control per-page-select"
              variant="outlined"
              density="comfortable"
              hide-details
              @update:model-value="updatePerPage"
            />
          </div>
        </div>

        <div class="clients-entity-filter-panel mt-4">
          <div class="clients-entity-filter-panel__inner">
            <div class="d-flex flex-wrap align-center gap-3 mb-3">
              <div class="clients-entity-filter-icon-wrap">
                <VIcon icon="tabler-building-community" size="22" color="white" />
              </div>
              <div class="min-w-0 flex-grow-1">
                <div class="text-subtitle-1 font-weight-bold">
                  تصفية حسب الجهة
                </div>
                <div class="text-caption text-medium-emphasis">
                  الاسم التجاري أو الشركة — اكتب جزءاً من الاسم أو اختر قيمة من القائمة.
                </div>
              </div>
            </div>
            <VCombobox
              v-model="filterGovernmentEntity"
              :items="governmentEntityFilterOptions"
              label="الجهة (الشركة)"
              variant="outlined"
              density="comfortable"
              hide-details
              clearable
              prepend-inner-icon="tabler-building"
              placeholder="اكتب أو اختر من القيم المستخدمة…"
              class="clients-entity-combobox"
            />
          </div>
        </div>
        </div>
      </div>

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
                  <VChip v-if="getClient(row).lead_status" size="small" variant="elevated" :color="getClient(row).lead_status?.color || undefined">{{ getClient(row).lead_status?.name }}</VChip>
                  <VChip v-if="getClient(row).is_qualified" size="small" color="success" variant="tonal">مؤهل</VChip>
                </div>
              </div>
              <Link
                :href="`/clients/${getClient(row).id}`"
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
                  @view="router.visit(`/clients/${getClient(row).id}`)"
                  @edit="router.visit(`/clients/${getClient(row).id}/edit`)"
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
            @click="router.visit('/clients/create')"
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
          <div class="d-flex align-center gap-3 py-2 client-name-cell">
            <VAvatar
              size="40"
              :color="getStatusColor(getClient(row).status)"
              variant="tonal"
              class="font-weight-bold flex-shrink-0"
            >
              {{ getClient(row).initials || String(getClient(row).name || '').substring(0, 2).toUpperCase() }}
            </VAvatar>
            <div class="d-flex flex-column client-name-text">
              <Link
                :href="`/clients/${getClient(row).id}`"
                class="text-primary font-weight-bold text-body-1 text-decoration-none hover-underline client-name-link"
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
            <VChip v-if="getClient(row).is_qualified" size="small" color="success" variant="tonal" :closable="canEdit" close-label="إلغاء التأهيل" @click:close="toggleQualified(getClient(row).id, true)">مؤهل</VChip>
            <VBtn v-else-if="canEdit" size="x-small" variant="tonal" color="success" @click="toggleQualified(getClient(row).id, false)">تأهيل</VBtn>
          </div>
        </template>

        <template #item.actions="{ item: row }">
          <div class="actions-cell d-flex align-center justify-end">
            <ClientRowActions
              :client="getClient(row)"
              :can-edit="canEdit"
              :can-delete="canDelete"
              :sales-users="props.sales_users"
              @view="router.visit(`/clients/${getClient(row).id}`)"
              @edit="router.visit(`/clients/${getClient(row).id}/edit`)"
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
              @click="router.visit('/clients/create')"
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
    <LeadStatusesDialog v-if="props.can?.manage_lead_statuses" v-model="showLeadStatuses" :statuses="props.lead_statuses" />
    <VDialog :model-value="!!lossPrompt" max-width="460" @update:model-value="lossPrompt = null">
      <VCard title="سبب الخسارة">
        <VCardText>
          <AppCombobox v-model="lossReason" :items="props.loss_reasons" label="سبب الخسارة *" />
        </VCardText>
        <VCardActions>
          <VBtn color="primary" variant="elevated" :disabled="!lossReason?.trim()" @click="setLeadStatus(lossPrompt!.id, lossPrompt!.leadStatusId, lossReason!)">حفظ</VBtn>
          <VSpacer />
          <VBtn variant="text" @click="lossPrompt = null">إلغاء</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
    <ClientAddActionDialog
      v-if="actionClient"
      v-model="actionDialogOpen"
      :client-id="actionClient.id"
      :client-name="actionClient.name"
      :client-phone="actionClient.phone"
      :statuses="actionStatuses"
      :activity-types="props.activity_types"
      :loss-reasons="props.loss_reasons"
      :current-status-id="actionClient.lead_status_id"
      :initial-type="actionInitialType"
      :auto-dial="actionAutoDial"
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

.clients-stats-row .stat-card {
  border: 1px solid rgba(var(--v-border-color), 0.2);
  border-radius: 20px !important;
  box-shadow: 0 10px 30px rgba(var(--v-theme-on-surface), 0.06);
  transition: transform 0.2s ease, box-shadow 0.2s ease;
  height: 100%;
  cursor: pointer;
  user-select: none;
}

.clients-stats-row .stat-card:hover {
  transform: translateY(-3px);
  box-shadow: 0 14px 34px rgba(var(--v-theme-on-surface), 0.1);
}

.clients-stats-row .stat-card:focus-visible {
  outline: 3px solid rgba(var(--v-theme-primary), 0.55);
  outline-offset: 2px;
}

/* البطاقة المطابقة للفلتر الحالي تظهر بإطار مضيء */
.clients-stats-row .stat-card--active {
  box-shadow:
    0 0 0 3px rgba(255, 255, 255, 0.65),
    0 14px 34px rgba(var(--v-theme-on-surface), 0.14) !important;
}

.v-theme--dark .clients-stats-row .stat-card--active {
  box-shadow:
    0 0 0 3px rgba(255, 255, 255, 0.4),
    0 14px 34px rgba(0, 0, 0, 0.4) !important;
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

.stat-card-body {
  padding-block: 1.2rem;
}

.stat-label {
  letter-spacing: 0.3px;
  color: rgba(var(--v-theme-on-surface), 0.68);
}

.stat-number {
  line-height: 1.15;
}

.stat-icon-wrapper {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 14px;
  padding: 0.55rem;
  background: rgba(255, 255, 255, 0.22);
  backdrop-filter: blur(8px);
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

.clients-index-toolbar {
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity, 0.12));
  background: linear-gradient(
    180deg,
    rgba(var(--v-theme-surface), 0.94) 0%,
    rgba(var(--v-theme-surface), 0.74) 100%
  );
  width: 100%;
}

.clients-filters-shell {
  width: 100%;
  max-width: 100%;
  border: 1px solid rgba(var(--v-border-color), 0.16);
  border-radius: 22px;
  background:
    linear-gradient(180deg, rgba(var(--v-theme-surface), 0.94) 0%, rgba(var(--v-theme-surface), 0.82) 100%);
  box-shadow:
    0 18px 44px rgba(var(--v-theme-on-surface), 0.06),
    inset 0 1px 0 rgba(255, 255, 255, 0.35);
  padding: 1.15rem;
}

/* دارك مود: خط الإضاءة الأبيض الداخلي يصبح خافتاً بدل حافة ساطعة */
.v-theme--dark .clients-filters-shell {
  box-shadow:
    0 18px 44px rgba(0, 0, 0, 0.3),
    inset 0 1px 0 rgba(255, 255, 255, 0.06);
}

.clients-filters-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 0.65rem;
  padding-block-end: 0.15rem;
}

.filters-head-meta {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 0.45rem;
  min-width: 0;
}

.filters-title-group {
  display: flex;
  flex-direction: column;
  gap: 0.45rem;
  min-width: 0;
}

.filters-title-row {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  min-width: 0;
}

.filters-head-badges {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 0.45rem;
}

.filters-subtitle {
  margin: 0;
  font-size: 0.82rem;
  color: rgba(var(--v-theme-on-surface), 0.62);
}

.quick-status-wrap {
  border: 1px solid rgba(var(--v-border-color), 0.16);
  border-radius: 18px;
  background: linear-gradient(180deg, rgba(var(--v-theme-surface), 0.96) 0%, rgba(var(--v-theme-surface), 0.82) 100%);
  padding: 0.5rem;
}

.quick-status-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-block-end: 0.55rem;
  padding-inline: 0.2rem;
}

.quick-status-label {
  font-size: 0.76rem;
  font-weight: 700;
  color: rgba(var(--v-theme-on-surface), 0.68);
}

.quick-status-slide {
  width: 100%;
}

.quick-status-slide :deep(.v-slide-group__content) {
  gap: 0.45rem;
}

.quick-status-slide :deep(.v-slide-group__container) {
  width: 100%;
}

.quick-status-btn {
  justify-content: center;
  font-weight: 700;
  min-width: 110px;
  min-height: 40px;
  white-space: nowrap;
  border-radius: 14px;
  letter-spacing: 0.1px;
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

.filters-controls-grid {
  display: grid;
  grid-template-columns: minmax(0, 2fr) repeat(2, minmax(180px, 1fr));
  gap: 0.75rem;
  align-items: end;
  width: 100%;
}

.filter-field {
  display: flex;
  flex-direction: column;
  gap: 0.38rem;
  min-width: 0;
  width: 100%;
}

.filter-search {
  grid-column: span 1;
}

.clients-entity-filter-panel {
  border-radius: 18px;
  padding: 1px;
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-primary), 0.55),
    rgba(var(--v-theme-secondary), 0.35),
    rgba(var(--v-theme-info), 0.4)
  );
  box-shadow: 0 12px 36px rgba(var(--v-theme-on-surface), 0.08);
}

.clients-entity-filter-panel__inner {
  border-radius: 17px;
  padding: 1rem 1.1rem 1.15rem;
  background: rgba(var(--v-theme-surface), 0.94);
  backdrop-filter: blur(10px);
}

.clients-entity-filter-icon-wrap {
  width: 44px;
  height: 44px;
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  background: linear-gradient(135deg, rgb(var(--v-theme-primary)) 0%, rgb(var(--v-theme-primary), 0.82) 100%);
  box-shadow: 0 8px 20px rgba(var(--v-theme-primary), 0.35);
}

.clients-entity-combobox :deep(.v-field) {
  border-radius: 14px;
  background: rgba(var(--v-theme-surface), 1);
}

.clients-entity-combobox :deep(.v-field--focused) {
  box-shadow: 0 0 0 3px rgba(var(--v-theme-primary), 0.12);
}

.filter-label {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  font-size: 0.74rem;
  font-weight: 700;
  color: rgba(var(--v-theme-on-surface), 0.78);
  padding-inline: 0.2rem;
}

.filter-label-icon {
  color: rgb(var(--v-theme-primary));
  opacity: 0.9;
}

.filter-control :deep(.v-field) {
  border-radius: 16px;
  background: linear-gradient(180deg, rgba(var(--v-theme-surface), 1) 0%, rgba(var(--v-theme-surface), 0.96) 100%);
  border: 1px solid rgba(var(--v-border-color), 0.34);
  min-height: 54px;
  width: 100%;
  box-shadow:
    0 10px 24px rgba(var(--v-theme-on-surface), 0.04),
    inset 0 1px 0 rgba(255, 255, 255, 0.5);
  transition:
    border-color 0.2s ease,
    box-shadow 0.2s ease,
    transform 0.2s ease,
    background-color 0.2s ease;
}

.v-theme--dark .filter-control :deep(.v-field) {
  box-shadow:
    0 10px 24px rgba(0, 0, 0, 0.25),
    inset 0 1px 0 rgba(255, 255, 255, 0.05);
}

.filter-control :deep(.v-field:hover) {
  border-color: rgba(var(--v-theme-primary), 0.42);
  transform: translateY(-1px);
}

.filter-control :deep(.v-field--focused) {
  border-color: rgba(var(--v-theme-primary), 0.62);
  box-shadow:
    0 0 0 4px rgba(var(--v-theme-primary), 0.1),
    0 14px 30px rgba(var(--v-theme-primary), 0.08);
}

.per-page-select :deep(.v-field) {
  background: linear-gradient(180deg, rgba(var(--v-theme-primary), 0.06) 0%, rgba(var(--v-theme-surface), 0.98) 100%);
}

.filter-control :deep(.v-field__input) {
  color: rgba(var(--v-theme-on-surface), 0.94);
  font-size: 0.97rem;
  font-weight: 600;
  padding-block: 0.9rem;
}

.filter-control :deep(input),
.filter-control :deep(textarea) {
  color: rgba(var(--v-theme-on-surface), 0.96) !important;
  -webkit-text-fill-color: rgba(var(--v-theme-on-surface), 0.96) !important;
  caret-color: rgb(var(--v-theme-primary));
  font-weight: 600;
}

.filter-control :deep(input::placeholder),
.filter-control :deep(textarea::placeholder) {
  color: rgba(var(--v-theme-on-surface), 0.5) !important;
  -webkit-text-fill-color: rgba(var(--v-theme-on-surface), 0.5) !important;
  opacity: 1;
}

.filter-control :deep(.v-field__prepend-inner),
.filter-control :deep(.v-field__append-inner) {
  color: rgba(var(--v-theme-on-surface), 0.58);
}

.filter-control :deep(.v-select__selection-text),
.filter-control :deep(.v-select__selection),
.filter-control :deep(.v-field__input > span) {
  color: rgba(var(--v-theme-on-surface), 0.95) !important;
  font-weight: 700;
}

.filter-control :deep(.v-field--variant-outlined .v-field__outline) {
  --v-field-border-opacity: 0;
}

.filter-control :deep(.v-field--disabled) {
  opacity: 0.82;
  background: rgba(var(--v-theme-surface), 0.9);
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
  min-width: 260px;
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

/* الاسم والشركة في سطر واحد لكل منهما؛ عند التكبير يتمرّر الجدول أفقياً */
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
  white-space: nowrap;
}

.clients-index-main-card :deep(.status-chip) {
  min-inline-size: 92px;
  justify-content: center;
}

@media (max-width: 959px) {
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

  .clients-filters-head {
    margin-block-end: 0.35rem !important;
  }

  .clients-index-toolbar {
    padding: 1rem !important;
  }

  .clients-filters-shell {
    padding: 0.85rem;
    border-radius: 18px;
  }

  .filters-head-meta {
    width: 100%;
  }

  .filters-title-group {
    width: 100%;
  }

  .quick-status-wrap {
    margin-block-end: 0.85rem !important;
  }

  .quick-status-slide :deep(.v-slide-group__content) {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    width: 100%;
  }

  .quick-status-slide :deep(.v-slide-group-item) {
    width: 100%;
  }

  .active-filters-row {
    margin-block-end: 0.85rem !important;
  }

  .filters-controls-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .filter-search {
    grid-column: 1 / -1;
  }

  .clients-stats-row .stat-card {
    border-radius: 16px !important;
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
  .clients-stats-row {
    margin-block-end: 1rem !important;
  }

  .stat-card-body {
    padding: 0.9rem !important;
  }

  .stat-number {
    font-size: 1.5rem !important;
  }

  .clients-filters-head .v-chip {
    font-size: 0.72rem;
  }

  .clients-filters-head {
    flex-direction: column;
    align-items: stretch;
  }

  .filters-reset-btn {
    width: 100%;
  }

  .filters-head-meta {
    gap: 0.4rem;
  }

  .filters-title-row {
    width: 100%;
  }

  .filters-head-badges {
    width: 100%;
  }

  .filters-subtitle {
    font-size: 0.78rem;
    line-height: 1.7;
  }

  .quick-status-wrap {
    padding: 0.45rem;
  }

  .quick-status-slide :deep(.v-slide-group__content) {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.4rem;
  }

  .quick-status-btn {
    width: 100%;
    min-width: 0;
    min-height: 42px;
    padding-inline: 0.55rem;
    font-size: 0.82rem;
  }

  .filters-controls-grid {
    grid-template-columns: 1fr;
    gap: 0.6rem;
  }

  .active-filters-row {
    flex-direction: column;
    align-items: stretch;
    padding: 0.52rem;
    gap: 0.38rem;
  }

  .active-filters-label {
    font-size: 0.74rem;
  }

  .filter-control :deep(.v-field) {
    min-height: 50px;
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
  .clients-index-toolbar {
    padding: 0.75rem !important;
  }

  .clients-filters-shell {
    padding: 0.75rem;
    border-radius: 16px;
  }

  .quick-status-slide :deep(.v-slide-group__content) {
    grid-template-columns: 1fr 1fr;
  }

  .quick-status-btn {
    font-size: 0.78rem;
  }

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
