<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

defineProps<{
  transfers: { data: any[] }
  warehouses: Array<{ id: number; name: string; code: string }>
}>()
</script>

<template>
  <Head title="التحويلات" />
  <div class="index-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <div class="d-flex align-center gap-2 text-body-2 text-medium-emphasis mb-4">
          <a href="/warehouses" class="text-primary text-decoration-none">المخازن</a>
          <VIcon icon="tabler-chevron-left" size="18" />
          <span>التحويلات</span>
        </div>
        <VCard>
          <VCardItem>
            <div class="d-flex align-center justify-space-between flex-wrap gap-4">
              <VCardTitle class="d-flex align-center gap-2">
                <VIcon icon="tabler-transfer" size="24" />
                تحويلات المخزون
              </VCardTitle>
              <VBtn prepend-icon="tabler-plus" @click="router.visit('/warehouses/transfers/create')">
                تحويل جديد
              </VBtn>
            </div>
          </VCardItem>
          <VDivider />
          <VCardText>
            <DsEmptyState
              v-if="!(transfers?.data?.length)"
              compact
              title="لا توجد تحويلات"
              description="لم يُسجّل أي تحويل بين المخازن بعد. أنشئ تحويلاً لتتبع حركة الأصناف."
              icon="tabler-transfer"
            >
              <VBtn color="primary" prepend-icon="tabler-plus" @click="router.visit('/warehouses/transfers/create')">
                تحويل جديد
              </VBtn>
            </DsEmptyState>
            <VTable v-else>
              <thead>
                <tr>
                  <th>التاريخ</th>
                  <th>العنصر</th>
                  <th>من مخزن</th>
                  <th>إلى مخزن</th>
                  <th>الكمية</th>
                  <th>بواسطة</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="t in transfers?.data || []" :key="t.id">
                  <td>{{ t.movement_date ? new Date(t.movement_date).toLocaleDateString('ar-SA') : '-' }}</td>
                  <td>{{ t.item?.name ?? '-' }}</td>
                  <td>{{ t.from_warehouse?.name ?? '-' }}</td>
                  <td>{{ t.to_warehouse?.name ?? '-' }}</td>
                  <td>{{ t.quantity }}</td>
                  <td>{{ t.user?.name ?? '-' }}</td>
                </tr>
              </tbody>
            </VTable>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
