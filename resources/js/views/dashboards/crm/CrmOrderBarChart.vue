<script setup lang="ts">
import { computed } from 'vue'
import { useTheme } from 'vuetify'
import { hexToRgb } from '@layouts/utils'
import { useI18n } from 'vue-i18n'

const props = defineProps<{
  weeklyOrders?: Array<{ day: string; count: number }>
  totalOrders?: number
  ordersChange?: number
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

// Calculate trend data for line overlay
function calculateTrend(data: number[]) {
  if (!data || data.length === 0)
    return []

  // Simple moving average for trend line
  const window = 3
  const trend: number[] = []

  for (let i = 0; i < data.length; i++) {
    if (i < window - 1) {
      trend.push(data[i])
    }
    else {
      const sum = data.slice(i - window + 1, i + 1).reduce((a, b) => a + b, 0)
      trend.push(sum / window)
    }
  }

  return trend
}

const ordersData = computed(() => props.weeklyOrders?.map(order => order.count) || [0, 0, 0, 0, 0, 0, 0])
const trendData = computed(() => calculateTrend(ordersData.value))
const maxValue = computed(() => Math.max(...ordersData.value, 1))
const avgOrders = computed(() => {
  const sum = ordersData.value.reduce((a, b) => a + b, 0)
  return Math.round(sum / ordersData.value.length)
})

const series = computed(() => [
  {
    name: t('dashboard.weeklyOrders'),
    type: 'column',
    data: ordersData.value,
  },
  {
    name: t('Trend'),
    type: 'line',
    data: trendData.value,
  },
])

const chartOptions = computed(() => {
  const currentTheme = vuetifyTheme.current.value.colors
  const primaryColor = currentTheme.primary
  const successColor = currentTheme.success
  const labelColor = 'rgba(var(--v-theme-on-surface), 0.5)'

  // RGB values for gradients
  const primaryRgb = hexToRgb(primaryColor)

  return {
    chart: {
      type: 'line',
      toolbar: { show: false },
      animations: {
        enabled: true,
        easing: 'easeinout',
        speed: 1000,
        animateGradually: {
          enabled: true,
          delay: 150,
        },
        dynamicAnimation: {
          enabled: true,
          speed: 350,
        },
      },
      dropShadow: {
        enabled: true,
        top: 8,
        left: 0,
        blur: 12,
        color: primaryColor,
        opacity: 0.15,
      },
    },
    plotOptions: {
      bar: {
        borderRadius: 8,
        columnWidth: '65%',
        distributed: false,
        dataLabels: {
          position: 'top',
        },
      },
    },
    dataLabels: {
      enabled: true,
      offsetY: -25,
      style: {
        fontSize: '11px',
        fontWeight: 700,
        colors: [labelColor],
      },
      background: {
        enabled: true,
        foreColor: primaryColor,
        padding: 6,
        borderRadius: 4,
        borderWidth: 0,
        opacity: 0.1,
      },
    },
    stroke: {
      width: [0, 4],
      curve: 'smooth',
      lineCap: 'round',
    },
    colors: [primaryColor, successColor],
    fill: {
      type: ['gradient', 'solid'],
      gradient: {
        shade: 'light',
        type: 'vertical',
        shadeIntensity: 0.4,
        gradientToColors: [currentTheme.secondary],
        opacityFrom: 0.95,
        opacityTo: 0.65,
        stops: [0, 100],
      },
    },
    legend: {
      show: true,
      position: 'top',
      horizontalAlign: 'right',
      fontSize: '13px',
      fontWeight: 600,
      labels: {
        colors: labelColor,
      },
      markers: {
        width: 10,
        height: 10,
        radius: 12,
        offsetX: -5,
      },
      itemMargin: {
        horizontal: 12,
        vertical: 4,
      },
    },
    grid: {
      show: true,
      borderColor: 'rgba(var(--v-theme-on-surface), 0.06)',
      strokeDashArray: 6,
      padding: {
        top: 0,
        bottom: 0,
        left: 10,
        right: 10,
      },
      xaxis: { lines: { show: false } },
      yaxis: { lines: { show: true } },
    },
    xaxis: {
      categories: props.weeklyOrders?.map(order => order.day) || ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
      axisBorder: { show: false },
      axisTicks: { show: false },
      labels: {
        style: {
          colors: labelColor,
          fontSize: '11px',
          fontWeight: 700,
          fontFamily: 'Public Sans',
        },
        offsetY: 2,
      },
    },
    yaxis: {
      show: true,
      labels: {
        style: {
          colors: labelColor,
          fontSize: '11px',
          fontWeight: 600,
        },
        formatter: (value: number) => Math.round(value).toString(),
      },
      min: 0,
      max: Math.ceil(maxValue.value * 1.15),
    },
    tooltip: {
      shared: true,
      intersect: false,
      theme: 'dark',
      style: {
        fontSize: '12px',
        fontFamily: 'Public Sans',
      },
      x: {
        show: true,
        formatter: (value: any, { dataPointIndex }: any) => {
          const day = props.weeklyOrders?.[dataPointIndex]?.day || value
          return `<strong>${day}</strong>`
        },
      },
      y: {
        formatter: (value: number, { seriesIndex }: any) => {
          if (seriesIndex === 0)
            return `<strong>${Math.round(value)}</strong> ${t('Orders')}`

          return `<strong>${value.toFixed(1)}</strong> ${t('Trend')}`
        },
        title: {
          formatter: (seriesName: string) => `${seriesName}: `,
        },
      },
      marker: {
        show: true,
      },
    },
    markers: {
      size: [0, 5],
      colors: ['transparent', successColor],
      strokeColors: '#fff',
      strokeWidth: 2,
      hover: {
        size: 7,
        sizeOffset: 1,
      },
    },
    responsive: [
      {
        breakpoint: 1400,
        options: {
          chart: {
            height: 140,
          },
          plotOptions: {
            bar: {
              columnWidth: '70%',
            },
          },
        },
      },
      {
        breakpoint: 1200,
        options: {
          chart: {
            height: 130,
          },
          plotOptions: {
            bar: {
              columnWidth: '75%',
            },
          },
        },
      },
    ],
  }
})
</script>

<template>
  <VCard class="glass-morph h-100 overflow-hidden card-hover" elevation="4">
    <VCardText class="pa-6">
      <!-- Header Section -->
      <div class="d-flex justify-space-between align-start mb-6">
        <div class="d-flex align-center gap-3">
          <VAvatar color="primary" variant="tonal" rounded="lg" size="50" class="elevation-2 icon-pulse">
            <VIcon icon="tabler-file-invoice" size="28" />
          </VAvatar>
          <div>
            <h6 class="text-overline font-weight-black text-primary mb-0 letter-spacing-widest opacity-80">
              {{ t('dashboard.performanceReport') }}
            </h6>
            <h4 class="text-h6 font-weight-black text-high-emphasis letter-spacing-tight mt-1">
              {{ t('dashboard.weeklyOrders') }}
            </h4>
          </div>
        </div>
        <VChip
          size="small"
          :color="(props.ordersChange || 0) >= 0 ? 'success' : 'error'"
          variant="tonal"
          class="font-weight-black px-3 trend-chip"
        >
          <template #prepend>
            <VIcon :icon="(props.ordersChange || 0) >= 0 ? 'tabler-trending-up' : 'tabler-trending-down'" size="16" class="me-1" />
          </template>
          {{ (props.ordersChange || 0) >= 0 ? '+' : '' }}{{ props.ordersChange?.toFixed(1) || 0 }}%
        </VChip>
      </div>

      <!-- Stats Row -->
      <div class="d-flex justify-space-between align-center mb-6">
        <div>
          <h2 class="text-h3 font-weight-black text-high-emphasis mb-1 letter-spacing-tight line-height-1 data-value">
            {{ formatNumber(props.totalOrders || 0) }}
          </h2>
          <p class="text-caption font-weight-bold text-uppercase opacity-60 letter-spacing-widest mb-0">
            {{ t('dashboard.totalInvoicesCumulative') }}
          </p>
        </div>
        <VDivider vertical class="mx-4" />
        <div>
          <h3 class="text-h5 font-weight-black text-primary mb-1 line-height-1">
            {{ avgOrders }}
          </h3>
          <p class="text-caption font-weight-bold text-uppercase opacity-60 letter-spacing-widest mb-0">
            {{ t('Average') }}
          </p>
        </div>
      </div>

      <!-- Chart -->
      <div class="chart-wrapper">
        <VueApexCharts
          :options="chartOptions"
          :series="series"
          :height="160"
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
    background: rgba(var(--v-theme-primary), 0.25) !important;
    transform: scale(1.15) rotate(5deg);
    box-shadow: 0 8px 20px rgba(var(--v-theme-primary), 0.3);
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

.letter-spacing-tight {
  letter-spacing: -0.06em;
}

.letter-spacing-widest {
  letter-spacing: 0.15em;
}

.line-height-1 {
  line-height: 1 !important;
}

.data-value {
  background: linear-gradient(135deg, rgb(var(--v-theme-primary)) 0%, rgb(var(--v-theme-secondary)) 100%);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
  animation: shimmer 3s ease-in-out infinite;
}

@keyframes shimmer {
  0%, 100% { opacity: 1; }
  50% { opacity: 0.85; }
}

.chart-wrapper {
  transition: transform 0.4s ease;
  .card-hover:hover & {
    transform: scaleY(1.02);
  }
}

:deep(.apexcharts-tooltip) {
  background: rgb(var(--v-theme-surface)) !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.15) !important;
  box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15) !important;
  border-radius: 12px !important;
  color: rgb(var(--v-theme-on-surface)) !important;
}

:deep(.apexcharts-legend-text) {
  transition: all 0.3s ease;
  &:hover {
    transform: translateX(3px);
  }
}
</style>
