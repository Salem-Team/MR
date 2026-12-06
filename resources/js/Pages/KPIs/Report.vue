<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useTheme } from 'vuetify'
import VueApexCharts from 'vue3-apexcharts'

const props = defineProps<{
  kpi: {
    id: number
    name: string
    description: string | null
    department: { id: number; name: string } | null
    calculation_type: string
    target_value: number
    unit: string
  }
  chartData: Array<{
    period: string
    target: number
    actual: number
    percentage: number
  }>
  measurementsSeries: Array<{
    date: string
    value: number
    method: string
  }>
  periodStatusDistribution: {
    on_track: number
    at_risk: number
    off_track: number
  }
  filters: {
    start_date: string
    end_date: string
  }
  kpiUi: {
    seriesTarget: string
    seriesActual: string
    seriesMeasured: string
    yAxisValuePrefix: string
    chartPieLabels: string[]
  }
}>()

const vuetifyTheme = useTheme()

const startDate = ref(props.filters.start_date)
const endDate = ref(props.filters.end_date)

const chartMode = ref<'bar' | 'line'>('bar')

const barSeries = computed(() => [
  { name: props.kpiUi.seriesTarget, data: props.chartData.map(d => d.target) },
  { name: props.kpiUi.seriesActual, data: props.chartData.map(d => d.actual) },
])

const barOptions = computed(() => ({
  chart: {
    type: 'bar',
    toolbar: { show: false },
    parentHeightOffset: 0,
  },
  plotOptions: {
    bar: { horizontal: false, columnWidth: '55%', borderRadius: 8 },
  },
  dataLabels: { enabled: false },
  stroke: { show: true, width: 2, colors: ['transparent'] },
  xaxis: { categories: props.chartData.map(d => d.period) },
  yaxis: { title: { text: `${props.kpiUi.yAxisValuePrefix} (${props.kpi.unit})` } },
  fill: { opacity: 1 },
  colors: ['rgba(var(--v-theme-primary),1)', 'rgba(var(--v-theme-success),1)'],
  legend: { position: 'top', horizontalAlign: 'right' },
  tooltip: {
    y: { formatter: (val: number) => `${val} ${props.kpi.unit}` },
  },
  theme: { mode: vuetifyTheme.global.current.value.dark ? 'dark' : 'light' },
}))

const lineSeries = computed(() => [
  { name: props.kpiUi.seriesTarget, data: props.chartData.map(d => d.target) },
  { name: props.kpiUi.seriesActual, data: props.chartData.map(d => d.actual) },
])

const lineOptions = computed(() => ({
  chart: { type: 'line', toolbar: { show: false }, zoom: { enabled: false } },
  stroke: { width: [2, 2], curve: 'smooth' },
  xaxis: { categories: props.chartData.map(d => d.period) },
  yaxis: { title: { text: `${props.kpiUi.yAxisValuePrefix} (${props.kpi.unit})` } },
  dataLabels: { enabled: false },
  legend: { position: 'top', horizontalAlign: 'right' },
  colors: ['rgba(var(--v-theme-primary),1)', 'rgba(var(--v-theme-success),1)'],
  theme: { mode: vuetifyTheme.global.current.value.dark ? 'dark' : 'light' },
}))

const measurementLineSeries = computed(() => [{
  name: props.kpiUi.seriesMeasured,
  data: props.measurementsSeries.map(d => d.value),
}])

const measurementLineOptions = computed(() => ({
  chart: { type: 'line', toolbar: { show: false } },
  stroke: { curve: 'straight', width: 2 },
  xaxis: { categories: props.measurementsSeries.map(d => d.date) },
  yaxis: { title: { text: props.kpi.unit } },
  dataLabels: { enabled: false },
  theme: { mode: vuetifyTheme.global.current.value.dark ? 'dark' : 'light' },
}))

const statusPieSeries = computed(() => [
  props.periodStatusDistribution.on_track,
  props.periodStatusDistribution.at_risk,
  props.periodStatusDistribution.off_track,
])

