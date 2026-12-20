<script setup lang="ts">
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'
import InventoryPagination from '@/components/inventory/InventoryPagination.vue'

const props = defineProps<{
  warehouses: {
    data: any[]
    total: number
    current_page: number
    last_page: number
    per_page?: number
  }
  types: Record<string, string>
  stats?: {
    total: number
    main: number
    site: number
    inactive: number
  }
  filters: { search?: string; active?: string; type?: string }
}>()

const { hasPermission } = usePermission()
const { showConfirmDelete } = useDialog()
const nf = new Intl.NumberFormat('ar-EG')

const search = ref(props.filters?.search || '')
const activeFilter = ref(props.filters?.active || '')
const typeFilter = ref(props.filters?.type || '')

const stats = computed(() => props.stats ?? {
  total: props.warehouses?.total ?? 0,
  main: 0,
  site: 0,
  inactive: 0,
})

const kpiCards = computed(() => [
  { key: 'total', title: 'إجمالي المخازن', value: stats.value.total, filter: { type: '', active: '' } },
  { key: 'main', title: 'المخزن الرئيسي', value: stats.value.main, filter: { type: 'main', active: '' } },
  { key: 'site', title: 'مخازن مواقع', value: stats.value.site, filter: { type: 'site', active: '' } },
  { key: 'inactive', title: 'مخازن غير فعالة', value: stats.value.inactive, filter: { type: '', active: '0' } },
])

const activeOptions = [
  { title: 'الكل', value: '' },
  { title: 'فعال', value: '1' },
  { title: 'غير فعال', value: '0' },
]
const panelFiltersCount = computed(() => [activeFilter.value, typeFilter.value].filter(Boolean).length)
const showFilters = ref(panelFiltersCount.value > 0)

const headers = [
  { title: '#', key: 'index', sortable: false, width: '56px' },
  { title: 'اسم المخزن', key: 'name' },
  { title: 'النوع', key: 'type' },
  { title: 'الموقع', key: 'location' },
  { title: 'عدد الأصناف', key: 'inventory_items_count' },
  { title: 'إجمالي الرصيد', key: 'total_balance' },
  { title: 'الحالة', key: 'is_active' },
  { title: 'الإجراءات', key: 'actions', sortable: false, align: 'center' as const },
]

const typeChipMeta: Record<string, { label: string; color: string }> = {
  main: { label: 'رئيسي', color: 'info' },
  site: { label: 'مشروع', color: 'warning' },
  sub: { label: 'فرعي', color: 'error' },
}

function typeMeta(type: string, fallback?: string) {
  return typeChipMeta[type] ?? { label: fallback || type, color: 'secondary' }
}

function applyFilters(overrides: Record<string, string | number | undefined> = {}) {
  const nextType = overrides.type !== undefined ? String(overrides.type) : typeFilter.value
  const nextActive = overrides.active !== undefined ? String(overrides.active) : activeFilter.value
  const nextSearch = overrides.search !== undefined ? String(overrides.search) : search.value

  if (overrides.type !== undefined)
    typeFilter.value = String(overrides.type)
  if (overrides.active !== undefined)
    activeFilter.value = String(overrides.active)

  router.get('/inventory/warehouses', {
    search: nextSearch || undefined,
    active: nextActive || undefined,
    type: nextType || undefined,
    page: overrides.page || undefined,
  }, { preserveState: true, preserveScroll: true })
}

function goToPage(page: number) {
  applyFilters({ page })
}

function isKpiActive(card: { key: string; filter: { type: string; active: string } }) {
  if (card.key === 'total')
    return !typeFilter.value && !activeFilter.value
  if (card.key === 'inactive')
    return activeFilter.value === '0' && !typeFilter.value
  return typeFilter.value === card.filter.type && !activeFilter.value
}

function selectKpi(card: { key: string; filter: { type: string; active: string } }) {
  if (isKpiActive(card) && card.key !== 'total') {
    applyFilters({ type: '', active: '' })
    return
  }
  applyFilters(card.filter)
}

function rowNumber(index: number) {
  const page = props.warehouses?.current_page || 1
  const perPage = props.warehouses?.per_page || 15
  return (page - 1) * perPage + index + 1
}

async function deleteWarehouse(id: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا المخزن؟'))
    router.delete(`/inventory/warehouses/${id}`, { preserveScroll: true })
}

const hasWarehousesFilters = computed(() =>
  !!(String(search.value || '').trim() || activeFilter.value || typeFilter.value),
)

function resetWarehousesFilters() {
  search.value = ''
  activeFilter.value = ''
  typeFilter.value = ''
  router.get('/inventory/warehouses', {}, { preserveState: true, preserveScroll: true })
}

