<script setup lang="ts">
import { computed, ref } from 'vue'
import { useTheme } from 'vuetify'
import { Head, router } from '@inertiajs/vue3'
import PeriodFilter from '@/components/PeriodFilter.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import PmTableToolbar from '@/components/work/PmTableToolbar.vue'
import { brandPalette } from '@/utils/brandContrast'

const props = defineProps<{
  data: {
    total_employees: number
    total_gross: number
    total_deductions: number
    total_net: number
    monthly: { month: string; total: number }[]
    by_department: { department_name: string; count: number; total_gross: number; total_net: number }[]
    salaries: Record<string, any>[]
  }
  departments: { id: number; name: string }[]
  periods: { id: number; fiscal_year: number; period_number: number; name: string }[]
  filters: { start_date?: string; end_date?: string; department_id?: string; fiscal_period_id?: string }
}>()

const f = ref({
  start_date: props.filters?.start_date || '',
  end_date: props.filters?.end_date || '',
  department_id: props.filters?.department_id ? Number(props.filters.department_id) : null,
  fiscal_period_id: props.filters?.fiscal_period_id ? Number(props.filters.fiscal_period_id) : null,
})
const loading = ref(false)

function apply() {
  router.get('/reports/hr/salary', Object.fromEntries(Object.entries(f.value).filter(([, v]) => v)), {
    preserveState: true,
    preserveScroll: true,
    replace: true,
    onStart: () => { loading.value = true },
    onFinish: () => { loading.value = false },
  })
}

// الفترة المحددة تلغي الفترة المالية، والعكس
function setPeriod(from: string, to: string) {
  f.value.start_date = from || to
  f.value.end_date = to || from
  f.value.fiscal_period_id = null
  apply()
}

const num = (v: number) => new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 }).format(Number(v || 0))

const periodItems = computed(() => props.periods.map(p => ({ id: p.id, name: p.name || `${p.fiscal_year} - ${p.period_number}` })))

const tab = ref('overview')
const tabs = [{ key: 'overview', title: 'نظرة عامة' }, { key: 'details', title: 'تفاصيل الرواتب' }]

const kpis = computed(() => [
  { title: 'عدد الموظفين', value: num(props.data.total_employees), icon: 'tabler-users' },
  { title: 'إجمالي الرواتب', value: num(props.data.total_gross), icon: 'tabler-cash' },
  { title: 'الخصومات', value: num(props.data.total_deductions), icon: 'tabler-receipt-tax' },
  { title: 'متوسط صافي الراتب', value: num(props.data.salaries.length ? props.data.total_net / props.data.salaries.length : 0), icon: 'tabler-chart-line' },
])

const byNet = computed(() => [...props.data.by_department].sort((a, b) => b.total_net - a.total_net))
const monthLabel = (m: string) => new Date(`${m}-01T00:00:00`).toLocaleDateString('ar-EG', { month: 'long' })
const maxMonth = computed(() => Math.max(1, ...props.data.monthly.map(m => m.total)))

const theme = useTheme()
const palette = computed(() => brandPalette(theme.current.value.dark))
// أعلى 4 أقسام والباقي «أخرى»
const slices = computed(() => {
  const rows = byNet.value.map(d => ({ name: d.department_name, total: Number(d.total_net) })).filter(d => d.total > 0)
  if (rows.length <= 5)
    return rows

  return [...rows.slice(0, 4), { name: 'أخرى', total: rows.slice(4).reduce((s, d) => s + d.total, 0) }]
})
const slicesTotal = computed(() => slices.value.reduce((s, d) => s + d.total, 0))
const pct = (v: number) => Math.round(v / (slicesTotal.value || 1) * 100)
const donutStyle = computed(() => {
  let acc = 0
  const parts = slices.value.map((d, i) => {
    const from = acc
    acc += d.total / slicesTotal.value * 100

    return `${palette.value[i]} ${from}% ${acc}%`
  })

  return { background: parts.length ? `conic-gradient(${parts.join(',')})` : 'var(--inv-border)' }
})

const headers = [
  { title: 'الكود', key: 'employee_code' },
  { title: 'الموظف', key: 'employee_name' },
  { title: 'الموبايل', key: 'phone' },
  { title: 'القسم', key: 'department' },
  { title: 'المسمى الوظيفي', key: 'designation' },
  { title: 'الإجمالي', key: 'gross_salary' },
  { title: 'الخصومات', key: 'total_deductions' },
  { title: 'الصافي', key: 'net_salary' },
  { title: 'الشهر', key: 'salary_month' },
]
</script>

