<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import VueApexCharts from 'vue3-apexcharts'
import { useTheme } from 'vuetify'
import PeriodFilter from '@/components/PeriodFilter.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import PmNameCell from '@/components/work/PmNameCell.vue'
import PmPager from '@/components/work/PmPager.vue'
import PmRowActions from '@/components/work/PmRowActions.vue'
import PmTableToolbar from '@/components/work/PmTableToolbar.vue'
import { PROJECT_STATUS, TASK_STATUS, formatAmount, formatNumber, openRow } from '@/components/work/projectStatus'
import { brandPalette } from '@/utils/brandContrast'
import { formatDate } from '@/utils/date'

const props = defineProps<{
  filters: { project_id: number | null; status: string; from: string; to: string }
  projectOptions: { id: number; name: string }[]
  progress: { id: number; code: string; name: string; status: string; progress: number; late: boolean; client: string | null; end_date: string | null }[]
  costs: { id: number; name: string; currency: string | null; contract: number | null; actual: number | null; estimate?: number | null; remaining?: number | null }[] | null
  showEstimate?: boolean
  taskStatus: Record<string, number> | null
  resources: { name: string; count: number }[] | null
  monthly: { month: string; count: number }[] | null
}>()

const theme = useTheme()
const palette = computed(() => brandPalette(theme.current.value.dark))
const colors = computed(() => theme.current.value.colors as Record<string, string>)
const f = reactive({ ...props.filters })
const statusItems = [{ title: 'كل الحالات', value: '' }, ...Object.entries(PROJECT_STATUS).map(([value, s]) => ({ title: s.title, value }))]

const loading = ref(false)

function apply() {
  router.get('/projects/reports', { project_id: f.project_id || undefined, status: f.status || undefined, from: f.from || undefined, to: f.to || undefined }, { preserveState: true, preserveScroll: true, onStart: () => { loading.value = true }, onFinish: () => { loading.value = false } })
}

const bar = (categories: string[], palette: string[], suffix = '') => ({
  chart: { toolbar: { show: false } },
  colors: palette,
  plotOptions: { bar: { horizontal: true, borderRadius: 3 } },
  dataLabels: { enabled: true, style: { fontSize: '13px' }, formatter: (v: number) => `${formatNumber(v)}${suffix}` },
  xaxis: { categories, labels: { formatter: (v: number) => (Number.isFinite(Number(v)) ? formatNumber(Number(v)) : v) } },
  tooltip: { y: { formatter: (v: number) => `${formatNumber(v)}${suffix}` } },
  legend: { position: 'bottom', fontSize: '14px', showForSingleSeries: true },
})
// توزيع المشاريع على نطاقات الإنجاز: ارتفاع ثابت مهما زاد العدد
const RANGES: [string, number][] = [['0%', 0], ['1-25%', 25], ['26-50%', 50], ['51-75%', 75], ['76-99%', 99], ['100%', 100]]
const rangeCounts = computed(() => RANGES.map(([, max], i) => props.progress.filter(p => p.progress <= max && (i === 0 || p.progress > RANGES[i - 1][1])).length))
const statusKeys = computed(() => Object.keys(PROJECT_STATUS).filter(k => props.progress.some(p => p.status === k)))
const statusSeries = computed(() => statusKeys.value.map(k => props.progress.filter(p => p.status === k).length))

// أعداد صغيرة: علامة لكل رقم صحيح، وإلا تتكرر 0,0,1,1
const resourceOptions = computed(() => {
  const o = bar((props.resources || []).map(r => r.name), [palette.value[1]])

  return { ...o, xaxis: { ...o.xaxis, tickAmount: Math.min(5, Math.max(1, ...(props.resources || []).map(r => r.count))) } }
})

const barHeight = (rows: number, per = 34) => Math.max(220, rows * per + 80)

// المتأخرة أولاً، وترقيم الصفوف في المتصفح لأن الرسوم تحتاج كل المشاريع
const page = ref(1)
const perPage = ref(15)
const sorted = computed(() => [...props.progress].sort((a, b) => Number(b.late) - Number(a.late)))
const lastPage = computed(() => Math.max(1, Math.ceil(sorted.value.length / perPage.value)))
const current = computed(() => Math.min(page.value, lastPage.value))
const pageItems = computed(() => sorted.value.slice((current.value - 1) * perPage.value, current.value * perPage.value))
const lateCount = computed(() => props.progress.filter(p => p.late).length)
const costById = computed(() => new Map((props.costs || []).map(c => [c.id, c])))

