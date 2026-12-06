<script setup lang="ts">
import { computed } from 'vue'
import { useTheme } from 'vuetify'
import { useI18n } from 'vue-i18n'

const props = defineProps<{
  revenueGrowth?: number[]
  totalRevenue?: number
  revenueChange?: number
}>()

const { t } = useI18n()

const vuetifyTheme = useTheme()

const series = computed(() => [
  {
    name: t('dashboard.revenueGrowth'),
    data: props.revenueGrowth || [0, 0, 0, 0, 0, 0, 0],
  },
])

const chartOptions = computed(() => {
  const currentTheme = vuetifyTheme.current.value.colors

  const primaryColor = currentTheme.primary
  const labelColor = 'rgba(var(--v-theme-on-surface), 0.45)'

  return {
    chart: {
      parentHeightOffset: 0,
      toolbar: { show: false },
      sparkline: { enabled: false },
      animations: {
        enabled: true,
        easing: 'easeinout',
        speed: 800,
      },
      dropShadow: {
        enabled: true,
        top: 10,
        left: 0,
        blur: 8,
        color: primaryColor,
        opacity: 0.2,
      },
    },
    dataLabels: { enabled: false },
    stroke: {
      curve: 'smooth',
      width: 5,
      lineCap: 'round',
    },
    fill: {
      type: 'gradient',
      gradient: {
        shadeIntensity: 0.8,
        opacityFrom: 0.5,
        opacityTo: 0.05,
        stops: [0, 85, 100],
      },
    },
    grid: {
      show: true,
      borderColor: 'rgba(var(--v-theme-on-surface), 0.06)',
      strokeDashArray: 8,
      padding: {
        top: -15,
        bottom: 0,
        left: -10,
        right: 0,
      },
      xaxis: { lines: { show: false } },
      yaxis: { lines: { show: true } },
    },
    colors: [primaryColor],
    xaxis: {
      categories: props.revenueGrowth?.map((_, i) => {
        // Reverse calculation of date labels if needed, or just numbers for now
        // But better to not have hardcoded Sun-Sat if it's not starting on Sun.
        return (6 - i) === 0 ? t('Today') : `${6 - i}d`
      }) || [],
      axisBorder: { show: false },
      axisTicks: { show: false },
      labels: {
        style: {
          colors: labelColor,
          fontSize: '11px',
          fontWeight: 600,
          fontFamily: 'Public Sans',
        },
        offsetY: 4,
      },
    },
    yaxis: {
      labels: { show: false },
    },
    tooltip: {
      theme: 'dark',
      x: { show: false },
      custom({ series, seriesIndex, dataPointIndex, w }: any) {
        const val = series[seriesIndex][dataPointIndex]
        return '<div class="premium-tooltip">'
          + `<div class="tooltip-header">${t('dashboard.revenueGrowth')}</div>`
          + '<div class="tooltip-body">'
          + `<span class="tooltip-val">${formatCurrency(val)}</span>`
          + '</div>'
          + '</div>'
      },
    },
    markers: {
      size: 0,
      strokeColors: '#fff',
      strokeWidth: 3,
      hover: {
        size: 7,
        sizeOffset: 3,
      },
    },
  }
})

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-EG', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
  }).format(amount)
}
</script>

<template>
  <VCard class="glass-morph h-100 overflow-hidden card-hover" elevation="4">
    <VCardText class="pa-7">
      <div class="d-flex align-start justify-space-between mb-8">
        <div class="reveal-group">
          <h6 class="text-overline font-weight-black text-primary mb-1 letter-spacing-widest op-transition">
            {{ t('dashboard.performanceReport') }}
          </h6>
          <h4 class="text-h5 font-weight-black text-high-emphasis letter-spacing-tight op-transition">
            {{ t('dashboard.revenueGrowth') }}
          </h4>
        </div>
        <div class="text-right d-flex flex-column align-end">
          <h3 class="text-h4 font-weight-black text-high-emphasis mb-2 line-height-1 letter-spacing-tight data-value">
            {{ formatCurrency(props.totalRevenue || 0) }}
          </h3>
          <VChip
            variant="tonal"
            :color="(props.revenueChange || 0) >= 0 ? 'success' : 'error'"
            size="x-small"
            class="trend-pill px-3"
          >
            <template #prepend>
              <VIcon
                :icon="(props.revenueChange || 0) >= 0 ? 'tabler-arrow-up' : 'tabler-arrow-down'"
                size="12"
                class="me-1"
              />
            </template>
            {{ (props.revenueChange || 0) >= 0 ? '+' : '' }}{{ props.revenueChange?.toFixed(1) || 0 }}%
          </VChip>
        </div>
      </div>

      <div class="chart-container">
        <VueApexCharts
          :options="chartOptions"
          :series="series"
          :height="200"
        />
      </div>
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
  transform: translateY(-8px);
  box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3) !important;
  border-color: rgba(var(--v-theme-primary), 0.3) !important;

  .data-value {
    color: rgb(var(--v-theme-primary)) !important;
    transform: scale(1.05);
    transform-origin: right;
  }
}

.op-transition {
  transition: all 0.3s ease;
}

.data-value {
  transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
}

.letter-spacing-widest {
  letter-spacing: 0.18em !important;
}

.letter-spacing-tight {
  letter-spacing: -0.05em;
}

.line-height-1 {
  line-height: 1 !important;
}

.trend-pill {
  font-weight: 800 !important;
  border-radius: 8px !important;
  font-size: 0.7rem !important;
  height: 22px !important;
  transition: all 0.3s ease;

  .card-hover:hover & {
    padding-inline: 16px !important;
    background: rgba(var(--v-theme-success), 0.15);
  }
}

.chart-container {
  margin-inline: -16px;
  margin-bottom: -15px;
  transition: transform 0.4s ease;

  .card-hover:hover & {
    transform: scale(1.02);
  }
}
</style>

<style lang="scss">
.premium-tooltip {
  background: rgb(var(--v-theme-surface)) !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.15) !important;
  padding: 10px 14px;
  border-radius: 12px;
  box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);

  .tooltip-header {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.1em;
    color: rgb(var(--v-theme-on-surface));
    opacity: 0.75;
    margin-bottom: 4px;
    font-weight: 700;
  }

  .tooltip-body .tooltip-val {
    color: rgb(var(--v-theme-on-surface));
    font-weight: 800;
    font-size: 1.1rem;
    display: block;
  }
}
</style>
