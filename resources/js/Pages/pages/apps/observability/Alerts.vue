<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { formatDateTime } from '@/utils/date'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  alerts: {
    data: Array<{
      id: number
      type: string
      severity: string
      title: string
      message: string | null
      context: Record<string, unknown> | null
      acknowledged: boolean
      acknowledged_at: string | null
      created_at: string
    }>
    current_page: number
    last_page: number
    per_page: number
    total: number
    links: any[]
  }
  filters: { acknowledged?: boolean }
}>()

const filterForm = useForm({
  acknowledged: props.filters?.acknowledged === undefined ? '' : (props.filters.acknowledged ? '1' : '0'),
})

function applyFilters() {
  router.get('/observability/alerts', {
    acknowledged: filterForm.acknowledged === '' ? undefined : filterForm.acknowledged === '1',
  }, { preserveState: true })
}

function acknowledge(id: number) {
  router.post(`/observability/alerts/${id}/acknowledge`, {}, { preserveScroll: true })
}

function severityColor(s: string) {
  if (s === 'critical')
    return 'error'
  if (s === 'error')
    return 'error'
  if (s === 'warning')
    return 'warning'
  return 'info'
}
</script>

<template>
  <Head title="تنبيهات النظام — Observability" />
  <VRow class="pa-2 pa-sm-3 pa-md-4 ma-0">
    <VCol cols="12" class="pa-0">
      <VCard rounded="lg" class="obs-subpage-card">
        <VCardTitle class="d-flex flex-column flex-sm-row align-stretch align-sm-center flex-wrap gap-3 pa-4 pa-sm-5">
          <div class="d-flex align-center min-w-0">
            <VIcon icon="tabler-bell" size="28" class="me-2 flex-shrink-0" />
            <span class="text-h6 text-sm-h5">تنبيهات النظام</span>
          </div>
          <VSpacer class="d-none d-sm-block" />
          <VBtn variant="tonal" href="/observability" class="text-none align-self-stretch align-self-sm-auto">
            لوحة المراقبة
          </VBtn>
        </VCardTitle>
        <VCardText>
          <VRow class="mb-4">
            <VCol cols="12" md="3">
              <VSelect
                v-model="filterForm.acknowledged"
                label="حالة الإقرار"
                :items="[{ title: 'الكل', value: '' }, { title: 'غير مقرة', value: '0' }, { title: 'مقرة', value: '1' }]"
                density="compact"
                hide-details
              />
            </VCol>
            <VCol cols="12" md="2" class="d-flex align-end">
              <VBtn color="primary" @click="applyFilters">
                تطبيق
              </VBtn>
            </VCol>
          </VRow>
          <div class="obs-table-scroll rounded-lg">
            <VTable class="obs-alerts-table">
              <thead>
                <tr>
                  <th>#</th>
                  <th>النوع</th>
                  <th>الخطورة</th>
                  <th>العنوان</th>
                  <th>الرسالة</th>
                  <th>الحالة</th>
                  <th>الوقت</th>
                  <th>إجراء</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="a in alerts.data" :key="a.id">
                  <td>{{ a.id }}</td>
                  <td>{{ a.type }}</td>
                  <td>
                    <VChip size="x-small" :color="severityColor(a.severity)">
                      {{ a.severity }}
                    </VChip>
                  </td>
                  <td>{{ a.title }}</td>
                  <td class="text-truncate text-truncate-max-xl">
                    {{ a.message ?? '—' }}
                  </td>
                  <td>
                    <VChip size="x-small" :color="a.acknowledged ? 'success' : 'default'">
                      {{ a.acknowledged ? 'مقرة' : 'غير مقرة' }}
                    </VChip>
                  </td>
                  <td>{{ formatDateTime(a.created_at) }}</td>
                  <td>
                    <VBtn v-if="!a.acknowledged" size="x-small" color="primary" @click="acknowledge(a.id)">
                      إقرار
                    </VBtn>
                  </td>
                </tr>
                <tr v-if="!alerts.data?.length">
                  <td colspan="8" class="pa-0">
                    <DsEmptyState
                      compact
                      title="لا توجد تنبيهات"
                      description="جرّب تغيير تصفية الحالة أو انتظر وصول تنبيهات جديدة من النظام."
                      icon="tabler-bell-off"
                    />
                  </td>
                </tr>
              </tbody>
            </VTable>
          </div>
          <CrmPagination
            v-if="alerts.last_page > 1"
            class="mt-4"
            :model-value="alerts.current_page"
            :length="alerts.last_page"
            @update:model-value="(p: number) => router.get('/observability/alerts', {
              acknowledged: filters.acknowledged === undefined ? undefined : filters.acknowledged,
              page: p,
            }, { preserveState: true })"
          />
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>

<style scoped lang="scss">
.obs-subpage-card {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.obs-table-scroll {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.obs-alerts-table {
  min-width: 640px;
}
</style>