function setPerPage(n: number) {
  perPage.value = n
  page.value = 1
}

// الرسم يعرض أعلى 8 مشاريع تكلفة؛ الباقي في جدول المشاريع
const topCosts = computed(() => (props.costs || []).filter(c => c.estimate || c.actual)
  .sort((a, b) => Math.max(b.actual ?? 0, b.estimate ?? 0) - Math.max(a.actual ?? 0, a.estimate ?? 0))
  .slice(0, 8))
const costSeries = computed(() => {
  const series: { name: string; data: (number | null)[] }[] = []
  if (props.showEstimate)
    series.push({ name: 'التكلفة التقديرية', data: topCosts.value.map(c => c.estimate ?? null) })
  if (topCosts.value.some(c => c.actual !== null))
    series.push({ name: 'الفعلي', data: topCosts.value.map(c => c.actual ?? 0) })

  return series
})

const taskKeys = computed(() => Object.keys(TASK_STATUS).filter(k => props.taskStatus?.[k]))
const taskOptions = computed(() => ({
  labels: taskKeys.value.map(k => TASK_STATUS[k].title),
  colors: taskKeys.value.map(k => colors.value[TASK_STATUS[k].color]),
  legend: { position: 'bottom', fontSize: '14px', formatter: (name: string, o: { seriesIndex: number }) => `${name}: ${props.taskStatus?.[taskKeys.value[o.seriesIndex]]}` },
  stroke: { width: 0 },
}))

const tab = ref('overview')
const tabs = computed(() => [
  { key: 'overview', title: 'نظرة عامة', show: true },
  { key: 'projects', title: 'تقدم المشاريع', show: true },
  { key: 'costs', title: 'التكاليف', show: !!props.costs },
  { key: 'tasks', title: 'المهام والموارد', show: !!props.taskStatus },
].filter(t => t.show))

const countOf = (status: string) => props.progress.filter(p => p.status === status).length
const kpis = computed(() => [
  { title: 'إجمالي المشاريع', value: props.progress.length, icon: 'tabler-briefcase' },
  { title: 'قيد التنفيذ', value: countOf('in_progress'), icon: 'tabler-progress' },
  { title: 'مكتملة', value: countOf('completed'), icon: 'tabler-circle-check' },
  { title: 'متأخرة', value: lateCount.value, icon: 'tabler-alert-triangle' },
])

// قيمة العقود لمن يرى المبالغ وبعملة واحدة فقط؛ غير ذلك متوسط الإنجاز
const hero = computed(() => {
  const valued = (props.costs || []).filter(c => c.contract !== null)
  if (valued.length && new Set(valued.map(c => c.currency)).size === 1)
    return { icon: 'tabler-report-money', title: 'قيمة العقود / الميزانيات', value: formatNumber(valued.reduce((sum, c) => sum + Number(c.contract), 0)), unit: valued[0].currency || '', tab: 'costs' }

  const active = props.progress.filter(p => p.status !== 'cancelled')

  return { icon: 'tabler-chart-line', title: 'متوسط الإنجاز', value: active.length ? String(Math.round(active.reduce((sum, p) => sum + p.progress, 0) / active.length)) : '—', unit: active.length ? '%' : '', tab: 'projects' }
})

const topRunning = computed(() => props.progress.filter(p => p.status === 'in_progress').sort((a, b) => b.progress - a.progress).slice(0, 5))
const latest = computed(() => [...props.progress].sort((a, b) => b.id - a.id).slice(0, 6))

const monthLabel = (m: string) => new Date(`${m}-01T00:00:00`).toLocaleDateString('ar-EG', { month: 'long' })
const ranges = computed(() => RANGES.map(([label], i) => ({ label, value: rangeCounts.value[i] })))
const bars = computed(() => props.monthly?.map(m => ({ label: monthLabel(m.month), value: m.count })) ?? ranges.value)
const barSize = (value: number, all: { value: number }[]) => ({ height: `${Math.max(4, value / Math.max(1, ...all.map(b => b.value)) * 100)}%` })

const donutStyle = computed(() => {
  let acc = 0
  const parts = statusSeries.value.map((count, i) => {
    const from = acc
    acc += count / props.progress.length * 100

    return `${palette.value[i]} ${from}% ${acc}%`
  })

  return { background: parts.length ? `conic-gradient(${parts.join(',')})` : 'var(--inv-border)' }
})

