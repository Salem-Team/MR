<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  categories: string[]
  canSeePrice?: boolean
}>()

const form = useForm({
  name: '',
  category: '',
  quantity: 0,
  description: '',
  brand: '',
  model: '',
  purchase_price: null as number | null,
  depreciation_rate: null as number | null,
  image: null as File | null,
})

const categoryOptions = [
  { title: 'اختر الفئة', value: '' },
  ...props.categories.map(cat => ({ title: cat, value: cat })),
]

function handleImageUpload(event: Event) {
  const target = event.target as HTMLInputElement
  if (target.files && target.files[0])
    form.image = target.files[0]
}

function submit() {
  form.post('/inventory/items', {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => {
      form.reset()
    },
  })
}
</script>

<template>
  <Head title="إضافة عنصر مخزون" />

  <div dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardItem>
            <VCardTitle class="d-flex align-center gap-2">
              <VIcon
                icon="tabler-package"
                size="24"
              />
              إضافة عنصر مخزون جديد
            </VCardTitle>
            <VCardSubtitle>
              أدخل معلومات العنصر لإضافته إلى المخزون
            </VCardSubtitle>
          </VCardItem>

          <VDivider />

          <VCardText>
            <VForm @submit.prevent="submit">
              <FormFeedbackSummary :inertia-form="form" />

              <VRow>
                <!-- 👉 الاسم -->
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.name"
                    label="اسم العنصر"
                    placeholder="أدخل اسم العنصر"
                    prepend-inner-icon="tabler-tag"
                    required
                    :error-messages="form.errors.name"
                  />
                </VCol>

                <!-- 👉 الفئة -->
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppSelect
                    v-model="form.category"
                    :items="categoryOptions"
                    label="الفئة"
                    placeholder="اختر فئة العنصر"
                    prepend-inner-icon="tabler-category"
                    required
                    :error-messages="form.errors.category"
                  />
                </VCol>

                <!-- 👉 الكمية -->
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model.number="form.quantity"
                    label="الكمية"
                    type="number"
                    placeholder="0"
                    prepend-inner-icon="tabler-hash"
                    required
                    min="0"
                    :error-messages="form.errors.quantity"
                  />
                </VCol>

                <!-- 👉 العلامة التجارية -->
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.brand"
                    label="العلامة التجارية"
                    placeholder="أدخل العلامة التجارية"
                    prepend-inner-icon="tabler-brand-apple"
                    :error-messages="form.errors.brand"
                  />
                </VCol>

                <!-- 👉 الموديل -->
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.model"
                    label="الموديل"
                    placeholder="أدخل الموديل"
                    prepend-inner-icon="tabler-device-desktop"
                    :error-messages="form.errors.model"
                  />
                </VCol>

                <!-- 👉 سعر الشراء -->
                <VCol
                  v-if="canSeePrice !== false"
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model.number="form.purchase_price"
                    label="سعر الشراء"
                    type="number"
                    placeholder="0.00"
                    prepend-inner-icon="tabler-currency-dollar"
                    suffix="ج.م"
                    min="0"
                    step="0.01"
                    :error-messages="form.errors.purchase_price"
                  />
                </VCol>

                <!-- 👉 نسبة الإهلاك -->
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model.number="form.depreciation_rate"
                    label="نسبة الإهلاك"
                    type="number"
                    placeholder="0.00"
                    prepend-inner-icon="tabler-percentage"
                    suffix="%"
                    min="0"
                    max="100"
                    step="0.01"
                    hint="النسبة المئوية السنوية للإهلاك"
                    persistent-hint
                    :error-messages="form.errors.depreciation_rate"
                  />
                </VCol>

                <!-- 👉 الوصف -->
                <VCol cols="12">
                  <AppTextarea
                    v-model="form.description"
                    label="الوصف"
                    placeholder="أدخل وصفاً مفصلاً للعنصر..."
                    rows="4"
                    prepend-inner-icon="tabler-file-text"
                    :error-messages="form.errors.description"
                  />
                </VCol>

                <!-- 👉 الصورة -->
                <VCol cols="12">
                  <VFileInput
                    v-model="form.image"
                    label="صورة العنصر"
                    accept="image/*"
                    prepend-icon="tabler-photo"
                    prepend-inner-icon="tabler-upload"
                    placeholder="اختر صورة للعنصر"
                    :error-messages="form.errors.image"
                  >
                    <template #append>
                      <VBtn
                        icon="tabler-x"
                        size="small"
                        variant="text"
                        @click="form.image = null"
                      />
                    </template>
                  </VFileInput>
                  <p
                    v-if="form.errors.image"
                    class="text-error text-caption mt-1"
                  >
                    {{ form.errors.image }}
                  </p>
                </VCol>

                <!-- 👉 الأزرار -->
                <VCol cols="12">
                  <div class="d-flex gap-4 flex-wrap">
                    <VBtn
                      type="submit"
                      :loading="form.processing"
                      prepend-icon="tabler-check"
                    >
                      حفظ العنصر
                    </VBtn>
                    <VBtn
                      variant="tonal"
                      color="secondary"
                      prepend-icon="tabler-x"
                      @click="$inertia.visit('/inventory?tab=inventory')"
                    >
                      إلغاء
                    </VBtn>
                    <VBtn
                      variant="outlined"
                      color="primary"
                      prepend-icon="tabler-refresh"
                      @click="form.reset()"
                    >
                      إعادة تعيين
                    </VBtn>
                  </div>
                </VCol>
              </VRow>
            </VForm>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
