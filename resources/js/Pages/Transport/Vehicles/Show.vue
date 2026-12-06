<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { useDialog } from '@/composables/useDialog'
import { usePermission } from '@/composables/usePermission'

const props = defineProps<{
  vehicle: {
    id: number
    name: string
    plate_number: string
    type: string | null
    brand: string | null
    model: string | null
    year: number | null
    color: string | null
    source_type: 'asset' | 'rented'
    source_type_label: string
    asset: { id: number; asset_tag: string } | null
    rental_company: string | null
    rental_contact: string | null
    rental_cost: number | null
    status: 'available' | 'in_use' | 'maintenance' | 'out_of_service'
    status_label: string
    notes: string | null
    trips_count: number
    total_cost: number
    total_distance: number
    recent_trips: Array<{
      id: number
      trip_name: string
      trip_date: string
      cost: number
    }>
  }
}>()
const { showConfirmDelete, showAlert } = useDialog()
const { hasPermission } = usePermission()

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('ar-SA', {
    style: 'currency',
    currency: 'EGP',
    minimumFractionDigits: 0,
  }).format(amount)
}

async function confirmDelete() {
  if (!(await showConfirmDelete(`هل أنت متأكد من حذف السيارة "${props.vehicle.name}"؟ لا يمكن التراجع عن هذا الإجراء.`)))
    return
  router.delete(`/transport/vehicles/${props.vehicle.id}`, {
    preserveScroll: false,
    onSuccess: () => {},
    onError: (errors: any) => {
      if (errors?.error)
        showAlert(errors.error, 'error')
    },
  })
}
</script>

