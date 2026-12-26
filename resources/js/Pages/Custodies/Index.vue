<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { computed, ref, watch } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { useBreakpoints } from '@vueuse/core'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import { formatDateTime } from '@/utils/date'
import { paymentMethodLabel } from '@/constants/paymentMethods'

const props = defineProps<{
  custodies: any
  stats: {
    total: number
    pending_accountant: number
    pending_admin: number
    approved: number
    closed: number
    settled: number
  }
  employees: Array<{ id: number; name: string }>
  branches: Array<{ id: number; name: string }>
  filters: {
    status?: string
    employee_id?: string
    branch_id?: string
    search?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean }
}>()
/** توحيد breakpoint مع السايدبار والشريط السفلي (920px) */
const layoutBp = useBreakpoints({ nav: 920, narrow: 600 })
const showMobileCards = layoutBp.smaller('nav')
const isNarrowPhone = layoutBp.smaller('narrow')
/** على الشاشات الضيقة نطوي التصفية افتراضياً لتوفير مساحة */
const showMobileFilters = ref(false)

const { showConfirmDelete, showAlert } = useDialog()
const inertiaPage = usePage()

const custodyBanner = computed(() => {
  const p = inertiaPage.props as { flash?: { success?: string; error?: string }; errors?: Record<string, string | string[]> }
  const f = p.flash
  if (f?.success)
    return { type: 'success' as const, text: String(f.success) }
  if (f?.error)
    return { type: 'error' as const, text: String(f.error) }
  const bag = p.errors?.error
  if (typeof bag === 'string' && bag.trim())
    return { type: 'error' as const, text: bag }
  if (Array.isArray(bag) && bag[0])
    return { type: 'error' as const, text: String(bag[0]) }
  return null
})

const { canCreate, canEdit, canDelete } = useCrudCan(
  { create: 'finance.custodies.create', edit: 'finance.custodies.edit', delete: 'finance.custodies.delete' },
  () => props.can,
)

/** إن وُجدت أخطاء في الـ props أو تأخر التزامن، لا نكسر العرض (شاشة بيضاء) */
const statsSafe = computed(() => ({
  total: props.stats?.total ?? 0,
  pending_accountant: props.stats?.pending_accountant ?? 0,
  pending_admin: props.stats?.pending_admin ?? 0,
  approved: props.stats?.approved ?? 0,
  closed: props.stats?.closed ?? 0,
  settled: props.stats?.settled ?? 0,
}))

const headers = [
  { title: 'الكود', key: 'code', sortable: false },
  { title: 'الموظف', key: 'employee', sortable: false },
  { title: 'المبلغ', key: 'amount', sortable: false },
  { title: 'طريقة الدفع', key: 'payment_method', sortable: false },
  { title: 'المصروفات', key: 'expenses', sortable: false },
  { title: 'المتبقي', key: 'remaining_amount', sortable: false },
  { title: 'تاريخ الإعطاء', key: 'given_at', sortable: false },
  { title: 'تاريخ التجديد', key: 'renewed_at', sortable: false },
  { title: 'الحالة', key: 'status', sortable: false },
  { title: 'الإجراءات', key: 'actions', sortable: false, width: '140' },
]

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedEmployee = ref(props.filters?.employee_id || '')
const selectedBranch = ref(props.filters?.branch_id || '')
const itemsPerPage = ref(props.custodies?.per_page || 15)
const page = ref((props.custodies?.current_page || 1) - 1)

watch(() => props.custodies?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

watch(() => props.custodies?.per_page, (p) => {
  if (p)
    itemsPerPage.value = p
})

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending_accountant_approval: 'warning',
    pending_admin_approval: 'info',
    approved: 'success',
    closed: 'secondary',
    settled: 'primary',
    rejected: 'error',
  }
  return colors[status] || 'default'
}

const custodiesList = computed(() => {
  if (!props.custodies?.data)
    return []
  return props.custodies.data.map((custody: any) => ({
    ...custody,
    status_color: getStatusColor(custody.status),
    status_label: custody.status_label || custody.status,
  }))
})

const totalCustodies = computed(() => props.custodies?.total || 0)

const custodiesTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalCustodies.value / per))
})

