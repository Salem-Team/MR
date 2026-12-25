<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useDisplay, useTheme } from 'vuetify'
import VueApexCharts from 'vue3-apexcharts'
import { useCrudCan } from '@/composables/useCrudCan'
import { useDialog } from '@/composables/useDialog'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import AppPageHeader from '@/components/AppPageHeader.vue'

const props = defineProps<{
  kpis: any
  stats: {
    total: number
    active: number
    dynamic: number
    manual: number
  }
  departments: Array<{ id: number; name: string }>
  projects?: Array<{ id: number; name: string; code?: string | null }>
  filters: {
    search?: string
    department_id?: number
    project_id?: number
    calculation_type?: string
    is_active?: string
    context_start?: string
    context_end?: string
    sort?: string
    direction?: string
  }
  can?: { create?: boolean; edit?: boolean; delete?: boolean; manage?: boolean }
  pageStatusMix?: { on_track: number; at_risk: number; off_track: number }
  pageInsights?: { avg_achievement_percent: number; on_track_count: number; page_count: number }
  measurementsByDay?: Array<{ date: string; count: number }>
  kpiUi: {
    tableHeaders: Array<{ title: string; key: string; sortable?: boolean }>
    chartPieLabels: string[]
    activitySeriesName: string
    calculationTypeFilterOptions: Array<{ title: string; value: string }>
    isActiveFilterOptions: Array<{ title: string; value: string }>
    performanceStatus: Record<string, { label: string; color: string }>
    calculationTypePresentation: Record<string, { label: string; color: string }>
  }
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()
const { mdAndUp, xs } = useDisplay()

/** Pie / area charts: shorter on phones so they stay readable without dominating the scroll. */
const dashboardChartHeight = computed(() => (xs.value ? 260 : 320))
const { canCreate, canEdit, canDelete } = useCrudCan(
  {
    create: 'kpis.create',
    edit: 'kpis.edit',
    delete: 'kpis.delete',
  },
  () => (props as { can?: { create?: boolean; edit?: boolean; delete?: boolean } }).can,
)
const { showConfirmDelete } = useDialog()

const pageStatusMix = computed(() => props.pageStatusMix ?? { on_track: 0, at_risk: 0, off_track: 0 })
const measurementsByDay = computed(() => props.measurementsByDay ?? [])

const statusPieSeries = computed(() => [
  pageStatusMix.value.on_track,
  pageStatusMix.value.at_risk,
  pageStatusMix.value.off_track,
])

const statusPieOptions = computed(() => ({
  chart: { type: 'pie', toolbar: { show: false } },
  labels: props.kpiUi.chartPieLabels ?? [],
  legend: { position: 'bottom' },
  theme: { mode: vuetifyTheme.global.current.value.dark ? 'dark' : 'light' },
  responsive: [{ breakpoint: 480, options: { legend: { position: 'bottom' } } }],
}))

const activityLineSeries = computed(() => [{
  name: props.kpiUi.activitySeriesName ?? 'عدد القياسات',
  data: measurementsByDay.value.map(d => d.count),
}])

const activityLineOptions = computed(() => ({
  chart: { type: 'area', toolbar: { show: false }, zoom: { enabled: false } },
  xaxis: { categories: measurementsByDay.value.map(d => d.date) },
  dataLabels: { enabled: false },
  stroke: { curve: 'smooth', width: 2 },
  fill: { type: 'gradient', gradient: { opacityFrom: 0.45, opacityTo: 0.05 } },
  theme: { mode: vuetifyTheme.global.current.value.dark ? 'dark' : 'light' },
  yaxis: { min: 0, tickAmount: 4, labels: { formatter: (val: number) => String(Math.round(val)) } },
}))

const progressBarValue = (pct: number) => Math.min(100, Math.max(0, pct))

const headers = computed(() => props.kpiUi.tableHeaders ?? [])

const search = ref(props.filters?.search || '')
const selectedDepartment = ref(props.filters?.department_id || '')
const selectedProject = ref(props.filters?.project_id || '')
const selectedCalculationType = ref(props.filters?.calculation_type || '')
const selectedIsActive = ref(props.filters?.is_active || '')
const contextStart = ref(props.filters?.context_start || '')
const contextEnd = ref(props.filters?.context_end || '')
const itemsPerPage = ref(props.kpis?.per_page || 15)
const page = ref((props.kpis?.current_page || 1) - 1)

watch(() => props.kpis?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

watch(() => props.kpis?.per_page, (newPerPage) => {
  if (newPerPage)
    itemsPerPage.value = newPerPage
})

const kpisList = computed(() => {
  if (!props.kpis || !props.kpis.data)
    return []
  return props.kpis.data
})

const totalKPIs = computed(() => {
  return props.kpis?.total || 0
})

const departmentOptions = computed(() => [
  { title: 'الكل', value: '' },
  ...props.departments.map(dept => ({ title: dept.name, value: dept.id })),
])

const projectFilterOptions = computed(() => [
  { title: 'الكل', value: '' },
  ...((props.projects ?? []).map(project => ({
    title: project.code ? `${project.name} (${project.code})` : project.name,
    value: project.id,
  }))),
])

const calculationTypeOptions = [
  { title: 'الكل', value: '' },
  { title: 'ديناميكي', value: 'dynamic' },
  { title: 'يدوي', value: 'manual' },
]

const isActiveOptions = [
  { title: 'الكل', value: '' },
  { title: 'نشط', value: '1' },
  { title: 'غير نشط', value: '0' },
]

function filterQueryParams() {
  return {
    search: search.value || undefined,
    department_id: selectedDepartment.value || undefined,
    project_id: selectedProject.value || undefined,
    calculation_type: selectedCalculationType.value || undefined,
    is_active: selectedIsActive.value || undefined,
    context_start: contextStart.value || undefined,
    context_end: contextEnd.value || undefined,
  }
}

function updateOptions(options: any) {
  page.value = options.page - 1
  itemsPerPage.value = options.itemsPerPage

  router.get('/kpis', {
    ...filterQueryParams(),
    page: options.page,
    per_page: options.itemsPerPage,
    sort: options.sortBy[0]?.key,
    direction: options.sortBy[0]?.order,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

function applyFilters() {
  router.get('/kpis', {
    ...filterQueryParams(),
    page: 1,
    per_page: itemsPerPage.value,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

function getCalculationTypeLabel(type: string) {
  return props.kpiUi.calculationTypePresentation?.[type]?.label ?? type
}

function getCalculationTypeColor(type: string) {
  return props.kpiUi.calculationTypePresentation?.[type]?.color ?? 'secondary'
}

function getPerformanceStatusColor(status: string) {
  return props.kpiUi.performanceStatus?.[status]?.color ?? 'secondary'
}

function getPerformanceStatusLabel(status: string) {
  return props.kpiUi.performanceStatus?.[status]?.label ?? 'غير محدد'
}

async function deleteKPI(id: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا المؤشر؟')) {
    router.delete(`/kpis/${id}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload()
      },
    })
  }
}

// Watch filters to auto-apply
watch([selectedDepartment, selectedProject, selectedCalculationType, selectedIsActive], () => {
  applyFilters()
})

function goToPage(p: number) {
  router.get('/kpis', {
    ...filterQueryParams(),
    page: p,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const hasKpisFilters = computed(() =>
  !!(search.value || selectedDepartment.value || selectedProject.value
    || selectedCalculationType.value || selectedIsActive.value
    || contextStart.value || contextEnd.value),
)

function resetKpisFilters() {
  search.value = ''
  selectedDepartment.value = ''
  selectedProject.value = ''
  selectedCalculationType.value = ''
  selectedIsActive.value = ''
  contextStart.value = ''
  contextEnd.value = ''
  page.value = 0
  router.get('/kpis', {
    page: 1,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyKpisDescription = computed(() =>
  hasKpisFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل مؤشرات الأداء.'
    : 'لم يُعرَّف أي مؤشر أداء بعد. يمكنك إنشاء مؤشر جديد ومتابعة قياساته من هذه القائمة.',
)


const showFilters = ref(true)
</script>

<template>
  <Head title="مؤشرات الأداء" />

  <div class="premium-page-container" dir="rtl">
    <!-- Page Header -->
    <AppPageHeader
      variant="gradient"
      title="مؤشرات الأداء"
      icon="tabler-chart-line"
    >
      <template #actions>
        <VBtn
          v-if="canCreate"
          color="white"
          variant="tonal"
          prepend-icon="tabler-plus"
          min-height="44"
          @click="router.visit('/kpis/create')"
        >
          إضافة مؤشر جديد
        </VBtn>
      </template>
    </AppPageHeader>

    <VRow>
      <!-- Statistics Cards -->
      <VCol cols="12">
        <div class="kpi-stats-scroll-wrap">
          <VRow class="kpi-stats-grid flex-nowrap-mobile">
            <VCol
              cols="12"
              sm="6"
              md="3"
              class="kpi-stats-col"
            >
              <VCard
                class="glass-card stat-card primary-gradient cursor-pointer kpi-stat-card"
                elevation="0"
                hover
              >
                <VCardText class="kpi-stat-card__body">
                  <div class="d-flex align-center justify-space-between kpi-stat-card__row">
                    <div class="kpi-stat-card__content">
                      <p class="text-caption text-medium-emphasis mb-1">
                        إجمالي المؤشرات
                      </p>
                      <h3 class="text-h3 font-weight-bold mb-1 kpi-stat-number">
                        {{ stats.total }}
                      </h3>
                      <VChip size="x-small" color="primary" variant="tonal">
                        جميع المؤشرات
                      </VChip>
                    </div>
                    <div class="stat-icon-wrapper">
                      <VIcon icon="tabler-chart-line" size="24" />
                    </div>
                  </div>
                </VCardText>
              </VCard>
            </VCol>
            <VCol
              cols="12"
              sm="6"
              md="3"
              class="kpi-stats-col"
            >
              <VCard
                class="glass-card stat-card success-gradient cursor-pointer kpi-stat-card"
                elevation="0"
                hover
              >
                <VCardText class="kpi-stat-card__body">
                  <div class="d-flex align-center justify-space-between kpi-stat-card__row">
                    <div class="kpi-stat-card__content">
                      <p class="text-caption text-medium-emphasis mb-1">
                        نشط
                      </p>
                      <h3 class="text-h3 font-weight-bold mb-1 kpi-stat-number">
                        {{ stats.active }}
                      </h3>
                      <VChip size="x-small" color="success" variant="tonal">
                        قيد المتابعة
                      </VChip>
                    </div>
                    <div class="stat-icon-wrapper">
                      <VIcon icon="tabler-check" size="24" />
                    </div>
                  </div>
                </VCardText>
              </VCard>
            </VCol>
            <VCol
              cols="12"
              sm="6"
              md="3"
              class="kpi-stats-col"
            >
              <VCard
                class="glass-card stat-card info-gradient cursor-pointer kpi-stat-card"
                elevation="0"
                hover
              >
                <VCardText class="kpi-stat-card__body">
                  <div class="d-flex align-center justify-space-between kpi-stat-card__row">
                    <div class="kpi-stat-card__content">
                      <p class="text-caption text-medium-emphasis mb-1">
                        ديناميكي
                      </p>
                      <h3 class="text-h3 font-weight-bold mb-1 kpi-stat-number">
                        {{ stats.dynamic }}
                      </h3>
                      <VChip size="x-small" color="info" variant="tonal">
                        حساب تلقائي
                      </VChip>
                    </div>
                    <div class="stat-icon-wrapper">
                      <VIcon icon="tabler-refresh" size="24" />
                    </div>
                  </div>
                </VCardText>
              </VCard>
            </VCol>
            <VCol
              cols="12"
              sm="6"
              md="3"
              class="kpi-stats-col"
            >
              <VCard
                class="glass-card stat-card warning-gradient cursor-pointer kpi-stat-card"
                elevation="0"
                hover
              >
                <VCardText class="kpi-stat-card__body">
                  <div class="d-flex align-center justify-space-between kpi-stat-card__row">
                    <div class="kpi-stat-card__content">
                      <p class="text-caption text-medium-emphasis mb-1">
                        يدوي
                      </p>
                      <h3 class="text-h3 font-weight-bold mb-1 kpi-stat-number">
                        {{ stats.manual }}
                      </h3>
                      <VChip size="x-small" color="warning" variant="tonal">
                        إدخال يدوي
                      </VChip>
                    </div>
                    <div class="stat-icon-wrapper">
                      <VIcon icon="tabler-edit" size="24" />
                    </div>
                  </div>
                </VCardText>
              </VCard>
            </VCol>
          </VRow>
        </div>

        <VRow
          v-if="pageInsights && pageInsights.page_count > 0"
          class="mt-3"
        >
          <VCol
            cols="12"
            md="6"
          >
            <VCard
              variant="tonal"
              color="primary"
              class="kpi-insight-card"
            >
              <VCardText class="d-flex align-center justify-space-between flex-wrap gap-2 py-3">
                <span class="text-body-2">متوسط الإنجاز (الصفحة الحالية)</span>
                <span class="text-h6 font-weight-bold">{{ pageInsights.avg_achievement_percent }}٪</span>
              </VCardText>
            </VCard>
          </VCol>
          <VCol
            cols="12"
            md="6"
          >
            <VCard
              variant="tonal"
              color="success"
              class="kpi-insight-card"
            >
              <VCardText class="d-flex align-center justify-space-between flex-wrap gap-2 py-3">
                <span class="text-body-2">على المسار في هذه الصفحة</span>
                <span class="text-h6 font-weight-bold">{{ pageInsights.on_track_count }} / {{ pageInsights.page_count }}</span>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>
      </VCol>

      <VCol cols="12">
        <VRow>
          <VCol
            cols="12"
            lg="5"
          >
            <VCard
              variant="outlined"
              class="h-100"
            >
              <VCardItem>
                <VCardTitle class="text-subtitle-1">
                  توزيع حالة الأداء (الصفحة الحالية)
                </VCardTitle>
                <VCardSubtitle class="text-caption">
                  يعكس المؤشرات المعروضة في الجدول فقط
                </VCardSubtitle>
              </VCardItem>
              <VCardText>
                <VueApexCharts
                  v-if="statusPieSeries.some(n => n > 0)"
                  type="pie"
                  :height="dashboardChartHeight"
                  :options="statusPieOptions"
                  :series="statusPieSeries"
                />
                <DsEmptyState
                  v-else
                  compact
                  title="لا بيانات لرسم التوزيع"
                  :description="hasKpisFilters ? 'لا مؤشرات في الصفحة الحالية تطابق المرشحات. جرّب مسح المرشحات لإظهار المزيد.' : 'لا مؤشرات في هذه الصفحة لعرض توزيع حالة الأداء.'"
                  icon="tabler-chart-pie"
                >
                  <VBtn
                    v-if="hasKpisFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetKpisFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                </DsEmptyState>
              </VCardText>
            </VCard>
          </VCol>
          <VCol
            cols="12"
            lg="7"
          >
            <VCard
              variant="outlined"
              class="h-100"
            >
              <VCardItem>
                <VCardTitle class="text-subtitle-1">
                  نشاط تسجيل القياسات (30 يوماً)
                </VCardTitle>
                <VCardSubtitle class="text-caption">
                  عدد قياسات KPI المسجّلة يومياً في النظام
                </VCardSubtitle>
              </VCardItem>
              <VCardText>
                <VueApexCharts
                  v-if="measurementsByDay.length"
                  type="area"
                  :height="dashboardChartHeight"
                  :options="activityLineOptions"
                  :series="activityLineSeries"
                />
                <DsEmptyState
                  v-else
                  compact
                  title="لا قياسات حديثة"
                  description="لم تُسجَّل قياسات لمؤشرات الأداء في آخر 30 يوماً — سيظهر النشاط هنا عند إدخال القياسات."
                  icon="tabler-chart-line"
                />
              </VCardText>
            </VCard>
          </VCol>
        </VRow>
      </VCol>

      <!-- Main Content -->
      <VCol cols="12">
        <VCard class="glass-card">
          <VCardItem>
            <div class="d-flex align-center justify-space-between flex-wrap gap-3">
              <div>
                <VCardTitle class="d-flex align-center gap-2 text-body-1 font-weight-bold">
                  <VIcon icon="tabler-table" size="20" class="text-primary" />
                  قائمة مؤشرات الأداء
                </VCardTitle>
                <VCardSubtitle class="text-caption">
                  {{ totalKPIs }} مؤشر — {{ kpis?.per_page || 15 }} لكل صفحة
                </VCardSubtitle>
              </div>
              <div class="d-flex gap-2 align-center">
                <VBtn
                  :prepend-icon="showFilters ? 'tabler-filter-off' : 'tabler-filter'"
                  variant="tonal"
                  size="small"
                  min-height="36"
                  @click="showFilters = !showFilters"
                >
                  {{ showFilters ? 'إخفاء الفلاتر' : 'إظهار الفلاتر' }}
                </VBtn>
                <VBtn
                  v-if="canCreate"
                  prepend-icon="tabler-plus"
                  size="small"
                  min-height="36"
                  @click="router.visit('/kpis/create')"
                >
                  إضافة مؤشر
                </VBtn>
              </div>
            </div>
          </VCardItem>

          <VDivider />

          <VCardText>
            <VExpandTransition>
              <VCard
                v-show="showFilters"
                variant="outlined"
                class="mb-6 filter-glass-container"
              >
              <VCardText>
                <div class="d-flex align-center gap-4 flex-wrap kpi-filters-row">
                  <AppTextField
                    v-model="search"
                    placeholder="ابحث عن مؤشر..."
                    class="kpi-filter-search"
                    prepend-inner-icon="tabler-search"
                    density="compact"
                    @keyup.enter="applyFilters"
                  />
                  <AppSelect
                    v-model="selectedDepartment"
                    :items="departmentOptions"
                    class="kpi-filter-select kpi-filter-dept"
                    placeholder="الإدارة"
                    prepend-inner-icon="tabler-building"
                    density="compact"
                  />
                  <AppSelect
                    v-model="selectedProject"
                    :items="projectFilterOptions"
                    class="kpi-filter-select kpi-filter-project"
                    placeholder="مشروع (قاعدة KPI)"
                    prepend-inner-icon="tabler-folders"
                    density="compact"
                  />
                  <AppSelect
                    v-model="selectedCalculationType"
                    :items="calculationTypeOptions"
                    class="kpi-filter-select kpi-filter-calc"
                    placeholder="نوع الحساب"
                    prepend-inner-icon="tabler-calculator"
                    density="compact"
                  />
                  <AppSelect
                    v-model="selectedIsActive"
                    :items="isActiveOptions"
                    class="kpi-filter-select kpi-filter-status"
                    placeholder="الحالة"
                    prepend-inner-icon="tabler-toggle-left"
                    density="compact"
                  />
                  <AppDateTimePicker
                    v-model="contextStart"
                    label="من (سياق القيمة)"
                    density="compact"
                    class="kpi-filter-date"
                  />
                  <AppDateTimePicker
                    v-model="contextEnd"
                    label="إلى (سياق القيمة)"
                    density="compact"
                    class="kpi-filter-date"
                  />
                  <VBtn
                    prepend-icon="tabler-filter"
                    color="primary"
                    class="kpi-filter-action"
                    @click="applyFilters"
                  >
                    تطبيق
                  </VBtn>
                  <VBtn
                    v-if="hasKpisFilters"
                    icon="tabler-x"
                    variant="text"
                    size="small"
                    color="error"
                    class="kpi-filter-action"
                    @click="resetKpisFilters"
                  >
                    مسح
                  </VBtn>
                </div>
                <p class="text-caption text-medium-emphasis mt-3 mb-0 kpi-filters-hint">
                  نطاق التاريخ: يحدّث «القيمة الحالية» والإنجاز للمؤشرات الديناميكية ضمن الفترة؛ لليدوي يُعرض آخر قياس مسجّل فيها.
                </p>
              </VCardText>
            </VCard>
            </VExpandTransition>

            <!-- Mobile: بطاقات -->
            <div
              v-if="!mdAndUp"
              class="d-md-none mb-6"
            >
              <template v-if="kpisList.length">
                <VCard
                  v-for="item in kpisList"
                  :key="item.id"
                  variant="outlined"
                  class="mb-3 kpi-mobile-card"
                  @click="router.visit(`/kpis/${item.id}`)"
                >
                  <VCardText>
                    <div class="d-flex align-center justify-space-between gap-2 mb-2">
                      <span class="text-body-1 font-weight-medium kpi-mobile-title">{{ item.name }}</span>
                      <VChip
                        :color="getPerformanceStatusColor(item.performance_status)"
                        size="small"
                        variant="tonal"
                      >
                        {{ getPerformanceStatusLabel(item.performance_status) }}
                      </VChip>
                    </div>
                    <div class="text-body-2 text-medium-emphasis mb-1 kpi-mobile-subtitle">
                      {{ item.department?.name || 'بدون إدارة' }}
                    </div>
                    <div class="d-flex flex-wrap gap-x-4 gap-y-1 text-body-2 kpi-mobile-metrics">
                      <span>الهدف: <strong>{{ item.target_value }} {{ item.unit }}</strong></span>
                      <span>الحالي: <strong>{{ item.current_value }} {{ item.unit }}</strong></span>
                    </div>
                    <VProgressLinear
                      class="mt-3"
                      :model-value="progressBarValue(item.achievement_percent ?? 0)"
                      height="8"
                      rounded
                      :color="getPerformanceStatusColor(item.performance_status)"
                    />
                    <div
                      class="d-flex justify-end gap-1 mt-3"
                      @click.stop
                    >
                      <VBtn
                        v-if="canEdit"
                        icon
                        size="small"
                        variant="text"
                        color="primary"
                        min-width="36"
                        min-height="36"
                        @click="router.visit(`/kpis/${item.id}/edit`)"
                      >
                        <VIcon icon="tabler-edit" />
                      </VBtn>
                      <VBtn
                        v-if="canDelete"
                        icon
                        size="small"
                        variant="text"
                        color="error"
                        min-width="36"
                        min-height="36"
                        @click="deleteKPI(item.id)"
                      >
                        <VIcon icon="tabler-trash" />
                      </VBtn>
                    </div>
                  </VCardText>
                </VCard>
                <div
                  v-if="(kpis?.last_page || 1) > 1"
                  class="d-flex justify-center pt-2"
                >
                  <CrmPagination
                    :model-value="kpis?.current_page || 1"
                    :length="kpis?.last_page || 1"
                    @update:model-value="goToPage"
                  />
                </div>
              </template>
              <DsEmptyState
                v-else
                compact
                title="لا توجد مؤشرات أداء"
                :description="emptyKpisDescription"
                icon="tabler-chart-dots-3"
              >
                <VBtn
                  v-if="hasKpisFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetKpisFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="canCreate"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/kpis/create')"
                >
                  إضافة مؤشر
                </VBtn>
              </DsEmptyState>
            </div>

            <VDataTableServer
              v-show="mdAndUp"
              v-model:items-per-page="itemsPerPage"
              :page="page + 1" @update:page="(v: number) => page = v - 1"
              :headers="headers"
              :items="kpisList"
              :items-length="totalKPIs"
              item-value="id"
              class="kpi-data-table"
              dir="rtl"
              hover
              density="comfortable"
              @update:options="updateOptions"
            >
              <template #item.name="{ item }: { item: any }">
                <div class="d-flex align-center gap-2">
                  <VIcon
                    icon="tabler-chart-line"
                    size="20"
                    class="text-primary"
                  />
                  <span class="text-body-1 font-weight-medium">
                    {{ item.name }}
                  </span>
                </div>
              </template>

              <template #item.department="{ item }: { item: any }">
                <VChip
                  v-if="item.department"
                  size="small"
                  color="primary"
                  variant="tonal"
                >
                  {{ item.department.name }}
                </VChip>
                <span
                  v-else
                  class="text-body-2 text-medium-emphasis"
                >
                  -
                </span>
              </template>

              <template #item.calculation_type="{ item }: { item: any }">
                <VChip
                  :color="getCalculationTypeColor(item.calculation_type)"
                  size="small"
                  variant="tonal"
                >
                  {{ getCalculationTypeLabel(item.calculation_type) }}
                </VChip>
              </template>

              <template #item.target_value="{ item }: { item: any }">
                <span class="text-body-2 font-weight-medium">
                  {{ item.target_value }} {{ item.unit }}
                </span>
              </template>

              <template #item.current_value="{ item }: { item: any }">
                <span class="text-body-2">
                  {{ item.current_value ?? '-' }} {{ item.unit }}
                </span>
              </template>

              <template #item.achievement="{ item }: { item: any }">
                <div
                  class="d-flex align-center gap-2 kpi-achievement-cell"
                  style="min-width: 120px;"
                >
                  <VProgressLinear
                    :model-value="progressBarValue(item.achievement_percent ?? 0)"
                    height="6"
                    rounded
                    :color="getPerformanceStatusColor(item.performance_status)"
                  />
                  <span class="text-caption text-medium-emphasis text-no-wrap">
                    {{ (item.achievement_percent ?? 0).toFixed(0) }}%
                  </span>
                </div>
              </template>

              <template #item.performance="{ item }: { item: any }">
                <VChip
                  v-if="item.performance_status"
                  :color="getPerformanceStatusColor(item.performance_status)"
                  size="small"
                  variant="tonal"
                >
                  {{ getPerformanceStatusLabel(item.performance_status) }}
                </VChip>
                <span
                  v-else
                  class="text-body-2 text-medium-emphasis"
                >
                  -
                </span>
              </template>

              <template #item.is_active="{ item }: { item: any }">
                <VChip
                  :color="item.is_active ? 'success' : 'secondary'"
                  size="small"
                  variant="tonal"
                >
                  {{ item.is_active ? 'نشط' : 'غير نشط' }}
                </VChip>
              </template>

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
                        @click="router.visit(`/kpis/${item.id}`)"
                      >
                        <VIcon
                          size="20"
                          icon="tabler-eye"
                        />
                      </VBtn>
                    </template>
                  </VTooltip>
                  <VTooltip v-if="canEdit" text="تعديل">
                    <template #activator="{ props }">
                      <VBtn
                        v-bind="props"
                        icon
                        size="small"
                        variant="text"
                        color="primary"
                        @click="router.visit(`/kpis/${item.id}/edit`)"
                      >
                        <VIcon
                          size="20"
                          icon="tabler-edit"
                        />
                      </VBtn>
                    </template>
                  </VTooltip>
                  <VTooltip v-if="canDelete" text="حذف">
                    <template #activator="{ props }">
                      <VBtn
                        v-bind="props"
                        icon
                        size="small"
                        color="error"
                        variant="text"
                        @click="deleteKPI(item.id)"
                      >
                        <VIcon
                          size="20"
                          icon="tabler-trash"
                        />
                      </VBtn>
                    </template>
                  </VTooltip>
                </div>
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد مؤشرات أداء"
                  :description="emptyKpisDescription"
                  icon="tabler-chart-dots-3"
                >
                  <VBtn
                    v-if="hasKpisFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetKpisFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="canCreate"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/kpis/create')"
                  >
                    إضافة مؤشر
                  </VBtn>
                </DsEmptyState>
              </template>
            </VDataTableServer>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
.kpi-stats-scroll-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  padding-bottom: 4px;
}

.filter-glass-container {
  border-radius: 12px;
  background: rgba(var(--v-theme-surface), 1);
}

.kpi-stats-grid {
  --v-row-gutter: 14px;
}

/* Make stats row scrollable on mobile */
@media (max-width: 639px) {
  .kpi-stats-grid.flex-nowrap-mobile {
    flex-wrap: nowrap;
    min-width: max-content;
    gap: 0;
  }
  .kpi-stats-col {
    min-width: 200px;
    flex: 0 0 auto;
  }
}

.kpi-stat-card {
  height: 100%;
  transition: transform 0.18s ease, box-shadow 0.2s ease;
}

.kpi-stat-card:hover {
  transform: translateY(-2px);
}

.kpi-stat-card__body {
  min-width: 0;
}

.kpi-stat-card__row,
.kpi-stat-card__content {
  min-width: 0;
}

.kpi-stat-number {
  font-size: clamp(1.35rem, 2.2vw, 2rem) !important;
  line-height: 1.15;
  color: var(--stat-text, rgb(var(--v-theme-on-surface)));
}

/* stat-icon-wrapper uses design token vars from gradient classes */
.stat-icon-wrapper {
  flex-shrink: 0;
  width: 52px;
  height: 52px;
  border-radius: 14px;
  background: var(--stat-icon-bg, rgba(var(--v-theme-primary), 0.12));
  display: flex;
  align-items: center;
  justify-content: center;
}

.stat-icon-wrapper .v-icon {
  color: var(--stat-text, rgb(var(--v-theme-primary))) !important;
}

/* gradient color tokens */
.primary-gradient {
  --stat-icon-bg: rgba(var(--v-theme-primary), 0.12);
  --stat-text: rgb(var(--v-theme-primary));
}
.success-gradient {
  --stat-icon-bg: rgba(var(--v-theme-success), 0.12);
  --stat-text: rgb(var(--v-theme-success));
}
.info-gradient {
  --stat-icon-bg: rgba(var(--v-theme-info), 0.12);
  --stat-text: rgb(var(--v-theme-info));
}
.warning-gradient {
  --stat-icon-bg: rgba(var(--v-theme-warning), 0.12);
  --stat-text: rgb(var(--v-theme-warning));
}

.kpi-insight-card {
  border-radius: 12px;
}

.kpi-filters-row {
  gap: 0.75rem;
  align-items: flex-end;
}
.kpi-filter-search {
  flex: 1 1 auto;
  min-width: 0;
}
.kpi-filter-action {
  min-height: 44px;
}
.kpi-filters-hint {
  line-height: 1.5;
  overflow-wrap: break-word;
}

.kpi-data-table :deep(table) {
  min-width: 980px;
}
.kpi-data-table :deep(.v-data-table__td),
.kpi-data-table :deep(.v-data-table__th) {
  white-space: normal;
  word-break: normal;
  overflow-wrap: break-word;
}
.kpi-data-table :deep(.kpi-achievement-cell) {
  min-width: 140px !important;
}

.kpi-mobile-card {
  border-radius: 14px !important;
  border: 1px solid rgba(var(--v-border-color), 0.22);
}
.kpi-mobile-title,
.kpi-mobile-subtitle {
  overflow-wrap: break-word;
  word-break: normal;
}
.kpi-mobile-title {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
}
.kpi-mobile-subtitle {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
}
.kpi-mobile-metrics {
  row-gap: 0.45rem;
}

@media (max-width: 1399px) {
  .kpi-filters-row {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem;
  }
  .kpi-filter-search,
  .kpi-filter-select,
  .kpi-filter-date,
  .kpi-filter-action {
    width: 100%;
    min-width: 0 !important;
    max-width: 100%;
  }
}

@media (min-width: 640px) {
  .kpi-filter-search {
    min-width: min(250px, 100%);
  }
  .kpi-filter-dept {
    min-width: min(180px, 100%);
  }
  .kpi-filter-project {
    min-width: min(200px, 100%);
  }
  .kpi-filter-calc {
    min-width: min(150px, 100%);
  }
  .kpi-filter-status {
    min-width: min(120px, 100%);
  }
  .kpi-filter-date {
    min-width: min(160px, 100%);
  }
}

@media (max-width: 639px) {
  .kpi-stat-number {
    font-size: clamp(1.15rem, 6vw, 1.5rem) !important;
  }
  .stat-icon-wrapper {
    width: 40px;
    height: 40px;
    min-width: 40px;
  }
  .kpi-filters-row {
    grid-template-columns: 1fr;
    gap: 0.65rem;
  }
  .kpi-filter-action {
    width: 100%;
  }
  .kpi-filter-select {
    flex: 1 1 100%;
    min-width: 0;
    max-width: 100%;
  }
  .kpi-filter-search {
    width: 100%;
  }
}
</style>