const emptyWarehousesDescription = computed(() =>
  hasWarehousesFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل المخازن.'
    : 'لم يُعرَّف أي مخزن بعد. يمكنك إضافة مخزناً جديداً وتنظيم المواقع والأصناف من هذه القائمة.',
)
</script>

<template>
  <Head title="المخازن" />

  <div class="warehouses-index index-page-layout inv-ui" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        title="المخازن"
        icon="tabler-building-warehouse"
      >
        <template #actions>
          <VBtn variant="tonal" color="white" class="header-btn" prepend-icon="tabler-file-export" href="/inventory/warehouses/export">
            تصدير Excel
          </VBtn>
          <TechnicalOfficeImportButton
            v-if="hasPermission('warehouses.main.create')" color="white" class="header-btn"
            url="/inventory/warehouses/import" template-url="/inventory/warehouses/template"
          />
          <VBtn
            v-if="hasPermission('warehouses.main.create')"
            color="white"
            class="header-btn"
            prepend-icon="tabler-plus"
            @click="router.visit('/inventory/warehouses/create')"
          >
            إضافة مخزن
          </VBtn>
        </template>
      </AppPageHeader>
    </div>

    <VCard
      class="warehouses-table-card"
      variant="flat"
    >
      <div class="inv-toolbar d-flex flex-wrap align-center gap-3 pa-3">
        <div class="d-flex align-center gap-2 me-auto">
          <VIcon icon="tabler-table" color="primary" />
          <h2 class="text-h6 font-weight-bold mb-0">
            قائمة المخازن
          </h2>
        </div>
        <AppTextField
          v-model="search"
          placeholder="بحث عن مخزن، موقع، أو مشروع..."
          aria-label="بحث في المخازن"
          class="inv-toolbar__search"
          prepend-inner-icon="tabler-search"
          density="compact"
          hide-details
          @keyup.enter="applyFilters()"
        />

        <VBadge :model-value="panelFiltersCount > 0" :content="panelFiltersCount" color="error">
          <VBtn
            variant="tonal"
            color="secondary"
            prepend-icon="tabler-filter"
            :aria-expanded="showFilters"
            aria-controls="warehouses-filter-panel"
            @click="showFilters = !showFilters"
          >
            فلاتر
          </VBtn>
        </VBadge>
      </div>
      <VDivider />
      <div v-show="showFilters" id="warehouses-filter-panel">
        <div class="d-flex flex-wrap align-center gap-3 pa-3">
          <AppSelect
            v-model="activeFilter"
            :items="activeOptions"
            class="filter-inline-12"
            aria-label="الحالة"
            placeholder="الحالة"
            @update:model-value="applyFilters()"
          />
          <AppSelect
            v-model="typeFilter"
            :items="[{ title: 'كل الأنواع', value: '' }, ...Object.entries(types || {}).map(([value, title]) => ({ title, value }))]"
            class="filter-inline-12"
            aria-label="النوع"
            placeholder="النوع"
            @update:model-value="applyFilters()"
          />
          <VBtn
            prepend-icon="tabler-filter"
            variant="outlined"
            @click="applyFilters()"
          >
            تطبيق
          </VBtn>
        </div>
        <VDivider />
      </div>
      <div v-if="hasWarehousesFilters" class="d-flex flex-wrap align-center gap-2 ma-3 pa-2 border border-dashed rounded-lg">
        <span class="text-caption font-weight-bold">الفلاتر المطبقة:</span>
        <VChip v-if="String(search || '').trim()" size="small" closable color="primary" variant="tonal" prepend-icon="tabler-search" @click:close="applyFilters({ search: '' }); search = ''">
          بحث: {{ search }}
        </VChip>
        <VChip v-if="activeFilter" size="small" closable color="primary" variant="tonal" prepend-icon="tabler-filter" @click:close="applyFilters({ active: '' })">
          الحالة: {{ activeOptions.find(i => i.value === activeFilter)?.title }}
        </VChip>
        <VChip v-if="typeFilter" size="small" closable color="primary" variant="tonal" prepend-icon="tabler-building-warehouse" @click:close="applyFilters({ type: '' })">
          النوع: {{ types?.[typeFilter] ?? typeFilter }}
        </VChip>
        <VBtn variant="text" color="secondary" size="small" prepend-icon="tabler-filter-off" @click="resetWarehousesFilters">
          إعادة تعيين
        </VBtn>
      </div>
      <div class="inv-toolbar d-flex flex-wrap align-center gap-2 pa-3">
        <VChip
          v-for="card in kpiCards"
          :key="card.key"
          color="primary"
          role="button"
          :variant="isKpiActive(card) ? 'flat' : 'outlined'"
          :prepend-icon="isKpiActive(card) ? 'tabler-check' : undefined"
          :aria-pressed="isKpiActive(card)"
          @click="selectKpi(card)"
        >
          {{ card.title }} ({{ nf.format(card.value) }})
        </VChip>
      </div>
      <VDivider />
      <VCardText>
        <VDataTableServer v-mobile-cards
          :headers="headers"
          :items="warehouses?.data || []"
          :items-length="warehouses?.total || 0"
          item-value="id"
          class="text-no-wrap warehouses-table"
          dir="rtl"
        >
          <template #item.index="{ index }">
            <span class="text-medium-emphasis">{{ rowNumber(index) }}</span>
          </template>

          <template #item.name="{ item }">
            <div class="d-flex flex-column">
              <span class="font-weight-medium">{{ item.name }}</span>
              <span
                v-if="item.code"
                class="text-caption text-medium-emphasis"
              >{{ item.code }}</span>
            </div>
          </template>

          <template #item.type="{ item }">
            <VChip
              :color="typeMeta(item.type, item.type_label).color"
              size="small"
              variant="tonal"
            >
              {{ typeMeta(item.type, item.type_label).label }}
            </VChip>
          </template>

          <template #item.location="{ item }">
            <span class="text-body-2">{{ item.location || item.client?.name || '—' }}</span>
          </template>

          <template #item.inventory_items_count="{ item }">
            <span class="text-body-2">{{ nf.format(item.inventory_items_count ?? 0) }}</span>
          </template>

          <template #item.total_balance="{ item }">
            <span class="text-body-2 font-weight-medium">{{ nf.format(item.total_balance ?? 0) }}</span>
          </template>

          <template #item.is_active="{ item }">
            <VChip
              :color="item.is_active ? 'success' : 'error'"
              size="small"
              variant="tonal"
            >
              {{ item.is_active ? 'فعال' : 'غير فعال' }}
            </VChip>
          </template>

          <template #item.actions="{ item }">
            <div class="d-flex align-center justify-center gap-1">
              <VBtn
                icon
                size="small"
                variant="text"
                color="secondary"
                aria-label="عرض"
                @click="router.visit(`/inventory/warehouses/${item.id}`)"
              >
                <VIcon size="20" icon="tabler-eye" />
              </VBtn>
              <VBtn
                v-if="hasPermission('warehouses.main.edit')"
                icon
                size="small"
                variant="text"
                color="secondary"
                aria-label="تعديل"
                @click="router.visit(`/inventory/warehouses/${item.id}/edit`)"
              >
                <VIcon size="20" icon="tabler-edit" />
              </VBtn>
              <VBtn
                v-if="hasPermission('warehouses.main.delete')"
                icon
                size="small"
                variant="text"
                color="error"
                aria-label="حذف"
                @click="deleteWarehouse(item.id)"
              >
                <VIcon size="20" icon="tabler-trash" />
              </VBtn>
            </div>
          </template>

          <template #no-data>
            <DsEmptyState
              compact
              title="لا توجد مخازن"
              :description="emptyWarehousesDescription"
              icon="tabler-building-warehouse"
            >
              <VBtn
                v-if="hasWarehousesFilters"
                variant="tonal"
                color="secondary"
                @click="resetWarehousesFilters"
              >
                مسح المرشحات
              </VBtn>
              <VBtn
                v-else-if="hasPermission('warehouses.main.create')"
                color="primary"
                prepend-icon="tabler-plus"
                @click="router.visit('/inventory/warehouses/create')"
              >
                إضافة مخزن
              </VBtn>
            </DsEmptyState>
          </template>

          <template #bottom>
            <div class="d-flex justify-center pa-4 pt-2">
<InventoryPagination
                :model-value="warehouses?.current_page || 1"
                :length="warehouses?.last_page || 1"
                @update:model-value="goToPage"
              />
</div>
          </template>
        </VDataTableServer>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
.warehouses-table-card {
  border: 1px solid rgba(var(--v-border-color), 0.14);
  border-radius: 16px;
}

.warehouses-table :deep(th) {
  font-weight: 600;
  white-space: nowrap;
}

.inv-toolbar__search {
  flex: 0 1 320px;
}

@media (max-width: 599px) {
  .inv-toolbar__search {
    flex-basis: 100%;
  }

  .inv-toolbar :deep(.v-btn),
  .inv-toolbar :deep(.v-chip) {
    min-block-size: 44px;
  }
}
</style>
