<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import VueApexCharts from 'vue3-apexcharts'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  deals: { open_count: number; open_value: number; won_value: number; won_month_value: number; win_rate: number | null; overdue: number }
  clients: { total: number; new_month: number; no_assignee: number; follow_up_due: number }
  stages: Array<{ key: string; label: string; count: number; value: number }>
  byLeadStatus: Array<{ name: string; color: string | null; cnt: number }>
  branches: Array<{ id: number; name: string; active: boolean; clients: number; deals: number; won_value: number }>
  trend: { labels: string[]; clients: number[]; deals: number[] }
  closingSoon: Array<{ id: number; stage: string; title: string; value: number; currency: string; stage_label: string; date: string; client: string | null; owner: string | null }>
  filters: { branch_id: number | null; months: number }
  branchOptions: Array<{ id: number; name: string }>
}>()

const branchId = ref<number | null>(props.filters.branch_id)
const months = ref(props.filters.months)
const periods = [{ title: 'آخر شهر', value: 1 }, { title: 'آخر 3 شهور', value: 3 }, { title: 'آخر 6 شهور', value: 6 }, { title: 'آخر 12 شهر', value: 12 }]
const branchItems = computed(() => [{ id: null, name: 'كل الفروع' }, ...props.branchOptions])
const apply = () => router.get('/crm/dashboard', { branch_id: branchId.value || undefined, months: months.value }, { preserveState: true, preserveScroll: true })
const refresh = () => router.reload()

const num = (v: number) => new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(v)
const money = (v: number, c = 'ج.م') => `${num(v)} ${c}`

const kpis = computed(() => [
  { label: 'إجمالي العملاء', value: num(props.clients.total), chip: `+ ${num(props.clients.new_month)} عميل جديد هذا الشهر`, chipColor: 'success', chipIcon: 'tabler-users', icon: 'tabler-users', iconColor: 'secondary', href: '/leads' },
  { label: 'الصفقات المفتوحة', value: num(props.deals.open_count), text: `بقيمة ${money(props.deals.open_value)}`, icon: 'tabler-coins', iconColor: 'secondary', href: '/crm/deals' },
  { label: 'قيمة الصفقات المكسوبة', value: money(props.deals.won_value), chip: `المكسوب هذا الشهر: ${money(props.deals.won_month_value)}`, chipColor: 'success', chipIcon: 'tabler-trending-up', icon: 'tabler-trophy', iconColor: 'success', href: '/crm/deals?stage=won' },
  { label: 'نسبة الفوز', value: props.deals.win_rate === null ? '—' : `${props.deals.win_rate}%`, chip: `${num(props.deals.overdue)} صفقات متأخرة`, chipColor: props.deals.overdue ? 'error' : 'success', chipIcon: 'tabler-clock', icon: 'tabler-target-arrow', iconColor: 'secondary', href: '/crm/deals' },
])

// التنبيهات تظهر دائمًا؛ لو العدد صفر تتحول لحالة هادئة
const alerts = computed(() => [
  { label: 'عملاء بدون مسؤول', value: props.clients.no_assignee, href: '/leads', icon: 'tabler-users', color: 'error' },
  { label: 'متابعة مستحقة', value: props.clients.follow_up_due, href: '/leads', icon: 'tabler-calendar', color: 'warning' },
  { label: 'صفقات تجاوزت موعد الإغلاق', value: props.deals.overdue, href: '/crm/deals', icon: 'tabler-clock', color: 'error' },
].map(a => ({ ...a, color: a.value > 0 ? a.color : 'success' })))

// قمع حقيقي: عرض كل مرحلة حسب عددها (حد أدنى 28%) والقاع يساوي عرض المرحلة التالية
const stageColors: Record<string, string> = { qualification: '#bdbdbd', proposal: '#8d8d8d', negotiation: '#424242', won: '#2e9e3f', lost: '#e53935' }
const funnel = computed(() => {
  const max = Math.max(...props.stages.map(s => s.count), 1)
  const w = props.stages.map(s => Math.max((s.count / max) * 100, 28))
  return props.stages.map((s, i) => {
    const next = i < w.length - 1 ? w[i + 1] : w[i] * 0.7
    const inset = ((1 - Math.min(next / w[i], 1)) / 2) * 100
    return { ...s, width: w[i], clip: `polygon(0 0, 100% 0, ${100 - inset}% 100%, ${inset}% 100%)`, color: stageColors[s.key] ?? '#9e9e9e' }
  })
})