function updateOptions(options: any) {
  page.value = options.page - 1
  itemsPerPage.value = options.itemsPerPage
  const nextPage = options.page
  const nextPer = options.itemsPerPage
  try {
    const base = typeof window !== 'undefined' ? window.location.origin : 'http://localhost'
    const url = new URL(String(inertiaPage.url || '/custodies'), base)
    const curPage = url.searchParams.get('page')
    const curPer = url.searchParams.get('per_page')
    if (curPage !== null && curPer !== null
      && String(curPage) === String(nextPage)
      && String(curPer) === String(nextPer))
      return
  }
  catch {
    /* proceed */
  }
  router.get('/custodies', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    employee_id: selectedEmployee.value || undefined,
    branch_id: selectedBranch.value || undefined,
    page: nextPage,
    per_page: nextPer,
  }, { preserveState: true, preserveScroll: true })
}

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'في انتظار المحاسب', value: 'pending_accountant_approval' },
  { title: 'في انتظار الأدمن', value: 'pending_admin_approval' },
  { title: 'معتمدة', value: 'approved' },
  { title: 'مغلقة', value: 'closed' },
  { title: 'مسواة', value: 'settled' },
]

const employeeOptions = computed(() => {
  const options = [{ title: 'الكل', value: '' }]
  if (props.employees?.length)
    props.employees.forEach(emp => options.push({ title: emp.name, value: String(emp.id) }))

  return options
})

const branchOptions = computed(() => {
  const options = [{ title: 'الكل', value: '' }]
  if (props.branches?.length)
    props.branches.forEach(b => options.push({ title: b.name, value: String(b.id) }))

  return options
})

function applyFilters() {
  page.value = 0
  router.get('/custodies', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    employee_id: selectedEmployee.value || undefined,
    branch_id: selectedBranch.value || undefined,
    page: 1,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

function clearFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedEmployee.value = ''
  selectedBranch.value = ''
  page.value = 0
  router.get('/custodies', { page: 1, per_page: itemsPerPage.value }, { preserveState: true, preserveScroll: true })
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount)
}

const perPageItems = [
  { value: 10, title: '10' },
  { value: 15, title: '15' },
  { value: 25, title: '25' },
  { value: 50, title: '50' },
]

function updatePerPage(val: number) {
  itemsPerPage.value = val
  router.get('/custodies', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    employee_id: selectedEmployee.value || undefined,
    branch_id: selectedBranch.value || undefined,
    page: 1,
    per_page: val,
  }, { preserveState: true, preserveScroll: true })
}

const deletingCustodyId = ref<number | null>(null)

async function deleteCustody(custody: { id: number; code?: string }) {
  if (deletingCustodyId.value !== null)
    return

  const custodyCode = custody.code ? ` (${custody.code})` : ''
  const confirmed = await showConfirmDelete(`هل أنت متأكد من حذف هذه العهدة${custodyCode}؟`)
  if (!confirmed)
    return

  deletingCustodyId.value = custody.id
  router.delete(`/custodies/${custody.id}`, {
    preserveScroll: true,
    onFinish: () => {
      deletingCustodyId.value = null
    },
    onError: (errs) => {
      const e = errs?.error
      const msg = typeof e === 'string' ? e : Array.isArray(e) ? e.join(' ') : Object.values(errs || {}).flat().filter(Boolean).join(' ')
      showAlert(msg || 'تعذر حذف العهدة. قد تكون مرتبطة بمصروفات أو بقيد محاسبي.', 'error')
    },
  })
}

