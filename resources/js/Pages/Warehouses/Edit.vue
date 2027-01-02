<script setup lang="ts">
import { computed, watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormSection from '@/components/FormSection.vue'

const props = defineProps<{
  warehouse: { id: number; name: string; code: string; type: string; client_id: number | null; project_id: number | null; capacity: number | null; location: string; description: string; is_active: boolean }
  types: Record<string, string>
  clients: Array<{ id: number; name: string }>
  projects: Array<{ id: number; name: string; client_id: number | null }>
}>()

const form = useForm({
  name: props.warehouse?.name ?? '',
  code: props.warehouse?.code ?? '',
  type: props.warehouse?.type ?? 'main',
  client_id: props.warehouse?.client_id ?? null,
  project_id: props.warehouse?.project_id ?? null,
  capacity: props.warehouse?.capacity ?? null,
  location: props.warehouse?.location ?? '',
  description: props.warehouse?.description ?? '',
  is_active: props.warehouse?.is_active ?? true,
})

const typeOptions = Object.entries(props.types || {}).map(([value, title]) => ({ title, value }))
const clientOptions = (props.clients || []).map(c => ({ title: c.name, value: c.id }))
const projectOptions = computed(() => (props.projects || [])
  .filter(p => !form.client_id || p.client_id === form.client_id)
  .map(p => ({ title: p.name, value: p.id })))

// تغيير العميل يفك ربط المشروع: ننبه قبل الحفظ
const unlinkedProject = computed(() => {
  if (!props.warehouse.project_id || form.project_id || form.client_id === props.warehouse.client_id)
    return null

  return props.projects.find(p => p.id === props.warehouse.project_id)?.name ?? null
})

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
  <Head title="تعديل المخزن" />
  <FormDialogShell title="تعديل المخزن" submit-label="حفظ" :loading="form.processing" @close="router.visit(`/inventory/warehouses/${props.warehouse!.id}`)" @submit="form.put(`/inventory/warehouses/${props.warehouse!.id}`)">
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

      <VCol v-if="unlinkedProject" cols="12">
        <VAlert type="warning" variant="tonal" density="compact">
          تغيير العميل سيفك ربط المخزن بالمشروع «{{ unlinkedProject }}» عند الحفظ. أعد العميل السابق أو اختر مشروعاً للعميل الجديد.
        </VAlert>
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
