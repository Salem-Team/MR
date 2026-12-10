<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'
import InventoryPagination from '@/components/inventory/InventoryPagination.vue'

type StockStatus = 'available' | 'partial' | 'unavailable'
type CategoryRow = { name: string; count: number }

const props = defineProps<{
  activeTab: 'inventory' | 'assets'
  inventoryItems: any
  assets: any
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
  assetStats: {
    total_assets: number
    available: number
    assigned: number
    maintenance: number
    out_of_order: number
    broken: number
    retired: number
  }
  categories: CategoryRow[] | string[]
  users: Array<{ id: number; name: string; email: string }>
  filters: {
    search?: string
    category?: string
    stock_status?: string
    asset_search?: string
    asset_status?: string
    per_page?: number | string
  }
}>()

const { hasAnyPermission } = usePermission()
const { showConfirmDelete } = useDialog()

const canCreateItem = computed(() => hasAnyPermission(['warehouses.items.create', 'inventory.items.create']))
const canEditItem = computed(() => hasAnyPermission(['warehouses.items.edit', 'inventory.items.edit']))
const canDeleteItem = computed(() => hasAnyPermission(['warehouses.items.delete', 'inventory.items.delete']))

const activeTab = ref(props.activeTab || 'inventory')
const search = ref(props.filters?.search || '')
const categoryFilter = ref(props.filters?.category || '')
const stockStatusFilter = ref(props.filters?.stock_status || '')
const assetSearch = ref(props.filters?.asset_search || '')
const assetStatusFilter = ref(props.filters?.asset_status || '')
const itemsPerPage = ref(Number(props.filters?.per_page) || props.inventoryItems?.per_page || 10)

watch(() => props.activeTab, v => { activeTab.value = v || 'inventory' })
watch(() => props.filters, f => {
  search.value = f?.search || ''
  categoryFilter.value = f?.category || ''
  stockStatusFilter.value = f?.stock_status || ''
  assetSearch.value = f?.asset_search || ''
  assetStatusFilter.value = f?.asset_status || ''
  if (f?.per_page)
    itemsPerPage.value = Number(f.per_page)
}, { deep: true })

const nf = new Intl.NumberFormat('ar-EG')

const inventoryHeaders = [
  { title: '#', key: 'index', sortable: false, width: '56px' },
  { title: 'كود الصنف', key: 'code', width: '120px' },
  { title: 'اسم الصنف', key: 'name' },
  { title: 'التصنيف', key: 'category' },
  { title: 'الوحدة', key: 'unit', width: '90px' },
  { title: 'الرصيد الحالي', key: 'quantity', width: '120px' },
  { title: 'الحد الأدنى', key: 'min_level', width: '110px' },
  { title: 'الحالة', key: 'stock_status', width: '150px' },
  { title: 'الإجراءات', key: 'actions', sortable: false, width: '90px', align: 'center' as const },
]

const assetHeaders = [
  { title: 'رقم الأصل', key: 'asset_tag', width: '140px' },
  { title: 'الرقم التسلسلي', key: 'serial_number', width: '150px' },
  { title: 'العنصر', key: 'inventory_item', width: '200px' },
  { title: 'الحالة الفنية', key: 'condition', width: '130px' },
  { title: 'حالة الأصل', key: 'status', width: '130px' },
  { title: 'الموقع', key: 'location', width: '200px' },
  { title: 'المعين إلى', key: 'assigned_user', width: '180px' },
  { title: 'الإجراءات', key: 'actions', sortable: false, width: '120px', align: 'center' as const },
]

const categoryList = computed<CategoryRow[]>(() => {
  const raw = props.categories || []
  if (!raw.length)
    return []
  if (typeof raw[0] === 'string')
    return (raw as string[]).filter(Boolean).map(name => ({ name, count: 0 }))
  return raw as CategoryRow[]
})

const categoryTotal = computed(() => props.inventoryStats.total_items)

const assetStatusOptions = [
  { title: 'الكل', value: '' },
  { title: 'متاح', value: 'available' },
  { title: 'معين', value: 'assigned' },
  { title: 'في الصيانة', value: 'maintenance' },
  { title: 'متعطل', value: 'out_of_order' },
  { title: 'تالف', value: 'broken' },
  { title: 'متقاعد', value: 'retired' },
]

