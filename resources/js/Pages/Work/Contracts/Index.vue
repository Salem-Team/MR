<script setup lang="ts">
import { useBreakpoints } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { formatDate } from '@/utils/date'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import AddContractMenu from '@/components/AddContractMenu.vue'
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { type ListExportFormat, goListExport } from '@/utils/listExport'
import { usePermission } from '@/composables/usePermission'
import DsTableCard from '@/components/DsTableCard.vue'

const { hasPermission } = usePermission()

const props = defineProps<{
  contracts: any
  stats: Partial<Record<'total' | 'draft' | 'active' | 'completed' | 'expired' | 'cancelled' | 'sent' | 'accepted' | 'rejected', number>>
  kind?: 'cost_plus' | 'boq' | '3d'
  canView3d?: boolean
  filters: {
    search?: string
    status?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean; boq_document?: boolean }
}>()

const { showConfirmDelete } = useDialog()

const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

interface ContractRow {
  id: number
  contract_number: string
  subject: string
  client?: { name?: string; company?: string }
  type: string
  value: number
  currency: string
  status: string
  start_date: string
  end_date?: string | null
  execution_type?: string | null
}

const { canEdit, canDelete } = useCrudCan(
  { create: 'work.contracts.create', edit: 'work.contracts.edit', delete: 'work.contracts.delete' },
  () => props.can,
)

const is3d = computed(() => props.kind === '3d')
const baseUrl = computed(() => is3d.value ? '/finance/price-quotes' : '/work/contracts')
const returnQuery = computed(() => is3d.value ? '?return=contracts' : '')
const showUrl = (id: number) => `${baseUrl.value}/${id}${returnQuery.value}`
const editUrl = (id: number) => `${baseUrl.value}/${id}/edit${returnQuery.value}`
// عرض السعر لا يُعدَّل ولا يُحذف إلا وهو مسودة أو مرسل
const isLocked = (status: string) => is3d.value && !['draft', 'sent'].includes(status)

const headers = [
  { title: 'العقد #', key: 'contract_number' },
  { title: 'الموضوع', key: 'subject' },
  { title: 'الطرف الثاني', key: 'client' },
  { title: 'النوع', key: 'type' },
  { title: 'القيمة', key: 'value' },
  { title: 'الحالة', key: 'status' },
  { title: 'البداية', key: 'start_date' },
  { title: 'النهاية', key: 'end_date' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const itemsPerPage = ref(props.contracts?.per_page || 15)
const page = ref(props.contracts?.current_page || 1)

function refresh() {
  router.get('/work/contracts', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    kind: props.kind,
    page: page.value,
    per_page: itemsPerPage.value,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

let searchTimeout: any = null
watch(search, (val) => {
  if (searchTimeout)
    clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    page.value = 1
    refresh()
  }, 500)
})

watch(selectedStatus, () => {
  page.value = 1
  refresh()
})

watch(() => props.contracts?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage
})

watch(() => props.contracts?.per_page, (newPerPage) => {
  if (newPerPage)
    itemsPerPage.value = newPerPage
})

const contractsList = computed(() => {
  const p = props.contracts
  if (Array.isArray(p))
    return p
  return Array.isArray(p?.data) ? p.data : []
})
const totalContracts = computed(() => props.contracts?.total ?? 0)

const contractTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalContracts.value / per))
})

function goToContractPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value)
    return
  page.value = oneBased
  refresh()
}

function updateOptions(options: any) {
  if (page.value !== options.page || itemsPerPage.value !== options.itemsPerPage) {
    page.value = options.page
    itemsPerPage.value = options.itemsPerPage
    refresh()
  }
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    draft: 'info',
    active: 'success',
    completed: 'primary',
    cancelled: 'error',
    expired: 'warning',
    sent: 'primary',
    accepted: 'success',
    rejected: 'error',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    draft: 'مسودة',
    active: 'نشط',
    completed: 'مكتمل',
    cancelled: 'ملغي',
    expired: 'منتهي',
    sent: 'مرسل',
    accepted: 'مقبول',
    rejected: 'مرفوض',
  }
  return labels[status] || 'غير محدد'
}

