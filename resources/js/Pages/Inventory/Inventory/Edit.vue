<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  item: {
    id: number
    name: string
    category: string
    quantity: number
    description: string | null
    brand: string | null
    model: string | null
    purchase_price?: number | null
    depreciation_rate: number | null
    image: string | null
    unit: string | null
    is_asset: boolean
    warehouse_id: number | null
  }
  categories: string[]
  warehouses: Array<{ id: number; name: string }>
  units: string[]
}>()

const form = useForm({
  name: props.item.name,
  category: props.item.category,
  quantity: props.item.quantity,
  unit: props.item.unit,
  is_asset: !!props.item.is_asset,
  warehouse_id: props.item.warehouse_id,
  description: props.item.description || '',
  brand: props.item.brand || '',
  model: props.item.model || '',
  purchase_price: props.item.purchase_price ?? null,
  depreciation_rate: props.item.depreciation_rate,
  image: null as File | null,
})

function handleImageUpload(event: Event) {
  const target = event.target as HTMLInputElement
  if (target.files && target.files[0])
    form.image = target.files[0]
}

function submit() {
  form.transform(data => ({ ...data, _method: 'put' })).post(`/inventory/items/${props.item.id}`, {
    preserveScroll: true,
    forceFormData: true,
  })
}
</script>

<template>
  <Head title="تعديل عنصر مخزون" />

  <div dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardItem>
            <VCardTitle class="d-flex align-center gap-2">
              <VIcon
                icon="tabler-edit"
                size="24"
              />
              تعديل عنصر المخزون
            </VCardTitle>
            <VCardSubtitle>
              قم بتحديث معلومات العنصر
            </VCardSubtitle>
          </VCardItem>

          <VDivider />

          <VCardText>
            <VForm @submit.prevent="submit">
              <FormFeedbackSummary :inertia-form="form" />

              <VRow>
                <!-- Current Image Preview -->
                <VCol
                  v-if="item.image"
                  cols="12"
                >
                  <div class="d-flex align-center gap-4 mb-4 pa-4 border rounded">
                    <VAvatar
                      size="100"
                      :image="item.image"
                      rounded
                    />
                    <div>
                      <p class="text-body-2 text-medium-emphasis mb-1">
                        الصورة الحالية
                      </p>
                      <p class="text-caption text-medium-emphasis">
                        سيتم استبدالها بالصورة الجديدة إذا قمت باختيار واحدة
                      </p>
                    </div>
                  </div>
                </VCol>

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
                  <AppCombobox
                    v-model="form.category"
                    :items="categories"
                    label="الفئة"
                    placeholder="اختر من القائمة أو اكتب فئة جديدة"
                    prepend-inner-icon="tabler-category"
                    required
                    :error-messages="form.errors.category"
                  />
                </VCol>

                <!-- 👉 الوحدة -->
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppCombobox
                    v-model="form.unit"
                    :items="units"
                    label="الوحدة"
                    placeholder="قطعة، متر، كيلو..."
                    :error-messages="form.errors.unit"
                  />
                </VCol>

                <!-- 👉 المخزن: لصنف بلا مخزن فقط -->
                <VCol
                  v-if="item.warehouse_id === null"
                  cols="12"
                  md="6"
                >
                  <AppSelect
                    v-model="form.warehouse_id"
                    :items="warehouses"
                    item-title="name"
                    item-value="id"
                    label="المخزن"
                    placeholder="الصنف غير محدد له مخزن"
                    :error-messages="form.errors.warehouse_id"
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

                <!-- 👉 هذا الصنف أصل -->
                <VCol cols="12">
                  <VSwitch
                    v-model="form.is_asset"
                    label="هذا الصنف أصل (جهاز أو معدة تُسلَّم لموظف)"
                    hint="فعّله للأجهزة والمعدات اللي تتسلّم لموظف وتتسجل عليه كعهدة. اتركه مغلقاً للخامات والمستهلكات."
                    persistent-hint
                    color="primary"
                    :error-messages="form.errors.is_asset"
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
                  v-if="'purchase_price' in item"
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
                    label="صورة العنصر (اختياري)"
                    accept="image/*"
                    prepend-icon="tabler-photo"
                    prepend-inner-icon="tabler-upload"
                    placeholder="اختر صورة جديدة للعنصر"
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
                  <p
                    v-if="item.image"
                    class="text-caption text-medium-emphasis mt-1"
                  >
                    الصورة الحالية موجودة أعلاه. سيتم استبدالها بالصورة الجديدة إذا قمت باختيار واحدة.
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
                      حفظ التغييرات
                    </VBtn>
                    <VBtn
                      variant="tonal"
                      color="secondary"
                      prepend-icon="tabler-x"
                      @click="$inertia.visit(`/inventory/items/${item.id}`)"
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
