<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useDisplay } from 'vuetify'
import { type ListExportFormat, goListExport } from '@/utils/listExport'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import AppPageHeader from '@/components/AppPageHeader.vue'

interface SalaryRow {
  id: number
  user: {
    id: number
    name: string
    employee_code: string | null
    avatar_url?: string | null
    department: { id: number; name: string } | null
  } | null
  base_salary: number
  bonuses: number
  deductions: number
  overtime: number
  /** مكافآت + بدلات + إضافي (غير الأساسي) */
  additions_total?: number
  /** إجمالي الاستحقاق قبل الخصم */
  gross_income?: number
  /** صافي − أساسي (زيادة/نقص عن الراتب الأساسي المسجّل) */
  net_delta_vs_base?: number
  net_salary: number
  breakdown: Array<{ key: string; value: number; type: 'income' | 'deduction' }>
  breakdown_details: Record<string, any> | null
  status: string
  status_label: string
  payment_date: string | null
  notes: string | null
  processor: { id: number; name: string } | null
}

const props = defineProps<{
  salaries: SalaryRow[]
  totals: {
    total_employees: number
    total_base_salary: number
    total_bonuses: number
    total_overtime: number
    total_additions?: number
    total_gross_income?: number
    total_deductions: number
    total_net_salary: number
    total_net_paid?: number
    total_net_pending?: number
    paid_count: number
    pending_count: number
    cancelled_count?: number
  }
  by_department: Array<{ department: string; count: number; total_net: number }>
  departments: Array<{ id: number; name: string }>
  can_view_all?: boolean
  payroll_gap?: { missing_records: number }
  filters: { year: number; month: number; department_id?: number | string }
}>()

const { mdAndDown } = useDisplay()
const selectedYear = ref(props.filters.year)
const selectedMonth = ref(props.filters.month)
const selectedDepartment = ref(props.filters.department_id || '')
const breakdownDialog = ref(false)
const activeSalary = ref<SalaryRow | null>(null)

const monthOptions = [
  { title: 'يناير', value: 1 }, { title: 'فبراير', value: 2 }, { title: 'مارس', value: 3 },
  { title: 'أبريل', value: 4 }, { title: 'مايو', value: 5 }, { title: 'يونيو', value: 6 },
  { title: 'يوليو', value: 7 }, { title: 'أغسطس', value: 8 }, { title: 'سبتمبر', value: 9 },
  { title: 'أكتوبر', value: 10 }, { title: 'نوفمبر', value: 11 }, { title: 'ديسمبر', value: 12 },
]
const departmentOptions = computed(() => [{ title: 'الكل', value: '' }, ...props.departments.map(d => ({ title: d.name, value: d.id }))])
const selectedMonthName = computed(() => monthOptions.find(m => m.value === selectedMonth.value)?.title ?? '')

const periodLabel = computed(() => `${selectedMonthName.value} ${selectedYear.value}`)

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP', minimumFractionDigits: 2 }).format(Number(amount || 0))
}

const totalAdditions = computed(() =>
  Number(props.totals?.total_additions ?? (props.totals.total_bonuses + props.totals.total_overtime)),
)
const totalGross = computed(() =>
  Number(props.totals?.total_gross_income ?? (props.totals.total_base_salary + totalAdditions.value)),
)
const totalNetPaid = computed(() => Number(props.totals?.total_net_paid ?? 0))
const totalNetPending = computed(() => Number(props.totals?.total_net_pending ?? 0))
const totalNetLiable = computed(() => Number(props.totals?.total_net_salary ?? 0))
const cancelledCount = computed(() => Number(props.totals?.cancelled_count ?? 0))
const missingPayroll = computed(() => Number(props.payroll_gap?.missing_records ?? 0))
const generatingPayroll = ref(false)

function generateMissingPayroll() {
  generatingPayroll.value = true
  router.post('/hr/salaries/generate', {
    year: selectedYear.value,
    month: selectedMonth.value,
  }, {
    preserveScroll: true,
    onFinish: () => { generatingPayroll.value = false },
  })
}

/** نسبة ما تم صرفه من إجمالي الالتزام (صافي) */
const paidSharePercent = computed(() => {
  const t = totalNetLiable.value
  if (t <= 0)
    return 0
  return Math.min(100, Math.round((totalNetPaid.value / t) * 1000) / 10)
})

function applyFilters() {
  router.get('/hr/salaries/inventory', {
    year: selectedYear.value,
    month: selectedMonth.value,
    department_id: selectedDepartment.value || undefined,
  }, { preserveState: true, preserveScroll: true })
}

function exportInventory(format: ListExportFormat) {
  goListExport('/hr/salaries/inventory/export', format, {
    year: selectedYear.value,
    month: selectedMonth.value,
    department_id: selectedDepartment.value ? String(selectedDepartment.value) : undefined,
  })
}