function getTypeLabel(type: string) {
  const labels: Record<string, string> = {
    service: 'خدمة',
    maintenance: 'صيانة',
    consulting: 'استشارة',
    support: 'دعم',
    other: 'أخرى',
  }
  return type === '3d' ? '3D' : labels[type] || type
}

const finalStatusOptions = [
  { title: 'الكل', value: '' },
  { title: 'مسودة', value: 'draft' },
  { title: 'نشط', value: 'active' },
  { title: 'مكتمل', value: 'completed' },
  { title: 'ملغي', value: 'cancelled' },
  { title: 'منتهي', value: 'expired' },
]

const statusOptions = computed(() => is3d.value
  ? ['', 'draft', 'sent', 'accepted', 'rejected', 'expired'].map(value => ({ value, title: value ? getStatusLabel(value) : 'الكل' }))
  : finalStatusOptions)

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

function switchKind(kind: unknown) {
  if (!kind || kind === props.kind)
    return
  // حالات العقد النهائي غير حالات عرض 3D، فتبدأ القائمة الأخرى بدون تصفية
  router.get('/work/contracts', { kind: String(kind) })
}

const documentTitle = (type?: string | null) => ({ boq: 'عقد المقايسة', cost_plus: 'عقد Cost Plus' } as Record<string, string>)[type ?? '']

function getContract(row: unknown): ContractRow {
  return row as ContractRow
}

async function deleteContract(contractId: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا العقد؟ لا يمكن التراجع عن هذا الإجراء.')) {
    router.delete(`${baseUrl.value}/${contractId}${returnQuery.value}`, {
      preserveScroll: true,
    })
  }
}

function exportContracts(format: ListExportFormat) {
  goListExport('/work/contracts/export', format, {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
  })
}

const statsData = computed(() => is3d.value
  ? [
      { label: 'إجمالي عقود 3D', value: props.stats?.total ?? 0, icon: 'tabler-files', gradient: 'primary-gradient' },
      { label: 'المقبولة', value: props.stats?.accepted ?? 0, icon: 'tabler-circle-check', gradient: 'success-gradient' },
      { label: 'المسودات', value: props.stats?.draft ?? 0, icon: 'tabler-pencil-plus', gradient: 'info-gradient' },
      { label: 'المرسلة', value: props.stats?.sent ?? 0, icon: 'tabler-send', gradient: 'primary-gradient-alt' },
      { label: 'المنتهية', value: props.stats?.expired ?? 0, icon: 'tabler-clock-exclamation', gradient: 'warning-gradient' },
      { label: 'المرفوضة', value: props.stats?.rejected ?? 0, icon: 'tabler-circle-x', gradient: 'error-gradient' },
    ]
  : [
      { label: 'إجمالي العقود', value: props.stats?.total ?? 0, icon: 'tabler-files', gradient: 'primary-gradient' },
      { label: 'العقود النشطة', value: props.stats?.active ?? 0, icon: 'tabler-circle-check', gradient: 'success-gradient' },
      { label: 'المسودات', value: props.stats?.draft ?? 0, icon: 'tabler-pencil-plus', gradient: 'info-gradient' },
      { label: 'العقود المكتملة', value: props.stats?.completed ?? 0, icon: 'tabler-checks', gradient: 'primary-gradient-alt' },
      { label: 'العقود المنتهية', value: props.stats?.expired ?? 0, icon: 'tabler-clock-exclamation', gradient: 'warning-gradient' },
      { label: 'العقود الملغاة', value: props.stats?.cancelled ?? 0, icon: 'tabler-circle-x', gradient: 'error-gradient' },
    ])

const hasContractsFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value),
)

function resetContractsFilters() {
  search.value = ''
  selectedStatus.value = ''
  page.value = 1
  refresh()
}

