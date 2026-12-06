<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  alerts: {
    data: Array<{
      id: number
      category: string
      severity: string
      title: string
      message: string | null
      meta: Record<string, unknown> | null
      source: string | null
      resolved_at: string | null
      resolved_by: number | null
      resolver?: { id: number; name: string } | null
      created_at: string
    }>
    current_page: number
    last_page: number
    per_page: number
    total: number
    links: unknown[]
  }
  filters: { category?: string; severity?: string; unresolved_only?: boolean }
}>()

const categoryFilter = ref(props.filters?.category || '')
const severityFilter = ref(props.filters?.severity || '')
const unresolvedOnly = ref(props.filters?.unresolved_only ?? true)

function severityColor(s: string) {
  switch (s) {
    case 'critical': return 'error'
    case 'error': return 'error'
    case 'warning': return 'warning'
    default: return 'info'
  }
}

const categoryLabels: Record<string, string> = {
  health: 'صحة النظام',
  accounting: 'محاسبة',
  module_audit: 'تدقيق الوحدات',
  data_integrity: 'سلامة البيانات',
  employee_activity: 'نشاط الموظفين',
  performance: 'أداء',
  security: 'أمان',
}

function applyFilters() {
  router.get('/ai-erp-brain/alerts', {
    category: categoryFilter.value || undefined,
    severity: severityFilter.value || undefined,
    unresolved_only: unresolvedOnly.value,
    page: 1,
  }, { preserveState: true })
}

function resolveAlert(alertId: number) {
  router.post(`/ai-erp-brain/alerts/${alertId}/resolve`, {}, { preserveScroll: true })
}

function goToPage(page: number) {
  if (page < 1 || page > props.alerts.last_page)
    return
  router.get('/ai-erp-brain/alerts', {
    category: categoryFilter.value || undefined,
    severity: severityFilter.value || undefined,
    unresolved_only: unresolvedOnly.value,
    page,
    per_page: props.alerts.per_page,
  }, { preserveState: true })
}
</script>

<template>
  <Head title="تنبيهات AI ERP Brain" />
  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center flex-wrap gap-2">
          <VBtn variant="text" icon="tabler-arrow-right" href="/ai-erp-brain" size="small" />
          <span>تنبيهات لوحة الذكاء الاصطناعي</span>
        </VCardTitle>
        <VCardText>
          <div class="d-flex flex-wrap gap-2 mb-4 align-center">
            <VSelect
              v-model="categoryFilter"
              :items="Object.entries(categoryLabels).map(([value, title]) => ({ title, value }))"
              label="الفئة"
              density="compact"
              clearable
              hide-details
              class="alerts-filter-category"
            />
            <VSelect
              v-model="severityFilter"
              :items="[
                { title: 'معلومة', value: 'info' },
                { title: 'تحذير', value: 'warning' },
                { title: 'خطأ', value: 'error' },
                { title: 'حرج', value: 'critical' },
              ]"
              label="الخطورة"
              density="compact"
              clearable
              hide-details
              class="alerts-filter-severity"
            />
            <VCheckbox
              v-model="unresolvedOnly"
              label="غير محلول فقط"
              density="compact"
              hide-details
            />
            <VBtn color="primary" size="small" @click="applyFilters">
              تطبيق
            </VBtn>
          </div>

          <div class="table-responsive">
            <table class="v-table">
              <thead>
                <tr>
                  <th class="text-start">
                    التاريخ
                  </th>
                  <th class="text-start">
                    الفئة
                  </th>
                  <th class="text-start">
                    الخطورة
                  </th>
                  <th class="text-start">
                    العنوان
                  </th>
                  <th class="text-start">
                    الرسالة
                  </th>
                  <th class="text-start">
                    الحالة
                  </th>
                  <th class="text-start">
                    إجراء
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="a in alerts.data" :key="a.id">
                  <td class="text-body-2">
                    {{ new Date(a.created_at).toLocaleString('ar') }}
                  </td>
                  <td>{{ categoryLabels[a.category] || a.category }}</td>
                  <td>
                    <VChip :color="severityColor(a.severity)" size="x-small">
                      {{ a.severity }}
                    </VChip>
                  </td>
                  <td class="text-wrap alerts-cell-title">
                    {{ a.title }}
                  </td>
                  <td class="text-wrap text-medium-emphasis alerts-cell-message">
                    {{ a.message || '—' }}
                  </td>
                  <td>
                    <VChip v-if="a.resolved_at" color="success" size="x-small">
                      محلول
                    </VChip>
                    <VChip v-else color="warning" size="x-small">
                      غير محلول
                    </VChip>
                  </td>
                  <td>
                    <VBtn
                      v-if="!a.resolved_at"
                      size="x-small"
                      variant="tonal"
                      color="success"
                      @click="resolveAlert(a.id)"
                    >
                      حل
                    </VBtn>
                    <span v-else>—</span>
                  </td>
                </tr>
                <tr v-if="!alerts.data.length">
                  <td colspan="7" class="pa-0">
                    <DsEmptyState
                      compact
                      title="لا توجد تنبيهات"
                      description="لا توجد تنبيهات مطابقة للتصفية الحالية، أو لم يُنشأ أي تنبيه بعد."
                      icon="tabler-bell-off"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-if="alerts.last_page > 1" class="d-flex align-center justify-space-between flex-wrap gap-2 mt-4">
            <span class="text-body-2">عرض {{ alerts.data.length }} من {{ alerts.total }}</span>
            <div class="d-flex gap-1">
              <VBtn size="small" variant="tonal" :disabled="alerts.current_page <= 1" @click="goToPage(alerts.current_page - 1)">
                السابق
              </VBtn>
              <VBtn size="small" variant="tonal" :disabled="alerts.current_page >= alerts.last_page" @click="goToPage(alerts.current_page + 1)">
                التالي
              </VBtn>
            </div>
          </div>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>

<style scoped>
.alerts-filter-category { max-width: min(180px, 100%); width: 100%; }
.alerts-filter-severity { max-width: min(140px, 100%); width: 100%; }
.alerts-cell-title { max-width: min(220px, 80vw); overflow-wrap: break-word; }
.alerts-cell-message { max-width: min(280px, 80vw); overflow-wrap: break-word; }
</style>
