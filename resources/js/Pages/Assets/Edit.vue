<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormSection from '@/components/FormSection.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  places: Record<string, string>
  asset: {
    id: number
    inventory_item_id: number
    asset_tag: string
    serial_number: string
    condition: string
    status: string
    assigned_to: number | null
    location: string | null
    place: string | null
    notes: string | null
    inventory_item: {
      id: number
      name: string
      category: string
    }
  }
  users: Array<{ id: number; name: string; email: string }>
}>()

const form = useForm({
  condition: props.asset.condition,
  status: props.asset.status,
  assigned_to: props.asset.assigned_to,
  location: props.asset.location || '',
  place: props.asset.place ?? null,
  notes: props.asset.notes || '',
})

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

const userOptions = [
  { title: 'غير معين', value: null },
  ...props.users.map(user => ({ title: `${user.name} (${user.email})`, value: user.id })),
]

function submit() {
  form.put(`/assets/${props.asset.id}`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head title="تعديل أصل" />

  <FormDialogShell title="تعديل أصل" submit-label="حفظ" :loading="form.processing" @close="router.visit(`/assets/${asset.id}`)" @submit="submit">
    <FormFeedbackSummary :inertia-form="form" />

    <FormSection title="بيانات الأصل">
      <VCol cols="12" md="4">
        <p class="text-body-2 text-medium-emphasis mb-1">
          عنصر المخزون
        </p>
        <p class="text-body-1 font-weight-medium mb-0">
          {{ asset.inventory_item.name }} ({{ asset.inventory_item.category }})
        </p>
      </VCol>

      <VCol cols="12" md="4">
        <p class="text-body-2 text-medium-emphasis mb-1">
          رقم الأصل
        </p>
        <p class="text-body-1 font-weight-medium mb-0">
          {{ asset.asset_tag }}
        </p>
      </VCol>

      <VCol cols="12" md="4">
        <p class="text-body-2 text-medium-emphasis mb-1">
          الرقم التسلسلي
        </p>
        <p class="text-body-1 font-weight-medium mb-0">
          {{ asset.serial_number }}
        </p>
      </VCol>
    </FormSection>

    <FormSection title="الحالة">
      <VCol cols="12" md="6">
        <AppSelect
          v-model="form.condition"
          :items="conditionOptions"
          label="الحالة الفنية *"
          required
          :error-messages="form.errors.condition"
        />
      </VCol>

      <VCol cols="12" md="6">
        <AppSelect
          v-model="form.status"
          :items="statusOptions"
          label="حالة الأصل *"
          required
          :error-messages="form.errors.status"
        />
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
</template>
