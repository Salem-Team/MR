<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import AppCrudActions from '@/components/AppCrudActions.vue'

const props = defineProps<{
  trips: any
  stats: {
    total: number
    total_cost: number
    total_distance: number
    total_duration: number
  }
  vehicles: Array<{ id: number; name: string; plate_number: string }>
  employees: Array<{ id: number; name: string; employee_code: string | null }>
  filters: {
    vehicle_id?: number
    driver_id?: number
    driver_type?: string
    trip_date_from?: string
    trip_date_to?: string
  }
}>()

const { hasPermission } = usePermission()

const headers = [
  { title: 'اسم الرحلة', key: 'trip_name' },
  { title: 'السيارة', key: 'vehicle' },
  { title: 'التاريخ', key: 'trip_date' },
  { title: 'من', key: 'origin' },
  { title: 'إلى', key: 'destination' },
  { title: 'المسافة (كم)', key: 'distance_km' },
  { title: 'المدة', key: 'duration_minutes' },
  { title: 'التكلفة', key: 'cost' },
  { title: 'السائق', key: 'driver' },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

const search = ref('')
const selectedVehicle = ref(props.filters?.vehicle_id || '')
const selectedDriver = ref(props.filters?.driver_id || '')
const selectedDriverType = ref(props.filters?.driver_type || '')
const dateFrom = ref(props.filters?.trip_date_from || '')
const dateTo = ref(props.filters?.trip_date_to || '')
const itemsPerPage = ref(props.trips?.per_page || 15)
const page = ref((props.trips?.current_page || 1) - 1)

watch(() => props.trips?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const tripsList = computed(() => {
  if (!props.trips || !props.trips.data)
    return []
  return props.trips.data
})

const vehicleOptions = computed(() => [
  { title: 'الكل', value: '' },
  ...props.vehicles.map(v => ({
    title: `${v.name} (${v.plate_number})`,
    value: v.id,
  })),
])

const employeeOptions = computed(() => [
  { title: 'الكل', value: '' },
  ...props.employees.map(emp => ({
    title: `${emp.name}${emp.employee_code ? ` (${emp.employee_code})` : ''}`,
    value: emp.id,
  })),
])

const driverTypeOptions = [
  { title: 'الكل', value: '' },
  { title: 'موظف', value: 'employee' },
  { title: 'خارجي', value: 'external' },
]

function updateOptions(options: any) {
  page.value = options.page - 1
  itemsPerPage.value = options.itemsPerPage

  router.get('/transport/trips', {
    vehicle_id: selectedVehicle.value || undefined,
    driver_id: selectedDriver.value || undefined,
    driver_type: selectedDriverType.value || undefined,
    trip_date_from: dateFrom.value || undefined,
    trip_date_to: dateTo.value || undefined,
    page: options.page,
    per_page: options.itemsPerPage,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

function applyFilters() {
  router.get('/transport/trips', {
    vehicle_id: selectedVehicle.value || undefined,
    driver_id: selectedDriver.value || undefined,
    driver_type: selectedDriverType.value || undefined,
    trip_date_from: dateFrom.value || undefined,
    trip_date_to: dateTo.value || undefined,
    page: 1,
    per_page: itemsPerPage.value,
  }, {
    preserveState: true,
    preserveScroll: true,
  })
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 0,
  }).format(amount)
}

function formatDuration(minutes: number | null) {
  if (!minutes)
    return '-'
  const hours = Math.floor(minutes / 60)
  const mins = minutes % 60
  if (hours > 0)
    return `${hours} س ${mins} د`

  return `${mins} د`
}

const hasTripsFilters = computed(() =>
  !!(selectedVehicle.value || selectedDriver.value || selectedDriverType.value
    || dateFrom.value || dateTo.value),
)

function resetTripsFilters() {
  selectedVehicle.value = ''
  selectedDriver.value = ''
  selectedDriverType.value = ''
  dateFrom.value = ''
  dateTo.value = ''
  page.value = 0
  router.get('/transport/trips', {
    page: 1,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyTripsDescription = computed(() =>
  hasTripsFilters.value
    ? 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع التواريخ أو مسح المرشحات لإظهار كل الرحلات.'
    : 'لم تُسجَّل أي رحلات بعد. يمكنك إضافة أول رحلة ومتابعة التكلفة والمسافة من هذه القائمة.',
)
</script>

<template>
  <Head title="الرحلات" />

  <div class="index-page-layout" dir="rtl">
    <VRow>
      <!-- Statistics Cards -->
      <VCol cols="12">
        <VRow>
          <VCol
            cols="12"
            sm="6"
            md="3"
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
                      إجمالي الرحلات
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
            md="3"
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
                      إجمالي التكلفة
                    </p>
                    <h3 class="text-h3 font-weight-bold text-success mb-1">
                      {{ formatCurrency(stats.total_cost) }}
                    </h3>
                  </div>
                  <VAvatar
                    color="success"
                    variant="tonal"
                    size="64"
                    rounded
                  >
                    <VIcon
                      icon="tabler-currency-dollar"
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
            md="3"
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
                      إجمالي المسافة
                    </p>
                    <h3 class="text-h3 font-weight-bold text-info mb-1">
                      {{ stats.total_distance.toFixed(2) }} كم
                    </h3>
                  </div>
                  <VAvatar
                    color="info"
                    variant="tonal"
                    size="64"
                    rounded
                  >
                    <VIcon
                      icon="tabler-road"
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
            md="3"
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
                      إجمالي المدة
                    </p>
                    <h3 class="text-h3 font-weight-bold text-warning mb-1">
                      {{ formatDuration(stats.total_duration) }}
                    </h3>
                  </div>
                  <VAvatar
                    color="warning"
                    variant="tonal"
                    size="64"
                    rounded
                  >
                    <VIcon
                      icon="tabler-clock"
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
                    icon="tabler-route"
                    size="24"
                  />
                  الرحلات
                </VCardTitle>
                <VCardSubtitle>
                  إدارة ومتابعة رحلات النقل
                </VCardSubtitle>
              </div>
              <VBtn
                prepend-icon="tabler-plus"
                @click="router.visit('/transport/trips/create')"
              >
                إضافة رحلة جديدة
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
                <div class="d-flex align-center gap-4 flex-wrap trips-filters-row">
                  <AppSelect
                    v-model="selectedVehicle"
                    :items="vehicleOptions"
                    class="trips-filter-field trips-filter-vehicle"
                    placeholder="السيارة"
                    prepend-inner-icon="tabler-car"
                    density="compact"
                  />
                  <AppSelect
                    v-model="selectedDriverType"
                    :items="driverTypeOptions"
                    class="trips-filter-field trips-filter-driver-type"
                    placeholder="نوع السائق"
                    prepend-inner-icon="tabler-user"
                    density="compact"
                  />
                  <AppSelect
                    v-if="selectedDriverType === 'employee'"
                    v-model="selectedDriver"
                    :items="employeeOptions"
                    class="trips-filter-field trips-filter-driver"
                    placeholder="السائق"
                    prepend-inner-icon="tabler-user-check"
                    density="compact"
                  />
                  <AppDateTimePicker
                    v-model="dateFrom"
                    label="من تاريخ"
                    class="trips-filter-field trips-filter-date"
                    density="compact"
                  />
                  <AppDateTimePicker
                    v-model="dateTo"
                    label="إلى تاريخ"
                    class="trips-filter-field trips-filter-date"
                    density="compact"
                  />
                  <VBtn
                    v-if="selectedVehicle || selectedDriver || selectedDriverType || dateFrom || dateTo"
                    icon="tabler-x"
                    variant="text"
                    size="small"
                    color="error"
                    @click="selectedVehicle = ''; selectedDriver = ''; selectedDriverType = ''; dateFrom = ''; dateTo = ''; applyFilters()"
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
              :items="tripsList"
              :items-length="props.trips?.total || 0"
              item-value="id"
              class="text-no-wrap"
              dir="rtl"
              hover
              density="comfortable"
              @update:options="updateOptions"
            >
              <template #item.vehicle="{ item }: { item: any }">
                <div class="d-flex align-center gap-2">
                  <VIcon
                    icon="tabler-car"
                    size="20"
                    color="primary"
                  />
                  <div>
                    <p class="text-body-1 font-weight-medium mb-0">
                      {{ item.vehicle.name }}
                    </p>
                    <p class="text-caption text-medium-emphasis mb-0">
                      {{ item.vehicle.plate_number }}
                    </p>
                  </div>
                </div>
              </template>

              <template #item.distance_km="{ item }: { item: any }">
                <span class="text-body-2">
                  {{ item.distance_km ? `${item.distance_km.toFixed(2)} كم` : '-' }}
                </span>
              </template>

              <template #item.duration_minutes="{ item }: { item: any }">
                <span class="text-body-2">
                  {{ formatDuration(item.duration_minutes) }}
                </span>
              </template>

              <template #item.cost="{ item }: { item: any }">
                <span class="text-body-1 font-weight-bold text-success">
                  {{ formatCurrency(item.cost) }}
                </span>
              </template>

              <template #item.driver="{ item }: { item: any }">
                <div v-if="item.driver_type === 'employee'">
                  <VChip
                    v-if="item.driver"
                    size="small"
                    color="primary"
                    variant="tonal"
                  >
                    {{ item.driver.name }}
                  </VChip>
                </div>
                <div v-else>
                  <VChip
                    size="small"
                    color="info"
                    variant="tonal"
                  >
                    {{ item.external_driver_name }}
                  </VChip>
                </div>
              </template>

              <template #item.actions="{ item }: { item: any }">
                <AppCrudActions
                  :show-url="`/transport/trips/${item.id}`"
                  :edit-url="`/transport/trips/${item.id}/edit`"
                  :delete-url="`/transport/trips/${item.id}`"
                  permission-edit="transport.trips.edit"
                  permission-delete="transport.trips.delete"
                  delete-confirm-message="هل أنت متأكد من حذف هذه الرحلة؟ لا يمكن التراجع عن هذا الإجراء."
                  size="small"
                />
              </template>

              <template #no-data>
                <DsEmptyState
                  compact
                  title="لا توجد رحلات"
                  :description="emptyTripsDescription"
                  icon="tabler-truck"
                >
                  <VBtn
                    v-if="hasTripsFilters"
                    variant="tonal"
                    color="secondary"
                    @click="resetTripsFilters"
                  >
                    مسح المرشحات
                  </VBtn>
                  <VBtn
                    v-else
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/transport/trips/create')"
                  >
                    إضافة رحلة جديدة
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
.trips-filters-row {
  gap: 0.75rem;
}
.trips-filter-field {
  min-width: 0;
}
@media (min-width: 640px) {
  .trips-filter-vehicle,
  .trips-filter-driver {
    min-width: min(200px, 100%);
  }
  .trips-filter-driver-type,
  .trips-filter-date {
    min-width: min(150px, 100%);
  }
}
@media (max-width: 639px) {
  .trips-filter-field {
    flex: 1 1 100%;
    max-width: 100%;
  }
}
</style>
