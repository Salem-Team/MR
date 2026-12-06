<script setup lang="ts">
import { computed } from 'vue'
import { useTheme } from 'vuetify'
import { useI18n } from 'vue-i18n'

const props = defineProps<{
  weeklyTasks?: Array<{ day: string; count: number }>
  tasksChange?: number
}>()
const { t } = useI18n()
const vuetifyTheme = useTheme()

function formatNumber(num: number) {
  if (num >= 1000000)
    return `${(num / 1000000).toFixed(1)}M`
  if (num >= 1000)
    return `${(num / 1000).toFixed(1)}k`
  return num?.toString() || '0'
}

const counts = computed(() => props.weeklyTasks?.map(r => r.count) ?? [])
const safeCounts = computed(() => {
  const c = counts.value
  return c.length > 0 ? c : [0, 0, 0, 0, 0, 0, 0]
})

const maxValue = computed(() => Math.max(...safeCounts.value, 0))
/** مقياس المحور الرأسي: عند الصفر نعرض نطاقاً صغيراً واضحاً بدل خط مسطح مربك */
const yAxisMax = computed(() => {
  const m = maxValue.value
  if (m === 0)
    return 4
  return Math.ceil(m * 1.15)
})

const avgTasks = computed(() => {
  const arr = safeCounts.value
  const sum = arr.reduce((a, b) => a + b, 0)
  return Math.round(sum / arr.length)
})

const periodTotal = computed(() => safeCounts.value.reduce((a, b) => a + b, 0))

const isEmptyPeriod = computed(() => periodTotal.value === 0)

const categories = computed(() => {
  const w = props.weeklyTasks
  if (w && w.length > 0)
    return w.map(r => r.day)
  return safeCounts.value.map((_, i) => String(i + 1))
})

/** سلسلة واحدة — أعمدة فقط (بدون خط اتجاه يكرر الأصفار ويُشبك التلميحات) */
const series = computed(() => [
  {
    name: t('dashboard.tasksCompletedByPeriod'),
    data: safeCounts.value,
  },
])

const chartOptions = computed(() => {
  const currentTheme = vuetifyTheme.current.value.colors
  const primaryColor = currentTheme.primary
  const labelColor = 'rgba(var(--v-theme-on-surface), 0.55)'

  return {
    chart: {
      type: 'bar',
      toolbar: { show: false },
      zoom: { enabled: false },
      animations: {
        enabled: true,
        easing: 'easeinout',
        speed: 600,
      },
      fontFamily: 'inherit',
    },
    plotOptions: {
      bar: {
        horizontal: false,
        borderRadius: 6,
        borderRadiusApplication: 'end',
        columnWidth: '58%',
        distributed: false,
        dataLabels: { position: 'top' },
      },
    },
    /* التلميح عند التمرير فقط — لا تسميات فوق كل عمود (كانت تُكرر 0 وتزحم الشكل) */
    dataLabels: {
      enabled: false,
    },
    colors: [primaryColor],
    fill: {
      type: 'gradient',
      gradient: {
        shade: 'dark',
        type: 'vertical',
        shadeIntensity: 0.35,
        opacityFrom: 0.95,
        opacityTo: 0.72,
        stops: [0, 100],
      },
    },
    legend: { show: false },
    grid: {
      show: true,
      borderColor: 'rgba(var(--v-theme-on-surface), 0.08)',
      strokeDashArray: 4,
      padding: { top: 8, bottom: 0, left: 4, right: 4 },
      xaxis: { lines: { show: false } },
      yaxis: { lines: { show: true } },
    },
    xaxis: {
      categories: categories.value,
      axisBorder: { show: false },
      axisTicks: { show: false },
      labels: {
        style: {
          colors: labelColor,
          fontSize: '11px',
          fontWeight: 600,
        },
        rotate: 0,
        trim: true,
        maxHeight: 48,
      },
    },
    yaxis: {
      show: true,
      min: 0,
      max: yAxisMax.value,
      tickAmount: 4,
      labels: {
        style: { colors: labelColor, fontSize: '11px', fontWeight: 600 },
        formatter: (value: number) => Math.round(value).toString(),
      },
    },
    tooltip: {
      enabled: true,
      shared: false,
      intersect: true,
      theme: 'dark',
      style: { fontSize: '12px' },
      x: {
        show: true,
        formatter: (_val: unknown, opts: { dataPointIndex: number }) => {
          const day = categories.value[opts.dataPointIndex] ?? ''
          return day
        },
      },
      y: {
        formatter: (value: number) =>
          `${Math.round(value)} ${t('dashboard.tasksInTooltip')}`,
        title: { formatter: () => '' },
      },
    },
    states: {
      hover: { filter: { type: 'darken', value: 0.92 } },
      active: { filter: { type: 'none' } },
    },
    responsive: [
      { breakpoint: 1400, options: { chart: { height: 200 }, plotOptions: { bar: { columnWidth: '58%' } } } },
      { breakpoint: 1200, options: { chart: { height: 190 }, plotOptions: { bar: { columnWidth: '60%' } } } },
    ],
  }
})
</script>

