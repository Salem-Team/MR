<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import InventoryPagination from '@/components/inventory/InventoryPagination.vue'
import { usePermission } from '@/composables/usePermission'

type ReportCard = {
  key: string
  title: string
  icon: string
  href?: string
  report?: string
}

const props = defineProps<{
  mode: 'hub' | 'report'
  report: string | null
  reports: Record<string, string>
  columns: { title: string; key: string }[]
  rows: { data: any[]; total: number; current_page: number; per_page: number }
  filters: Record<string, any>
  options: {
    warehouses: { id: number; name: string }[]
    items: { id: number; name: string }[]
    suppliers: { id: number; name: string }[]
    employees: { id: number; name: string }[]
    supplyStatuses: Record<string, string>
    assetStatuses: Record<string, string>
  }
}>()

const tab = ref(props.report || 'balances')
const hubSearch = ref('')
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
})

watch(() => props.report, (r) => {
  if (r)
    tab.value = r
})

const { hasPermission } = usePermission()

const reportCards: ReportCard[] = [
  { key: 'balances', title: 'أرصدة المخزون', icon: 'tabler-cubes', report: 'balances' },
  { key: 'movement', title: 'حركة الأصناف', icon: 'tabler-arrows-exchange-2', report: 'movement' },
  { key: 'shortage', title: 'نواقص المخزون', icon: 'tabler-alert-triangle', report: 'shortage' },
  { key: 'supply', title: 'أوامر التوريد', icon: 'tabler-shopping-cart', report: 'supply' },
  { key: 'summary', title: 'تقرير شامل', icon: 'tabler-chart-bar', href: '/reports/inventory/summary' },
  { key: 'assets', title: 'الأصول والعهد', icon: 'tabler-device-desktop', report: 'assets' },
  { key: 'suppliers', title: 'تقرير الموردين', icon: 'tabler-truck', href: '/inventory/supply?tab=suppliers' },
  { key: 'consumption', title: 'صرف حسب المشروع', icon: 'tabler-building-warehouse', report: 'consumption' },
]

const mostUsed = [
  { title: 'تقرير أرصدة الأصناف', report: 'balances', icon: 'tabler-file-text' },
  { title: 'تقرير حركة صنف', report: 'movement', icon: 'tabler-file-text' },
  { title: 'تقرير أوامر التوريد', report: 'supply', icon: 'tabler-file-text' },
  { title: 'تقرير الصرف حسب المشروع', report: 'consumption', icon: 'tabler-file-text' },
  { title: 'تقرير الأصول والعهد', report: 'assets', icon: 'tabler-file-text' },
]

const filteredCards = computed(() => {
  const q = hubSearch.value.trim()
  const cards = reportCards.filter(c => c.key !== 'suppliers' || hasPermission('warehouses.suppliers.view'))
  if (!q)
    return cards

  return cards.filter(c => c.title.includes(q))
})

