<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  records: { data: any[] }
  reasonLabels: Record<string, string>
  filters: Record<string, string>
}>()

function applyFilters() {
  router.get('/warehouses/damage', {
    item_id: props.filters?.item_id,
    reason: props.filters?.reason,
    pending: props.filters?.pending,
  }, { preserveState: true, preserveScroll: true })
}

function approve(id: number) {
  router.post(`/warehouses/damage/${id}/approve`, {}, { preserveScroll: true })
}
</script>

<template>
  <Head title="سجلات التالف" />
  <div class="index-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <div class="d-flex align-center gap-2 text-body-2 text-medium-emphasis mb-4">
          <a href="/warehouses" class="text-primary text-decoration-none">المخازن</a>
          <VIcon icon="tabler-chevron-left" size="18" />
          <span>التالف</span>
        </div>
        <VCard>
          <VCardItem>
            <div class="d-flex align-center justify-space-between flex-wrap gap-4">
              <VCardTitle class="d-flex align-center gap-2">
                <VIcon icon="tabler-alert-triangle" size="24" />
                التالف / المنتهي الصلاحية
              </VCardTitle>
              <VBtn prepend-icon="tabler-plus" @click="router.visit('/warehouses/damage/create')">
                تسجيل تالف
              </VBtn>
            </div>
          </VCardItem>
          <VDivider />
          <VCardText>
            <DsEmptyState
              v-if="!(records?.data?.length)"
              compact
              title="لا توجد سجلات تالف"
              description="سجّل أول حالة تالف أو منتهي الصلاحية لمتابعة الاعتماد والمخزون."
              icon="tabler-alert-triangle"
            >
              <VBtn prepend-icon="tabler-plus" color="primary" @click="router.visit('/warehouses/damage/create')">
                تسجيل تالف
              </VBtn>
            </DsEmptyState>
            <VTable v-else>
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
                  <td>{{ r.created_at ? new Date(r.created_at).toLocaleDateString('ar-SA') : '-' }}</td>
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
                    <VBtn v-if="!r.approved_at && r.requires_approval" size="small" color="success" variant="tonal" @click="approve(r.id)">
                      اعتماد
                    </VBtn>
                  </td>
                </tr>
              </tbody>
            </VTable>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
