<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { paymentMethodLabel } from '@/constants/paymentMethods'
import { useShowMobileCardsForNav } from '@/composables/useShowMobileCardsForNav'
import { type ListExportFormat, goListExport } from '@/utils/listExport'

const props = defineProps<{
  salaries: any
  stats: {
    total: number
    pending: number
    paid: number
    cancelled: number
    total_amount: number
  }
  branches: Array<{ id: number; name: string }>
  employees: Array<{
    id: number
    name: string
    employee_code: string | null
    branch_id: number | null
    branch: { id: number; name: string } | null
  }>
  departments: Array<{ id: number; name: string }>
  can_view_all?: boolean
  can_create?: boolean
  filters: {
    branch_id?: number
    user_id?: number
    user_ids?: number[]
    department_id?: number
    status?: string
    year?: number
    month?: number
  }
}>()

const { t } = useI18n()

const showMobileCards = useShowMobileCardsForNav()

/** خلفية موحّدة للحقول — تتكيّف مع الفاتح/الداكن */
const filterFieldBg = 'rgba(var(--v-theme-surface), 0.55)'

const headers = [
  { title: 'الموظف', key: 'user' },
  { title: 'السنة', key: 'year' },
  { title: 'الشهر', key: 'month' },
  { title: 'الراتب الأساسي', key: 'base_salary' },
  { title: 'صافي الراتب', key: 'net_salary' },
  { title: 'الحالة', key: 'status' },
  { title: 'طريقة الدفع', key: 'payment_method' },
  { title: 'تاريخ الدفع', key: 'payment_date' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref('')
const selectedBranch = ref<number | string>(props.filters?.branch_id ?? '')
const selectedEmployee = ref<number | string>(props.filters?.user_id ?? '')
const selectedUserIds = ref<number[]>(Array.isArray(props.filters?.user_ids) ? props.filters.user_ids : [])
const selectedDepartment = ref(props.filters?.department_id || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedYear = ref(props.filters?.year || new Date().getFullYear())
const selectedMonth = ref(props.filters?.month || '')
const itemsPerPage = ref(props.salaries?.per_page || 15)
const page = ref((props.salaries?.current_page || 1) - 1)

watch(() => props.salaries?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const salariesList = computed(() => {
  if (!props.salaries || !props.salaries.data)
    return []
  return props.salaries.data
})

const totalSalaries = computed(() => props.salaries?.total ?? 0)

const salaryTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  return Math.max(1, Math.ceil(totalSalaries.value / per))
})

function goToSalaryPage(oneBased: number) {
  if (oneBased < 1 || oneBased === page.value + 1)
    return
  page.value = oneBased - 1
  router.get('/hr/salaries', {
    ...buildFilterParams(),
    page: oneBased,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const branchOptions = computed(() => [
  { title: 'كل الفروع', value: '' },
  ...(Array.isArray(props.branches) ? props.branches : []).map(b => ({ title: b.name, value: b.id })),
])

const employeesByBranch = computed(() => {
  const branchId = selectedBranch.value ? Number(selectedBranch.value) : null
  if (!branchId)
    return props.employees || []
  return (props.employees || []).filter(emp => emp.branch_id === branchId)
})

const employeeOptions = computed(() => [
  { title: 'الكل', value: '' },
  ...employeesByBranch.value.map(emp => ({
    title: `${emp.name}${emp.employee_code ? ` (${emp.employee_code})` : ''}${emp.branch?.name ? ` - ${emp.branch.name}` : ''}`,
    value: emp.id,
  })),
])

const employeeOptionsMulti = computed(() =>
  employeesByBranch.value.map(emp => ({
    title: `${emp.name}${emp.employee_code ? ` (${emp.employee_code})` : ''}`,
    value: emp.id,
  })),
)

const departmentOptions = computed(() => [
  { title: 'الكل', value: '' },
  ...(props.departments || []).map(dept => ({ title: dept.name, value: dept.id })),
])

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'قيد الانتظار', value: 'pending' },
  { title: 'معتمدة', value: 'approved' },
  { title: 'مدفوعة', value: 'paid' },
  { title: 'ملغية', value: 'cancelled' },
]

const monthOptions = [
  { title: 'الكل', value: '' },
  { title: 'يناير', value: 1 },
  { title: 'فبراير', value: 2 },
  { title: 'مارس', value: 3 },
  { title: 'أبريل', value: 4 },
  { title: 'مايو', value: 5 },
  { title: 'يونيو', value: 6 },
  { title: 'يوليو', value: 7 },
  { title: 'أغسطس', value: 8 },
  { title: 'سبتمبر', value: 9 },
  { title: 'أكتوبر', value: 10 },
  { title: 'نوفمبر', value: 11 },
  { title: 'ديسمبر', value: 12 },
]

function buildFilterParams() {
  const params: Record<string, unknown> = {
    branch_id: selectedBranch.value || undefined,
    department_id: selectedDepartment.value || undefined,
    status: selectedStatus.value || undefined,
    year: selectedYear.value || undefined,
    month: selectedMonth.value || undefined,
    per_page: itemsPerPage.value,
  }
  if (selectedUserIds.value.length > 0)
    params.user_ids = selectedUserIds.value
  else if (selectedEmployee.value)
    params.user_id = selectedEmployee.value

  return params
}

function exportSalaries(format: ListExportFormat) {
  goListExport('/hr/salaries/export', format, buildFilterParams())
}

function updateOptions(options: any) {
  page.value = options.page - 1
  itemsPerPage.value = options.itemsPerPage
  router.get('/hr/salaries', {
    ...buildFilterParams(),
    page: options.page,
    per_page: options.itemsPerPage,
  }, { preserveState: true, preserveScroll: true })
}

function applyFilters() {
  router.get('/hr/salaries', {
    ...buildFilterParams(),
    page: 1,
  }, { preserveState: true, preserveScroll: true })
}

function clearFilters() {
  selectedBranch.value = ''
  selectedEmployee.value = ''
  selectedUserIds.value = []
  selectedDepartment.value = ''
  selectedStatus.value = ''
  selectedMonth.value = ''
  applyFilters()
}

const hasSalariesFilters = computed(() =>
  !!(selectedBranch.value || selectedEmployee.value || selectedUserIds.value.length
    || selectedDepartment.value || selectedStatus.value || selectedMonth.value),
)

function resetSalariesFilters() {
  selectedBranch.value = ''
  selectedEmployee.value = ''
  selectedUserIds.value = []
  selectedDepartment.value = ''
  selectedStatus.value = ''
  selectedMonth.value = ''
  page.value = 0
  router.get('/hr/salaries', {
    ...buildFilterParams(),
    page: 1,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptySalariesDescription = computed(() =>
  hasSalariesFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع المرشحات أو مسحها لإظهار كل سجلات الرواتب.'
    : 'لم تُحسب أو تُعرَض أي رواتب بعد لهذه المعايير. يمكنك إضافة راتب أو تشغيل الحساب الجماعي عند توفر الصلاحية.',
)

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    pending: 'warning',
    approved: 'info',
    paid: 'success',
    cancelled: 'error',
  }
  return colors[status] || 'secondary'
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 0,
  }).format(amount)
}

function getMonthName(month: number) {
  const months = ['', 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر']
  return months[month] || month
}

const perPageItems = [5, 10, 15, 25, 50].map(n => ({ value: n, title: String(n) }))

function updatePerPage(val: number) {
  itemsPerPage.value = val
  router.get('/hr/salaries', { ...buildFilterParams(), page: 1, per_page: val }, { preserveState: true, preserveScroll: true })
}

// حساب جماعي من السكيما
const bulkCalculateDialog = ref(false)
const bulkForm = ref({
  year: new Date().getFullYear(),
  month: new Date().getMonth() + 1,
  department_id: null as number | null,
})
const bulkSubmitting = ref(false)
const bulkError = ref('')

const departmentOptionsForBulk = computed(() => [
  { title: 'كل الإدارات', value: null },
  ...(props.departments || []).map(d => ({ title: d.name, value: d.id })),
])

const monthOptionsForBulk = [
  { title: 'يناير', value: 1 },
  { title: 'فبراير', value: 2 },
  { title: 'مارس', value: 3 },
  { title: 'أبريل', value: 4 },
  { title: 'مايو', value: 5 },
  { title: 'يونيو', value: 6 },
  { title: 'يوليو', value: 7 },
  { title: 'أغسطس', value: 8 },
  { title: 'سبتمبر', value: 9 },
  { title: 'أكتوبر', value: 10 },
  { title: 'نوفمبر', value: 11 },
  { title: 'ديسمبر', value: 12 },
]

function openBulkCalculate() {
  bulkError.value = ''
  bulkForm.value = {
    year: new Date().getFullYear(),
    month: new Date().getMonth() + 1,
    department_id: null,
  }
  bulkCalculateDialog.value = true
}

function submitBulkCalculate() {
  bulkError.value = ''
  bulkSubmitting.value = true
  router.post('/hr/salaries/bulk-calculate', {
    year: bulkForm.value.year,
    month: bulkForm.value.month,
    department_id: bulkForm.value.department_id || undefined,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      bulkCalculateDialog.value = false
    },
    onError: (errors) => {
      bulkError.value = (errors as any).error || 'حدث خطأ'
    },
    onFinish: () => {
      bulkSubmitting.value = false
    },
  })
}

watch(selectedBranch, () => {
  selectedEmployee.value = ''
  selectedUserIds.value = []
})

watch(
  [selectedBranch, selectedEmployee, selectedUserIds, selectedDepartment, selectedStatus, selectedYear, selectedMonth],
  () => { applyFilters() },
  { deep: true },
)
</script>

<template>
  <div class="inertia-hr-page">
    <Head :title="t('Salaries')" />

    <div class="enterprise-dashboard" dir="rtl">
      <AppPageHeader
        variant="gradient"
        title="إدارة الرواتب"
        icon="tabler-wallet"
      >
        <template #title-append>
          <div class="status-badge-inline">
            <span class="pulse-dot-sm" />
            <span class="badge-text-sm">نشط</span>
          </div>
        </template>
        <template #actions>
          <div class="d-flex gap-2 flex-wrap">
            <VMenu>
              <template #activator="{ props }">
                <VBtn
                  v-bind="props"
                  variant="flat"
                  class="glass-btn-compact"
                >
                  <VIcon icon="tabler-download" start size="16" />
                  تصدير
                </VBtn>
              </template>
              <VList class="glass-menu">
                <VListItem @click="exportSalaries('pdf')">
                  <template #prepend>
                    <VIcon icon="tabler-file-type-pdf" size="20" class="me-2" />
                  </template>
                  <VListItemTitle>تصدير PDF</VListItemTitle>
                </VListItem>
                <VListItem @click="exportSalaries('excel')">
                  <template #prepend>
                    <VIcon icon="tabler-file-type-xls" size="20" class="me-2" />
                  </template>
                  <VListItemTitle>تصدير Excel</VListItemTitle>
                </VListItem>
                <VListItem @click="exportSalaries('csv')">
                  <template #prepend>
                    <VIcon icon="tabler-file-type-csv" size="20" class="me-2" />
                  </template>
                  <VListItemTitle>تصدير CSV</VListItemTitle>
                </VListItem>
                <VListItem @click="exportSalaries('print')">
                  <template #prepend>
                    <VIcon icon="tabler-printer" size="20" class="me-2" />
                  </template>
                  <VListItemTitle>طباعة</VListItemTitle>
                </VListItem>
              </VList>
            </VMenu>

            <VBtn
              variant="flat"
              class="glass-btn-compact"
              @click="router.visit('/hr/salaries/inventory')"
            >
              <VIcon icon="tabler-file-analytics" start size="16" />
              جرد المرتبات
            </VBtn>

            <VBtn
              v-if="can_view_all"
              variant="flat"
              class="glass-btn-compact"
              @click="router.visit('/hr/payroll-schema')"
            >
              <VIcon icon="tabler-calculator" start size="16" />
              إعدادات سكيما المرتبات
            </VBtn>

            <VBtn
              v-if="can_create"
              variant="tonal"
              color="primary"
              class="glass-btn-compact glass-btn-on-gradient"
              @click="openBulkCalculate"
            >
              <VIcon icon="tabler-calculator" start size="16" />
              حساب المرتبات (جماعي)
            </VBtn>

            <VBtn
              v-if="can_create"
              color="primary"
              variant="flat"
              class="enterprise-btn-primary"
              @click="router.visit('/hr/salaries/create')"
            >
              <VIcon icon="tabler-plus" start size="16" />
              إضافة راتب
            </VBtn>
          </div>
        </template>
      </AppPageHeader>

      <!-- Stats Row -->
      <VRow class="mb-6">
        <VCol cols="12" sm="6" lg="3">
          <VCard class="kpi-card kpi-card--accent-primary glass-morph h-100" elevation="0">
            <VCardText class="pa-4 pa-sm-5">
              <div class="d-flex justify-space-between align-start mb-4">
                <div class="kpi-icon-box bg-primary-transparent">
                  <VIcon icon="tabler-wallet" size="24" color="primary" />
                </div>
                <span class="text-caption text-medium-emphasis">إجمالي السجلات</span>
              </div>
              <h3 class="text-h4 font-weight-black mb-1 kpi-value">
                {{ stats.total }}
              </h3>
              <p class="text-caption text-medium-emphasis mb-0">
                عدد الرواتب المسجلة
              </p>
            </VCardText>
          </VCard>
        </VCol>

        <VCol cols="12" sm="6" lg="3">
          <VCard class="kpi-card kpi-card--accent-warning glass-morph h-100" elevation="0">
            <VCardText class="pa-4 pa-sm-5">
              <div class="d-flex justify-space-between align-start mb-4">
                <div class="kpi-icon-box bg-warning-transparent">
                  <VIcon icon="tabler-clock" size="24" color="warning" />
                </div>
                <span class="text-caption text-medium-emphasis">قيد الانتظار</span>
              </div>
              <h3 class="text-h4 font-weight-black mb-1 kpi-value">
                {{ stats.pending }}
              </h3>
              <p class="text-caption text-medium-emphasis mb-0">
                بانتظار الموافقة / الدفع
              </p>
            </VCardText>
          </VCard>
        </VCol>

        <VCol cols="12" sm="6" lg="3">
          <VCard class="kpi-card kpi-card--accent-success glass-morph h-100" elevation="0">
            <VCardText class="pa-4 pa-sm-5">
              <div class="d-flex justify-space-between align-start mb-4">
                <div class="kpi-icon-box bg-success-transparent">
                  <VIcon icon="tabler-check" size="24" color="success" />
                </div>
                <span class="text-caption text-medium-emphasis">مدفوعة</span>
              </div>
              <h3 class="text-h4 font-weight-black mb-1 kpi-value">
                {{ stats.paid }}
              </h3>
              <p class="text-caption text-medium-emphasis mb-0">
                تم دفعها بنجاح
              </p>
            </VCardText>
          </VCard>
        </VCol>

        <VCol cols="12" sm="6" lg="3">
          <VCard class="kpi-card kpi-card--accent-info glass-morph h-100" elevation="0">
            <VCardText class="pa-4 pa-sm-5">
              <div class="d-flex justify-space-between align-start mb-4">
                <div class="kpi-icon-box bg-info-transparent">
                  <VIcon icon="tabler-currency-dollar" size="24" color="info" />
                </div>
                <span class="text-caption text-medium-emphasis">إجمالي المدفوع</span>
              </div>
              <h3 class="text-h4 font-weight-black mb-1 overflow-hidden text-truncate kpi-value">
                {{ formatCurrency(stats.total_amount) }}
              </h3>
              <p class="text-caption text-medium-emphasis mb-0">
                للسجلات المدفوعة
              </p>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <!-- Filters -->
      <VCard class="glass-morph salaries-filters-card mb-6" elevation="0">
        <VCardText class="pa-4 pa-md-5">
          <div class="salaries-filters-head">
            <div class="d-flex align-center gap-3 min-w-0">
              <VAvatar
                size="40"
                rounded="lg"
                color="primary"
                variant="tonal"
                class="flex-shrink-0"
              >
                <VIcon icon="tabler-adjustments-horizontal" size="22" />
              </VAvatar>
              <div class="min-w-0">
                <div class="text-subtitle-1 font-weight-bold">
                  تصفية السجلات
                </div>
                <div class="text-caption text-medium-emphasis">
                  فرع، موظف، قسم، حالة، والفترة (سنة / شهر)
                </div>
              </div>
            </div>
            <VBtn
              v-if="hasSalariesFilters"
              variant="tonal"
              color="error"
              size="small"
              prepend-icon="tabler-filter-x"
              class="salaries-filters-clear"
              @click="clearFilters()"
            >
              مسح المرشحات
            </VBtn>
          </div>

          <VRow dense class="salaries-filters-grid">
            <VCol cols="12" sm="6" md="4" lg="3">
              <AppSelect
                v-model="selectedBranch"
                :items="branchOptions"
                label="الفرع"
                placeholder="الكل"
                prepend-inner-icon="tabler-building"
                density="comfortable"
                variant="outlined"
                hide-details="auto"
                :bg-color="filterFieldBg"
                class="enterprise-input salaries-filter-field w-100"
              />
            </VCol>
            <VCol cols="12" sm="6" md="4" lg="3">
              <AppSelect
                v-model="selectedEmployee"
                :items="employeeOptions"
                label="موظف (واحد)"
                placeholder="الكل"
                prepend-inner-icon="tabler-user"
                density="comfortable"
                variant="outlined"
                hide-details="auto"
                :bg-color="filterFieldBg"
                class="enterprise-input salaries-filter-field w-100"
              />
            </VCol>
            <VCol cols="12" sm="6" md="4" lg="3">
              <VSelect
                v-model="selectedUserIds"
                :items="employeeOptionsMulti"
                label="موظفون (عدة)"
                placeholder="اختياري"
                density="comfortable"
                variant="outlined"
                :bg-color="filterFieldBg"
                class="enterprise-input salaries-filter-field w-100"
                multiple
                chips
                closable-chips
                clearable
                hide-details="auto"
              />
            </VCol>
            <VCol cols="12" sm="6" md="4" lg="3">
              <AppSelect
                v-model="selectedDepartment"
                :items="departmentOptions"
                label="القسم"
                placeholder="الكل"
                prepend-inner-icon="tabler-hierarchy-2"
                density="comfortable"
                variant="outlined"
                hide-details="auto"
                :bg-color="filterFieldBg"
                class="enterprise-input salaries-filter-field w-100"
              />
            </VCol>
            <VCol cols="12" sm="6" md="4" lg="3">
              <AppSelect
                v-model="selectedStatus"
                :items="statusOptions"
                label="حالة الراتب"
                placeholder="الكل"
                prepend-inner-icon="tabler-toggle-left"
                density="comfortable"
                variant="outlined"
                hide-details="auto"
                :bg-color="filterFieldBg"
                class="enterprise-input salaries-filter-field w-100"
              />
            </VCol>
            <VCol cols="12" sm="6" md="4" lg="3">
              <AppTextField
                v-model.number="selectedYear"
                label="السنة"
                type="number"
                density="comfortable"
                variant="outlined"
                hide-details="auto"
                prepend-inner-icon="tabler-calendar"
                :bg-color="filterFieldBg"
                class="enterprise-input salaries-filter-field w-100"
              />
            </VCol>
            <VCol cols="12" sm="6" md="4" lg="3">
              <AppSelect
                v-model="selectedMonth"
                :items="monthOptions"
                label="الشهر"
                placeholder="الكل"
                prepend-inner-icon="tabler-calendar-month"
                density="comfortable"
                variant="outlined"
                hide-details="auto"
                :bg-color="filterFieldBg"
                class="enterprise-input salaries-filter-field w-100"
              />
            </VCol>
          </VRow>
        </VCardText>
      </VCard>

      <!-- Main Table Card -->
      <VCard class="glass-morph table-card v-card--table-scroll salaries-table-card" elevation="0">
        <VCardItem class="salaries-table-head pa-4 pa-sm-5 pb-3">
          <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center justify-space-between gap-4 w-100">
            <div class="min-w-0">
              <VCardTitle class="text-h6 font-weight-bold ps-0 pt-0 pb-1">
                سجلات الرواتب
              </VCardTitle>
              <p class="text-caption text-medium-emphasis mb-0">
                إجمالي {{ totalSalaries }} سجل وفق المرشحات الحالية
              </p>
            </div>
            <div class="d-flex align-center gap-2 flex-shrink-0 salaries-per-page-wrap">
              <span class="text-body-2 text-medium-emphasis text-no-wrap">عرض</span>
              <VSelect
                :model-value="itemsPerPage"
                :items="perPageItems"
                density="compact"
                hide-details
                variant="outlined"
                class="enterprise-input salaries-per-page-select"
                @update:model-value="updatePerPage"
              />
              <span class="text-body-2 text-medium-emphasis text-no-wrap d-none d-sm-inline">في الصفحة</span>
            </div>
          </div>
        </VCardItem>

        <VDivider class="opacity-20" />

        <div
          v-if="showMobileCards"
          class="ds-mobile-list-wrap px-4 px-sm-5 pb-5"
        >
          <template v-if="salariesList.length">
            <VCard
              v-for="item in salariesList"
              :key="item.id"
              variant="outlined"
              class="ds-mobile-list-card salary-mobile-card mb-3"
              elevation="0"
            >
              <VCardText class="pa-4">
                <div class="d-flex align-start gap-3 mb-3">
                  <VAvatar
                    size="44"
                    class="glass-avatar flex-shrink-0"
                  >
                    <VImg
                      v-if="item.user?.avatar_url"
                      :src="item.user.avatar_url"
                    />
                    <span
                      v-else
                      class="text-h6 font-weight-medium text-primary"
                    >{{ String(item.user?.name || '').charAt(0) }}</span>
                  </VAvatar>
                  <div class="min-w-0 flex-grow-1">
                    <div class="text-body-1 font-weight-bold">
                      {{ item.user?.name || '—' }}
                    </div>
                    <div
                      v-if="item.user?.employee_code"
                      class="text-caption text-medium-emphasis font-family-monospace"
                    >
                      {{ item.user.employee_code }}
                    </div>
                  </div>
                  <VChip
                    :color="getStatusColor(item.status)"
                    size="small"
                    variant="tonal"
                    class="flex-shrink-0"
                  >
                    {{ item.status_label }}
                  </VChip>
                </div>
                <div class="text-body-2 text-medium-emphasis mb-2">
                  {{ item.year }} · {{ getMonthName(item.month) }}
                </div>
                <div class="d-flex flex-wrap justify-space-between gap-2 mb-2">
                  <div>
                    <div class="text-caption text-medium-emphasis">
                      أساسي
                    </div>
                    <div class="text-body-2">
                      {{ formatCurrency(item.base_salary) }}
                    </div>
                  </div>
                  <div class="text-end">
                    <div class="text-caption text-medium-emphasis">
                      صافي
                    </div>
                    <div class="text-body-1 font-weight-black text-primary">
                      {{ formatCurrency(item.net_salary) }}
                    </div>
                  </div>
                </div>
                <div class="text-caption text-medium-emphasis mb-3">
                  الدفع: {{ item.payment_date || '—' }} · {{ paymentMethodLabel(item.payment_method) }}
                </div>
                <div class="ds-mobile-list-card__actions d-flex flex-wrap gap-2">
                  <VBtn
                    size="small"
                    variant="tonal"
                    color="info"
                    prepend-icon="tabler-eye"
                    @click="router.visit(`/hr/salaries/${item.id}`)"
                  >
                    عرض
                  </VBtn>
                  <VBtn
                    v-if="item.status === 'pending'"
                    size="small"
                    variant="tonal"
                    color="primary"
                    prepend-icon="tabler-edit"
                    @click="router.visit(`/hr/salaries/${item.id}/edit`)"
                  >
                    تعديل
                  </VBtn>
                </div>
              </VCardText>
            </VCard>
          </template>
          <DsEmptyState
            v-else
            compact
            title="لا توجد سجلات رواتب"
            :description="emptySalariesDescription"
            icon="tabler-cash-off"
          >
            <VBtn
              v-if="hasSalariesFilters"
              variant="tonal"
              color="secondary"
              @click="resetSalariesFilters"
            >
              مسح المرشحات
            </VBtn>
            <VBtn
              v-else-if="can_create"
              color="primary"
              prepend-icon="tabler-plus"
              @click="router.visit('/hr/salaries/create')"
            >
              إضافة راتب
            </VBtn>
          </DsEmptyState>
          <div
            v-if="salariesList.length && salaryTotalPages > 1"
            class="d-flex justify-center pt-2"
          >
            <CrmPagination
              :model-value="page + 1"
              :length="salaryTotalPages"
              @update:model-value="goToSalaryPage"
            />
          </div>
        </div>

        <VDataTableServer
          v-else
          v-model:items-per-page="itemsPerPage"
          :page="page + 1" @update:page="(v: number) => page = v - 1"
          :headers="headers"
          :items="salariesList"
          :items-length="props.salaries?.total || 0"
          item-value="id"
          class="enterprise-table bg-transparent"
          density="comfortable"
          hover
          @update:options="updateOptions"
        >
          <!-- User Column -->
          <template #item.user="{ item }: { item: any }">
            <div class="d-flex align-center gap-3 py-2">
              <VAvatar size="40" class="glass-avatar">
                <VImg
                  v-if="item.user.avatar_url"
                  :src="item.user.avatar_url"
                />
                <span v-else class="text-h6 font-weight-medium text-primary">{{ String(item.user.name || '').charAt(0) }}</span>
              </VAvatar>
              <div>
                <h6 class="text-body-2 font-weight-bold mb-0 text-high-emphasis">
                  {{ item.user.name }}
                </h6>
                <span v-if="item.user.employee_code" class="text-caption text-medium-emphasis font-family-monospace">
                  {{ item.user.employee_code }}
                </span>
              </div>
            </div>
          </template>

          <!-- Month Column -->
          <template #item.month="{ item }: { item: any }">
            <span class="text-body-2 font-weight-medium text-medium-emphasis">
              {{ getMonthName(item.month) }}
            </span>
          </template>

          <!-- Money Columns -->
          <template #item.base_salary="{ item }: { item: any }">
            <span class="text-body-2 font-weight-medium opacity-80">{{ formatCurrency(item.base_salary) }}</span>
          </template>

          <template #item.net_salary="{ item }: { item: any }">
            <span class="text-body-1 font-weight-black text-primary">
              {{ formatCurrency(item.net_salary) }}
            </span>
          </template>

          <!-- Status Column -->
          <template #item.status="{ item }: { item: any }">
            <VChip
              :color="getStatusColor(item.status)"
              size="small"
              class="font-weight-bold"
              variant="tonal"
            >
              {{ item.status_label }}
            </VChip>
          </template>

          <!-- Payment Date -->
          <template #item.payment_method="{ item }: { item: any }">
            {{ paymentMethodLabel(item.payment_method) }}
          </template>

          <template #item.payment_date="{ item }: { item: any }">
            <span class="text-body-2 text-medium-emphasis">
              {{ item.payment_date || '-' }}
            </span>
          </template>

          <!-- Actions -->
          <template #item.actions="{ item }: { item: any }">
            <div class="d-flex gap-1">
              <VTooltip text="عرض التفاصيل">
                <template #activator="{ props }">
                  <VBtn
                    v-bind="props"
                    icon
                    size="small"
                    variant="text"
                    color="info"
                    @click="router.visit(`/hr/salaries/${item.id}`)"
                  >
                    <VIcon size="20" icon="tabler-eye" />
                  </VBtn>
                </template>
              </VTooltip>

              <VTooltip v-if="item.status === 'pending'" text="تعديل">
                <template #activator="{ props }">
                  <VBtn
                    v-bind="props"
                    icon
                    size="small"
                    variant="text"
                    color="primary"
                    @click="router.visit(`/hr/salaries/${item.id}/edit`)"
                  >
                    <VIcon size="20" icon="tabler-edit" />
                  </VBtn>
                </template>
              </VTooltip>
            </div>
          </template>

          <template #no-data>
            <DsEmptyState
              compact
              title="لا توجد سجلات رواتب"
              :description="emptySalariesDescription"
              icon="tabler-cash-off"
            >
              <VBtn
                v-if="hasSalariesFilters"
                variant="tonal"
                color="secondary"
                @click="resetSalariesFilters"
              >
                مسح المرشحات
              </VBtn>
              <VBtn
                v-else-if="can_create"
                color="primary"
                prepend-icon="tabler-plus"
                @click="router.visit('/hr/salaries/create')"
              >
                إضافة راتب
              </VBtn>
            </DsEmptyState>
          </template>
        </VDataTableServer>
      </VCard>

      <!-- نافذة حساب المرتبات جماعياً من السكيما -->
      <VDialog
        v-model="bulkCalculateDialog"
        max-width="440"
        persistent
        class="salaries-bulk-dialog"
      >
        <VCard class="salaries-bulk-card" rounded="xl" elevation="12">
          <VCardTitle class="d-flex align-center gap-2 pa-4">
            <VIcon icon="tabler-calculator" color="primary" />
            حساب المرتبات (جماعي)
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-4">
            <VAlert v-if="bulkError" type="error" variant="tonal" closable class="mb-4">
              {{ bulkError }}
            </VAlert>
            <p class="text-body-2 text-medium-emphasis mb-4">
              سيتم حساب رواتب الموظفين النشطين للشهر المحدد بناءً على السكيما (حضور، إجازات، سلف، تأخير).
            </p>
            <VRow>
              <VCol cols="12">
                <VTextField
                  v-model.number="bulkForm.year"
                  label="السنة *"
                  type="number"
                  min="2020"
                  max="2030"
                  density="comfortable"
                  variant="outlined"
                />
              </VCol>
              <VCol cols="12">
                <AppSelect
                  v-model="bulkForm.month"
                  :items="monthOptionsForBulk"
                  label="الشهر *"
                  density="comfortable"
                />
              </VCol>
              <VCol cols="12">
                <AppSelect
                  v-model="bulkForm.department_id"
                  :items="departmentOptionsForBulk"
                  label="الإدارة (اختياري)"
                  density="comfortable"
                />
              </VCol>
            </VRow>
          </VCardText>
          <VDivider />
          <VCardActions class="pa-4">
            <VSpacer />
            <VBtn variant="text" @click="bulkCalculateDialog = false">
              إلغاء
            </VBtn>
            <VBtn color="primary" :loading="bulkSubmitting" @click="submitBulkCalculate">
              تنفيذ الحساب
            </VBtn>
          </VCardActions>
        </VCard>
      </VDialog>
    </div>
  </div>
</template>

<style lang="scss" scoped>
.enterprise-dashboard {
  /* لا نفرض padding ثابت — يُكمّل إعدادات .enterprise-dashboard العامة */
  padding-inline: clamp(0.75rem, 2.5vw, 1.5rem);
  padding-block: clamp(0.5rem, 1.5vw, 1.25rem);
  background-color: transparent;

  .status-badge-inline {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    background: rgba(255, 255, 255, 0.18);
    border-radius: 20px;
    border: 1px solid rgba(255, 255, 255, 0.35);

    .pulse-dot-sm {
      width: 6px;
      height: 6px;
      background: #a7f3d0;
      border-radius: 50%;
      box-shadow: 0 0 0 0 rgba(167, 243, 208, 0.7);
      animation: salaries-pulse 2s infinite;
    }

    .badge-text-sm {
      font-size: 0.75rem;
      font-weight: 700;
      color: #ecfdf5;
    }
  }

  .glass-btn-compact {
    background: rgba(255, 255, 255, 0.1);
    color: #fff;
    border: 1px solid rgba(255, 255, 255, 0.2);
    backdrop-filter: blur(4px);
    transition: background 0.2s ease, transform 0.2s ease, border-color 0.2s ease;

    &:hover {
      background: rgba(255, 255, 255, 0.2);
      transform: translateY(-1px);
    }
  }

  .glass-btn-on-gradient {
    background: rgba(255, 255, 255, 0.95) !important;
    color: rgb(var(--v-theme-primary)) !important;
    border: 1px solid rgba(255, 255, 255, 0.45) !important;
  }

  .enterprise-btn-primary {
    box-shadow: 0 4px 12px rgba(var(--v-theme-primary), 0.45);
    font-weight: 700;
  }

  .glass-morph {
    background: linear-gradient(
      145deg,
      rgba(var(--v-theme-surface), 0.94) 0%,
      rgba(var(--v-theme-surface), 0.82) 100%
    ) !important;
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border: 1px solid rgba(var(--v-border-color), 0.35) !important;
    border-radius: 16px !important;
    box-shadow: 0 4px 24px rgba(var(--v-shadow-key-umbra-color), 0.08);
    transition: border-color 0.2s ease, box-shadow 0.2s ease;

    &:hover {
      border-color: rgba(var(--v-border-color), 0.55) !important;
    }
  }

  :deep(.glass-menu) {
    background: rgba(var(--v-theme-surface), 0.96) !important;
    backdrop-filter: blur(12px);
    border: 1px solid rgba(var(--v-border-color), 0.28);
  }

  .kpi-card {
    position: relative;
    overflow: hidden;

    &::before {
      content: '';
      position: absolute;
      inset-inline: 0;
      top: 0;
      height: 3px;
      border-radius: 16px 16px 0 0;
      opacity: 0.95;
    }

    &.kpi-card--accent-primary::before {
      background: rgb(var(--v-theme-primary));
    }
    &.kpi-card--accent-warning::before {
      background: rgb(var(--v-theme-warning));
    }
    &.kpi-card--accent-success::before {
      background: rgb(var(--v-theme-success));
    }
    &.kpi-card--accent-info::before {
      background: rgb(var(--v-theme-info));
    }

    &:hover {
      transform: translateY(-3px);
      box-shadow: 0 14px 28px -12px rgba(var(--v-shadow-key-umbra-color), 0.18);
    }

    .kpi-value {
      font-variant-numeric: tabular-nums;
      letter-spacing: -0.02em;
    }

    .kpi-icon-box {
      width: 48px;
      height: 48px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;

      &.bg-primary-transparent { background: rgba(var(--v-theme-primary), 0.12); }
      &.bg-success-transparent { background: rgba(var(--v-theme-success), 0.12); }
      &.bg-info-transparent { background: rgba(var(--v-theme-info), 0.12); }
      &.bg-warning-transparent { background: rgba(var(--v-theme-warning), 0.12); }
      &.bg-error-transparent { background: rgba(var(--v-theme-error), 0.12); }
    }
  }

  .salaries-filters-head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem 1rem;
    margin-bottom: 1rem;
  }

  .salaries-filters-clear {
    flex-shrink: 0;
  }

  .salaries-filters-grid :deep(.v-col) {
    min-width: 0;
  }

  .salaries-table-head {
    border-bottom: 1px solid rgba(var(--v-border-color), 0.2);
  }

  .salaries-per-page-select {
    min-width: 5.5rem;
    max-width: 7rem;
  }

  @media (max-width: 599px) {
    .salaries-per-page-wrap {
      width: 100%;
      justify-content: space-between;
    }
  }

  .enterprise-table {
    :deep(th) {
      font-size: 0.7rem !important;
      letter-spacing: 0.04em;
      color: rgba(var(--v-theme-on-surface), 0.62) !important;
      font-weight: 700 !important;
      border-bottom: 1px solid rgba(var(--v-border-color), 0.22) !important;
      white-space: nowrap;
    }

    :deep(td) {
      border-bottom: 1px solid rgba(var(--v-border-color), 0.08) !important;
      vertical-align: middle;
    }

    :deep(.v-data-table__td) {
      padding-top: 10px !important;
      padding-bottom: 10px !important;
    }
  }

  .glass-avatar {
    border: 2px solid rgba(var(--v-border-color), 0.35);
    background: rgba(var(--v-theme-surface), 0.5);
  }

  .enterprise-input {
    :deep(.v-field__outline__start),
    :deep(.v-field__outline__end),
    :deep(.v-field__outline__notch) {
      border-color: rgba(var(--v-border-color), 0.38) !important;
    }
  }

  @keyframes salaries-pulse {
    0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
    70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); }
    100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
  }
}

/* السيلكتور كاملاً داخل :global() — وإلا يُسقط Vue ما بعده ويصيب كل عناصر الدارك مود */
:global(.v-theme--dark .enterprise-dashboard .glass-morph) {
  background: linear-gradient(
    145deg,
    rgba(var(--v-theme-surface), 0.72) 0%,
    rgba(var(--v-theme-surface), 0.52) 100%
  ) !important;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.35);
}

:global(.v-theme--dark .enterprise-dashboard .glass-menu) {
  background: rgba(var(--v-theme-surface), 0.92) !important;
}

.salary-mobile-card {
  border-color: rgba(var(--v-border-color), 0.35) !important;
}

.salaries-bulk-card {
  border: 1px solid rgba(var(--v-border-color), 0.2);
}
</style>
