<script setup lang="ts">
import PmProjectCard from '@/components/work/PmProjectCard.vue'
import { computed, reactive, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import VueApexCharts from 'vue3-apexcharts'
import { useTheme } from 'vuetify'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import PmPager from '@/components/work/PmPager.vue'
import { PROJECT_STATUS, TASK_STATUS, formatAmount, formatNumber } from '@/components/work/projectStatus'

const props = defineProps<{
  filters: { project_id: number | null; status: string }
  projectOptions: { id: number; name: string }[]
  progress: { id: number; code: string; name: string; status: string; progress: number; late: boolean; client: string | null }[]
  costs: { id: number; name: string; currency: string | null; contract: number | null; actual: number | null; estimate?: number | null; remaining?: number | null }[] | null
  showEstimate?: boolean
  taskStatus: Record<string, number> | null
  resources: { name: string; count: number }[] | null
}>()

const theme = useTheme()
const colors = computed(() => theme.current.value.colors as Record<string, string>)
const f = reactive({ ...props.filters })
const statusItems = [{ title: 'كل الحالات', value: '' }, ...Object.entries(PROJECT_STATUS).map(([value, s]) => ({ title: s.title, value }))]

const loading = ref(false)

function apply() {
  router.get('/projects/reports', { project_id: f.project_id || undefined, status: f.status || undefined }, { preserveState: true, preserveScroll: true, onStart: () => { loading.value = true }, onFinish: () => { loading.value = false } })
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
const rangeOptions = computed(() => ({
  chart: { toolbar: { show: false } },
  colors: [colors.value.primary],
  plotOptions: { bar: { borderRadius: 4, columnWidth: '45%' } },
  dataLabels: { enabled: true, style: { fontSize: '14px' } },
  xaxis: { categories: RANGES.map(([label]) => label) },
  yaxis: { forceNiceScale: true, labels: { formatter: (v: number) => String(Math.round(v)) } },
}))

const statusKeys = computed(() => Object.keys(PROJECT_STATUS).filter(k => props.progress.some(p => p.status === k)))
const statusSeries = computed(() => statusKeys.value.map(k => props.progress.filter(p => p.status === k).length))

// أعداد صغيرة: علامة لكل رقم صحيح، وإلا تتكرر 0,0,1,1
const resourceOptions = computed(() => {
  const o = bar((props.resources || []).map(r => r.name), [colors.value.primary])

  return { ...o, xaxis: { ...o.xaxis, tickAmount: Math.min(5, Math.max(1, ...(props.resources || []).map(r => r.count))) } }
})

const barHeight = (rows: number, per = 34) => Math.max(220, rows * per + 80)

// المتأخرة أولاً، وترقيم البطاقات في المتصفح لأن الرسوم تحتاج كل المشاريع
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

// الرسم يعرض أعلى 8 مشاريع تكلفة؛ الباقي في بطاقاتها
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
</script>

<template>
  <Head title="تقارير المشاريع" />
  <div class="page-content-theme" dir="rtl">
    <AppPageHeader title="تقارير المشاريع" icon="tabler-report-analytics" />

    <VRow dense class="mb-4">
      <VCol cols="12" sm="6" md="4">
        <VAutocomplete v-model="f.project_id" :items="projectOptions" item-title="name" item-value="id" label="المشروع" clearable hide-details :loading="loading" @update:model-value="apply" />
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VSelect v-model="f.status" :items="statusItems" label="حالة المشروع" hide-details :loading="loading" @update:model-value="apply" />
      </VCol>
    </VRow>

    <VRow>
      <template v-if="progress.length">
        <VCol cols="12" md="5">
          <VCard title="حالة المشاريع" class="h-100">
            <VCardText>
              <div dir="ltr">
                <VueApexCharts
                  type="donut"
                  height="260"
                  :options="{ labels: statusKeys.map(k => PROJECT_STATUS[k].title), colors: statusKeys.map(k => colors[PROJECT_STATUS[k].color]), legend: { position: 'bottom', fontSize: '14px', formatter: (name: string, o: { seriesIndex: number }) => `${name}: ${statusSeries[o.seriesIndex]}` }, stroke: { width: 0 } }"
                  :series="statusSeries"
                />
              </div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="12" md="7">
          <VCard title="توزيع المشاريع حسب الإنجاز" class="h-100">
            <VCardText>
              <div dir="ltr">
                <VueApexCharts type="bar" height="260" :options="rangeOptions" :series="[{ name: 'مشاريع', data: rangeCounts }]" />
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </template>

      <VCol cols="12">
        <VCard title="المشاريع">
          <template v-if="lateCount" #append>
            <VChip color="error" variant="tonal" prepend-icon="tabler-alert-triangle">متأخرة: {{ lateCount }}</VChip>
          </template>
          <template v-if="progress.length">
            <VCardText>
              <VRow dense>
                <VCol v-for="p in pageItems" :key="p.id" cols="12" sm="6" lg="4">
                  <PmProjectCard :project="p">
                    <div v-if="costById.get(p.id)" class="text-body-2">
                      <div v-if="showEstimate" class="d-flex justify-space-between gap-2">
                        <span class="text-medium-emphasis">التكلفة التقديرية</span>
                        <span v-if="costById.get(p.id)!.estimate === null" class="text-medium-emphasis">لم تُحدد</span>
                        <bdi v-else dir="ltr">{{ formatAmount(costById.get(p.id)!.estimate, costById.get(p.id)!.currency) }}</bdi>
                      </div>
                      <div class="d-flex justify-space-between gap-2">
                        <span class="text-medium-emphasis">قيمة العقد / الميزانية</span>
                        <bdi dir="ltr">{{ formatAmount(costById.get(p.id)!.contract, costById.get(p.id)!.currency) }}</bdi>
                      </div>
                      <div class="d-flex justify-space-between gap-2">
                        <span class="text-medium-emphasis">الفعلي</span>
                        <bdi dir="ltr">{{ formatAmount(costById.get(p.id)!.actual, costById.get(p.id)!.currency) }}</bdi>
                      </div>
                      <div v-if="showEstimate" class="d-flex justify-space-between gap-2" :class="{ 'text-error': (costById.get(p.id)!.remaining ?? 0) < 0 }">
                        <span>{{ (costById.get(p.id)!.remaining ?? 0) < 0 ? 'تجاوز' : 'الفرق' }}</span>
                        <bdi dir="ltr">{{ formatAmount(costById.get(p.id)!.remaining, costById.get(p.id)!.currency) }}</bdi>
                      </div>
                    </div>
                  </PmProjectCard>
                </VCol>
              </VRow>
            </VCardText>
            <PmPager :page="current" :last-page="lastPage" :per-page="perPage" :total="progress.length" @page="page = $event" @per-page="setPerPage" />
          </template>
          <DsEmptyState v-else icon="tabler-filter-off" title="لا توجد مشاريع تطابق الفلاتر" description="امسح فلتر المشروع أو اختر كل الحالات." />
        </VCard>
      </VCol>

      <VCol v-if="costs && topCosts.length" cols="12">
        <VCard :title="showEstimate ? 'التكلفة: التقديرية والفعلي (أعلى 8 مشاريع)' : 'التكلفة الفعلية (أعلى 8 مشاريع)'">
          <VCardText>
            <div dir="ltr">
              <VueApexCharts type="bar" :height="barHeight(topCosts.length, 56)" :options="bar(topCosts.map(c => (c.currency ? `${c.name} (${c.currency})` : c.name)), [colors.primary, colors.warning])" :series="costSeries" />
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol v-if="taskStatus" cols="12" md="5">
        <VCard title="حالة المهام" class="h-100">
          <VCardText>
            <div v-if="taskKeys.length" dir="ltr"><VueApexCharts
              type="donut"
              height="300"
              :options="{ labels: taskKeys.map(k => TASK_STATUS[k].title), colors: taskKeys.map(k => colors[TASK_STATUS[k].color]), legend: { position: 'bottom', fontSize: '14px', formatter: (name: string, o: { seriesIndex: number }) => `${name}: ${taskStatus![taskKeys[o.seriesIndex]]}` }, stroke: { width: 0 } }"
              :series="taskKeys.map(k => taskStatus![k])"
            /></div>
            <DsEmptyState v-else icon="tabler-checklist" title="لا توجد مهام" description="تظهر عند إضافة مهام للمشاريع المحددة." />
          </VCardText>
        </VCard>
      </VCol>
      <VCol v-if="resources" cols="12" md="7">
        <VCard title="توزيع الموارد: المهام المفتوحة لكل مسؤول" class="h-100">
          <VCardText>
            <div v-if="resources.length" dir="ltr"><VueApexCharts
              type="bar"
              :height="barHeight(resources.length)"
              :options="resourceOptions"
              :series="[{ name: 'مهام مفتوحة', data: resources.map(r => r.count) }]"
            /></div>
            <DsEmptyState v-else icon="tabler-mood-check" title="لا توجد مهام مفتوحة" description="كل المهام مكتملة أو لم تُضف مهام بعد." />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
