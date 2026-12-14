<script setup lang="ts">
import { formatDate } from '@/utils/date'
import { Head, router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import MovementTabs from './MovementTabs.vue'
import InventoryPagination from '@/components/inventory/InventoryPagination.vue'

defineProps<{
  transfers: { data: any[]; current_page?: number; last_page?: number }
  warehouses: Array<{ id: number; name: string; code: string }>
}>()
const { hasPermission } = usePermission()

function goToPage(page: number) {
  router.get(location.pathname, { ...Object.fromEntries(new URLSearchParams(location.search)), page }, { preserveState: true, preserveScroll: true })
}
</script>

<template>
  <Head title="التحويلات" />
  <div class="index-page-layout inv-ui" dir="rtl">
    <div class="d-flex align-center gap-2 text-body-2 text-medium-emphasis mb-4">
      <a href="/inventory/warehouses" class="text-primary text-decoration-none">المخازن</a>
      <VIcon icon="tabler-chevron-left" size="18" />
      <span>التحويلات</span>
    </div>
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        title="تحويلات المخزون"
        icon="tabler-transfer"
      >
        <template #actions>
          <VBtn v-if="hasPermission('warehouses.transfers.create')" color="white" class="header-btn" prepend-icon="tabler-plus" @click="router.visit('/inventory/warehouses/transfers/create')">
            تحويل جديد
          </VBtn>
        </template>
      </AppPageHeader>
    </div>
    <MovementTabs />
    <VRow>
      <VCol cols="12">
        <VCard>
          <div class="inv-toolbar d-flex flex-wrap align-center gap-3 pa-3">
            <div class="d-flex align-center gap-2 me-auto">
              <VIcon icon="tabler-table" color="primary" />
              <h2 class="text-h6 font-weight-bold mb-0">
                سجل التحويلات
              </h2>
            </div>
          </div>
          <VDivider />
          <VCardText>
            <DsEmptyState
              v-if="!(transfers?.data?.length)"
              compact
              title="لا توجد تحويلات"
              description="لم يُسجّل أي تحويل بين المخازن بعد. أنشئ تحويلاً لتتبع حركة الأصناف."
              icon="tabler-transfer"
            >
              <VBtn v-if="hasPermission('warehouses.transfers.create')" color="primary" prepend-icon="tabler-plus" @click="router.visit('/inventory/warehouses/transfers/create')">
                تحويل جديد
              </VBtn>
            </DsEmptyState>
            <VTable v-mobile-cards v-else>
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
                  <td>{{ formatDate(t.movement_date) }}</td>
                  <td>{{ t.item?.name ?? '-' }}</td>
                  <td>{{ t.from_warehouse?.name ?? '-' }}</td>
                  <td>{{ t.to_warehouse?.name ?? '-' }}</td>
                  <td>{{ t.quantity }}</td>
                  <td>{{ t.user?.name ?? '-' }}</td>
                </tr>
              </tbody>
            </VTable>
            <div class="d-flex justify-center pa-4 pt-2">
              <InventoryPagination
                :model-value="transfers?.current_page || 1"
                :length="transfers?.last_page || 1"
                @update:model-value="goToPage"
              />
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