const stockMeta: Record<StockStatus, { title: string; color: string; icon: string }> = {
  available: { title: 'متوفر', color: 'success', icon: 'tabler-circle-check' },
  partial: { title: 'متوفر جزئياً', color: 'warning', icon: 'tabler-alert-triangle' },
  unavailable: { title: 'غير متوفر', color: 'error', icon: 'tabler-x' },
}

const kpiCards = computed(() => [
  {
    key: '',
    title: 'إجمالي الأصناف',
    value: props.inventoryStats.total_items,
    color: 'default',
    icon: 'tabler-package',
  },
  {
    key: 'available',
    title: 'أصناف متوفرة',
    value: props.inventoryStats.available,
    color: 'success',
    icon: 'tabler-circle-check',
  },
  {
    key: 'partial',
    title: 'أصناف متوفرة جزئياً',
    value: props.inventoryStats.partial,
    color: 'warning',
    icon: 'tabler-alert-triangle',
  },
  {
    key: 'unavailable',
    title: 'أصناف غير متوفرة',
    value: props.inventoryStats.out_of_stock,
    color: 'error',
    icon: 'tabler-circle-x',
  },
])

const perPageItems = [
  { title: '10 صفوف', value: 10 },
  { title: '15 صف', value: 15 },
  { title: '25 صف', value: 25 },
  { title: '50 صف', value: 50 },
]

function categoryIcon(name: string) {
  const n = (name || '').toLowerCase()
  if (/بناء|خرسان|طوب|أسمنت|اسمنت/.test(n))
    return 'tabler-building'
  if (/تشطيب|ديكور|أرضي|ارضيات|سيرام|بورسل/.test(n))
    return 'tabler-paint'
  if (/كهرب|إضاء|اضاء|لمبة|ليد|إنارة|انارة/.test(n))
    return 'tabler-bulb'
  if (/سباك|مواسير|صرف|مياه/.test(n))
    return 'tabler-droplet'
  if (/دهان|طلاء|كيما|صبغ/.test(n))
    return 'tabler-flask'
  if (/سقف|جبس|جبسم|ألواح|الواح/.test(n))
    return 'tabler-layout'
  return 'tabler-box'
}

function switchTab(tab: 'inventory' | 'assets') {
  activeTab.value = tab
  router.get('/inventory/items', { tab }, {
    preserveState: true,
    preserveScroll: true,
  })
}

