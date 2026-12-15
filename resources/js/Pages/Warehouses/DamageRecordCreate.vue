<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'

const props = defineProps<{
  items: Array<{ id: number; name: string; category: string; quantity: number; warehouse_id: number | null }>
  warehouses: Array<{ id: number; name: string; code: string }>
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
})

const itemOptions = (props.items || []).filter(i => i.quantity > 0).map(i => ({
  title: `${i.name} (${i.category}) - متاح: ${i.quantity - (i.reserved_quantity || 0)}${i.reserved_quantity ? ` (محجوز ${i.reserved_quantity})` : ''}`,
  value: i.id,
}))
const reasonOptions = Object.entries(props.reasonLabels || {}).map(([value, title]) => ({ title, value }))
const warehouseOptions = [{ title: '-- اختياري --', value: null }, ...(props.warehouses || []).map(w => ({ title: w.name, value: w.id }))]
</script>

<template>
  <Head title="تسجيل تالف" />
  <FormDialogShell title="تسجيل تالف / منتهي الصلاحية" submit-label="تسجيل" :loading="form.processing" @close="router.visit('/inventory/warehouses/damage')" @submit="form.post('/inventory/warehouses/damage')">
    <div class="d-flex flex-column gap-4">
      <AppSelect v-model="form.item_id" :items="itemOptions" label="العنصر" required :error-messages="form.errors.item_id" />
      <AppTextField v-model.number="form.quantity" label="الكمية" type="number" min="1" required :error-messages="form.errors.quantity" />
      <AppSelect v-model="form.reason" :items="reasonOptions" label="السبب" :error-messages="form.errors.reason" />
      <AppTextField v-model="form.notes" label="ملاحظات" type="textarea" />
      <AppSelect v-model="form.warehouse_id" :items="warehouseOptions" label="المخزن (اختياري)" :error-messages="form.errors.warehouse_id" />
      <VSwitch v-model="form.requires_approval" label="يحتاج اعتماد قبل خصم الكمية" color="primary" />
    </div>
  </FormDialogShell>
</template>