<template>
  <VCard class="glass-morph h-100 overflow-hidden card-hover" elevation="4">
    <VCardText class="pa-6">
      <div class="d-flex justify-space-between align-start mb-6">
        <div class="d-flex align-center gap-3">
          <VAvatar color="success" variant="tonal" rounded="lg" size="50" class="elevation-2 icon-pulse">
            <VIcon icon="tabler-checklist" size="28" />
          </VAvatar>
          <div>
            <h6 class="text-overline font-weight-black text-success mb-0 letter-spacing-widest opacity-80">
              {{ t('dashboard.operationsSnapshot') }}
            </h6>
            <h4 class="text-h6 font-weight-black text-high-emphasis letter-spacing-tight mt-1">
              {{ t('dashboard.tasksCompletedByPeriod') }}
            </h4>
          </div>
        </div>
        <VChip
          size="small"
          :color="(props.tasksChange || 0) >= 0 ? 'success' : 'error'"
          variant="tonal"
          class="font-weight-black px-3 trend-chip"
        >
          <template #prepend>
            <VIcon :icon="(props.tasksChange || 0) >= 0 ? 'tabler-trending-up' : 'tabler-trending-down'" size="16" class="me-1" />
          </template>
          {{ (props.tasksChange || 0) >= 0 ? '+' : '' }}{{ props.tasksChange?.toFixed(1) || 0 }}%
        </VChip>
      </div>

      <div class="d-flex justify-space-between align-center mb-4">
        <div>
          <h2 class="text-h3 font-weight-black text-high-emphasis mb-1 letter-spacing-tight line-height-1 data-value">
            {{ formatNumber(periodTotal) }}
          </h2>
          <p class="text-caption font-weight-bold text-uppercase opacity-60 letter-spacing-widest mb-0">
            {{ t('dashboard.tasksSumInChartWindow') }}
          </p>
        </div>
        <VDivider vertical class="mx-4" />
        <div>
          <h3 class="text-h5 font-weight-black text-success mb-1 line-height-1">
            {{ avgTasks }}
          </h3>
          <p class="text-caption font-weight-bold text-uppercase opacity-60 letter-spacing-widest mb-0">
            {{ t('Average') }}
          </p>
        </div>
      </div>

      <p
        v-if="isEmptyPeriod"
        class="text-caption text-medium-emphasis mb-2 d-flex align-center gap-1"
        role="status"
      >
        <VIcon icon="tabler-info-circle" size="16" class="opacity-80" />
        {{ t('dashboard.tasksChartEmptyHint') }}
      </p>

      <div class="chart-wrapper">
        <VueApexCharts
          :options="chartOptions"
          :series="series"
          height="200"
        />
      </div>
    </VCardText>
  </VCard>
</template>

<style lang="scss" scoped>
.glass-morph {
  background: rgba(var(--v-theme-surface), 0.85) !important;
  backdrop-filter: blur(20px) saturate(180%) !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12) !important;
  border-radius: 24px !important;
  transition: all 0.5s cubic-bezier(0.4, 0, 0.2, 1);
}

.card-hover:hover {
  transform: translateY(-8px) scale(1.01);
  box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3) !important;
  border-color: rgba(var(--v-theme-primary), 0.4) !important;
}

.icon-pulse {
  transition: all 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
  .card-hover:hover & {
    background: rgba(var(--v-theme-success), 0.25) !important;
    transform: scale(1.15) rotate(-4deg);
    box-shadow: 0 8px 20px rgba(var(--v-theme-success), 0.3);
  }
}

.trend-chip {
  letter-spacing: 0.03em;
  transition: all 0.3s ease;
  .card-hover:hover & {
    transform: scale(1.1);
    box-shadow: 0 4px 12px rgba(var(--v-theme-success), 0.25);
  }
}

.letter-spacing-tight { letter-spacing: -0.06em; }
.letter-spacing-widest { letter-spacing: 0.15em; }
.line-height-1 { line-height: 1 !important; }

.data-value {
  background: linear-gradient(135deg, rgb(var(--v-theme-success)) 0%, rgb(var(--v-theme-primary)) 100%);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.chart-wrapper {
  min-height: 200px;
  transition: transform 0.4s ease;
  .card-hover:hover & { transform: scaleY(1.01); }
}

:deep(.apexcharts-tooltip) {
  background: rgb(var(--v-theme-surface)) !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.15) !important;
  box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15) !important;
  border-radius: 12px !important;
  color: rgb(var(--v-theme-on-surface)) !important;
}
</style>