const breakdownRows = computed(() => {
  const details = activeSalary.value?.breakdown_details
  if (!details || typeof details !== 'object')
    return []
  return Object.entries(details)
    .filter(([k, v]) => k !== '_totals' && v && typeof v === 'object')
    .map(([, v]) => ({
      label: String((v as any).label ?? ''),
      value: Number((v as any).value ?? 0),
      type: String((v as any).type ?? 'income'),
    }))
})

const breakdownNet = computed(() => Number(activeSalary.value?.breakdown_details?._totals?.net_salary ?? activeSalary.value?.net_salary ?? 0))

function openBreakdown(item: SalaryRow) {
  activeSalary.value = item
  breakdownDialog.value = true
}

const avatarText = (name?: string) => (name && name.trim().length ? name.trim().charAt(0) : '؟')

function formatDelta(n: number) {
  const v = Number(n || 0)
  if (Math.abs(v) < 0.005)
    return '—'
  const sign = v > 0 ? '+' : ''
  return `${sign}${formatCurrency(v)}`
}

function deltaClass(n: number) {
  const v = Number(n || 0)
  if (Math.abs(v) < 0.005)
    return 'text-medium-emphasis'
  return v > 0 ? 'text-success' : 'text-error'
}
</script>

<template>
  <Head :title="$t('جرد المرتبات') || 'جرد المرتبات'" />

  <div class="inertia-hr-page inventory-page" dir="rtl">
    <!-- Flash messages -->
    <VAlert v-if="$page.props.flash?.success" type="success" variant="tonal" closable class="mb-4" rounded="lg">
      {{ $page.props.flash.success }}
    </VAlert>
    <VAlert v-if="$page.props.flash?.error" type="error" variant="tonal" closable class="mb-4" rounded="lg">
      {{ $page.props.flash.error }}
    </VAlert>

    <!-- Page Header -->
    <AppPageHeader
      variant="gradient"
      title="جرد المرتبات"
      icon="tabler-report-money"
      class="mb-5"
    >
      <template #actions>
        <div class="inv-header-actions d-flex flex-wrap gap-2 align-center">
          <VBtn
            v-if="can_view_all"
            variant="tonal"
            color="white"
            size="default"
            prepend-icon="tabler-list-details"
            class="inv-action-btn text-none"
            @click="router.visit('/hr/payroll-schema')"
          >
            <span class="inv-action-label">سكيما المرتبات</span>
          </VBtn>
          <VMenu>
            <template #activator="{ props: menuProps }">
              <VBtn
                v-bind="menuProps"
                color="white"
                size="default"
                prepend-icon="tabler-download"
                class="inv-action-btn text-none"
              >
                <span class="inv-action-label">تصدير</span>
              </VBtn>
            </template>
            <VList density="compact" rounded="lg" elevation="8">
              <VListItem prepend-icon="tabler-file-type-pdf" @click="exportInventory('pdf')">
                <VListItemTitle>PDF</VListItemTitle>
              </VListItem>
              <VListItem prepend-icon="tabler-file-spreadsheet" @click="exportInventory('excel')">
                <VListItemTitle>Excel</VListItemTitle>
              </VListItem>
              <VListItem prepend-icon="tabler-file-type-csv" @click="exportInventory('csv')">
                <VListItemTitle>CSV</VListItemTitle>
              </VListItem>
              <VListItem prepend-icon="tabler-printer" @click="exportInventory('print')">
                <VListItemTitle>طباعة</VListItemTitle>
              </VListItem>
            </VList>
          </VMenu>
          <VBtn
            variant="tonal"
            color="white"
            size="default"
            prepend-icon="tabler-arrow-right"
            class="inv-action-btn text-none"
            @click="router.visit('/hr/salaries')"
          >
            <span class="inv-action-label">الرواتب</span>
          </VBtn>
        </div>
      </template>
    </AppPageHeader>

    <!-- تنبيه عند وجود موظفين بدون سجلات — بدون كود تقني -->
    <VAlert
      v-if="can_view_all && missingPayroll > 0"
      type="warning"
      variant="tonal"
      density="comfortable"
      rounded="lg"
      class="mb-4"
      border="start"
    >
      <div class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between gap-3">
        <div>
          <p class="text-body-2 font-weight-semibold mb-1">
            <VIcon icon="tabler-alert-triangle" size="18" class="me-1" />
            يوجد {{ missingPayroll }} موظف{{ missingPayroll === 1 ? '' : 'ين' }} لم تُحتسب رواتبهم لشهر {{ periodLabel }} بعد
          </p>
          <p class="text-body-2 text-medium-emphasis mb-0">
            اضغط «احتساب المرتبات» لإنشاء السجلات الناقصة تلقائياً.
          </p>
        </div>
        <VBtn
          color="warning"
          variant="flat"
          size="small"
          prepend-icon="tabler-calculator"
          :loading="generatingPayroll"
          class="text-none flex-shrink-0"
          @click="generateMissingPayroll"
        >
          احتساب المرتبات
        </VBtn>
      </div>
    </VAlert>

    <!-- ملخّص صاحب العمل: إجمالي الالتزام | صرف | متبقٍ -->
    <VRow class="mb-4 exec-row">
      <VCol cols="12" md="4">
        <VCard class="inv-exec-card inv-exec-card--total h-100" elevation="0" rounded="xl">
          <VCardText class="pa-5">
            <div class="d-flex align-center justify-space-between mb-3">
              <div>
                <p class="text-overline mb-1 opacity-85">إجمالي الالتزام</p>
                <div class="text-h4 font-weight-black mb-1">{{ formatCurrency(totalNetLiable) }}</div>
              </div>
              <div class="inv-exec-icon">
                <VIcon icon="tabler-building-bank" size="28" color="white" />
              </div>
            </div>
            <p class="text-caption opacity-80 mb-0">
              صافي مستحق لكل الموظفين (غير الملغاة)
              <span v-if="cancelledCount > 0"> · مستبعد: {{ cancelledCount }} ملغى</span>
            </p>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" md="4">
        <VCard class="inv-exec-card inv-exec-card--paid h-100" elevation="0" rounded="xl">
          <VCardText class="pa-5">
            <div class="d-flex align-center justify-space-between mb-3">
              <div>
                <p class="text-overline mb-1 opacity-85">تم صرفه</p>
                <div class="text-h5 font-weight-black mb-1">{{ formatCurrency(totalNetPaid) }}</div>
              </div>
              <div class="inv-exec-icon">
                <VIcon icon="tabler-circle-check" size="28" color="white" />
              </div>
            </div>
            <p class="text-caption opacity-80 mb-2">{{ totals.paid_count }} موظف بحالة «مدفوع»</p>
            <VProgressLinear :model-value="paidSharePercent" color="rgba(255,255,255,0.9)" bg-color="rgba(255,255,255,0.25)" height="6" rounded />
            <p class="text-caption opacity-80 mt-1 mb-0">{{ paidSharePercent }}٪ من إجمالي الالتزام</p>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" md="4">
        <VCard class="inv-exec-card inv-exec-card--pending h-100" elevation="0" rounded="xl">
          <VCardText class="pa-5">
            <div class="d-flex align-center justify-space-between mb-3">
              <div>
                <p class="text-overline mb-1 opacity-85">متبقٍ للصرف</p>
                <div class="text-h5 font-weight-black mb-1">{{ formatCurrency(totalNetPending) }}</div>
              </div>
              <div class="inv-exec-icon">
                <VIcon icon="tabler-clock-hour-4" size="28" color="white" />
              </div>
            </div>
            <p class="text-caption opacity-80 mb-0">{{ totals.pending_count }} موظف بحالة «قيد الانتظار»</p>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- معادلة مجمّعة -->
    <VRow class="mb-4">
      <VCol cols="12">
        <VCard class="panel equation-card equation-wide" rounded="xl" elevation="0">
          <VCardText class="pa-4 pa-md-5">
            <div class="d-flex flex-column flex-md-row flex-wrap align-stretch justify-space-between gap-4">
              <div class="equation-step">
                <div class="text-caption text-medium-emphasis mb-1">
                  أساسي (مجموع)
                </div>
                <div class="text-h6 font-weight-bold">
                  {{ formatCurrency(totals.total_base_salary) }}
                </div>
              </div>
              <div class="equation-op text-medium-emphasis">
                +
              </div>
              <div class="equation-step">
                <div class="text-caption text-medium-emphasis mb-1">
                  زيادات وبدلات
                </div>
                <div class="text-h6 font-weight-bold text-success">
                  {{ formatCurrency(totalAdditions) }}
                </div>
              </div>
              <div class="equation-op text-medium-emphasis">
                −
              </div>
              <div class="equation-step">
                <div class="text-caption text-medium-emphasis mb-1">
                  خصومات
                </div>
                <div class="text-h6 font-weight-bold text-error">
                  {{ formatCurrency(totals.total_deductions) }}
                </div>
              </div>
              <div class="equation-op text-medium-emphasis">
                =
              </div>
              <div class="equation-step equation-step--result">
                <div class="text-caption text-medium-emphasis mb-1">
                  صافي مستحق (ما على الشركة)
                </div>
                <div class="text-h6 font-weight-black text-primary">
                  {{ formatCurrency(totalNetLiable) }}
                </div>
              </div>
            </div>
            <VDivider class="my-4 opacity-25" />
            <div class="text-caption text-medium-emphasis d-flex flex-wrap align-center gap-x-2">
              <span>تحقق:</span>
              <span class="font-weight-medium text-high-emphasis">{{ formatCurrency(totalGross) }}</span>
              <span>−</span>
              <span class="font-weight-medium text-high-emphasis">{{ formatCurrency(totals.total_deductions) }}</span>
              <span>=</span>
              <span class="font-weight-bold text-success">{{ formatCurrency(totalNetLiable) }}</span>
              <span class="text-medium-emphasis">(إجمالي استحقاق قبل الخصم − خصومات = صافي)</span>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VCard class="filter-card panel mb-5" elevation="0">
      <VCardText>
        <VRow align="center">
          <VCol cols="12" md="3">
            <AppTextField
              v-model.number="selectedYear"
              label="السنة"
              type="number"
              density="compact"
              class="field"
            />
          </VCol>
          <VCol cols="12" md="3">
            <AppSelect
              v-model="selectedMonth"
              :items="monthOptions"
              label="الشهر"
              density="compact"
              class="field"
            />
          </VCol>
          <VCol v-if="can_view_all !== false" cols="12" md="3">
            <AppSelect
              v-model="selectedDepartment"
              :items="departmentOptions"
              label="الإدارة"
              density="compact"
              class="field"
            />
          </VCol>
          <VCol cols="12" md="3">
            <VBtn
              color="primary"
              block
              class="w-100"
              height="40"
              prepend-icon="tabler-filter"
              @click="applyFilters"
            >
              تطبيق التصفية
            </VBtn>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <div class="kpi-strip mb-4">
      <VRow class="inv-stats-row inv-stats-row--scroll">
        <VCol cols="6" sm="4" lg="2" class="inv-stats-col">
          <VCard class="inv-kpi-card inv-kpi-card--primary h-100" elevation="0">
            <VCardText class="pa-3 pa-sm-4">
              <div class="d-flex align-center justify-space-between gap-2">
                <div class="min-w-0">
                  <p class="text-overline mb-1 opacity-85 text-truncate">موظفين</p>
                  <h3 class="text-h5 text-sm-h4 font-weight-bold mb-0">{{ totals.total_employees }}</h3>
                </div>
                <div class="inv-kpi-icon"><VIcon icon="tabler-users" size="26" /></div>
              </div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="4" lg="2" class="inv-stats-col">
          <VCard class="inv-kpi-card inv-kpi-card--info h-100" elevation="0">
            <VCardText class="pa-3 pa-sm-4">
              <div class="d-flex align-center justify-space-between gap-2">
                <div class="min-w-0">
                  <p class="text-overline mb-1 opacity-85 text-truncate">راتب أساسي</p>
                  <p class="text-subtitle-2 font-weight-bold mb-0 text-truncate">{{ formatCurrency(totals.total_base_salary) }}</p>
                </div>
                <div class="inv-kpi-icon"><VIcon icon="tabler-cash" size="24" /></div>
              </div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="4" lg="2" class="inv-stats-col">
          <VCard class="inv-kpi-card inv-kpi-card--success h-100" elevation="0">
            <VCardText class="pa-3 pa-sm-4">
              <div class="d-flex align-center justify-space-between gap-2">
                <div class="min-w-0">
                  <p class="text-overline mb-1 opacity-85 text-truncate">زيادات</p>
                  <p class="text-subtitle-2 font-weight-bold mb-0 text-truncate">+{{ formatCurrency(totalAdditions) }}</p>
                </div>
                <div class="inv-kpi-icon"><VIcon icon="tabler-trending-up" size="24" /></div>
              </div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="4" lg="2" class="inv-stats-col">
          <VCard class="inv-kpi-card inv-kpi-card--secondary h-100" elevation="0">
            <VCardText class="pa-3 pa-sm-4">
              <div class="d-flex align-center justify-space-between gap-2">
                <div class="min-w-0">
                  <p class="text-overline mb-1 opacity-85 text-truncate">إجمالي استحقاق</p>
                  <p class="text-subtitle-2 font-weight-bold mb-0 text-truncate">{{ formatCurrency(totalGross) }}</p>
                </div>
                <div class="inv-kpi-icon"><VIcon icon="tabler-sum" size="24" /></div>
              </div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="4" lg="2" class="inv-stats-col">
          <VCard class="inv-kpi-card inv-kpi-card--error h-100" elevation="0">
            <VCardText class="pa-3 pa-sm-4">
              <div class="d-flex align-center justify-space-between gap-2">
                <div class="min-w-0">
                  <p class="text-overline mb-1 opacity-85 text-truncate">خصومات</p>
                  <p class="text-subtitle-2 font-weight-bold mb-0 text-truncate">−{{ formatCurrency(totals.total_deductions) }}</p>
                </div>
                <div class="inv-kpi-icon"><VIcon icon="tabler-minus" size="24" /></div>
              </div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="4" lg="2" class="inv-stats-col">
          <VCard class="inv-kpi-card inv-kpi-card--net h-100" elevation="0">
            <VCardText class="pa-3 pa-sm-4">
              <div class="d-flex align-center justify-space-between gap-2">
                <div class="min-w-0">
                  <p class="text-overline mb-1 opacity-85 text-truncate">صافي مستحق</p>
                  <p class="text-subtitle-2 font-weight-black mb-0 text-truncate">{{ formatCurrency(totals.total_net_salary) }}</p>
                </div>
                <div class="inv-kpi-icon"><VIcon icon="tabler-wallet" size="24" /></div>
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>
    </div>

    <!-- Main Content Grid -->
    <VRow>
      <!-- Department Stats (Left Side on LTR, Right on RTL) -->
      <VCol cols="12" lg="4">
        <VCard class="panel h-100" elevation="0">
          <VCardItem class="pb-2">
            <VCardTitle class="text-h6 font-weight-bold">
              توزيع الرواتب حسب الإدارة
            </VCardTitle>
          </VCardItem>
          <VDivider class="mx-4 my-2 opacity-20" />
          <VCardText class="pa-0">
            <VList class="bg-transparent pa-0">
              <VListItem
                v-for="(dept, index) in by_department"
                :key="index"
                class="py-3 px-4"
                :class="{ 'border-bottom-dashed': index !== by_department.length - 1 }"
              >
                <template #prepend>
                  <VAvatar color="primary" variant="tonal" size="36" class="rounded">
                    <span class="text-caption font-weight-bold">{{ String(dept.department || '').charAt(0) }}</span>
                  </VAvatar>
                </template>

                <VListItemTitle class="font-weight-medium mb-1">
                  {{ dept.department }}
                </VListItemTitle>
                <VListItemSubtitle class="text-caption d-flex align-center gap-2">
                  <VIcon icon="tabler-users" size="14" />
                  {{ dept.count }} موظف
                </VListItemSubtitle>

                <template #append>
                  <div class="text-end">
                    <h6 class="text-body-2 font-weight-bold mb-0 text-success">
                      {{ formatCurrency(dept.total_net) }}
                    </h6>
                  </div>
                </template>
              </VListItem>
            </VList>

            <DsEmptyState
              v-if="by_department.length === 0"
              compact
              title="لا توجد بيانات أقسام"
              description="لا توجد رواتب مجمّعة حسب القسم للفترة أو المرشحات الحالية."
              icon="tabler-building-community"
            />
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" lg="8">
        <VCard class="panel" elevation="0">
          <VCardItem class="pb-4">
            <div class="d-flex justify-space-between align-center">
              <VCardTitle class="text-h6 font-weight-bold">
                تفاصيل الرواتب
              </VCardTitle>
              <div class="d-flex align-center gap-2">
                <VChip size="small" color="primary" variant="flat">
                  {{ salaries.length }} سجل
                </VChip>
              </div>
            </div>
          </VCardItem>

          <VDivider class="opacity-20" />

          <VDataTable
            v-if="!mdAndDown"
            :headers="[
              { title: 'الكود', key: 'employee_code', value: 'user.employee_code', width: '100px' },
              { title: 'الموظف', key: 'user', minWidth: '200px' },
              { title: 'الموبايل', key: 'phone', value: 'user.phone', width: '140px' },
              { title: 'أساسي', key: 'base_salary' },
              { title: 'زيادات', key: 'additions_total' },
              { title: 'إجمالي استحقاق', key: 'gross_income' },
              { title: 'خصومات', key: 'deductions' },
              { title: 'الصافي', key: 'net_salary' },
              { title: 'فرق عن الأساسي', key: 'net_delta_vs_base', width: '120px' },
              { title: 'الدفع', key: 'payment_date' },
              { title: 'الحالة', key: 'status' },
              { title: 'ملاحظات', key: 'notes' },
              { title: '', key: 'breakdown', sortable: false, width: '56px' },
            ]"
            :items="salaries"
            item-value="id"
            class="bg-transparent inv-table"
            hover
            density="comfortable"
          >
            <template #item.user="{ item }: { item: any }">
              <div class="d-flex align-center gap-3 py-2">
                <VAvatar size="40" color="primary" variant="tonal">
                  <VImg
                    v-if="item.user?.avatar_url"
                    :src="item.user.avatar_url"
                  />
                  <span v-else class="text-h6 font-weight-medium text-primary">{{ avatarText(item.user?.name) }}</span>
                </VAvatar>
                <div>
                  <h6 class="text-body-2 font-weight-bold mb-0 text-high-emphasis">
                    {{ item.user?.name || '—' }}
                  </h6>
                  <div class="text-caption text-medium-emphasis">{{ item.user?.email }}</div>
                  <span class="text-caption text-medium-emphasis">
                    {{ item.user?.department?.name || 'غير محدد' }}
                  </span>
                </div>
              </div>
            </template>
            <template #item.phone="{ item }: { item: any }">
              <bdi dir="ltr" class="text-body-2 text-no-wrap">{{ item.user?.phone || '—' }}</bdi>
            </template>

            <template #item.employee_code="{ item }: { item: any }">
              <span class="text-body-2 text-medium-emphasis">
                {{ item.user?.employee_code || '-' }}
              </span>
            </template>

            <!-- Money Columns -->
            <template #item.base_salary="{ item }: { item: any }">
              <span class="text-body-2 font-weight-medium opacity-80">{{ formatCurrency(item.base_salary) }}</span>
            </template>

            <template #item.additions_total="{ item }: { item: any }">
              <span
                v-if="Number(item.additions_total ?? item.bonuses + item.overtime) > 0"
                class="text-body-2 text-success font-weight-bold"
              >
                +{{ formatCurrency(Number(item.additions_total ?? item.bonuses + item.overtime)) }}
              </span>
              <span v-else class="text-caption text-disabled">—</span>
            </template>

            <template #item.gross_income="{ item }: { item: any }">
              <span class="text-body-2 font-weight-bold text-high-emphasis">
                {{ formatCurrency(Number(item.gross_income ?? item.base_salary + item.bonuses + item.overtime)) }}
              </span>
            </template>

            <template #item.deductions="{ item }: { item: any }">
              <span v-if="item.deductions > 0" class="text-body-2 text-error font-weight-medium">
                -{{ formatCurrency(item.deductions) }}
              </span>
              <span v-else class="text-caption text-disabled">-</span>
            </template>

            <template #item.net_salary="{ item }: { item: any }">
              <span class="text-body-1 font-weight-black text-primary">
                {{ formatCurrency(item.net_salary) }}
              </span>
            </template>

            <template #item.net_delta_vs_base="{ item }: { item: any }">
              <VTooltip location="top">
                <template #activator="{ props: tipProps }">
                  <span v-bind="tipProps" class="text-body-2 font-weight-medium" :class="[deltaClass(Number(item.net_delta_vs_base ?? 0))]">
                    {{ formatDelta(Number(item.net_delta_vs_base ?? 0)) }}
                  </span>
                </template>
                صافي الراتب ناقص الراتب الأساسي لهذا السجل (بعد الزيادات والخصومات).
              </VTooltip>
            </template>

            <template #item.payment_date="{ item }: { item: any }">
              <span class="text-body-2 text-medium-emphasis">
                {{ item.payment_date || '-' }}
              </span>
            </template>

            <!-- Status Column -->
            <template #item.status="{ item }: { item: any }">
              <VChip
                :color="item.status === 'paid' ? 'success' : item.status === 'pending' ? 'warning' : 'error'"
                size="small"
                class="font-weight-bold"
                variant="tonal"
              >
                {{ item.status_label }}
              </VChip>
            </template>

            <!-- Notes Column -->
            <template #item.notes="{ item }: { item: any }">
              <VTooltip v-if="item.notes" location="top">
                <template #activator="{ props }">
                  <VIcon v-bind="props" icon="tabler-notes" size="20" color="medium-emphasis" />
                </template>
                <span>{{ item.notes }}</span>
              </VTooltip>
              <span v-else class="text-caption text-disabled">-</span>
            </template>

            <template #item.breakdown="{ item }: { item: any }">
              <VBtn icon variant="text" size="small" color="primary" @click="openBreakdown(item)">
                <VIcon icon="tabler-receipt" />
              </VBtn>
            </template>

            <template #bottom>
              <div class="d-flex justify-end pa-4">
                <!-- Simple pagination if needed, currently showing all -->
                <span class="text-caption text-medium-emphasis">عرض {{ salaries.length }} سجل</span>
              </div>
            </template>
            <template #no-data>
              <DsEmptyState
                compact
                title="لا توجد سجلات رواتب"
                description="جرّب تغيير الفترة أو المرشحات، أو تأكد من احتساب الرواتب لهذه الفترة."
                icon="tabler-cash-off"
              />
            </template>
          </VDataTable>

          <div v-else class="pa-4">
            <VCard v-for="salary in salaries" :key="salary.id" class="mb-3" variant="outlined" rounded="lg">
              <VCardText class="pa-3">
                <div class="d-flex align-center justify-space-between mb-2">
                  <div class="d-flex align-center ga-2">
                    <VAvatar size="34" color="primary" variant="tonal">
                      <VImg v-if="salary.user?.avatar_url" :src="salary.user.avatar_url" />
                      <span v-else>{{ avatarText(salary.user?.name) }}</span>
                    </VAvatar>
                    <div>
                      <div class="font-weight-bold">
                        {{ salary.user?.name || '—' }}
                      </div>
                      <div v-if="salary.user?.employee_code" class="text-caption text-medium-emphasis">{{ salary.user.employee_code }}</div>
                      <div v-if="salary.user?.email" class="text-caption text-medium-emphasis">{{ salary.user.email }}</div>
                      <div v-if="salary.user?.phone" class="text-caption text-medium-emphasis"><bdi dir="ltr">{{ salary.user.phone }}</bdi></div>
                      <div class="text-caption text-medium-emphasis">
                        {{ salary.user?.department?.name || 'غير محدد' }}
                      </div>
                    </div>
                  </div>
                  <VChip size="small" :color="salary.status === 'paid' ? 'success' : salary.status === 'pending' ? 'warning' : 'error'" variant="tonal">
                    {{ salary.status_label }}
                  </VChip>
                </div>
                <VRow dense>
                  <VCol cols="6">
                    <div class="text-caption text-medium-emphasis">
                      أساسي
                    </div>
                    <div>{{ formatCurrency(salary.base_salary) }}</div>
                  </VCol>
                  <VCol cols="6">
                    <div class="text-caption text-medium-emphasis">
                      زيادات
                    </div>
                    <div class="text-success font-weight-medium">
                      +{{ formatCurrency(Number(salary.additions_total ?? salary.bonuses + salary.overtime)) }}
                    </div>
                  </VCol>
                  <VCol cols="6">
                    <div class="text-caption text-medium-emphasis">
                      إجمالي استحقاق
                    </div>
                    <div class="font-weight-bold">
                      {{ formatCurrency(Number(salary.gross_income ?? salary.base_salary + salary.bonuses + salary.overtime)) }}
                    </div>
                  </VCol>
                  <VCol cols="6">
                    <div class="text-caption text-medium-emphasis">
                      الصافي
                    </div>
                    <div class="font-weight-bold text-primary">
                      {{ formatCurrency(salary.net_salary) }}
                    </div>
                  </VCol>
                  <VCol cols="12">
                    <div class="text-caption text-medium-emphasis">
                      فرق عن الأساسي
                    </div>
                    <div :class="deltaClass(Number(salary.net_delta_vs_base ?? 0))">
                      {{ formatDelta(Number(salary.net_delta_vs_base ?? 0)) }}
                    </div>
                  </VCol>
                  <VCol cols="12">
                    <div class="text-caption text-medium-emphasis">
                      خصومات
                    </div>
                    <div class="text-error">
                      −{{ formatCurrency(salary.deductions) }}
                    </div>
                  </VCol>
                </VRow>
                <div class="d-flex align-center justify-space-between mt-2">
                  <span class="text-caption text-medium-emphasis">تاريخ الدفع: {{ salary.payment_date || '-' }}</span>
                  <VBtn size="small" variant="tonal" color="primary" @click="openBreakdown(salary)">
                    تفاصيل المرتب
                  </VBtn>
                </div>
              </VCardText>
            </VCard>
            <DsEmptyState
              v-if="salaries.length === 0"
              compact
              title="لا توجد سجلات رواتب"
              description="لا توجد رواتب مطابقة للعرض الحالي على الموبايل."
              icon="tabler-cash-off"
            />
          </div>
        </VCard>
      </VCol>
    </VRow>

    <VDialog v-model="breakdownDialog" :max-width="mdAndDown ? 560 : 640" :fullscreen="mdAndDown">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span>تفاصيل المرتب {{ activeSalary?.user?.name ? `- ${activeSalary.user.name}` : '' }}</span>
          <VBtn icon variant="text" @click="breakdownDialog = false">
            <VIcon icon="tabler-x" />
          </VBtn>
        </VCardTitle>
        <VDivider />
        <VCardText>
          <VList density="compact" class="bg-transparent">
            <VListItem v-for="(row, idx) in breakdownRows" :key="idx">
              <template #prepend>
                <VIcon :icon="row.type === 'income' ? 'tabler-plus' : 'tabler-minus'" :color="row.type === 'income' ? 'success' : 'error'" />
              </template>
              <VListItemTitle>{{ row.label }}</VListItemTitle>
              <template #append>
                <span :class="row.type === 'income' ? 'text-success' : 'text-error'" class="font-weight-bold">
                  {{ row.type === 'income' ? '+' : '-' }}{{ formatCurrency(row.value) }}
                </span>
              </template>
            </VListItem>
          </VList>
          <VDivider class="my-3" />
          <div class="d-flex justify-space-between align-center">
            <strong>المرتب النهائي</strong>
            <span class="text-h6 text-primary font-weight-black">{{ formatCurrency(breakdownNet) }}</span>
          </div>
          <div v-if="activeSalary?.notes" class="mt-3 text-body-2 text-medium-emphasis">
            ملاحظات: {{ activeSalary.notes }}
          </div>
        </VCardText>
      </VCard>
    </VDialog>
  </div>
