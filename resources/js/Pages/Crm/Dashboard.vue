<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useTheme } from 'vuetify'
import VueApexCharts from 'vue3-apexcharts'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { usePermission } from '@/composables/usePermission'
import { type ListExportFormat, goListExport } from '@/utils/listExport'

const props = defineProps<{
  deals: { open_count: number; open_value: number | null; won_value: number | null; won_month_value: number | null; win_rate: number | null; overdue: number }
  clients: { total: number; new_month: number; no_assignee: number; follow_up_due: number }
  stages: Array<{ key: string; label: string; count: number; value: number | null }>
  byLeadStatus: Array<{ id: number | null; key: string | null; name: string; color: string | null; cnt: number }>
  bySource: Array<{ name: string; cnt: number }>
  team: Array<{ id: number; name: string; clients: number; done: number; overdue: number }>
  branches: Array<{ id: number; name: string; active: boolean; clients: number; deals: number; won_value: number | null }>
  trend: { labels: string[]; clients: number[]; deals: number[] }
  closingSoon: Array<{ id: number; stage: string; title: string; value: number | null; currency: string; stage_label: string; date: string; client: string | null; owner: string | null }>
  contracts: {
    kinds: Array<{ key: string; count: number; value: number | null }>
    latest: Array<{ id: number; kind: string; number: string; client: string | null; value: number | null; status: string; date: string | null }>
  } | null
  latestDocuments: Array<{ id: number; name: string; file_type: string | null; url: string; client_id: number; client: string | null; uploader: string | null; date: string | null }>
  filters: { branch_id: number | null; created: string | null; source: string | null; lead_status_id: number | null; grain: string }
  branchOptions: Array<{ id: number; name: string }>
  sourceOptions: string[]
  statusOptions: Array<{ id: number; name: string }>
}>()

const { hasPermission } = usePermission()
const branchId = ref(props.filters.branch_id)
const created = ref(props.filters.created)
const source = ref(props.filters.source)
const statusId = ref(props.filters.lead_status_id)
const grain = ref(props.filters.grain)
const theme = useTheme()
const isDark = computed(() => theme.global.current.value.dark)

const createdItems = [{ title: 'كل الفترات', value: null }, { title: 'اليوم', value: 'today' }, { title: 'آخر 7 أيام', value: 'week' }, { title: 'هذا الشهر', value: 'month' }, { title: 'الشهر الماضي', value: 'last_month' }]
const branchItems = computed(() => [{ id: null, name: 'كل الفروع' }, ...props.branchOptions])
const sourceItems = computed(() => [{ title: 'كل المصادر', value: null }, ...props.sourceOptions.map(name => ({ title: name, value: name }))])
const statusItems = computed(() => [{ id: null, name: 'كل المراحل' }, ...props.statusOptions])

function apply() {
  return router.get('/crm/dashboard', {
    branch_id: branchId.value || undefined,
    created: created.value || undefined,
    source: source.value || undefined,
    lead_status_id: statusId.value || undefined,
    grain: grain.value,
  }, { preserveState: true, preserveScroll: true })
}

const kindLabels: Record<string, string> = { '3d': 'عقود 3D', 'boq': 'عقود المقايسة BOQ', 'cost_plus': 'عقود Cost Plus' }
const contractStatus: Record<string, string> = { draft: 'مسودة', sent: 'مرسل', accepted: 'مقبول', rejected: 'مرفوض', active: 'ساري', completed: 'مكتمل', expired: 'منتهي', cancelled: 'ملغي' }
const contractsTotal = computed(() => props.contracts?.kinds.reduce((n, k) => n + k.count, 0) ?? 0)
const contractHref = (c: { id: number; kind: string }) => c.kind === '3d' ? `/finance/price-quotes/${c.id}?return=contracts` : `/work/contracts/${c.id}`

const num = (v: number) => new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(v)
const money = (v: number, c = 'ج.م') => `${num(v)} ${c}`
const share = (n: number, total: number) => (total ? Math.round((n / total) * 100) : 0)

