<script setup lang="ts">
import { computed, reactive, watch } from 'vue'
import { useTheme } from 'vuetify'
import { Head, router } from '@inertiajs/vue3'
import PeriodFilter from '@/components/PeriodFilter.vue'
import InventoryPagination from '@/components/inventory/InventoryPagination.vue'
import { brandPalette } from '@/utils/brandContrast'

interface Dash {
  employees: number
  active: number
  late: number
  pending_leaves: number
  open_openings: number
  net: number | null
  top_late: { id: number; name: string; count: number }[]
  hires: { label: string; value: number; from: string; to: string }[]
  departments: { id: number | null; name: string; count: number }[]
  latest: { id: number; employee: string; type: string; start: string; days: number; status: string; tone: string }[]
}

const props = defineProps<{
  report: string | null
  reports: Record<string, string>
  columns: { title: string; key: string }[]
  rows: { data: any[]; total: number; current_page: number; per_page: number }
  filters: Record<string, any>
  options: { departments: { id: number; name: string }[]; employees: { id: number; name: string }[] }
  dash?: Dash | null
}>()

const f = reactive({
  from: props.filters.from || '',
  to: props.filters.to || '',
  department_id: props.filters.department_id ? Number(props.filters.department_id) : null,
  employee_id: props.filters.employee_id ? Number(props.filters.employee_id) : null,
})

watch(() => props.filters, (v) => {
  f.from = v.from || ''
  f.to = v.to || ''
})

const n = (v: number | undefined) => Number(v ?? 0).toLocaleString('en')
const tabs = computed(() => [{ key: 'hub', title: 'التقارير الأساسية' }, ...Object.entries(props.reports).map(([key, title]) => ({ key, title }))])
const activeTab = computed(() => props.report || 'hub')

function params(extra: Record<string, any> = {}) {
  return Object.fromEntries(Object.entries({ report: props.report, ...f, ...extra }).filter(([, v]) => v !== null && v !== '' && v !== undefined)) as Record<string, any>
}

function go(extra: Record<string, any> = {}) {
  router.get('/hr/reports', params(extra), { preserveState: true, preserveScroll: true })
}

const openReport = (report: string | null, extra: Record<string, any> = {}) => go({ report, ...extra })

function setPeriod(from: string, to: string) {
  f.from = from
  f.to = to
  go()
}

const exportUrl = computed(() => `/hr/reports/export?${new URLSearchParams(params({ report: props.report || 'employees' })).toString()}`)
const lastPage = computed(() => Math.max(1, Math.ceil((props.rows.total || 0) / Math.max(1, props.rows.per_page || 20))))

// ألوان الأقسام بالترتيب: ذهبي داكن إلى فاتح
const theme = useTheme()
const palette = computed(() => brandPalette(theme.current.value.dark))

const donutStyle = computed(() => {
  let acc = 0
  const total = Math.max(1, props.dash?.employees || 0)
  const parts = (props.dash?.departments || []).map((d, i) => {
    const from = acc
    acc += d.count / total * 100

    return `${palette.value[i % palette.value.length]} ${from}% ${acc}%`
  })

  return { background: parts.length ? `conic-gradient(${parts.join(',')})` : 'var(--inv-border)' }
})

const maxMonth = computed(() => Math.max(1, ...(props.dash?.hires || []).map(m => m.value)))

const kpis = computed(() => [
  { title: 'الموظفين النشطين', value: n(props.dash?.active), icon: 'tabler-users', report: 'employees' },
  { title: 'مرات التأخير', value: n(props.dash?.late), icon: 'tabler-clock-exclamation', report: 'attendance' },
  { title: 'إجازات قيد الانتظار', value: n(props.dash?.pending_leaves), icon: 'tabler-calendar-time', report: 'leaves' },
  { title: 'وظائف مفتوحة', value: n(props.dash?.open_openings), icon: 'tabler-briefcase', report: 'openings' },
])

const mostUsed = computed(() => ['attendance', 'leave_balances', 'salaries', 'salary_cost', 'advances', 'employees', 'overtime', 'applicants']
  .filter(k => props.reports[k]))
</script>