const emptyContractsDescription = computed(() =>
  hasContractsFilters.value
    ? 'لا توجد عقود تطابق البحث أو حالة التصفية. جرّب مسح المرشحات أو توسيع المعايير.'
    : 'لا توجد عقود مسجّلة بعد. أنشئ أول عقد لمتابعة الموضوع والقيمة والمدة والحالة.',
)

const filterChips = computed(() => [
  String(search.value || '').trim() && { label: `بحث: ${search.value}`, search: true, clear: () => { search.value = '' } },
  selectedStatus.value && { label: `الحالة: ${statusOptions.value.find(i => i.value === selectedStatus.value)?.title ?? selectedStatus.value}`, clear: () => { selectedStatus.value = '' } },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)
</script>

<template>
  <Head title="العقود" />

  <div class="premium-page-container" dir="rtl">
    <!-- Header Card -->
    <AppPageHeader title="إدارة العقود" icon="tabler-signature">
      <template #actions>
        <VMenu v-if="!is3d && hasPermission('work.contracts.export')" transition="scale-transition">
          <template #activator="{ props: menuProps }">
            <VBtn
              v-bind="menuProps"
              variant="tonal"
              color="secondary"
              size="large"
              prepend-icon="tabler-download"
              class="premium-btn"
            >
              تصدير البيانات
            </VBtn>
          </template>
          <VList class="premium-menu-list">
            <VListItem prepend-icon="tabler-file-type-pdf" @click="exportContracts('pdf')">
              <VListItemTitle>ملف PDF</VListItemTitle>
            </VListItem>
            <VListItem prepend-icon="tabler-file-spreadsheet" @click="exportContracts('excel')">
              <VListItemTitle>جدول Excel</VListItemTitle>
            </VListItem>
            <VListItem prepend-icon="tabler-file-type-csv" @click="exportContracts('csv')">
              <VListItemTitle>CSV</VListItemTitle>
            </VListItem>
            <VListItem prepend-icon="tabler-printer" @click="exportContracts('print')">
              <VListItemTitle>طباعة</VListItemTitle>
            </VListItem>
          </VList>
        </VMenu>

        <AddContractMenu label="إضافة عقد جديد" color="primary" size="large" class="premium-btn shadow-primary" />
      </template>
    </AppPageHeader>

    <VTabs
      :model-value="kind"
      color="primary"
      slider-color="#000000"
      class="mb-6"
      @update:model-value="switchKind"
    >
      <VTab value="cost_plus" prepend-icon="tabler-percentage">
        عقد Cost Plus
      </VTab>
      <VTab value="boq" prepend-icon="tabler-list-numbers">
        عقد BOQ
      </VTab>
      <VTab v-if="canView3d" value="3d" prepend-icon="tabler-cube">
        عقد 3D
      </VTab>
    </VTabs>

    <!-- Statistics Cards -->
    <VRow class="mb-8 overflow-x-auto flex-nowrap pb-4 px-1 no-scrollbar">
      <VCol v-for="stat in statsData" :key="stat.label" cols="10" sm="6" md="3" lg="2" class="flex-shrink-0">
        <VCard class="glass-card stat-card h-100 shadow-hover">
          <VCardText class="pa-5">
            <div class="d-flex align-center gap-4 mb-3">
              <div class="stat-icon-wrapper-small shadow-sm" :class="[stat.gradient]">
                <VIcon :icon="stat.icon" size="20" color="white" />
              </div>
              <div class="text-caption font-weight-bold text-medium-emphasis opacity-70">
                {{ stat.label }}
              </div>
            </div>
            <div class="text-h4 font-weight-bold tracking-tight">
              {{ stat.value }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Advanced Table Card -->
    <DsTableCard
      title="قائمة العقود"
      class="glass-card"
      :chips="filterChips"
      @reset="resetContractsFilters"
      body-class="pa-0"
    >
      <template #search>
        <VTextField
          v-model="search"
          placeholder="البحث برقم العقد، الموضوع، أو اسم العميل..."
          variant="outlined"
          class="premium-input-search"
          hide-details
          clearable
          prepend-inner-icon="tabler-search"
        />
      </template>
      <template #tools>
        <div class="d-flex align-center gap-2">
          <span class="text-caption opacity-60 font-weight-bold">عرض:</span>
          <VSelect
            :model-value="itemsPerPage"
            :items="perPageItems"
            variant="plain"
            density="compact"
            hide-details
            class="page-size-selector col-min-60"
            @update:model-value="updatePerPage"
          />
        </div>
      </template>
      <template #filters>
        <VSelect
          v-model="selectedStatus"
          :items="statusOptions"
          label="تصفية حسب الحالة"
          variant="outlined"
          hide-details
          class="premium-input-search" style="max-inline-size: 260px"
        />
      </template>
      <div
        v-if="showMobileCards"
        class="pa-4"
      >
        <template v-if="contractsList.length">
          <VCard
            v-for="row in contractsList"
            :key="getContract(row).id"
            variant="outlined"
            class="contract-mobile-card mb-3"
            elevation="0"
          >
            <VCardText class="pa-4">
              <div class="d-flex justify-space-between align-start gap-2 mb-2">
                <span class="contract-code-badge">#{{ getContract(row).contract_number }}</span>
                <VChip
                  :color="getStatusColor(getContract(row).status)"
                  size="small"
                  variant="flat"
                  class="status-chip-bold"
                >
                  {{ getStatusLabel(getContract(row).status) }}
                </VChip>
              </div>
              <div
                class="text-body-1 font-weight-bold text-primary mb-2 cursor-pointer"
                @click="router.visit(showUrl(getContract(row).id))"
              >
                {{ getContract(row).subject }}
              </div>
              <div class="text-body-2 text-medium-emphasis mb-2">
                {{ (getContract(row) as any).party_display_name || getContract(row).client?.company || getContract(row).client?.name || '—' }}
              </div>
              <div class="d-flex flex-wrap gap-2 mb-2">
                <VChip size="small" variant="outlined" color="secondary">
                  {{ getTypeLabel(getContract(row).type) }}
                </VChip>
              </div>
              <div class="text-h6 font-weight-bold mb-2">
                {{ new Intl.NumberFormat('ar-SA').format(getContract(row).value) }}
                <span class="currency-label">{{ getContract(row).currency }}</span>
              </div>
              <div class="text-caption text-medium-emphasis mb-3">
                {{ formatDate(getContract(row).start_date) }}
                <template v-if="getContract(row).end_date">
                  — {{ formatDate(getContract(row).end_date!) }}
                </template>
              </div>
              <div class="d-flex flex-wrap gap-2 pt-3 finance-card-actions">
                <VBtn
                  size="small"
                  variant="tonal"
                  color="primary"
                  prepend-icon="tabler-eye"
                  @click="router.visit(showUrl(getContract(row).id))"
                >
                  عرض
                </VBtn>
                <VBtn
                  v-if="can?.boq_document && documentTitle(getContract(row).execution_type)"
                  size="small"
                  variant="tonal"
                  color="secondary"
                  prepend-icon="tabler-file-text"
                  @click="router.visit(`/work/contracts/${getContract(row).id}/boq-document`)"
                >
                  {{ documentTitle(getContract(row).execution_type) }}
                </VBtn>
                <VBtn
                  v-if="canEdit && !isLocked(getContract(row).status)"
                  size="small"
                  variant="tonal"
                  color="info"
                  prepend-icon="tabler-edit"
                  @click="router.visit(editUrl(getContract(row).id))"
                >
                  تعديل
                </VBtn>
                <VBtn
                  v-if="canDelete && !isLocked(getContract(row).status)"
                  size="small"
                  variant="tonal"
                  color="error"
                  prepend-icon="tabler-trash-x"
                  @click="deleteContract(getContract(row).id)"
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
          title="لا توجد عقود"
          :description="emptyContractsDescription"
          icon="tabler-file-off"
        >
          <VBtn
            v-if="hasContractsFilters"
            variant="tonal"
            color="secondary"
            @click="resetContractsFilters"
          >
            مسح المرشحات
          </VBtn>
          <AddContractMenu v-else label="إنشاء عقد" color="primary" />
        </DsEmptyState>
        <div
          v-if="contractsList.length && contractTotalPages > 1"
          class="d-flex justify-center pt-2"
        >
          <CrmPagination
            :model-value="page"
            :length="contractTotalPages"
            @update:model-value="goToContractPage"
          />
        </div>
      </div>

      <!-- Data Table -->
      <VDataTableServer
        v-else
        :headers="headers"
        :items="contractsList"
        :items-length="totalContracts"
        :page="page"
        :items-per-page="itemsPerPage"
        class="premium-data-table"
        hover
        @update:options="updateOptions"
      >
        <!-- Contract Number -->
        <template #item.contract_number="{ item: row }">
          <div class="d-flex align-center gap-3">
            <div class="contract-code-badge shadow-xs">
              #{{ getContract(row).contract_number }}
            </div>
          </div>
        </template>

        <!-- Subject -->
        <template #item.subject="{ item: row }">
          <div class="cursor-pointer font-weight-bold text-primary hover-link" @click="router.visit(showUrl(getContract(row).id))">
            {{ getContract(row).subject }}
          </div>
        </template>

        <!-- Client -->
        <template #item.client="{ item: row }">
          <div class="d-flex align-center gap-2">
            <VAvatar size="28" color="surface-variant" variant="tonal">
              <VIcon icon="tabler-user" size="14" />
            </VAvatar>
            <span class="text-body-2 font-weight-medium">
              {{ (getContract(row) as any).party_display_name || getContract(row).client?.company || getContract(row).client?.name || '—' }}
            </span>
          </div>
        </template>

        <!-- Type -->
        <template #item.type="{ item: row }">
          <VChip size="small" variant="outlined" color="secondary" class="font-weight-bold">
            {{ getTypeLabel(getContract(row).type) }}
          </VChip>
        </template>

        <!-- Value -->
        <template #item.value="{ item: row }">
          <div class="price-text text-h6 font-weight-bold">
            {{ new Intl.NumberFormat('ar-SA').format(getContract(row).value) }} <span class="currency-label">{{ getContract(row).currency }}</span>
          </div>
        </template>

        <!-- Status -->
        <template #item.status="{ item: row }">
          <VChip
            :color="getStatusColor(getContract(row).status)"
            size="small"
            variant="flat"
            class="status-chip-bold shadow-xs"
          >
            <template #prepend>
              <VIcon
                :icon="getContract(row).status === 'active' ? 'tabler-circle-check' : (getContract(row).status === 'completed' ? 'tabler-checks' : (getContract(row).status === 'draft' ? 'tabler-pencil-plus' : (getContract(row).status === 'expired' ? 'tabler-clock-exclamation' : 'tabler-circle-x')))"
                size="14"
                class="me-1"
              />
            </template>
            {{ getStatusLabel(getContract(row).status) }}
          </VChip>
        </template>

        <!-- Dates -->
        <template #item.start_date="{ item: row }">
          <div class="date-cell">
            <VIcon icon="tabler-calendar-up" size="14" class="me-1 opacity-50" />
            <span>{{ formatDate(getContract(row).start_date) }}</span>
          </div>
        </template>

        <template #item.end_date="{ item: row }">
          <div v-if="getContract(row).end_date" class="date-cell">
            <VIcon icon="tabler-calendar-down" size="14" class="me-1 opacity-50" />
            <span>{{ formatDate(getContract(row).end_date) }}</span>
          </div>
          <span v-else class="opacity-50">—</span>
        </template>

        <!-- Actions -->
        <template #item.actions="{ item: row }">
          <div class="d-flex align-center justify-end gap-1">
            <VTooltip text="عرض التفاصيل" location="top">
              <template #activator="{ props: tooltipProps }">
                <VBtn
                  class="rounded-lg"
                  v-bind="tooltipProps"
                  icon
                  variant="tonal"
                  color="primary"
                  size="small"
                  @click="router.visit(showUrl(getContract(row).id))"
                >
                  <VIcon icon="tabler-eye" size="20" />
                </VBtn>
              </template>
            </VTooltip>

            <VTooltip v-if="can?.boq_document && documentTitle(getContract(row).execution_type)" :text="documentTitle(getContract(row).execution_type)" location="top">
              <template #activator="{ props: tooltipProps }">
                <VBtn
                  class="rounded-lg"
                  v-bind="tooltipProps"
                  icon
                  variant="tonal"
                  color="secondary"
                  size="small"
                  :aria-label="documentTitle(getContract(row).execution_type)"
                  @click="router.visit(`/work/contracts/${getContract(row).id}/boq-document`)"
                >
                  <VIcon icon="tabler-file-text" size="20" />
                </VBtn>
              </template>
            </VTooltip>

            <VTooltip v-if="canEdit && !isLocked(getContract(row).status)" text="تعديل العقد" location="top">
              <template #activator="{ props: tooltipProps }">
                <VBtn
                  class="rounded-lg"
                  v-bind="tooltipProps"
                  icon
                  variant="tonal"
                  color="info"
                  size="small"
                  @click="router.visit(editUrl(getContract(row).id))"
                >
                  <VIcon icon="tabler-edit" size="20" />
                </VBtn>
              </template>
            </VTooltip>

            <VTooltip v-if="canDelete && !isLocked(getContract(row).status)" text="حذف" location="top">
              <template #activator="{ props: tooltipProps }">
                <VBtn
                  class="rounded-lg"
                  v-bind="tooltipProps"
                  icon
                  variant="tonal"
                  color="error"
                  size="small"
                  @click="deleteContract(getContract(row).id)"
                >
                  <VIcon icon="tabler-trash-x" size="20" />
                </VBtn>
              </template>
            </VTooltip>
          </div>
        </template>

        <template #no-data>
          <DsEmptyState
            compact
            title="لا توجد عقود"
            :description="emptyContractsDescription"
            icon="tabler-file-off"
          >
            <VBtn
              v-if="hasContractsFilters"
              variant="tonal"
              color="secondary"
              @click="resetContractsFilters"
            >
              مسح المرشحات
            </VBtn>
            <AddContractMenu v-else label="إنشاء العقد الأول" color="primary" size="large" class="premium-btn shadow-primary" />
          </DsEmptyState>
        </template>

        <template #bottom>
          <div
            v-if="contractTotalPages > 1"
            class="d-flex justify-center pa-3"
          >
            <CrmPagination
              :model-value="page"
              :length="contractTotalPages"
              @update:model-value="goToContractPage"
            />
          </div>
        </template>
      </VDataTableServer>
    </DsTableCard>
  </div>
</template>

<style lang="scss" scoped>
.premium-page-container {
  max-width: min(1600px, var(--app-content-max-width, 100%));
  width: 100%;
  margin: 0 auto;
  padding: 2rem 1.5rem;
  animation: fadeIn 0.8s cubic-bezier(0.4, 0, 0.2, 1);
  box-sizing: border-box;
}

@keyframes fadeIn {
  from { opacity: 0; transform: translateY(20px); }
  to { opacity: 1; transform: translateY(0); }
}

.glass-card {
  background: rgba(var(--v-theme-surface), 0.7) !important;
  backdrop-filter: blur(12px) saturate(180%) !important;
  -webkit-backdrop-filter: blur(12px) saturate(180%) !important;
  border: 1px solid rgba(255, 255, 255, 0.08) !important;
  border-radius: 28px !important;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.08) !important;
}

.header-icon-wrapper {
  width: 64px;
  min-width: 48px;
  height: 64px;
  border-radius: 20px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.primary-gradient { background: linear-gradient(135deg, var(--brand-primary) 0%, var(--brand-secondary) 100%) !important; }
.primary-gradient-alt { background: linear-gradient(135deg, var(--brand-accent) 0%, var(--brand-primary) 100%) !important; }
.success-gradient { background: linear-gradient(135deg, #10b981 0%, #047857 100%) !important; }
.info-gradient { background: linear-gradient(135deg, var(--brand-accent) 0%, var(--brand-primary) 100%) !important; }
.warning-gradient { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important; }
.error-gradient { background: linear-gradient(135deg, #f43f5e 0%, #e11d48 100%) !important; }

.stat-card {
  transition: all 0.3s ease;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.05) !important;
  &:hover {
    transform: translateY(-8px);
    background: rgba(var(--v-theme-surface), 0.9) !important;
  }
}

.stat-icon-wrapper-small {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.table-filter-header {
  background: rgba(var(--v-theme-surface), 0.4);
}

.premium-input-search {
  :deep(.v-field) {
    border-radius: 16px !important;
    background: rgba(var(--v-theme-surface), 0.5) !important;
    border: 1px solid rgba(var(--v-border-color), 0.05) !important;
    transition: all 0.2s ease;
    &:hover { background: rgba(var(--v-theme-surface), 0.8) !important; }
    &.v-field--focused { background: rgb(var(--v-theme-surface)) !important; }
  }
  :deep(.v-field__outline) { --v-field-border-opacity: 0 !important; }
}

.contract-code-badge {
  background: rgba(var(--v-theme-primary), 0.1);
  color: rgb(var(--v-theme-primary));
  font-family: var(--ds-font-family);
  font-weight: 800;
  padding: 4px 10px;
  border-radius: 8px;
  font-size: 0.8rem;
}

.currency-label {
  font-size: 0.75rem;
  opacity: 0.6;
  font-weight: 600;
  margin-right: 2px;
}

.premium-data-table {
  background: transparent !important;
  :deep(thead) {
    background: rgba(var(--v-theme-on-surface), 0.02);
    th {
      font-weight: 700 !important;
      text-transform: uppercase;
      font-size: 0.75rem !important;
      letter-spacing: 0.5px;
      color: rgba(var(--v-theme-on-surface), 0.6) !important;
      height: 56px !important;
    }
  }
  :deep(tbody tr) {
    transition: all 0.2s ease;
    &:hover { background: rgba(var(--v-theme-primary), 0.04) !important; }
  }
}

.status-chip-bold {
  font-weight: 700;
  letter-spacing: 0.5px;
}

.date-cell {
  display: flex;
  align-items: center;
  font-size: 0.85rem;
  font-weight: 500;
  opacity: 0.85;
}

.premium-empty-state {
  text-align: center;
  .empty-state-visual {
    width: min(96px, 20vw);
    height: min(96px, 20vw);
    min-width: 64px;
    min-height: 64px;
    margin: 0 auto;
    border-radius: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 12px 24px rgba(var(--v-theme-primary), 0.3);
  }
}

.premium-btn {
  font-weight: 700;
  letter-spacing: 0.5px;
  border-radius: 16px;
  text-transform: none;
}

.shadow-primary { box-shadow: 0 8px 20px rgba(var(--brand-primary-rgb), 0.3) !important; }
.shadow-xs { box-shadow: 0 2px 8px rgba(0,0,0,0.05); }
.shadow-hover { &:hover { box-shadow: 0 12px 30px rgba(0,0,0,0.1) !important; } }

.no-scrollbar {
  -ms-overflow-style: none;
  scrollbar-width: none;
  &::-webkit-scrollbar { display: none; }
}

.hover-link {
  transition: color 0.2s ease;
  &:hover { color: rgb(var(--v-theme-secondary)) !important; }
}

.contract-mobile-card {
  border-radius: 12px;
}
.finance-card-actions {
  border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}
</style>