/** فلاتر اللوحة كما تفهمها قائمة العملاء، ليطابق العدد ما يراه المستخدم بعد الضغط */
// أرقام اللوحة تشمل العملاء المحتملين
const listQuery = computed(() => Object.fromEntries([
  ...(hasPermission('leads.view') ? [['potential', 'all']] : []),
  ...Object.entries(props.filters).filter(([k, v]) => k !== 'grain' && v).map(([k, v]) => [k, String(v)]),
]))
function leadsHref(params: Record<string, string | number> = {}) {
  const q = new URLSearchParams({ ...listQuery.value, ...Object.fromEntries(Object.entries(params).map(([k, v]) => [k, String(v)])) })

  return q.size ? `/leads?${q}` : '/leads'
}
const exportClients = (format: ListExportFormat) => goListExport('/leads/export', format, listQuery.value)

// أزرار الرأس لما يحتاج تصرّفاً فقط؛ الأصفار لا تظهر
const alerts = computed(() => [
  { label: 'متابعات متأخرة', value: props.clients.follow_up_due, href: leadsHref({ segment: 'overdue' }), icon: 'tabler-clock-exclamation', color: 'error' },
  { label: 'بدون مسؤول', value: props.clients.no_assignee, href: leadsHref({ segment: 'unassigned' }), icon: 'tabler-user-question', color: 'warning' },
  { label: 'صفقات متأخرة', value: props.deals.overdue, href: '/crm/deals', icon: 'tabler-calendar-exclamation', color: 'warning' },
].filter(a => a.value > 0))

const statusStyle: Record<string, { icon: string; color: string }> = {
  new: { icon: 'tabler-user-plus', color: 'info' },
  followup: { icon: 'tabler-phone', color: 'primary' },
  done: { icon: 'tabler-circle-check', color: 'success' },
  lost: { icon: 'tabler-circle-x', color: 'error' },
}
const cards = computed(() => [
  { key: 'total', label: 'إجمالي العملاء', value: props.clients.total, hint: `${num(props.clients.new_month)} جديد هذا الشهر`, icon: 'tabler-users', color: 'primary', href: leadsHref() as string | null },
  ...props.byLeadStatus.map(s => ({
    key: String(s.id ?? 'none'),
    label: s.name,
    value: s.cnt,
    hint: `${share(s.cnt, props.clients.total)}% من الإجمالي`,
    icon: statusStyle[s.key ?? '']?.icon ?? 'tabler-flag',
    color: s.color || statusStyle[s.key ?? '']?.color || 'secondary',
    href: s.id ? leadsHref({ lead_status_id: s.id }) : null,
  })),
])

const palette = ['#2563eb', '#16a34a', '#d97706', '#9333ea', '#dc2626', '#0891b2', '#db2777', '#64748b']
const sourceRows = computed(() => props.bySource.map((s, i) => ({
  ...s,
  percent: share(s.cnt, props.clients.total),
  color: palette[i % palette.length],
  href: props.sourceOptions.includes(s.name) ? leadsHref({ source: s.name }) : null,
})))
const donutOptions = computed(() => ({
  chart: { type: 'donut', fontFamily: 'inherit', foreColor: isDark.value ? '#cbd5e1' : '#373d3f' },
  labels: props.bySource.map(s => s.name),
  colors: sourceRows.value.map(s => s.color),
  dataLabels: { enabled: false },
  legend: { show: false },
  stroke: { width: 0 },
  plotOptions: { pie: { donut: { size: '72%', labels: { show: true, total: { show: true, showAlways: true, label: 'عميل', formatter: () => num(props.clients.total) } } } } },
}))
const donutSeries = computed(() => props.bySource.map(s => s.cnt))

const hasDeals = computed(() => props.stages.some(s => s.count))

// القيم المالية تصل null للأدوار التي لا ترى المبالغ، فتُحذف بطاقاتها بدل عرض صفر
const kpis = computed(() => {
  const d = props.deals

  return [
    { label: 'الصفقات المفتوحة', value: num(d.open_count), hint: d.open_value === null ? 'قيد المتابعة' : `بقيمة ${money(d.open_value)}`, href: '/crm/deals' },
    d.won_value !== null && { label: 'قيمة الصفقات المكسوبة', value: money(d.won_value), hint: `${money(d.won_month_value ?? 0)} هذا الشهر`, href: '/crm/deals?stage=won' },
    { label: 'نسبة الفوز', value: d.win_rate === null ? '—' : `${d.win_rate}%`, hint: d.win_rate === null ? 'تظهر بعد إغلاق أول صفقة' : 'من الصفقات المغلقة', href: '/crm/deals' },
  ].filter(Boolean) as Array<{ label: string; value: string; hint: string; href: string }>
})

