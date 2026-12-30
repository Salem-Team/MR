<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useTheme } from 'vuetify'
import AppPageHeader from '@/components/AppPageHeader.vue'
import PeriodFilter from '@/components/PeriodFilter.vue'
import OverviewColumnChart from '@/components/finance/OverviewColumnChart.vue'
import { formatCompact, formatDay, formatMoney, formatNumber } from '@/components/finance/overviewFormat'
import { brandPalette } from '@/utils/brandContrast'

interface Figure { value: number; previous: number }
type Aging = Record<'not_due' | 'current' | '31_60' | '61_90' | 'over_90', number>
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

const tab = ref('overview')
const tabs = [
  { key: 'overview', title: 'نظرة عامة' },
  { key: 'statements', title: 'القوائم المالية' },
  { key: 'projects', title: 'ربحية المشاريع' },
  { key: 'aging', title: 'أعمار الديون' },
]

const loading = ref(false)
function visit(query: Record<string, string>) {
  router.get('/finance/reports', query, { preserveState: true, preserveScroll: true, onStart: () => { loading.value = true }, onFinish: () => { loading.value = false } })
}

// تاريخ واحد يكفي: الناقص يؤخذ من الفترة المعروضة
function setPeriod(from: string, to: string) {
  visit(from || to ? { start_date: from || props.dates.start.slice(0, 10), end_date: to || props.dates.end.slice(0, 10) } : {})
}

const RANGES = [{ value: 'month', title: 'هذا الشهر' }, { value: 'quarter', title: 'هذا الربع' }, { value: 'year', title: 'هذه السنة' }]

const buckets = ['not_due', 'current', '31_60', '61_90', 'over_90'] as const
const BUCKET_TITLES = ['لم يحل موعده', 'حتى 30 يوماً', '31–60', '61–90', 'أكثر من 90']
const theme = useTheme()
const palette = computed(() => brandPalette(theme.current.value.dark))

const receivable = computed(() => buckets.map(b => Number(props.aging.receivable[b])))
const receivableTotal = computed(() => receivable.value.reduce((sum, v) => sum + v, 0))
const agingSeries = computed(() => [
  { name: 'على العملاء', data: receivable.value },
  { name: 'للموردين', data: buckets.map(b => Number(props.aging.payable[b] ?? 0)) },
])
const donutStyle = computed(() => {
  let acc = 0
  const parts = receivable.value.map((v, i) => {
    const from = acc
    acc += receivableTotal.value ? Math.max(0, v) / receivableTotal.value * 100 : 0

    return `${palette.value[i]} ${from}% ${acc}%`
  })

  return { background: receivableTotal.value ? `conic-gradient(${parts.join(',')})` : 'var(--inv-border)' }
})

const change = (figure: Figure) => {
  const diff = figure.value - figure.previous

  return Math.abs(diff) < 0.01 ? 'بدون تغيير' : `${diff > 0 ? '▲' : '▼'} ${formatMoney(Math.abs(diff))}`
}

const kpis = computed(() => [
  { title: 'الإيرادات', value: formatMoney(props.ledger.revenue.value), note: change(props.ledger.revenue), icon: 'tabler-trending-up', tab: 'statements' },
  { title: 'المصروفات', value: formatMoney(props.ledger.expenses.value), note: change(props.ledger.expenses), icon: 'tabler-trending-down', tab: 'statements' },
  { title: 'النقدية والبنوك', value: formatMoney(props.ledger.cash.value), note: change(props.ledger.cash), icon: 'tabler-building-bank', tab: 'statements' },
  { title: 'مستحق على العملاء', value: formatMoney(receivableTotal.value), note: 'حتى نهاية الفترة', icon: 'tabler-cash', tab: 'aging' },
])

const topExpenses = computed(() => [...props.ledger.expense_items].filter(i => i.amount > 0).sort((a, b) => b.amount - a.amount).slice(0, 5))

const bars = computed(() => props.trend.slice(-6).map(m => ({ label: m.label, value: Number(m.revenue) - Number(m.expenses) })))
const barStyle = (value: number) => ({
  height: `${Math.max(4, Math.abs(value) / Math.max(1, ...bars.value.map(b => Math.abs(b.value))) * 100)}%`,
  ...(value < 0 ? { background: 'rgb(var(--v-theme-error))' } : {}),
})

const reportLinks = computed(() => props.groups.flatMap(g => g.cards))

function show(figure: Card['figures'][number]) {
  if (typeof figure.value === 'string')
    return figure.value

  return figure.money ? formatMoney(figure.value) : formatNumber(figure.value)
}
</script>

