<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  assets: { data: any[]; total: number; current_page: number; last_page: number; per_page: number }
  stats: Record<string, number>
  categories: string[]
  users: Array<{ id: number; name: string; email: string }>
  filters: { search?: string; status?: string; category?: string }
}>()
const { hasPermission } = usePermission()
const { showConfirmDelete } = useDialog()

const search = ref(props.filters?.search || '')
const statusFilter = ref(props.filters?.status || '')
const categoryFilter = ref(props.filters?.category || '')
const currentPage = ref((props.assets?.current_page || 1) - 1)
const itemsPerPage = ref(props.assets?.per_page || 15)

const assetHeaders = [
  { title: 'رقم الأصل', key: 'asset_tag', width: '140px' },
  { title: 'الرقم التسلسلي', key: 'serial_number', width: '150px' },
  { title: 'العنصر', key: 'inventory_item', width: '200px' },
  { title: 'الحالة الفنية', key: 'condition', width: '130px' },
  { title: 'حالة الأصل', key: 'status', width: '130px' },
  { title: 'الموقع', key: 'location', width: '200px' },
  { title: 'المعين إلى', key: 'assigned_user', width: '180px' },
  { title: 'الإجراءات', key: 'actions', sortable: false, width: '120px' },
]

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'متاح', value: 'available' },
  { title: 'معين', value: 'assigned' },
  { title: 'في الصيانة', value: 'maintenance' },
  { title: 'متعطل', value: 'out_of_order' },
  { title: 'تالف', value: 'broken' },
  { title: 'متقاعد', value: 'retired' },
]

const categoryOptions = computed(() => [
  { title: 'الكل', value: '' },
  ...(props.categories || []).map(cat => ({ title: cat, value: cat })),
])

