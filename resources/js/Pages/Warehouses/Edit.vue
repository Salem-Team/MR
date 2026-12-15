<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'

const props = defineProps<{
  warehouse: { id: number; name: string; code: string; type: string; client_id: number | null; capacity: number | null; location: string; description: string; is_active: boolean }
  types: Record<string, string>
  clients: Array<{ id: number; name: string }>
}>()

const form = useForm({
  name: props.warehouse?.name ?? '',
  code: props.warehouse?.code ?? '',
  type: props.warehouse?.type ?? 'main',
  client_id: props.warehouse?.client_id ?? null,
  capacity: props.warehouse?.capacity ?? null,
  location: props.warehouse?.location ?? '',
  description: props.warehouse?.description ?? '',
  is_active: props.warehouse?.is_active ?? true,
})

const typeOptions = Object.entries(props.types || {}).map(([value, title]) => ({ title, value }))
const clientOptions = (props.clients || []).map(c => ({ title: c.name, value: c.id }))
</script>

<template>
  <Head title="تعديل المخزن" />
  <FormDialogShell title="تعديل المخزن" submit-label="حفظ" :loading="form.processing" @close="router.visit(`/inventory/warehouses/${props.warehouse!.id}`)" @submit="form.put(`/inventory/warehouses/${props.warehouse!.id}`)">
    <div class="d-flex flex-column gap-4">
      <AppTextField v-model="form.name" label="اسم المخزن" required :error-messages="form.errors.name" />
      <AppTextField v-model="form.code" label="الكود" :error-messages="form.errors.code" />
      <AppSelect v-model="form.type" :items="typeOptions" label="نوع المخزن" :error-messages="form.errors.type" />
      <AppSelect v-model="form.client_id" :items="clientOptions" label="العميل / المشروع المرتبط (اختياري)" clearable :error-messages="form.errors.client_id" />
      <AppTextField v-model.number="form.capacity" label="السعة (اختياري)" type="number" min="0" :error-messages="form.errors.capacity" />
      <AppTextField v-model="form.location" label="الموقع" :error-messages="form.errors.location" />
      <AppTextField v-model="form.description" label="الوصف" type="textarea" :error-messages="form.errors.description" />
      <VSwitch v-model="form.is_active" label="نشط" color="primary" />
    </div>
  </FormDialogShell>
</template>
