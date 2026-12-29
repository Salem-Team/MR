<script setup lang="ts">
import AssetGroupTabs from '@/components/assets/AssetGroupTabs.vue'
import TechnicalOfficeImportButton from '@/components/TechnicalOfficeImportButton.vue'
import DepreciationRunButton from '@/components/assets/DepreciationRunButton.vue'
import InventoryPagination from '@/components/inventory/InventoryPagination.vue'
import { computed, ref, watch } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  assets: { data: any[]; total: number; current_page: number; last_page: number; per_page: number }
  stats: Record<string, number>
  categories: string[]
  groupTabs: Array<{ key: string; label: string; count: number }>
  users: Array<{ id: number; name: string; email: string }>
  places: Record<string, string>
  filters: { search?: string; status?: string; category?: string; group?: string; place?: string }
}>()

const { hasPermission } = usePermission()
const { showConfirmDelete } = useDialog()
const page = usePage()

const search = ref(props.filters?.search || '')
const statusFilter = ref(props.filters?.status || '')
const categoryFilter = ref(props.filters?.category || '')
const groupFilter = ref(props.filters?.group || '')
const placeFilter = ref(props.filters?.place || '')
const currentPage = ref((props.assets?.current_page || 1) - 1)
const itemsPerPage = ref(props.assets?.per_page || 15)

const nf = new Intl.NumberFormat('ar-EG')

const authUser = computed(() => (page.props as any)?.auth?.user || null)

const roleLabels: Record<string, string> = {
  superadmin: 'مدير النظام',
  admin: 'مدير',
  inventory_manager: 'مدير المخزون',
  warehouse_manager: 'مدير المخازن',
  employee: 'موظف',
}

const userRoleLabel = computed(() => {
  const role = String(authUser.value?.role || '')
  return roleLabels[role] || role || 'مستخدم النظام'
})

const userAvatarUrl = computed(() => {
  const pic = authUser.value?.profile_picture
  if (!pic)
    return undefined
  if (String(pic).startsWith('http') || String(pic).startsWith('/'))
    return String(pic)
  return `/storage/${pic}`
})

const assetHeaders = [
  { title: '#', key: 'index', sortable: false, width: '56px' },
  { title: 'كود الأصل', key: 'asset_tag', width: '130px' },
  { title: 'اسم الأصل', key: 'inventory_item' },
  { title: 'الرقم التسلسلي', key: 'serial_number', width: '150px' },
  { title: 'الحالة الفنية', key: 'condition', width: '130px' },
  { title: 'تاريخ الشراء', key: 'created_at', width: '130px' },
  { title: 'التصنيف', key: 'category', width: '160px' },
  { title: 'الموظف الحالي / الموقع', key: 'assignee_location' },
  { title: 'مكان الأصل', key: 'place', width: '140px' },
  { title: 'الحالة', key: 'status', width: '120px' },
  { title: 'الإجراءات', key: 'actions', sortable: false, width: '80px', align: 'center' as const },
]

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'نشط', value: 'available' },
  { title: 'معهود', value: 'assigned' },
  { title: 'صيانة', value: 'maintenance' },
  { title: 'متعطل', value: 'out_of_order' },
  { title: 'تالف', value: 'broken' },
  { title: 'متقاعد', value: 'retired' },
]

const categoryOptions = computed(() => [
  { title: 'الكل', value: '' },
  ...(props.categories || []).map(cat => ({ title: cat, value: cat })),
])

const kpiCards = computed(() => [
  {
    key: '',
    title: 'إجمالي الأصول',
    value: props.stats?.total_assets ?? 0,
    icon: 'tabler-package',
    color: 'default' as const,
  },
  {
    key: 'available',
    title: 'أصول نشطة',
    value: props.stats?.available ?? 0,
    icon: 'tabler-circle-check',
    color: 'success' as const,
  },
  {
    key: 'maintenance',
    title: 'أصول صيانة',
    value: props.stats?.maintenance ?? 0,
    icon: 'tabler-tools',
    color: 'warning' as const,
  },
  {
    key: 'assigned',
    title: 'عهد حالية',
    value: props.stats?.assigned ?? 0,
    icon: 'tabler-user',
    color: 'info' as const,
  },
])

let searchTimer: ReturnType<typeof setTimeout>
watch(search, () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => applyFilters(1), 400) })