const pillOf = (p: { status: string; late: boolean }) => p.late || p.status === 'cancelled' ? 'out' : p.status === 'completed' ? 'in' : 'neutral'

const reportLinks = computed(() => [
  ...tabs.value.filter(t => t.key !== 'overview').map(t => ({ title: `تقرير ${t.title}`, go: () => { tab.value = t.key } })),
  { title: 'مراحل المشاريع', go: () => router.visit('/projects/phases?tab=phases') },
  { title: 'المخطط الزمني', go: () => router.visit('/projects/phases?tab=gantt') },
])

function setPeriod(from: string, to: string) {
  f.from = from
  f.to = to
  apply()
}

function filterStatus(status: string) {
  f.status = f.status === status ? '' : status
  apply()
}
</script>

<template>
  <Head title="تقارير المشاريع" />
  <div class="index-page-layout inv-reports-page inv-ui" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader variant="gradient" title="تقارير المشاريع" icon="tabler-report-analytics">
        <template #actions>
          <PeriodFilter :from="f.from" :to="f.to" @apply="setPeriod" />
        </template>
      </AppPageHeader>
    </div>

    <div class="d-flex flex-wrap align-center justify-space-between gap-3 mb-4">
      <nav class="inv-tabs mb-0" aria-label="أقسام التقارير">
        <button v-for="t in tabs" :key="t.key" type="button" class="inv-tabs__tab" :class="{ 'inv-tabs__tab--active': tab === t.key }" :aria-current="tab === t.key ? 'page' : undefined" @click="tab = t.key">
          {{ t.title }}
        </button>
      </nav>
      <div class="d-flex flex-wrap gap-3 pm-filters">
        <VAutocomplete v-model="f.project_id" :items="projectOptions" item-title="name" item-value="id" placeholder="كل المشاريع" aria-label="المشروع" density="compact" variant="outlined" rounded="lg" clearable hide-details :loading="loading" @update:model-value="apply" />
        <VSelect v-model="f.status" :items="statusItems" aria-label="حالة المشروع" density="compact" variant="outlined" rounded="lg" hide-details :loading="loading" @update:model-value="apply" />
      </div>
    </div>

    <div v-if="tab === 'overview'" class="inv-dash">
      <section class="inv-kpis">
        <button type="button" class="inv-kpi inv-kpi--hero" @click="tab = hero.tab">
          <VIcon :icon="hero.icon" size="26" />
          <span class="inv-kpi__title">{{ hero.title }}</span>
          <span class="inv-kpi__value">{{ hero.value }} <small>{{ hero.unit }}</small></span>
        </button>
        <button v-for="k in kpis" :key="k.title" type="button" class="inv-kpi" @click="tab = 'projects'">
          <span class="inv-kpi__ico"><VIcon :icon="k.icon" size="22" /></span>
          <span class="inv-kpi__title">{{ k.title }}</span>
          <span class="inv-kpi__value">{{ k.value }}</span>
        </button>
      </section>

      <section class="inv-charts">
        <div class="inv-card">
          <h2 class="inv-card__title">أعلى المشاريع الجارية إنجازًا</h2>
          <ul class="inv-top">
            <li v-for="p in topRunning" :key="p.id">
              <button type="button" class="inv-top__row" @click="router.visit(`/projects/${p.id}`)">
                <span class="inv-top__img"><VIcon icon="tabler-briefcase" size="20" /></span>
                <span class="inv-top__name" :title="p.name">{{ p.name }}</span>
                <span class="inv-top__count">{{ p.progress }}%</span>
              </button>
            </li>
            <li v-if="!topRunning.length" class="inv-empty">لا توجد مشاريع قيد التنفيذ</li>
          </ul>
        </div>

        <div class="inv-card">
          <h2 class="inv-card__title">{{ monthly ? 'المهام المكتملة شهريًا' : 'توزيع المشاريع حسب الإنجاز' }}</h2>
          <div class="inv-bars">
            <div v-for="b in bars" :key="b.label" class="inv-bars__col">
              <span class="inv-bars__val">{{ b.value }}</span>
              <span class="inv-bars__bar" :style="barSize(b.value, bars)" />
              <span class="inv-bars__label">{{ b.label }}</span>
            </div>
          </div>
        </div>

        <div class="inv-card">
          <h2 class="inv-card__title">توزيع المشاريع حسب الحالة</h2>
          <div class="inv-donut-wrap">
            <div class="inv-donut" :style="donutStyle">
              <div class="inv-donut__hole"><strong>{{ progress.length }}</strong><small>مشروع</small></div>
            </div>
            <ul class="inv-legend">
              <li v-for="(k, i) in statusKeys" :key="k">
                <button type="button" :aria-pressed="f.status === k" @click="filterStatus(k)">
                  <span class="inv-legend__dot" :style="{ background: palette[i] }" />
                  <span class="inv-legend__name">{{ PROJECT_STATUS[k].title }}</span>
                  <span class="inv-legend__pct">{{ statusSeries[i] }}</span>
                </button>
              </li>
            </ul>
          </div>
        </div>
      </section>

      <section class="inv-lower">
        <div class="inv-card inv-card--table">
          <div class="inv-card__head">
            <h2 class="inv-card__title">أحدث المشاريع</h2>
            <button type="button" class="inv-link" @click="router.visit('/projects')">كل المشاريع</button>
          </div>
          <div class="inv-table-scroll">
            <table class="inv-table">
              <thead><tr><th>الكود</th><th>المشروع</th><th>العميل</th><th>الحالة</th><th>الإنجاز</th><th>التسليم</th></tr></thead>
              <tbody>
                <tr v-for="p in latest" :key="p.id" tabindex="0" @click="openRow($event, `/projects/${p.id}`)" @keyup.enter="openRow($event, `/projects/${p.id}`)">
                  <td>{{ p.code }}</td>
                  <td>{{ p.name }}</td>
                  <td>{{ p.client || '-' }}</td>
                  <td><span class="inv-pill" :class="`inv-pill--${pillOf(p)}`">{{ p.late ? 'متأخر' : PROJECT_STATUS[p.status]?.title || p.status }}</span></td>
                  <td>{{ p.progress }}%</td>
                  <td>{{ p.end_date ? formatDate(p.end_date) : '-' }}</td>
                </tr>
                <tr v-if="!latest.length"><td colspan="6" class="inv-empty">لا توجد مشاريع تطابق الفلاتر</td></tr>
              </tbody>
            </table>
          </div>
        </div>

        <aside class="inv-card">
          <h2 class="inv-card__title"><VIcon icon="tabler-star" size="18" class="inv-star" /> أهم التقارير</h2>
          <ul class="inv-reports-list">
            <li v-for="r in reportLinks" :key="r.title">
              <button type="button" @click="r.go()">
                <VIcon icon="tabler-file-text" size="18" />
                <span>{{ r.title }}</span>
                <VIcon icon="tabler-chevron-left" size="18" />
              </button>
            </li>
          </ul>
          <button type="button" class="inv-cta" @click="router.visit('/projects')">
            عرض جميع المشاريع <VIcon icon="tabler-arrow-left" size="18" />
          </button>
        </aside>
      </section>
    </div>

    <div v-else-if="tab === 'projects'" class="inv-dash">
      <div class="inv-card">
        <h2 class="inv-card__title">توزيع المشاريع حسب الإنجاز</h2>
        <div class="inv-bars">
          <div v-for="b in ranges" :key="b.label" class="inv-bars__col">
            <span class="inv-bars__val">{{ b.value }}</span>
            <span class="inv-bars__bar" :style="barSize(b.value, ranges)" />
            <bdi dir="ltr" class="inv-bars__label">{{ b.label }}</bdi>
          </div>
        </div>
      </div>
      <VCard class="glass-card data-table-card" variant="flat">
        <PmTableToolbar title="المشاريع" icon="tabler-briefcase">
          <VChip v-if="lateCount" size="small" color="error" variant="tonal">متأخرة: {{ lateCount }}</VChip>
        </PmTableToolbar>
        <template v-if="progress.length">
          <VTable hover class="text-no-wrap">
            <thead>
              <tr>
                <th>المشروع</th>
                <th>الحالة</th>
                <th>الإنجاز</th>
                <template v-if="costs">
                  <th v-if="showEstimate">التكلفة التقديرية</th>
                  <th>قيمة العقد / الميزانية</th>
                  <th>الفعلي</th>
                  <th v-if="showEstimate">الفرق</th>
                </template>
                <th class="text-center">إجراءات</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="p in pageItems" :key="p.id" class="cursor-pointer" @click="openRow($event, `/projects/${p.id}`)">
                <td><PmNameCell :name="p.name" icon="tabler-briefcase" :sub="`${p.code} — ${p.client || 'بدون عميل'}`" :href="`/projects/${p.id}`" /></td>
                <td>
                  <div class="d-flex gap-2">
                    <VChip size="small" variant="tonal" :color="PROJECT_STATUS[p.status]?.color" :prepend-icon="PROJECT_STATUS[p.status]?.icon">{{ PROJECT_STATUS[p.status]?.title || p.status }}</VChip>
                    <VChip v-if="p.late" size="small" color="error" variant="tonal" prepend-icon="tabler-alert-triangle">متأخر</VChip>
                  </div>
                </td>
                <td>
                  <div class="d-flex align-center gap-2" style="min-inline-size: 140px;">
                    <VProgressLinear :model-value="p.progress" :color="p.late ? 'error' : 'primary'" height="6" rounded :aria-label="`إنجاز ${p.name}`" />
                    <bdi dir="ltr" class="ds-number">{{ p.progress }}%</bdi>
                  </div>
                </td>
                <template v-if="costs">
                  <td v-if="showEstimate">
                    <span v-if="costById.get(p.id)?.estimate == null" class="text-medium-emphasis">لم تُحدد</span>
                    <bdi v-else dir="ltr">{{ formatAmount(costById.get(p.id)!.estimate, costById.get(p.id)!.currency) }}</bdi>
                  </td>
                  <td><bdi dir="ltr">{{ formatAmount(costById.get(p.id)?.contract, costById.get(p.id)?.currency) }}</bdi></td>
                  <td><bdi dir="ltr">{{ formatAmount(costById.get(p.id)?.actual, costById.get(p.id)?.currency) }}</bdi></td>
                  <td v-if="showEstimate" :class="{ 'text-error': (costById.get(p.id)?.remaining ?? 0) < 0 }">
                    <bdi dir="ltr">{{ formatAmount(costById.get(p.id)?.remaining, costById.get(p.id)?.currency) }}</bdi>
                  </td>
                </template>
                <td class="text-center">
                  <PmRowActions :name="p.name" :view="`/projects/${p.id}`" />
                </td>
              </tr>
            </tbody>
          </VTable>
          <PmPager :page="current" :last-page="lastPage" :per-page="perPage" :total="progress.length" @page="page = $event" @per-page="setPerPage" />
        </template>
        <DsEmptyState v-else icon="tabler-filter-off" title="لا توجد مشاريع تطابق الفلاتر" description="امسح فلتر المشروع أو اختر كل الحالات." />
      </VCard>
    </div>

    <div v-else-if="tab === 'costs'" class="inv-card">
      <h2 class="inv-card__title">{{ showEstimate ? 'التكلفة: التقديرية والفعلي (أعلى 8 مشاريع)' : 'التكلفة الفعلية (أعلى 8 مشاريع)' }}</h2>
      <div v-if="topCosts.length" dir="ltr">
        <VueApexCharts type="bar" :height="barHeight(topCosts.length, 56)" :options="bar(topCosts.map(c => (c.currency ? `${c.name} (${c.currency})` : c.name)), [palette[4], palette[1]])" :series="costSeries" />
      </div>
      <DsEmptyState v-else icon="tabler-report-money" title="لا توجد تكاليف مسجلة" description="تظهر بعد تسجيل مصروفات أو تكلفة تقديرية للمشاريع." />
    </div>

    <div v-else class="inv-lower">
      <div v-if="resources" class="inv-card">
        <h2 class="inv-card__title">توزيع الموارد: المهام المفتوحة لكل مسؤول</h2>
        <div v-if="resources.length" dir="ltr"><VueApexCharts
          type="bar"
          :height="barHeight(resources.length)"
          :options="resourceOptions"
          :series="[{ name: 'مهام مفتوحة', data: resources.map(r => r.count) }]"
        /></div>
        <DsEmptyState v-else icon="tabler-mood-check" title="لا توجد مهام مفتوحة" description="كل المهام مكتملة أو لم تُضف مهام بعد." />
      </div>
      <div class="inv-card">
        <h2 class="inv-card__title">حالة المهام</h2>
        <div v-if="taskKeys.length" dir="ltr"><VueApexCharts
          type="donut"
          height="300"
          :options="taskOptions"
          :series="taskKeys.map(k => taskStatus![k])"
        /></div>
        <DsEmptyState v-else icon="tabler-checklist" title="لا توجد مهام" description="تظهر عند إضافة مهام للمشاريع المحددة." />
      </div>
    </div>
  </div>
</template>

<style scoped lang="scss">
@use "@styles/reports-hub";

.pm-filters { display: grid !important; grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr)); width: min(480px, 100%); }
.inv-bars div.inv-bars__col { cursor: default; }
</style>
