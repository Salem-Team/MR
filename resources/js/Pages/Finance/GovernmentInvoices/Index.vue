<script setup lang="ts">
import { useBreakpoints } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { formatDate } from '@/utils/date'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  governmentInvoices: any
  stats?: {
    total: number
    draft: number
    submitted: number
    approved: number
    rejected: number
    paid: number
    from_custody?: number
  }
  filters?: {
    search?: string
    status?: string
    source?: string
    employee_id?: string
    sort?: string
    direction?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
  employeeFilter?: Array<{ id: number; name: string }>
}>()

const { showConfirmDelete, showAlert } = useDialog()
const layoutBp = useBreakpoints({ nav: 920 })
const showMobileCards = layoutBp.smaller('nav')

const { canCreate, canEdit, canDelete } = useCrudCan(
  { create: 'finance.government_invoices.create', edit: 'finance.government_invoices.edit', delete: 'finance.government_invoices.delete' },
  () => props.can,
)

// ── Filters ────────────────────────────────────────────────────────
const search         = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedSource = ref(props.filters?.source || '')
const selectedEmployee = ref(props.filters?.employee_id || '')
const itemsPerPage   = ref(props.governmentInvoices?.per_page || 15)
const page           = ref((props.governmentInvoices?.current_page || 1) - 1)
const sortBy         = ref(props.filters?.sort || 'created_at')
const orderBy        = ref(props.filters?.direction || 'desc')

watch(() => props.governmentInvoices?.current_page, (v) => { if (v) page.value = v - 1 })

// ── Table ─────────────────────────────────────────────────────────
const headers = [
  { title: 'رقم الفاتورة', key: 'invoice_number', sortable: true },
  { title: 'الجهة الحكومية', key: 'government_entity', sortable: true },
  { title: 'المبلغ', key: 'amount', sortable: true },
  { title: 'المصدر', key: 'source', sortable: false },
  { title: 'الموظف / العهدة', key: 'employee', sortable: false },
  { title: 'الحالة', key: 'status', sortable: true },
  { title: 'التاريخ', key: 'invoice_date', sortable: true },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const list = computed(() => {
  if (!props.governmentInvoices?.data) return []
  return props.governmentInvoices.data.map((inv: any) => ({
    ...inv,
    status_color: statusColor(inv.status),
    status_label: statusLabel(inv.status),
  }))
})

const total = computed(() => props.governmentInvoices?.total || 0)

// ── Helpers ───────────────────────────────────────────────────────
function statusColor(s: string) {
  return ({ draft: 'secondary', submitted: 'info', approved: 'success', rejected: 'error', paid: 'success' } as any)[s] || 'default'
}
function statusLabel(s: string) {
  return ({ draft: 'مسودة', submitted: 'مقدمة', approved: 'موافق عليها', rejected: 'مرفوضة', paid: 'مدفوعة' } as any)[s] || s
}
function formatCurrency(amount: number, currency = 'EGP') {
  return new Intl.NumberFormat('ar-EG', { style: 'currency', currency, minimumFractionDigits: 2 }).format(amount ?? 0)
}

// ── Navigation ────────────────────────────────────────────────────
function applyFilters(newPage = 1) {
  router.get('/finance/government-invoices', {
    search:      search.value || undefined,
    status:      selectedStatus.value || undefined,
    source:      selectedSource.value || undefined,
    employee_id: selectedEmployee.value || undefined,
    page:        newPage,
    per_page:    itemsPerPage.value,
    sort:        sortBy.value,
    direction:   orderBy.value,
  }, { preserveState: true, preserveScroll: true })
}

function updateOptions(options: any) {
  if (options.sortBy?.length) { sortBy.value = options.sortBy[0]?.key; orderBy.value = options.sortBy[0]?.order }
  page.value = options.page
  itemsPerPage.value = options.itemsPerPage
  applyFilters(options.page + 1)
}

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / (itemsPerPage.value || 15))))
const hasFilters = computed(() => !!(search.value || selectedStatus.value || selectedSource.value || selectedEmployee.value))
const activeFiltersCount = computed(() => {
  let count = 0
  if (String(search.value || '').trim())
    count += 1
  if (selectedStatus.value)
    count += 1
  if (selectedSource.value)
    count += 1
  if (selectedEmployee.value)
    count += 1
  return count
})
const quickStats = computed(() => {
  if (!props.stats)
    return []

  return [
    { key: 'total', label: 'الإجمالي', value: props.stats.total || 0, icon: 'tabler-building-bank', color: 'primary' },
    { key: 'draft', label: 'مسودة', value: props.stats.draft || 0, icon: 'tabler-file-pencil', color: 'secondary' },
    { key: 'submitted', label: 'مقدمة', value: props.stats.submitted || 0, icon: 'tabler-send', color: 'info' },
    { key: 'approved_paid', label: 'موافق/مدفوع', value: (props.stats.approved || 0) + (props.stats.paid || 0), icon: 'tabler-check-circle', color: 'success' },
    { key: 'rejected', label: 'مرفوضة', value: props.stats.rejected || 0, icon: 'tabler-x-circle', color: 'error' },
    { key: 'custody', label: 'من عهد موظفين', value: props.stats.from_custody || 0, icon: 'tabler-user-dollar', color: 'warning' },
  ]
})

