<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3'
import { computed } from 'vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import OverviewColumnChart from '@/components/finance/OverviewColumnChart.vue'
import OverviewDonutChart from '@/components/finance/OverviewDonutChart.vue'
import OverviewKpis from '@/components/finance/OverviewKpis.vue'
import OverviewRangeToggle from '@/components/finance/OverviewRangeToggle.vue'
import { formatMoney, formatNumber } from '@/components/finance/overviewFormat'

interface Figure { value: number; previous: number }
type Aging = Record<'current' | '31_60' | '61_90' | 'over_90', number>
interface Card {
  title: string
  icon: string
  href: string
  status?: { ok: boolean; label: string }
  figures: { label: string; value: number | string; money: boolean }[]
}

const props = defineProps<{
  range: string
  dates: { start: string; end: string }
  ledger: { revenue: Figure; expenses: Figure; net: Figure; cash: Figure; expense_items: { account_name: string; amount: number }[] }
  trend: { label: string; revenue: number; expenses: number }[]
  groups: { title: string; cards: Card[] }[]
  aging: { receivable: Aging; payable: Aging }
  projects: { id: number; name: string; revenue: number; costs: number; profit: number }[]
}>()

const trendSeries = computed(() => [
  { name: 'الإيرادات', data: props.trend.map(m => Number(m.revenue)) },
  { name: 'المصروفات', data: props.trend.map(m => Number(m.expenses)) },
])

const expenseSlices = computed(() => props.ledger.expense_items.map(i => ({ name: i.account_name, amount: i.amount })))

const buckets = ['current', '31_60', '61_90', 'over_90'] as const

const agingSeries = computed(() => [
  { name: 'على العملاء', data: buckets.map(b => Number(props.aging.receivable[b])) },
  { name: 'للموردين', data: buckets.map(b => Number(props.aging.payable[b])) },
])

function show(figure: Card['figures'][number]) {
  if (typeof figure.value === 'string')
    return figure.value

  return figure.money ? formatMoney(figure.value) : formatNumber(figure.value)
}
</script>

<template>
  <Head title="نظرة عامة على التقارير المالية" />

  <div>
    <AppPageHeader
      title="نظرة عامة على التقارير"
      icon="tabler-report-analytics"
    />

    <OverviewRangeToggle
      class="mt-4"
      :range="range"
      :dates="dates"
    />

    <OverviewKpis :ledger="ledger" />

    <VRow class="mb-2">
      <VCol
        cols="12"
        lg="7"
      >
        <OverviewColumnChart
          title="الإيرادات والمصروفات"
          subtitle="شهرياً خلال الفترة من القيود المرحّلة"
          :categories="trend.map(m => m.label)"
          :series="trendSeries"
          empty-text="تظهر الأعمدة بعد ترحيل قيود على حسابات الإيرادات أو المصروفات."
        />
      </VCol>
      <VCol
        cols="12"
        lg="5"
      >
        <OverviewColumnChart
          title="أعمار الديون"
          subtitle="المستحق حتى نهاية الفترة حسب أيام التأخير"
          :categories="['حتى 30 يوماً', '31–60', '61–90', 'أكثر من 90']"
          :series="agingSeries"
          empty-text="لا توجد مبالغ مستحقة على العملاء أو للموردين."
        />
      </VCol>
    </VRow>

    <VRow class="mb-2">
      <VCol
        cols="12"
        md="6"
        lg="5"
      >
        <OverviewDonutChart
          title="توزيع المصروفات"
          subtitle="حسب الحساب خلال الفترة"
          :items="expenseSlices"
          empty-text="لا توجد مصروفات مرحّلة في الفترة المختارة."
        />
      </VCol>
      <VCol
        cols="12"
        md="6"
        lg="7"
      >
        <OverviewColumnChart
          title="ربحية المشاريع"
          subtitle="أعلى المشاريع في الفترة"
          :categories="projects.map(p => p.name)"
          :series="[{ name: 'الإيراد', data: projects.map(p => Number(p.revenue)) }, { name: 'التكلفة', data: projects.map(p => Number(p.costs)) }]"
          empty-text="لا توجد مشاريع لها حركة في الفترة."
        />
      </VCol>
    </VRow>

    <template
      v-for="group in groups"
      :key="group.title"
    >
      <h2 class="text-h5 mt-4 mb-3">
        {{ group.title }}
      </h2>
      <VRow class="mb-2">
        <VCol
          v-for="card in group.cards"
          :key="card.title"
          cols="12"
          sm="6"
          lg="3"
        >
          <Link
            :href="card.href"
            class="overview-link d-block h-100"
          >
            <VCard
              class="h-100"
              hover
            >
              <VCardText>
                <div class="d-flex align-center gap-2 mb-3">
                  <VIcon
                    :icon="card.icon"
                    size="20"
                    color="info"
                  />
                  <span class="text-body-1 font-weight-bold">{{ card.title }}</span>
                  <VSpacer />
                  <VChip
                    v-if="card.status"
                    size="small"
                    variant="tonal"
                    :color="card.status.ok ? 'success' : 'error'"
                    :prepend-icon="card.status.ok ? 'tabler-check' : 'tabler-alert-triangle'"
                  >
                    {{ card.status.label }}
                  </VChip>
                </div>
                <div
                  v-for="figure in card.figures"
                  :key="figure.label"
                  class="d-flex justify-space-between gap-2 text-body-2 py-1"
                >
                  <span class="text-medium-emphasis">{{ figure.label }}</span>
                  <span class="font-weight-medium text-end">{{ show(figure) }}</span>
                </div>
                <div
                  v-if="!card.figures.length"
                  class="text-body-2 text-medium-emphasis"
                >
                  اختر الحسابات والفترة وابنِ تقريرك
                </div>
              </VCardText>
            </VCard>
          </Link>
        </VCol>
      </VRow>
    </template>

    <VCard class="mt-4">
      <VCardItem title="أعلى المشاريع ربحاً في الفترة" />
      <DsEmptyState
        v-if="!projects.length"
        compact
        title="لا توجد مشاريع لها حركة في الفترة"
        icon="tabler-building"
      />
      <VTable
        v-else
        density="comfortable"
      >
        <thead>
          <tr>
            <th scope="col">
              المشروع
            </th>
            <th scope="col">
              الإيراد
            </th>
            <th scope="col">
              التكلفة
            </th>
            <th scope="col">
              الربح
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="project in projects"
            :key="project.id"
          >
            <td>{{ project.name }}</td>
            <td class="text-no-wrap">
              {{ formatMoney(project.revenue) }}
            </td>
            <td class="text-no-wrap">
              {{ formatMoney(project.costs) }}
            </td>
            <td class="text-no-wrap font-weight-medium">
              {{ formatMoney(project.profit) }}
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>
  </div>
</template>

<style scoped>
.overview-link {
  color: inherit;
  text-decoration: none;
}
</style>
