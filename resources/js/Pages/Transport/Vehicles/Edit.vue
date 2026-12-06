<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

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
    asset_id: number | null
    rental_company: string | null
    rental_contact: string | null
    rental_cost: number | null
    status: 'available' | 'in_use' | 'maintenance' | 'out_of_service'
    notes: string | null
  }
  assets: Array<{ id: number; asset_tag: string; serial_number: string | null }>
}>()

const form = useForm({
  name: props.vehicle.name,
  plate_number: props.vehicle.plate_number,
  type: props.vehicle.type || '',
  brand: props.vehicle.brand || '',
  model: props.vehicle.model || '',
  year: props.vehicle.year,
  color: props.vehicle.color || '',
  source_type: props.vehicle.source_type,
  asset_id: props.vehicle.asset_id,
  rental_company: props.vehicle.rental_company || '',
  rental_contact: props.vehicle.rental_contact || '',
  rental_cost: props.vehicle.rental_cost,
  status: props.vehicle.status,
  notes: props.vehicle.notes || '',
})

const assetOptions = computed(() => [
  { title: 'اختر الأصل', value: null },
  ...props.assets.map(asset => ({
    title: `${asset.asset_tag}${asset.serial_number ? ` (${asset.serial_number})` : ''}`,
    value: asset.id,
  })),
])

function submit() {
  form.put(`/transport/vehicles/${props.vehicle.id}`, {
    preserveScroll: true,
    onSuccess: () => {
      router.visit(`/transport/vehicles/${props.vehicle.id}`)
    },
  })
}
</script>

<template>
  <Head title="تعديل السيارة" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle>تعديل السيارة</VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol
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
                  label="الأصل"
                  required
                  :error-messages="form.errors.asset_id"
                />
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
                    @click="router.visit(`/transport/vehicles/${props.vehicle.id}`)"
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