function inventoryQuery(extra: Record<string, unknown> = {}) {
  return {
    tab: 'inventory' as const,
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

function selectCategory(name: string) {
  categoryFilter.value = name
  applyInventoryFilters(1)
}

function selectStockStatus(status: string) {
  stockStatusFilter.value = stockStatusFilter.value === status ? '' : status
  applyInventoryFilters(1)
}

function applyAssetFilters(page?: number) {
  router.get('/inventory/items', {
    tab: 'assets',
    asset_search: assetSearch.value || undefined,
    asset_status: assetStatusFilter.value || undefined,
    per_page: itemsPerPage.value || undefined,
    page: page || undefined,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const hasInventoryItemsFilters = computed(() =>
  !!(String(search.value || '').trim() || categoryFilter.value || stockStatusFilter.value),
)

function resetInventoryItemsFilters() {
  search.value = ''
  categoryFilter.value = ''
  stockStatusFilter.value = ''
  router.get('/inventory/items', { tab: 'inventory', per_page: itemsPerPage.value || undefined }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const emptyInventoryItemsDescription = computed(() =>
  hasInventoryItemsFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل الأصناف.'
    : 'لم تُسجَّل أي أصناف بعد. يمكنك إضافة أول صنف ومتابعة الأرصدة من هذه القائمة.',
)

const hasInventoryAssetsFilters = computed(() =>
  !!(String(assetSearch.value || '').trim() || assetStatusFilter.value),
)

function resetInventoryAssetsFilters() {
  assetSearch.value = ''
  assetStatusFilter.value = ''
  router.get('/inventory/items', { tab: 'assets', per_page: itemsPerPage.value || undefined }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const emptyInventoryAssetsDescription = computed(() =>
  hasInventoryAssetsFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل الأصول.'
    : 'لم تُسجَّل أي أصول بعد. يمكنك إدارتها من صفحة الأصول والعهد.',
)

function clearStockStatusFilter() {
  stockStatusFilter.value = ''
  applyInventoryFilters(1)
}

function changePerPage(per: number) {
  itemsPerPage.value = per
  if (activeTab.value === 'assets')
    applyAssetFilters(1)
  else
    applyInventoryFilters(1)
}

function exportItems() {
  window.location.href = '/inventory/reports/export?report=balances'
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

async function deleteAsset(id: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا الأصل؟')) {
    router.delete(`/inventory/assets/${id}`, {
      preserveScroll: true,
      onSuccess: () => router.reload(),
    })
  }
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    available: 'success',
    assigned: 'primary',
    maintenance: 'warning',
    out_of_order: 'error',
    broken: 'error',
    retired: 'secondary',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    available: 'متاح',
    assigned: 'معين',
    maintenance: 'في الصيانة',
    out_of_order: 'متعطل',
    broken: 'تالف',
    retired: 'متقاعد',
  }
  return labels[status] || 'غير محدد'
}

function getConditionColor(condition: string) {
  const colors: Record<string, string> = {
    new: 'success',
    good: 'primary',
    fair: 'warning',
    damaged: 'error',
    retired: 'secondary',
  }
  return colors[condition] || 'secondary'
}

function getConditionLabel(condition: string) {
  const labels: Record<string, string> = {
    new: 'جديد',
    good: 'جيد',
    fair: 'متوسط',
    damaged: 'تالف',
    retired: 'متقاعد',
  }
  return labels[condition] || condition
}
</script>

<template>
  <Head title="الأصناف والخامات" />

  <div class="items-page premium-page-container inv-ui" dir="rtl">
    <!-- عنوان الصفحة -->
    <AppPageHeader
      variant="ink"
      title="الأصناف والخامات"
      subtitle="إدارة أرصدة الأصناف، التصنيفات، وحالة التوفر في المخزون"
      icon="tabler-package"
    >
      <template #actions>
        <template v-if="activeTab === 'inventory'">
          <VBtn
            variant="outlined"
            color="secondary"
            prepend-icon="tabler-printer"
            rounded="lg"
            @click="printItems"
          >
            طباعة
          </VBtn>
          <VBtn
            variant="outlined"
            color="secondary"
            prepend-icon="tabler-file-spreadsheet"
            rounded="lg"
            @click="exportItems"
          >
            تصدير
          </VBtn>
          <VBtn
            v-if="canCreateItem"
            variant="outlined"
            color="secondary"
            prepend-icon="tabler-file-import"
            rounded="lg"
          >
            استيراد
          </VBtn>
          <VBtn
            v-if="canCreateItem"
            class="inv-primary-btn"
            prepend-icon="tabler-plus"
            rounded="lg"
            @click="router.visit('/inventory/items/create')"
          >
            إضافة صنف
          </VBtn>
        </template>
        <template v-else>
          <VBtn
            variant="outlined"
            color="secondary"
            rounded="lg"
            prepend-icon="tabler-external-link"
            @click="router.visit('/assets')"
          >
            صفحة الأصول
          </VBtn>
          <VBtn
            v-if="canCreateItem"
            class="inv-primary-btn"
            prepend-icon="tabler-plus"
            rounded="lg"
            @click="router.visit('/inventory/assets/create')"
          >
            إضافة أصل
          </VBtn>
        </template>
      </template>
      <template #after>
        <VTabs
          :model-value="activeTab"
          class="items-page__tabs mb-3"
          density="comfortable"
          @update:model-value="(v: unknown) => switchTab(String(v) as 'inventory' | 'assets')"
        >
          <VTab value="inventory" prepend-icon="tabler-package">
            الأصناف
          </VTab>
          <VTab value="assets" prepend-icon="tabler-device-desktop">
            الأصول
          </VTab>
        </VTabs>
        <div v-if="activeTab === 'assets'" class="d-flex flex-wrap align-center gap-2">
          <AppTextField
            v-model="assetSearch"
            placeholder="ابحث عن أصل، رقم تسلسلي، موقع..."
            prepend-inner-icon="tabler-search"
            density="compact"
            hide-details
            class="items-table-card__search"
            @keyup.enter="applyAssetFilters(1)"
          />
          <AppSelect
            v-model="assetStatusFilter"
            :items="assetStatusOptions"
            placeholder="حالة الأصل"
            density="compact"
            hide-details
            style="min-inline-size: 160px"
            @update:model-value="applyAssetFilters(1)"
          />
        </div>
      </template>
    </AppPageHeader>

    <template v-if="activeTab === 'inventory'">
      <!-- بطاقات الإحصائيات -->
      <VRow class="mb-4">
        <VCol
          v-for="card in kpiCards"
          :key="card.key || 'total'"
          cols="12"
          sm="6"
          md="3"
        >
          <VCard
            class="items-kpi h-100"
            :class="[
              `items-kpi--${card.color}`,
              stockStatusFilter === card.key || (!card.key && !stockStatusFilter) ? 'items-kpi--active' : '',
            ]"
            @click="card.key ? selectStockStatus(card.key) : clearStockStatusFilter()"
          >
            <VCardText class="d-flex align-center justify-space-between gap-3 pa-5">
              <div>
                <div class="text-body-2 text-medium-emphasis mb-1">
                  {{ card.title }}
                </div>
                <div class="text-h4 font-weight-bold">
                  {{ nf.format(card.value) }}
                </div>
              </div>
              <VAvatar
                :color="card.color === 'default' ? 'secondary' : card.color"
                variant="tonal"
                size="48"
                rounded="lg"
              >
                <VIcon :icon="card.icon" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <VRow>
        <!-- الجدول + شريط الأدوات (يمين في RTL بجانب القائمة) -->
        <VCol cols="12" md="9" lg="9">
          <div class="items-table-card__tools d-flex flex-wrap align-center gap-2 mb-3">
            <VBtn
              variant="outlined"
              color="secondary"
              prepend-icon="tabler-filter"
              rounded="lg"
              @click="applyInventoryFilters(1)"
            >
              تصفية
            </VBtn>
            <VTextField
              v-model="search"
              placeholder="بحث في الأصناف..."
              prepend-inner-icon="tabler-search"
              hide-details
              density="compact"
              variant="outlined"
              rounded="lg"
              class="items-table-card__search"
              clearable
              @keyup.enter="applyInventoryFilters(1)"
              @click:clear="search = ''; applyInventoryFilters(1)"
            />
            <VBtn
              v-if="hasInventoryItemsFilters"
              variant="text"
              color="secondary"
              prepend-icon="tabler-filter-off"
              rounded="lg"
              @click="resetInventoryItemsFilters"
            >
              مسح
            </VBtn>
          </div>

          <VCard class="items-table-card">
            <VCardText class="pa-4 pb-2">
              <VDataTableServer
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

                <template #item.quantity="{ item }">
                  <span class="text-body-2 font-weight-medium">{{ nf.format(item.quantity ?? 0) }}</span>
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
                      icon
                      size="small"
                      variant="text"
                      color="secondary"
                      aria-label="عرض"
                      @click="router.visit(`/inventory/items/${item.id}`)"
                    >
                      <VIcon icon="tabler-eye" size="20" />
                    </VBtn>
                    <VBtn
                      v-if="canEditItem"
                      icon
                      size="small"
                      variant="text"
                      color="secondary"
                      aria-label="تعديل"
                      @click="router.visit(`/inventory/items/${item.id}/edit`)"
                    >
                      <VIcon icon="tabler-edit" size="20" />
                    </VBtn>
                    <VBtn
                      v-if="canDeleteItem"
                      icon
                      size="small"
                      variant="text"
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
          </VCard>
        </VCol>

        <!-- تصنيفات الأصناف: شمال الشاشة في RTL (العمود الثاني) -->
        <VCol cols="12" md="3" lg="3">
          <VCard class="items-categories h-100">
            <VCardItem class="pb-2">
              <VCardTitle class="text-body-1 font-weight-bold">
                تصنيفات الأصناف
              </VCardTitle>
            </VCardItem>
            <VCardText class="pt-0">
              <VList density="comfortable" class="items-categories__list pa-0" nav>
                <VListItem
                  :active="!categoryFilter"
                  rounded="lg"
                  class="mb-1"
                  @click="selectCategory('')"
                >
                  <template #prepend>
                    <VAvatar size="32" color="secondary" variant="tonal" rounded="lg" class="me-2">
                      <VIcon icon="tabler-layout-grid" size="18" />
                    </VAvatar>
                  </template>
                  <VListItemTitle class="text-body-2">
                    كل التصنيفات
                  </VListItemTitle>
                  <template #append>
                    <span class="text-caption text-medium-emphasis">({{ nf.format(categoryTotal) }})</span>
                  </template>
                </VListItem>

                <VListItem
                  v-for="cat in categoryList"
                  :key="cat.name"
                  :active="categoryFilter === cat.name"
                  rounded="lg"
                  class="mb-1"
                  @click="selectCategory(cat.name)"
                >
                  <template #prepend>
                    <VAvatar size="32" color="secondary" variant="tonal" rounded="lg" class="me-2">
                      <VIcon :icon="categoryIcon(cat.name)" size="18" />
                    </VAvatar>
                  </template>
                  <VListItemTitle class="text-body-2 text-truncate">
                    {{ cat.name }}
                  </VListItemTitle>
                  <template #append>
                    <span class="text-caption text-medium-emphasis">({{ nf.format(cat.count) }})</span>
                  </template>
                </VListItem>
              </VList>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>
    </template>

    <!-- تبويب الأصول (موجود مسبقاً) -->
    <template v-else>
      <VRow class="mb-4">
        <VCol cols="12" sm="6" md="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-body-2 text-medium-emphasis mb-1">إجمالي الأصول</div>
                <div class="text-h4 font-weight-bold">{{ nf.format(assetStats.total_assets) }}</div>
              </div>
              <VAvatar color="primary" variant="tonal" size="48" rounded="lg">
                <VIcon icon="tabler-device-desktop" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="12" sm="6" md="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-body-2 text-medium-emphasis mb-1">متاح</div>
                <div class="text-h4 font-weight-bold text-success">{{ nf.format(assetStats.available) }}</div>
              </div>
              <VAvatar color="success" variant="tonal" size="48" rounded="lg">
                <VIcon icon="tabler-check" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="12" sm="6" md="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-body-2 text-medium-emphasis mb-1">معين</div>
                <div class="text-h4 font-weight-bold">{{ nf.format(assetStats.assigned) }}</div>
              </div>
              <VAvatar color="primary" variant="tonal" size="48" rounded="lg">
                <VIcon icon="tabler-user" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="12" sm="6" md="3">
          <VCard>
            <VCardText class="d-flex align-center justify-space-between">
              <div>
                <div class="text-body-2 text-medium-emphasis mb-1">صيانة / متعطل</div>
                <div class="text-h4 font-weight-bold text-warning">
                  {{ nf.format(assetStats.maintenance + assetStats.out_of_order + assetStats.broken) }}
                </div>
              </div>
              <VAvatar color="warning" variant="tonal" size="48" rounded="lg">
                <VIcon icon="tabler-tools" size="24" />
              </VAvatar>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <VCard>
        <VCardText>
          <VDataTableServer
            :headers="assetHeaders"
            :items="assets?.data || []"
            :items-length="assets?.total || 0"
            :page="assets?.current_page || 1"
            :items-per-page="assets?.per_page || itemsPerPage"
            item-value="id"
            class="text-no-wrap"
            dir="rtl"
          >
            <template #item.asset_tag="{ item }: { item: any }">
              <VChip size="small" color="primary" variant="tonal" class="font-weight-medium">
                {{ item.asset_tag }}
              </VChip>
            </template>

            <template #item.serial_number="{ item }: { item: any }">
              <span class="text-body-2 text-medium-emphasis">{{ item.serial_number || '—' }}</span>
            </template>

            <template #item.inventory_item="{ item }: { item: any }">
              <div v-if="item.inventory_item" class="d-flex align-center gap-2">
                <VAvatar
                  v-if="item.inventory_item.image"
                  size="32"
                  rounded="lg"
                  :image="item.inventory_item.image"
                />
                <VAvatar v-else size="32" rounded="lg" color="secondary" variant="tonal">
                  <VIcon icon="tabler-package" size="16" />
                </VAvatar>
                <div>
                  <div class="text-body-2 font-weight-medium">{{ item.inventory_item.name }}</div>
                  <div class="text-caption text-medium-emphasis">{{ item.inventory_item.category }}</div>
                </div>
              </div>
              <span v-else class="text-body-2">—</span>
            </template>

            <template #item.condition="{ item }: { item: any }">
              <VChip :color="getConditionColor(item.condition)" size="small" variant="tonal">
                {{ getConditionLabel(item.condition) }}
              </VChip>
            </template>

            <template #item.status="{ item }: { item: any }">
              <VChip :color="getStatusColor(item.status)" size="small" variant="tonal">
                {{ getStatusLabel(item.status) }}
              </VChip>
            </template>

            <template #item.location="{ item }: { item: any }">
              <span class="text-body-2">{{ item.location || 'غير محدد' }}</span>
            </template>

            <template #item.assigned_user="{ item }: { item: any }">
              <span v-if="item.assigned_user" class="text-body-2">{{ item.assigned_user.name }}</span>
              <VChip v-else size="small" color="secondary" variant="tonal">غير معين</VChip>
            </template>

            <template #item.actions="{ item }: { item: any }">
              <div class="d-flex gap-1">
                <VBtn icon size="small" variant="text" @click="router.visit(`/inventory/assets/${item.id}`)">
                  <VIcon size="20" icon="tabler-eye" />
                </VBtn>
                <VBtn
                  v-if="canEditItem"
                  icon
                  size="small"
                  variant="text"
                  @click="router.visit(`/inventory/assets/${item.id}/edit`)"
                >
                  <VIcon size="20" icon="tabler-edit" />
                </VBtn>
                <VBtn
                  v-if="canDeleteItem"
                  icon
                  size="small"
                  color="error"
                  variant="text"
                  @click="deleteAsset(item.id)"
                >
                  <VIcon size="20" icon="tabler-trash" />
                </VBtn>
              </div>
            </template>

            <template #no-data>
              <DsEmptyState
                compact
                title="لا توجد أصول"
                :description="emptyInventoryAssetsDescription"
                icon="tabler-device-desktop"
              >
                <VBtn
                  v-if="hasInventoryAssetsFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetInventoryAssetsFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else
                  color="secondary"
                  variant="tonal"
                  prepend-icon="tabler-external-link"
                  @click="router.visit('/assets')"
                >
                  فتح صفحة الأصول
                </VBtn>
              </DsEmptyState>
            </template>

            <template #bottom>
              <div class="d-flex justify-center pa-4 pt-2">
<InventoryPagination
                    :model-value="assets?.current_page || 1"
                    :length="assets?.last_page || 1"
                    @update:model-value="(p: number) => applyAssetFilters(p)"
                  />
</div>
            </template>
          </VDataTableServer>
        </VCardText>
      </VCard>
    </template>
  </div>
</template>

<style scoped>
.items-page {
  min-block-size: 100%;
}

.items-kpi {
  cursor: pointer;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 14px !important;
  box-shadow: none !important;
  transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
}

.items-kpi:hover {
  transform: translateY(-1px);
  box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06) !important;
}

.items-kpi--active.items-kpi--default,
.items-kpi--default.items-kpi--active {
  border-color: rgba(15, 23, 42, 0.35);
}

.items-kpi--success {
  border-color: rgba(var(--v-theme-success), 0.28);
}

.items-kpi--warning {
  border-color: rgba(var(--v-theme-warning), 0.35);
}

.items-kpi--error {
  border-color: rgba(var(--v-theme-error), 0.28);
}

.items-kpi--active.items-kpi--success {
  border-color: rgb(var(--v-theme-success));
  box-shadow: 0 0 0 1px rgba(var(--v-theme-success), 0.2) !important;
}

.items-kpi--active.items-kpi--warning {
  border-color: rgb(var(--v-theme-warning));
  box-shadow: 0 0 0 1px rgba(var(--v-theme-warning), 0.2) !important;
}

.items-kpi--active.items-kpi--error {
  border-color: rgb(var(--v-theme-error));
  box-shadow: 0 0 0 1px rgba(var(--v-theme-error), 0.2) !important;
}

.items-categories,
.items-table-card {
  border-radius: 14px !important;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04) !important;
}

.items-categories__list :deep(.v-list-item--active) {
  background: #0b0b0c !important;
  color: #fff !important;
}

.items-categories__list :deep(.v-list-item--active .v-list-item-title),
.items-categories__list :deep(.v-list-item--active .text-caption) {
  color: #fff !important;
}

.items-categories__list :deep(.v-list-item--active .v-avatar) {
  background: rgba(255, 255, 255, 0.12) !important;
  color: #fff !important;
}

.items-table-card__tools {
  width: 100%;
}

.items-table-card__search {
  min-inline-size: min(280px, 100%);
  flex: 1 1 220px;
  max-inline-size: 420px;
}

.items-table :deep(th) {
  font-weight: 600 !important;
  white-space: nowrap;
}

@media (max-width: 960px) {
  .items-table-card__tools {
    inline-size: 100%;
  }

  .items-table-card__search {
    flex: 1 1 100%;
    max-inline-size: none;
  }
}

@media print {
  .items-page__tabs,
  .items-table-card__tools,
  .items-table-card .v-btn,
  .inv-pagination,
  .v-navigation-drawer,
  .layout-navbar {
    display: none !important;
  }
}
</style>