<template>
  <Head title="التقارير المالية" />
  <div
    class="index-page-layout inv-reports-page inv-ui"
    dir="rtl"
  >
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        title="التقارير المالية"
        icon="tabler-report-analytics"
      >
        <template #actions>
          <PeriodFilter
            :from="range === 'custom' ? dates.start.slice(0, 10) : ''"
            :to="range === 'custom' ? dates.end.slice(0, 10) : ''"
            @apply="setPeriod"
          />
        </template>
      </AppPageHeader>
    </div>

    <div class="d-flex flex-wrap align-center justify-space-between gap-3 mb-4">
      <nav
        class="inv-tabs mb-0"
        aria-label="أقسام التقارير"
      >
        <button
          v-for="t in tabs"
          :key="t.key"
          type="button"
          class="inv-tabs__tab"
          :class="{ 'inv-tabs__tab--active': tab === t.key }"
          :aria-current="tab === t.key ? 'page' : undefined"
          @click="tab = t.key"
        >
          {{ t.title }}
        </button>
      </nav>
      <div class="d-flex flex-wrap align-center gap-3">
        <span class="text-body-2 text-medium-emphasis">من {{ formatDay(dates.start) }} إلى {{ formatDay(dates.end) }}</span>
        <VSelect
          :model-value="range === 'custom' ? null : range"
          :items="RANGES"
          placeholder="فترة مخصصة"
          aria-label="الفترة"
          density="compact"
          variant="outlined"
          rounded="lg"
          hide-details
          :loading="loading"
          style="min-inline-size: 180px;"
          @update:model-value="value => value && visit({ range: value })"
        />
      </div>
    </div>

    <div
      v-if="tab === 'overview'"
      class="inv-dash"
    >
      <section class="inv-kpis">
        <button
          type="button"
          class="inv-kpi inv-kpi--hero"
          @click="tab = 'statements'"
        >
          <VIcon
            icon="tabler-chart-line"
            size="26"
          />
          <span class="inv-kpi__title">صافي الربح</span>
          <span class="inv-kpi__value">{{ formatMoney(ledger.net.value) }}</span>
          <small>{{ change(ledger.net) }}</small>
        </button>
        <button
          v-for="k in kpis"
          :key="k.title"
          type="button"
          class="inv-kpi"
          @click="tab = k.tab"
        >
          <span class="inv-kpi__ico"><VIcon
            :icon="k.icon"
            size="22"
          /></span>
          <span class="inv-kpi__title">{{ k.title }}</span>
          <span class="inv-kpi__value">{{ k.value }}</span>
          <small class="text-medium-emphasis">{{ k.note }}</small>
        </button>
      </section>

      <section class="inv-charts">
        <div class="inv-card">
          <h2 class="inv-card__title">
            أكبر بنود المصروفات
          </h2>
          <ul class="inv-top">
            <li
              v-for="item in topExpenses"
              :key="item.account_name"
            >
              <div class="inv-top__row">
                <span class="inv-top__img"><VIcon
                  icon="tabler-receipt"
                  size="20"
                /></span>
                <span
                  class="inv-top__name"
                  :title="item.account_name"
                >{{ item.account_name }}</span>
                <span class="inv-top__count">{{ formatMoney(item.amount) }}</span>
              </div>
            </li>
            <li
              v-if="!topExpenses.length"
              class="inv-empty"
            >
              لا توجد مصروفات في الفترة
            </li>
          </ul>
        </div>

        <div class="inv-card">
          <h2 class="inv-card__title">
            صافي الربح (آخر 6 شهور من الفترة)
          </h2>
          <div class="inv-bars">
            <div
              v-for="b in bars"
              :key="b.label"
              class="inv-bars__col"
              :title="formatMoney(b.value)"
            >
              <span class="inv-bars__val">{{ formatCompact(b.value) }}</span>
              <span
                class="inv-bars__bar"
                :style="barStyle(b.value)"
              />
              <span class="inv-bars__label">{{ b.label }}</span>
            </div>
          </div>
        </div>

        <div class="inv-card">
          <h2 class="inv-card__title">
            أعمار مستحقات العملاء
          </h2>
          <div class="inv-donut-wrap">
            <div
              class="inv-donut"
              :style="donutStyle"
            >
              <div class="inv-donut__hole">
                <strong>{{ formatCompact(receivableTotal) }}</strong><small>مستحق</small>
              </div>
            </div>
            <ul class="inv-legend">
              <li
                v-for="(title, i) in BUCKET_TITLES"
                :key="title"
              >
                <button
                  type="button"
                  @click="tab = 'aging'"
                >
                  <span
                    class="inv-legend__dot"
                    :style="{ background: palette[i] }"
                  />
                  <span class="inv-legend__name">{{ title }}</span>
                  <span class="inv-legend__pct">{{ formatMoney(receivable[i]) }}</span>
                </button>
              </li>
            </ul>
          </div>
        </div>
      </section>

      <section class="inv-lower">
        <div class="inv-card inv-card--table">
          <div class="inv-card__head">
            <h2 class="inv-card__title">
              أعلى المشاريع ربحاً في الفترة
            </h2>
            <button
              type="button"
              class="inv-link"
              @click="tab = 'projects'"
            >
              كل التفاصيل
            </button>
          </div>
          <div class="inv-table-scroll">
            <table class="inv-table">
              <thead><tr><th>المشروع</th><th>الإيراد</th><th>التكلفة</th><th>الربح</th></tr></thead>
              <tbody>
                <tr
                  v-for="p in projects.slice(0, 5)"
                  :key="p.id"
                >
                  <td>{{ p.name }}</td>
                  <td>{{ formatMoney(p.revenue) }}</td>
                  <td>{{ formatMoney(p.costs) }}</td>
                  <td>{{ formatMoney(p.profit) }}</td>
                </tr>
                <tr v-if="!projects.length">
                  <td
                    colspan="4"
                    class="inv-empty"
                  >
                    لا توجد مشاريع لها حركة في الفترة
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <aside class="inv-card">
          <h2 class="inv-card__title">
            <VIcon
              icon="tabler-star"
              size="18"
              class="inv-star"
            /> أهم التقارير
          </h2>
          <ul class="inv-reports-list">
            <li
              v-for="r in reportLinks"
              :key="r.title"
            >
              <button
                type="button"
                @click="router.visit(r.href)"
              >
                <VIcon
                  icon="tabler-file-text"
                  size="18"
                />
                <span>{{ r.title }}</span>
                <VIcon
                  icon="tabler-chevron-left"
                  size="18"
                />
              </button>
            </li>
          </ul>
        </aside>
      </section>
    </div>

    <div
      v-else-if="tab === 'statements'"
      class="inv-dash"
    >
      <template
        v-for="group in groups"
        :key="group.title"
      >
        <h2 class="inv-card__title mb-0">
          {{ group.title }}
        </h2>
        <section class="inv-charts">
          <button
            v-for="card in group.cards"
            :key="card.title"
            type="button"
            class="inv-card text-start"
            @click="router.visit(card.href)"
          >
            <span class="d-flex align-center gap-2 mb-3">
              <VIcon
                :icon="card.icon"
                size="20"
              />
              <span class="inv-card__title mb-0">{{ card.title }}</span>
              <VSpacer />
              <span
                v-if="card.status"
                class="inv-pill"
                :class="card.status.ok ? 'inv-pill--in' : 'inv-pill--out'"
              >{{ card.status.label }}</span>
            </span>
            <span
              v-for="figure in card.figures"
              :key="figure.label"
              class="d-flex justify-space-between gap-2 text-body-2 py-1"
            >
              <span class="text-medium-emphasis">{{ figure.label }}</span>
              <span class="font-weight-medium text-end">{{ show(figure) }}</span>
            </span>
            <span
              v-if="!card.figures.length"
              class="text-body-2 text-medium-emphasis"
            >اختر الحسابات والفترة وابنِ تقريرك</span>
          </button>
        </section>
      </template>
    </div>

    <div
      v-else-if="tab === 'projects'"
      class="inv-dash"
    >
      <OverviewColumnChart
        title="ربحية المشاريع"
        subtitle="أعلى المشاريع في الفترة"
        :categories="projects.map(p => p.name)"
        :series="[{ name: 'الإيراد', data: projects.map(p => Number(p.revenue)) }, { name: 'التكلفة', data: projects.map(p => Number(p.costs)) }]"
        empty-text="لا توجد مشاريع لها حركة في الفترة."
      />
      <div class="inv-card inv-card--table">
        <div class="inv-table-scroll">
          <table class="inv-table">
            <thead><tr><th>المشروع</th><th>الإيراد</th><th>التكلفة</th><th>الربح</th></tr></thead>
            <tbody>
              <tr
                v-for="p in projects"
                :key="p.id"
              >
                <td>{{ p.name }}</td>
                <td>{{ formatMoney(p.revenue) }}</td>
                <td>{{ formatMoney(p.costs) }}</td>
                <td>{{ formatMoney(p.profit) }}</td>
              </tr>
              <tr v-if="!projects.length">
                <td
                  colspan="4"
                  class="inv-empty"
                >
                  لا توجد مشاريع لها حركة في الفترة
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div
      v-else
      class="inv-dash"
    >
      <OverviewColumnChart
        title="أعمار الديون"
        subtitle="المستحق حتى نهاية الفترة حسب أيام التأخير"
        :categories="BUCKET_TITLES"
        :series="agingSeries"
        empty-text="لا توجد مبالغ مستحقة على العملاء أو للموردين."
      />
      <div class="inv-card inv-card--table">
        <div class="inv-table-scroll">
          <table class="inv-table">
            <thead><tr><th>أيام التأخير</th><th>على العملاء</th><th>للموردين</th></tr></thead>
            <tbody>
              <tr
                v-for="(title, i) in BUCKET_TITLES"
                :key="title"
              >
                <td>{{ title }}</td>
                <td>{{ formatMoney(receivable[i]) }}</td>
                <td>{{ formatMoney(Number(aging.payable[buckets[i]])) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped lang="scss">
@use "@styles/reports-hub";

.inv-bars div.inv-bars__col { cursor: default; }
</style>
