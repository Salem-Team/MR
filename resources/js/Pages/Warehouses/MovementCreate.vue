<script setup lang="ts">
import { computed, watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'

const props = defineProps<{
  warehouses: Array<{ id: number; name: string; code: string }>
  items: Array<{ id: number; name: string; category: string; quantity: number; warehouse_id: number | null }>
  typeLabels: Record<string, string>
  clients: Array<{ id: number; name: string }>
  projects: Array<{ id: number; name: string; client_id: number | null }>
  suppliers: Array<{ id: number; name: string }>
}>()

const form = useForm({
  type: ['in', 'out'].includes(new URLSearchParams(window.location.search).get('type') || '') ? new URLSearchParams(window.location.search).get('type')! : 'in',
  item_id: null as number | null,
  quantity: 1,
  warehouse_id: null as number | null,
  client_id: null as number | null,
  project_id: null as number | null,
  cost_center: '',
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
const projectOptions = computed(() => (props.projects || [])
  .filter(p => !form.client_id || p.client_id === form.client_id)
  .map(p => ({ title: p.name, value: p.id })))

watch(() => form.type, type => {
  if (type !== 'in') {
    form.supplier_id = null
    form.unit_price = null
  }
})

watch(() => form.client_id, () => {
  if (!projectOptions.value.some(p => p.value === form.project_id))
    form.project_id = null
})
</script>

<template>
  <Head title="تسجيل حركة مخزون" />
  <FormDialogShell title="تسجيل حركة مخزون" submit-label="حفظ" :loading="form.processing" @close="router.visit('/inventory/warehouses/movements')" @submit="form.post('/inventory/warehouses/movements')">
    <div class="d-flex flex-column gap-4">
      <AppSelect v-model="form.type" :items="typeOptions" label="نوع الحركة" />
      <AppSelect v-model="form.item_id" :items="itemOptions" label="العنصر" required :error-messages="form.errors.item_id" />
      <AppTextField v-model.number="form.quantity" label="الكمية" type="number" min="1" required :error-messages="form.errors.quantity" />
      <AppSelect v-model="form.warehouse_id" :items="warehouseOptions" label="المخزن (اختياري)" :error-messages="form.errors.warehouse_id" />
      <AppSelect
        v-if="form.type === 'in'"
        v-model="form.supplier_id"
        :items="supplierOptions"
        label="المورد (للاستلام بالأجل)"
        hint="مع سعر الوحدة يُسجَّل قيد مخزون / موردين"
        persistent-hint
        clearable
        :error-messages="form.errors.supplier_id"
      />
      <AppTextField
        v-if="form.type === 'in'"
        v-model="form.unit_price"
        label="سعر الوحدة"
        type="number"
        min="0.01"
        step="0.01"
        :error-messages="form.errors.unit_price"
      />
      <AppSelect
        v-if="form.type === 'out'"
        v-model="form.client_id"
        :items="clientOptions"
        label="صرف إلى عميل / مشروع"
        required
        :error-messages="form.errors.client_id"
      />
      <AppSelect
        v-if="form.type === 'out' && projects?.length"
        v-model="form.project_id"
        :items="projectOptions"
        label="المشروع (اختياري)"
        clearable
        :error-messages="form.errors.project_id"
      />
      <AppTextField
        v-model="form.cost_center"
        label="مركز التكلفة (اختياري)"
        placeholder="مثال: مشروع الفيلا / قسم الصيانة"
        hint="اكتبه لو عايز تعرف الصرف ده يتحمّل على مين في التقارير"
        persistent-hint
        maxlength="150"
        prepend-inner-icon="tabler-building-bank"
        :error-messages="form.errors.cost_center"
      />
      <AppTextField v-model="form.notes" label="ملاحظات" type="textarea" :error-messages="form.errors.notes" />
    </div>
  </FormDialogShell>
</template>
