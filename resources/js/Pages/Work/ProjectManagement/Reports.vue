<script setup lang="ts">
import PmProjectActions from '@/components/work/PmProjectActions.vue'
import { computed, reactive, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import VueApexCharts from 'vue3-apexcharts'
import { useTheme } from 'vuetify'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import PmPager from '@/components/work/PmPager.vue'
import { PROJECT_STATUS, TASK_STATUS, formatAmount, formatNumber, openRow } from '@/components/work/projectStatus'

const props = defineProps<{
  projectCan?: { edit: boolean; delete: boolean }
  filters: { project_id: number | null; status: string }
  projectOptions: { id: number; name: string }[]
  progress: { id: number; code: string; name: string; status: string; progress: number; late: boolean }[]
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
  router.get('/work/pm/reports', { project_id: f.project_id || undefined, status: f.status || undefined }, { preserveState: true, preserveScroll: true, onStart: () => { loading.value = true }, onFinish: () => { loading.value = false } })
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
// محور النسبة ثابت من 0 إلى 100، وإلا يتكرر 0,0,1,1 لما كل المشاريع 0%
const progressOptions = computed(() => {
  const o = bar(topProgress.value.map(p => p.name), [colors.value.primary], '%')

  return { ...o, xaxis: { ...o.xaxis, max: 100, tickAmount: 5 } }
})

const barHeight =(rows: number, per = 34) => Math.max(220, rows * per + 80)

// ترقيم الجدولين في المتصفح لأن الرسوم تحتاج كل الصفوف
function pager<T>(rows: () => T[]) {
  const page = ref(1)
  const perPage = ref(15)
  const lastPage = computed(() => Math.max(1, Math.ceil(rows().length / perPage.value)))
  const current = computed(() => Math.min(page.value, lastPage.value))
  const data = computed(() => rows().slice((current.value - 1) * perPage.value, current.value * perPage.value))

  return reactive({ page: current, perPage, lastPage, data, total: computed(() => rows().length), go: (p: number) => { page.value = p }, size: (n: number) => { perPage.value = n; page.value = 1 } })
}
const progressPage = pager(() => props.progress)
const costsPage = pager(() => props.costs || [])

// الرسم يعرض أول 20 مشروعاً، والجدول يعرض الكل على صفحات
const topProgress = computed(() => props.progress.slice(0, 20))
const topCosts = computed(() => (props.costs || []).filter(c => c.estimate || c.actual).slice(0, 20))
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
      <VCol cols="12">
        <VCard title="تقدم المشاريع">
          <template v-if="progress.length">
            <VCardText>
              <div dir="ltr">
                <VueApexCharts
                  type="bar"
                  :height="barHeight(topProgress.length)"
                  :options="progressOptions"
                  :series="[{ name: 'الإنجاز %', data: topProgress.map(p => p.progress) }]"
                />
              </div>
            </VCardText>
            <VTable v-mobile-cards>
              <thead><tr><th>المشروع</th><th>الحالة</th><th>الإنجاز</th><th>متأخر</th><th>الإجراءات</th></tr></thead>
              <tbody>
                <tr v-for="p in progressPage.data" :key="p.id" class="cursor-pointer" @click="openRow($event, `/work/projects/${p.id}`)">
                  <td><Link :href="`/work/projects/${p.id}`" class="font-weight-medium">{{ p.code }} — {{ p.name }}</Link></td>
                  <td>
                    <VChip size="small" variant="tonal" :color="PROJECT_STATUS[p.status]?.color" :prepend-icon="PROJECT_STATUS[p.status]?.icon">
                      {{ PROJECT_STATUS[p.status]?.title || p.status }}
                    </VChip>
                  </td>
                  <td class="ds-number">{{ p.progress }}%</td>
                  <td>
                    <span class="d-inline-flex align-center gap-1" :class="{ 'text-error': p.late }">
                      <VIcon :icon="p.late ? 'tabler-alert-triangle' : 'tabler-minus'" size="16" />
                      {{ p.late ? 'متأخر' : 'لا' }}
                    </span>
                  </td>
                  <td class="text-no-wrap"><PmProjectActions :id="p.id" :name="p.name" :can="projectCan" /></td>
                </tr>
              </tbody>
            </VTable>
            <PmPager :page="progressPage.page" :last-page="progressPage.lastPage" :per-page="progressPage.perPage" :total="progressPage.total" @page="progressPage.go" @per-page="progressPage.size" />
          </template>
          <DsEmptyState v-else icon="tabler-filter-off" title="لا توجد مشاريع تطابق الفلاتر" description="امسح فلتر المشروع أو اختر كل الحالات." />
        </VCard>
      </VCol>

      <VCol v-if="costs" cols="12">
        <VCard title="التكلفة: التقديرية وقيمة العقد والفعلي">
          <template v-if="costs.length">
            <VCardText v-if="topCosts.length">
              <div dir="ltr">
                <VueApexCharts type="bar" :height="barHeight(topCosts.length, 56)" :options="bar(topCosts.map(c => (c.currency ? `${c.name} (${c.currency})` : c.name)), [colors.primary, colors.warning])" :series="costSeries" />
              </div>
            </VCardText>
            <VTable v-mobile-cards>
              <thead><tr><th>المشروع</th><th v-if="showEstimate">التكلفة التقديرية</th><th>قيمة العقد / الميزانية</th><th>الفعلي</th><th v-if="showEstimate">الفرق</th><th>الإجراءات</th></tr></thead>
              <tbody>
                <tr v-for="c in costsPage.data" :key="c.id" class="cursor-pointer" @click="openRow($event, `/work/projects/${c.id}`)">
                  <td><Link :href="`/work/projects/${c.id}`" class="font-weight-medium">{{ c.name }}</Link></td>
                  <td v-if="showEstimate" class="ds-currency text-no-wrap">
                    <span v-if="c.estimate === null" class="text-medium-emphasis">لم تُحدد</span>
                    <bdi v-else dir="ltr">{{ formatAmount(c.estimate ?? null, c.currency) }}</bdi>
                  </td>
                  <td class="ds-currency text-no-wrap"><bdi dir="ltr">{{ formatAmount(c.contract, c.currency) }}</bdi></td>
                  <td class="ds-currency text-no-wrap"><bdi dir="ltr">{{ formatAmount(c.actual, c.currency) }}</bdi></td>
                  <td v-if="showEstimate" class="ds-currency text-no-wrap" :class="{ 'text-error': (c.remaining ?? 0) < 0 }">
                    <VIcon v-if="(c.remaining ?? 0) < 0" icon="tabler-alert-triangle" size="16" aria-label="تجاوز" />
                    <bdi dir="ltr">{{ formatAmount(c.remaining ?? null, c.currency) }}</bdi>
                  </td>
                  <td class="text-no-wrap"><PmProjectActions :id="c.id" :name="c.name" :can="projectCan" /></td>
                </tr>
              </tbody>
            </VTable>
            <PmPager :page="costsPage.page" :last-page="costsPage.lastPage" :per-page="costsPage.perPage" :total="costsPage.total" @page="costsPage.go" @per-page="costsPage.size" />
          </template>
          <DsEmptyState v-else icon="tabler-report-money" title="لا توجد بيانات تكلفة" description="امسح فلتر المشروع أو اختر كل الحالات." />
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
              :options="bar(resources.map(r => r.name), [colors.primary])"
              :series="[{ name: 'مهام مفتوحة', data: resources.map(r => r.count) }]"
            /></div>
            <DsEmptyState v-else icon="tabler-mood-check" title="لا توجد مهام مفتوحة" description="كل المهام مكتملة أو لم تُضف مهام بعد." />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