const stageColor: Record<string, string> = { qualification: 'secondary', proposal: 'info', negotiation: 'warning', won: 'success', lost: 'error' }
const stageRows = computed(() => {
  const total = props.stages.reduce((a, s) => a + s.count, 0)

  return props.stages.map(s => ({ ...s, percent: share(s.count, total), color: stageColor[s.key] ?? 'secondary' }))
})

const grains = [{ title: 'يومي', value: 'day' }, { title: 'أسبوعي', value: 'week' }, { title: 'شهري', value: 'month' }]
// التنقل الداخلي يوصّل التاريخ 2026/1/1 (NormalizeSystemDateTimeResponse) والتحميل المباشر 2026-01-01
const trendLabel = (d: string) => new Intl.DateTimeFormat('ar-EG', props.filters.grain === 'month' ? { month: 'long' } : { day: 'numeric', month: 'short' }).format(new Date(d.replaceAll('-', '/')))
const trendOptions = computed(() => ({
  chart: { type: 'area', toolbar: { show: false }, fontFamily: 'inherit', zoom: { enabled: false }, foreColor: isDark.value ? '#cbd5e1' : '#373d3f' },
  stroke: { curve: 'smooth', width: 3 },
  fill: { type: 'gradient', gradient: { opacityFrom: 0.18, opacityTo: 0.02 } },
  markers: { size: 4, strokeWidth: 0 },
  dataLabels: { enabled: false },
  colors: ['#16a34a', '#2563eb'],
  grid: { borderColor: isDark.value ? '#334155' : '#eee', strokeDashArray: 4 },
  xaxis: { categories: props.trend.labels.map(trendLabel), tickAmount: 8, labels: { rotate: 0, hideOverlapping: true } },
  yaxis: { opposite: true, forceNiceScale: true, labels: { formatter: (v: number) => String(Math.round(v)) } },
  legend: { position: 'top', horizontalAlign: 'right', markers: { size: 5 } },
}))
const trendSeries = computed(() => [
  { name: 'عملاء جدد', data: props.trend.clients },
  ...(hasDeals.value ? [{ name: 'صفقات جديدة', data: props.trend.deals }] : []),
])

const dateColor = (d: string) => (new Date(d).getTime() - Date.now() < 7 * 864e5 ? 'error' : 'warning')
</script>

