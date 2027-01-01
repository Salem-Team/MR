<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useDisplay, useTheme } from 'vuetify'
import ReportApplyFiltersButton from '@/components/reports/ReportApplyFiltersButton.vue'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import VueApexCharts from '@/shims/SafeVueApexCharts.vue'
import { buildReportDonutOptions, buildReportHorizontalBarOptions } from '@/utils/reportCharts'

const props = defineProps<{
  data: {
    start_date: string | null
    end_date: string | null
    total_custodies: number
    total_amount: number
    total_expenses: number
    total_remaining: number
    by_status: Array<{ status: string; count: number; total_amount: number }>
    by_branch: Array<{ branch_id?: number | null; branch_name: string; count: number; total_amount: number }>
    by_employee: Array<{ employee_name: string; count: number; total_amount: number }>
    custodies: Array<any>
  }
  branches: Array<{ id: number; name: string }>
  employees: Array<{ id: number; name: string }>
  filters: {
    start_date?: string
    end_date?: string
    branch_id?: string
    employee_id?: string
  }
}>()

const vuetifyTheme = useTheme()
const display = useDisplay()

const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')
const selectedBranch = ref(props.filters?.branch_id || '')
const selectedEmployee = ref(props.filters?.employee_id || '')

function applyFilters() {
  router.get('/reports/custodies/report', {
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    branch_id: selectedBranch.value || undefined,
    employee_id: selectedEmployee.value || undefined,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

const exportUrl = computed(() => {
  const params = new URLSearchParams()
  if (startDate.value)
    params.set('start_date', startDate.value)
  if (endDate.value)
    params.set('end_date', endDate.value)
  if (selectedBranch.value)
    params.set('branch_id', selectedBranch.value)
  if (selectedEmployee.value)
    params.set('employee_id', selectedEmployee.value)
  const qs = params.toString()
  return `/reports/custodies/export${qs ? `?${qs}` : ''}`
})

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount)
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    pending_accountant_approval: 'في انتظار موافقة المحاسب',
    pending_admin_approval: 'في انتظار موافقة الأدمن',
    approved: 'معتمدة',
    closed: 'مغلقة',
    settled: 'مسواة',
    rejected: 'مرفوضة',
  }
  return labels[status] || 'غير محدد'
}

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

const branchOptions = computed(() => {
  const options = [{ title: 'الكل', value: '' }]
  props.branches.forEach((branch) => {
    options.push({ title: branch.name, value: branch.id.toString() })
  })
  return options
})

const employeeOptions = computed(() => {
  const options = [{ title: 'الكل', value: '' }]
  props.employees.forEach((emp) => {
    options.push({ title: emp.name, value: emp.id.toString() })
  })
  return options
})

const custodyStatusDonutSeries = computed(() => props.data.by_status.map(s => s.count))
const custodyStatusDonutOptions = computed(() =>
  buildReportDonutOptions(
    vuetifyTheme.current.value,
    props.data.by_status.map(s => getStatusLabel(s.status)),
  ),
)

const custodyBranchSlice = computed(() =>
  [...props.data.by_branch].sort((a, b) => b.total_amount - a.total_amount).slice(0, 8),
)
const custodyBranchBarSeries = computed(() => [
  { name: 'مبلغ العهد', data: custodyBranchSlice.value.map(b => b.total_amount) },
])
const custodyBranchBarOptions = computed(() => {
  const base = buildReportHorizontalBarOptions(
    vuetifyTheme.current.value,
    custodyBranchSlice.value.map(b =>
      b.branch_name.length > 22 ? `${b.branch_name.slice(0, 22)}…` : b.branch_name,
    ),
  )
  return {
    ...base,
    colors: ['rgb(var(--v-theme-primary))'],
    xaxis: {
      ...(base.xaxis as Record<string, unknown>),
      labels: { formatter: (val: string) => formatCurrency(Number(val)) },
    },
  }
})

const custodyEmployeeSlice = computed(() =>
  [...props.data.by_employee].sort((a, b) => b.total_amount - a.total_amount).slice(0, 8),
)
const custodyEmployeeBarSeries = computed(() => [
  { name: 'مبلغ العهد', data: custodyEmployeeSlice.value.map(e => e.total_amount) },
])
const custodyEmployeeBarOptions = computed(() => {
  const base = buildReportHorizontalBarOptions(
    vuetifyTheme.current.value,
    custodyEmployeeSlice.value.map(e =>
      e.employee_name.length > 22 ? `${e.employee_name.slice(0, 22)}…` : e.employee_name,
    ),
  )
  return {
    ...base,
    colors: ['rgb(var(--v-theme-info))'],
    xaxis: {
      ...(base.xaxis as Record<string, unknown>),
      labels: { formatter: (val: string) => formatCurrency(Number(val)) },
    },
  }
})

