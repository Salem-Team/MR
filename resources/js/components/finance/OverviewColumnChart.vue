<script setup lang="ts">
import { computed, ref } from 'vue'
import { useTheme } from 'vuetify'
import VueApexCharts from 'vue3-apexcharts'
import { hexToRgb } from '@layouts/utils'
import { formatCompact, formatMoney } from './overviewFormat'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { brandPalette } from '@/utils/brandContrast'

/** أعمدة لسلسلتين مع تلميح وجدول بديل. اللون ثابت لكل سلسلة حسب ترتيبها. */
const props = defineProps<{
  title: string
  subtitle?: string
  categories: string[]
  series: { name: string; data: number[] }[]
  emptyText: string
}>()

const theme = useTheme()
const showTable = ref(false)
const hasData = computed(() => props.series.some(s => s.data.some(v => Math.abs(v) > 0.01)))

const options = computed(() => {
  const { colors, variables, dark } = theme.current.value
  const ink = `rgba(${hexToRgb(colors['on-surface'])},${variables['medium-emphasis-opacity']})`
  const line = dark ? '#334155' : '#e5e7eb' // ApexCharts يتجاهل الشفافية في خطوط الشبكة
  const label = { colors: ink, fontSize: '12px', fontFamily: 'inherit' }

  return {
    chart: { type: 'bar', toolbar: { show: false }, fontFamily: 'inherit', parentHeightOffset: 0, animations: { enabled: false } },
    colors: brandPalette(dark),
    plotOptions: { bar: { columnWidth: '55%', borderRadius: 4, borderRadiusApplication: 'end' } },
    fill: { opacity: 1 },
    stroke: { show: true, width: 2, colors: ['transparent'] },
    dataLabels: { enabled: false },
    grid: { borderColor: line, xaxis: { lines: { show: false } } },
    legend: { position: 'top', horizontalAlign: 'right', labels: { colors: ink }, markers: { offsetX: 4 } },
    xaxis: { categories: props.categories, axisBorder: { color: line }, axisTicks: { show: false }, labels: { style: label } },
    yaxis: { labels: { style: label, formatter: (v: number) => formatCompact(v) } },
    tooltip: { theme: dark ? 'dark' : 'light', shared: true, intersect: false, y: { formatter: (v: number) => formatMoney(v) } },
  }
})
</script>

<template>
  <VCard class="h-100">
    <VCardItem>
      <VCardTitle>{{ title }}</VCardTitle>
      <VCardSubtitle v-if="subtitle">
        {{ subtitle }}
      </VCardSubtitle>
      <template
        v-if="hasData"
        #append
      >
        <VBtn
          variant="text"
          color="on-surface"
          size="small"
          :prepend-icon="showTable ? 'tabler-chart-bar' : 'tabler-table'"
          @click="showTable = !showTable"
        >
          {{ showTable ? 'رسم' : 'جدول' }}
        </VBtn>
      </template>
    </VCardItem>
    <VCardText>
      <DsEmptyState
        v-if="!hasData"
        compact
        title="لا توجد حركة"
        :description="emptyText"
        icon="tabler-chart-bar"
      />
      <VTable
        v-else-if="showTable"
        density="compact"
      >
        <thead>
          <tr>
            <th scope="col" />
            <th
              v-for="s in series"
              :key="s.name"
              scope="col"
            >
              {{ s.name }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="(category, i) in categories"
            :key="category"
          >
            <td>{{ category }}</td>
            <td
              v-for="s in series"
              :key="s.name"
            >
              {{ formatMoney(s.data[i]) }}
            </td>
          </tr>
        </tbody>
      </VTable>
      <div
        v-else
        dir="ltr"
        class="overview-chart"
      >
        <VueApexCharts
          type="bar"
          height="300"
          :options="options"
          :series="series"
        />
      </div>
    </VCardText>
  </VCard>
</template>

<style scoped>
/* القالب يقلب محاذاة أرقام المحور في العربية فتركب على الأعمدة، والرسم هنا من اليسار لليمين */
.overview-chart :deep(.apexcharts-yaxis-label) {
  text-anchor: end !important;
}
</style>
