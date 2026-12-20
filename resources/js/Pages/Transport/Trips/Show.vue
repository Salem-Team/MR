<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { formatDate, formatDateTime } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'
import { usePermission } from '@/composables/usePermission'
import { paymentMethodLabel } from '@/constants/paymentMethods'

const props = defineProps<{
  trip: {
    id: number
    trip_name: string
    description: string | null
    vehicle: { id: number; name: string; plate_number: string; type: string | null }
    trip_date: string
    start_time: string | null
    end_time: string | null
    duration_minutes: number | null
    origin: string | null
    destination: string | null
    distance_km: number | null
    cost: number
    driver_type: string
    driver: { id: number; name: string; employee_code: string | null } | null
    external_driver_name: string | null
    external_driver_phone: string | null
    external_driver_id_number: string | null
    notes: string | null
    payment_method?: string | null
    sections: Array<{
      id: number
      name: string
      order: number
      fields: Array<{ id: number; key: string; value: string | null; order: number }>
    }>
    creator: { id: number; name: string } | null
    created_at: string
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

function formatDuration(minutes: number | null) {
  if (!minutes)
    return '-'
  const hours = Math.floor(minutes / 60)
  const mins = minutes % 60
  if (hours > 0)
    return `${hours} ساعة و ${mins} دقيقة`

  return `${mins} دقيقة`
}

async function confirmDelete() {
  if (!(await showConfirmDelete(`هل أنت متأكد من حذف الرحلة "${props.trip.trip_name}"؟ لا يمكن التراجع عن هذا الإجراء.`)))
    return
  router.delete(`/transport/trips/${props.trip.id}`, {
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
  <Head :title="`رحلة: ${trip.trip_name}`" />

  <div class="show-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center justify-space-between">
            <span>تفاصيل الرحلة</span>
            <div class="d-flex gap-2">
              <VBtn
                v-if="hasPermission('transport.trips.edit')"
                variant="tonal"
                @click="router.visit(`/transport/trips/${trip.id}/edit`)"
              >
                تعديل
              </VBtn>
              <VBtn
                v-if="hasPermission('transport.trips.delete')"
                variant="tonal"
                color="error"
                @click="confirmDelete"
              >
                حذف
              </VBtn>
              <VBtn
                variant="tonal"
                @click="router.visit('/transport/trips')"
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
                  اسم الرحلة
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ trip.trip_name }}
                </p>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  السيارة
                </p>
                <div class="d-flex align-center gap-2">
                  <VIcon
                    icon="tabler-car"
                    size="20"
                    color="primary"
                  />
                  <p class="text-body-1 font-weight-medium mb-0">
                    {{ trip.vehicle.name }} ({{ trip.vehicle.plate_number }})
                  </p>
                </div>
              </VCol>
              <VCol
                v-if="trip.description"
                cols="12"
              >
                <p class="text-body-2 mb-1">
                  الوصف
                </p>
                <p class="text-body-1">
                  {{ trip.description }}
                </p>
              </VCol>

              <!-- Trip Details -->
              <VCol cols="12">
                <VDivider class="my-4" />
                <h3 class="text-h6 mb-4">
                  تفاصيل الرحلة
                </h3>
              </VCol>
              <VCol
                cols="12"
                md="4"
              >
                <p class="text-body-2 mb-1">
                  تاريخ الرحلة
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ formatDate(trip.trip_date) }}
                </p>
              </VCol>
              <VCol
                v-if="trip.start_time"
                cols="12"
                md="4"
              >
                <p class="text-body-2 mb-1">
                  وقت البدء
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ trip.start_time }}
                </p>
              </VCol>
              <VCol
                v-if="trip.end_time"
                cols="12"
                md="4"
              >
                <p class="text-body-2 mb-1">
                  وقت الانتهاء
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ trip.end_time }}
                </p>
              </VCol>
              <VCol
                v-if="trip.duration_minutes"
                cols="12"
                md="4"
              >
                <p class="text-body-2 mb-1">
                  المدة
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ formatDuration(trip.duration_minutes) }}
                </p>
              </VCol>
              <VCol
                v-if="trip.origin"
                cols="12"
                md="4"
              >
                <p class="text-body-2 mb-1">
                  نقطة الانطلاق
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ trip.origin }}
                </p>
              </VCol>
              <VCol
                v-if="trip.destination"
                cols="12"
                md="4"
              >
                <p class="text-body-2 mb-1">
                  الوجهة
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ trip.destination }}
                </p>
              </VCol>
              <VCol
                v-if="trip.distance_km"
                cols="12"
                md="4"
              >
                <p class="text-body-2 mb-1">
                  المسافة
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ trip.distance_km.toFixed(2) }} كم
                </p>
              </VCol>
              <VCol
                cols="12"
                md="4"
              >
                <p class="text-body-2 mb-1">
                  التكلفة
                </p>
                <p class="text-h6 font-weight-bold text-success">
                  {{ formatCurrency(trip.cost) }}
                </p>
              </VCol>

              <!-- Driver Info -->
              <VCol cols="12">
                <VDivider class="my-4" />
                <h3 class="text-h6 mb-4">
                  معلومات السائق
                </h3>
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  نوع السائق
                </p>
                <VChip
                  :color="trip.driver_type === 'employee' ? 'primary' : 'info'"
                  variant="tonal"
                >
                  {{ trip.driver_type === 'employee' ? 'موظف' : 'خارجي' }}
                </VChip>
              </VCol>
              <VCol
                v-if="trip.driver_type === 'employee' && trip.driver"
                cols="12"
                md="6"
              >
                <p class="text-body-2 mb-1">
                  السائق
                </p>
                <p class="text-body-1 font-weight-medium">
                  {{ trip.driver.name }}
                  <span
                    v-if="trip.driver.employee_code"
                    class="text-caption text-medium-emphasis"
                  >({{ trip.driver.employee_code }})</span>
                </p>
              </VCol>
              <template v-if="trip.driver_type === 'external'">
                <VCol
                  cols="12"
                  md="4"
                >
                  <p class="text-body-2 mb-1">
                    اسم السائق الخارجي
                  </p>
                  <p class="text-body-1 font-weight-medium">
                    {{ trip.external_driver_name }}
                  </p>
                </VCol>
                <VCol
                  v-if="trip.external_driver_phone"
                  cols="12"
                  md="4"
                >
                  <p class="text-body-2 mb-1">
                    رقم الهاتف
                  </p>
                  <p class="text-body-1 font-weight-medium">
                    {{ trip.external_driver_phone }}
                  </p>
                </VCol>
                <VCol
                  v-if="trip.external_driver_id_number"
                  cols="12"
                  md="4"
                >
                  <p class="text-body-2 mb-1">
                    رقم الهوية
                  </p>
                  <p class="text-body-1 font-weight-medium">
                    {{ trip.external_driver_id_number }}
                  </p>
                </VCol>
              </template>

              <!-- Dynamic Sections -->
              <VCol
                v-if="trip.sections && trip.sections.length > 0"
                cols="12"
              >
                <VDivider class="my-4" />
                <h3 class="text-h6 mb-4">
                  الأقسام الإضافية
                </h3>
                <VExpansionPanels>
                  <VExpansionPanel
                    v-for="section in trip.sections"
                    :key="section.id"
                  >
                    <VExpansionPanelTitle>
                      {{ section.name }}
                    </VExpansionPanelTitle>
                    <VExpansionPanelText>
                      <VList>
                        <VListItem
                          v-for="field in section.fields"
                          :key="field.id"
                        >
                          <VListItemTitle>
                            {{ field.key }}
                          </VListItemTitle>
                          <VListItemSubtitle>
                            {{ field.value || '-' }}
                          </VListItemSubtitle>
                        </VListItem>
                      </VList>
                    </VExpansionPanelText>
                  </VExpansionPanel>
                </VExpansionPanels>
              </VCol>

              <VCol cols="12">
                <p class="text-body-2 mb-1">
                  طريقة الدفع
                </p>
                <p class="text-body-1">
                  {{ paymentMethodLabel(trip.payment_method) }}
                </p>
              </VCol>

              <!-- Notes -->
              <VCol
                v-if="trip.notes"
                cols="12"
              >
                <VDivider class="my-4" />
                <p class="text-body-2 mb-1">
                  ملاحظات
                </p>
                <p class="text-body-1">
                  {{ trip.notes }}
                </p>
              </VCol>

              <!-- Metadata -->
              <VCol cols="12">
                <VDivider class="my-4" />
                <p class="text-caption text-medium-emphasis">
                  تم الإنشاء بواسطة: {{ trip.creator?.name || 'غير معروف' }} في {{ formatDateTime(trip.created_at) }}
                </p>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