function resetFilters() {
  search.value = ''; selectedStatus.value = ''; selectedSource.value = ''; selectedEmployee.value = ''
  page.value = 0
  applyFilters(1)
}

async function confirmDelete(item: { id: number; invoice_number: string }) {
  if (!(await showConfirmDelete(`هل أنت متأكد من حذف الفاتورة ${item.invoice_number}؟`))) return
  router.delete(`/finance/government-invoices/${item.id}`, {
    preserveScroll: true,
    onError: (e: any) => { if (e?.delete) showAlert(e.delete, 'error') },
  })
}

const sourceOptions = [
  { title: 'الكل', value: '' },
  { title: 'يدوي', value: 'manual' },
  { title: 'من عهدة موظف', value: 'custody' },
]
const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'مسودة', value: 'draft' },
  { title: 'مقدمة', value: 'submitted' },
  { title: 'موافق عليها', value: 'approved' },
  { title: 'مرفوضة', value: 'rejected' },
  { title: 'مدفوعة', value: 'paid' },
]
const employeeOptions = computed(() => [
  { title: 'كل الموظفين', value: '' },
  ...(props.employeeFilter?.map(e => ({ title: e.name, value: String(e.id) })) ?? []),
])
</script>

<template>
  <Head title="الفواتير الحكومية" />

  <div class="gov-invoices-page" dir="rtl">

    <!-- ─── Header ─────────────────────────────────────────────────── -->
    <VCard class="page-header-card mb-5" elevation="0">
      <VCardText class="pa-5">
        <div class="d-flex align-center justify-space-between flex-wrap gap-4">
          <div class="d-flex align-center gap-4">
            <VAvatar color="warning" variant="tonal" size="52" rounded="lg">
              <VIcon icon="tabler-building-bank" size="28" />
            </VAvatar>
            <div>
              <h1 class="text-h5 font-weight-bold mb-1">الفواتير الحكومية</h1>
              <p class="text-body-2 text-medium-emphasis mb-0">يدوية + من عهد الموظفين</p>
            </div>
          </div>
          <VBtn
            v-if="canCreate"
            color="warning"
            variant="elevated"
            prepend-icon="tabler-plus"
            @click="$inertia.visit('/finance/government-invoices/create')"
          >
            فاتورة حكومية جديدة
          </VBtn>
        </div>
      </VCardText>
    </VCard>

    <!-- ─── Stats Cards ─────────────────────────────────────────────── -->
    <VRow v-if="quickStats.length" class="mb-5">
      <VCol
        v-for="item in quickStats"
        :key="item.key"
        cols="6"
        sm="4"
        md="2"
      >
        <VCard class="stat-card" elevation="0">
          <VCardText class="text-center pa-3">
            <VAvatar :color="item.color" variant="tonal" size="36" class="mb-2">
              <VIcon :icon="item.icon" size="18" />
            </VAvatar>
            <div class="text-h6 font-weight-bold">{{ item.value }}</div>
            <div class="text-caption text-medium-emphasis">{{ item.label }}</div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- ─── Main Table Card ──────────────────────────────────────────── -->
    <VCard class="main-card" elevation="0">
      <VCardTitle class="section-title pa-4 pb-3 d-flex align-center justify-space-between flex-wrap gap-3">
        <div>
          <VIcon icon="tabler-list" start color="warning" />
          قائمة الفواتير الحكومية
        </div>
        <VBtn
          v-if="canCreate"
          color="warning"
          variant="tonal"
          size="small"
          prepend-icon="tabler-plus"
          @click="$inertia.visit('/finance/government-invoices/create')"
        >
          جديدة
        </VBtn>
      </VCardTitle>
      <VDivider />

      <VCardText class="pa-4">
        <!-- ─── Filters Row ─── -->
        <div class="d-flex align-center justify-space-between flex-wrap gap-2 mb-3">
          <div class="d-flex align-center gap-2">
            <VIcon icon="tabler-filter" size="18" class="text-medium-emphasis" />
            <span class="text-body-2 text-medium-emphasis">تصفية النتائج</span>
            <VChip
              v-if="activeFiltersCount"
              size="small"
              color="warning"
              variant="tonal"
            >
              {{ activeFiltersCount }} فلاتر نشطة
            </VChip>
          </div>
          <div class="text-body-2 text-medium-emphasis">
            {{ total }} نتيجة
          </div>
        </div>

        <VRow class="mb-2" align="center">
          <VCol cols="12" sm="6" md="3">
            <AppTextField
              v-model="search"
              placeholder="بحث برقم الفاتورة أو الجهة..."
              prepend-inner-icon="tabler-search"
              clearable density="compact"
              @update:model-value="applyFilters(1)"
            />
          </VCol>
          <VCol cols="6" sm="3" md="2">
            <AppSelect
              v-model="selectedStatus"
              :items="statusOptions"
              placeholder="الحالة" clearable density="compact"
              @update:model-value="applyFilters(1)"
            />
          </VCol>
          <VCol cols="6" sm="3" md="2">
            <AppSelect
              v-model="selectedSource"
              :items="sourceOptions"
              placeholder="المصدر" clearable density="compact"
              @update:model-value="applyFilters(1)"
            />
          </VCol>
          <VCol v-if="employeeFilter?.length" cols="6" sm="3" md="2">
            <AppSelect
              v-model="selectedEmployee"
              :items="employeeOptions"
              placeholder="الموظف" clearable density="compact"
              @update:model-value="applyFilters(1)"
            />
          </VCol>
          <VCol v-if="hasFilters" cols="6" sm="3" md="2">
            <VBtn variant="tonal" color="secondary" size="small" prepend-icon="tabler-eraser" @click="resetFilters">
              مسح
            </VBtn>
          </VCol>
        </VRow>

        <!-- ─── Mobile Cards ─── -->
        <template v-if="showMobileCards">
          <template v-if="list.length">
            <VCard
              v-for="item in list" :key="item.id"
              class="mobile-invoice-card mb-3" elevation="0"
            >
              <VCardText class="pa-4">
                <div class="d-flex align-start justify-space-between gap-2 mb-2">
                  <Link :href="`/finance/government-invoices/${item.id}`" class="text-primary font-weight-bold text-decoration-none text-body-1">
                    {{ item.invoice_number || `GOV-${item.id}` }}
                  </Link>
                  <div class="d-flex gap-1 flex-wrap">
                    <VChip :color="item.status_color" size="x-small" label>{{ item.status_label }}</VChip>
                    <VChip :color="item.source === 'custody' ? 'warning' : 'default'" size="x-small" variant="tonal">
                      {{ item.source === 'custody' ? 'من عهدة' : 'يدوي' }}
                    </VChip>
                  </div>
                </div>

                <div class="text-body-2 font-weight-medium mb-1">{{ item.government_entity || '—' }}</div>
                <div class="text-h6 font-weight-bold text-warning mb-2">{{ formatCurrency(item.amount, item.currency) }}</div>

                <!-- Employee/Custody info (custody-sourced only) -->
                <div v-if="item.source === 'custody'" class="custody-info-row pa-2 rounded-lg mb-2">
                  <div class="d-flex align-center gap-2 flex-wrap">
                    <VIcon icon="tabler-user" size="14" color="warning" />
                    <span class="text-caption font-weight-bold">{{ item.employee_name || '—' }}</span>
                    <span v-if="item.custody_code" class="text-caption text-medium-emphasis">
                      |
                      <a :href="`/custodies/${item.custody_id}`" class="text-warning">{{ item.custody_code }}</a>
                    </span>
                  </div>
                </div>

                <div class="text-caption text-medium-emphasis">
                  {{ item.invoice_date ? formatDate(item.invoice_date) : '—' }}
                </div>

                <div class="d-flex gap-2 mt-3 pt-2" style="border-top: 1px solid rgba(var(--v-border-color),0.1)">
                  <VBtn size="small" variant="tonal" color="primary" prepend-icon="tabler-eye" @click="router.visit(`/finance/government-invoices/${item.id}`)">عرض</VBtn>
                  <VBtn v-if="canEdit && ['draft','submitted'].includes(item.status)" size="small" variant="tonal" color="info" prepend-icon="tabler-edit" @click="router.visit(`/finance/government-invoices/${item.id}/edit`)">تعديل</VBtn>
                  <VBtn v-if="canDelete && ['draft','submitted'].includes(item.status)" size="small" variant="tonal" color="error" prepend-icon="tabler-trash" @click="confirmDelete(item)">حذف</VBtn>
                </div>
              </VCardText>
            </VCard>
          </template>
          <DsEmptyState v-else compact title="لا توجد فواتير حكومية" icon="tabler-building-bank">
            <VBtn v-if="hasFilters" variant="tonal" color="secondary" @click="resetFilters">مسح المرشحات</VBtn>
            <VBtn v-else-if="canCreate" color="warning" prepend-icon="tabler-plus" @click="router.visit('/finance/government-invoices/create')">إنشاء فاتورة</VBtn>
          </DsEmptyState>
          <div v-if="list.length && totalPages > 1" class="d-flex justify-center pt-3">
            <VPagination :model-value="page + 1" :length="totalPages" :total-visible="5" rounded="circle" @update:model-value="v => applyFilters(v)" />
          </div>
        </template>

        <!-- ─── Desktop Table ─── -->
        <VDataTableServer
          v-else
          v-model:page="page"
          v-model:items-per-page="itemsPerPage"
          :headers="headers"
          :items="list"
          :items-length="total"
          :loading="false"
          class="gov-table"
          @update:options="updateOptions"
        >
          <template #item.invoice_number="{ item }">
            <Link :href="`/finance/government-invoices/${item.id}`" class="text-primary font-weight-bold text-decoration-none">
              {{ item.invoice_number || `GOV-${item.id}` }}
            </Link>
          </template>

          <template #item.amount="{ item }">
            <span class="font-weight-bold text-warning">{{ formatCurrency(item.amount, item.currency) }}</span>
          </template>

          <template #item.source="{ item }">
            <VChip
              :color="item.source === 'custody' ? 'warning' : 'default'"
              size="small"
              variant="tonal"
              :prepend-icon="item.source === 'custody' ? 'tabler-user-dollar' : 'tabler-pencil'"
            >
              {{ item.source === 'custody' ? 'من عهدة' : 'يدوي' }}
            </VChip>
          </template>

          <template #item.employee="{ item }">
            <div v-if="item.source === 'custody'" class="employee-cell">
              <div class="d-flex align-center gap-2">
                <VAvatar color="warning" variant="tonal" size="28">
                  <VIcon icon="tabler-user" size="15" />
                </VAvatar>
                <div>
                  <div class="text-body-2 font-weight-bold">{{ item.employee_name || '—' }}</div>
                  <a v-if="item.custody_code" :href="`/custodies/${item.custody_id}`" class="text-caption text-warning text-decoration-none">
                    <VIcon icon="tabler-wallet" size="12" class="me-1" />{{ item.custody_code }}
                  </a>
                </div>
              </div>
            </div>
            <span v-else class="text-caption text-medium-emphasis">
              <VIcon icon="tabler-user" size="14" class="me-1" />
              {{ item.creator_name || '—' }}
            </span>
          </template>

          <template #item.status="{ item }">
            <VChip :color="item.status_color" size="small" label>{{ item.status_label }}</VChip>
          </template>

          <template #item.invoice_date="{ item }">
            <span class="text-body-2">{{ item.invoice_date ? formatDate(item.invoice_date) : '—' }}</span>
          </template>

          <template #item.actions="{ item }">
            <div class="d-flex gap-1">
              <VBtn icon size="x-small" variant="text" color="primary" @click="$inertia.visit(`/finance/government-invoices/${item.id}`)">
                <VIcon icon="tabler-eye" size="17" />
                <VTooltip activator="parent">عرض</VTooltip>
              </VBtn>
              <VBtn v-if="canEdit && ['draft','submitted'].includes(item.status)" icon size="x-small" variant="text" color="info" @click="$inertia.visit(`/finance/government-invoices/${item.id}/edit`)">
                <VIcon icon="tabler-edit" size="17" />
                <VTooltip activator="parent">تعديل</VTooltip>
              </VBtn>
              <VBtn v-if="canDelete && ['draft','submitted'].includes(item.status)" icon size="x-small" variant="text" color="error" @click="confirmDelete(item)">
                <VIcon icon="tabler-trash" size="17" />
                <VTooltip activator="parent">حذف</VTooltip>
              </VBtn>
            </div>
          </template>

          <template #no-data>
            <DsEmptyState compact title="لا توجد فواتير حكومية" icon="tabler-building-bank">
              <VBtn v-if="hasFilters" variant="tonal" color="secondary" @click="resetFilters">مسح المرشحات</VBtn>
              <VBtn v-else-if="canCreate" color="warning" prepend-icon="tabler-plus" @click="router.visit('/finance/government-invoices/create')">إنشاء فاتورة</VBtn>
            </DsEmptyState>
          </template>
        </VDataTableServer>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
