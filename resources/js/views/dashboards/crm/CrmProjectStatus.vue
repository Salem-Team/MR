<script setup lang="ts">
import { useTheme } from 'vuetify'
import { prefixWithPlus } from '@core/utils/formatters'
import { useI18n } from 'vue-i18n'
import { router } from '@inertiajs/vue3'
import { safeRoute } from '@/utils/route'
import { goListExport, navigateExportUrl } from '@/utils/listExport'
import { useDashboardStore } from '@/stores/dashboardStore'

const props = defineProps<{
  projectEarnings?: number
  projectEarningsChange?: number
  projectStatusData?: Array<{
    title: string
    amount: number
    lossProfit: number
  }>
  revenueGrowth?: number[]
}>()
const { t } = useI18n()
const dashboardStore = useDashboardStore()

const vuetifyTheme = useTheme()

// Real chart data from revenueGrowth (payments per period)
const revenueData = computed(() => {
  const growth = props.revenueGrowth || []
  if (growth.length > 0) {
    const max = Math.max(...growth, 1)
    return growth.map(v => (v / max) * (props.projectEarnings || 1) * 0.5)
  }
  // Fallback: simple linear distribution of projectEarnings
  const base = (props.projectEarnings || 0) / 16
  return Array.from({ length: 16 }, (_, i) => base * (1 + (i % 4) * 0.1))
})

const series = computed(() => [
  {
    data: revenueData.value,
  },
])

const chartOptions = computed(() => {
  const currentTheme = vuetifyTheme.current.value.colors

  const minValue = Math.min(...revenueData.value) * 0.8
  const maxValue = Math.max(...revenueData.value) * 1.2

  return {
    chart: {
      type: 'area',
      toolbar: false,
      sparkline: {
        enabled: true,
      },
      animations: {
        enabled: true,
        easing: 'easeinout',
        speed: 800,
      },
    },
    markers: {
      strokeColor: 'transparent',
    },
    dataLabels: {
      enabled: false,
    },
    grid: {
      show: false,
    },
    stroke: {
      width: 4,
      curve: 'smooth',
      lineCap: 'round',
    },
    colors: [currentTheme.warning],
    fill: {
      type: 'gradient',
      gradient: {
        shadeIntensity: 0.6,
        opacityFrom: 0.5,
        opacityTo: 0.05,
        stops: [0, 90, 100],
      },
    },
    xaxis: {
      labels: {
        show: false,
      },
      axisBorder: {
        show: false,
      },
      axisTicks: {
        show: false,
      },
    },
    yaxis: {
      labels: {
        show: false,
      },
      min: minValue,
      max: maxValue,
    },
    tooltip: {
      enabled: false,
    },
  }
})

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 0,
  }).format(amount)
}

const moreList = [
  { title: t('Refresh'), value: 'refresh' },
  { title: `${t('Export')} PDF`, value: 'download_pdf' },
  { title: `${t('Export')} Excel`, value: 'download_excel' },
]

function handleMenuSelect(action: string) {
  if (action === 'refresh') {
    const start = typeof dashboardStore.startDate === 'string' ? dashboardStore.startDate.trim() : ''
    const end = typeof dashboardStore.endDate === 'string' ? dashboardStore.endDate.trim() : ''
    router.visit(safeRoute('dashboard'), {
      data: start && end ? { start, end } : undefined,
      preserveScroll: true,
      preserveState: true,
      only: ['projectEarnings', 'projectEarningsChange', 'projectStatusData', 'revenueGrowth'],
    })
  }
  if (action === 'download_pdf')
    navigateExportUrl(safeRoute('finance.reports.export', { reportType: 'project-profitability' }))

  if (action === 'download_excel')
    goListExport(safeRoute('work.projects.export'), 'excel', {})

  if (action === 'download_csv')
    goListExport(safeRoute('work.projects.export'), 'csv', {})

  if (action === 'download_print')
    goListExport(safeRoute('work.projects.export'), 'print', {})
}
</script>

