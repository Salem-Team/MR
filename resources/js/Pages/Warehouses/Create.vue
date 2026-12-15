<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'

const props = defineProps<{ types: Record<string, string>; clients: Array<{ id: number; name: string }> }>()

const form = useForm({
  name: '',
  code: '',
  type: 'main',
  client_id: null as number | null,
  capacity: null as number | null,
  location: '',
  description: '',
  is_active: true,
})

const typeOptions = Object.entries(props.types || {}).map(([value, title]) => ({ title, value }))
const clientOptions = (props.clients || []).map(c => ({ title: c.name, value: c.id }))
</script>

<template>
  <Head title="إضافة مخزن" />
  <FormDialogShell title="إضافة مخزن جديد" submit-label="حفظ" :loading="form.processing" @close="router.visit('/inventory/warehouses')" @submit="form.post('/inventory/warehouses')">
    <div class="d-flex flex-column gap-4">
      <AppTextField v-model="form.name" label="اسم المخزن" required :error-messages="form.errors.name" />
      <AppTextField v-model="form.code" label="الكود (اختياري)" :error-messages="form.errors.code" />
      <AppSelect v-model="form.type" :items="typeOptions" label="نوع المخزن" :error-messages="form.errors.type" />
      <AppSelect v-model="form.client_id" :items="clientOptions" label="العميل / المشروع المرتبط (اختياري)" clearable :error-messages="form.errors.client_id" />
      <AppTextField v-model.number="form.capacity" label="السعة (اختياري)" type="number" min="0" :error-messages="form.errors.capacity" />
      <AppTextField v-model="form.location" label="الموقع" :error-messages="form.errors.location" />
      <AppTextField v-model="form.description" label="الوصف" type="textarea" :error-messages="form.errors.description" />
      <VSwitch v-model="form.is_active" label="نشط" color="primary" />
    </div>
  </FormDialogShell>
</template>