<template>
  <Head title="نظرة عامة على العملاء" />

  <div class="crm-dash premium-page-container" dir="rtl">
    <AppPageHeader variant="ink" title="نظرة عامة على العملاء" icon="tabler-chart-bar">
      <template #actions>
        <VBtn v-for="a in alerts" :key="a.label" :color="a.color" rounded="lg" :prepend-icon="a.icon" :href="a.href">
          {{ a.label }} {{ num(a.value) }}
        </VBtn>
        <VBtn variant="outlined" rounded="lg" prepend-icon="tabler-refresh" @click="router.reload()">
          تحديث
        </VBtn>
        <VMenu v-if="hasPermission('clients.export')">
          <template #activator="{ props: menu }">
            <VBtn v-bind="menu" variant="outlined" rounded="lg" prepend-icon="tabler-download">
              تصدير
            </VBtn>
          </template>
          <VList density="compact">
            <VListItem title="Excel" @click="exportClients('excel')" />
            <VListItem title="PDF" @click="exportClients('pdf')" />
            <VListItem title="CSV" @click="exportClients('csv')" />
          </VList>
        </VMenu>
        <VBtn v-if="hasPermission('clients.create')" variant="outlined" rounded="lg" prepend-icon="tabler-upload" href="/leads?import=1">
          رفع Excel
        </VBtn>
        <VBtn v-if="hasPermission('clients.create')" color="primary" rounded="lg" prepend-icon="tabler-plus" href="/leads?new=1">
          إضافة عميل
        </VBtn>
      </template>
    </AppPageHeader>

    <VRow dense class="mb-3">
      <VCol cols="6" md="3">
        <VSelect v-model="created" :items="createdItems" aria-label="فترة إضافة العميل" prepend-inner-icon="tabler-calendar" variant="outlined" density="compact" rounded="lg" bg-color="surface" hide-details @update:model-value="apply" />
      </VCol>
      <VCol cols="6" md="3">
        <VSelect v-model="branchId" :items="branchItems" item-title="name" item-value="id" aria-label="الفرع" prepend-inner-icon="tabler-building" variant="outlined" density="compact" rounded="lg" bg-color="surface" hide-details @update:model-value="apply" />
      </VCol>
      <VCol cols="6" md="3">
        <VSelect v-model="source" :items="sourceItems" aria-label="المصدر" prepend-inner-icon="tabler-speakerphone" variant="outlined" density="compact" rounded="lg" bg-color="surface" hide-details @update:model-value="apply" />
      </VCol>
      <VCol cols="6" md="3">
        <VSelect v-model="statusId" :items="statusItems" item-title="name" item-value="id" aria-label="مرحلة المتابعة" prepend-inner-icon="tabler-flag" variant="outlined" density="compact" rounded="lg" bg-color="surface" hide-details @update:model-value="apply" />
      </VCol>
    </VRow>

    <div class="dash-cards mb-4">
      <VCard v-for="c in cards" :key="c.key" border flat class="overflow-hidden">
        <VSheet :color="c.color" height="4" aria-hidden="true" />
        <component :is="c.href ? Link : 'div'" :href="c.href ?? undefined" class="dash-link d-block pa-4">
          <VAvatar :color="c.color" variant="tonal" rounded="lg" size="36" aria-hidden="true">
            <VIcon :icon="c.icon" size="20" />
          </VAvatar>
          <div class="text-body-2 text-medium-emphasis mt-2">
            {{ c.label }}
          </div>
          <div class="text-h4 font-weight-bold my-1">
            {{ num(c.value) }}
          </div>
          <div class="text-caption text-medium-emphasis">
            {{ c.hint }}
          </div>
        </component>
      </VCard>
    </div>

    <VRow>
      <VCol cols="12">
        <VCard border flat>
          <VCardText class="pa-5">
            <div class="d-flex align-center justify-space-between flex-wrap gap-3 mb-2">
              <h2 class="text-h6 font-weight-bold mb-0">
                اتجاه العملاء الجدد
              </h2>
              <VBtnToggle v-model="grain" mandatory density="compact" variant="outlined" divided rounded="lg" @update:model-value="apply">
                <VBtn v-for="g in grains" :key="g.value" :value="g.value">
                  {{ g.title }}
                </VBtn>
              </VBtnToggle>
            </div>
            <VueApexCharts type="area" height="280" :options="trendOptions" :series="trendSeries" />
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" xl="5">
        <VCard class="h-100" border flat>
          <VCardText class="pa-5">
            <h2 class="text-h6 font-weight-bold mb-3">
              العملاء حسب المصدر
            </h2>
            <VRow v-if="sourceRows.length" align="center">
              <VCol cols="12" sm="5">
                <VueApexCharts type="donut" height="200" :options="donutOptions" :series="donutSeries" />
              </VCol>
              <VCol cols="12" sm="7">
                <component :is="r.href ? Link : 'div'" v-for="r in sourceRows" :key="r.name" :href="r.href ?? undefined" class="dash-link dash-row d-flex align-center gap-2 rounded px-2 text-body-2">
                  <VIcon icon="tabler-point-filled" :color="r.color" aria-hidden="true" />
                  <span class="flex-grow-1">{{ r.name }}</span>
                  <strong>{{ num(r.cnt) }}</strong>
                  <span class="text-medium-emphasis">({{ r.percent }}%)</span>
                </component>
              </VCol>
            </VRow>
            <DsEmptyState v-else compact title="لا توجد بيانات ضمن الفلاتر المحددة" icon="tabler-chart-donut" />
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" xl="7">
        <VCard class="h-100" border flat>
          <VCardText class="pa-5">
            <h2 class="text-h6 font-weight-bold mb-3">
              أداء الفريق
            </h2>
            <VTable v-if="team.length" v-mobile-cards class="dash-table">
              <thead><tr><th>المسؤول</th><th>العملاء</th><th>مكتمل</th><th>متابعات متأخرة</th></tr></thead>
              <tbody>
                <tr v-for="m in team" :key="m.id">
                  <td>
                    <Link :href="leadsHref({ assigned_to: m.id })" class="text-high-emphasis">
                      {{ m.name }}
                    </Link>
                  </td>
                  <td>{{ num(m.clients) }}</td>
                  <td>{{ num(m.done) }} <span class="text-medium-emphasis">({{ share(m.done, m.clients) }}%)</span></td>
                  <td>
                    <VChip size="small" :color="m.overdue ? 'error' : 'success'" variant="tonal">
                      {{ num(m.overdue) }}
                    </VChip>
                  </td>
                </tr>
              </tbody>
            </VTable>
            <DsEmptyState v-else compact title="لا توجد بيانات ضمن الفلاتر المحددة" icon="tabler-users-group" />
          </VCardText>
        </VCard>
      </VCol>

      <template v-if="hasDeals">
        <VCol v-for="k in kpis" :key="k.label" cols="12" sm="4">
          <VCard class="h-100" border flat>
            <Link :href="k.href" class="dash-link d-block pa-4 h-100">
              <div class="text-body-2 text-medium-emphasis">
                {{ k.label }}
              </div>
              <div class="text-h5 font-weight-bold my-1">
                {{ k.value }}
              </div>
              <div class="text-caption text-medium-emphasis">
                {{ k.hint }}
              </div>
            </Link>
          </VCard>
        </VCol>

        <VCol cols="12" xl="5">
          <VCard class="h-100" border flat>
            <VCardText class="pa-5">
              <h2 class="text-h6 font-weight-bold mb-3">
                الصفقات حسب المرحلة
              </h2>
              <Link v-for="r in stageRows" :key="r.key" :href="`/crm/deals?stage=${r.key}`" class="dash-link dash-row d-block rounded pa-2">
                <div class="d-flex justify-space-between gap-3 text-body-2 mb-1">
                  <span class="font-weight-medium">{{ r.label }}</span>
                  <span><strong>{{ num(r.count) }}</strong> <span class="text-medium-emphasis">({{ r.percent }}%)</span></span>
                </div>
                <VProgressLinear :model-value="r.percent" :color="r.color" height="8" rounded aria-hidden="true" />
              </Link>
            </VCardText>
          </VCard>
        </VCol>

        <VCol cols="12" xl="7">
          <VCard class="h-100" border flat>
            <VCardText class="pa-5">
              <h2 class="text-h6 font-weight-bold mb-3">
                صفقات ستُقفل خلال 30 يوم
              </h2>
              <VTable v-if="closingSoon.length" v-mobile-cards class="dash-table">
                <thead><tr><th>اسم الصفقة</th><th>العميل</th><th>المرحلة</th><th>المبلغ المتوقع</th><th>موعد الإغلاق</th></tr></thead>
                <tbody>
                  <tr v-for="d in closingSoon" :key="d.id">
                    <td>
                      <Link :href="`/crm/deals/${d.id}`" class="text-high-emphasis">
                        {{ d.title }}
                      </Link>
                    </td>
                    <td>{{ d.client ?? '—' }}</td>
                    <td>
                      <VChip size="small" :color="stageColor[d.stage] ?? 'secondary'" variant="tonal">
                        {{ d.stage_label }}
                      </VChip>
                    </td>
                    <td class="text-no-wrap">
                      {{ d.value === null ? '—' : money(d.value, d.currency) }}
                    </td>
                    <td>
                      <VChip size="small" :color="dateColor(d.date)" variant="tonal">
                        {{ d.date }}
                      </VChip>
                    </td>
                  </tr>
                </tbody>
              </VTable>
              <DsEmptyState v-else compact title="لا صفقات قريبة الإغلاق" icon="tabler-calendar" />
            </VCardText>
          </VCard>
        </VCol>
      </template>

      <template v-if="contracts">
        <VCol cols="12" class="pb-0">
          <h2 class="text-h6 font-weight-bold">
            العقود ({{ num(contractsTotal) }})
          </h2>
        </VCol>
        <VCol v-for="k in contracts.kinds" :key="k.key" cols="12" sm="4">
          <VCard class="h-100" border flat>
            <Link :href="`/work/contracts?kind=${k.key}`" class="dash-link d-block pa-4 h-100">
              <div class="text-body-2 text-medium-emphasis">
                {{ kindLabels[k.key] }}
              </div>
              <div class="text-h5 font-weight-bold my-1">
                {{ num(k.count) }}
              </div>
              <div v-if="k.value !== null" class="text-caption text-medium-emphasis">
                بقيمة {{ money(k.value) }}
              </div>
            </Link>
          </VCard>
        </VCol>
        <VCol cols="12">
          <VCard border flat>
            <VCardText class="pa-5">
              <h2 class="text-h6 font-weight-bold mb-3">
                أحدث العقود
              </h2>
              <VTable v-if="contracts.latest.length" v-mobile-cards class="dash-table">
                <thead><tr><th>رقم العقد</th><th>النوع</th><th>العميل</th><th>القيمة</th><th>الحالة</th><th>التاريخ</th></tr></thead>
                <tbody>
                  <tr v-for="c in contracts.latest" :key="`${c.kind}-${c.id}`">
                    <td>
                      <Link :href="contractHref(c)" class="text-primary">
                        {{ c.number }}
                      </Link>
                    </td>
                    <td>{{ kindLabels[c.kind] }}</td>
                    <td>{{ c.client ?? '—' }}</td>
                    <td class="text-no-wrap">
                      {{ c.value === null ? '—' : money(c.value) }}
                    </td>
                    <td>{{ contractStatus[c.status] ?? c.status }}</td>
                    <td class="text-no-wrap">
                      {{ c.date ?? '—' }}
                    </td>
                  </tr>
                </tbody>
              </VTable>
              <DsEmptyState v-else compact title="لا توجد عقود" icon="tabler-file-text" />
            </VCardText>
          </VCard>
        </VCol>
      </template>

      <VCol v-if="hasPermission('clients.view')" cols="12">
        <VCard border flat>
          <VCardText class="pa-5">
            <h2 class="text-h6 font-weight-bold mb-3">
              آخر المستندات والمتطلبات المرفوعة
            </h2>
            <VTable v-if="latestDocuments.length" v-mobile-cards class="dash-table">
              <thead><tr><th>الملف</th><th>النوع</th><th>العميل</th><th>رفعه</th><th>التاريخ</th></tr></thead>
              <tbody>
                <tr v-for="f in latestDocuments" :key="f.id">
                  <td>
                    <a :href="f.url" target="_blank" rel="noopener" class="text-primary">{{ f.name }}</a>
                  </td>
                  <td>{{ f.file_type?.toUpperCase() ?? '—' }}</td>
                  <td>
                    <Link :href="`/leads/${f.client_id}`" class="text-high-emphasis">
                      {{ f.client ?? '—' }}
                    </Link>
                  </td>
                  <td>{{ f.uploader ?? '—' }}</td>
                  <td class="text-no-wrap">
                    {{ f.date ?? '—' }}
                  </td>
                </tr>
              </tbody>
            </VTable>
            <DsEmptyState v-else compact title="لا توجد مستندات مرفوعة" icon="tabler-files" />
          </VCardText>
        </VCard>
      </VCol>

      <VCol v-if="branches.length" cols="12">
        <VCard class="h-100" border flat>
          <VCardText class="pa-5">
            <h2 class="text-h6 font-weight-bold mb-3">
              أداء الفروع
            </h2>
            <VTable v-mobile-cards class="dash-table">
              <thead>
                <tr>
                  <th>الفرع</th><th>العملاء</th><th>الصفقات</th><th v-if="deals.won_value !== null">
                    قيمة المكسوب
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="b in branches" :key="b.id">
                  <td>
                    <Link :href="`/branches/${b.id}`" class="text-high-emphasis">
                      {{ b.name }}
                    </Link><VChip v-if="!b.active" size="x-small" class="ms-2">
                      متوقف
                    </VChip>
                  </td>
                  <td>{{ num(b.clients) }}</td>
                  <td>{{ num(b.deals) }}</td>
                  <td v-if="deals.won_value !== null" class="text-no-wrap">
                    {{ money(b.won_value ?? 0) }}
                  </td>
                </tr>
              </tbody>
            </VTable>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
.dash-cards { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); }
.dash-link { color: inherit; text-decoration: none; }
a.dash-link:hover { background: rgba(var(--v-theme-on-surface), 0.04); }
a.dash-link:focus-visible { outline: 2px solid rgb(var(--v-theme-primary)); outline-offset: -2px; }
.dash-row { min-block-size: 44px; }
.dash-table :deep(thead th) { font-weight: 700; white-space: nowrap; }
.dash-table :deep(th), .dash-table :deep(td) { text-align: start; }
</style>