<template>
  <Head title="تقرير الرواتب" />
  <div class="index-page-layout inv-reports-page inv-ui" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader variant="gradient" title="تقرير الرواتب" icon="tabler-report-money">
        <template #actions>
          <PeriodFilter :from="filters.start_date" :to="filters.end_date" @apply="setPeriod" />
          <VBtn class="header-btn" variant="text" color="white" @click="router.visit('/reports')">رجوع</VBtn>
        </template>
      </AppPageHeader>
    </div>

    <div class="d-flex flex-wrap align-center justify-space-between gap-3 mb-4">
      <nav class="inv-tabs mb-0" aria-label="أقسام التقرير">
        <button v-for="t in tabs" :key="t.key" type="button" class="inv-tabs__tab" :class="{ 'inv-tabs__tab--active': tab === t.key }" :aria-current="tab === t.key ? 'page' : undefined" @click="tab = t.key">
          {{ t.title }}
        </button>
      </nav>
      <div class="d-flex flex-wrap gap-3 salary-filters">
        <VSelect v-model="f.fiscal_period_id" :items="periodItems" item-title="name" item-value="id" placeholder="الفترة المالية" aria-label="الفترة المالية" density="compact" variant="outlined" rounded="lg" clearable hide-details :loading="loading" @update:model-value="apply" />
        <VAutocomplete v-model="f.department_id" :items="departments" item-title="name" item-value="id" placeholder="كل الأقسام" aria-label="القسم" density="compact" variant="outlined" rounded="lg" clearable hide-details :loading="loading" @update:model-value="apply" />
      </div>
    </div>

    <div v-if="tab === 'overview'" class="inv-dash">
      <section class="inv-kpis">
        <button type="button" class="inv-kpi inv-kpi--hero" @click="tab = 'details'">
          <VIcon icon="tabler-wallet" size="26" />
          <span class="inv-kpi__title">صافي الرواتب</span>
          <span class="inv-kpi__value">{{ num(data.total_net) }} <small>ج.م</small></span>
        </button>
        <button v-for="k in kpis" :key="k.title" type="button" class="inv-kpi" @click="tab = 'details'">
          <span class="inv-kpi__ico"><VIcon :icon="k.icon" size="22" /></span>
          <span class="inv-kpi__title">{{ k.title }}</span>
          <span class="inv-kpi__value">{{ k.value }}</span>
        </button>
      </section>

      <section class="inv-charts">
        <div class="inv-card">
          <h2 class="inv-card__title">أعلى الأقسام في الرواتب</h2>
          <ul class="inv-top">
            <li v-for="d in byNet.slice(0, 5)" :key="d.department_name">
              <div class="inv-top__row">
                <span class="inv-top__img"><VIcon icon="tabler-building" size="20" /></span>
                <span class="inv-top__name" :title="d.department_name">{{ d.department_name }}</span>
                <span class="inv-top__count">{{ num(d.total_net) }}</span>
              </div>
            </li>
            <li v-if="!byNet.length" class="inv-empty">لا توجد رواتب في الفترة</li>
          </ul>
        </div>

        <div class="inv-card">
          <h2 class="inv-card__title">صافي الرواتب آخر 6 شهور</h2>
          <div class="inv-bars">
            <div v-for="m in data.monthly" :key="m.month" class="inv-bars__col">
              <span class="inv-bars__val">{{ num(m.total) }}</span>
              <span class="inv-bars__bar" :style="{ height: `${Math.max(4, m.total / maxMonth * 100)}%` }" />
              <span class="inv-bars__label">{{ monthLabel(m.month) }}</span>
            </div>
          </div>
        </div>

        <div class="inv-card">
          <h2 class="inv-card__title">توزيع الصافي حسب القسم</h2>
          <div class="inv-donut-wrap">
            <div class="inv-donut" :style="donutStyle">
              <div class="inv-donut__hole"><strong>{{ slices.length ? byNet.length : 0 }}</strong><small>قسم</small></div>
            </div>
            <ul class="inv-legend">
              <li v-for="(d, i) in slices" :key="d.name">
                <div class="d-flex align-center gap-2 py-1">
                  <span class="inv-legend__dot" :style="{ background: palette[i] }" />
                  <span class="inv-legend__name">{{ d.name }}</span>
                  <span class="inv-legend__pct">{{ pct(d.total) }}%</span>
                </div>
              </li>
              <li v-if="!slices.length" class="inv-empty">لا توجد بيانات</li>
            </ul>
          </div>
        </div>
      </section>

      <div class="inv-card inv-card--table">
        <div class="inv-card__head">
          <h2 class="inv-card__title">التوزيع حسب الأقسام</h2>
        </div>
        <div class="inv-table-scroll">
          <table class="inv-table">
            <thead><tr><th>القسم</th><th>عدد الموظفين</th><th>الإجمالي</th><th>الخصومات</th><th>الصافي</th></tr></thead>
            <tbody>
              <tr v-for="d in byNet" :key="d.department_name">
                <td>{{ d.department_name }}</td>
                <td>{{ d.count }}</td>
                <td>{{ num(d.total_gross) }}</td>
                <td>{{ num(d.total_gross - d.total_net) }}</td>
                <td>{{ num(d.total_net) }}</td>
              </tr>
              <tr v-if="!byNet.length"><td colspan="5" class="inv-empty">لا توجد رواتب في الفترة</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <VCard v-else class="glass-card data-table-card" variant="flat">
      <PmTableToolbar title="تفاصيل الرواتب" icon="tabler-list-details" />
      <VDataTable v-if="data.salaries.length" :headers="headers" :items="data.salaries" :items-per-page="15" class="text-no-wrap no-sticky-actions-col" mobile-breakpoint="md">
        <template #item.employee_name="{ item }">
          {{ item.employee_name }}
          <div v-if="item.email" class="text-caption text-medium-emphasis">{{ item.email }}</div>
        </template>
        <template #item.phone="{ item }">
          <bdi dir="ltr">{{ item.phone || '—' }}</bdi>
        </template>
        <template v-for="key in ['gross_salary','total_deductions', 'net_salary']" :key="key" #[`item.${key}`]="{ item }">
          <bdi dir="ltr">{{ num(item[key]) }}</bdi>
        </template>
      </VDataTable>
      <DsEmptyState v-else icon="tabler-filter-off" title="لا توجد رواتب في الفترة" description="غيّر الفترة أو القسم." />
    </VCard>
  </div>
</template>

<style scoped lang="scss">
@use "@styles/reports-hub";

.salary-filters { display: grid !important; grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr)); width: min(480px, 100%); }
.inv-top div.inv-top__row { cursor: default; }
</style>
