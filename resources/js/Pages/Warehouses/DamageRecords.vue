<script setup lang="ts">
import { formatDate } from '@/utils/date'
import { Head, router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import MovementTabs from './MovementTabs.vue'
import InventoryPagination from '@/components/inventory/InventoryPagination.vue'

const props = defineProps<{
  records: { data: any[]; current_page?: number; last_page?: number }
  reasonLabels: Record<string, string>
  filters: Record<string, string>
}>()

const { hasPermission } = usePermission()

function applyFilters() {
  router.get('/inventory/warehouses/damage', {
    item_id: props.filters?.item_id,
    reason: props.filters?.reason,
    pending: props.filters?.pending,
  }, { preserveState: true, preserveScroll: true })
}

function approve(id: number) {
  router.post(`/inventory/warehouses/damage/${id}/approve`, {}, { preserveScroll: true })
}
function goToPage(page: number) {
  router.get(location.pathname, { ...Object.fromEntries(new URLSearchParams(location.search)), page }, { preserveState: true, preserveScroll: true })
}
</script>

<template>
  <Head title="سجلات التالف" />
  <div class="index-page-layout inv-ui" dir="rtl">
    <div class="d-flex align-center gap-2 text-body-2 text-medium-emphasis mb-4">
      <a href="/inventory/warehouses" class="text-primary text-decoration-none">المخازن</a>
      <VIcon icon="tabler-chevron-left" size="18" />
      <span>التالف</span>
    </div>
    <div class="page-header-wrapper">
      <AppPageHeader
        variant="gradient"
        title="التالف / المنتهي الصلاحية"
        icon="tabler-alert-triangle"
      >
        <template #actions>
          <VBtn v-if="hasPermission('warehouses.damage.create')" color="white" class="header-btn" prepend-icon="tabler-plus" @click="router.visit('/inventory/warehouses/damage/create')">
            تسجيل تالف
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
                سجلات التالف
              </h2>
            </div>
          </div>
          <VDivider />
          <VCardText>
            <DsEmptyState
              v-if="!(records?.data?.length)"
              compact
              title="لا توجد سجلات تالف"
              description="سجّل أول حالة تالف أو منتهي الصلاحية لمتابعة الاعتماد والمخزون."
              icon="tabler-alert-triangle"
            >
              <VBtn v-if="hasPermission('warehouses.damage.create')" prepend-icon="tabler-plus" color="primary" @click="router.visit('/inventory/warehouses/damage/create')">
                تسجيل تالف
              </VBtn>
            </DsEmptyState>
            <VTable v-mobile-cards v-else>
              <thead>
                <tr>
                  <th>التاريخ</th>
                  <th>العنصر</th>
                  <th>الكمية</th>
                  <th>السبب</th>
                  <th>اعتماد</th>
                  <th>بواسطة</th>
                  <th>إجراء</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in records?.data || []" :key="r.id">
                  <td>{{ formatDate(r.created_at) }}</td>
                  <td>{{ r.item?.name ?? '-' }}</td>
                  <td>{{ r.quantity }}</td>
                  <td>
                    <VChip size="small" variant="tonal">
                      {{ r.reason_label ?? reasonLabels?.[r.reason] ?? r.reason }}
                    </VChip>
                  </td>
                  <td>
                    <VChip v-if="r.approved_at" color="success" size="small">
                      معتمد
                    </VChip>
                    <VChip v-else color="warning" size="small">
                      قيد الاعتماد
                    </VChip>
                  </td>
                  <td>{{ r.user?.name ?? '-' }}</td>
                  <td>
                    <VBtn v-if="!r.approved_at && r.requires_approval && hasPermission('warehouses.damage.approve')" size="small" color="success" variant="tonal" @click="approve(r.id)">
                      اعتماد
                    </VBtn>
                  </td>
                </tr>
              </tbody>
            </VTable>
            <div class="d-flex justify-center pa-4 pt-2">
              <InventoryPagination
                :model-value="records?.current_page || 1"
                :length="records?.last_page || 1"
                @update:model-value="goToPage"
              />
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