const statusTotal = computed(() => props.byLeadStatus.reduce((a, s) => a + Number(s.cnt), 0))
const pct = (n: number) => (statusTotal.value ? ((n / statusTotal.value) * 100).toFixed(1) : '0')
const statusOptions = computed(() => ({
  chart: { type: 'donut', fontFamily: 'inherit' },
  labels: props.byLeadStatus.map(s => s.name),
  colors: props.byLeadStatus.map(s => s.color || '#9e9e9e'),
  legend: { show: false },
  dataLabels: { enabled: false },
  stroke: { width: 2 },
  plotOptions: { pie: { donut: { size: '72%', labels: { show: true, name: { offsetY: 22 }, value: { offsetY: -18, fontSize: '28px', fontWeight: 700 }, total: { show: true, label: 'عميل', formatter: () => num(statusTotal.value) } } } } },
}))
const statusSeries = computed(() => props.byLeadStatus.map(s => Number(s.cnt)))

const trendOptions = computed(() => ({
  chart: { type: 'area', toolbar: { show: false }, fontFamily: 'inherit', zoom: { enabled: false } },
  stroke: { curve: 'smooth', width: 3 },
  fill: { type: 'gradient', gradient: { opacityFrom: 0.18, opacityTo: 0.02 } },
  markers: { size: 4, strokeWidth: 0 },
  colors: ['#111111', '#b0b0b0'],
  grid: { borderColor: '#eee', strokeDashArray: 4 },
  xaxis: { categories: props.trend.labels, labels: { rotate: 0, hideOverlapping: true, formatter: (v: string) => v.slice(5) } },
  yaxis: { opposite: true, labels: { formatter: (v: number) => String(Math.round(v)) } },
  legend: { position: 'top', horizontalAlign: 'right', markers: { size: 5 } },
}))
const trendSeries = computed(() => [
  { name: 'عملاء جدد', data: props.trend.clients },
  { name: 'صفقات جديدة', data: props.trend.deals },
])

const stageChip: Record<string, string> = { qualification: 'secondary', proposal: 'info', negotiation: 'warning', won: 'success', lost: 'error' }
const dateColor = (d: string) => (new Date(d).getTime() - Date.now() < 7 * 864e5 ? 'error' : 'warning')
</script>

