<script setup lang="ts">
import { watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormSection from '@/components/FormSection.vue'

const props = defineProps<{
  items: Array<{ id: number; name: string; category: string; quantity: number; warehouse_id: number | null; warehouse?: { name: string } | null }>
  projects: Array<{ id: number; name: string; client: string | null }>
  warehouses: Array<{ id: number; name: string; code: string; project_id: number | null }>
  reasonLabels: Record<string, string>
  selectedItemId?: number
}>()

const form = useForm({
  item_id: props.selectedItemId ?? (null as number | null),
  quantity: 1,
  reason: 'damage',
  notes: '',
  warehouse_id: null as number | null,
  requires_approval: false,
  responsible: 'store',
  project_id: null as number | null,
})

// مشروع المخزن يملأ مشروع العميل ما لم يختر المستخدم غيره
let filled: number | null = null
watch(() => form.warehouse_id ?? props.items.find(i => i.id === form.item_id)?.warehouse_id, id => {
  if (form.project_id && form.project_id !== filled)
    return
  const linked = props.warehouses.find(w => w.id === id)?.project_id
  form.project_id = filled = props.projects.find(p => p.id === linked)?.id ?? null
}, { immediate: true })

const responsibleOptions = [{ title: 'المخزن (على الشركة)', value: 'store' }, { title: 'العميل (على مشروعه)', value: 'client' }]
const projectOptions = (props.projects || []).map(p => ({ title: p.client ? `${p.name} — ${p.client}` : p.name, value: p.id }))

const itemOptions = (props.items || []).filter(i => i.quantity > 0).map(i => ({
  title: `${i.name} (${i.category})${i.warehouse ? ` — ${i.warehouse.name}` : ''} - متاح: ${i.quantity - (i.reserved_quantity || 0)}${i.reserved_quantity ? ` (محجوز ${i.reserved_quantity})` : ''}`,
  value: i.id,
}))
const reasonOptions = Object.entries(props.reasonLabels || {}).map(([value, title]) => ({ title, value }))
const warehouseOptions = [{ title: '-- اختياري --', value: null }, ...(props.warehouses || []).map(w => ({ title: w.name, value: w.id }))]
</script>

<template>
  <Head title="تسجيل تالف" />
  <FormDialogShell title="تسجيل تالف / منتهي الصلاحية" submit-label="تسجيل" :loading="form.processing" @close="router.visit('/inventory/warehouses/damage')" @submit="form.post('/inventory/warehouses/damage')">
    <FormSection title="بيانات التالف">
      <VCol cols="12" md="6">
        <AppSelect v-model="form.item_id" :items="itemOptions" label="العنصر *" required :error-messages="form.errors.item_id" />
      </VCol>

      <VCol cols="12" md="6">
        <AppTextField v-model.number="form.quantity" label="الكمية *" type="number" inputmode="numeric" min="1" required :error-messages="form.errors.quantity" />
      </VCol>

      <VCol cols="12" md="6">
        <AppSelect v-model="form.reason" :items="reasonOptions" label="السبب *" :error-messages="form.errors.reason" />
      </VCol>

      <VCol cols="12" md="6">
        <AppSelect v-model="form.warehouse_id" :items="warehouseOptions" label="المخزن (اختياري)" :error-messages="form.errors.warehouse_id" />
      </VCol>

      <VCol cols="12" md="6">
        <AppSelect v-model="form.responsible" :items="responsibleOptions" label="المسؤول عن التلف" :error-messages="form.errors.responsible" />
      </VCol>

      <VCol v-if="form.responsible === 'client'" cols="12" md="6">
        <AppSelect v-model="form.project_id" :items="projectOptions" label="مشروع العميل *" required :error-messages="form.errors.project_id" />
      </VCol>
    </FormSection>

    <FormSection title="الاعتماد والملاحظات">
      <VCol cols="12">
        <AppTextarea v-model="form.notes" label="ملاحظات (اختياري)" rows="3" />
      </VCol>

      <VCol cols="12">
        <VSwitch v-model="form.requires_approval" label="يحتاج اعتماد قبل خصم الكمية" color="primary" />
      </VCol>
    </FormSection>
  </FormDialogShell>
</template>