<template>
  <Head :title="`سيارة: ${vehicle.name}`" />

  <div class="show-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center justify-space-between">
            <span>تفاصيل السيارة</span>
            <div class="d-flex gap-2">
              <VBtn
                v-if="hasPermission('transport.vehicles.edit')"
                variant="tonal"
                @click="router.visit(`/transport/vehicles/${vehicle.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                v-if="hasPermission('transport.vehicles.delete')"
                variant="tonal"
                color="error"
                @click="confirmDelete"
              >
                حذف
              </VBtn>
              <VBtn
                variant="tonal"
                @click="router.visit('/transport/vehicles')"
              >
                رجوع
              </VBtn>
            </div>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VRow>
              <!-- Basic Info -->
              <VCol cols="12">
                <h3 class="text-h6 mb-4">
                  المعلومات الأساسية
                </h3>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  اسم السيارة
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ vehicle.name }}
                </p>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  رقم اللوحة
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ vehicle.plate_number }}
                </p>
              </VCol>
              <VCol
                v-if="vehicle.type"
                cols="12"
                md="4"
              >
                <p class="text-body-2 mb-1">
                  النوع
                </p>
                <p class="text-body-1">
                  {{ vehicle.type }}
                </p>
              </VCol>
              <VCol
                v-if="vehicle.brand"
                cols="12"
                md="4"
              >
                <p class="text-body-2 mb-1">
                  الماركة
                </p>
                <p class="text-body-1">
                  {{ vehicle.brand }}
                </p>
              </VCol>
              <VCol
                v-if="vehicle.model"
                cols="12"
                md="4"
              >
                <p class="text-body-2 mb-1">
                  الموديل
                </p>
                <p class="text-body-1">
                  {{ vehicle.model }}
                </p>
              </VCol>
              <VCol
                v-if="vehicle.year"
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  سنة الصنع
                </p>
                <p class="text-body-1">
                  {{ vehicle.year }}
                </p>
              </VCol>
              <VCol
                v-if="vehicle.color"
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  اللون
                </p>
                <p class="text-body-1">
                  {{ vehicle.color }}
                </p>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  الحالة
                </p>
                <VChip
                  :color="
                    vehicle.status === 'available'
                      ? 'success'
                      : vehicle.status === 'in_use'
                        ? 'info'
                        : vehicle.status === 'maintenance'
                          ? 'warning'
                          : 'error'
                  "
                  size="small"
                >
                  {{ vehicle.status_label }}
                </VChip>
              </VCol>

              <!-- Source Info -->
              <VCol cols="12">
                <VDivider class="my-4" />
                <h3 class="text-h6 mb-4">
                  معلومات المصدر
                </h3>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  نوع المصدر
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ vehicle.source_type_label }}
                </p>
              </VCol>
              <VCol
                v-if="vehicle.source_type === 'asset' && vehicle.asset"
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  الأصل المرتبط
                </p>
                <p class="text-body-1">
                  {{ vehicle.asset.asset_tag }}
                </p>
              </VCol>
              <template v-if="vehicle.source_type === 'rented'">
                <VCol
                  v-if="vehicle.rental_company"
                  cols="12"
                  md="6"
                >
                  <p class="text-body-2 mb-1">
                    شركة التأجير
                  </p>
                  <p class="text-body-1">
                    {{ vehicle.rental_company }}
                  </p>
                </VCol>
                <VCol
                  v-if="vehicle.rental_contact"
                  cols="12"
                  md="6"
                >
                  <p class="text-body-2 mb-1">
                    جهة الاتصال
                  </p>
                  <p class="text-body-1">
                    {{ vehicle.rental_contact }}
                  </p>
                </VCol>
                <VCol
                  v-if="vehicle.rental_cost"
                  cols="12"
                  md="6"
                >
                  <p class="text-body-2 mb-1">
                    تكلفة التأجير الشهرية
                  </p>
                  <p class="text-body-1 font-weight-medium">
                    {{ formatCurrency(vehicle.rental_cost) }}
                  </p>
                </VCol>
              </template>

              <!-- Statistics -->
              <VCol cols="12">
                <VDivider class="my-4" />
                <h3 class="text-h6 mb-4">
                  إحصائيات الرحلات
                </h3>
              </VCol>
              <VCol
                cols="12"
                md="4"
              >
                <VCard variant="tonal">
                  <VCardText>
                    <p class="text-body-2 mb-1">
                      عدد الرحلات
                    </p>
                    <p class="text-h5 font-weight-bold">
                      {{ vehicle.trips_count }}
                    </p>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="4"
              >
                <VCard variant="tonal">
                  <VCardText>
                    <p class="text-body-2 mb-1">
                      إجمالي المسافة
                    </p>
                    <p class="text-h5 font-weight-bold">
                      {{ vehicle.total_distance.toFixed(2) }} كم
                    </p>
                  </VCardText>
                </VCard>
              </VCol>
              <VCol
                cols="12"
                md="4"
              >
                <VCard variant="tonal">
                  <VCardText>
                    <p class="text-body-2 mb-1">
                      إجمالي التكلفة
                    </p>
                    <p class="text-h5 font-weight-bold">
                      {{ formatCurrency(vehicle.total_cost) }}
                    </p>
                  </VCardText>
                </VCard>
              </VCol>

              <!-- Recent Trips -->
              <VCol
                v-if="vehicle.recent_trips && vehicle.recent_trips.length > 0"
                cols="12"
              >
                <VDivider class="my-4" />
                <h3 class="text-h6 mb-4">
                  الرحلات الأخيرة
                </h3>
                <VTable>
                  <thead>
                    <tr>
                      <th>اسم الرحلة</th>
                      <th>التاريخ</th>
                      <th>التكلفة</th>
                      <th>الإجراءات</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr
                      v-for="trip in vehicle.recent_trips"
                      :key="trip.id"
                    >
                      <td>{{ trip.trip_name }}</td>
                      <td>{{ trip.trip_date }}</td>
                      <td>{{ formatCurrency(trip.cost) }}</td>
                      <td>
                        <VBtn
                          size="small"
                          variant="text"
                          @click="router.visit(`/transport/trips/${trip.id}`)"
                        >
                          عرض
                        </VBtn>
                      </td>
                    </tr>
                  </tbody>
                </VTable>
              </VCol>

              <!-- Notes -->
              <VCol
                v-if="vehicle.notes"
                cols="12"
              >
                <VDivider class="my-4" />
                <h3 class="text-h6 mb-4">
                  ملاحظات
                </h3>
                <p class="text-body-1">
                  {{ vehicle.notes }}
                </p>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
