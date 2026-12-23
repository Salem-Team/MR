<script setup lang="ts">
import PmProjectActions from '@/components/work/PmProjectActions.vue'
import { computed } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import VueApexCharts from 'vue3-apexcharts'
import { useTheme } from 'vuetify'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { PROJECT_STATUS, formatNumber } from '@/components/work/projectStatus'
import { formatDate } from '@/utils/date'

const props = defineProps<{
  projectCan?: { edit: boolean; delete: boolean }
  kpis: { total: number; design: number; execution: number; completed: number; late: number }
  statusCounts: Record<string, number>
  performance: { avg_progress: number | null; tasks_total: number | null; tasks_completed: number | null; tasks_overdue: number | null }
  monthly: { month: string; count: number }[] | null
  lateProjects: { id: number; code: string; name: string; client: string | null; end_date: string; progress: number }[]
  canCreate?: boolean
}>()

const theme = useTheme()

const cards = computed(() => [
  { title: 'إجمالي المشاريع', value: props.kpis.total, icon: 'tabler-briefcase', color: 'primary', href: '/work/projects' },
  { title: 'قيد التصميم / التخطيط', value: props.kpis.design, icon: 'tabler-ruler-measure', color: 'info', href: '/work/pm/reports?status=planning' },
  { title: 'قيد التنفيذ', value: props.kpis.execution, icon: 'tabler-tools', color: 'warning', href: '/work/pm/reports?status=in_progress' },
  { title: 'مكتملة', value: props.kpis.completed, icon: 'tabler-circle-check', color: 'success', href: '/work/pm/reports?status=completed' },
  { title: 'متأخرة', value: props.kpis.late, icon: 'tabler-alert-triangle', color: 'error', href: '#late-projects' },
])

const figures = computed(() => {
  const p = props.performance
  const list = [
    { title: 'متوسط الإنجاز', value: p.avg_progress === null ? '—' : `${p.avg_progress}%` },
    { title: 'نسبة المشاريع المتأخرة', value: props.kpis.total ? `${Math.round(props.kpis.late / props.kpis.total * 100)}%` : '—' },
  ]
  if (p.tasks_total !== null) {
    list.push(
      { title: 'المهام المنجزة', value: `${p.tasks_completed} / ${p.tasks_total}` },
      { title: 'مهام متأخرة', value: String(p.tasks_overdue) },
    )
  }

  return list
})

const statusKeys = computed(() => Object.keys(PROJECT_STATUS).filter(k => props.statusCounts[k]))
const donutSeries = computed(() => statusKeys.value.map(k => props.statusCounts[k]))
const donutOptions = computed(() => ({
  labels: statusKeys.value.map(k => PROJECT_STATUS[k].title),
  colors: statusKeys.value.map(k => (theme.current.value.colors as Record<string, string>)[PROJECT_STATUS[k].color]),
  legend: { position: 'bottom', fontSize: '14px', formatter: (name: string, o: { seriesIndex: number; w: { globals: { series: number[] } } }) => `${name}: ${o.w.globals.series[o.seriesIndex]}` },
  stroke: { width: 0 },
}))

const hasMonthly = computed(() => !!props.monthly?.some(m => m.count))
const monthlyOptions = computed(() => ({
  chart: { toolbar: { show: false } },
  colors: [theme.current.value.colors.primary],
  xaxis: { categories: (props.monthly || []).map(m => m.month) },
  yaxis: { labels: { formatter: (v: number) => String(Math.round(v)) } },
  dataLabels: { enabled: true, style: { fontSize: '14px' } },
  plotOptions: { bar: { borderRadius: 4, columnWidth: '45%' } },
}))
</script>

<template>
  <Head title="نظرة عامة على المشاريع" />
  <div class="page-content-theme" dir="rtl">
    <AppPageHeader title="نظرة عامة على المشاريع" icon="tabler-layout-dashboard">
      <template v-if="canCreate" #actions>
        <VBtn href="/work/projects/create" prepend-icon="tabler-plus" min-height="44">مشروع جديد</VBtn>
      </template>
    </AppPageHeader>

    <VRow class="mb-2">
      <VCol v-for="c in cards" :key="c.title" cols="6" sm="4" lg="">
        <VCard class="h-100" :href="c.href.startsWith('#') ? c.href : undefined" @click="c.href.startsWith('#') || router.visit(c.href)">
          <VCardText class="d-flex align-center justify-space-between gap-2">
            <div>
              <div class="text-body-2 text-medium-emphasis">{{ c.title }}</div>
              <div class="text-h5 ds-number">{{ formatNumber(c.value) }}</div>
            </div>
            <VIcon :icon="c.icon" :color="c.color" size="26" class="d-none d-md-inline-flex" />
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VRow>
      <VCol cols="12" md="5">
        <VCard class="h-100" title="حالة المشاريع">
          <VCardText>
            <div v-if="donutSeries.length" dir="ltr">
              <VueApexCharts type="donut" height="300" :options="donutOptions" :series="donutSeries" />
            </div>
            <DsEmptyState v-else icon="tabler-chart-donut" title="لا توجد مشاريع بعد" description="يظهر توزيع الحالات بعد فتح أول مشروع من توقيع عقد أو إضافته من قائمة المشاريع." />
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" md="7">
        <VCard class="h-100" title="المهام المنجزة شهرياً">
          <VCardText>
            <div v-if="hasMonthly" dir="ltr">
              <VueApexCharts type="bar" height="300" :options="monthlyOptions" :series="[{ name: 'مهام منجزة', data: (monthly || []).map(m => m.count) }]" />
            </div>
            <DsEmptyState v-else icon="tabler-chart-bar" title="لا توجد مهام منجزة خلال آخر 6 أشهر" description="يظهر الرسم عند إكمال المهام من لوحة المهام." />
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="5">
        <VCard class="h-100" title="مؤشرات الأداء">
          <VList>
            <VListItem v-for="f in figures" :key="f.title" :title="f.title">
              <template #append>
                <bdi dir="ltr" class="text-h6 ds-number">{{ f.value }}</bdi>
              </template>
            </VListItem>
          </VList>
        </VCard>
      </VCol>
      <VCol cols="12" md="7">
        <VCard id="late-projects" class="h-100" title="المشاريع المتأخرة">
          <VList v-if="lateProjects.length" lines="two">
            <VListItem v-for="p in lateProjects" :key="p.id" :title="p.name" :subtitle="`${p.code} — ${p.client || 'بدون عميل'} — انتهى ${formatDate(p.end_date)}`">
              <template #append>
                <VChip size="small" color="error" variant="tonal" prepend-icon="tabler-alert-triangle" class="me-2">متأخر · {{ p.progress }}%</VChip>
                <PmProjectActions :id="p.id" :name="p.name" :can="projectCan" />
              </template>
            </VListItem>
          </VList>
          <DsEmptyState v-else icon="tabler-circle-check" title="لا توجد مشاريع متأخرة" description="يظهر هنا كل مشروع تجاوز تاريخ انتهائه ولم يكتمل." />
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