const donutHeight = computed(() => (display.xs.value ? 240 : 300))
const branchChartHeight = computed(() =>
  Math.min(400, Math.max(200, custodyBranchSlice.value.length * 44 + 100)),
)
const employeeChartHeight = computed(() =>
  Math.min(400, Math.max(200, custodyEmployeeSlice.value.length * 44 + 100)),
)

const avgAmountPerCustody = computed(() => {
  const n = props.data.total_custodies
  if (!n)
    return 0
  return Number(props.data.total_amount ?? 0) / n
})

const custodyListHeaders = [
  { title: 'كود الموظف', key: 'employee_code', align: 'start' as const },
  { title: 'اسم الموظف', key: 'employee_name', align: 'start' as const },
  { title: 'الموبايل', key: 'phone', align: 'start' as const },
  { title: 'كود العهدة', key: 'code', align: 'start' as const },
  { title: 'اسم الفرع', key: 'branch_name', align: 'start' as const },
  { title: 'المبلغ', key: 'amount', align: 'end' as const },
  { title: 'المصروفات', key: 'total_expenses', align: 'end' as const },
  { title: 'المتبقي', key: 'remaining_amount', align: 'end' as const },
  { title: 'الحالة', key: 'status', align: 'center' as const },
]
</script>

<template>
  <Head title="تقرير العهد المالية" />

  <div class="index-page-layout reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="reports-page-card">
          <ReportPageToolbar title="تقرير العهد المالية">
            <template #actions>
              <VBtn
                color="primary"
                variant="tonal"
                :href="exportUrl"
                target="_blank"
                rel="noopener"
              >
                <VIcon icon="tabler-file-spreadsheet" start />
                تصدير Excel
              </VBtn>
            </template>
          </ReportPageToolbar>

          <VDivider />

          <VCardText>
            <!-- Filters -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="startDate"
                  label="من تاريخ"
                  density="compact"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="endDate"
                  label="إلى تاريخ"
                  density="compact"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppSelect
                  v-model="selectedBranch"
                  :items="branchOptions"
                  label="الفرع"
                  density="compact"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppSelect
                  v-model="selectedEmployee"
                  :items="employeeOptions"
                  label="الموظف"
                  density="compact"
                />
              </VCol>
              <VCol
                cols="12"
                class="d-flex flex-wrap gap-2"
              >
                <ReportApplyFiltersButton @apply="applyFilters" />
              </VCol>
            </VRow>

            <!-- KPI -->
            <VRow class="mb-4 report-kpi-row">
              <VCol
                cols="12"
                sm="6"
                md="4"
                lg="4"
              >
                <VCard
                  variant="tonal"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1">
                      {{ data.total_custodies }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي العهد
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                md="4"
                lg="4"
              >
                <VCard
                  variant="tonal"
                  color="primary"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-primary">
                      {{ formatCurrency(data.total_amount) }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي المبلغ
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                md="4"
                lg="4"
              >
                <VCard
                  variant="tonal"
                  color="warning"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-warning">
                      {{ formatCurrency(data.total_expenses) }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي المصروفات
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                md="6"
                lg="6"
              >
                <VCard
                  variant="tonal"
                  :color="data.total_remaining > 0 ? 'error' : 'success'"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div
                      :class="data.total_remaining > 0 ? 'text-error' : 'text-success'"
                      class="text-h4 mb-1"
                    >
                      {{ formatCurrency(data.total_remaining) }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      المبلغ المتبقي
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                md="6"
                lg="6"
              >
                <VCard
                  variant="tonal"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1">
                      {{ formatCurrency(avgAmountPerCustody) }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      متوسط مبلغ العهدة
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Charts -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="5"
              >
                <VCard
                  variant="outlined"
                  class="report-chart-card"
                >
                  <VCardTitle class="text-subtitle-1">
                    العهود حسب الحالة
                  </VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="donut"
                      :height="donutHeight"
                      :options="custodyStatusDonutOptions"
                      :series="custodyStatusDonutSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="7"
              >
                <VCard
                  variant="outlined"
                  class="report-chart-card mb-4"
                >
                  <VCardTitle class="text-subtitle-1">
                    مبالغ العهد حسب الفرع (أعلى 8)
                  </VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="branchChartHeight"
                      :options="custodyBranchBarOptions"
                      :series="custodyBranchBarSeries"
                    />
                  </VCardText>
                </VCard>
                <VCard
                  variant="outlined"
                  class="report-chart-card"
                >
                  <VCardTitle class="text-subtitle-1">
                    مبالغ العهد حسب الموظف (أعلى 8)
                  </VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="employeeChartHeight"
                      :options="custodyEmployeeBarOptions"
                      :series="custodyEmployeeBarSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- By Status, Branch, Employee -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="4"
              >
                <VCard variant="outlined">
                  <VCardTitle>التوزيع حسب الحالة</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <VList>
                      <VListItem
                        v-for="status in data.by_status"
                        :key="status.status"
                      >
                        <VListItemTitle>{{ getStatusLabel(status.status) }}</VListItemTitle>
                        <VListItemSubtitle>
                          <div class="d-flex gap-2 mt-1">
                            <VChip
                              :color="getStatusColor(status.status)"
                              size="small"
                              variant="tonal"
                            >
                              {{ status.count }} عهدة
                            </VChip>
                            <span class="text-body-2">
                              {{ formatCurrency(status.total_amount) }}
                            </span>
                          </div>
                        </VListItemSubtitle>
                      </VListItem>
                    </VList>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="4"
              >
                <VCard variant="outlined">
                  <VCardTitle>التوزيع حسب الفرع</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <VList>
                      <VListItem
                        v-for="branch in data.by_branch"
                        :key="branch.branch_name"
                      >
                        <VListItemTitle>
                          <BranchChip :branch-id="branch.branch_id" :name="branch.branch_name" />
                        </VListItemTitle>
                        <VListItemSubtitle>
                          <div class="d-flex gap-2 mt-1">
                            <VChip
                              color="primary"
                              size="small"
                              variant="tonal"
                            >
                              {{ branch.count }} عهدة
                            </VChip>
                            <span class="text-body-2">
                              {{ formatCurrency(branch.total_amount) }}
                            </span>
                          </div>
                        </VListItemSubtitle>
                      </VListItem>
                    </VList>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="4"
              >
                <VCard variant="outlined">
                  <VCardTitle>التوزيع حسب الموظف</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <VList>
                      <VListItem
                        v-for="employee in data.by_employee"
                        :key="employee.employee_name"
                      >
                        <VListItemTitle>{{ employee.employee_name }}</VListItemTitle>
                        <VListItemSubtitle>
                          <div class="d-flex gap-2 mt-1">
                            <VChip
                              color="info"
                              size="small"
                              variant="tonal"
                            >
                              {{ employee.count }} عهدة
                            </VChip>
                            <span class="text-body-2">
                              {{ formatCurrency(employee.total_amount) }}
                            </span>
                          </div>
                        </VListItemSubtitle>
                      </VListItem>
                    </VList>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Custodies List -->
            <VRow>
              <VCol cols="12">
                <VCard variant="outlined">
                  <VCardTitle>قائمة العهد المالية</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <VDataTable
                      :headers="custodyListHeaders"
                      :items="data.custodies"
                      class="no-sticky-actions-col elevation-0"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                    >
                      <template #item.employee_name="{ item }">
                        {{ item.employee_name }}
                        <div v-if="item.email" class="text-caption text-medium-emphasis">{{ item.email }}</div>
                      </template>
                      <template #item.phone="{ item }">
                        <bdi dir="ltr">{{ item.phone || '—' }}</bdi>
                      </template>
                      <template #item.code="{ item }">
                        <VChip
                          color="primary"
                          variant="tonal"
                          size="small"
                        >
                          {{ item.code }}
                        </VChip>
                      </template>
                      <template #item.branch_name="{ item }">
                        <BranchChip :branch-id="item.branch_id" :name="item.branch_name" sm />
                      </template>
                      <template #item.amount="{ item }">
                        <span class="font-weight-medium text-primary">
                          {{ formatCurrency(item.amount) }}
                        </span>
                      </template>
                      <template #item.total_expenses="{ item }">
                        <span class="font-weight-medium text-warning">
                          {{ formatCurrency(item.total_expenses) }}
                        </span>
                      </template>
                      <template #item.remaining_amount="{ item }">
                        <span
                          :class="item.remaining_amount > 0 ? 'text-error' : 'text-success'"
                          class="font-weight-medium"
                        >
                          {{ formatCurrency(item.remaining_amount) }}
                        </span>
                      </template>
                      <template #item.status="{ item }">
                        <VChip
                          :color="getStatusColor(item.status)"
                          size="small"
                          variant="tonal"
                        >
                          {{ getStatusLabel(item.status) }}
                        </VChip>
                      </template>
                    </VDataTable>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