const filteredMostUsed = computed(() => {
  const q = hubSearch.value.trim()
  if (!q)
    return mostUsed

  return mostUsed.filter(c => c.title.includes(q))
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

function openReport(report: string) {
  tab.value = report
  router.get('/inventory/reports', { report }, { preserveScroll: true })
}

function openCard(card: ReportCard) {
  if (card.href) {
    router.visit(card.href)

    return
  }
  if (card.report)
    openReport(card.report)
}

function backToHub() {
  router.get('/inventory/reports', {}, { preserveScroll: true })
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
    <!-- Hub: شبكة التقارير -->
    <template v-if="mode === 'hub'">
      <div class="inv-reports-toolbar">
        <VTextField
          v-model="hubSearch"
          class="inv-reports-search"
          placeholder="بحث عن تقرير..."
          prepend-inner-icon="tabler-search"
          hide-details
          density="comfortable"
          variant="outlined"
          rounded="lg"
        />

        <div class="inv-reports-toolbar__actions">
          <div class="inv-reports-badge">
            <VIcon
              icon="tabler-chart-bar"
              size="16"
            />
            التقارير
          </div>
          <VBtn
            v-if="hasPermission('warehouses.suppliers.view') && hasPermission('warehouses.suppliers.create')"
            class="inv-reports-add-btn"
            rounded="lg"
            prepend-icon="tabler-plus"
            @click="router.visit('/inventory/supply?tab=suppliers')"
          >
            إضافة مورد
          </VBtn>
        </div>
      </div>

      <div class="inv-reports-hero">
        <div class="inv-reports-hero__icon">
          <VIcon
            icon="tabler-stack-2"
            size="22"
          />
        </div>
        <div>
          <h1 class="inv-reports-hero__title">
            تقارير المخزون
          </h1>
          <p class="inv-reports-hero__subtitle">
            تقارير تفصيلية وتحليلية عن الأرصدة والحركات والأداء
          </p>
        </div>
      </div>

      <div class="inv-reports-body">
        <div class="inv-reports-grid">
          <button
            v-for="card in filteredCards"
            :key="card.key"
            type="button"
            class="inv-report-card"
            @click="openCard(card)"
          >
            <span class="inv-report-card__icon">
              <VIcon
                :icon="card.icon"
                size="36"
              />
            </span>
            <span class="inv-report-card__title">{{ card.title }}</span>
          </button>

          <div
            v-if="!filteredCards.length"
            class="inv-reports-empty"
          >
            لا توجد تقارير مطابقة للبحث
          </div>
        </div>

        <aside class="inv-reports-most-used">
          <div class="inv-reports-most-used__head">
            <VIcon
              icon="tabler-star-filled"
              size="18"
              class="inv-reports-most-used__star"
            />
            <h2>أكثر التقارير استخداماً</h2>
          </div>

          <ul class="inv-reports-most-used__list">
            <li
              v-for="item in filteredMostUsed"
              :key="item.report"
            >
              <button
                type="button"
                class="inv-reports-most-used__item"
                @click="openReport(item.report)"
              >
                <span class="inv-reports-most-used__item-main">
                  <VIcon
                    :icon="item.icon"
                    size="18"
                    class="text-medium-emphasis"
                  />
                  <span>{{ item.title }}</span>
                </span>
                <VIcon
                  icon="tabler-chevron-left"
                  size="18"
                  class="text-medium-emphasis"
                />
              </button>
            </li>
          </ul>
        </aside>
      </div>
    </template>

    <!-- Report detail: فلاتر + جدول -->
    <VCard
      v-else
      class="inv-reports-detail"
    >
      <VCardItem>
        <div class="d-flex flex-wrap align-center justify-space-between gap-3 w-100">
          <div class="d-flex align-center gap-2">
            <VBtn
              icon="tabler-arrow-right"
              variant="text"
              size="small"
              aria-label="العودة لتقارير المخزون"
              @click="backToHub"
            />
            <VCardTitle class="d-flex align-center gap-2 pa-0">
              <VIcon
                icon="tabler-report-analytics"
                size="24"
              />
              {{ activeReportTitle }}
            </VCardTitle>
          </div>
        <VRow
          dense
          class="flex-grow-1 flex-1-1"
          align="center"
        >
          <VCol
            v-if="['balances', 'shortage', 'consumption'].includes(tab)"
            cols="12"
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
            v-if="['balances', 'shortage', 'assets'].includes(tab)"
            cols="12"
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
            cols="12"
            md="2"
          >
            <VCheckbox
              v-model="f.low_only"
              label="النواقص فقط"
              hide-details
            />
          </VCol>
          <VCol
            v-if="tab === 'movement'"
            cols="12"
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
            v-if="['movement', 'supply', 'consumption'].includes(tab)"
            cols="6"
            md="2"
          >
            <VTextField
              v-model="f.from"
              type="date"
              label="من"
              hide-details
            />
          </VCol>
          <VCol
            v-if="['movement', 'supply', 'consumption'].includes(tab)"
            cols="6"
            md="2"
          >
            <VTextField
              v-model="f.to"
              type="date"
              label="إلى"
              hide-details
            />
          </VCol>
          <VCol
            v-if="tab === 'supply'"
            cols="12"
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
            cols="12"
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
            cols="12"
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
            cols="12"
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
          <VBtn
            variant="tonal"
            size="small"
            @click="backToHub"
          >
            كل التقارير
          </VBtn>
        </div>
      </VCardItem>

      <VTabs
        :model-value="tab"
        show-arrows
        @update:model-value="(v: unknown) => openReport(String(v))"
      >
        <VTab
          v-for="(title, key) in reports"
          :key="key"
          :value="key"
        >
          {{ title }}
        </VTab>
      </VTabs>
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
  </div>
</template>

<style scoped lang="scss">
.inv-reports-page {
  --inv-ink: #111111;
  --inv-muted: #6b7280;
  --inv-border: #e5e7eb;
  --inv-border-strong: #111111;
  --inv-surface: #ffffff;
  --inv-star: #f5c518;
  --inv-radius: 16px;
}

.inv-reports-toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  margin-bottom: 1.75rem;
}

.inv-reports-search {
  flex: 1 1 240px;
  max-width: 360px;
}

.inv-reports-toolbar__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem;
}

.inv-reports-badge {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.45rem 0.9rem;
  border-radius: 999px;
  background: var(--inv-ink);
  color: #fff;
  font-size: 0.875rem;
  font-weight: 600;
}

.inv-reports-add-btn {
  background: var(--inv-ink) !important;
  color: #fff !important;
  font-weight: 600;
}

.inv-reports-hero {
  display: flex;
  align-items: flex-start;
  gap: 0.85rem;
  margin-bottom: 1.5rem;
}

.inv-reports-hero__icon {
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  border-radius: 12px;
  background: var(--inv-ink);
  color: #fff;
  flex-shrink: 0;
}

.inv-reports-hero__title {
  margin: 0;
  font-size: 1.5rem;
  font-weight: 800;
  color: var(--inv-ink);
  line-height: 1.3;
}

.inv-reports-hero__subtitle {
  margin: 0.25rem 0 0;
  color: var(--inv-muted);
  font-size: 0.95rem;
}

.inv-reports-body {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 280px;
  gap: 1.25rem;
  align-items: start;
}

.inv-reports-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1rem;
}

