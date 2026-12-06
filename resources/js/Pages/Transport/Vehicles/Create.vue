<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, watch } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  assets: Array<{
    id: number
    asset_tag: string
    serial_number: string | null
    inventory_item_id: number | null
    inventoryItem?: {
      id: number
      name: string
      category: string | null
    }
  }>
  vehicleInventoryItems?: Array<{ id: number; name: string; category: string }>
}>()

const form = useForm({
  name: '',
  plate_number: '',
  type: '',
  brand: '',
  model: '',
  year: null as number | null,
  color: '',
  source_type: 'asset' as 'asset' | 'rented',
  asset_id: null as number | null,
  rental_company: '',
  rental_contact: '',
  rental_cost: null as number | null,
  status: 'available' as 'available' | 'in_use' | 'maintenance' | 'out_of_service',
  notes: '',
})

const assetOptions = computed(() => {
  const options = [{ title: 'اختر الأصل', value: null }]

  if (props.assets && props.assets.length > 0) {
    props.assets.forEach((asset) => {
      const inventoryItem = asset.inventoryItem
      const category = inventoryItem?.category || 'غير محدد'
      const name = inventoryItem?.name || 'غير محدد'

      options.push({
        title: `${asset.asset_tag}${asset.serial_number ? ` (${asset.serial_number})` : ''} - ${name} (${category})`,
        value: asset.id,
      })
    })
  }

  return options
})

// عند اختيار الأصل، نأخذ اسمه تلقائياً
const selectedAsset = computed(() => {
  if (!form.asset_id)
    return null
  return props.assets.find(a => a.id === form.asset_id)
})

watch(() => form.asset_id, (newAssetId) => {
  if (newAssetId && form.source_type === 'asset') {
    const asset = props.assets.find(a => a.id === newAssetId)
    if (asset) {
      // نستخدم asset_tag كاسم افتراضي
      form.name = asset.asset_tag || ''
    }
  }
})

function submit() {
  form.post('/transport/vehicles', {
    preserveScroll: true,
    onSuccess: () => {
      router.visit('/transport/vehicles')
    },
  })
}
</script>

<template>
  <Head title="إضافة سيارة جديدة" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle>إضافة سيارة جديدة</VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol
                v-if="form.source_type === 'rented'"
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.name"
                  label="اسم السيارة"
                  required
                  :error-messages="form.errors.name"
                />
              </VCol>

              <VCol
                v-if="form.source_type === 'asset'"
                cols="12"
                md="6"
              >
                <VAlert
                  type="info"
                  variant="tonal"
                  class="mb-0"
                >
                  <div class="text-body-2">
                    <strong>الأصل المختار:</strong> {{ selectedAsset?.asset_tag || 'لم يتم الاختيار' }}
                  </div>
                </VAlert>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.plate_number"
                  label="رقم اللوحة"
                  required
                  :error-messages="form.errors.plate_number"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <AppTextField
                  v-model="form.type"
                  label="نوع السيارة"
                  :error-messages="form.errors.type"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <AppTextField
                  v-model="form.brand"
                  label="الماركة"
                  :error-messages="form.errors.brand"
                />
              </VCol>

              <VCol
                cols="12"
                md="4"
              >
                <AppTextField
                  v-model="form.model"
                  label="الموديل"
                  :error-messages="form.errors.model"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.year"
                  label="سنة الصنع"
                  type="number"
                  :min="1900"
                  :max="new Date().getFullYear() + 1"
                  :error-messages="form.errors.year"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.color"
                  label="اللون"
                  :error-messages="form.errors.color"
                />
              </VCol>

              <VCol cols="12">
                <VDivider class="my-4" />
                <VCardTitle class="pa-0 mb-4">
                  معلومات المصدر
                </VCardTitle>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.source_type"
                  :items="[
                    { title: 'من الأصول', value: 'asset' },
                    { title: 'متأجرة', value: 'rented' },
                  ]"
                  label="نوع المصدر"
                  required
                  :error-messages="form.errors.source_type"
                />
              </VCol>

              <VCol
                v-if="form.source_type === 'asset'"
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.asset_id"
                  :items="assetOptions"
                  label="اختر الأصل (السيارة من الأصول)"
                  required
                  :error-messages="form.errors.asset_id"
                />
                <DsEmptyState
                  v-if="props.assets.length === 0"
                  compact
                  class="mt-2"
                  title="لا أصول متاحة"
                  description="أضف أولاً أصلاً مرتبطاً بعنصر مخزني وحالته «متاح»، ثم ارجع لاختيار السيارة من الأصول."
                  icon="tabler-car"
                >
                  <VBtn
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="router.visit('/inventory/assets/create')"
                  >
                    إضافة أصل جديد
                  </VBtn>
                </DsEmptyState>
                <VAlert
                  v-else-if="props.vehicleInventoryItems && props.vehicleInventoryItems.length === 0"
                  type="info"
                  variant="tonal"
                  class="mt-2"
                >
                  <div class="text-body-2">
                    <strong>ملاحظة:</strong> يجب إضافة عنصر مخزني من نوع "سيارة" أولاً من صفحة
                    <VBtn
                      size="small"
                      variant="text"
                      color="primary"
                      @click="router.visit('/inventory?tab=inventory')"
                    >
                      إدارة المخزون
                    </VBtn>
                    ثم إضافة أصل من هذا العنصر.
                  </div>
                </VAlert>
                <VAlert
                  v-else
                  type="info"
                  variant="tonal"
                  class="mt-2"
                >
                  <div class="text-body-2">
                    <strong>تم العثور على {{ props.assets.length }} أصل متاح</strong>
                    <br>
                    <span class="text-caption">
                      يمكنك اختيار أي أصل من القائمة أعلاه
                    </span>
                  </div>
                </VAlert>
              </VCol>

              <template v-if="form.source_type === 'rented'">
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.rental_company"
                    label="شركة التأجير"
                    required
                    :error-messages="form.errors.rental_company"
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.rental_contact"
                    label="جهة الاتصال للتأجير"
                    :error-messages="form.errors.rental_contact"
                  />
                </VCol>
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model.number="form.rental_cost"
                    label="تكلفة التأجير الشهرية"
                    type="number"
                    min="0"
                    :error-messages="form.errors.rental_cost"
                  />
                </VCol>
              </template>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.status"
                  :items="[
                    { title: 'متاحة', value: 'available' },
                    { title: 'قيد الاستخدام', value: 'in_use' },
                    { title: 'في الصيانة', value: 'maintenance' },
                    { title: 'خارج الخدمة', value: 'out_of_service' },
                  ]"
                  label="الحالة"
                  required
                  :error-messages="form.errors.status"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.notes"
                  label="ملاحظات"
                  rows="3"
                  :error-messages="form.errors.notes"
                />
              </VCol>

              <VCol cols="12">
                <div class="d-flex gap-4">
                  <VBtn
                    type="submit"
                    :loading="form.processing"
                  >
                    حفظ
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="router.visit('/transport/vehicles')"
                  >
                    إلغاء
                  </VBtn>
                </div>
              </VCol>
            </VRow>
          </VForm>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>
