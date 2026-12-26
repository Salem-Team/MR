<script setup lang="ts">
import { computed } from 'vue'
import { useTheme } from 'vuetify'
import VueApexCharts from 'vue3-apexcharts'
import { formatMoney } from './overviewFormat'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

/** توزيع جزء من كل: أكبر خمسة بنود والباقي «أخرى». القيم غير الموجبة لا تُرسم. */
const props = defineProps<{
  title: string
  subtitle?: string
  items: { name: string; amount: number }[]
  emptyText: string
}>()

const theme = useTheme()

const slices = computed(() => {
  const rows = props.items.map(i => ({ name: i.name, amount: Number(i.amount) })).filter(i => i.amount > 0.01).sort((a, b) => b.amount - a.amount)
  const rest = rows.slice(5).reduce((sum, i) => sum + i.amount, 0)

  return rest ? [...rows.slice(0, 5), { name: 'أخرى', amount: rest }] : rows
})

const colors = computed(() => theme.current.value.dark
  ? ['#338ced', '#e76624', '#00a888', '#d28e05', '#e24d8b', '#0aac23']
  : ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17'])

const options = computed(() => ({
  chart: { type: 'donut', fontFamily: 'inherit', animations: { enabled: false } },
  labels: slices.value.map(s => s.name),
  colors: colors.value,
  stroke: { width: 2, colors: [theme.current.value.colors.surface] },
  dataLabels: { enabled: false },
  legend: { show: false },
  tooltip: { y: { formatter: (v: number) => formatMoney(v) } },
}))
</script>

<template>
  <VCard class="h-100">
    <VCardItem>
      <VCardTitle>{{ title }}</VCardTitle>
      <VCardSubtitle v-if="subtitle">
        {{ subtitle }}
      </VCardSubtitle>
    </VCardItem>
    <VCardText>
      <DsEmptyState
        v-if="!slices.length"
        compact
        title="لا توجد حركة"
        :description="emptyText"
        icon="tabler-chart-donut"
      />
      <template v-else>
        <div dir="ltr">
          <VueApexCharts
            type="donut"
            height="220"
            :options="options"
            :series="slices.map(s => s.amount)"
          />
        </div>
        <!-- مفتاح بالمبالغ: اللون ليس الوسيلة الوحيدة للتمييز -->
        <div
          v-for="(slice, i) in slices"
          :key="slice.name"
          class="d-flex align-center gap-2 text-body-2 py-1"
        >
          <VIcon
            icon="tabler-square-filled"
            size="12"
            :color="colors[i]"
          />
          <span class="text-medium-emphasis">{{ slice.name }}</span>
          <VSpacer />
          <span class="font-weight-medium text-no-wrap">{{ formatMoney(slice.amount) }}</span>
        </div>
      </template>
    </VCardText>
  </VCard>
</template>
