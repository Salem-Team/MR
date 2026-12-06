<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  activeTab: 'inventory' | 'assets'
  inventoryItems: any
  assets: any
  inventoryStats: {
    total_items: number
    total_quantity: number
    categories_count: number
    low_stock_count?: number
    low_stock_enabled?: boolean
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
  categories: string[]
  users: Array<{ id: number; name: string; email: string }>
  filters: {
    search?: string
    category?: string
    asset_search?: string
    asset_status?: string
  }
}>()
const { hasPermission } = usePermission()
const { showConfirmDelete } = useDialog()

const activeTab = ref(props.activeTab || 'inventory')
const search = ref(props.filters?.search || '')
const categoryFilter = ref(props.filters?.category || '')
const assetSearch = ref(props.filters?.asset_search || '')
const assetStatusFilter = ref(props.filters?.asset_status || '')

const inventoryHeaders = [
  { title: 'الصورة', key: 'image', sortable: false },
  { title: 'الاسم', key: 'name' },
  { title: 'الفئة', key: 'category' },
  { title: 'الكمية', key: 'quantity' },
  { title: 'العلامة التجارية', key: 'brand' },
  { title: 'الموديل', key: 'model' },
  { title: 'سعر الشراء', key: 'purchase_price' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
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

const categoryOptions = computed(() => [
  { title: 'الكل', value: '' },
  ...props.categories.map(cat => ({ title: cat, value: cat })),
])

const assetStatusOptions = [
  { title: 'الكل', value: '' },
  { title: 'متاح', value: 'available' },
  { title: 'معين', value: 'assigned' },
  { title: 'في الصيانة', value: 'maintenance' },
  { title: 'متعطل', value: 'out_of_order' },
  { title: 'تالف', value: 'broken' },
  { title: 'متقاعد', value: 'retired' },
]

function switchTab(tab: 'inventory' | 'assets') {
  activeTab.value = tab
  router.get('/inventory', { tab }, {
    preserveState: true,
    preserveScroll: true,
  })
}

function applyInventoryFilters() {
  router.get('/inventory', {
    tab: 'inventory',
    search: search.value || undefined,
    category: categoryFilter.value || undefined,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

function applyAssetFilters() {
  router.get('/inventory', {
    tab: 'assets',
    asset_search: assetSearch.value || undefined,
    asset_status: assetStatusFilter.value || undefined,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const hasInventoryItemsFilters = computed(() =>
  !!(String(search.value || '').trim() || categoryFilter.value),
)

function resetInventoryItemsFilters() {
  search.value = ''
  categoryFilter.value = ''
  router.get('/inventory', { tab: 'inventory' }, { preserveState: true, preserveScroll: true })
}

const emptyInventoryItemsDescription = computed(() =>
  hasInventoryItemsFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل عناصر المخزون.'
    : 'لم تُسجَّل أي عناصر مخزون بعد. يمكنك إضافة أول عنصر ومتابعة الكميات من هذه القائمة.',
)

const hasInventoryAssetsFilters = computed(() =>
  !!(String(assetSearch.value || '').trim() || assetStatusFilter.value),
)

function resetInventoryAssetsFilters() {
  assetSearch.value = ''
  assetStatusFilter.value = ''
  router.get('/inventory', { tab: 'assets' }, { preserveState: true, preserveScroll: true })
}

const emptyInventoryAssetsDescription = computed(() =>
  hasInventoryAssetsFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل الأصول.'
    : 'لم تُسجَّل أي أصول بعد. يمكنك إضافة أول أصل وربطه بعنصر المخزون عند توفر الصلاحية.',
)

async function deleteInventoryItem(id: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا العنصر؟')) {
    router.delete(`/inventory/items/${id}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload()
      },
    })
  }
}

async function deleteAsset(id: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا الأصل؟')) {
    router.delete(`/inventory/assets/${id}`, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload()
      },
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

function formatCurrency(amount: number | null) {
  if (!amount)
    return '-'
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 0,
  }).format(amount)
}
</script>

<template>
  <Head title="المخزون" />

  <div class="index-page-layout" dir="rtl">
    <VRow>
      <!-- Statistics Cards -->
      <VCol
        v-if="activeTab === 'inventory'"
        cols="12"
      >
        <VRow>
          <VCol
            cols="12"
            md="4"
          >
            <VCard class="cursor-pointer">
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-1">
                      إجمالي العناصر
                    </p>
                    <h3 class="text-h4 font-weight-bold">
                      {{ inventoryStats.total_items }}
                    </h3>
                  </div>
                  <VAvatar
                    color="primary"
                    variant="tonal"
                    size="56"
                    rounded
                  >
                    <VIcon
                      icon="tabler-package"
                      size="28"
                    />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol
            cols="12"
            md="4"
          >
            <VCard class="cursor-pointer">
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-1">
                      إجمالي الكمية
                    </p>
                    <h3 class="text-h4 font-weight-bold text-success">
                      {{ inventoryStats.total_quantity }}
                    </h3>
                  </div>
                  <VAvatar
                    color="success"
                    variant="tonal"
                    size="56"
                    rounded
                  >
                    <VIcon
                      icon="tabler-box"
                      size="28"
                    />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol
            cols="12"
            md="4"
          >
            <VCard class="cursor-pointer">
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-1">
                      عدد الفئات
                    </p>
                    <h3 class="text-h4 font-weight-bold text-info">
                      {{ inventoryStats.categories_count }}
                    </h3>
                  </div>
                  <VAvatar
                    color="info"
                    variant="tonal"
                    size="56"
                    rounded
                  >
                    <VIcon
                      icon="tabler-category"
                      size="28"
                    />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol
            v-if="inventoryStats.low_stock_enabled"
            cols="12"
            md="4"
          >
            <VCard>
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-1">
                      مخزون منخفض
                    </p>
                    <h3 class="text-h4 font-weight-bold text-warning">
                      {{ inventoryStats.low_stock_count }}
                    </h3>
                  </div>
                  <VAvatar
                    color="warning"
                    variant="tonal"
                    size="56"
                    rounded
                  >
                    <VIcon
                      icon="tabler-alert-triangle"
                      size="28"
                    />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>
      </VCol>

      <VCol
        v-if="activeTab === 'assets'"
        cols="12"
      >
        <VRow>
          <VCol
            cols="12"
            sm="6"
            md="4"
            lg="3"
          >
            <VCard
              class="cursor-pointer border-primary"
              elevation="2"
            >
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-2">
                      إجمالي الأصول
                    </p>
                    <h3 class="text-h3 font-weight-bold mb-1">
                      {{ assetStats.total_assets }}
                    </h3>
                    <VChip
                      size="x-small"
                      color="primary"
                      variant="tonal"
                    >
                      جميع الأصول
                    </VChip>
                  </div>
                  <VAvatar
                    color="primary"
                    variant="tonal"
                    size="64"
                    rounded
                  >
                    <VIcon
                      icon="tabler-device-desktop"
                      size="32"
                    />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol
            cols="12"
            sm="6"
            md="4"
            lg="3"
          >
            <VCard
              class="cursor-pointer transition-all"
              elevation="2"
              hover
            >
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-2">
                      متاح
                    </p>
                    <h3 class="text-h3 font-weight-bold text-success mb-1">
                      {{ assetStats.available }}
                    </h3>
                    <VChip
                      size="x-small"
                      color="success"
                      variant="tonal"
                    >
                      جاهز للاستخدام
                    </VChip>
                  </div>
                  <VAvatar
                    color="success"
                    variant="tonal"
                    size="64"
                    rounded
                  >
                    <VIcon
                      icon="tabler-check"
                      size="32"
                    />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol
            cols="12"
            sm="6"
            md="4"
            lg="3"
          >
            <VCard
              class="cursor-pointer transition-all"
              elevation="2"
              hover
            >
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-2">
                      معين
                    </p>
                    <h3 class="text-h3 font-weight-bold text-primary mb-1">
                      {{ assetStats.assigned }}
                    </h3>
                    <VChip
                      size="x-small"
                      color="primary"
                      variant="tonal"
                    >
                      قيد الاستخدام
                    </VChip>
                  </div>
                  <VAvatar
                    color="primary"
                    variant="tonal"
                    size="64"
                    rounded
                  >
                    <VIcon
                      icon="tabler-user"
                      size="32"
                    />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol
            cols="12"
            sm="6"
            md="4"
            lg="3"
          >
            <VCard
              class="cursor-pointer transition-all"
              elevation="2"
              hover
            >
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-2">
                      في الصيانة
                    </p>
                    <h3 class="text-h3 font-weight-bold text-warning mb-1">
                      {{ assetStats.maintenance }}
                    </h3>
                    <VChip
                      size="x-small"
                      color="warning"
                      variant="tonal"
                    >
                      تحت الصيانة
                    </VChip>
                  </div>
                  <VAvatar
                    color="warning"
                    variant="tonal"
                    size="64"
                    rounded
                  >
                    <VIcon
                      icon="tabler-tools"
                      size="32"
                    />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol
            cols="12"
            sm="6"
            md="4"
            lg="3"
          >
            <VCard
              class="cursor-pointer transition-all"
              elevation="2"
              hover
            >
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-2">
                      متعطل
                    </p>
                    <h3 class="text-h3 font-weight-bold text-error mb-1">
                      {{ assetStats.out_of_order }}
                    </h3>
                    <VChip
                      size="x-small"
                      color="error"
                      variant="tonal"
                    >
                      غير متاح
                    </VChip>
                  </div>
                  <VAvatar
                    color="error"
                    variant="tonal"
                    size="64"
                    rounded
                  >
                    <VIcon
                      icon="tabler-alert-circle"
                      size="32"
                    />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol
            cols="12"
            sm="6"
            md="4"
            lg="3"
          >
            <VCard
              class="cursor-pointer transition-all"
              elevation="2"
              hover
            >
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-2">
                      تالف
                    </p>
                    <h3 class="text-h3 font-weight-bold text-error mb-1">
                      {{ assetStats.broken }}
                    </h3>
                    <VChip
                      size="x-small"
                      color="error"
                      variant="tonal"
                    >
                      يحتاج إصلاح
                    </VChip>
                  </div>
                  <VAvatar
                    color="error"
                    variant="tonal"
                    size="64"
                    rounded
                  >
                    <VIcon
                      icon="tabler-x"
                      size="32"
                    />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol
            cols="12"
            sm="6"
            md="4"
            lg="3"
          >
            <VCard
              class="cursor-pointer transition-all"
              elevation="2"
              hover
            >
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-2">
                      متقاعد
                    </p>
                    <h3 class="text-h3 font-weight-bold text-secondary mb-1">
                      {{ assetStats.retired }}
                    </h3>
                    <VChip
                      size="x-small"
                      color="secondary"
                      variant="tonal"
                    >
                      خارج الخدمة
                    </VChip>
                  </div>
                  <VAvatar
                    color="secondary"
                    variant="tonal"
                    size="64"
                    rounded
                  >
                    <VIcon
                      icon="tabler-archive"
                      size="32"
                    />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>
      </VCol>

      <!-- Main Content -->
      <VCol cols="12">
        <VCard>
          <VCardItem>
            <div class="d-flex align-center justify-space-between flex-wrap gap-4">
              <div>
                <VCardTitle class="d-flex align-center gap-2">
                  <VIcon
                    icon="tabler-package"
                    size="24"
                  />
                  إدارة المخزون والأصول
                </VCardTitle>
                <VCardSubtitle>
                  عرض وإدارة عناصر المخزون والأصول
                </VCardSubtitle>
              </div>
              <VBtn
                v-if="hasPermission('inventory.items.create') && activeTab === 'inventory'"
                prepend-icon="tabler-plus"
                @click="router.visit('/inventory/items/create')"
              >
                إضافة عنصر جديد
              </VBtn>
              <VBtn
                v-if="hasPermission('inventory.items.create') && activeTab === 'assets'"
                prepend-icon="tabler-plus"
                @click="router.visit('/inventory/assets/create')"
              >
                إضافة أصل جديد
              </VBtn>
            </div>
          </VCardItem>

          <VDivider />

          <VCardText>
            <VTabs
              v-model="activeTab"
              class="mb-6"
              @update:model-value="switchTab"
            >
              <VTab value="inventory">
                <VIcon
                  icon="tabler-package"
                  class="me-2"
                />
                المخزون
              </VTab>
              <VTab value="assets">
                <VIcon
                  icon="tabler-device-desktop"
                  class="me-2"
                />
                الأصول
              </VTab>
            </VTabs>

            <!-- Inventory Tab -->
            <VWindow
              v-model="activeTab"
              class="disable-tab-transition"
            >
              <VWindowItem value="inventory">
                <div class="d-flex align-center gap-4 flex-wrap mb-6">
                  <AppTextField
                    v-model="search"
                    placeholder="ابحث عن عنصر..."
                    class="filter-inline-20"
                    prepend-inner-icon="tabler-search"
                    @keyup.enter="applyInventoryFilters"
                  />
                  <AppSelect
                    v-model="categoryFilter"
                    :items="categoryOptions"
                    class="filter-inline-15"
                    placeholder="اختر الفئة"
                    prepend-inner-icon="tabler-category"
                    @update:model-value="applyInventoryFilters"
                  />
                  <VBtn
                    prepend-icon="tabler-filter"
                    variant="tonal"
                    @click="applyInventoryFilters"
                  >
                    تطبيق الفلاتر
                  </VBtn>
                  <VBtn
                    v-if="search || categoryFilter"
                    icon="tabler-x"
                    variant="text"
                    size="small"
                    @click="search = ''; categoryFilter = ''; applyInventoryFilters()"
                  />
                </div>

                <VDataTableServer
                  :headers="inventoryHeaders"
                  :items="inventoryItems?.data || []"
                  :items-length="inventoryItems?.total || 0"
                  item-value="id"
                  class="text-no-wrap"
                  dir="rtl"
                >
                  <template #item.image="{ item }">
                    <VAvatar
                      v-if="item.image"
                      size="40"
                      :image="item.image"
                    />
                    <VAvatar
                      v-else
                      size="40"
                      color="secondary"
                    >
                      <VIcon icon="tabler-package" />
                    </VAvatar>
                  </template>

                  <template #item.name="{ item }">
                    <span class="text-body-1 font-weight-medium">{{ item.name }}</span>
                  </template>

                  <template #item.category="{ item }">
                    <VChip
                      size="small"
                      variant="tonal"
                    >
                      {{ item.category }}
                    </VChip>
                  </template>

                  <template #item.quantity="{ item }">
                    <span class="text-body-2">{{ item.quantity }}</span>
                    <VChip
                      v-if="item.is_low_stock"
                      size="x-small"
                      color="warning"
                      variant="tonal"
                      class="ms-2"
                    >
                      مخزون منخفض
                    </VChip>
                  </template>

                  <template #item.brand="{ item }">
                    <span class="text-body-2">{{ item.brand || '-' }}</span>
                  </template>

                  <template #item.model="{ item }">
                    <span class="text-body-2">{{ item.model || '-' }}</span>
                  </template>

                  <template #item.purchase_price="{ item }">
                    <span class="text-body-2">{{ formatCurrency(item.purchase_price) }}</span>
                  </template>

                  <template #item.actions="{ item }">
                    <div class="d-flex gap-2">
                      <VBtn
                        icon
                        size="small"
                        variant="text"
                        @click="router.visit(`/inventory/items/${item.id}`)"
                      >
                        <VIcon
                          size="22"
                          icon="tabler-eye"
                        />
                      </VBtn>
                      <VBtn
                        v-if="hasPermission('inventory.items.edit')"
                        icon
                        size="small"
                        variant="text"
                        @click="router.visit(`/inventory/items/${item.id}/edit`)"
                      >
                        <VIcon
                          size="22"
                          icon="tabler-edit"
                        />
                      </VBtn>
                      <VBtn
                        v-if="hasPermission('inventory.items.delete')"
                        icon
                        size="small"
                        color="error"
                        variant="text"
                        @click="deleteInventoryItem(item.id)"
                      >
                        <VIcon
                          size="22"
                          icon="tabler-trash"
                        />
                      </VBtn>
                    </div>
                  </template>

                  <template #no-data>
                    <DsEmptyState
                      compact
                      title="لا توجد عناصر مخزون"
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
                        v-else-if="hasPermission('inventory.items.create')"
                        color="primary"
                        prepend-icon="tabler-plus"
                        @click="router.visit('/inventory/items/create')"
                      >
                        إضافة عنصر جديد
                      </VBtn>
                    </DsEmptyState>
                  </template>
                </VDataTableServer>
              </VWindowItem>

              <!-- Assets Tab -->
              <VWindowItem value="assets">
                <VCard
                  variant="tonal"
                  color="primary"
                  class="mb-6"
                >
                  <VCardText>
                    <div class="d-flex align-center gap-4 flex-wrap inventory-filters-row">
                      <AppTextField
                        v-model="assetSearch"
                        placeholder="ابحث عن أصل، رقم تسلسلي، موقع..."
                        class="inventory-filter-search"
                        prepend-inner-icon="tabler-search"
                        density="compact"
                        @keyup.enter="applyAssetFilters"
                      />
                      <AppSelect
                        v-model="assetStatusFilter"
                        :items="assetStatusOptions"
                        class="inventory-filter-status"
                        placeholder="حالة الأصل"
                        prepend-inner-icon="tabler-info-circle"
                        density="compact"
                        @update:model-value="applyAssetFilters"
                      />
                      <VBtn
                        prepend-icon="tabler-filter"
                        color="primary"
                        @click="applyAssetFilters"
                      >
                        تطبيق
                      </VBtn>
                      <VBtn
                        v-if="assetSearch || assetStatusFilter"
                        icon="tabler-x"
                        variant="text"
                        size="small"
                        color="error"
                        @click="assetSearch = ''; assetStatusFilter = ''; applyAssetFilters()"
                      >
                        مسح
                      </VBtn>
                    </div>
                  </VCardText>
                </VCard>

                <VDataTableServer
                  :headers="assetHeaders"
                  :items="assets?.data || []"
                  :items-length="assets?.total || 0"
                  item-value="id"
                  class="text-no-wrap"
                  dir="rtl"
                >
                  <template #item.asset_tag="{ item }: { item: any }">
                    <div class="d-flex align-center gap-2">
                      <VChip
                        size="small"
                        color="primary"
                        variant="tonal"
                        class="font-weight-medium"
                      >
                        {{ item.asset_tag }}
                      </VChip>
                    </div>
                  </template>

                  <template #item.serial_number="{ item }: { item: any }">
                    <span class="text-body-2 font-weight-medium text-medium-emphasis">
                      {{ item.serial_number || '-' }}
                    </span>
                  </template>

                  <template #item.inventory_item="{ item }: { item: any }">
                    <div v-if="item.inventory_item">
                      <div class="d-flex align-center gap-2">
                        <VAvatar
                          v-if="item.inventory_item.image"
                          size="32"
                          :image="item.inventory_item.image"
                        />
                        <VAvatar
                          v-else
                          size="32"
                          color="secondary"
                        >
                          <VIcon icon="tabler-package" />
                        </VAvatar>
                        <div>
                          <div class="text-body-2 font-weight-medium">
                            {{ item.inventory_item.name }}
                          </div>
                          <div class="text-caption text-medium-emphasis">
                            {{ item.inventory_item.category }}
                          </div>
                        </div>
                      </div>
                    </div>
                    <span v-else class="text-body-2">-</span>
                  </template>

                  <template #item.condition="{ item }: { item: any }">
                    <VChip
                      :color="getConditionColor(item.condition)"
                      size="small"
                      variant="tonal"
                    >
                      {{ getConditionLabel(item.condition) }}
                    </VChip>
                  </template>

                  <template #item.status="{ item }: { item: any }">
                    <VChip
                      :color="getStatusColor(item.status)"
                      size="small"
                      variant="tonal"
                    >
                      {{ getStatusLabel(item.status) }}
                    </VChip>
                  </template>

                  <template #item.location="{ item }: { item: any }">
                    <div v-if="item.location">
                      <div class="d-flex align-center gap-1">
                        <VIcon
                          icon="tabler-map-pin"
                          size="16"
                          class="text-medium-emphasis"
                        />
                        <span
                          class="text-body-2"
                          :title="item.location"
                        >
                          {{ item.location.length > 25 ? `${item.location.substring(0, 25)}...` : item.location }}
                        </span>
                      </div>
                    </div>
                    <span
                      v-else
                      class="text-body-2 text-medium-emphasis"
                    >
                      <VIcon
                        icon="tabler-map-pin-off"
                        size="16"
                        class="me-1"
                      />
                      غير محدد
                    </span>
                  </template>

                  <template #item.assigned_user="{ item }: { item: any }">
                    <div v-if="item.assigned_user">
                      <div class="d-flex align-center gap-2">
                        <VAvatar
                          size="28"
                          color="primary"
                          variant="tonal"
                        >
                          <span class="text-caption font-weight-bold">
                            {{ item.assigned_user.name.charAt(0) }}
                          </span>
                        </VAvatar>
                        <div>
                          <div class="text-body-2 font-weight-medium">
                            {{ item.assigned_user.name }}
                          </div>
                          <div class="text-caption text-medium-emphasis">
                            {{ item.assigned_user.email }}
                          </div>
                        </div>
                      </div>
                    </div>
                    <VChip
                      v-else
                      size="small"
                      color="secondary"
                      variant="tonal"
                    >
                      غير معين
                    </VChip>
                  </template>

                  <template #item.actions="{ item }: { item: any }">
                    <div class="d-flex gap-1">
                      <VTooltip text="عرض التفاصيل">
                        <template #activator="{ props }">
                          <VBtn
                            v-bind="props"
                            icon
                            size="small"
                            variant="text"
                            color="info"
                            @click="router.visit(`/inventory/assets/${item.id}`)"
                          >
                            <VIcon
                              size="20"
                              icon="tabler-eye"
                            />
                          </VBtn>
                        </template>
                      </VTooltip>
                      <VTooltip v-if="hasPermission('inventory.items.edit')" text="تعديل">
                        <template #activator="{ props }">
                          <VBtn
                            v-bind="props"
                            icon
                            size="small"
                            variant="text"
                            color="primary"
                            @click="router.visit(`/inventory/assets/${item.id}/edit`)"
                          >
                            <VIcon
                              size="20"
                              icon="tabler-edit"
                            />
                          </VBtn>
                        </template>
                      </VTooltip>
                      <VTooltip v-if="hasPermission('inventory.items.delete')" text="حذف">
                        <template #activator="{ props }">
                          <VBtn
                            v-bind="props"
                            icon
                            size="small"
                            color="error"
                            variant="text"
                            @click="deleteAsset(item.id)"
                          >
                            <VIcon
                              size="20"
                              icon="tabler-trash"
                            />
                          </VBtn>
                        </template>
                      </VTooltip>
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
                        v-else-if="hasPermission('inventory.items.create')"
                        color="primary"
                        prepend-icon="tabler-plus"
                        @click="router.visit('/inventory/assets/create')"
                      >
                        إضافة أصل جديد
                      </VBtn>
                    </DsEmptyState>
                  </template>
                </VDataTableServer>
              </VWindowItem>
            </VWindow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
.inventory-filters-row { gap: 0.75rem; }
.inventory-filter-search { flex: 1 1 auto; min-width: 0; }
@media (min-width: 640px) {
  .inventory-filter-search { min-width: min(250px, 100%); }
  .inventory-filter-status { min-width: min(180px, 100%); }
}
@media (max-width: 639px) {
  .inventory-filter-status { flex: 1 1 100%; min-width: 0; max-width: 100%; }
  .inventory-filter-search { width: 100%; }
}
</style>
