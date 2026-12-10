<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'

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
  <div class="index-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12" md="6">
        <VCard>
          <VCardTitle class="d-flex align-center gap-2">
            <VIcon icon="tabler-transfer" />
            تحويل بين مخازن
          </VCardTitle>
          <VDivider />
          <VCardText>
            <form class="d-flex flex-column gap-4" @submit.prevent="form.post('/inventory/warehouses/transfers')">
              <AppSelect v-model="form.item_id" :items="itemOptions" label="العنصر" required :error-messages="form.errors.item_id" />
              <AppSelect v-model="form.from_warehouse_id" :items="warehouseOptions" label="من مخزن" required :error-messages="form.errors.from_warehouse_id" />
              <AppSelect v-model="form.to_warehouse_id" :items="warehouseOptions" label="إلى مخزن" required :error-messages="form.errors.to_warehouse_id" />
              <AppTextField v-model.number="form.quantity" label="الكمية" type="number" min="1" required :error-messages="form.errors.quantity || form.errors.error" />
              <AppTextField v-model="form.notes" label="ملاحظات" type="textarea" />
              <div class="d-flex gap-2">
                <VBtn type="submit" :loading="form.processing">
                  تنفيذ التحويل
                </VBtn>
                <VBtn variant="tonal" type="button" @click="router.visit('/inventory/warehouses/transfers')">
                  إلغاء
                </VBtn>
              </div>
            </form>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
