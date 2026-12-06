<script setup lang="ts">
import { computed } from 'vue'
import { useTheme } from 'vuetify'
import VueApexCharts from 'vue3-apexcharts'
import { getLineChartSimpleConfig } from '@core/libs/apex-chart/apexCharConfig'

const props = withDefaults(
  defineProps<{
    rows?: Array<{
      month: string
      label: string
      revenue: number
      expenses: number
      net: number
    }>
    chartId?: string
  }>(),
  {
    rows: () => [],
    chartId: 'income-monthly-trend',
  },
)

const vuetifyTheme = useTheme()

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 2,
  }).format(amount)
}

const monthlyTrendRows = computed(() => props.rows ?? [])

const trendHasActivity = computed(() => {
  const rows = monthlyTrendRows.value
  if (!rows.length)
    return false
  const sum = rows.reduce(
    (acc, r) => acc + Math.abs(Number(r.revenue)) + Math.abs(Number(r.expenses)),
    0,
  )
  return sum > 0.01
})

const trendLineOptions = computed(() => {
  const base = getLineChartSimpleConfig(vuetifyTheme.current.value)
  const labels = monthlyTrendRows.value.map(r => r.label)
  return {
    ...base,
    chart: { ...base.chart, id: props.chartId, toolbar: { show: false } },
    colors: ['rgb(var(--v-theme-success))', 'rgb(var(--v-theme-error))'],
    stroke: { curve: 'smooth', width: 2 },
    markers: {
      size: 4,
      strokeWidth: 2,
      strokeColors: ['#fff', '#fff'],
      colors: ['rgb(var(--v-theme-success))', 'rgb(var(--v-theme-error))'],
    },
    xaxis: {
      ...base.xaxis,
      categories: labels.length ? labels : ['—'],
    },
    yaxis: {
      ...base.yaxis,
      labels: {
        ...base.yaxis?.labels,
        formatter: (val: number) =>
          new Intl.NumberFormat('ar-SA', { maximumFractionDigits: 0 }).format(val),
      },
    },
    tooltip: {
      shared: true,
      intersect: false,
      y: {
        formatter: (val: number) => formatCurrency(val),
      },
    },
    legend: {
      show: true,
      position: 'top',
      horizontalAlign: 'start',
    },
  }
})

const trendLineSeries = computed(() => {
  const rows = monthlyTrendRows.value
  if (!rows.length)
    return []
  return [
    { name: 'الإيرادات', data: rows.map(r => Number(r.revenue)) },
    { name: 'المصروفات', data: rows.map(r => Number(r.expenses)) },
  ]
})
</script>

<template>
  <VRow
    v-if="trendHasActivity"
    class="mb-4 income-statement-monthly-trend"
  >
    <VCol cols="12">
      <VCard
        variant="outlined"
        class="income-trend-card"
      >
        <VCardItem>
          <VCardTitle class="text-subtitle-1 font-weight-bold">
            اتجاه الإيرادات والمصروفات شهرياً
          </VCardTitle>
          <p class="text-caption text-medium-emphasis mb-0">
            من القيود المرحّلة على حسابات الإيرادات والمصروفات ضمن نطاق التقرير (قد يختلف طفيفاً عن إجمالي الفترة عند استخدام أرصدة إقفال الفترة).
          </p>
        </VCardItem>
        <VCardText class="pt-0">
          <div class="trend-chart-wrap">
            <VueApexCharts
              type="line"
              height="320"
              :options="trendLineOptions"
              :series="trendLineSeries"
            />
          </div>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>

<style scoped>
.income-statement-monthly-trend .trend-chart-wrap {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  min-width: 0;
}
</style>
