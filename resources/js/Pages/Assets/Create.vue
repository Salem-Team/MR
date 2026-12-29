<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormSection from '@/components/FormSection.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  places: Record<string, string>
  inventoryItems: Array<{ id: number; name: string; category: string; quantity: number }>
  users: Array<{ id: number; name: string; email: string }>
  selectedInventoryItem?: number
  generatedAssetTag: string
  generatedSerialNumber: string
  canSeePrice?: boolean
}>()

const form = useForm({
  inventory_item_id: props.selectedInventoryItem || null as number | null,
  asset_tag: props.generatedAssetTag,
  serial_number: props.generatedSerialNumber,
  condition: 'new',
  status: 'available',
  assigned_to: null as number | null,
  location: '',
  place: null as string | null,
  notes: '',
})

const showAddInventoryItemDialog = ref(false)
const newInventoryItemForm = useForm({
  name: '',
  category: 'سيارة',
  quantity: 1,
  description: '',
  brand: '',
  model: '',
  purchase_price: null as number | null,
})

const inventoryItemOptions = props.inventoryItems.map(item => ({
  title: `${item.name} (${item.category}) - متاح: ${item.quantity - (item.reserved_quantity || 0)}${item.reserved_quantity ? ` (محجوز ${item.reserved_quantity})` : ''}`,
  value: item.id,
}))

function createInventoryItem() {
  const itemName = newInventoryItemForm.name
  newInventoryItemForm.post('/inventory/items', {
    preserveScroll: true,
    onSuccess: (page: any) => {
      // بعد إنشاء العنصر، نحدث الصفحة لجلب العناصر الجديدة
      // نستخدم visit بدلاً من reload لأن redirect يعيدنا للصفحة
      router.visit('/assets/create', {
        preserveState: false,
        preserveScroll: true,
        only: ['inventoryItems', 'selectedInventoryItem'],
        onSuccess: (newPage: any) => {
          // نبحث عن العنصر الجديد في القائمة المحدثة
          const inventoryItems = (newPage.props?.inventoryItems || []) as Array<{ id: number; name: string; category: string }>
          const newItem = inventoryItems.find(item =>
            item.name === itemName && item.category === 'سيارة',
          )
          if (newItem)
            form.inventory_item_id = newItem.id

          showAddInventoryItemDialog.value = false
          newInventoryItemForm.reset()
        },
      })
    },
  })
}

const userOptions = [
  { title: 'غير معين', value: null },
  ...props.users.map(user => ({ title: `${user.name} (${user.email})`, value: user.id })),
]

const conditionOptions = [
  { title: 'جديد', value: 'new' },
  { title: 'جيد', value: 'good' },
  { title: 'متوسط', value: 'fair' },
  { title: 'تالف', value: 'damaged' },
  { title: 'متقاعد', value: 'retired' },
]

const statusOptions = [
  { title: 'متاح', value: 'available' },
  { title: 'معين', value: 'assigned' },
  { title: 'في الصيانة', value: 'maintenance' },
  { title: 'متعطل', value: 'out_of_order' },
  { title: 'تالف', value: 'broken' },
  { title: 'متقاعد', value: 'retired' },
]

function generateTag() {
  window.axios.post('/assets/generate-tag').then(({ data }) => {
    form.asset_tag = data?.generatedTag || props.generatedAssetTag
  })
}

function generateSerial() {
  window.axios.post('/assets/generate-serial').then(({ data }) => {
    form.serial_number = data?.generatedSerial || props.generatedSerialNumber
  })
}

function submit() {
  form.post('/assets', {
    preserveScroll: true,
    onSuccess: () => {
      form.reset()
      router.visit('/assets')
    },
  })
}
</script>

