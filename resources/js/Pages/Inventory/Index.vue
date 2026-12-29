<script setup lang="ts">
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import { computed, ref, watch } from 'vue'
import { useDebounceFn } from '@vueuse/core'
import { Head, router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'
import InventoryPagination from '@/components/inventory/InventoryPagination.vue'
import DsTableCard from '@/components/DsTableCard.vue'

type StockStatus = 'available' | 'partial' | 'unavailable'
type CategoryRow = { name: string; count: number }

const props = defineProps<{
  inventoryItems: any
  inventoryStats: {
    total_items: number
    available: number
    partial: number
    out_of_stock: number
    total_quantity: number
    categories_count: number
    low_stock_count?: number
    low_stock_enabled?: boolean
    min_level?: number | null
  }
  categories: CategoryRow[] | string[]
  filters: {
    search?: string
    category?: string
    stock_status?: string
    per_page?: number | string
  }
}>()

const { hasAnyPermission } = usePermission()
const { showConfirmDelete } = useDialog()

const canCreateItem = computed(() => hasAnyPermission(['warehouses.items.create', 'inventory.items.create']))
const canEditItem = computed(() => hasAnyPermission(['warehouses.items.edit', 'inventory.items.edit']))
const canDeleteItem = computed(() => hasAnyPermission(['warehouses.items.delete', 'inventory.items.delete']))

const search = ref(props.filters?.search || '')
const categoryFilter = ref(props.filters?.category || '')
const stockStatusFilter = ref(props.filters?.stock_status || '')
const itemsPerPage = ref(Number(props.filters?.per_page) || props.inventoryItems?.per_page || 10)

watch(() => props.filters, f => {
  categoryFilter.value = f?.category || ''
  stockStatusFilter.value = f?.stock_status || ''
  if (f?.per_page)
    itemsPerPage.value = Number(f.per_page)
}, { deep: true })

const nf = new Intl.NumberFormat('en-US')

const inventoryHeaders = [
  { title: '#', key: 'index', sortable: false, width: '56px' },
  { title: 'كود الصنف', key: 'code', width: '120px' },
  { title: 'اسم الصنف', key: 'name' },
  { title: 'الحالة', key: 'stock_status', width: '150px' },
  { title: 'التصنيف', key: 'category' },
  { title: 'الوحدة', key: 'unit', width: '90px' },
  { title: 'المخزن', key: 'warehouse', sortable: false },
  { title: 'الرصيد الحالي', key: 'quantity', width: '120px' },
  { title: 'الحد الأدنى', key: 'min_level', width: '110px' },
  { title: 'الإجراءات', key: 'actions', sortable: false, width: '90px', align: 'center' as const },
]

const categoryList = computed<CategoryRow[]>(() => {
  const raw = props.categories || []
  if (!raw.length)
    return []
  if (typeof raw[0] === 'string')
    return (raw as string[]).filter(Boolean).map(name => ({ name, count: 0 }))
  return raw as CategoryRow[]
})

const categoryOptions = computed(() => [
  { title: `كل التصنيفات (${props.inventoryStats.total_items})`, value: '' },
  ...categoryList.value.map(c => ({ title: c.count ? `${c.name} (${c.count})` : c.name, value: c.name })),
])

const stockMeta: Record<StockStatus, { title: string; color: string; icon: string }> = {
  available: { title: 'متوفر', color: 'success', icon: 'tabler-circle-check' },
  partial: { title: 'متوفر جزئياً', color: 'warning', icon: 'tabler-alert-triangle' },
  unavailable: { title: 'غير متوفر', color: 'error', icon: 'tabler-x' },
}

const kpiCards = computed(() => [
  { key: '', title: 'إجمالي الأصناف', value: props.inventoryStats.total_items },
  { key: 'available', title: 'أصناف متوفرة', value: props.inventoryStats.available },
  { key: 'partial', title: 'أصناف متوفرة جزئياً', value: props.inventoryStats.partial },
  { key: 'unavailable', title: 'أصناف غير متوفرة', value: props.inventoryStats.out_of_stock },
])


const perPageItems = [
  { title: '10 صفوف', value: 10 },
  { title: '15 صف', value: 15 },
  { title: '25 صف', value: 25 },
  { title: '50 صف', value: 50 },
]

function inventoryQuery(extra: Record<string, unknown> = {}) {
  return {
    search: search.value || undefined,
    category: categoryFilter.value || undefined,
    stock_status: stockStatusFilter.value || undefined,
    per_page: itemsPerPage.value || undefined,
    ...extra,
  }
}

function applyInventoryFilters(page?: number) {
  router.get('/inventory/items', {
    ...inventoryQuery(),
    page: page || undefined,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const searchSoon = useDebounceFn(() => applyInventoryFilters(1), 400)

function selectStockStatus(status: string) {
  stockStatusFilter.value = stockStatusFilter.value === status ? '' : status
  applyInventoryFilters(1)
}

const hasInventoryItemsFilters = computed(() =>
  !!(String(search.value || '').trim() || categoryFilter.value || stockStatusFilter.value),
)

function resetInventoryItemsFilters() {
  search.value = ''
  categoryFilter.value = ''
  stockStatusFilter.value = ''
  router.get('/inventory/items', { per_page: itemsPerPage.value || undefined }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const emptyInventoryItemsDescription = computed(() =>
  hasInventoryItemsFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل الأصناف.'
    : 'لم تُسجَّل أي أصناف بعد. يمكنك إضافة أول صنف ومتابعة الأرصدة من هذه القائمة.',
)

function clearStockStatusFilter() {
  stockStatusFilter.value = ''
  applyInventoryFilters(1)
}

function changePerPage(per: number) {
  itemsPerPage.value = per
  applyInventoryFilters(1)
}

function printItems() {
  window.print()
}

function rowIndex(index: number) {
  const page = props.inventoryItems?.current_page || 1
  const per = props.inventoryItems?.per_page || itemsPerPage.value || 10
  return (page - 1) * per + index + 1
}

async function deleteInventoryItem(id: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا الصنف؟')) {
    router.delete(`/inventory/items/${id}`, {
      preserveScroll: true,
      onSuccess: () => router.reload(),
    })
  }
}

const itemChips = computed(() => [
  String(search.value || '').trim() && { label: `بحث: ${search.value}`, search: true, clear: () => { search.value = ''; applyInventoryFilters(1) } },
  categoryFilter.value && { label: `التصنيف: ${categoryFilter.value}`, clear: () => { categoryFilter.value = ''; applyInventoryFilters(1) } },
  stockStatusFilter.value && { label: `الحالة: ${stockMeta[stockStatusFilter.value as StockStatus]?.title}`, clear: clearStockStatusFilter },
].filter(Boolean) as Array<{ label: string; clear: () => void; search?: boolean }>)

</script>

<template>
  <Head title="الأصناف والخامات" />

  <div class="items-page premium-page-container inv-ui" dir="rtl">
    <!-- عنوان الصفحة -->
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        title="الأصناف والخامات"
        icon="tabler-package"
      >
        <template #actions>
            <VBtn
              variant="tonal"
              color="white"
              class="header-btn"
              prepend-icon="tabler-printer"
              @click="printItems"
            >
              طباعة
            </VBtn>
            <VBtn variant="tonal" color="white" class="header-btn" prepend-icon="tabler-file-export" href="/inventory/items/export">
              تصدير Excel
            </VBtn>
            <TechnicalOfficeImportButton
              v-if="canCreateItem" color="white" class="header-btn"
              url="/inventory/items/import" template-url="/inventory/items/template"
            />
            <VBtn
              v-if="canCreateItem"
              color="white"
              class="header-btn"
              prepend-icon="tabler-plus"
              @click="router.visit('/inventory/items/create')"
            >
              إضافة صنف
            </VBtn>
        </template>
      </AppPageHeader>
    </div>

      <DsTableCard
      title="قائمة الأصناف"
      class="items-table-card"
      :chips="itemChips"
      @reset="resetInventoryItemsFilters"
      body-class="pa-0"
    >
      <template #search>
        <VTextField
          v-model="search"
          placeholder="بحث في الأصناف..."
          aria-label="بحث في الأصناف"
          prepend-inner-icon="tabler-search"
          hide-details
          density="compact"
          variant="outlined"
          rounded="lg"
          class="inv-toolbar__search"
          clearable
          @update:model-value="searchSoon"
          @keyup.enter="applyInventoryFilters(1)"
        />
      </template>
      <template #filters>
        <VSelect
          v-model="categoryFilter"
          :items="categoryOptions"
          aria-label="التصنيف"
          hide-details
          density="compact"
          variant="outlined"
          rounded="lg"
          style="max-inline-size: 240px; min-inline-size: 180px"
          @update:model-value="applyInventoryFilters(1)"
        />
      </template>
              <div class="inv-toolbar items-table-card__tools d-flex flex-wrap align-center gap-2 pa-3">
                <VChip
                  v-for="card in kpiCards"
                  :key="card.key || 'total'"
                  color="primary"
                  role="button"
                  :variant="(card.key ? stockStatusFilter === card.key : !stockStatusFilter) ? 'flat' : 'outlined'"
                  :prepend-icon="(card.key ? stockStatusFilter === card.key : !stockStatusFilter) ? 'tabler-check' : undefined"
                  :aria-pressed="(card.key ? stockStatusFilter === card.key : !stockStatusFilter)"
                  @click="card.key ? selectStockStatus(card.key) : clearStockStatusFilter()"
                >
                  {{ card.title }} ({{ nf.format(card.value) }})
                </VChip>
              </div>
              <VDivider />
              <VCardText class="pa-4 pb-2">
                    <VDataTableServer v-mobile-cards
                      :headers="inventoryHeaders"
                      :items="inventoryItems?.data || []"
                      :items-length="inventoryItems?.total || 0"
                      :page="inventoryItems?.current_page || 1"
                      :items-per-page="inventoryItems?.per_page || itemsPerPage"
                      item-value="id"
                      class="items-table text-no-wrap"
                      dir="rtl"
                    >
                      <template #item.index="{ index }">
                        <span class="text-medium-emphasis">{{ rowIndex(index) }}</span>
                      </template>

                      <template #item.code="{ item }">
                        <span class="font-weight-medium text-medium-emphasis">{{ item.code }}</span>
                      </template>

                      <template #item.name="{ item }">
                        <div class="d-flex align-center gap-3 py-1">
                          <VAvatar
                            v-if="item.image"
                            size="40"
                            rounded="lg"
                            :image="item.image"
                          />
                          <VAvatar
                            v-else
                            size="40"
                            rounded="lg"
                            color="secondary"
                            variant="tonal"
                          >
                            <VIcon icon="tabler-package" size="20" />
                          </VAvatar>
                          <span class="text-body-2 font-weight-medium">{{ item.name }}</span>
                        </div>
                      </template>

                      <template #item.category="{ item }">
                        <span class="text-body-2">{{ item.category || '—' }}</span>
                      </template>

                      <template #item.unit="{ item }">
                        <span class="text-body-2">{{ item.unit || '—' }}</span>
                      </template>

                      <template #item.warehouse="{ item }">
                        <span class="text-body-2" :class="{ 'text-warning': !item.warehouse }">{{ item.warehouse ?? 'غير محدد' }}</span>
                      </template>

                      <template #item.quantity="{ item }">
                        <span class="text-body-2 font-weight-medium">{{ nf.format(item.quantity ?? 0) }}</span>
                        <div v-if="item.reserved > 0" class="text-caption text-medium-emphasis">محجوز {{ nf.format(item.reserved) }}</div>
                      </template>

                      <template #item.min_level="{ item }">
                        <span class="text-body-2 text-medium-emphasis">
                          {{ item.min_level != null ? nf.format(item.min_level) : '—' }}
                        </span>
                      </template>

                      <template #item.stock_status="{ item }">
                        <VChip
                          :color="stockMeta[item.stock_status as StockStatus]?.color || 'secondary'"
                          :prepend-icon="stockMeta[item.stock_status as StockStatus]?.icon"
                          size="small"
                          variant="tonal"
                          label
                        >
                          {{ stockMeta[item.stock_status as StockStatus]?.title || item.stock_status }}
                        </VChip>
                      </template>

                      <template #item.actions="{ item }">
                        <div class="d-flex align-center justify-center gap-1">
                          <VBtn
                            class="rounded-lg"
                            icon
                            size="small"
                            variant="tonal"
                            color="primary"
                            aria-label="عرض"
                            @click="router.visit(`/inventory/items/${item.id}`)"
                          >
                            <VIcon icon="tabler-eye" size="20" />
                          </VBtn>
                          <VBtn
                            class="rounded-lg"
                            v-if="canEditItem"
                            icon
                            size="small"
                            variant="tonal"
                            color="info"
                            aria-label="تعديل"
                            @click="router.visit(`/inventory/items/${item.id}/edit`)"
                          >
                            <VIcon icon="tabler-edit" size="20" />
                          </VBtn>
                          <VBtn
                            class="rounded-lg"
                            v-if="canDeleteItem"
                            icon
                            size="small"
                            variant="tonal"
                            color="error"
                            aria-label="حذف"
                            @click="deleteInventoryItem(item.id)"
                          >
                            <VIcon icon="tabler-trash" size="20" />
                          </VBtn>
                        </div>
                      </template>

                      <template #no-data>
                        <DsEmptyState
                          compact
                          title="لا توجد أصناف"
                          :description="emptyInventoryItemsDescription"
                          icon="tabler-package"
                        >
                          <VBtn
                            v-if="hasInventoryItemsFilters"
                            variant="tonal"
                            color="secondary"
                            @click="resetInventoryItemsFilters"
                          >
                            مسح المرشحات
                          </VBtn>
                          <VBtn
                            v-else-if="canCreateItem"
                            color="grey-darken-4"
                            prepend-icon="tabler-plus"
                            @click="router.visit('/inventory/items/create')"
                          >
                            إضافة صنف
                          </VBtn>
                        </DsEmptyState>
                      </template>

                      <template #bottom>
                        <div class="d-flex justify-center pa-4 pt-2">
      <InventoryPagination
                              :model-value="inventoryItems?.current_page || 1"
                              :length="inventoryItems?.last_page || 1"
                              @update:model-value="(p: number) => applyInventoryFilters(p)"
                            />
      </div>
                      </template>
                    </VDataTableServer>
                  </VCardText>
    </DsTableCard>
  </div>
</template>

<style scoped>
.items-page {
  min-block-size: 100%;
}

.items-table-card {
  border-radius: 14px !important;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04) !important;
}

.items-table-card__tools {
  width: 100%;
}

.items-table :deep(th) {
  font-weight: 600 !important;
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

@media print {
  .items-table-card__tools,
  .items-table-card .v-btn,
  .inv-pagination,
  .v-navigation-drawer,
  .layout-navbar {
    display: none !important;
  }
}
</style>