<template>
  <VCard
    class="glass-morph h-100 d-flex flex-column overflow-hidden card-hover"
    elevation="4"
  >
    <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
      <VIcon icon="tabler-chart-pie" color="warning" class="opacity-70 icon-rotate" />
      <span class="font-weight-bold letter-spacing-tight">{{ t('dashboard.projectStatus') }}</span>
      <VSpacer />
      <div class="me-n2">
        <MoreBtn
          size="small"
          :menu-list="moreList"
          @select="handleMenuSelect"
        />
      </div>
    </VCardTitle>

    <VDivider />

    <VCardText class="flex-grow-1 d-flex flex-column pa-6">
      <div class="d-flex align-center justify-space-between mb-6">
        <div class="d-flex align-center gap-4">
          <VAvatar
            color="warning"
            variant="tonal"
            rounded="lg"
            size="50"
            class="elevation-1 avatar-glow"
          >
            <VIcon icon="tabler-currency-dollar" size="28" />
          </VAvatar>
          <div>
            <div class="text-h5 font-weight-black letter-spacing-tight line-height-1 data-value">
              {{ formatCurrency(props.projectEarnings || 0) }}
            </div>
            <div class="text-caption opacity-70 font-weight-bold uppercase-title">
              {{ t('dashboard.projectEarnings') }}
            </div>
          </div>
        </div>
        <div class="d-flex flex-column align-end">
          <VChip
            size="x-small"
            :color="(props.projectEarningsChange || 0) >= 0 ? 'success' : 'error'"
            variant="tonal"
            class="font-weight-black px-3 trend-pill mb-1"
          >
            {{ (props.projectEarningsChange || 0) >= 0 ? '+' : '' }}{{ props.projectEarningsChange?.toFixed(1) || 0 }}%
          </VChip>
          <span class="text-caption opacity-50 font-weight-medium">{{ t('dashboard.projectEarningsChange') }}</span>
        </div>
      </div>

      <div class="chart-wrapper mb-6">
        <VueApexCharts
          :options="chartOptions"
          :series="series"
          height="140"
          class="w-100"
        />
      </div>

      <VList
        v-if="props.projectStatusData && props.projectStatusData.length > 0"
        class="card-list-enhanced pa-0"
      >
        <VListItem
          v-for="status in props.projectStatusData"
          :key="status.title"
          class="status-item px-0 py-3 transition-all"
        >
          <VListItemTitle class="font-weight-bold text-body-2 op-70 item-title">
            {{ status.title }}
          </VListItemTitle>
          <template #append>
            <div class="d-flex align-center gap-3">
              <span class="text-body-2 font-weight-bold text-high-emphasis">{{ formatCurrency(status.amount) }}</span>
              <VChip
                size="x-small"
                :color="status.lossProfit >= 0 ? 'success' : 'error'"
                variant="tonal"
                class="font-weight-bold px-2 rounded-sm"
              >
                {{ prefixWithPlus(status.lossProfit) }}%
              </VChip>
            </div>
          </template>
        </VListItem>
      </VList>

      <div
        v-else
        class="text-center py-6 flex-grow-1 d-flex flex-column align-center justify-center opacity-60"
      >
        <VIcon icon="tabler-chart-dots" size="48" class="mb-2 text-medium-emphasis" />
        <p class="text-body-2 text-medium-emphasis mb-0">
          {{ t('dashboard.noTransactions') }}
        </p>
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
  transform: translateY(-6px);
  box-shadow: 0 15px 30px rgba(0, 0, 0, 0.25) !important;
  border-color: rgba(var(--v-theme-warning), 0.3) !important;
}

.icon-rotate {
  transition: transform 0.5s ease;
  .card-hover:hover & {
    transform: rotate(15deg) scale(1.1);
  }
}

.avatar-glow {
  position: relative;
  &::after {
    content: '';
    position: absolute;
    inset: -4px;
    border-radius: inherit;
    background: inherit;
    opacity: 0.2;
    z-index: -1;
    transition: all 0.3s ease;
  }
  .card-hover:hover &::after {
    inset: -8px;
    opacity: 0.3;
  }
}

.data-value {
  transition: color 0.3s ease;
  .card-hover:hover & {
    color: rgb(var(--v-theme-warning)) !important;
  }
}

.uppercase-title {
  text-transform: uppercase;
  letter-spacing: 0.05em;
}

.letter-spacing-tight {
  letter-spacing: -0.05em;
}

.line-height-1 {
  line-height: 1 !important;
}

.chart-wrapper {
  margin-inline: -15px;
  transition: transform 0.3s ease;
  .card-hover:hover & {
    transform: scale(1.02);
  }
}

.card-list-enhanced {
  background: transparent !important;

  .status-item {
    border-bottom: 1px dashed rgba(var(--v-theme-on-surface), 0.08);
    &:last-child {
      border-bottom: none;
    }

    .item-title {
      transition: color 0.3s ease;
    }

    &:hover {
      background: rgba(var(--v-theme-on-surface), 0.02);
      .item-title {
        color: rgb(var(--v-theme-warning)) !important;
        opacity: 1;
      }
    }
  }
}

.trend-pill {
  border-radius: 6px !important;
  font-weight: 900 !important;
}

:deep(.v-list-item__append) {
  margin-inline-start: 16px !important;
}

.op-70 {
  opacity: 0.7;
}
</style>
