<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormSection from '@/components/FormSection.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  categories: string[]
  canSeePrice?: boolean
  warehouses: Array<{ id: number; name: string }>
  units: string[]
  assetGroups: Record<string, { label: string; subtypes: string[] }>
  defaultCategories: string[]
  groupCategories: Record<string, string[]>
}>()

const hasWarehouses = props.warehouses.length > 0
const newRow = (warehouse_id: number | null = null) => ({ warehouse_id, quantity: 0 })

const form = useForm({
  name: '',
  category: '',
  quantity: 0,
  unit: null as string | null,
  is_asset: false,
  asset_group: null as string | null,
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

  <FormDialogShell title="إضافة عنصر مخزون جديد" submit-label="حفظ العنصر" :loading="form.processing" :disabled="missingWarehouse" @close="$inertia.visit('/inventory/items')" @submit="submit">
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

    <FormSection title="الكمية والمخازن">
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
          class="flex-nowrap align-start"
        >
          <VCol cols="6" sm="7">
            <AppSelect
              v-model="row.warehouse_id"
              :items="optionsFor(row.warehouse_id)"
              item-title="name"
              item-value="id"
              label="المخزن *"
              placeholder="اختر المخزن"
              :error-messages="stockError(i, 'warehouse_id')"
            />
          </VCol>
          <VCol cols="4" sm="4">
            <AppTextField
              v-model.number="row.quantity"
              label="الكمية *"
              type="number"
              inputmode="numeric"
              min="0"
              :error-messages="stockError(i, 'quantity')"
            />
          </VCol>
          <VCol cols="2" sm="1">
            <VBtn
              icon="tabler-trash"
              class="mt-5"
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
      >
        <VAlert
          type="warning"
          variant="tonal"
          class="mb-3"
        >
          لا يوجد مخزن نشط، لذلك سيُحفظ العنصر «غير محدد».
          <Link href="/inventory/warehouses/create">
            أضف مخزناً أولاً
          </Link>
        </VAlert>
        <AppTextField
          v-model.number="form.quantity"
          label="الكمية *"
          type="number"
          inputmode="numeric"
          placeholder="0"
          min="0"
          :error-messages="form.errors.quantity"
        />
      </VCol>
    </FormSection>

    <FormSection title="السعر والإهلاك">
      <VCol v-if="canSeePrice !== false" cols="12" md="6">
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

      <VCol cols="12" :md="canSeePrice !== false ? 6 : 12">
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

      <VCol cols="12">
        <AppFileInput
          v-model="form.image"
          label="صورة العنصر (اختياري)"
          accept="image/*"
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
        </AppFileInput>
        <p
          v-if="form.errors.image"
          class="text-error text-caption mt-1"
        >
          {{ form.errors.image }}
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