.gov-invoices-page {
  padding: 12px;
  @media (min-width: 600px) { padding: 16px; }
  @media (min-width: 960px) {
    padding: 20px;
    max-width: min(1400px, var(--app-content-max-width, 100%));
    margin-inline: auto;
  }
}

.page-header-card {
  border: 1px solid rgba(var(--v-border-color), 0.2);
  border-radius: 14px !important;
  background: linear-gradient(135deg,
    rgba(var(--v-theme-warning), 0.06) 0%,
    rgba(var(--v-theme-surface), 1) 60%
  );
}

.stat-card {
  border: 1px solid rgba(var(--v-border-color), 0.18);
  border-radius: 12px !important;
  transition: transform 0.2s;
  &:hover { transform: translateY(-2px); }
}

.main-card {
  border: 1px solid rgba(var(--v-border-color), 0.2);
  border-radius: 14px !important;
}

.section-title { font-size: 0.9rem; font-weight: 700; }

.mobile-invoice-card {
  border: 1px solid rgba(var(--v-border-color), 0.18);
  border-radius: 12px !important;
  transition: box-shadow 0.2s;
  &:hover { box-shadow: 0 2px 12px rgba(0,0,0,0.08) !important; }
}

.custody-info-row {
  background: rgba(var(--v-theme-warning), 0.07);
  border: 1px solid rgba(var(--v-theme-warning), 0.2);
}

// ── Table enhancements ──
.gov-table :deep(thead tr) { background: rgba(var(--v-theme-warning), 0.06); }
.gov-table :deep(thead th) { font-weight: 700; }
.gov-table :deep(tbody tr:nth-child(even)) { background: rgba(var(--v-theme-surface-variant), 0.08); }
.gov-table :deep(tbody tr.custody-row) { background: rgba(var(--v-theme-warning), 0.03); }

.employee-cell { min-width: 160px; }
</style>
