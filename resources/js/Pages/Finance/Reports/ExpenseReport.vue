<script setup lang="ts">
import { expenseCategoryLabel } from '@/utils/financeLabels'
import { computed, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useTheme } from 'vuetify'
import { getBarChartConfig, getDonutChartConfig } from '@core/libs/apex-chart/apexCharConfig'
import ReportApplyFiltersButton from '@/components/reports/ReportApplyFiltersButton.vue'
import ReportPageToolbar from '@/components/reports/ReportPageToolbar.vue'
import { useFinanceReportDownloads } from '@/composables/useFinanceReportDownloads'
import VueApexCharts from '@/shims/SafeVueApexCharts.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import PeriodPresets from '@/components/finance/PeriodPresets.vue'

const props = defineProps<{
  data: {
    period?: { id: number; name: string } | null
    start_date: string
    end_date: string
    total_expenses: number
    total_count: number
    by_category: Array<{
      category: string
      count: number
      total: number
      expenses: Array<any>
    }>
    by_project: Array<{
      project_id: number
      project_name: string
      total: number
      count: number
    }>
    by_department: Array<{
      department_id: number
      department_name: string
      total: number
      count: number
    }>
    by_payment_method: Array<{ payment_method: string | null; label: string; count: number; total: number }>
  }
  periods: Array<{ id: number; fiscal_year: number; period_number: number; name: string }>
  projects: Array<{ id: number; name: string; code: string }>
  departments: Array<{ id: number; name: string }>
  filters: {
    period_id?: string
    start_date?: string
    end_date?: string
    project_id?: string
    department_id?: string
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()

const selectedPeriod = ref(props.filters?.period_id || '')
const startDate = ref(props.filters?.start_date || '')
const endDate = ref(props.filters?.end_date || '')
const selectedProject = ref(props.filters?.project_id || '')
const selectedDepartment = ref(props.filters?.department_id || '')
const filterOpen = ref(false)

const exportQuery = computed(() => ({
  period_id: selectedPeriod.value || undefined,
  start_date: startDate.value || undefined,
  end_date: endDate.value || undefined,
  project_id: selectedProject.value || undefined,
  department_id: selectedDepartment.value || undefined,
}))

const {
  immediatePdfHref,
  exportBusy,
  queuePdf,
} = useFinanceReportDownloads('expense-report', exportQuery, { includeExcel: false })

function applyFilters() {
  router.get('/finance/reports/expense-report', {
    period_id: selectedPeriod.value || undefined,
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
    project_id: selectedProject.value || undefined,
    department_id: selectedDepartment.value || undefined,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount)
}

const periodOptions = computed(() => {
  const options = [{ title: 'اختر الفترة', value: '' }]
  props.periods.forEach((period) => {
    options.push({ title: period.name || `${period.fiscal_year} - ${period.period_number}`, value: period.id.toString() })
  })
  return options
})

const projectOptions = computed(() => {
  const options = [{ title: 'الكل', value: '' }]
  props.projects.forEach((project) => {
    options.push({ title: `${project.code} - ${project.name}`, value: project.id.toString() })
  })
  return options
})

const departmentOptions = computed(() => {
  const options = [{ title: 'الكل', value: '' }]
  props.departments.forEach((dept) => {
    options.push({ title: dept.name, value: dept.id.toString() })
  })
  return options
})

const totalExpensesNum = computed(() => Number(props.data?.total_expenses ?? 0))
const totalCountNum = computed(() => Number(props.data?.total_count ?? 0))
const avgExpense = computed(() =>
  totalCountNum.value > 0 ? totalExpensesNum.value / totalCountNum.value : 0,
)

const categoryDonutTop = computed(() => {
  const rows = [...(props.data?.by_category ?? [])]
  rows.sort((a, b) => Number(b.total) - Number(a.total))
  return rows.slice(0, 10)
})

const categoryDonutSeries = computed(() => categoryDonutTop.value.map(c => Number(c.total)))
const categoryDonutOptions = computed(() => ({
  ...getDonutChartConfig(vuetifyTheme.current.value),
  labels: categoryDonutTop.value.map(c => (c.category?.length > 24 ? `${c.category.slice(0, 24)}…` : c.category) || '—'),
}))

const projectBarTop = computed(() => {
  const rows = [...(props.data?.by_project ?? [])]
  rows.sort((a, b) => Number(b.total) - Number(a.total))
  return rows.slice(0, 8)
})

const projectBarOptions = computed(() => {
  const base = getBarChartConfig(vuetifyTheme.current.value)
  const cats = projectBarTop.value.map(
    p => (p.project_name?.length > 26 ? `${p.project_name.slice(0, 26)}…` : p.project_name) || '—',
  )
  return {
    ...base,
    chart: { ...base.chart, id: 'expense-report-project-bar' },
    colors: ['rgb(var(--v-theme-error))'],
    xaxis: {
      ...base.xaxis,
      categories: cats.length ? cats : ['—'],
    },
  }
})

const projectBarSeries = computed(() => [
  {
    name: 'المصروف',
    data: projectBarTop.value.length ? projectBarTop.value.map(p => Number(p.total)) : [0],
  },
])

const categoryDonutHasData = computed(
  () => categoryDonutSeries.value.reduce((a, b) => a + b, 0) > 0.01,
)
</script>

<template>
  <Head :title="t('Expense Report')" />

  <div class="index-page-layout reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="expense-report-page reports-page-card">
          <ReportPageToolbar bar title="تقرير المصروفات" back-to="/finance" back-label="المالية">
            <template #actions>
              <VBtn
                v-if="immediatePdfHref"
                color="primary"
                variant="tonal"
                class="text-none"
                :href="immediatePdfHref"
                tag="a"
                prepend-icon="tabler-file-type-pdf"
              >
                PDF فوري
              </VBtn>
              <VBtn variant="outlined" color="secondary" class="text-none" :loading="exportBusy" @click="queuePdf">
                طابور PDF
              </VBtn>
            </template>
          </ReportPageToolbar>

          <PeriodPresets />

          <VDivider />

          <VCardText>
            <!-- Flash messages -->
            <VAlert v-if="$page.props.flash?.success" type="success" variant="tonal" closable class="mb-4">
              {{ $page.props.flash.success }}
            </VAlert>
            <VAlert v-if="$page.props.flash?.error" type="error" variant="tonal" closable class="mb-4">
              {{ $page.props.flash.error }}
            </VAlert>

            <!-- Filters Section -->
            <div class="filter-section glass-card mb-4">
              <div class="filter-section__header" @click="filterOpen = !filterOpen">
                <div class="d-flex align-center gap-2">
                  <VIcon icon="tabler-filter" color="primary" size="20" />
                  <span class="text-subtitle-2 font-weight-bold">البحث والتصفية</span>
                </div>
                <VBtn
                  class="filter-toggle-btn"
                  variant="tonal"
                  color="primary"
                  size="small"
                  :prepend-icon="filterOpen ? 'tabler-chevron-up' : 'tabler-chevron-down'"
                  @click.stop="filterOpen = !filterOpen"
                >
                  {{ filterOpen ? 'إخفاء' : 'بحث وتصفية' }}
                </VBtn>
              </div>
              <VExpandTransition>
                <div v-show="filterOpen" class="filter-section__body">
                  <VRow class="mt-3">
                    <VCol cols="12" md="3">
                      <AppSelect
                        v-model="selectedPeriod"
                        :items="periodOptions"
                        label="الفترة المالية"
                        density="comfortable"
                        hide-details
                      />
                    </VCol>
                    <VCol cols="12" md="2">
                      <AppDateTimePicker
                        v-model="startDate"
                        label="من تاريخ"
                        density="comfortable"
                        hide-details
                      />
                    </VCol>
                    <VCol cols="12" md="2">
                      <AppDateTimePicker
                        v-model="endDate"
                        label="إلى تاريخ"
                        density="comfortable"
                        hide-details
                      />
                    </VCol>
                    <VCol cols="12" md="2">
                      <AppSelect
                        v-model="selectedProject"
                        :items="projectOptions"
                        label="المشروع"
                        density="comfortable"
                        hide-details
                      />
                    </VCol>
                    <VCol cols="12" md="2">
                      <AppSelect
                        v-model="selectedDepartment"
                        :items="departmentOptions"
                        label="القسم"
                        density="comfortable"
                        hide-details
                      />
                    </VCol>
                    <VCol cols="12" md="3">
                      <ReportApplyFiltersButton block @apply="applyFilters">
                        تطبيق
                      </ReportApplyFiltersButton>
                    </VCol>
                  </VRow>
                </div>
              </VExpandTransition>
            </div>

            <VAlert type="info" variant="tonal" density="compact" class="mb-4 d-print-none">
              أرقام هذا التقرير من وحدة المصروفات فقط؛ لا تشمل المواد والرواتب والمستخلصات والعهد وفواتير الموردين.
              تكلفة المشروع الكاملة في <Link href="/finance/reports/project-profitability">تقرير ربحية المشاريع</Link>.
            </VAlert>

            <!-- Summary Cards: horizontal scroll on mobile -->
            <div class="stats-scroll-row mb-4">
              <div class="stat-card stat-card--error">
                <div class="stat-card__icon-wrap">
                  <VIcon icon="tabler-receipt" size="22" />
                </div>
                <div class="stat-card__label">إجمالي المصروفات</div>
                <div class="stat-card__value text-error">{{ formatCurrency(data.total_expenses) }}</div>
              </div>
              <div class="stat-card stat-card--primary">
                <div class="stat-card__icon-wrap">
                  <VIcon icon="tabler-list-numbers" size="22" />
                </div>
                <div class="stat-card__label">عدد المصروفات</div>
                <div class="stat-card__value">{{ data.total_count }}</div>
              </div>
              <div class="stat-card stat-card--info">
                <div class="stat-card__icon-wrap">
                  <VIcon icon="tabler-calculator" size="22" />
                </div>
                <div class="stat-card__label">متوسط قيمة المصروف</div>
                <div class="stat-card__value text-info">{{ formatCurrency(avgExpense) }}</div>
              </div>
            </div>

            <!-- Charts: فئات + مشاريع (بيانات حقيقية) -->
            <VRow
              v-if="categoryDonutTop.length || projectBarTop.length"
              class="mb-4"
            >
              <VCol
                cols="12"
                lg="5"
              >
                <VCard variant="outlined">
                  <VCardItem>
                    <VCardTitle class="text-subtitle-1 font-weight-bold">
                      توزيع المصروف حسب الفئة (أعلى 10)
                    </VCardTitle>
                  </VCardItem>
                  <VCardText class="pt-0">
                    <VueApexCharts
                      v-if="categoryDonutHasData"
                      type="donut"
                      height="300"
                      :options="categoryDonutOptions"
                      :series="categoryDonutSeries"
                    />
                    <div
                      v-else
                      class="text-medium-emphasis text-body-2 pa-4 text-center"
                    >
                      لا توجد فئات لعرضها.
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                lg="7"
              >
                <VCard variant="outlined">
                  <VCardItem>
                    <VCardTitle class="text-subtitle-1 font-weight-bold">
                      أعلى المشاريع مصروفاً (حتى 8)
                    </VCardTitle>
                  </VCardItem>
                  <VCardText class="pt-0">
                    <VueApexCharts
                      v-if="projectBarTop.length"
                      type="bar"
                      height="320"
                      :options="projectBarOptions"
                      :series="projectBarSeries"
                    />
                    <div
                      v-else
                      class="text-medium-emphasis text-body-2 pa-4 text-center"
                    >
                      لا توجد بيانات مشاريع.
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- By Category -->
            <VRow class="mb-4">
              <VCol cols="12">
                <VCard rounded="lg">
                  <VCardTitle class="d-flex align-center gap-2">
                    <VIcon icon="tabler-category" color="primary" size="22" />
                    التوزيع حسب الفئة
                  </VCardTitle>
                  <VDivider />
                  <VCardText>
                    <div class="report-table-wrap">
                      <VTable v-if="data.by_category?.length" class="premium-table">
                        <thead>
                          <tr>
                            <th>الفئة</th>
                            <th>العدد</th>
                            <th class="text-end">
                              الإجمالي
                            </th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr
                            v-for="category in data.by_category"
                            :key="category.category"
                            class="table-row-hover"
                          >
                            <td>{{ expenseCategoryLabel(category.category) }}</td>
                            <td>
                              <VChip size="small" variant="tonal" color="secondary">{{ category.count }}</VChip>
                            </td>
                            <td class="text-end text-error font-weight-medium">
                              {{ formatCurrency(category.total) }}
                            </td>
                          </tr>
                        </tbody>
                      </VTable>
                      <DsEmptyState
                        v-else
                        compact
                        title="لا توجد فئات"
                        description="لا توجد مصروفات مصنّفة في الفترة المحددة."
                        icon="tabler-category"
                      />
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- By Payment Method -->
            <VRow v-if="data.by_payment_method?.length" class="mb-4">
              <VCol cols="12">
                <VCard rounded="lg">
                  <VCardTitle class="d-flex align-center gap-2">
                    <VIcon icon="tabler-credit-card" color="success" size="22" />
                    التوزيع حسب طريقة الدفع
                  </VCardTitle>
                  <VDivider />
                  <VCardText>
                    <div class="report-table-wrap">
                      <VTable class="premium-table">
                        <thead>
                          <tr>
                            <th>طريقة الدفع</th>
                            <th>العدد</th>
                            <th class="text-end">
                              الإجمالي
                            </th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr v-for="method in data.by_payment_method" :key="method.label" class="table-row-hover">
                            <td>{{ method.label }}</td>
                            <td>
                              <VChip size="small" variant="tonal" color="secondary">{{ method.count }}</VChip>
                            </td>
                            <td class="text-end text-error font-weight-medium">
                              {{ formatCurrency(method.total) }}
                            </td>
                          </tr>
                        </tbody>
                      </VTable>
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
            </VRow>

            <!-- By Project and Department -->
            <VRow>
              <VCol
                cols="12"
                md="6"
              >
                <VCard rounded="lg">
                  <VCardTitle class="d-flex align-center gap-2">
                    <VIcon icon="tabler-building-skyscraper" color="info" size="22" />
                    التوزيع حسب المشروع
                  </VCardTitle>
                  <VDivider />
                  <VCardText>
                    <div class="report-table-wrap">
                      <VTable v-if="data.by_project?.length" class="premium-table">
                        <thead>
                          <tr>
                            <th>المشروع</th>
                            <th>العدد</th>
                            <th class="text-end">
                              الإجمالي
                            </th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr
                            v-for="project in data.by_project"
                            :key="project.project_id"
                            class="table-row-hover"
                          >
                            <td>{{ project.project_name }}</td>
                            <td>
                              <VChip size="small" variant="tonal" color="secondary">{{ project.count }}</VChip>
                            </td>
                            <td class="text-end text-error font-weight-medium">
                              {{ formatCurrency(project.total) }}
                            </td>
                          </tr>
                        </tbody>
                      </VTable>
                      <DsEmptyState
                        v-else
                        compact
                        title="لا توجد مشاريع"
                        description="لا توجد مصروفات مرتبطة بمشاريع في الفترة المحددة."
                        icon="tabler-building-skyscraper"
                      />
                    </div>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <VCard rounded="lg">
                  <VCardTitle class="d-flex align-center gap-2">
                    <VIcon icon="tabler-sitemap" color="warning" size="22" />
                    التوزيع حسب القسم
                  </VCardTitle>
                  <VDivider />
                  <VCardText>
                    <div class="report-table-wrap">
                      <VTable v-if="data.by_department?.length" class="premium-table">
                        <thead>
                          <tr>
                            <th>القسم</th>
                            <th>العدد</th>
                            <th class="text-end">
                              الإجمالي
                            </th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr
                            v-for="dept in data.by_department"
                            :key="dept.department_id"
                            class="table-row-hover"
                          >
                            <td>{{ dept.department_name }}</td>
                            <td>
                              <VChip size="small" variant="tonal" color="secondary">{{ dept.count }}</VChip>
                            </td>
                            <td class="text-end text-error font-weight-medium">
                              {{ formatCurrency(dept.total) }}
                            </td>
                          </tr>
                        </tbody>
                      </VTable>
                      <DsEmptyState
                        v-else
                        compact
                        title="لا توجد أقسام"
                        description="لا توجد مصروفات مرتبطة بأقسام في الفترة المحددة."
                        icon="tabler-sitemap"
                      />
                    </div>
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

<style scoped lang="scss">
.filter-section {
  background: rgba(var(--v-theme-surface), 0.95) !important;
  backdrop-filter: blur(12px);
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 12px;
  padding: 1rem;
}

.filter-section__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
}

.filter-toggle-btn {
  @media (min-width: 920px) {
    display: none !important;
  }
}

.filter-section__body {
  @media (min-width: 920px) {
    display: block !important;
  }
}

/* Stats horizontal scroll row */
.stats-scroll-row {
  display: flex;
  gap: 1rem;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  scroll-snap-type: x mandatory;
  padding-bottom: 0.5rem;

  @media (min-width: 600px) {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    overflow-x: visible;
    scroll-snap-type: none;
  }
}

.stat-card {
  min-width: 180px;
  flex-shrink: 0;
  border-radius: 12px;
  padding: 1rem 1.125rem;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
  scroll-snap-align: start;
  transition: transform 0.2s ease, box-shadow 0.2s ease;

  &:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
  }

  @media (min-width: 600px) { min-width: unset; }

  &--error {
    background: linear-gradient(135deg, rgba(var(--v-theme-error), 0.14) 0%, rgba(var(--v-theme-error), 0.04) 100%);
    border-color: rgba(var(--v-theme-error), 0.25) !important;
    .stat-card__icon-wrap { background: rgba(var(--v-theme-error), 0.15); color: rgb(var(--v-theme-error)); }
  }
  &--primary {
    background: linear-gradient(135deg, rgba(var(--v-theme-primary), 0.14) 0%, rgba(var(--v-theme-primary), 0.04) 100%);
    border-color: rgba(var(--v-theme-primary), 0.25) !important;
    .stat-card__icon-wrap { background: rgba(var(--v-theme-primary), 0.15); color: rgb(var(--v-theme-primary)); }
  }
  &--info {
    background: linear-gradient(135deg, rgba(var(--v-theme-info), 0.14) 0%, rgba(var(--v-theme-info), 0.04) 100%);
    border-color: rgba(var(--v-theme-info), 0.25) !important;
    .stat-card__icon-wrap { background: rgba(var(--v-theme-info), 0.15); color: rgb(var(--v-theme-info)); }
  }
}

.stat-card__icon-wrap {
  width: 38px;
  height: 38px;
  border-radius: 9px;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 0.25rem;
}

.stat-card__label {
  font-size: 0.72rem;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  font-weight: 600;
  color: rgba(var(--v-theme-on-surface), 0.65);
}

.stat-card__value {
  font-size: 1.15rem;
  font-weight: 800;
  line-height: 1.2;
  word-break: break-word;
}

.expense-report-page .report-table-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.expense-report-page .report-table-wrap :deep(table) {
  min-width: 420px;
}

:deep(.premium-table tbody tr.table-row-hover:hover) {
  background: rgba(var(--v-theme-primary), 0.04) !important;
}
</style>
