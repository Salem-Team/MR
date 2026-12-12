<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { ref, watch } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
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
      router.visit('/inventory/assets/create', {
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
  router.post('/inventory/assets/generate-tag', {}, {
    preserveScroll: true,
    onSuccess: (page: any) => {
      const generatedTag = page.props?.generatedTag
      form.asset_tag = (typeof generatedTag === 'string' ? generatedTag : '') || props.generatedAssetTag
    },
  })
}

function generateSerial() {
  router.post('/inventory/assets/generate-serial', {}, {
    preserveScroll: true,
    onSuccess: (page: any) => {
      const generatedSerial = page.props?.generatedSerial
      form.serial_number = (typeof generatedSerial === 'string' ? generatedSerial : '') || props.generatedSerialNumber
    },
  })
}

function submit() {
  form.post('/inventory/assets', {
    preserveScroll: true,
    onSuccess: () => {
      form.reset()
      router.visit('/inventory?tab=assets')
    },
  })
}
</script>

<template>
  <Head title="إضافة أصل" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle>إضافة أصل</VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="submit">
            <VRow>
              <VCol
                cols="12"
                md="6"
              >
                <div class="d-flex gap-2 align-end">
                  <AppSelect
                    v-model="form.inventory_item_id"
                    :items="inventoryItemOptions"
                    label="عنصر المخزون"
                    required
                    :error-messages="form.errors.inventory_item_id"
                    class="flex-grow-1"
                  />
                  <VBtn
                    variant="tonal"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="showAddInventoryItemDialog = true"
                  >
                    إضافة سيارة
                  </VBtn>
                </div>
                <p class="text-caption text-medium-emphasis mt-1">
                  إذا لم تجد عنصر مخزني من نوع "سيارة"، اضغط "إضافة سيارة" لإنشاء واحد جديد
                </p>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.condition"
                  :items="conditionOptions"
                  label="الحالة"
                  required
                  :error-messages="form.errors.condition"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <div class="d-flex gap-2">
                  <AppTextField
                    v-model="form.asset_tag"
                    label="رقم الأصل"
                    :error-messages="form.errors.asset_tag"
                  />
                  <VBtn
                    variant="tonal"
                    @click="generateTag"
                  >
                    توليد
                  </VBtn>
                </div>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <div class="d-flex gap-2">
                  <AppTextField
                    v-model="form.serial_number"
                    label="الرقم التسلسلي"
                    :error-messages="form.errors.serial_number"
                  />
                  <VBtn
                    variant="tonal"
                    @click="generateSerial"
                  >
                    توليد
                  </VBtn>
                </div>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.assigned_to"
                  :items="userOptions"
                  label="المعين إلى (اختياري)"
                  :error-messages="form.errors.assigned_to"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.location"
                  label="الموقع/العنوان"
                  rows="2"
                  placeholder="مثال: شقة 5، الدور الثالث، شارع النصر، القاهرة"
                  :error-messages="form.errors.location"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.notes"
                  label="ملاحظات"
                  rows="4"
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
                    @click="router.visit('/inventory?tab=assets')"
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

  <!-- Dialog لإضافة عنصر مخزني جديد من نوع سيارة -->
  <VDialog
    v-model="showAddInventoryItemDialog"
    max-width="600"
  >
    <VCard>
      <VCardTitle class="d-flex align-center justify-space-between">
        <span>إضافة عنصر مخزني جديد (سيارة)</span>
        <VBtn
          icon
          variant="text"
          size="small"
          @click="showAddInventoryItemDialog = false"
        >
          <VIcon icon="tabler-x" />
        </VBtn>
      </VCardTitle>
      <VDivider />
      <VCardText>
        <VForm @submit.prevent="createInventoryItem">
          <FormFeedbackSummary :inertia-form="newInventoryItemForm" />
          <VRow>
            <VCol cols="12">
              <AppTextField
                v-model="newInventoryItemForm.name"
                label="اسم العنصر"
                placeholder="مثال: سيارة تويوتا"
                required
                :error-messages="newInventoryItemForm.errors.name"
              />
            </VCol>
            <VCol cols="12">
              <AppTextField
                v-model="newInventoryItemForm.category"
                label="الفئة"
                required
                readonly
                hint="سيتم تعيين الفئة كـ 'سيارة' تلقائياً"
                :error-messages="newInventoryItemForm.errors.category"
              />
            </VCol>
            <VCol
              cols="12"
              md="6"
            >
              <AppTextField
                v-model.number="newInventoryItemForm.quantity"
                label="الكمية"
                type="number"
                min="1"
                required
                :error-messages="newInventoryItemForm.errors.quantity"
              />
            </VCol>
            <VCol
              cols="12"
              md="6"
            >
              <AppTextField
                v-model="newInventoryItemForm.brand"
                label="الماركة"
                placeholder="مثال: تويوتا"
                :error-messages="newInventoryItemForm.errors.brand"
              />
            </VCol>
            <VCol
              cols="12"
              md="6"
            >
              <AppTextField
                v-model="newInventoryItemForm.model"
                label="الموديل"
                placeholder="مثال: كامري"
                :error-messages="newInventoryItemForm.errors.model"
              />
            </VCol>
            <VCol
              v-if="canSeePrice !== false"
              cols="12"
              md="6"
            >
              <AppTextField
                v-model.number="newInventoryItemForm.purchase_price"
                label="سعر الشراء"
                type="number"
                min="0"
                :error-messages="newInventoryItemForm.errors.purchase_price"
              />
            </VCol>
            <VCol cols="12">
              <AppTextarea
                v-model="newInventoryItemForm.description"
                label="الوصف"
                rows="3"
                :error-messages="newInventoryItemForm.errors.description"
              />
            </VCol>
            <VCol cols="12">
              <div class="d-flex gap-4">
                <VBtn
                  type="submit"
                  :loading="newInventoryItemForm.processing"
                >
                  حفظ
                </VBtn>
                <VBtn
                  variant="tonal"
                  color="secondary"
                  @click="showAddInventoryItemDialog = false"
                >
                  إلغاء
                </VBtn>
              </div>
            </VCol>
          </VRow>
        </VForm>
      </VCardText>
    </VCard>
  </VDialog>
</template>
