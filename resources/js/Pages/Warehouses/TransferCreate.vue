<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'

const props = defineProps<{
  warehouses: Array<{ id: number; name: string; code: string }>
  items: Array<{ id: number; name: string; category: string; quantity: number; warehouse_id: number | null; warehouse?: { id: number; name: string } }>
}>()

const form = useForm({
  item_id: null as number | null,
  from_warehouse_id: null as number | null,
  to_warehouse_id: null as number | null,
  quantity: 1,
  notes: '',
})

const warehouseOptions = (props.warehouses || []).map(w => ({ title: w.name, value: w.id }))
const itemOptions = (props.items || []).filter(i => i.quantity > 0).map(i => ({
  title: `${i.name} (${i.category}) - كمية: ${i.quantity}${i.warehouse ? ` - ${i.warehouse.name}` : ''}`,
  value: i.id,
}))
</script>

<template>
  <Head title="تحويل مخزون" />
  <FormDialogShell title="تحويل بين مخازن" submit-label="تنفيذ التحويل" :loading="form.processing" @close="router.visit('/inventory/warehouses/transfers')" @submit="form.post('/inventory/warehouses/transfers')">
    <VRow>
      <VCol cols="12" md="6">
        <AppSelect v-model="form.item_id" :items="itemOptions" label="العنصر *" required :error-messages="form.errors.item_id" />
      </VCol>

      <VCol cols="12" md="6">
        <AppTextField v-model.number="form.quantity" label="الكمية *" type="number" inputmode="numeric" min="1" required :error-messages="form.errors.quantity" />
      </VCol>

      <VCol cols="12" md="6">
        <AppSelect v-model="form.from_warehouse_id" :items="warehouseOptions" label="من مخزن *" required :error-messages="form.errors.from_warehouse_id" />
      </VCol>

      <VCol cols="12" md="6">
        <AppSelect v-model="form.to_warehouse_id" :items="warehouseOptions" label="إلى مخزن *" required :error-messages="form.errors.to_warehouse_id" />
      </VCol>

      <VCol cols="12">
        <AppTextarea v-model="form.notes" label="ملاحظات (اختياري)" rows="3" />
      </VCol>
    </VRow>
  </FormDialogShell>
</template>