function goToPage(newPage: number) {
  if (newPage < 1 || newPage === page.value + 1)
    return
  page.value = newPage - 1
  router.get('/custodies', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    employee_id: selectedEmployee.value || undefined,
    branch_id: selectedBranch.value || undefined,
    page: newPage,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const hasActiveFilters = computed(() =>
  !!(search.value || selectedStatus.value || selectedEmployee.value || selectedBranch.value),
)

const emptyCustodiesDescription = computed(() =>
  hasActiveFilters.value
    ? 'لا توجد نتائج تطابق الفلاتر الحالية. جرّب تغيير معايير البحث أو مسح المرشحات.'
    : 'لا توجد عهدة مسجّلة بعد. أضف عهدة جديدة لتتبّع المبالغ والمصروفات والتجديد من لوحة واحدة.',
)

watch(
  showMobileCards,
  (mobile) => {
    if (!mobile)
      showMobileFilters.value = true
  },
  { immediate: true },
)

function custodyMetaLine(item: any): string {
  return item.purpose || ''
}
</script>

<template>
  <Head title="العهد المالية" />

  <div class="premium-page-container custodies-index-page" dir="rtl">
    <VAlert
      v-if="custodyBanner"
      :type="custodyBanner.type === 'success' ? 'success' : 'error'"
      variant="tonal"
      closable
      class="mb-4"
      rounded="lg"
    >
      {{ custodyBanner.text }}
    </VAlert>
    <div class="page-header-wrapper mb-4 mb-md-6">
      <AppPageHeader
        variant="gradient"
        title="إدارة العهد المالية"
        icon="tabler-wallet"
      >
        <template #actions>
          <div class="custodies-header-actions">
            <VBtn
              variant="tonal"
              color="white"
              prepend-icon="tabler-file-report"
              href="/custodies/reports/employee-file"
              class="custody-action-btn"
              size="default"
            >
              <span class="custody-action-label">ملف العهدة للموظفين</span>
            </VBtn>
            <VBtn
              v-if="canCreate"
              color="white"
              prepend-icon="tabler-plus"
              size="default"
              class="page-header-btn custody-action-btn custody-action-btn--primary"
              @click="router.visit('/custodies/create')"
            >
              <span class="custody-action-label">إضافة عهدة جديدة</span>
            </VBtn>
          </div>
        </template>
      </AppPageHeader>
    </div>

    <VRow class="match-height mb-2 custodies-stats-row custodies-stats-row--scroll">
      <VCol cols="6" sm="4" md="4" lg="2">
        <VCard class="glass-card custody-index-stat primary-gradient h-100">
          <VCardText class="pa-3 pa-sm-4">
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-80 text-truncate">
                  إجمالي العهد
                </p>
                <h3 class="text-h5 text-sm-h4 font-weight-bold counter-value mb-0">
                  {{ statsSafe.total }}
                </h3>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0">
                <VIcon icon="tabler-wallet" :size="isNarrowPhone ? 26 : 30" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="4" md="4" lg="2">
        <VCard class="glass-card stat-card warning-gradient h-100">
          <VCardText class="pa-3 pa-sm-4">
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-80 text-truncate">
                  انتظار المحاسب
                </p>
                <h3 class="text-h5 text-sm-h4 font-weight-bold counter-value mb-0">
                  {{ statsSafe.pending_accountant }}
                </h3>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0">
                <VIcon icon="tabler-clock" :size="isNarrowPhone ? 26 : 30" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="4" md="4" lg="2">
        <VCard class="glass-card custody-index-stat info-gradient h-100">
          <VCardText class="pa-3 pa-sm-4">
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-80 text-truncate">
                  انتظار الأدمن
                </p>
                <h3 class="text-h5 text-sm-h4 font-weight-bold counter-value mb-0">
                  {{ statsSafe.pending_admin }}
                </h3>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0">
                <VIcon icon="tabler-user-check" :size="isNarrowPhone ? 26 : 30" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="4" md="4" lg="2">
        <VCard class="glass-card custody-index-stat success-gradient h-100">
          <VCardText class="pa-3 pa-sm-4">
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-80 text-truncate">
                  معتمدة
                </p>
                <h3 class="text-h5 text-sm-h4 font-weight-bold counter-value mb-0">
                  {{ statsSafe.approved }}
                </h3>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0">
                <VIcon icon="tabler-circle-check" :size="isNarrowPhone ? 26 : 30" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="4" md="4" lg="2">
        <VCard class="glass-card custody-index-stat secondary-gradient h-100">
          <VCardText class="pa-3 pa-sm-4">
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-80 text-truncate">
                  مغلقة
                </p>
                <h3 class="text-h5 text-sm-h4 font-weight-bold counter-value mb-0">
                  {{ statsSafe.closed }}
                </h3>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0">
                <VIcon icon="tabler-lock" :size="isNarrowPhone ? 26 : 30" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="4" md="4" lg="2">
        <VCard class="glass-card custody-index-stat primary-gradient h-100 custody-stat-settled">
          <VCardText class="pa-3 pa-sm-4">
            <div class="d-flex align-center justify-space-between gap-2">
              <div class="min-w-0">
                <p class="text-overline mb-1 opacity-80 text-truncate">
                  مسواة
                </p>
                <h3 class="text-h5 text-sm-h4 font-weight-bold counter-value mb-0">
                  {{ statsSafe.settled }}
                </h3>
              </div>
              <div class="stat-icon-wrapper flex-shrink-0">
                <VIcon icon="tabler-checks" :size="isNarrowPhone ? 26 : 30" />
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VCard class="glass-card table-wrapper-card custodies-table-card mt-4">
      <VCardItem class="pb-0 pt-4 pt-sm-6 px-4 px-sm-6">
        <VCardTitle class="text-h5 font-weight-bold">
          قائمة العهد
        </VCardTitle>
        <VCardSubtitle class="text-body-2">
          بحث، تصفية، ومتابعة حالات الموافقة من أي جهاز
        </VCardSubtitle>
      </VCardItem>

      <VCardText class="pt-2 pb-4 px-4 px-sm-6 custody-index-card-text">
        <div v-if="showMobileCards" class="custodies-mobile-filter-bar">
          <VBtn
            block
            rounded="lg"
            height="48"
            variant="tonal"
            color="primary"
            class="custodies-filter-toggle"
            :aria-expanded="showMobileFilters ? 'true' : 'false'"
            @click="showMobileFilters = !showMobileFilters"
          >
            <VIcon
              :icon="showMobileFilters ? 'tabler-chevron-up' : 'tabler-adjustments-horizontal'"
              class="me-2 flex-shrink-0"
              size="22"
            />
            <span class="custodies-filter-toggle__label">بحث وتصفية</span>
            <VChip
              v-if="hasActiveFilters"
              size="x-small"
              class="ms-2 flex-shrink-0"
              color="primary"
              variant="flat"
            >
              نشط
            </VChip>
          </VBtn>
        </div>

        <VExpandTransition>
          <div
            v-show="!showMobileCards || showMobileFilters"
            class="filter-glass-container mb-4 mb-md-6 mt-2"
          >
            <VRow>
              <VCol cols="12" md="5">
                <AppTextField
                  v-model="search"
                  placeholder="بحث بالكود، الغرض، أو اسم الموظف..."
                  prepend-inner-icon="tabler-search"
                  class="premium-search"
                  clearable
                  @keyup.enter="applyFilters"
                />
              </VCol>
              <VCol cols="12" sm="6" md="3">
                <AppSelect
                  v-model="selectedStatus"
                  :items="statusOptions"
                  item-title="title"
                  item-value="value"
                  placeholder="الحالة"
                  prepend-inner-icon="tabler-filter"
                  clearable
                />
              </VCol>
              <VCol cols="12" sm="6" md="4">
                <AppSelect
                  v-model="selectedEmployee"
                  :items="employeeOptions"
                  item-title="title"
                  item-value="value"
                  placeholder="الموظف"
                  prepend-inner-icon="tabler-user"
                  clearable
                />
              </VCol>
              <VCol cols="12" sm="6" md="4">
                <AppSelect
                  v-model="selectedBranch"
                  :items="branchOptions"
                  item-title="title"
                  item-value="value"
                  placeholder="الفرع"
                  prepend-inner-icon="tabler-building"
                  clearable
                />
              </VCol>
              <VCol cols="12" sm="6" md="2" class="d-flex flex-wrap align-center gap-2">
                <VBtn color="primary" class="premium-btn flex-grow-1" min-width="120" @click="applyFilters">
                  تطبيق
                </VBtn>
                <VBtn
                  v-if="hasActiveFilters"
                  variant="tonal"
                  color="secondary"
                  class="flex-grow-1"
                  min-width="100"
                  @click="clearFilters"
                >
                  مسح
                </VBtn>
              </VCol>
              <VCol cols="12" md="2" class="d-flex align-center">
                <div class="d-flex align-center gap-2 w-100 flex-wrap">
                  <span class="text-caption opacity-70 text-no-wrap">عرض:</span>
                  <AppSelect
                    :model-value="itemsPerPage"
                    :items="perPageItems"
                    item-title="title"
                    item-value="value"
                    density="compact"
                    class="flex-grow-1 custody-per-page-select"
                    hide-details
                    @update:model-value="(v) => updatePerPage(Number(v))"
                  />
                </div>
              </VCol>
            </VRow>
          </div>
        </VExpandTransition>

        <!-- موبايل / تابلت: بطاقات -->
        <div v-if="showMobileCards" class="custodies-mobile-wrap">
          <div
            v-if="custodiesList.length"
            class="custodies-mobile-stack"
            role="list"
            aria-label="قائمة العهد"
          >
            <VCard
              v-for="item in custodiesList"
              :key="item.id"
              class="custody-mobile-card mb-3"
              variant="outlined"
              elevation="0"
              role="listitem"
            >
              <VCardText class="pa-4">
                <div class="d-flex justify-space-between align-start gap-2 mb-2">
                  <Link
                    :href="`/custodies/${item.id}`"
                    class="text-primary font-weight-bold text-decoration-none custody-mobile-code min-w-0"
                  >
                    <VIcon icon="tabler-hash" size="18" class="me-1 flex-shrink-0" />
                    {{ item.code }}
                  </Link>
                  <VChip
                    :color="item.status_color"
                    size="small"
                    class="font-weight-bold flex-shrink-0"
                    variant="elevated"
                  >
                    {{ item.status_label }}
                  </VChip>
                </div>

                <div class="text-body-1 font-weight-semibold">
                  {{ item.employee?.name || '—' }}
                </div>
                <div v-if="item.branch?.name" class="mt-1">
                  <BranchChip :branch="item.branch" sm />
                </div>
                <p
                  v-if="custodyMetaLine(item)"
                  class="text-caption text-medium-emphasis mt-1 mb-0 custody-mobile-meta"
                >
                  {{ custodyMetaLine(item) }}
                </p>

                <div class="custody-mobile-metrics mt-3">
                  <div class="custody-mobile-metric">
                    <span class="custody-mobile-metric__label">العهدة</span>
                    <span class="custody-mobile-metric__value text-primary">{{ formatCurrency(item.amount) }}</span>
                  </div>
                  <div class="custody-mobile-metric">
                    <span class="custody-mobile-metric__label">مصروف</span>
                    <span class="custody-mobile-metric__value">{{ formatCurrency(item.total_expenses || 0) }}</span>
                  </div>
                  <div class="custody-mobile-metric">
                    <span class="custody-mobile-metric__label">متبقي</span>
                    <span
                      class="custody-mobile-metric__value font-weight-bold"
                      :class="item.remaining_amount > 0 ? 'text-warning' : 'text-success'"
                    >
                      {{ formatCurrency(item.remaining_amount) }}
                    </span>
                  </div>
                </div>

                <div class="d-flex flex-wrap gap-3 mt-2 text-caption text-medium-emphasis">
                  <span class="d-inline-flex align-center min-w-0">
                    <VIcon icon="tabler-calendar" size="14" class="me-1 opacity-60 flex-shrink-0" />
                    <span class="text-truncate">إعطاء: {{ formatDateTime(item.given_at) }}</span>
                  </span>
                  <span v-if="item.renewed_at" class="d-inline-flex align-center min-w-0">
                    <VIcon icon="tabler-refresh" size="14" class="me-1 opacity-60 flex-shrink-0" />
                    <span class="text-truncate">تجديد: {{ formatDateTime(item.renewed_at) }}</span>
                  </span>
                </div>

                <div class="d-flex flex-wrap gap-2 mt-4 pt-3 custody-mobile-actions">
                  <VBtn
                    size="small"
                    variant="tonal"
                    color="primary"
                    prepend-icon="tabler-eye"
                    @click="router.visit(`/custodies/${item.id}`)"
                  >
                    عرض
                  </VBtn>
                  <VBtn
                    v-if="canEdit"
                    size="small"
                    variant="tonal"
                    color="info"
                    prepend-icon="tabler-edit"
                    @click="router.visit(`/custodies/${item.id}/edit`)"
                  >
                    تعديل
                  </VBtn>
                  <VBtn
                    v-if="canDelete"
                    size="small"
                    variant="tonal"
                    color="error"
                    prepend-icon="tabler-trash"
                    :loading="deletingCustodyId === item.id"
                    :disabled="deletingCustodyId !== null"
                    @click="deleteCustody(item)"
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
            title="لا يوجد عهد مسجّل"
            :description="emptyCustodiesDescription"
            icon="tabler-wallet-off"
          >
            <VBtn
              v-if="hasActiveFilters"
              variant="tonal"
              color="secondary"
              @click="clearFilters"
            >
              مسح الفلاتر
            </VBtn>
            <VBtn
              v-if="canCreate"
              color="primary"
              prepend-icon="tabler-plus"
              @click="router.visit('/custodies/create')"
            >
              إضافة عهدة
            </VBtn>
          </DsEmptyState>

          <div
            v-if="custodiesList.length && custodiesTotalPages > 1"
            class="d-flex justify-center pt-2 pb-1"
          >
            <CrmPagination
              :model-value="page + 1"
              :length="custodiesTotalPages"
              @update:model-value="goToPage"
            />
          </div>
        </div>

        <!-- شاشة واسعة: جدول -->
        <div v-else class="custodies-table-wrapper">
          <VDataTableServer
            :page="page + 1" @update:page="(v: number) => page = v - 1"
            v-model:items-per-page="itemsPerPage"
            :headers="headers"
            :items="custodiesList"
            :items-length="totalCustodies"
            :loading="false"
            item-value="id"
            class="data-table-enhanced custodies-data-table premium-table"
            density="comfortable"
            @update:options="updateOptions"
          >
            <template #no-data>
              <DsEmptyState
                compact
                title="لا يوجد عهد مسجّل"
                :description="emptyCustodiesDescription"
                icon="tabler-wallet-off"
              >
                <VBtn
                  v-if="hasActiveFilters"
                  variant="tonal"
                  color="secondary"
                  @click="clearFilters"
                >
                  مسح الفلاتر
                </VBtn>
                <VBtn
                  v-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  size="large"
                  @click="router.visit('/custodies/create')"
                >
                  إضافة عهدة
                </VBtn>
              </DsEmptyState>
            </template>
            <template #item.code="{ item }">
              <VChip color="primary" variant="tonal" size="small" class="font-weight-medium custody-code-chip">
                {{ item.code }}
              </VChip>
            </template>

            <template #item.employee="{ item }">
              <div class="d-flex flex-column gap-1 py-1">
                <span v-if="item.employee" class="font-weight-medium">{{ item.employee.name }}</span>
                <span v-else class="text-medium-emphasis">—</span>
                <BranchChip v-if="item.branch" :branch="item.branch" sm />
              </div>
            </template>

            <template #item.amount="{ item }">
              <span class="font-weight-bold text-primary custody-amount">{{ formatCurrency(item.amount) }}</span>
            </template>

            <template #item.expenses="{ item }">
              <div class="d-flex flex-column custody-expenses-cell">
                <span class="font-weight-medium">{{ formatCurrency(item.total_expenses || 0) }}</span>
                <span v-if="item.total_expenses > 0" class="text-caption text-medium-emphasis">
                  رسوم: {{ formatCurrency(item.total_fees || 0) }} | أتعاب: {{ formatCurrency(item.total_expenses_operating || 0) }}
                </span>
              </div>
            </template>

            <template #item.payment_method="{ item }">
              {{ paymentMethodLabel(item.payment_method) }}
            </template>

            <template #item.remaining_amount="{ item }">
              <span
                :class="item.remaining_amount > 0 ? 'text-warning' : 'text-success'"
                class="font-weight-medium custody-remaining"
              >
                {{ formatCurrency(item.remaining_amount) }}
              </span>
            </template>

            <template #item.given_at="{ item }">
              <span class="text-body-2">{{ formatDateTime(item.given_at) }}</span>
            </template>

            <template #item.renewed_at="{ item }">
              <span class="text-body-2">{{ formatDateTime(item.renewed_at) }}</span>
            </template>

            <template #item.status="{ item }">
              <VChip :color="item.status_color" size="small" variant="tonal" class="font-weight-medium custody-status-chip">
                {{ item.status_label }}
              </VChip>
            </template>

            <template #item.actions="{ item }">
              <div class="d-flex gap-1 actions-cell">
                <VBtn
                  icon
                  size="small"
                  variant="tonal"
                  color="primary"
                  class="action-btn rounded-lg"
                  @click="router.visit(`/custodies/${item.id}`)"
                >
                  <VIcon icon="tabler-eye" size="20" />
                  <VTooltip activator="parent" location="top">
                    عرض التفاصيل
                  </VTooltip>
                </VBtn>
                <VBtn
                  v-if="canEdit"
                  icon
                  size="small"
                  variant="tonal"
                  color="default"
                  class="action-btn rounded-lg"
                  @click="router.visit(`/custodies/${item.id}/edit`)"
                >
                  <VIcon icon="tabler-edit" size="20" />
                  <VTooltip activator="parent" location="top">
                    تعديل
                  </VTooltip>
                </VBtn>
                <VBtn
                  v-if="canDelete"
                  icon
                  size="small"
                  variant="tonal"
                  color="error"
                  class="action-btn rounded-lg"
                  :loading="deletingCustodyId === item.id"
                  :disabled="deletingCustodyId !== null"
                  @click="deleteCustody(item)"
                >
                  <VIcon icon="tabler-trash" size="20" />
                  <VTooltip activator="parent" location="top">
                    حذف
                  </VTooltip>
                </VBtn>
              </div>
            </template>
          </VDataTableServer>
        </div>
      </VCardText>
    </VCard>

    <VBtn
      v-if="canCreate && showMobileCards"
      class="custody-index-fab"
      color="primary"
      size="large"
      rounded="pill"
      elevation="8"
      aria-label="إضافة عهدة جديدة"
      @click="router.visit('/custodies/create')"
    >
      <VIcon icon="tabler-plus" size="26" />
    </VBtn>
  </div>
</template>

<style scoped lang="scss">
.custodies-header-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  align-items: center;
  flex-shrink: 0;
  @media (max-width: 599px) {
    width: 100%;
    justify-content: stretch;
    .custody-action-btn {
      flex: 1;
      min-width: 0;
    }
  }
}

.custody-action-btn {
  border-radius: 10px;
  min-height: 44px;
  transition: transform 0.15s ease, box-shadow 0.2s ease;
  &:active {
    transform: scale(0.98);
  }
  @media (max-width: 374px) {
    .custody-action-label {
      display: none;
    }
    padding-inline: 12px;
  }
}

.custody-action-btn--primary {
  font-weight: 600;
  color: rgb(var(--v-theme-primary)) !important;
}

/* تمايز بطاقة «مسواة» عن إجمالي العهد (نفس تدرج أساسي) */
.custody-stat-settled {
  opacity: 0.96;
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.12);
}

