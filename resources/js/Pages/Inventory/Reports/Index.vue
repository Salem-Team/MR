<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useTheme } from 'vuetify'
import { Head, router } from '@inertiajs/vue3'
import PeriodFilter from '@/components/PeriodFilter.vue'
import InventoryPagination from '@/components/inventory/InventoryPagination.vue'
import { usePermission } from '@/composables/usePermission'
import { brandPalette } from '@/utils/brandContrast'

type Stats = {
  items: number; units: number; value: number | null; low: number
  moves_30d: number; in_30d: number; out_30d: number
  supply_open: number; supply_total: number
  assets: number; assets_assigned: number; suppliers: number
}

type Dash = {
  warehouses: number
  categories: { name: string; value: number; pct: number }[]
  months: { label: string; value: number; from: string; to: string }[]
  most_moved: { id: number; name: string; image: string | null; count: number }[]
  latest: { id: number; item_id: number; date: string; type: string; type_label: string; item: string; qty: number; warehouse: string | null; project: string | null; user: string | null }[]
  moves_trend: number | null
}

const props = defineProps<{
  mode: 'hub' | 'report'
  report: string | null
  reports: Record<string, string>
  columns: { title: string; key: string }[]
  rows: { data: any[]; total: number; current_page: number; per_page: number }
  filters: Record<string, any>
  stats?: Stats
  dash?: Dash
  options: {
    warehouses: { id: number; name: string }[]
    items: { id: number; name: string }[]
    suppliers: { id: number; name: string }[]
    employees: { id: number; name: string }[]
    supplyStatuses: Record<string, string>
    assetStatuses: Record<string, string>
    returnTypes: Record<string, string>
    projects: { id: number; name: string }[]
  }
}>()

const tab = ref(props.report || 'balances')
const f = reactive({
  warehouse_id: props.filters.warehouse_id ? Number(props.filters.warehouse_id) : null,
  search: props.filters.search || '',
  low_only: !!props.filters.low_only && props.filters.low_only !== '0',
  item_id: props.filters.item_id ? Number(props.filters.item_id) : null,
  from: props.filters.from || '',
  to: props.filters.to || '',
  status: props.filters.status || null,
  supplier_id: props.filters.supplier_id ? Number(props.filters.supplier_id) : null,
  assigned_to: props.filters.assigned_to ? Number(props.filters.assigned_to) : null,
  project_id: props.filters.project_id ? Number(props.filters.project_id) : null,
  by_project: !!props.filters.by_project && props.filters.by_project !== '0',
})

watch(() => props.report, (r) => {
  if (r)
    tab.value = r
})

const { hasPermission } = usePermission()

const n = (v: number | undefined) => Number(v ?? 0).toLocaleString('en')

const tabs = [
  { key: 'hub', title: 'التقارير الأساسية' },
  { key: 'balances', title: 'أرصدة الأصناف' },
  { key: 'movement', title: 'حركة صنف' },
  { key: 'shortage', title: 'النواقص' },
  { key: 'supply', title: 'أوامر التوريد' },
  { key: 'consumption', title: 'استهلاك المشاريع' },
  { key: 'assets', title: 'الأصول والعهد' },
  { key: 'returns', title: 'المرتجعات' },
  { key: 'projects', title: 'حركة المشاريع' },
  { key: 'review', title: 'مراجعة الكميات' },
]

const activeTab = computed(() => (props.mode === 'hub' ? 'hub' : tab.value))

// ألوان الفئات بالترتيب: ذهبي داكن إلى فاتح
const theme = useTheme()
const palette = computed(() => brandPalette(theme.current.value.dark))

const donutStyle = computed(() => {
  let acc = 0
  const parts = (props.dash?.categories || []).map((c, i) => {
    const from = acc
    acc += c.pct

    return `${palette.value[i % palette.value.length]} ${from}% ${acc}%`
  })

  return { background: parts.length ? `conic-gradient(${parts.join(',')})` : 'var(--inv-border)' }
})

