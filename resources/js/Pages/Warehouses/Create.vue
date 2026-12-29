<script setup lang="ts">
import { computed, watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormSection from '@/components/FormSection.vue'

const props = defineProps<{ types: Record<string, string>; clients: Array<{ id: number; name: string }>; projects: Array<{ id: number; name: string; client_id: number | null }> }>()

const form = useForm({
  name: '',
  code: '',
  type: 'main',
  client_id: null as number | null,
  project_id: null as number | null,
  capacity: null as number | null,
  location: '',
  description: '',
  is_active: true,
})

const typeOptions = Object.entries(props.types || {}).map(([value, title]) => ({ title, value }))
const clientOptions = (props.clients || []).map(c => ({ title: c.name, value: c.id }))
const projectOptions = computed(() => (props.projects || [])
  .filter(p => !form.client_id || p.client_id === form.client_id)
  .map(p => ({ title: p.name, value: p.id })))

watch(() => form.project_id, id => {
  if (id)
    form.client_id = props.projects.find(p => p.id === id)?.client_id ?? form.client_id
})

watch(() => form.client_id, () => {
  if (!projectOptions.value.some(p => p.value === form.project_id))
    form.project_id = null
})
</script>

<template>
  <Head title="إضافة مخزن" />
  <FormDialogShell title="إضافة مخزن جديد" submit-label="حفظ" :loading="form.processing" @close="router.visit('/inventory/warehouses')" @submit="form.post('/inventory/warehouses')">
    <FormSection title="بيانات المخزن">
      <VCol cols="12" md="6">
        <AppTextField v-model="form.name" label="اسم المخزن *" required :error-messages="form.errors.name" />
      </VCol>

      <VCol cols="12" md="6">
        <AppTextField v-model="form.code" label="الكود (اختياري)" :error-messages="form.errors.code" />
      </VCol>

      <VCol cols="12" md="6">
        <AppSelect v-model="form.type" :items="typeOptions" label="نوع المخزن" :error-messages="form.errors.type" />
      </VCol>

      <VCol cols="12" md="6">
        <AppSelect v-model="form.client_id" :items="clientOptions" label="العميل المرتبط (اختياري)" clearable :error-messages="form.errors.client_id" />
      </VCol>

      <VCol cols="12" md="6">
        <AppSelect v-model="form.project_id" :items="projectOptions" label="المشروع (اختياري)" hint="اختيار المشروع يحدد العميل" persistent-hint clearable :error-messages="form.errors.project_id" />
      </VCol>
    </FormSection>

    <FormSection title="الموقع والسعة">
      <VCol cols="12" md="6">
        <AppTextField v-model="form.location" label="الموقع (اختياري)" :error-messages="form.errors.location" />
      </VCol>

      <VCol cols="12" md="6">
        <AppTextField v-model.number="form.capacity" label="السعة (اختياري)" type="number" inputmode="numeric" min="0" :error-messages="form.errors.capacity" />
      </VCol>

      <VCol cols="12">
        <AppTextarea v-model="form.description" label="الوصف (اختياري)" rows="3" :error-messages="form.errors.description" />
      </VCol>

      <VCol cols="12">
        <VSwitch v-model="form.is_active" label="نشط" color="primary" />
      </VCol>
    </FormSection>
  </FormDialogShell>
</template>