function applyFilters(page = 1) {
  router.get('/assets', {
    search: search.value || undefined,
    status: statusFilter.value || undefined,
    category: categoryFilter.value || undefined,
    page,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

function resetFilters() {
  search.value = ''
  statusFilter.value = ''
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

function updateOptions(options: { page: number; itemsPerPage: number }) {
  currentPage.value = options.page
  itemsPerPage.value = options.itemsPerPage
  applyFilters(options.page + 1)
}

function getStatusColor(status: string) {
  return {
    available: 'success',
    assigned: 'primary',
    maintenance: 'warning',
    out_of_order: 'error',
    broken: 'error',
    retired: 'secondary',
  }[status] || 'secondary'
}

function getStatusLabel(status: string) {
  return {
    available: 'متاح',
    assigned: 'معين',
    maintenance: 'في الصيانة',
    out_of_order: 'متعطل',
    broken: 'تالف',
    retired: 'متقاعد',
  }[status] || status
}

function getConditionLabel(condition: string) {
  return {
    new: 'جديد',
    good: 'جيد',
    fair: 'متوسط',
    damaged: 'تالف',
    retired: 'متقاعد',
  }[condition] || condition
}

function getConditionColor(condition: string) {
  return {
    new: 'success',
    good: 'primary',
    fair: 'warning',
    damaged: 'error',
    retired: 'secondary',
  }[condition] || 'secondary'
}

const imageUrl = (path: string | null) => path ? `/storage/${path}` : null

async function deleteAsset(id: number) {
  if (await showConfirmDelete('هل أنت متأكد من حذف هذا الأصل؟'))
    router.delete(`/assets/${id}`, { preserveScroll: true })
}

const hasAssetsFilters = computed(() =>
  !!(String(search.value || '').trim() || statusFilter.value || categoryFilter.value),
)

function resetAssetsFilters() {
  resetFilters()
}

const emptyAssetsDescription = computed(() =>
  hasAssetsFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل الأصول.'
    : 'لم تُسجَّل أي أصول بعد. يمكنك إضافة أول أصل ومتابعة تعيينه من هذه القائمة.',
)
</script>

<template>
  <Head title="الأصول" />

  <div class="index-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <div class="d-flex align-center gap-2 text-body-2 text-medium-emphasis mb-4">
          <span>الأصول</span>
        </div>
      </VCol>
      <VCol cols="12">
        <VRow>
          <VCol cols="12" sm="6" md="4" lg="3">
            <VCard class="cursor-pointer" elevation="2" @click="clearStatusQuickFilter">
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-2">
                      إجمالي الأصول
                    </p>
                    <h3 class="text-h3 font-weight-bold">
                      {{ stats?.total_assets ?? 0 }}
                    </h3>
                  </div>
                  <VAvatar color="primary" variant="tonal" size="56" rounded>
                    <VIcon icon="tabler-device-desktop" size="28" />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol cols="12" sm="6" md="4" lg="3">
            <VCard class="cursor-pointer" elevation="2" @click="applyStatusQuickFilter('available')">
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-2">
                      متاح
                    </p>
                    <h3 class="text-h3 font-weight-bold text-success">
                      {{ stats?.available ?? 0 }}
                    </h3>
                  </div>
                  <VAvatar color="success" variant="tonal" size="56" rounded>
                    <VIcon icon="tabler-check" size="28" />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol cols="12" sm="6" md="4" lg="3">
            <VCard class="cursor-pointer" elevation="2" @click="applyStatusQuickFilter('assigned')">
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-2">
                      معين
                    </p>
                    <h3 class="text-h3 font-weight-bold text-primary">
                      {{ stats?.assigned ?? 0 }}
                    </h3>
                  </div>
                  <VAvatar color="primary" variant="tonal" size="56" rounded>
                    <VIcon icon="tabler-user" size="28" />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol cols="12" sm="6" md="4" lg="3">
            <VCard class="cursor-pointer" elevation="2" @click="applyStatusQuickFilter('maintenance')">
              <VCardText>
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <p class="text-body-2 text-medium-emphasis mb-2">
                      في الصيانة
                    </p>
                    <h3 class="text-h3 font-weight-bold text-warning">
                      {{ stats?.maintenance ?? 0 }}
                    </h3>
                  </div>
                  <VAvatar color="warning" variant="tonal" size="56" rounded>
                    <VIcon icon="tabler-tools" size="28" />
                  </VAvatar>
                </div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>
      </VCol>

      <VCol cols="12">
        <VCard>
          <VCardItem>
            <div class="d-flex align-center justify-space-between flex-wrap gap-4">
              <div>
                <VCardTitle class="d-flex align-center gap-2">
                  <VIcon icon="tabler-device-desktop" size="24" />
                  عرض الأصول
                </VCardTitle>
                <VCardSubtitle>إدارة الأصول الثابتة وتعيينها للموظفين</VCardSubtitle>
              </div>
              <VBtn
                v-if="hasPermission('assets.main.create')"
                prepend-icon="tabler-plus"
                @click="router.visit('/assets/create')"
              >
                إضافة أصل
              </VBtn>
            </div>
          </VCardItem>
          <VDivider />
          <VCardText>
            <div class="d-flex align-center gap-3 flex-wrap mb-6">
              <AppTextField
                v-model="search"
                placeholder="ابحث (رقم أصل، تسلسلي، موقع...)"
                class="filter-inline-20"
                prepend-inner-icon="tabler-search"
                @keyup.enter="applyFilters"
              />
              <AppSelect
                v-model="statusFilter"
                :items="statusOptions"
                class="filter-inline-12"
                placeholder="حالة الأصل"
                @update:model-value="applyFilters"
              />
              <AppSelect
                v-model="categoryFilter"
                :items="categoryOptions"
                class="filter-inline-12"
                placeholder="الفئة"
                @update:model-value="applyFilters"
              />
              <VBtn prepend-icon="tabler-filter" variant="tonal" @click="applyFilters(1)">
                تطبيق
              </VBtn>
              <VBtn prepend-icon="tabler-filter-off" variant="text" color="secondary" @click="resetFilters">
                إعادة تعيين
              </VBtn>
            </div>

            <VDataTableServer
              v-model:page="currentPage"
              v-model:items-per-page="itemsPerPage"
              :headers="assetHeaders"
              :items="assets?.data || []"
              :items-length="assets?.total || 0"
              item-value="id"
              class="text-no-wrap"
              dir="rtl"
              @update:options="updateOptions"
            >
              <template #item.asset_tag="{ item }">
                <VChip size="small" color="primary" variant="tonal">
                  {{ item.asset_tag }}
                </VChip>
              </template>
              <template #item.serial_number="{ item }">
                <span class="text-body-2">{{ item.serial_number || '-' }}</span>
              </template>
              <template #item.inventory_item="{ item }">
                <div v-if="item.inventory_item" class="d-flex align-center gap-2">
                  <VAvatar v-if="imageUrl(item.inventory_item.image)" size="32" :image="imageUrl(item.inventory_item.image)" />
                  <VAvatar v-else size="32" color="secondary">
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
                <span v-else class="text-body-2">-</span>
              </template>
              <template #item.condition="{ item }">
                <VChip :color="getConditionColor(item.condition)" size="small" variant="tonal">
                  {{ getConditionLabel(item.condition) }}
                </VChip>
              </template>
              <template #item.status="{ item }">
                <VChip :color="getStatusColor(item.status)" size="small" variant="tonal">
                  {{ getStatusLabel(item.status) }}
                </VChip>
              </template>
              <template #item.location="{ item }">
                <span class="text-body-2">{{ item.location ? (item.location.length > 25 ? `${item.location.slice(0, 25)}...` : item.location) : '-' }}</span>
              </template>
              <template #item.assigned_user="{ item }">
                <div v-if="item.assigned_user" class="d-flex align-center gap-2">
                  <VAvatar size="28" color="primary" variant="tonal">
                    <span class="text-caption font-weight-bold">{{ item.assigned_user.name?.charAt(0) }}</span>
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
                <VChip v-else size="small" color="secondary" variant="tonal">
                  غير معين
                </VChip>
              </template>
              <template #item.actions="{ item }">
                <div class="d-flex gap-1">
                  <VBtn icon size="small" variant="text" @click="router.visit(`/assets/${item.id}`)">
                    <VIcon size="20" icon="tabler-eye" />
                  </VBtn>
                  <VBtn v-if="hasPermission('assets.main.edit')" icon size="small" variant="text" @click="router.visit(`/assets/${item.id}/edit`)">
                    <VIcon size="20" icon="tabler-edit" />
                  </VBtn>
                  <VBtn v-if="hasPermission('assets.main.delete')" icon size="small" color="error" variant="text" @click="deleteAsset(item.id)">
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
                    @click="resetAssetsFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="hasPermission('assets.main.create')"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/assets/create')"
                  >
                    إضافة أصل
                  </VBtn>
                </DsEmptyState>
              </template>
            </VDataTableServer>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