<template>
  <Head title="إضافة أصل" />

  <FormDialogShell title="إضافة أصل" submit-label="حفظ" :loading="form.processing" @close="router.visit('/assets')" @submit="submit">
    <FormFeedbackSummary :inertia-form="form" />
    <FormSection title="بيانات الأصل">
      <VCol cols="12" md="6">
        <AppSelect
          v-model="form.inventory_item_id"
          :items="inventoryItemOptions"
          label="عنصر المخزون *"
          required
          :error-messages="form.errors.inventory_item_id"
        />
        <div class="d-flex align-center flex-wrap gap-1 mt-1">
          <span class="text-caption text-medium-emphasis">لم تجد السيارة؟</span>
          <VBtn
            variant="text"
            size="small"
            prepend-icon="tabler-plus"
            @click="showAddInventoryItemDialog = true"
          >
            إضافة سيارة
          </VBtn>
        </div>
      </VCol>

      <VCol cols="12" md="6">
        <AppSelect
          v-model="form.condition"
          :items="conditionOptions"
          label="الحالة *"
          required
          :error-messages="form.errors.condition"
        />
      </VCol>
    </FormSection>

    <FormSection title="الترقيم">
      <VCol cols="12" md="6">
        <AppTextField
          v-model="form.asset_tag"
          label="رقم الأصل (اختياري)"
          :error-messages="form.errors.asset_tag"
        >
          <template #append-inner>
            <VBtn
              icon="tabler-refresh"
              variant="text"
              size="small"
              density="comfortable"
              aria-label="توليد"
              title="توليد"
              @click.stop="generateTag"
            />
          </template>
        </AppTextField>
      </VCol>

      <VCol cols="12" md="6">
        <AppTextField
          v-model="form.serial_number"
          label="الرقم التسلسلي (اختياري)"
          :error-messages="form.errors.serial_number"
        >
          <template #append-inner>
            <VBtn
              icon="tabler-refresh"
              variant="text"
              size="small"
              density="comfortable"
              aria-label="توليد"
              title="توليد"
              @click.stop="generateSerial"
            />
          </template>
        </AppTextField>
      </VCol>
    </FormSection>

    <FormSection title="التعيين والموقع">
      <VCol cols="12">
        <AppSelect
          v-model="form.assigned_to"
          :items="userOptions"
          label="المعين إلى (اختياري)"
          :error-messages="form.errors.assigned_to"
        />
      </VCol>

      <VCol cols="12">
        <AppSelect
          v-model="form.place"
          :items="Object.entries(places).map(([value, title]) => ({ title, value }))"
          label="مكان الأصل"
          clearable
          :error-messages="form.errors.place"
        />
      </VCol>

      <VCol cols="12">
        <AppTextarea
          v-model="form.location"
          label="الموقع/العنوان (اختياري)"
          rows="2"
          placeholder="مثال: شقة 5، الدور الثالث، شارع النصر، القاهرة"
          :error-messages="form.errors.location"
        />
      </VCol>

      <VCol cols="12">
        <AppTextarea
          v-model="form.notes"
          label="ملاحظات (اختياري)"
          rows="4"
          :error-messages="form.errors.notes"
        />
      </VCol>
    </FormSection>
  </FormDialogShell>

  <!-- Dialog لإضافة عنصر مخزني جديد من نوع سيارة -->
  <FormDialogShell
    v-if="showAddInventoryItemDialog"
    title="إضافة عنصر مخزني جديد (سيارة)"
    :loading="newInventoryItemForm.processing"
    max-width="600"
    @close="showAddInventoryItemDialog = false"
    @submit="createInventoryItem"
  >
    <FormFeedbackSummary :inertia-form="newInventoryItemForm" />
    <FormSection title="بيانات السيارة">
      <VCol cols="12" md="6">
        <AppTextField
          v-model="newInventoryItemForm.name"
          label="اسم العنصر *"
          placeholder="مثال: سيارة تويوتا"
          required
          :error-messages="newInventoryItemForm.errors.name"
        />
      </VCol>

      <VCol cols="12" md="6">
        <AppTextField
          v-model="newInventoryItemForm.category"
          label="الفئة *"
          required
          readonly
          hint="سيتم تعيين الفئة كـ 'سيارة' تلقائياً"
          :error-messages="newInventoryItemForm.errors.category"
        />
      </VCol>

      <VCol cols="12" md="6">
        <AppTextField
          v-model="newInventoryItemForm.brand"
          label="الماركة (اختياري)"
          placeholder="مثال: تويوتا"
          :error-messages="newInventoryItemForm.errors.brand"
        />
      </VCol>

      <VCol cols="12" md="6">
        <AppTextField
          v-model="newInventoryItemForm.model"
          label="الموديل (اختياري)"
          placeholder="مثال: كامري"
          :error-messages="newInventoryItemForm.errors.model"
        />
      </VCol>
    </FormSection>

    <FormSection title="الكمية والسعر">
      <VCol cols="12" :md="canSeePrice !== false ? 6 : 12">
        <AppTextField
          v-model.number="newInventoryItemForm.quantity"
          label="الكمية *"
          type="number"
          min="1"
          required
          inputmode="numeric"
          :error-messages="newInventoryItemForm.errors.quantity"
        />
      </VCol>

      <VCol v-if="canSeePrice !== false" cols="12" md="6">
        <AppTextField
          v-model.number="newInventoryItemForm.purchase_price"
          label="سعر الشراء (اختياري)"
          type="number"
          min="0"
          inputmode="decimal"
          :error-messages="newInventoryItemForm.errors.purchase_price"
        />
      </VCol>

      <VCol cols="12">
        <AppTextarea
          v-model="newInventoryItemForm.description"
          label="الوصف (اختياري)"
          rows="3"
          :error-messages="newInventoryItemForm.errors.description"
        />
      </VCol>
    </FormSection>
  </FormDialogShell>
</template>
