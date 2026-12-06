<script setup lang="ts">
import { useTheme } from 'vuetify'

const props = defineProps<{
  weeklySales?: number[]
}>()

const vuetifyTheme = useTheme()

const currentTheme = vuetifyTheme.current.value.colors

const series = computed(() => [
  {
    name: 'المبيعات',
    data: props.weeklySales || [0, 0, 0, 0],
  },
])

const chartOptions = {
  chart: {
    type: 'area',
    parentHeightOffset: 0,
    toolbar: {
      show: false,
    },
    sparkline: {
      enabled: true,
    },
  },
  markers: {
    colors: 'transparent',
    strokeColors: 'transparent',
  },
  grid: {
    show: false,
  },
  colors: [currentTheme.success],
  fill: {
    type: 'gradient',
    gradient: {
      shadeIntensity: 0.9,
      opacityFrom: 0.5,
      opacityTo: 0.07,
      stops: [0, 80, 100],
    },
  },
  dataLabels: {
    enabled: false,
  },
  stroke: {
    width: 2,
    curve: 'smooth',
  },
  xaxis: {
    show: true,
    lines: {
      show: false,
    },
    labels: {
      show: false,
    },
    stroke: {
      width: 0,
    },
    axisBorder: {
      show: false,
    },
  },
  yaxis: {
    stroke: {
      width: 0,
    },
    show: false,
  },
  tooltip: {
    enabled: false,
  },
}

const totalSales = computed(() => {
  return props.weeklySales?.reduce((sum, val) => sum + val, 0) || 0
})

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 0,
  }).format(amount)
}
</script>

<template>
  <VCard class="h-100 d-flex flex-column">
    <VCardItem class="pb-3">
      <VCardTitle>
        المبيعات
      </VCardTitle>
      <VCardSubtitle>
        آخر شهر
      </VCardSubtitle>
    </VCardItem>

    <div class="flex-grow-1 d-flex flex-column justify-center">
      <VueApexCharts
        :options="chartOptions"
        :series="series"
        :height="68"
      />
    </div>

    <VCardText class="pt-1">
      <div class="d-flex align-center justify-space-between gap-x-2">
        <h4 class="text-h4 text-center">
          {{ formatCurrency(totalSales) }}
        </h4>
        <span class="text-sm text-success">
          +0%
        </span>
      </div>
    </VCardText>
  </VCard>
</template>
