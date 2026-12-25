<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import AppCrudActions from '@/components/AppCrudActions.vue'

const props = defineProps<{
  vehicles: any
  stats: {
    total: number
    available: number
    in_use: number
    maintenance: number
    assets: number
    rented: number
  }
  filters: {
    source_type?: string
    status?: string
    search?: string
  }
}>()

const { hasPermission } = usePermission()

const headers = [
  { title: 'الاسم', key: 'name' },
  { title: 'رقم اللوحة', key: 'plate_number' },
  { title: 'النوع', key: 'type' },
  { title: 'الماركة', key: 'brand' },
  { title: 'الموديل', key: 'model' },
  { title: 'سنة الصنع', key: 'year' },
  { title: 'المصدر', key: 'source_type' },
  { title: 'الحالة', key: 'status' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref(props.filters?.search || '')
const selectedSourceType = ref(props.filters?.source_type || '')
const selectedStatus = ref(props.filters?.status || '')
const itemsPerPage = ref(props.vehicles?.per_page || 15)
const page = ref((props.vehicles?.current_page || 1) - 1)

watch(() => props.vehicles?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const vehiclesList = computed(() => {
  if (!props.vehicles || !props.vehicles.data)
    return []
  return props.vehicles.data
})

const sourceTypeOptions = [
  { title: 'الكل', value: '' },
  { title: 'من الأصول', value: 'asset' },
  { title: 'متأجرة', value: 'rented' },
]

const statusOptions = [
  { title: 'الكل', value: '' },
  { title: 'متاحة', value: 'available' },
  { title: 'قيد الاستخدام', value: 'in_use' },
  { title: 'في الصيانة', value: 'maintenance' },
  { title: 'خارج الخدمة', value: 'out_of_service' },
]

function updateOptions(options: any) {
  page.value = options.page - 1
  itemsPerPage.value = options.itemsPerPage

  router.get('/transport/vehicles', {
    source_type: selectedSourceType.value || undefined,
    status: selectedStatus.value || undefined,
    search: search.value || undefined,
    page: options.page,
    per_page: options.itemsPerPage,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

function applyFilters() {
  router.get('/transport/vehicles', {
    source_type: selectedSourceType.value || undefined,
    status: selectedStatus.value || undefined,
    search: search.value || undefined,
    page: 1,
    per_page: itemsPerPage.value,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const hasVehiclesFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedSourceType.value || selectedStatus.value),
)

function resetVehiclesFilters() {
  search.value = ''
  selectedSourceType.value = ''
  selectedStatus.value = ''
  page.value = 0
  router.get('/transport/vehicles', {
    page: 1,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyVehiclesDescription = computed(() =>
  hasVehiclesFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع البحث أو مسح المرشحات لإظهار كل السيارات.'
    : 'لم تُسجَّل أي مركبات بعد. يمكنك إضافة سيارة جديدة وربطها بالأسطول من هذه القائمة.',
)
</script>

<template>
  <Head title="السيارات" />

  <div class="index-page-layout" dir="rtl">
    <VRow>
      <!-- Statistics Cards -->
      <VCol cols="12">
        <VRow>
          <VCol
            cols="12"
            sm="6"
            md="2"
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
                      إجمالي السيارات
                    </p>
                    <h3 class="text-h3 font-weight-bold mb-1">
                      {{ stats.total }}
                    </h3>
                  </div>
                  <VAvatar
                    color="primary"
                    variant="tonal"
                    size="64"
                    rounded
                  >
                    <VIcon
                      icon="tabler-car"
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
            md="2"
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
                      متاحة
                    </p>
                    <h3 class="text-h3 font-weight-bold text-success mb-1">
                      {{ stats.available }}
                    </h3>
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
            md="2"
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
                      قيد الاستخدام
                    </p>
                    <h3 class="text-h3 font-weight-bold text-info mb-1">
                      {{ stats.in_use }}
                    </h3>
                  </div>
                  <VAvatar
                    color="info"
                    variant="tonal"
                    size="64"
                    rounded
                  >
                    <VIcon
                      icon="tabler-route"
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
            md="2"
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
                      {{ stats.maintenance }}
                    </h3>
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
            md="2"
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
                      من الأصول
                    </p>
                    <h3 class="text-h3 font-weight-bold mb-1">
                      {{ stats.assets }}
                    </h3>
                  </div>
                  <VAvatar
                    color="primary"
                    variant="tonal"
                    size="64"
                    rounded
                  >
                    <VIcon
                      icon="tabler-package"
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
            md="2"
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
                      متأجرة
                    </p>
                    <h3 class="text-h3 font-weight-bold mb-1">
                      {{ stats.rented }}
                    </h3>
                  </div>
                  <VAvatar
                    color="info"
                    variant="tonal"
                    size="64"
                    rounded
                  >
                    <VIcon
                      icon="tabler-handshake"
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
                    icon="tabler-car"
                    size="24"
                  />
                  السيارات
                </VCardTitle>
                <VCardSubtitle>
                  إدارة أسطول السيارات
                </VCardSubtitle>
              </div>
              <VBtn
                v-if="hasPermission('transport.vehicles.create')"
                prepend-icon="tabler-plus"
                @click="router.visit('/transport/vehicles/create')"
              >
                إضافة سيارة جديدة
              </VBtn>
            </div>
          </VCardItem>

          <VDivider />

          <VCardText>
            <VCard
              variant="tonal"
              color="primary"
              class="mb-6"
            >
              <VCardText>
                <div class="d-flex align-center gap-4 flex-wrap vehicles-filters-row">
                  <AppTextField
                    v-model="search"
                    placeholder="بحث..."
                    prepend-inner-icon="tabler-search"
                    class="vehicles-filter-search"
                    density="compact"
                    @keyup.enter="applyFilters"
                  />
                  <AppSelect
                    v-model="selectedSourceType"
                    :items="sourceTypeOptions"
                    class="vehicles-filter-select"
                    placeholder="نوع المصدر"
                    prepend-inner-icon="tabler-package"
                    density="compact"
                  />
                  <AppSelect
                    v-model="selectedStatus"
                    :items="statusOptions"
                    class="vehicles-filter-select"
                    placeholder="الحالة"
                    prepend-inner-icon="tabler-info-circle"
                    density="compact"
                  />
                  <VBtn
                    v-if="search || selectedSourceType || selectedStatus"
                    icon="tabler-x"
                    variant="text"
                    size="small"
                    color="error"
                    @click="search = ''; selectedSourceType = ''; selectedStatus = ''; applyFilters()"
                  >
                    مسح
                  </VBtn>
                </div>
              </VCardText>
            </VCard>

            <VDataTableServer
              v-model:items-per-page="itemsPerPage"
              :page="page + 1" @update:page="(v: number) => page = v - 1"
              :headers="headers"
              :items="vehiclesList"
              :items-length="props.vehicles?.total || 0"
              item-value="id"
              class="text-no-wrap"
              dir="rtl"
              hover
              density="comfortable"
              @update:options="updateOptions"
            >
              <template #item.source_type="{ item }: { item: any }">
                <VChip
                  :color="item.source_type === 'asset' ? 'primary' : 'info'"
                  size="small"
                  variant="tonal"
                >
                  {{ item.source_type_label }}
                </VChip>
              </template>

              <template #item.status="{ item }: { item: any }">
                <VChip
                  :color="item.status === 'available' ? 'success' : item.status === 'in_use' ? 'info' : item.status === 'maintenance' ? 'warning' : 'error'"
                  size="small"
                  variant="tonal"
                >
                  {{ item.status_label }}
                </VChip>
              </template>

              <template #item.actions="{ item }: { item: any }">
                <AppCrudActions
                  :show-url="`/transport/vehicles/${item.id}`"
                  :edit-url="`/transport/vehicles/${item.id}/edit`"
                  :delete-url="`/transport/vehicles/${item.id}`"
                  permission-edit="transport.vehicles.edit"
                  permission-delete="transport.vehicles.delete"
                  delete-confirm-message="هل أنت متأكد من حذف هذه السيارة؟ لا يمكن التراجع عن هذا الإجراء."
                  size="small"
                />
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد سيارات"
                  :description="emptyVehiclesDescription"
                  icon="tabler-car"
                >
                  <VBtn
                    v-if="hasVehiclesFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetVehiclesFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else-if="hasPermission('transport.vehicles.create')"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/transport/vehicles/create')"
                  >
                    إضافة سيارة جديدة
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

<style scoped>
.vehicles-filters-row { gap: 0.75rem; }
.vehicles-filter-search { min-width: 0; }
.vehicles-filter-select { min-width: 0; }
@media (min-width: 640px) {
  .vehicles-filter-search { min-width: min(250px, 100%); }
  .vehicles-filter-select { min-width: min(150px, 100%); }
}
@media (max-width: 639px) {
  .vehicles-filter-search,
  .vehicles-filter-select { flex: 1 1 100%; max-width: 100%; }
}
</style>
