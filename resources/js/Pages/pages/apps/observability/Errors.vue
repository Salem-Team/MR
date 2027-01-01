<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { ref, watch } from 'vue'
import { formatDateTime } from '@/utils/date'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  errors: {
    data: Array<{
      id: number
      error_type: string
      severity: string
      message: string
      route: string | null
      method: string | null
      user_id: number | null
      user?: { id: number; name: string; email: string } | null
      resolved: boolean
      created_at: string
    }>
    current_page: number
    last_page: number
    per_page: number
    total: number
    links: any[]
  }
  filters: {
    severity?: string
    resolved?: boolean
    from?: string
    to?: string
  }
}>()

const form = useForm({
  severity: props.filters?.severity ?? '',
  resolved: props.filters?.resolved === undefined ? '' : (props.filters.resolved ? '1' : '0'),
  from: props.filters?.from ?? '',
  to: props.filters?.to ?? '',
})

function applyFilters() {
  router.get('/observability/errors', {
    severity: form.severity || undefined,
    resolved: form.resolved === '' ? undefined : form.resolved === '1',
    from: form.from || undefined,
    to: form.to || undefined,
  }, { preserveState: true })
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
  <Head title="سجل الأخطاء — Observability" />
  <VRow class="pa-2 pa-sm-3 pa-md-4 ma-0">
    <VCol cols="12" class="pa-0">
      <VCard rounded="lg" class="obs-subpage-card">
        <VCardTitle class="d-flex flex-column flex-sm-row align-stretch align-sm-center flex-wrap gap-3 pa-4 pa-sm-5">
          <div class="d-flex align-center min-w-0">
            <VIcon icon="tabler-alert-triangle" size="28" class="me-2 flex-shrink-0" />
            <span class="text-h6 text-sm-h5">سجل الأخطاء المركزي</span>
          </div>
          <VSpacer class="d-none d-sm-block" />
          <VBtn variant="tonal" href="/observability" class="text-none align-self-stretch align-self-sm-auto">
            لوحة المراقبة
          </VBtn>
        </VCardTitle>
        <VCardText>
          <VRow class="mb-4">
            <VCol cols="12" md="2">
              <AppSelect
                v-model="form.severity"
                label="الخطورة"
                :items="[{ title: 'الكل', value: '' }, { title: 'critical', value: 'critical' }, { title: 'error', value: 'error' }, { title: 'warning', value: 'warning' }, { title: 'info', value: 'info' }]"
                density="compact"
                hide-details
              />
            </VCol>
            <VCol cols="12" md="2">
              <AppSelect
                v-model="form.resolved"
                label="الحالة"
                :items="[{ title: 'الكل', value: '' }, { title: 'غير محلول', value: '0' }, { title: 'محلول', value: '1' }]"
                density="compact"
                hide-details
              />
            </VCol>
            <VCol cols="12" md="2">
              <AppDateTimePicker v-model="form.from" label="من تاريخ" density="compact" hide-details />
            </VCol>
            <VCol cols="12" md="2">
              <AppDateTimePicker v-model="form.to" label="إلى تاريخ" density="compact" hide-details />
            </VCol>
            <VCol
              cols="12"
              md="2"
              class="d-flex align-end"
            >
              <VBtn color="primary" @click="applyFilters">
                تطبيق
              </VBtn>
            </VCol>
          </VRow>

          <div class="obs-table-scroll rounded-lg">
            <VTable class="obs-errors-table">
              <thead>
                <tr>
                  <th>#</th>
                  <th>النوع</th>
                  <th>الخطورة</th>
                  <th>الرسالة</th>
                  <th>المسار</th>
                  <th>المستخدم</th>
                  <th>الحالة</th>
                  <th>الوقت</th>
                  <th>إجراء</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="e in errors.data" :key="e.id">
                  <td>{{ e.id }}</td>
                  <td class="text-truncate text-truncate-max-sm">
                    {{ e.error_type }}
                  </td>
                  <td>
                    <VChip size="x-small" :color="severityColor(e.severity)">
                      {{ e.severity }}
                    </VChip>
                  </td>
                  <td class="text-truncate text-truncate-max">
                    {{ e.message }}
                  </td>
                  <td class="text-truncate text-truncate-max-md">
                    {{ e.route ?? '—' }}
                  </td>
                  <td>{{ e.user?.name ?? '—' }}</td>
                  <td>
                    <VChip size="x-small" :color="e.resolved ? 'success' : 'default'">
                      {{ e.resolved ? 'محلول' : 'غير محلول' }}
                    </VChip>
                  </td>
                  <td>{{ formatDateTime(e.created_at) }}</td>
                  <td>
                    <VBtn size="x-small" variant="text" :href="`/observability/errors/${e.id}`">
                      عرض
                    </VBtn>
                  </td>
                </tr>
                <tr v-if="!errors.data?.length">
                  <td colspan="9" class="pa-0">
                    <DsEmptyState
                      compact
                      title="لا توجد سجلات أخطاء"
                      description="لا توجد أخطاء مطابقة للتصفية الحالية، أو لم يُسجّل نشاط بعد."
                      icon="tabler-alert-triangle"
                    />
                  </td>
                </tr>
              </tbody>
            </VTable>
          </div>

          <CrmPagination
            v-if="errors.last_page > 1"
            class="mt-4"
            :model-value="errors.current_page"
            :length="errors.last_page"
            @update:model-value="(p: number) => router.get('/observability/errors', { ...filters, page: p }, { preserveState: true })"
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

.obs-errors-table {
  min-width: 720px;
}
</style>
