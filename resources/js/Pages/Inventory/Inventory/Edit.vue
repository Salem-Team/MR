<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import { usePermission } from '@/composables/usePermission'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormSection from '@/components/FormSection.vue'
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
    asset_group: string | null
    warehouse_id: number | null
  }
  categories: string[]
  warehouses: Array<{ id: number; name: string }>
  units: string[]
  assetGroups: Record<string, { label: string; subtypes: string[] }>
  defaultCategories: string[]
  groupCategories: Record<string, string[]>
}>()

const form = useForm({
  name: props.item.name,
  category: props.item.category,
  quantity: props.item.quantity,
  unit: props.item.unit,
  is_asset: !!props.item.is_asset,
  asset_group: props.item.asset_group,
  warehouse_id: props.item.warehouse_id,
  description: props.item.description || '',
  brand: props.item.brand || '',
  model: props.item.model || '',
  purchase_price: props.item.purchase_price ?? null,
  depreciation_rate: props.item.depreciation_rate,
  image: null as File | null,
})

const { hasPermission } = usePermission()
const canMoveStock = hasPermission('warehouses.movements.create')

const categoryItems = computed(() => {
  const group = form.asset_group || ''
  const items = !form.is_asset
    ? [...props.defaultCategories, ...props.categories]
    : group ? [...props.assetGroups[group].subtypes, ...(props.groupCategories[group] ?? [])] : props.categories

  return [...new Set(items)]
})

function handleImageUpload(event: Event) {
  const target = event.target as HTMLInputElement
  if (target.files && target.files[0])
    form.image = target.files[0]
}

function submit() {
  form.transform(({ quantity, ...data }) => ({ ...data, ...(canMoveStock ? { quantity } : {}), _method: 'put' })).post(`/inventory/items/${props.item.id}`, {
    preserveScroll: true,
    forceFormData: true,
  })
}
</script>

<template>
  <Head title="تعديل عنصر مخزون" />

  <FormDialogShell title="تعديل عنصر المخزون" submit-label="حفظ التغييرات" :loading="form.processing" @close="$inertia.visit(`/inventory/items/${item.id}`)" @submit="submit">
    <FormFeedbackSummary :inertia-form="form" />

    <FormSection title="بيانات العنصر">
      <VCol cols="12" md="6">
        <AppTextField
          v-model="form.name"
          label="اسم العنصر *"
          placeholder="أدخل اسم العنصر"
          prepend-inner-icon="tabler-tag"
          required
          :error-messages="form.errors.name"
        />
      </VCol>

      <VCol cols="12" md="6">
        <AppCombobox
          v-model="form.category"
          :items="categoryItems"
          label="الفئة *"
          placeholder="اختر من القائمة أو اكتب فئة جديدة"
          prepend-inner-icon="tabler-category"
          required
          :error-messages="form.errors.category"
        />
      </VCol>

      <VCol cols="12" md="6">
        <AppTextField
          v-model="form.brand"
          label="العلامة التجارية (اختياري)"
          placeholder="أدخل العلامة التجارية"
          prepend-inner-icon="tabler-brand-apple"
          :error-messages="form.errors.brand"
        />
      </VCol>

      <VCol cols="12" md="6">
        <AppTextField
          v-model="form.model"
          label="الموديل (اختياري)"
          placeholder="أدخل الموديل"
          prepend-inner-icon="tabler-device-desktop"
          :error-messages="form.errors.model"
        />
      </VCol>

      <VCol cols="12" md="6">
        <AppCombobox
          v-model="form.unit"
          :items="units"
          label="الوحدة (اختياري)"
          placeholder="اختر أو اكتب وحدة جديدة"
          :error-messages="form.errors.unit"
        />
      </VCol>

      <VCol cols="12" md="6">
        <VSwitch
          v-model="form.is_asset"
          label="هذا الصنف أصل (جهاز أو معدة تُسلَّم لموظف)"
          hint="فعّله للأجهزة والمعدات اللي تتسلّم لموظف وتتسجل عليه كعهدة. اتركه مغلقاً للخامات والمستهلكات."
          persistent-hint
          color="primary"
          :error-messages="form.errors.is_asset"
        />
      </VCol>

      <VCol v-if="form.is_asset" cols="12" md="6">
        <AppSelect
          v-model="form.asset_group"
          :items="Object.entries(assetGroups).map(([value, g]) => ({ value, title: g.label }))"
          label="نوع الأصل *"
          placeholder="اختر نوع الأصل"
          required
          :error-messages="form.errors.asset_group"
        />
      </VCol>
    </FormSection>

    <FormSection title="الكمية والمخزن">
      <!-- 👉 المخزن: لصنف بلا مخزن فقط -->
      <VCol v-if="item.warehouse_id === null" cols="12" md="6">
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

      <VCol cols="12" :md="item.warehouse_id === null ? 6 : 12">
        <AppTextField
          v-model.number="form.quantity"
          label="الكمية *"
          type="number"
          placeholder="0"
          prepend-inner-icon="tabler-hash"
          required
          min="0"
          inputmode="numeric"
          :readonly="!canMoveStock"
          :hint="canMoveStock ? undefined : 'تغيير الكمية يتطلب صلاحية تسجيل حركات المخزون'"
          :persistent-hint="!canMoveStock"
          :error-messages="form.errors.quantity"
        />
      </VCol>
    </FormSection>

    <FormSection title="السعر والإهلاك">
      <VCol v-if="'purchase_price' in item" cols="12" md="6">
        <AppTextField
          v-model.number="form.purchase_price"
          label="سعر الشراء (اختياري)"
          type="number"
          placeholder="0.00"
          prepend-inner-icon="tabler-currency-dollar"
          suffix="ج.م"
          min="0"
          step="0.01"
          inputmode="decimal"
          :error-messages="form.errors.purchase_price"
        />
      </VCol>

      <VCol cols="12" :md="'purchase_price' in item ? 6 : 12">
        <AppTextField
          v-model.number="form.depreciation_rate"
          label="نسبة الإهلاك (اختياري)"
          type="number"
          placeholder="0.00"
          prepend-inner-icon="tabler-percentage"
          suffix="%"
          min="0"
          max="100"
          step="0.01"
          hint="النسبة المئوية السنوية للإهلاك"
          persistent-hint
          inputmode="decimal"
          :error-messages="form.errors.depreciation_rate"
        />
      </VCol>
    </FormSection>

    <FormSection title="الوصف والصورة">
      <VCol cols="12">
        <AppTextarea
          v-model="form.description"
          label="الوصف (اختياري)"
          placeholder="أدخل وصفاً مفصلاً للعنصر..."
          rows="4"
          prepend-inner-icon="tabler-file-text"
          :error-messages="form.errors.description"
        />
      </VCol>

      <VCol v-if="item.image" cols="12">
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

      <VCol cols="12">
        <AppFileInput
          v-model="form.image"
          label="صورة العنصر (اختياري)"
          accept="image/*"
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
        </AppFileInput>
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
    </FormSection>

    <template #footer-extra>
      <VBtn variant="outlined" color="primary" prepend-icon="tabler-refresh" @click="form.reset()">
        إعادة تعيين
      </VBtn>
    </template>
  </FormDialogShell>
</template>