.inv-report-card {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 0.85rem;
  min-height: 140px;
  padding: 1.25rem 1rem;
  border: 1.5px solid var(--inv-border);
  border-radius: var(--inv-radius);
  background: var(--inv-surface);
  color: var(--inv-ink);
  cursor: pointer;
  transition: border-color 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
  text-align: center;
  font: inherit;
}

.inv-report-card:hover,
.inv-report-card:focus-visible {
  border-color: var(--inv-border-strong);
  box-shadow: 0 8px 24px rgba(17, 17, 17, 0.08);
  transform: translateY(-2px);
  outline: none;
}

.inv-report-card:active {
  transform: scale(0.99);
}

.inv-report-card__icon {
  color: #9ca3af;
  line-height: 0;
}

.inv-report-card__title {
  font-size: 0.95rem;
  font-weight: 700;
}

.inv-reports-empty {
  grid-column: 1 / -1;
  padding: 2rem;
  text-align: center;
  color: var(--inv-muted);
  border: 1px dashed var(--inv-border);
  border-radius: var(--inv-radius);
}

.inv-reports-most-used {
  border: 1.5px solid var(--inv-border);
  border-radius: var(--inv-radius);
  background: var(--inv-surface);
  padding: 1rem 0.75rem;
}

.inv-reports-most-used__head {
  display: flex;
  align-items: center;
  gap: 0.45rem;
  padding: 0.35rem 0.5rem 0.85rem;
  border-bottom: 1px solid var(--inv-border);
  margin-bottom: 0.35rem;
}

.inv-reports-most-used__head h2 {
  margin: 0;
  font-size: 0.95rem;
  font-weight: 800;
  color: var(--inv-ink);
}

.inv-reports-most-used__star {
  color: var(--inv-star);
}

.inv-reports-most-used__list {
  list-style: none;
  margin: 0;
  padding: 0;
}

.inv-reports-most-used__item {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.75rem 0.5rem;
  border: 0;
  border-radius: 10px;
  background: transparent;
  color: var(--inv-ink);
  cursor: pointer;
  font: inherit;
  font-size: 0.875rem;
  font-weight: 600;
  text-align: start;
  transition: background 0.15s ease;
}

.inv-reports-most-used__item:hover,
.inv-reports-most-used__item:focus-visible {
  background: #f3f4f6;
  outline: none;
}

.inv-reports-most-used__item-main {
  display: inline-flex;
  align-items: center;
  gap: 0.55rem;
  min-width: 0;
}

.inv-reports-most-used__item-main span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

@media (max-width: 1199px) {
  .inv-reports-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (max-width: 959px) {
  .inv-reports-body {
    grid-template-columns: 1fr;
  }

  .inv-reports-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 599px) {
  .inv-reports-search {
    max-width: none;
    flex-basis: 100%;
  }

  .inv-reports-toolbar__actions {
    width: 100%;
    justify-content: space-between;
  }

  .inv-reports-grid {
    grid-template-columns: 1fr;
  }

  .inv-report-card {
    min-height: 120px;
  }
}

/* الوضع الداكن: الصفحة كانت تستخدم ألواناً فاتحة ثابتة */
:global(.v-theme--dark .inv-reports-page) {
  --inv-ink: #f1f5f9;
  --inv-muted: #94a3b8;
  --inv-border: rgba(255, 255, 255, 0.12);
  --inv-border-strong: #f1f5f9;
  --inv-surface: rgb(var(--v-theme-surface));
}

:global(.v-theme--dark .inv-reports-badge),
:global(.v-theme--dark .inv-reports-hero__icon) { color: #0f172a; }
:global(.v-theme--dark .inv-reports-add-btn) { color: #0f172a !important; }
:global(.v-theme--dark .inv-reports-most-used__item:hover),
:global(.v-theme--dark .inv-reports-most-used__item:focus-visible) { background: rgba(255, 255, 255, 0.06); }
</style>