<template>
  <Head title="لوحة الـ CRM" />

  <div class="crm-dash premium-page-container" dir="rtl">
    <div class="d-flex flex-wrap align-center justify-space-between gap-4 mb-6">
      <div class="d-flex align-center gap-3">
        <VAvatar color="#111" rounded="lg" size="48"><VIcon icon="tabler-chart-bar" color="white" size="26" /></VAvatar>
        <div>
          <h1 class="text-h4 font-weight-bold mb-0">لوحة الـ CRM</h1>
          <p class="text-medium-emphasis mb-0 text-body-2">نظرة عامة على العملاء، الصفقات، والأداء البيعي</p>
        </div>
      </div>
      <div class="d-flex flex-wrap align-center gap-3">
        <VSelect v-model="branchId" :items="branchItems" item-title="name" item-value="id" prepend-inner-icon="tabler-building" variant="outlined" density="comfortable" rounded="lg" hide-details class="bg-surface rounded-lg" style="min-inline-size: 190px" @update:model-value="apply" />
        <VSelect v-model="months" :items="periods" prepend-inner-icon="tabler-calendar" variant="outlined" density="comfortable" rounded="lg" hide-details class="bg-surface rounded-lg" style="min-inline-size: 170px" @update:model-value="apply" />
        <VBtn color="#111" rounded="lg" height="48" prepend-icon="tabler-refresh" @click="refresh">تحديث البيانات</VBtn>
      </div>
    </div>

    <VRow class="mb-1">
      <VCol v-for="k in kpis" :key="k.label" cols="12" sm="6" md="3">
        <Link :href="k.href" class="text-decoration-none text-high-emphasis d-block h-100">
        <VCard class="dash-card dash-card--link h-100">
          <VCardText class="d-flex align-center justify-space-between gap-3 pa-5">
            <div>
              <div class="text-body-1 font-weight-medium mb-1">{{ k.label }}</div>
              <div class="text-h4 font-weight-bold mb-3">{{ k.value }}</div>
              <VChip v-if="k.chip" :color="k.chipColor" variant="tonal" size="small" :prepend-icon="k.chipIcon">{{ k.chip }}</VChip>
              <div v-else class="text-body-2 text-medium-emphasis">{{ k.text }}</div>
            </div>
            <VAvatar :color="k.iconColor" variant="tonal" size="60"><VIcon :icon="k.icon" size="30" /></VAvatar>
          </VCardText>
        </VCard>
        </Link>
      </VCol>
    </VRow>

    <VCard class="dash-card mb-6 mt-3">
      <VCardText class="pa-5">
        <div class="d-flex align-center gap-2 mb-4"><VIcon icon="tabler-alert-triangle" color="error" size="26" /><span class="text-h6 font-weight-bold">تنبيهات مهمة</span></div>
        <VRow>
          <VCol v-for="a in alerts" :key="a.label" cols="12" md="4">
            <Link :href="a.href" class="text-decoration-none d-block">
              <div class="alert-bar d-flex align-center gap-3 pa-4 rounded-lg" :class="`alert-bar--${a.color}`">
                <VIcon :icon="a.icon" size="26" />
                <div class="flex-grow-1 font-weight-medium"><span class="text-h6 font-weight-bold">{{ num(a.value) }}</span> {{ a.label }}</div>
                <VIcon icon="tabler-chevron-left" size="20" />
              </div>
            </Link>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <VRow>
      <VCol cols="12" md="4">
        <VCard class="dash-card h-100">
          <VCardText class="pa-5">
            <div class="text-h6 font-weight-bold mb-4">مسار الصفقات حسب المرحلة</div>
            <div v-if="stages.some(s => s.count)" class="d-flex align-center">
              <div class="flex-grow-1">
                <div v-for="s in funnel" :key="s.key" class="d-flex justify-center" style="block-size: 54px">
                  <div class="funnel-seg d-flex align-center justify-center text-white font-weight-bold" :style="{ inlineSize: `${s.width}%`, clipPath: s.clip, background: s.color }">{{ s.count }}</div>
                </div>
              </div>
              <div class="ps-4">
                <div v-for="s in funnel" :key="s.key" class="d-flex align-center justify-space-between gap-6" style="block-size: 54px">
                  <span class="text-body-1">{{ s.label }}</span><span class="text-body-2 text-medium-emphasis">{{ s.count }}</span>
                </div>
              </div>
            </div>
            <DsEmptyState v-else compact title="لا توجد صفقات" description="ابدأ بإضافة صفقة لتظهر هنا." icon="tabler-chart-bar" />
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="4">
        <VCard class="dash-card h-100">
          <VCardText class="pa-5">
            <div class="text-h6 font-weight-bold mb-4">العملاء حسب الحالة</div>
            <div v-if="byLeadStatus.length" class="d-flex align-center gap-2">
              <div style="inline-size: 190px; flex-shrink: 0"><VueApexCharts type="donut" height="210" :options="statusOptions" :series="statusSeries" /></div>
              <div class="flex-grow-1">
                <div v-for="s in byLeadStatus" :key="s.name" class="d-flex align-center justify-space-between gap-2 mb-3">
                  <div class="text-body-2 font-weight-medium">{{ s.name }}<div class="text-caption text-medium-emphasis">{{ num(Number(s.cnt)) }} ({{ pct(Number(s.cnt)) }}%)</div></div>
                  <span class="rounded-circle d-inline-block" :style="{ background: s.color || '#9e9e9e', inlineSize: '12px', blockSize: '12px' }" />
                </div>
              </div>
            </div>
            <DsEmptyState v-else compact title="لا توجد بيانات" description="لا يوجد عملاء بعد." icon="tabler-users" />
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="4">
        <VCard class="dash-card h-100">
          <VCardText class="pa-5">
            <div class="text-h6 font-weight-bold mb-2">العملاء والصفقات الجدد <span class="text-body-2 text-medium-emphasis">(آخر {{ months }} شهور)</span></div>
            <VueApexCharts type="area" height="250" :options="trendOptions" :series="trendSeries" />
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" xl="7">
        <VCard class="dash-card h-100">
          <VCardText class="pa-5">
            <div class="d-flex align-center gap-2 mb-3"><VIcon icon="tabler-calendar" size="24" /><span class="text-h6 font-weight-bold">صفقات ستُقفل خلال 30 يوم</span></div>
            <VTable v-if="closingSoon.length" class="dash-table">
              <thead><tr><th>#</th><th>اسم الصفقة</th><th>العميل</th><th>المرحلة</th><th>المبلغ المتوقع</th><th>موعد الإغلاق</th></tr></thead>
              <tbody>
                <tr v-for="(d, i) in closingSoon" :key="d.id">
                  <td>{{ i + 1 }}</td>
                  <td><Link :href="`/crm/deals/${d.id}`" class="text-high-emphasis">{{ d.title }}</Link></td>
                  <td>{{ d.client ?? '—' }}</td>
                  <td><VChip size="small" :color="stageChip[d.stage] ?? 'secondary'" variant="tonal">{{ d.stage_label }}</VChip></td>
                  <td class="text-no-wrap">{{ num(d.value) }} {{ d.currency }}</td>
                  <td><VChip size="small" :color="dateColor(d.date)" variant="tonal">{{ d.date }}</VChip></td>
                </tr>
              </tbody>
            </VTable>
            <DsEmptyState v-else compact title="لا صفقات قريبة الإغلاق" description="" icon="tabler-calendar" />
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" xl="5">
        <VCard class="dash-card h-100">
          <VCardText class="pa-5">
            <div class="d-flex align-center gap-2 mb-3"><VIcon icon="tabler-building" size="24" /><span class="text-h6 font-weight-bold">أداء الفروع</span></div>
            <VTable class="dash-table">
              <thead><tr><th>#</th><th>الفرع</th><th>عدد العملاء</th><th>عدد الصفقات</th><th>قيمة المكسوب</th><th /></tr></thead>
              <tbody>
                <tr v-for="(b, i) in branches" :key="b.id">
                  <td>{{ i + 1 }}</td>
                  <td>{{ b.name }}<VChip v-if="!b.active" size="x-small" class="me-2">متوقف</VChip></td>
                  <td>{{ num(b.clients) }}</td>
                  <td>{{ num(b.deals) }}</td>
                  <td class="text-no-wrap">{{ money(b.won_value) }}</td>
                  <td><VBtn icon="tabler-external-link" size="x-small" variant="outlined" color="secondary" :href="`/branches/${b.id}`" aria-label="فتح الفرع" /></td>
                </tr>
                <tr v-if="!branches.length"><td colspan="6" class="text-center text-medium-emphasis">لا توجد فروع</td></tr>
              </tbody>
            </VTable>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
.dash-card { border-radius: 16px; box-shadow: 0 2px 12px rgb(0 0 0 / 6%); border: 1px solid rgb(0 0 0 / 4%); }
.dash-card--link { transition: box-shadow 0.15s, transform 0.15s; }
.dash-card--link:hover { box-shadow: 0 6px 20px rgb(0 0 0 / 12%); transform: translateY(-2px); }
.funnel-seg { block-size: 52px; margin-block: 1px; }
.alert-bar { transition: transform 0.15s; border: 1px solid transparent; }
.alert-bar:hover { transform: translateX(-2px); }
.alert-bar--error { background: #fdecec; color: #b3261e; border-color: #f6caca; }
.alert-bar--warning { background: #fff4e0; color: #9a5b00; border-color: #fadcae; }
.alert-bar--success { background: #f3f5f4; color: #5f6b66; border-color: #e3e8e5; }
.dash-table :deep(thead th) { background: #f5f6f7; font-weight: 700; white-space: nowrap; }
.dash-table :deep(th), .dash-table :deep(td) { text-align: start; }
</style>