const statusPieOptions = computed(() => ({
  chart: { type: 'donut', toolbar: { show: false } },
  labels: props.kpiUi.chartPieLabels ?? [],
  legend: { position: 'bottom' },
  theme: { mode: vuetifyTheme.global.current.value.dark ? 'dark' : 'light' },
  plotOptions: {
    pie: { donut: { size: '65%' } },
  },
}))

function applyFilters() {
  router.get(`/kpis/${props.kpi.id}/report`, {
    start_date: startDate.value,
    end_date: endDate.value,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="`تقرير ${kpi.name}`" />

  <div
    class="index-page-layout"
    dir="rtl"
  >
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2">
            <span>تقرير: {{ kpi.name }}</span>
            <div class="d-flex flex-wrap gap-2">
              <VBtn
                size="small"
                :variant="chartMode === 'bar' ? 'flat' : 'outlined'"
                color="primary"
                @click="chartMode = 'bar'"
              >
                أعمدة
              </VBtn>
              <VBtn
                size="small"
                :variant="chartMode === 'line' ? 'flat' : 'outlined'"
                color="primary"
                @click="chartMode = 'line'"
              >
                خطّي
              </VBtn>
              <VBtn
                variant="tonal"
                @click="router.visit(`/kpis/${kpi.id}`)"
              >
                رجوع
              </VBtn>
            </div>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VRow class="mb-6">
              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="startDate"
                  label="من تاريخ"
                  @update:model-value="applyFilters"
                />
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="endDate"
                  label="إلى تاريخ"
                  @update:model-value="applyFilters"
                />
              </VCol>
            </VRow>

            <VRow>
              <VCol
                cols="12"
                xl="8"
              >
                <VCard
                  v-if="chartData && chartData.length > 0"
                  variant="outlined"
                  class="mb-4"
                >
                  <VCardTitle class="text-subtitle-1">
                    المستهدف مقابل الفعلي (حسب الفترات)
                  </VCardTitle>
                  <VCardText>
                    <VueApexCharts
                      v-if="chartMode === 'bar'"
                      type="bar"
                      height="380"
                      class="kpi-report-chart"
                      :options="barOptions"
                      :series="barSeries"
                    />
                    <VueApexCharts
                      v-else
                      type="line"
                      height="380"
                      class="kpi-report-chart"
                      :options="lineOptions"
                      :series="lineSeries"
                    />
                  </VCardText>
                </VCard>

                <VCard
                  v-if="measurementsSeries.length > 0"
                  variant="outlined"
                  class="mb-4"
                >
                  <VCardTitle class="text-subtitle-1">
                    تسلسل القياسات المسجّلة
                  </VCardTitle>
                  <VCardText>
                    <VueApexCharts
                      type="line"
                      height="300"
                      class="kpi-report-chart"
                      :options="measurementLineOptions"
                      :series="measurementLineSeries"
                    />
                  </VCardText>
                </VCard>

                <VAlert
                  v-if="(!chartData || chartData.length === 0) && measurementsSeries.length === 0"
                  type="info"
                  variant="tonal"
                  class="mt-2"
                >
                  لا توجد بيانات للعرض في الفترة المحددة
                </VAlert>
              </VCol>
              <VCol
                cols="12"
                xl="4"
              >
                <VCard
                  variant="outlined"
                  class="h-100"
                >
                  <VCardTitle class="text-subtitle-1">
                    حالة الفترات
                  </VCardTitle>
                  <VCardText>
                    <VueApexCharts
                      v-if="statusPieSeries.some(n => n > 0)"
                      type="donut"
                      height="320"
                      :options="statusPieOptions"
                      :series="statusPieSeries"
                    />
                    <VAlert
                      v-else
                      type="info"
                      variant="tonal"
                      density="compact"
                    >
                      لا توجد فترات في النطاق أو لا يمكن تقييم حالتها.
                    </VAlert>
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

<style scoped>
@media (max-width: 600px) {
  :deep(.kpi-report-chart) {
    min-height: 260px;
  }
}
</style>
