<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useDisplay, useTheme } from 'vuetify'
import ReportApplyFiltersButton from '@/components/reports/ReportApplyFiltersButton.vue'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import VueApexCharts from '@/shims/SafeVueApexCharts.vue'
import { openExportInNewTab } from '@/utils/listExport'
import { buildReportDonutOptions, buildReportHorizontalBarOptions } from '@/utils/reportCharts'

const props = defineProps<{
  data: {
    start_date: string | null
    end_date: string | null
    summary: {
      total_employees: number
      active_employees: number
      inactive_employees: number
      by_department: Array<{ department_name: string; count: number; active: number }>
      by_designation: Array<{ designation_name: string; count: number }>
      by_branch: Array<{ branch_name: string; count: number }>
      by_employment_type: Array<{ type: string; count: number }>
    }
    employees: Array<any>
  }
  departments: Array<{ id: number; name: string }>
  designations: Array<{ id: number; name: string }>
  filters: {
    start_date?: string
    end_date?: string
    department_id?: string
    designation_id?: string
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()
const display = useDisplay()

const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')
const selectedDepartment = ref(props.filters?.department_id || '')
const selectedDesignation = ref(props.filters?.designation_id || '')

function applyFilters() {
  router.get('/reports/hr/employee-summary', {
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    department_id: selectedDepartment.value || undefined,
    designation_id: selectedDesignation.value || undefined,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

function exportReport() {
  openExportInNewTab('/reports/hr/employee-summary/export', {
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    department_id: selectedDepartment.value || undefined,
    designation_id: selectedDesignation.value || undefined,
  })
}

const departmentOptions = computed(() => {
  const options = [{ title: 'الكل', value: '' }]
  props.departments.forEach((dept) => {
    options.push({ title: dept.name, value: dept.id.toString() })
  })
  return options
})

const designationOptions = computed(() => {
  const options = [{ title: 'الكل', value: '' }]
  props.designations.forEach((des) => {
    options.push({ title: des.name, value: des.id.toString() })
  })
  return options
})

const activeStatusDonutSeries = computed(() => [
  props.data.summary.active_employees,
  props.data.summary.inactive_employees,
])
const activeStatusDonutOptions = computed(() =>
  buildReportDonutOptions(vuetifyTheme.current.value, ['نشط', 'غير نشط']),
)

const departmentBarSlice = computed(() =>
  [...props.data.summary.by_department].sort((a, b) => b.count - a.count).slice(0, 10),
)
const departmentBarSeries = computed(() => [
  { name: 'الموظفين', data: departmentBarSlice.value.map(d => d.count) },
])
const departmentBarOptions = computed(() => ({
  ...buildReportHorizontalBarOptions(
    vuetifyTheme.current.value,
    departmentBarSlice.value.map(d =>
      d.department_name.length > 24 ? `${d.department_name.slice(0, 24)}…` : d.department_name,
    ),
  ),
  colors: ['rgb(var(--v-theme-primary))'],
}))
const departmentBarHeight = computed(() =>
  Math.min(400, Math.max(200, departmentBarSlice.value.length * 36 + 100)),
)
const donutHeight = computed(() => (display.xs.value ? 240 : 280))

const activeRatePct = computed(() => {
  const t = props.data.summary.total_employees
  if (!t)
    return 0
  return Math.round((props.data.summary.active_employees / t) * 100)
})

const deptTableHeaders = [
  { title: 'القسم', key: 'department_name' },
  { title: 'إجمالي الموظفين', key: 'count', align: 'end' as const },
  { title: 'نشطين', key: 'active', align: 'center' as const },
  { title: 'غير نشطين', key: 'inactive', align: 'center' as const },
]

const deptTableItems = computed(() =>
  props.data.summary.by_department.map(d => ({
    ...d,
    inactive: Math.max(0, d.count - d.active),
  })),
)

const employeeListHeaders = [
  { title: 'الاسم', key: 'name' },
  { title: 'البريد الإلكتروني', key: 'email' },
  { title: 'القسم', key: 'department' },
  { title: 'المسمى الوظيفي', key: 'designation' },
  { title: 'الفرع', key: 'branch' },
  { title: 'الحالة', key: 'status' },
  { title: 'نوع التوظيف', key: 'employment_type' },
]
</script>

<template>
  <Head :title="t('Employee Summary Report')" />

  <div class="index-page-layout reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="reports-page-card">
          <ReportPageToolbar title="تقرير ملخص الموظفين">
            <template #actions>
              <VBtn
                color="primary"
                prepend-icon="tabler-download"
                @click="exportReport"
              >
                تصدير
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
                  v-model="selectedDepartment"
                  :items="departmentOptions"
                  label="القسم"
                  density="compact"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppSelect
                  v-model="selectedDesignation"
                  :items="designationOptions"
                  label="المسمى الوظيفي"
                  density="compact"
                />
              </VCol>
              <VCol
                cols="12"
                md="12"
                class="d-flex flex-wrap gap-2"
              >
                <ReportApplyFiltersButton @apply="applyFilters" />
              </VCol>
            </VRow>

            <!-- Summary Cards -->
            <VRow class="mb-4 report-kpi-row">
              <VCol
                cols="12"
                sm="6"
                lg="3"
              >
                <VCard variant="tonal" class="report-kpi-tile h-100">
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1">
                      {{ data.summary.total_employees }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      إجمالي الموظفين
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="3"
              >
                <VCard
                  variant="tonal"
                  color="success"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-success">
                      {{ data.summary.active_employees }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      موظفين نشطين
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="3"
              >
                <VCard
                  variant="tonal"
                  color="error"
                  class="report-kpi-tile h-100"
                >
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-error">
                      {{ data.summary.inactive_employees }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      موظفين غير نشطين
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                sm="6"
                lg="3"
              >
                <VCard variant="tonal" color="primary" class="report-kpi-tile h-100">
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1 text-primary">
                      {{ activeRatePct }}%
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      نسبة النشط من الإجمالي
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol cols="12" sm="6" lg="3">
                <VCard variant="tonal" class="report-kpi-tile h-100">
                  <VCardText class="pa-4 pa-sm-5">
                    <div class="text-h4 mb-1">
                      {{ data.summary.by_department.length }}
                    </div>
                    <div class="text-body-2 text-medium-emphasis">
                      عدد الأقسام
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Charts -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined" class="report-chart-card h-100">
                  <VCardTitle>التوزيع حسب الحالة</VCardTitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="donut"
                      :height="donutHeight"
                      :options="activeStatusDonutOptions"
                      :series="activeStatusDonutSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined" class="report-chart-card h-100">
                  <VCardTitle>أكبر الأقسام (عدد الموظفين)</VCardTitle>
                  <VCardSubtitle class="text-body-2 text-medium-emphasis">
                    مخطط أفقي لسهولة القراءة على الموبايل
                  </VCardSubtitle>
                  <VDivider />
                  <VCardText class="report-chart-area">
                    <VueApexCharts
                      type="bar"
                      :height="departmentBarHeight"
                      :options="departmentBarOptions"
                      :series="departmentBarSeries"
                    />
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- By Department -->
            <VRow class="mb-4">
              <VCol cols="12">
                <VCard variant="outlined" class="report-chart-card">
                  <VCardTitle>التوزيع حسب الأقسام</VCardTitle>
                  <VDivider />
                  <VCardText class="pa-0 pa-sm-2">
                    <VDataTable
                      :headers="deptTableHeaders"
                      :items="deptTableItems"
                      class="no-sticky-actions-col"
                      density="comfortable"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                    >
                      <template #item.active="{ item }">
                        <VChip color="success" size="small" variant="tonal">
                          {{ item.active }}
                        </VChip>
                      </template>
                      <template #item.inactive="{ item }">
                        <VChip color="error" size="small" variant="tonal">
                          {{ item.inactive }}
                        </VChip>
                      </template>
                    </VDataTable>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- By Designation -->
            <VRow class="mb-4">
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined" class="report-chart-card h-100">
                  <VCardTitle>التوزيع حسب المسمى الوظيفي</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <VList>
                      <VListItem
                        v-for="des in data.summary.by_designation"
                        :key="des.designation_name"
                      >
                        <VListItemTitle>{{ des.designation_name }}</VListItemTitle>
                        <VListItemSubtitle>
                          <VChip
                            color="primary"
                            size="small"
                            variant="tonal"
                          >
                            {{ des.count }} موظف
                          </VChip>
                        </VListItemSubtitle>
                      </VListItem>
                    </VList>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <VCard variant="outlined" class="report-chart-card h-100">
                  <VCardTitle>التوزيع حسب نوع التوظيف</VCardTitle>
                  <VDivider />
                  <VCardText>
                    <VList>
                      <VListItem
                        v-for="type in data.summary.by_employment_type"
                        :key="type.type"
                      >
                        <VListItemTitle>{{ type.type }}</VListItemTitle>
                        <VListItemSubtitle>
                          <VChip
                            color="info"
                            size="small"
                            variant="tonal"
                          >
                            {{ type.count }} موظف
                          </VChip>
                        </VListItemSubtitle>
                      </VListItem>
                    </VList>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- Employees List -->
            <VRow>
              <VCol cols="12">
                <VCard variant="outlined" class="report-chart-card">
                  <VCardTitle>قائمة الموظفين</VCardTitle>
                  <VDivider />
                  <VCardText class="pa-0 pa-sm-2">
                    <VDataTable
                      :headers="employeeListHeaders"
                      :items="data.employees"
                      class="no-sticky-actions-col"
                      density="comfortable"
                      :items-per-page="10"
                      mobile-breakpoint="md"
                    >
                      <template #item.branch="{ item }">
                        <BranchChip :branch-id="item.branch_id" :name="item.branch" sm />
                      </template>
                      <template #item.status="{ item }">
                        <VChip
                          :color="item.status === 'active' ? 'success' : 'error'"
                          size="small"
                          variant="tonal"
                        >
                          {{ item.status === 'active' ? 'نشط' : 'غير نشط' }}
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