<template>
  <Head title="تقارير الموارد البشرية" />

  <div
    class="index-page-layout inv-reports-page inv-ui"
    dir="rtl"
  >
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        :title="report ? reports[report] : 'تقارير الموارد البشرية'"
        icon="tabler-report-analytics"
      >
        <template #actions>
          <!-- أرصدة الإجازات والتأمينات بتاخد سنة/شهر «إلى»؛ توزيع الموظفين لحظي -->
          <PeriodFilter
            v-if="report !== 'headcount'"
            :from="f.from"
            :to="f.to"
            @apply="setPeriod"
          />
          <VBtn
            v-if="report"
            variant="tonal"
            color="white"
            class="header-btn"
            prepend-icon="tabler-arrow-right"
            @click="openReport(null)"
          >
            كل التقارير
          </VBtn>
          <VBtn
            variant="tonal"
            color="white"
            class="header-btn"
            prepend-icon="tabler-download"
            :href="exportUrl"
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
        @click="openReport(t.key === 'hub' ? null : t.key)"
      >
        {{ t.title }}
      </button>
    </nav>

    <VRow
      dense
      class="mb-2"
    >
      <VCol
        cols="12"
        sm="6"
        md="3"
      >
        <VSelect
          v-model="f.department_id"
          :items="options.departments"
          item-title="name"
          item-value="id"
          label="القسم"
          clearable
          hide-details
          @update:model-value="go()"
        />
      </VCol>
      <VCol
        v-if="!['openings', 'applicants'].includes(report || '')"
        cols="12"
        sm="6"
        md="3"
      >
        <VAutocomplete
          v-model="f.employee_id"
          :items="options.employees"
          item-title="name"
          item-value="id"
          label="الموظف"
          clearable
          hide-details
          @update:model-value="go()"
        />
      </VCol>
    </VRow>

    <div
      v-if="!report && dash"
      class="inv-dash"
    >
      <section class="inv-kpis">
        <button
          type="button"
          class="inv-kpi inv-kpi--hero"
          @click="openReport(dash.net === null ? 'headcount' : 'salaries')"
        >
          <VIcon
            :icon="dash.net === null ? 'tabler-users' : 'tabler-report-money'"
            size="26"
          />
          <span class="inv-kpi__title">{{ dash.net === null ? 'إجمالي الموظفين' : 'صافي الرواتب' }}</span>
          <span class="inv-kpi__value">{{ n(dash.net ?? dash.employees) }} <small v-if="dash.net !== null">ج.م</small></span>
        </button>
        <button
          v-for="k in kpis"
          :key="k.title"
          type="button"
          class="inv-kpi"
          @click="openReport(k.report)"
        >
          <span class="inv-kpi__ico"><VIcon
            :icon="k.icon"
            size="22"
          /></span>
          <span class="inv-kpi__title">{{ k.title }}</span>
          <span class="inv-kpi__value">{{ k.value }}</span>
        </button>
      </section>

      <section class="inv-charts">
        <div class="inv-card">
          <h2 class="inv-card__title">
            الأكثر تأخيرًا
          </h2>
          <ul class="inv-top">
            <li
              v-for="e in dash.top_late"
              :key="e.id"
            >
              <button
                type="button"
                class="inv-top__row"
                @click="openReport('attendance', { employee_id: e.id })"
              >
                <span class="inv-top__img"><VIcon
                  icon="tabler-user"
                  size="20"
                /></span>
                <span class="inv-top__name">{{ e.name }}</span>
                <span class="inv-top__count">{{ e.count }} مرة</span>
              </button>
            </li>
            <li
              v-if="!dash.top_late.length"
              class="inv-empty"
            >
              لا يوجد تأخير خلال الفترة
            </li>
          </ul>
        </div>

        <div class="inv-card">
          <h2 class="inv-card__title">
            التعيينات خلال 6 أشهر
          </h2>
          <div class="inv-bars">
            <button
              v-for="m in dash.hires"
              :key="m.from"
              type="button"
              class="inv-bars__col"
              :title="`تعيينات ${m.label}`"
              @click="openReport('employees', { from: m.from, to: m.to })"
            >
              <span class="inv-bars__val">{{ m.value }}</span>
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
            توزيع الموظفين حسب القسم
          </h2>
          <div class="inv-donut-wrap">
            <div
              class="inv-donut"
              :style="donutStyle"
            >
              <div class="inv-donut__hole">
                <strong>{{ dash.employees }}</strong>
                <small>موظف</small>
              </div>
            </div>
            <ul class="inv-legend">
              <li
                v-for="(d, i) in dash.departments"
                :key="d.name"
              >
                <button
                  type="button"
                  @click="openReport('employees', { department_id: d.id })"
                >
                  <span
                    class="inv-legend__dot"
                    :style="{ background: palette[i % palette.length] }"
                  />
                  <span class="inv-legend__name">{{ d.name }}</span>
                  <span class="inv-legend__pct">{{ d.count }}</span>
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
              آخر طلبات الإجازة
            </h2>
            <button
              type="button"
              class="inv-link"
              @click="openReport('leaves')"
            >
              كل الإجازات
            </button>
          </div>
          <div class="inv-table-scroll">
            <table class="inv-table">
              <thead>
                <tr><th>الموظف</th><th>النوع</th><th>من</th><th>الأيام</th><th>الحالة</th></tr>
              </thead>
              <tbody>
                <tr
                  v-for="l in dash.latest"
                  :key="l.id"
                >
                  <td>{{ l.employee }}</td>
                  <td>{{ l.type }}</td>
                  <td>{{ l.start }}</td>
                  <td>{{ l.days }}</td>
                  <td>
                    <span
                      class="inv-pill"
                      :class="`inv-pill--${l.tone}`"
                    >{{ l.status }}</span>
                  </td>
                </tr>
                <tr v-if="!dash.latest.length">
                  <td
                    colspan="5"
                    class="inv-empty"
                  >
                    لا توجد إجازات بعد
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
              v-for="k in mostUsed"
              :key="k"
            >
              <button
                type="button"
                @click="openReport(k)"
              >
                <VIcon
                  icon="tabler-file-text"
                  size="18"
                />
                <span>{{ reports[k] }}</span>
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

    <VCard
      v-else
      class="inv-reports-detail"
    >
      <VCardText>
        <VDataTableServer
          v-mobile-cards
          :headers="columns"
          :items="rows.data"
          :items-length="rows.total"
          :items-per-page="rows.per_page"
          :page="rows.current_page"
          no-data-text="لا توجد بيانات"
        >
          <template #bottom>
            <div class="d-flex justify-center pa-4 pt-2">
              <InventoryPagination
                :model-value="rows.current_page || 1"
                :length="lastPage"
                @update:model-value="(page: number) => go({ page })"
              />
            </div>
          </template>
        </VDataTableServer>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
@use "@styles/reports-hub";
</style>
