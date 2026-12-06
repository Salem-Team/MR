<script setup lang="ts">
import { useTheme } from 'vuetify'
import { getRadarChartConfig } from '@core/libs/chartjs/chartjsConfig'
import RadarChart from '@core/libs/chartjs/components/RadarChart'
import { hexToRgb } from '@core/utils/colorConverter'
import { useBranding } from '@/composables/useBranding'

const vuetifyTheme = useTheme()
const { branding, primaryColor } = useBranding()

const chartConfig = computed(() => getRadarChartConfig(vuetifyTheme.current.value))

const chartData = computed(() => {
  const accent = branding.value.colors.accent_color || primaryColor.value
  return {
  labels: ['STA', 'STR', 'AGI', 'VIT', 'CHA', 'INT'],
  datasets: [
    {
      fill: true,
      label: 'Donté Panlin',
      borderColor: 'transparent',
      backgroundColor: `rgba(${hexToRgb(primaryColor.value)},0.9)`,
      data: [25, 59, 90, 81, 60, 82],
      pointBorderColor: 'transparent',
      pointBackgroundColor: 'transparent',
    },
    {
      fill: true,
      label: 'Mireska Sunbreeze',
      borderColor: 'transparent',
      backgroundColor: `rgba(${hexToRgb(accent)},0.9)`,
      data: [40, 100, 40, 90, 40, 90],
      pointBorderColor: 'transparent',
      pointBackgroundColor: 'transparent',
    },
  ],
  }
})
</script>

<template>
  <RadarChart
    :height="400"
    :chart-data="chartData"
    :chart-options="chartConfig"
  />
</template>
