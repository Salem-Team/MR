<script setup lang="ts">
import { useTheme } from 'vuetify'
import { hexToRgb } from '@layouts/utils'
import { useI18n } from 'vue-i18n'

const props = defineProps<{
  monthlySales?: number[]
  monthlyVisits?: number[]
  monthLabels?: string[]
}>()

const { t } = useI18n()

const vuetifyTheme = useTheme()

const series = computed(() => [
  {
    name: t('Sales'),
    data: props.monthlySales || [0, 0, 0, 0, 0, 0],
  },
  {
    name: t('Visits'),
    data: props.monthlyVisits || [0, 0, 0, 0, 0, 0],
  },
])

const chartOptions = computed(() => {
  const currentTheme = vuetifyTheme.current.value.colors

  const borderColor = 'rgba(var(--v-border-color), var(--v-border-opacity))'
  const labelColor = 'rgba(var(--v-theme-on-surface), 0.5)'
  const legendColor = 'rgba(var(--v-theme-on-surface), 0.7)'

  // Get max value for y-axis
  const maxSales = Math.max(...(props.monthlySales || [0]), ...(props.monthlyVisits || [0]))
  const maxValue = Math.ceil(maxSales * 1.2) || 40

  return {
    chart: {
      type: 'radar',
      toolbar: {
        show: false,
      },
      animations: {
        enabled: true,
        easing: 'easeinout',
        speed: 800,
      },
      dropShadow: {
        enabled: true,
        top: 0,
        left: 0,
        blur: 10,
        color: currentTheme.primary,
        opacity: 0.1,
      },
    },
    plotOptions: {
      radar: {
        polygons: {
          strokeColors: borderColor,
          connectorColors: borderColor,
          fill: {
            colors: ['transparent', 'rgba(var(--v-theme-on-surface), 0.02)'],
          },
        },
      },
    },
    stroke: {
      show: true,
      width: 3,
      curve: 'smooth',
    },
    legend: {
      show: true,
      fontSize: '13px',
      position: 'bottom',
      fontFamily: 'Public Sans',
      fontWeight: 600,
      labels: {
        colors: legendColor,
        useSeriesColors: false,
      },
      markers: {
        height: 10,
        width: 10,
        offsetX: -8,
        radius: 12,
      },
      itemMargin: {
        horizontal: 15,
        vertical: 10,
      },
    },
    colors: [currentTheme.primary, currentTheme.info],
    fill: {
      opacity: [1, 0.7],
      type: 'gradient',
      gradient: {
        shadeIntensity: 1,
        opacityFrom: 0.5,
        opacityTo: 0.2,
        stops: [0, 100],
      },
    },
    markers: {
      size: 4,
      strokeColors: '#fff',
      strokeWidth: 2,
      hover: {
        size: 7,
      },
    },
    grid: {
      show: false,
      padding: {
        top: 10,
        bottom: 0,
      },
    },
    xaxis: {
      categories: props.monthLabels?.map(m => t(m)) || ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'].map(m => t(m)),
      labels: {
        show: true,
        style: {
          colors: [labelColor, labelColor, labelColor, labelColor, labelColor, labelColor],
          fontSize: '11px',
          fontWeight: 700,
          fontFamily: 'Public Sans',
        },
      },
    },
    yaxis: {
      show: false,
      min: 0,
      max: maxValue,
      tickAmount: 5,
    },
  }
})

const moreList = [
  { title: t('Refresh'), value: 'refresh' },
  { title: t('Download'), value: 'Download' },
]
</script>

<template>
  <VCard class="glass-morph h-100 d-flex flex-column overflow-hidden card-hover" elevation="4">
    <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
      <VAvatar color="primary" variant="tonal" rounded="lg" size="38" class="icon-pulse">
        <VIcon icon="tabler-chart-radar" size="22" />
      </VAvatar>
      <div class="d-flex flex-column ms-1">
        <span class="font-weight-bold letter-spacing-tight line-height-1 mb-1">{{ t('dashboard.salesAnalysis') }}</span>
        <span class="text-caption opacity-60 font-weight-medium">{{ t('dashboard.last6Months') }}</span>
      </div>
      <VSpacer />
      <div class="me-n2">
        <MoreBtn
          size="small"
          :menu-list="moreList"
        />
      </div>
    </VCardTitle>

    <VDivider />

    <VCardText class="flex-grow-1 d-flex align-center justify-center pa-6">
      <VueApexCharts
        :options="chartOptions"
        :series="series"
        height="340"
        class="w-100 chart-transition"
      />
    </VCardText>
  </VCard>
</template>

<style lang="scss" scoped>
.glass-morph {
  background: rgba(var(--v-theme-surface), 0.8) !important;
  backdrop-filter: blur(16px) !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.1) !important;
  border-radius: 24px !important;
  transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
}

.card-hover:hover {
  transform: translateY(-6px);
  box-shadow: 0 15px 30px rgba(0, 0, 0, 0.25) !important;
  border-color: rgba(var(--v-theme-primary), 0.3) !important;
}

.icon-pulse {
  transition: all 0.3s ease;
  .card-hover:hover & {
    background: rgba(var(--v-theme-primary), 0.2) !important;
    transform: scale(1.1);
  }
}

.letter-spacing-tight {
  letter-spacing: -0.05em;
}

.line-height-1 {
  line-height: 1 !important;
}

.chart-transition {
  transition: transform 0.4s ease;
  .card-hover:hover & {
    transform: scale(1.03);
  }
}

:deep(.v-card-item__append) {
  padding-inline-start: 0;
}
</style>
