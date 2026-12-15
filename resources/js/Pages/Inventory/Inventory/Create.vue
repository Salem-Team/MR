<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  categories: string[]
  canSeePrice?: boolean
  warehouses: Array<{ id: number; name: string }>
  units: string[]
}>()

const hasWarehouses = props.warehouses.length > 0
const newRow = (warehouse_id: number | null = null) => ({ warehouse_id, quantity: 0 })

const form = useForm({
  name: '',
  category: '',
  quantity: 0,
  unit: null as string | null,
  is_asset: false,
  // الصف الأول ضمن القيم الافتراضية كي تُبقيه «إعادة تعيين»
  stock: (hasWarehouses ? [newRow(props.warehouses.length === 1 ? props.warehouses[0].id : null)] : []) as Array<{ warehouse_id: number | null; quantity: number }>,
  description: '',
  brand: '',
  model: '',
  purchase_price: null as number | null,
  depreciation_rate: null as number | null,
  image: null as File | null,
})

const total = computed(() => form.stock.reduce((sum, row) => sum + (Number(row.quantity) || 0), 0))
const missingWarehouse = computed(() => form.stock.some(row => !row.warehouse_id))

function optionsFor(current: number | null) {
  const taken = new Set(form.stock.map(row => row.warehouse_id))

  return props.warehouses.filter(w => w.id === current || !taken.has(w.id))
}

function addAllWarehouses() {
  const rows = form.stock.filter(row => row.warehouse_id)
  const taken = new Set(rows.map(row => row.warehouse_id))

  form.stock = [...rows, ...props.warehouses.filter(w => !taken.has(w.id)).map(w => newRow(w.id))]
}

const stockError = (i: number, field: string) => (form.errors as Record<string, string>)[`stock.${i}.${field}`]

function handleImageUpload(event: Event) {
  const target = event.target as HTMLInputElement
  if (target.files && target.files[0])
    form.image = target.files[0]
}

function submit() {
  if (missingWarehouse.value)
    return

  form.transform(data => ({ ...data, quantity: hasWarehouses ? total.value : data.quantity })).post('/inventory/items', {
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

                <!-- 👉 الكمية لكل مخزن -->
                <VCol
                  v-if="hasWarehouses"
                  cols="12"
                >
                  <p class="text-subtitle-1 font-weight-medium mb-2">
                    الكمية في كل مخزن — الإجمالي: <bdi>{{ total }}</bdi>
                  </p>
                  <VRow
                    v-for="(row, i) in form.stock"
                    :key="i"
                    dense
                  >
                    <VCol cols="12" sm="7">
                      <AppSelect
                        v-model="row.warehouse_id"
                        :items="optionsFor(row.warehouse_id)"
                        item-title="name"
                        item-value="id"
                        label="المخزن"
                        placeholder="اختر المخزن"
                        :error-messages="stockError(i, 'warehouse_id')"
                      />
                    </VCol>
                    <VCol cols="10" sm="4">
                      <AppTextField
                        v-model.number="row.quantity"
                        label="الكمية"
                        type="number"
                        min="0"
                        :error-messages="stockError(i, 'quantity')"
                      />
                    </VCol>
                    <VCol cols="2" sm="1" class="d-flex align-end">
                      <VBtn
                        icon="tabler-trash"
                        variant="text"
                        color="error"
                        aria-label="حذف المخزن"
                        :disabled="form.stock.length === 1"
                        @click="form.stock.splice(i, 1)"
                      />
                    </VCol>
                  </VRow>
                  <div class="d-flex gap-2 flex-wrap mt-2">
                    <VBtn
                      variant="tonal"
                      prepend-icon="tabler-plus"
                      :disabled="form.stock.length >= warehouses.length"
                      @click="form.stock.push(newRow())"
                    >
                      إضافة مخزن
                    </VBtn>
                    <VBtn
                      variant="text"
                      :disabled="form.stock.length >= warehouses.length"
                      @click="addAllWarehouses"
                    >
                      كل المخازن
                    </VBtn>
                  </div>
                </VCol>

                <VCol
                  v-else
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model.number="form.quantity"
                    label="الكمية"
                    type="number"
                    placeholder="0"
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
                      :disabled="missingWarehouse"
                      prepend-icon="tabler-check"
                    >
                      حفظ العنصر
                    </VBtn>
                    <VBtn
                      variant="tonal"
                      color="secondary"
                      prepend-icon="tabler-x"
                      @click="$inertia.visit('/inventory/items')"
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