function applyFilters(pageNum = 1) {
  router.get('/assets', {
    search: search.value || undefined,
    status: statusFilter.value || undefined,
    category: categoryFilter.value || undefined,
    group: groupFilter.value || undefined,
    place: placeFilter.value || undefined,
    page: pageNum,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

function resetFilters() {
  search.value = ''
  statusFilter.value = ''
  categoryFilter.value = ''
  groupFilter.value = ''
  placeFilter.value = ''
  applyFilters(1)
}

function selectGroup(group: string) {
  groupFilter.value = group
  categoryFilter.value = ''
  applyFilters(1)
}

function applyStatusQuickFilter(status: string) {
  statusFilter.value = status
  applyFilters(1)
}

function clearStatusQuickFilter() {
  statusFilter.value = ''
  applyFilters(1)
}

function selectKpi(key: string) {
  if (!key) {
    clearStatusQuickFilter()
    return
  }
  if (statusFilter.value === key)
    clearStatusQuickFilter()
  else
    applyStatusQuickFilter(key)
}

function updateOptions(options: { page: number; itemsPerPage: number }) {
  currentPage.value = options.page - 1
  itemsPerPage.value = options.itemsPerPage
  applyFilters(options.page)
}

function getStatusColor(status: string) {
  return {
    available: 'success',
    assigned: 'info',
    maintenance: 'warning',
    out_of_order: 'error',
    broken: 'error',
    retired: 'secondary',
  }[status] || 'secondary'
}

function getStatusLabel(status: string) {
  return {
    available: 'نشط',
    assigned: 'معهود',
    maintenance: 'صيانة',
    out_of_order: 'متعطل',
    broken: 'تالف',
    retired: 'متقاعد',
  }[status] || status
}

function categoryIcon(category?: string | null) {
  const c = (category || '').toLowerCase()
  if (/لابتوب|حاسب|كمبيوتر|جهاز|device|laptop|computer/.test(c))
    return 'tabler-device-laptop'
  if (/كهرب|electrical|power/.test(c))
    return 'tabler-bolt'
  if (/يدوي|أداة|tool|drill|مثقاب/.test(c))
    return 'tabler-tools'
  if (/قطع|machine|آلة|ماكين/.test(c))
    return 'tabler-settings'
  return 'tabler-package'
}

function formatDate(value?: string | null) {
  if (!value)
    return '—'
  const d = new Date(value)
  if (Number.isNaN(d.getTime()))
    return String(value).slice(0, 10)
  const y = d.getFullYear()
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${y}-${m}-${day}`
}

function rowIndex(index: number) {
  const pageNum = props.assets?.current_page || 1
  const perPage = props.assets?.per_page || itemsPerPage.value || 15
  return (pageNum - 1) * perPage + index + 1
}

const imageUrl = (path: string | null) => path ? `/storage/${path}` : null

async function deleteAsset(id: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا الأصل؟'))
    router.delete(`/assets/${id}`, { preserveScroll: true })
}

const hasAssetsFilters = computed(() =>
  !!(String(search.value || '').trim() || statusFilter.value || categoryFilter.value || groupFilter.value || placeFilter.value),
)

const emptyAssetsDescription = computed(() =>
  hasAssetsFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل الأصول.'
    : 'لم تُسجَّل أي أصول بعد. يمكنك إضافة أول أصل ومتابعة تعيينه من هذه القائمة.',
)

const conditionMeta: Record<string, { title: string; color: string }> = {
  new: { title: 'جديد', color: 'success' },
  good: { title: 'جيد', color: 'primary' },
  fair: { title: 'متوسط', color: 'warning' },
  damaged: { title: 'تالف', color: 'error' },
  retired: { title: 'متقاعد', color: 'secondary' },
}

function assigneeLocation(item: any) {
  if (item.assigned_user?.name)
    return item.assigned_user.name
  if (item.location)
    return item.location
  return '—'
}
</script>

<template>
  <Head title="الأصول والعهد" />

  <div class="assets-page premium-page-container inv-ui" dir="rtl">
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        title="الأصول والعهد"
        icon="tabler-device-desktop"
      >
        <template #actions>
          <DepreciationRunButton v-if="hasPermission('assets.main.depreciate')" />
          <VBtn variant="tonal" color="white" class="header-btn" prepend-icon="tabler-file-export" href="/assets/export">
            تصدير Excel
          </VBtn>
          <TechnicalOfficeImportButton
            v-if="hasPermission('assets.main.create')" color="white" class="header-btn"
            url="/assets/import" template-url="/assets/template"
          />
          <VBtn
            v-if="hasPermission('assets.main.create')"
            color="white"
            prepend-icon="tabler-plus"
            size="default"
            class="header-btn primary-btn-light"
            @click="router.visit('/assets/create')"
          >
            إضافة أصل
          </VBtn>
        </template>
      </AppPageHeader>
    </div>

    <VCard class="glass-card mb-4">
      <VCardText class="pa-4">
        <div class="d-flex flex-wrap align-center gap-3">
          <VTextField
            v-model="search"
            placeholder="بحث عن أصل، عهدة، أو موظف..."
            prepend-inner-icon="tabler-search"
            hide-details
            density="comfortable"
            variant="outlined"
            rounded="lg"
            class="assets-page__search bg-surface"
            clearable
            @keyup.enter="applyFilters(1)"
            @click:clear="search = ''; applyFilters(1)"
          />
          <AppSelect
            v-model="statusFilter"
            :items="statusOptions"
            class="assets-table-card__filter"
            placeholder="الحالة"
            density="compact"
            hide-details
            @update:model-value="applyFilters(1)"
          />
          <AppSelect
            v-model="categoryFilter"
            :items="categoryOptions"
            class="assets-table-card__filter"
            placeholder="التصنيف"
            density="compact"
            hide-details
            @update:model-value="applyFilters(1)"
          />
          <AppSelect
            v-model="placeFilter"
            :items="[{ title: 'كل الأماكن', value: '' }, ...Object.entries(places).map(([value, title]) => ({ title, value }))]"
            class="assets-table-card__filter"
            placeholder="مكان الأصل"
            density="compact"
            hide-details
            @update:model-value="applyFilters(1)"
          />
          <VBtn
            v-if="hasAssetsFilters"
            variant="outlined"
            color="secondary"
            rounded="lg"
            prepend-icon="tabler-filter-off"
            @click="resetFilters"
          >
            مسح الفلاتر
          </VBtn>
        </div>
      </VCardText>
    </VCard>

    <!-- بطاقات الإحصائيات -->
    <VRow class="mb-4">
      <VCol
        v-for="card in kpiCards"
        :key="card.title"
        cols="12"
        sm="6"
        md="3"
      >
        <VCard
          class="assets-kpi h-100"
          :class="[
            `assets-kpi--${card.color}`,
            statusFilter === card.key || (!card.key && !statusFilter) ? 'assets-kpi--active' : '',
          ]"
          @click="selectKpi(card.key)"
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

    <AssetGroupTabs :model-value="groupFilter" :tabs="groupTabs" @update:model-value="selectGroup" />

    <!-- جدول الأصول -->
    <VCard class="assets-table-card">
      <VCardText class="pa-4">
        <div class="d-flex flex-wrap align-center justify-space-between gap-3 mb-4">
          <div class="text-body-2 text-medium-emphasis">
            إجمالي {{ nf.format(assets?.total || 0) }} أصل
          </div>
        </div>

        <VDataTableServer v-mobile-cards
          :page="currentPage + 1" @update:page="(v: number) => currentPage = v - 1"
          v-model:items-per-page="itemsPerPage"
          :headers="assetHeaders"
          :items="assets?.data || []"
          :items-length="assets?.total || 0"
          item-value="id"
          class="assets-table text-no-wrap"
          dir="rtl"
          @update:options="updateOptions"
        >
          <template #item.index="{ index }">
            <span class="text-medium-emphasis">{{ rowIndex(index) }}</span>
          </template>

          <template #item.asset_tag="{ item }">
            <span class="font-weight-medium text-body-2">{{ item.asset_tag || '—' }}</span>
          </template>

          <template #item.inventory_item="{ item }">
            <div v-if="item.inventory_item" class="d-flex align-center gap-3">
              <VAvatar
                v-if="imageUrl(item.inventory_item.image)"
                size="36"
                rounded="lg"
                :image="imageUrl(item.inventory_item.image)!"
              />
              <VAvatar
                v-else
                size="36"
                rounded="lg"
                color="secondary"
                variant="tonal"
              >
                <VIcon :icon="categoryIcon(item.inventory_item.category)" size="18" />
              </VAvatar>
              <span class="text-body-2 font-weight-medium">{{ item.inventory_item.name }}</span>
            </div>
            <span v-else class="text-body-2">—</span>
          </template>

          <template #item.serial_number="{ item }">
            <span class="text-body-2">{{ item.serial_number || '—' }}</span>
          </template>

          <template #item.condition="{ item }">
            <VChip size="small" :color="conditionMeta[item.condition]?.color || 'secondary'" variant="tonal">
              {{ conditionMeta[item.condition]?.title || item.condition || '—' }}
            </VChip>
          </template>

          <template #item.created_at="{ item }">
            <span class="text-body-2">{{ formatDate(item.created_at) }}</span>
          </template>

          <template #item.category="{ item }">
            <span class="text-body-2">{{ item.inventory_item?.category || '—' }}</span>
          </template>

          <template #item.assignee_location="{ item }">
            <span class="text-body-2">{{ assigneeLocation(item) }}</span>
            <div v-if="item.assigned_user && item.location" class="text-caption text-medium-emphasis">{{ item.location }}</div>
          </template>

          <template #item.place="{ item }">
            <span class="text-body-2">{{ item.place ? places[item.place] : '—' }}</span>
          </template>

          <template #item.status="{ item }">
            <VChip
              :color="getStatusColor(item.status)"
              size="small"
              variant="tonal"
              class="font-weight-medium"
            >
              {{ getStatusLabel(item.status) }}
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
                @click="router.visit(`/assets/${item.id}`)"
              >
                <VIcon size="20" icon="tabler-eye" />
              </VBtn>
              <VBtn
                v-if="hasPermission('assets.main.edit')"
                icon
                size="small"
                variant="text"
                color="secondary"
                aria-label="تعديل"
                @click="router.visit(`/assets/${item.id}/edit`)"
              >
                <VIcon size="20" icon="tabler-edit" />
              </VBtn>
              <VBtn
                v-if="hasPermission('assets.main.delete')"
                icon
                size="small"
                variant="text"
                color="error"
                aria-label="حذف"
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
              :description="emptyAssetsDescription"
              icon="tabler-device-desktop"
            >
              <VBtn
                v-if="hasAssetsFilters"
                variant="tonal"
                color="secondary"
                @click="resetFilters"
              >
                مسح المرشحات
              </VBtn>
              <VBtn
                v-else-if="hasPermission('assets.main.create')"
                color="grey-darken-4"
                prepend-icon="tabler-plus"
                @click="router.visit('/assets/create')"
              >
                إضافة أصل
              </VBtn>
            </DsEmptyState>
          </template>

          <template #bottom>
            <div class="d-flex justify-center pa-4 pt-2">
<InventoryPagination
  :model-value="assets?.current_page || 1"
  :length="assets?.last_page || 1"
  @update:model-value="(p: number) => applyFilters(p)"
/>
</div>
          </template>
        </VDataTableServer>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped>
.assets-page {
  min-block-size: 100%;
}

.assets-page__search {
  min-inline-size: min(420px, 100%);
  max-inline-size: 520px;
  flex: 1 1 280px;
}

.assets-kpi {
  cursor: pointer;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 14px !important;
  box-shadow: none !important;
  transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
}

.assets-kpi:hover {
  transform: translateY(-1px);
  box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06) !important;
}

.assets-kpi--active.assets-kpi--default {
  border-color: rgba(15, 23, 42, 0.35);
}

.assets-kpi--success {
  border-color: rgba(var(--v-theme-success), 0.28);
}

.assets-kpi--warning {
  border-color: rgba(var(--v-theme-warning), 0.35);
}

.assets-kpi--info {
  border-color: rgba(var(--v-theme-info), 0.28);
}

.assets-kpi--active.assets-kpi--success {
  border-color: rgb(var(--v-theme-success));
  box-shadow: 0 0 0 1px rgba(var(--v-theme-success), 0.2) !important;
}

.assets-kpi--active.assets-kpi--warning {
  border-color: rgb(var(--v-theme-warning));
  box-shadow: 0 0 0 1px rgba(var(--v-theme-warning), 0.2) !important;
}

.assets-kpi--active.assets-kpi--info {
  border-color: rgb(var(--v-theme-info));
  box-shadow: 0 0 0 1px rgba(var(--v-theme-info), 0.2) !important;
}

.assets-table-card {
  border-radius: 14px !important;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04) !important;
}

.assets-table-card__filter {
  min-inline-size: 150px;
}

.assets-table :deep(th) {
  font-weight: 600 !important;
  white-space: nowrap;
}

@media (max-width: 960px) {
  .assets-page__search {
    flex: 1 1 100%;
    max-inline-size: none;
  }
}
</style>