.custodies-stats-row {
  --v-row-gutter: 10px;
  @media (min-width: 600px) {
    --v-row-gutter: 16px;
  }
}

@media (max-width: 919px) {
  .custodies-stats-row--scroll {
    flex-wrap: nowrap !important;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scroll-snap-type: x mandatory;
    scrollbar-width: thin;
    margin-inline: -6px;
    padding-inline: 6px 10px;
    padding-bottom: 8px;
    mask-image: linear-gradient(to left, transparent 0, #000 12px, #000 calc(100% - 12px), transparent 100%);

    & > .v-col {
      flex: 0 0 auto !important;
      width: min(46vw, 172px) !important;
      max-width: none !important;
      scroll-snap-align: start;
    }
  }
}

.custodies-filters-collapsible:not(.is-open) {
  display: none !important;
}

.custody-index-fab {
  position: fixed;
  inset-inline-end: max(16px, env(safe-area-inset-right, 0px));
  bottom: max(20px, calc(env(safe-area-inset-bottom, 0px) + 12px));
  /* فوق المحتوى وتحت درج السايدبار؛ على الموبايل فوق شريط التبويب السفلي */
  z-index: 1003;
  width: 56px !important;
  height: 56px !important;
  min-width: 56px !important;
  box-shadow: 0 6px 24px rgba(0, 0, 0, 0.2) !important;
}

@media (max-width: 919px) {
  .custody-index-fab {
    bottom: calc(
      var(--app-mobile-bottom-nav-height, 56px) + env(safe-area-inset-bottom, 0px) + 16px
    );
  }
  .custodies-index-page:has(.custody-index-fab) {
    padding-bottom: 5.5rem;
  }
}

.custody-index-card-text {
  overflow: visible;
}

.custodies-mobile-filter-bar {
  margin-top: 0.25rem;
}

.custodies-filter-toggle {
  font-weight: 600;
  letter-spacing: 0.01em;
}

.custodies-filter-toggle__label {
  flex: 1;
  text-align: start;
}

.custodies-mobile-wrap {
  max-width: 100%;
  overflow: visible;
}

.custody-mobile-card {
  border-radius: 14px !important;
  transition: box-shadow 0.2s ease, border-color 0.2s ease;
  &:hover {
    box-shadow: 0 4px 20px rgba(var(--v-theme-on-surface), 0.08);
  }
}

.custody-mobile-code {
  word-break: break-word;
}

.custody-mobile-meta {
  line-height: 1.45;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.custody-mobile-metrics {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
  padding: 10px 12px;
  border-radius: 10px;
  background: rgba(var(--v-theme-on-surface), 0.04);
  border: 1px solid rgba(var(--v-border-color), 0.2);
}

@media (max-width: 380px) {
  .custody-mobile-metrics {
    grid-template-columns: 1fr;
    gap: 10px;
  }
}

.custody-mobile-metric {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
  text-align: center;
  @media (max-width: 380px) {
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
    text-align: start;
  }
}

.custody-mobile-metric__label {
  font-size: 0.7rem;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  opacity: 0.65;
  font-weight: 600;
}

.custody-mobile-metric__value {
  font-size: 0.8125rem;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  line-height: 1.3;
  word-break: break-word;
}

.custody-mobile-actions {
  border-top: 1px solid rgba(var(--v-border-color), 0.35);
}

.custody-per-page-select {
  min-width: 72px;
  max-width: 120px;
}

.custodies-empty-icon {
  color: rgba(var(--v-theme-on-surface), 0.35);
}

.custodies-empty-title {
  font-size: 1.125rem;
  font-weight: 600;
  margin: 0 0 0.5rem 0;
  color: rgba(var(--v-theme-on-surface), 0.9);
}

.custodies-empty-text {
  font-size: 0.875rem;
  color: rgba(var(--v-theme-on-surface), 0.6);
  margin: 0;
}
</style>

<style lang="scss">
/* تدرجات بطاقات الإحصاءات (غير scoped — نفس نمط الفواتير/العملاء) */
.custodies-index-page .custody-index-stat {
  border-radius: 14px !important;
  overflow: hidden;
  transition: transform 0.2s ease, box-shadow 0.2s ease;
  &:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12) !important;
  }
}
.custodies-index-page .custody-index-stat.primary-gradient {
  background: linear-gradient(135deg, rgb(var(--v-theme-primary)) 0%, rgba(var(--v-theme-primary), 0.75) 100%) !important;
  color: #fff !important;
  border: none !important;
  .text-overline,
  .counter-value,
  .v-icon {
    color: #fff !important;
  }
}
.custodies-index-page .custody-index-stat.warning-gradient {
  background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important;
  color: #fff !important;
  border: none !important;
  .text-overline,
  .counter-value,
  .v-icon {
    color: #fff !important;
  }
}
.custodies-index-page .custody-index-stat.info-gradient {
  background: linear-gradient(135deg, #0ea5e9 0%, #0369a1 100%) !important;
  color: #fff !important;
  border: none !important;
  .text-overline,
  .counter-value,
  .v-icon {
    color: #fff !important;
  }
}
.custodies-index-page .custody-index-stat.success-gradient {
  background: linear-gradient(135deg, #10b981 0%, #047857 100%) !important;
  color: #fff !important;
  border: none !important;
  .text-overline,
  .counter-value,
  .v-icon {
    color: #fff !important;
  }
}
.custodies-index-page .custody-index-stat.secondary-gradient {
  background: linear-gradient(135deg, #64748b 0%, #475569 100%) !important;
  color: #fff !important;
  border: none !important;
  .text-overline,
  .counter-value,
  .v-icon {
    color: #fff !important;
  }
}
.custodies-index-page .stat-icon-wrapper {
  width: 48px;
  height: 48px;
  border-radius: 12px;
  background: rgba(255, 255, 255, 0.2);
  display: flex;
  align-items: center;
  justify-content: center;
}
</style>
