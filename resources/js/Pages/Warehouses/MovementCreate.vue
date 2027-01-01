<script setup lang="ts">
import { computed, watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import FormSection from '@/components/FormSection.vue'

const props = defineProps<{
  warehouses: Array<{ id: number; name: string; code: string }>
  items: Array<{ id: number; name: string; category: string; quantity: number; warehouse_id: number | null }>
  typeLabels: Record<string, string>
  clients: Array<{ id: number; name: string }>
  projects: Array<{ id: number; name: string; client_id: number | null }>
  projectWarehouses?: Array<{ id: number; project_id: number; client_id: number | null }>
  suppliers: Array<{ id: number; name: string }>
  costCenters: Array<{ id: number; code: string; name: string }>
}>()

// تعبئة مسبقة من الرابط (زر «صرف للمشروع» في أمر التوريد)
const query = new URLSearchParams(window.location.search)
const fromQuery = (key: string) => Number(query.get(key)) || null
const startProject = props.projects.find(p => p.id === fromQuery('project_id'))

const form = useForm({
  type: ['in', 'out'].includes(query.get('type') || '') ? query.get('type')! : 'in',
  item_id: fromQuery('item_id'),
  quantity: 1,
  warehouse_id: fromQuery('warehouse_id'),
  client_id: startProject?.client_id ?? null,
  project_id: startProject?.id ?? null,
  cost_center_id: null as number | null,
  notes: '',
  supplier_id: null as number | null,
  unit_price: null as number | null,
})

const typeOptions = Object.entries(props.typeLabels || {}).map(([value, title]) => ({ title, value }))
const warehouseName = new Map((props.warehouses || []).map(w => [w.id, w.name]))
const itemOptions = (props.items || []).map(i => ({
  title: `${i.name} (${i.category}) - ${warehouseName.get(i.warehouse_id!) ?? 'بدون مخزن'} - متاح: ${i.quantity - (i.reserved_quantity || 0)}${i.reserved_quantity ? ` (محجوز ${i.reserved_quantity})` : ''}`,
  value: i.id,
}))
const warehouseOptions = [{ title: '-- اختر --', value: null }, ...(props.warehouses || []).map(w => ({ title: w.name, value: w.id }))]
const supplierOptions = (props.suppliers || []).map(s => ({ title: s.name, value: s.id }))
const clientOptions = (props.clients || []).map(c => ({ title: c.name, value: c.id }))
const costCenterOptions = props.costCenters.map(c => ({ title: `${c.code} - ${c.name}`, value: c.id }))
const projectOptions = computed(() => (props.projects || [])
  .filter(p => form.type === 'in' || !form.client_id || p.client_id === form.client_id)
  .map(p => ({ title: p.name, value: p.id })))

// الصرف من مخزن مشروع يملأ العميل والمشروع ما لم يختر المستخدم غيرهما
let filled: number | null = null

watch(() => [form.type, form.warehouse_id ?? props.items.find(i => i.id === form.item_id)?.warehouse_id] as const, ([type, warehouseId]) => {
  const link = type === 'out' ? props.projectWarehouses?.find(w => w.id === warehouseId) : undefined
  if (form.client_id && form.client_id !== filled)
    return
  form.client_id = filled = link?.client_id ?? null
  form.project_id = link && props.projects.some(p => p.id === link.project_id) ? link.project_id : null
})

watch(() => [form.type, form.project_id], () => {
  if (form.type !== 'out' || form.project_id)
    form.cost_center_id = null
})

watch(() => form.type, type => {
  // الإدخال لا يحمل عميلاً
  if (type === 'in')
    form.client_id = null
  if (type !== 'in') {
    form.supplier_id = null
    form.unit_price = null
  }
})

watch(() => form.project_id, id => {
  if (id && !form.client_id && form.type === 'out')
    form.client_id = props.projects.find(p => p.id === id)?.client_id ?? null
})

watch(() => form.client_id, () => {
  if (!projectOptions.value.some(p => p.value === form.project_id))
    form.project_id = null
})
</script>

<template>
  <Head title="تسجيل حركة مخزون" />
  <FormDialogShell title="تسجيل حركة مخزون" submit-label="حفظ" :loading="form.processing" @close="router.visit('/inventory/warehouses/movements')" @submit="form.post('/inventory/warehouses/movements')">
    <VAlert v-if="Object.keys(form.errors).length" type="error" variant="tonal" density="compact" class="mb-4">
      {{ Object.values(form.errors).join(' ') }}
    </VAlert>

    <FormSection title="بيانات الحركة">
      <VCol cols="12" md="6">
        <AppSelect v-model="form.type" :items="typeOptions" label="نوع الحركة *" />
      </VCol>

      <VCol cols="12" md="6">
        <AppSelect v-model="form.item_id" :items="itemOptions" label="العنصر *" required :error-messages="form.errors.item_id" />
      </VCol>

      <VCol cols="12" md="6">
        <AppTextField v-model.number="form.quantity" label="الكمية *" type="number" inputmode="numeric" min="1" required :error-messages="form.errors.quantity" />
      </VCol>

      <VCol cols="12" md="6">
        <AppSelect v-model="form.warehouse_id" :items="warehouseOptions" label="المخزن (اختياري)" :error-messages="form.errors.warehouse_id" />
      </VCol>
    </FormSection>

    <FormSection title="الصرف والملاحظات">
      <VCol v-if="form.type === 'in'" cols="12" md="6">
        <AppSelect v-model="form.supplier_id" :items="supplierOptions" :label="form.unit_price ? 'المورد (للاستلام بالأجل) *' : 'المورد (للاستلام بالأجل)'" hint="مع سعر الوحدة يُسجَّل قيد مخزون / موردين" persistent-hint clearable :error-messages="form.errors.supplier_id" />
      </VCol>

      <VCol v-if="form.type === 'in'" cols="12" md="6">
        <AppTextField v-model="form.unit_price" :label="form.supplier_id ? 'سعر الوحدة *' : 'سعر الوحدة'" type="number" min="0.01" step="0.01" :error-messages="form.errors.unit_price" />
      </VCol>

      <VCol v-if="form.type === 'out'" cols="12" :md="projects?.length ? 6 : 12">
        <AppSelect
          v-model="form.client_id"
          :items="clientOptions"
          label="صرف إلى عميل / مشروع *"
          required
          :error-messages="form.errors.client_id"
        />
      </VCol>

      <VCol v-if="['in', 'out'].includes(form.type) && projects?.length" cols="12" md="6">
        <AppSelect
          v-model="form.project_id"
          :items="projectOptions"
          label="المشروع (اختياري)"
          clearable
          :error-messages="form.errors.project_id"
        />
      </VCol>

      <VCol v-if="form.type === 'out' && !form.project_id" cols="12">
        <AppSelect
          v-model="form.cost_center_id"
          :items="costCenterOptions"
          label="مركز التكلفة (اختياري)"
          hint="قيد الصرف يتحمّل على المركز ده. لو اخترت مشروع، التكلفة بتروح لمركز المشروع تلقائياً"
          persistent-hint
          clearable
          :error-messages="form.errors.cost_center_id"
        />
      </VCol>

      <VCol cols="12">
        <AppTextarea v-model="form.notes" label="ملاحظات (اختياري)" rows="3" :error-messages="form.errors.notes" />
      </VCol>
    </FormSection>
  </FormDialogShell>
</template>