const maxMonth = computed(() => Math.max(1, ...(props.dash?.months || []).map(m => m.value)))
const compact = (v: number) => (v >= 1e6 ? `${(v / 1e6).toFixed(2)}M` : v >= 1e3 ? `${(v / 1e3).toFixed(1)}K` : String(v))
const imgUrl = (p: string | null) => (!p ? null : /^(https?:)?\//.test(p) ? p : `/storage/${p}`)
const typeTone = (t: string) => ({ out: 'out', damage: 'out', in: 'in', adjustment: 'neutral', transfer: 'neutral' } as Record<string, string>)[t] || 'neutral'

const mostUsed = [
  { title: 'تقرير أرصدة الأصناف', report: 'balances' },
  { title: 'تقرير حركة صنف', report: 'movement' },
  { title: 'تقرير أوامر التوريد', report: 'supply' },
  { title: 'تقرير استهلاك المشاريع', report: 'consumption' },
  { title: 'تقرير النواقص', report: 'shortage' },
  { title: 'تقرير المرتجعات', report: 'returns' },
  { title: 'تقرير حركة المشاريع', report: 'projects' },
  { title: 'تقرير مراجعة الكميات', report: 'review' },
]

const kpis = computed(() => {
  const st = props.stats
  const d = props.dash
  const trend = d?.moves_trend

  return [
    { key: 'items', title: 'إجمالي الأصناف', value: n(st?.items), icon: 'tabler-stack-2', go: () => openReport('balances') },
    { key: 'wh', title: 'عدد المخازن', value: n(d?.warehouses), icon: 'tabler-building-warehouse', go: () => router.visit('/inventory/warehouses') },
    { key: 'moves', title: f.from || f.to ? 'حركات الفترة' : 'حركات آخر 30 يوم', value: n(st?.moves_30d), icon: 'tabler-shopping-cart', trend, go: () => router.visit('/inventory/warehouses/movements') },
    { key: 'low', title: 'أصناف تحت حد الطلب', value: n(st?.low), icon: 'tabler-trending-up', danger: !!st?.low, go: () => openReport('shortage') },
  ]
})

const activeReportTitle = computed(() => {
  if (!props.report)
    return 'تقارير المخزون'

  return props.reports[props.report] || 'تقارير المخزون'
})

function params(page?: number) {
  const p: Record<string, any> = { report: tab.value }
  for (const [k, v] of Object.entries(f)) {
    if (v !== null && v !== '' && v !== false)
      p[k] = v === true ? 1 : v
  }
  if (page)
    p.page = page

  return p
}

function go(page?: number) {
  router.get('/inventory/reports', params(page), { preserveState: true, preserveScroll: true })
}

const reportLastPage = computed(() =>
  Math.max(1, Math.ceil((props.rows?.total || 0) / Math.max(1, props.rows?.per_page || 15))),
)

const period = () => ({ from: f.from || undefined, to: f.to || undefined })

function setPeriod(from: string, to: string) {
  f.from = from
  f.to = to
  if (props.mode === 'hub')
    backToHub()
  else
    go()
}

function openReport(report: string) {
  tab.value = report
  router.get('/inventory/reports', { report, ...period() }, { preserveScroll: true })
}

function openTab(key: string) {
  if (key === 'hub')
    backToHub()
  else
    openReport(key)
}

function backToHub() {
  router.get('/inventory/reports', period(), { preserveScroll: true })
}

function exportCsv() {
  window.location.href = `/inventory/reports/export?${new URLSearchParams(params() as any).toString()}`
}

const toItems = (m: Record<string, string>) => Object.entries(m).map(([value, title]) => ({ value, title }))
</script>

<template>
  <Head title="تقارير المخزون" />

  <div
    class="index-page-layout inv-reports-page inv-ui"
    dir="rtl"
  >
    <!-- Hub: لوحة تقارير المخزون -->
    <template v-if="mode === 'hub'">
      <div class="page-header-wrapper">
        <AppPageHeader
          variant="gradient"
          title="تقارير المخزون"
          icon="tabler-stack-2"
        >
          <template #actions>
            <PeriodFilter
              :from="f.from"
              :to="f.to"
              @apply="setPeriod"
            />
            <VBtn
              v-if="hasPermission('warehouses.reports.export')"
              variant="tonal"
              color="white"
              class="header-btn"
              prepend-icon="tabler-download"
              :href="`/inventory/reports/export?report=balances${f.from ? `&from=${f.from}` : ''}${f.to ? `&to=${f.to}` : ''}`"
            >
              تصدير Excel
            </VBtn>
          </template>
        </AppPageHeader>
      </div>

      <nav
        class="inv-tabs"
        aria-label="أقسام التقارير"
      >
        <button
          v-for="t in tabs"
          :key="t.key"
          type="button"
          class="inv-tabs__tab"
          :class="{ 'inv-tabs__tab--active': activeTab === t.key }"
          :aria-current="activeTab === t.key ? 'page' : undefined"
          @click="openTab(t.key)"
        >
          {{ t.title }}
        </button>
      </nav>

      <div class="inv-dash">
        <section class="inv-kpis">
          <button
            type="button"
            class="inv-kpi inv-kpi--hero"
            @click="openReport('balances')"
          >
            <VIcon
              icon="tabler-box"
              size="26"
            />
            <span class="inv-kpi__title">قيمة المخزون الحالية</span>
            <span class="inv-kpi__value">{{ stats?.value == null ? '—' : n(stats.value) }} <small v-if="stats?.value != null">ج.م</small></span>
          </button>
          <button
            v-for="k in kpis"
            :key="k.key"
            type="button"
            class="inv-kpi"
            @click="k.go()"
          >
            <span class="inv-kpi__ico"><VIcon
              :icon="k.icon"
              size="22"
            /></span>
            <span class="inv-kpi__title">{{ k.title }}</span>
            <span class="inv-kpi__value">{{ k.value }}</span>
            <span
              v-if="k.trend != null"
              class="inv-kpi__trend"
              :class="k.trend >= 0 ? 'inv-up' : 'inv-down'"
            >{{ k.trend > 0 ? '+' : '' }}{{ k.trend }}% عن الفترة السابقة</span>
          </button>
        </section>

        <section class="inv-charts">
          <div class="inv-card">
            <h2 class="inv-card__title">
              أكثر الأصناف حركة
            </h2>
            <ul class="inv-top">
              <li
                v-for="it in dash?.most_moved"
                :key="it.id"
              >
                <button
                  type="button"
                  class="inv-top__row"
                  @click="router.get('/inventory/reports', { report: 'movement', item_id: it.id })"
                >
                  <span class="inv-top__img"><img
                    v-if="imgUrl(it.image)"
                    :src="imgUrl(it.image)!"
                    alt=""
                  ><VIcon
                    v-else
                    icon="tabler-package"
                    size="20"
                  /></span>
                  <span class="inv-top__name">{{ it.name }}</span>
                  <span class="inv-top__count">{{ it.count }} حركة</span>
                </button>
              </li>
              <li
                v-if="!dash?.most_moved.length"
                class="inv-empty"
              >
                لا توجد حركات خلال الفترة
              </li>
            </ul>
          </div>

          <div class="inv-card">
            <h2 class="inv-card__title">
              قيمة المخزون خلال 6 أشهر
            </h2>
            <div class="inv-bars">
              <button
                v-for="m in dash?.months"
                :key="m.from"
                type="button"
                class="inv-bars__col"
                :title="`صرف ${m.label}`"
                @click="router.get('/inventory/reports', { report: 'consumption', from: m.from, to: m.to })"
              >
                <span class="inv-bars__val">{{ compact(m.value) }}</span>
                <span
                  class="inv-bars__bar"
                  :style="{ height: `${Math.max(4, m.value / maxMonth * 100)}%` }"
                />
                <span class="inv-bars__label">{{ m.label }}</span>
              </button>
            </div>
          </div>

          <div class="inv-card">
            <h2 class="inv-card__title">
              توزيع قيمة المخزون حسب الفئة
            </h2>
            <div class="inv-donut-wrap">
              <div
                class="inv-donut"
                :style="donutStyle"
              >
                <div class="inv-donut__hole">
                  <strong>{{ stats?.value == null ? n(stats?.units) : n(stats.value) }}</strong>
                  <small>{{ stats?.value == null ? 'وحدة' : 'ج.م' }}</small>
                </div>
              </div>
              <ul class="inv-legend">
                <li
                  v-for="(c, i) in dash?.categories"
                  :key="c.name"
                >
                  <button
                    type="button"
                    @click="c.name === 'أخرى' ? openReport('balances') : router.get('/inventory/reports', { report: 'balances', search: c.name })"
                  >
                    <span
                      class="inv-legend__dot"
                      :style="{ background: palette[i % palette.length] }"
                    />
                    <span class="inv-legend__name">{{ c.name }}</span>
                    <span class="inv-legend__pct">{{ c.pct }}%</span>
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
                آخر حركات المخزون
              </h2>
              <button
                v-if="hasPermission('warehouses.movements.view')"
                type="button"
                class="inv-link"
                @click="router.visit('/inventory/warehouses/movements')"
              >
                كل الحركات
              </button>
            </div>
            <div class="inv-table-scroll">
              <table class="inv-table">
                <thead>
                  <tr>
                    <th>التاريخ</th><th>نوع الحركة</th><th>الصنف</th><th>الكمية</th><th>المخزن</th><th>المشروع</th><th>المستخدم</th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="m in dash?.latest"
                    :key="m.id"
                    tabindex="0"
                    @click="router.get('/inventory/reports', { report: 'movement', item_id: m.item_id })"
                    @keyup.enter="router.get('/inventory/reports', { report: 'movement', item_id: m.item_id })"
                  >
                    <td>{{ m.date }}</td>
                    <td><span
                      class="inv-pill"
                      :class="`inv-pill--${typeTone(m.type)}`"
                    >{{ m.type_label }}</span></td>
                    <td>{{ m.item }}</td>
                    <td>{{ n(m.qty) }}</td>
                    <td>{{ m.warehouse || '-' }}</td>
                    <td>{{ m.project || '-' }}</td>
                    <td>{{ m.user || '-' }}</td>
                  </tr>
                  <tr v-if="!dash?.latest.length">
                    <td
                      colspan="7"
                      class="inv-empty"
                    >
                      لا توجد حركات بعد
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
                v-for="item in mostUsed"
                :key="item.report"
              >
                <button
                  type="button"
                  @click="openReport(item.report)"
                >
                  <VIcon
                    icon="tabler-file-text"
                    size="18"
                  />
                  <span>{{ item.title }}</span>
                  <VIcon
                    icon="tabler-chevron-left"
                    size="18"
                  />
                </button>
              </li>
            </ul>
            <button
              type="button"
              class="inv-cta"
              @click="openReport('balances')"
            >
              عرض جميع التقارير <VIcon
                icon="tabler-arrow-left"
                size="18"
              />
            </button>
          </aside>
        </section>
      </div>
    </template>

    <!-- Report detail: فلاتر + جدول -->
    <template v-else>
      <div class="page-header-wrapper">
        <AppPageHeader
          variant="gradient"
          :title="activeReportTitle"
          icon="tabler-report-analytics"
        >
          <template #actions>
            <!-- الأرصدة والنواقص لحظية فلا تُفلتر بفترة -->
            <PeriodFilter
              v-if="!['balances', 'shortage'].includes(tab)"
              :from="f.from"
              :to="f.to"
              @apply="setPeriod"
            />
            <VBtn
              variant="tonal"
              color="white"
              class="header-btn"
              prepend-icon="tabler-arrow-right"
              @click="backToHub"
            >
              كل التقارير
            </VBtn>
          </template>
        </AppPageHeader>
      </div>

      <nav
        class="inv-tabs"
        aria-label="أقسام التقارير"
      >
        <button
          v-for="t in tabs"
          :key="t.key"
          type="button"
          class="inv-tabs__tab"
          :class="{ 'inv-tabs__tab--active': activeTab === t.key }"
          :aria-current="activeTab === t.key ? 'page' : undefined"
          @click="openTab(t.key)"
        >
          {{ t.title }}
        </button>
      </nav>

      <VCard class="inv-reports-detail">
        <VCardText>
          <VRow
            dense
            class="flex-grow-1 flex-1-1"
            align="center"
          >
            <VCol
              v-if="['balances', 'shortage', 'consumption', 'returns'].includes(tab)"
              cols="6"
              md="3"
            >
              <VSelect
                v-model="f.warehouse_id"
                :items="options.warehouses"
                item-title="name"
                item-value="id"
                label="المخزن"
                clearable
                hide-details
              />
            </VCol>
            <VCol
              v-if="['balances', 'shortage', 'assets', 'review'].includes(tab)"
              cols="6"
              md="3"
            >
              <VTextField
                v-model="f.search"
                label="بحث"
                clearable
                hide-details
                @keyup.enter="go()"
              />
            </VCol>
            <VCol
              v-if="tab === 'balances'"
              cols="6"
              md="2"
            >
              <VCheckbox
                v-model="f.low_only"
                label="النواقص فقط"
                hide-details
              />
            </VCol>
            <VCol
              v-if="tab === 'review'"
              cols="6"
              md="2"
            >
              <VCheckbox
                v-model="f.by_project"
                label="تفصيل حسب المشروع"
                hide-details
              />
            </VCol>
            <VCol
              v-if="tab === 'projects' || tab === 'review'"
              cols="12"
              md="4"
            >
              <VAutocomplete
                v-model="f.project_id"
                :items="options.projects"
                item-title="name"
                item-value="id"
                label="المشروع"
                clearable
                hide-details
              />
            </VCol>
            <VCol
              v-if="tab === 'movement'"
              cols="6"
              md="4"
            >
              <VAutocomplete
                v-model="f.item_id"
                :items="options.items"
                item-title="name"
                item-value="id"
                label="الصنف"
                clearable
                hide-details
              />
            </VCol>
            <VCol
              v-if="tab === 'returns'"
              cols="6"
              md="2"
            >
              <VSelect
                v-model="f.status"
                :items="toItems(options.returnTypes)"
                label="النوع"
                clearable
                hide-details
              />
            </VCol>
            <VCol
              v-if="tab === 'supply'"
              cols="6"
              md="2"
            >
              <VSelect
                v-model="f.status"
                :items="toItems(options.supplyStatuses)"
                label="الحالة"
                clearable
                hide-details
              />
            </VCol>
            <VCol
              v-if="tab === 'supply'"
              cols="6"
              md="3"
            >
              <VSelect
                v-model="f.supplier_id"
                :items="options.suppliers"
                item-title="name"
                item-value="id"
                label="المورد"
                clearable
                hide-details
              />
            </VCol>
            <VCol
              v-if="tab === 'assets'"
              cols="6"
              md="2"
            >
              <VSelect
                v-model="f.status"
                :items="toItems(options.assetStatuses)"
                label="الحالة"
                clearable
                hide-details
              />
            </VCol>
            <VCol
              v-if="tab === 'assets'"
              cols="6"
              md="3"
            >
              <VSelect
                v-model="f.assigned_to"
                :items="options.employees"
                item-title="name"
                item-value="id"
                label="الموظف"
                clearable
                hide-details
              />
            </VCol>
            <VCol
              cols="auto"
              class="d-flex gap-2"
            >
              <VBtn
                color="primary"
                @click="go()"
              >
                عرض
              </VBtn>
              <VBtn
                v-if="hasPermission('warehouses.reports.export')"
                variant="tonal"
                prepend-icon="tabler-download"
                @click="exportCsv"
              >
                تصدير CSV
              </VBtn>
            </VCol>
          </VRow>
        </VCardText>

        <VDivider />
        <VCardText>

          <VDataTableServer v-mobile-cards
            :headers="columns"
            :items="rows.data"
            :items-length="rows.total"
            :items-per-page="rows.per_page"
            :page="rows.current_page"
            no-data-text="لا توجد بيانات"
            @update:page="go"
          >
            <template #bottom>
              <div class="d-flex justify-center pa-4 pt-2">
  <InventoryPagination
                  :model-value="rows.current_page || 1"
                  :length="reportLastPage"
                  @update:model-value="go"
                />
  </div>
            </template>
          </VDataTableServer>
        </VCardText>
      </VCard>
    </template>
  </div>
</template>

<style scoped lang="scss">
@use "@styles/reports-hub";
</style>