</template>

<style lang="scss" scoped>
// ─── حاوية الصفحة (full-width) ───
.inventory-page {
  padding: 12px;
  width: 100%;
  max-width: 100%;
  box-sizing: border-box;

  @media (min-width: 600px) { padding: 16px; }
  @media (min-width: 960px) { padding: 20px 24px; }
  @media (min-width: 1280px) { padding: 24px 28px; }
}

// ─── Header actions ───
.inv-header-actions {
  @media (max-width: 599px) {
    width: 100%;
    .inv-action-btn { flex: 1; }
    .inv-action-label { display: none; }
  }
}
.inv-action-btn { min-height: 44px; border-radius: 10px; }

// ─── KPI Strip: horizontal scroll on mobile ───
.inv-stats-row {
  --v-row-gutter: 10px;
  @media (min-width: 600px) { --v-row-gutter: 14px; }
}

@media (max-width: 959px) {
  .inv-stats-row.inv-stats-row--scroll {
    flex-wrap: nowrap !important;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scroll-snap-type: x mandatory;
    scrollbar-width: thin;
    margin-inline: -6px;
    padding-inline: 6px 10px;
    padding-bottom: 8px;
    mask-image: linear-gradient(to left, transparent 0, #000 12px, #000 calc(100% - 12px), transparent 100%);

    .inv-stats-col {
      flex: 0 0 auto !important;
      width: min(44vw, 162px) !important;
      max-width: none !important;
      scroll-snap-align: start;
    }
  }
}

// ─── KPI Cards (gradient) ───
.inv-kpi-card {
  border-radius: 14px !important;
  overflow: hidden;
  border: none !important;
  color: #fff !important;
  transition: transform 0.2s ease, box-shadow 0.2s ease;

  &:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,0.14) !important; }
  .text-overline { color: rgba(255,255,255,0.85) !important; }

  &--primary  { background: linear-gradient(135deg, rgb(var(--v-theme-primary)) 0%, rgba(var(--v-theme-primary),.72) 100%) !important; }
  &--info     { background: linear-gradient(135deg, #0ea5e9 0%, #0369a1 100%) !important; }
  &--success  { background: linear-gradient(135deg, #10b981 0%, #047857 100%) !important; }
  &--secondary{ background: linear-gradient(135deg, #64748b 0%, #475569 100%) !important; }
  &--error    { background: linear-gradient(135deg, #ef4444 0%, #b91c1c 100%) !important; }
  &--net      { background: linear-gradient(135deg, #7c3aed 0%, #4f46e5 100%) !important; }
}

.inv-kpi-icon {
  width: 48px; height: 48px;
  border-radius: 12px;
  background: rgba(255,255,255,0.2);
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
  color: #fff !important;
}

// ─── Exec Summary Cards ───
.inv-exec-card {
  border: none !important;
  color: #fff !important;
  transition: transform 0.2s ease, box-shadow 0.2s ease;
  &:hover { transform: translateY(-2px); box-shadow: 0 10px 30px rgba(0,0,0,0.15) !important; }
  .text-overline { color: rgba(255,255,255,0.85) !important; }

  &--total   { background: linear-gradient(135deg, rgb(var(--v-theme-primary)) 0%, rgba(var(--v-theme-primary),.72) 100%) !important; }
  &--paid    { background: linear-gradient(135deg, #10b981 0%, #047857 100%) !important; }
  &--pending { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important; }
}

.inv-exec-icon {
  width: 52px; height: 52px;
  border-radius: 14px;
  background: rgba(255,255,255,0.2);
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}

// ─── Equation card ───
.equation-card {
  border-inline-start: 4px solid rgb(var(--v-theme-success));
}
.equation-wide {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.1);
  border-radius: 14px !important;
}
.equation-step--result {
  padding: 8px 12px;
  border-radius: 10px;
  background: rgba(var(--v-theme-primary), 0.08);
}
.equation-op {
  align-self: center;
  font-weight: 800;
  font-size: 1.1rem;
  opacity: 0.55;
}

// ─── Panel (section cards) ───
.panel {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.1) !important;
  border-radius: 14px !important;
  background: rgb(var(--v-theme-surface)) !important;
  transition: box-shadow 0.2s ease;
  &:hover { box-shadow: 0 4px 20px rgba(0,0,0,0.06) !important; }
}

// ─── Filter card ───
.filter-card {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08) !important;
  border-radius: 14px !important;
  background: rgba(var(--v-theme-surface), 0.8) !important;
}

// ─── Table ───
.inv-table :deep(.v-table) { font-variant-numeric: tabular-nums; }
.inv-table :deep(thead th) {
  background: rgba(var(--v-theme-surface-variant), 0.4);
  font-weight: 600;
  font-size: 0.8125rem;
  letter-spacing: 0.02em;
}
.inv-table :deep(tbody tr:hover) {
  background: rgba(var(--v-theme-primary), 0.04) !important;
}

.border-bottom-dashed {
  border-bottom: 1px dashed rgba(var(--v-theme-on-surface), 0.1);
  border-bottom: 1px dashed rgba(var(--v-theme-on-surface), 0.14);
}

@media (min-width: 960px) {
  .inventory-page { padding: 22px; }
}
</style>
