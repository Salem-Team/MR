<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { ref } from 'vue'

const props = defineProps<{
  shortages: Array<{ id: number; client_id: number; client: string | null; name: string; unit: string; quantity: number; missing: number; order_number: string | null; order_status: string | null }>
  orders: Array<{ id: number; number: string; client: string | null; status: string; materials_count: number; requested_at: string | null }>
  tab: 'shortages' | 'orders'
}>()

const current = ref(props.tab)

const STATUS: Record<string, { label: string; color: string }> = {
  requested: { label: 'مطلوب', color: 'warning' },
  ordered: { label: 'تم الطلب من المورد', color: 'info' },
  received: { label: 'تم الاستلام', color: 'success' },
  cancelled: { label: 'ملغي', color: 'secondary' },
}

const setStatus = (id: number, status: 'cancelled' | 'received') =>
  router.patch(`/technical-office/supply-orders/${id}`, { status }, { preserveScroll: true })
</script>

<template>
  <Head title="النواقص" />

  <div class="premium-page-container" dir="rtl">
    <h1 class="text-h4 font-weight-bold mb-6">النواقص وأوامر التوريد</h1>

    <VTabs v-model="current" class="mb-4">
      <VTab value="shortages">النواقص</VTab>
      <VTab value="orders">أوامر التوريد</VTab>
    </VTabs>

    <VCard v-if="current === 'shortages'">
      <VTable>
        <thead>
          <tr><th>العميل</th><th>الخامة</th><th>الوحدة</th><th>المطلوب</th><th>الناقص</th><th>أمر التوريد</th><th>الحالة</th></tr>
        </thead>
        <tbody>
          <tr v-for="s in shortages" :key="s.id">
            <td>{{ s.client }}</td><td>{{ s.name }}</td><td>{{ s.unit }}</td><td>{{ s.quantity }}</td>
            <td><VChip color="error" size="small">{{ s.missing }}</VChip></td>
            <td>{{ s.order_number || '—' }}</td>
            <td><VChip v-if="s.order_status" :color="STATUS[s.order_status]?.color" size="small">{{ STATUS[s.order_status]?.label }}</VChip><span v-else>بدون أمر</span></td>
          </tr>
          <tr v-if="!shortages.length"><td colspan="7" class="text-center text-medium-emphasis pa-6">لا توجد نواقص</td></tr>
        </tbody>
      </VTable>
    </VCard>

    <VCard v-else>
      <VTable>
        <thead>
          <tr><th>رقم الأمر</th><th>العميل</th><th>عدد الخامات</th><th>تاريخ الطلب</th><th>الحالة</th><th /></tr>
        </thead>
        <tbody>
          <tr v-for="o in orders" :key="o.id">
            <td>{{ o.number }}</td><td>{{ o.client }}</td><td>{{ o.materials_count }}</td><td>{{ o.requested_at }}</td>
            <td><VChip :color="STATUS[o.status]?.color" size="small">{{ STATUS[o.status]?.label }}</VChip></td>
            <td class="text-end">
              <VBtn v-if="['requested', 'ordered'].includes(o.status)" size="small" color="success" variant="tonal" class="me-2" @click="setStatus(o.id, 'received')">تم الاستلام</VBtn>
              <VBtn v-if="o.status === 'requested'" size="small" color="error" variant="tonal" @click="setStatus(o.id, 'cancelled')">إلغاء</VBtn>
            </td>
          </tr>
          <tr v-if="!orders.length"><td colspan="6" class="text-center text-medium-emphasis pa-6">لا توجد أوامر توريد</td></tr>
        </tbody>
      </VTable>
    </VCard>
  </div>
</template>
