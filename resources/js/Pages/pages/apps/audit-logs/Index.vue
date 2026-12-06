<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { formatDate } from '@/utils/date'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  logs: {
    data: Array<{
      id: number
      model_type: string
      model_id: number
      action: string
      description: string | null
      user_id: number | null
      user?: { id: number; name: string; email: string } | null
      created_at: string
      ip_address: string | null
    }>
    current_page: number
    last_page: number
    per_page: number
    total: number
    links: any[]
  }
  filters: { action?: string; model_type?: string; user_id?: string }
}>()

const actionFilter = ref(props.filters?.action || '')
const modelTypeFilter = ref(props.filters?.model_type || '')

const actionLabels: Record<string, string> = {
  login: 'تسجيل دخول',
  login_failed: 'فشل تسجيل الدخول',
  logout: 'تسجيل خروج',
  role_assigned: 'تعيين دور',
  role_removed: 'إزالة دور',
  created: 'إنشاء',
  updated: 'تحديث',
  deleted: 'حذف',
}

function applyFilters() {
  router.get('/audit-logs', {
    action: actionFilter.value || undefined,
    model_type: modelTypeFilter.value || undefined,
    page: 1,
  }, { preserveState: true })
}

function goToPage(page: number) {
  if (page < 1 || page > props.logs.last_page)
    return
  router.get('/audit-logs', {
    action: actionFilter.value || undefined,
    model_type: modelTypeFilter.value || undefined,
    page,
    per_page: props.logs.per_page,
  }, { preserveState: true })
}

const actionOptions = computed(() => {
  const known = Object.entries(actionLabels).map(([value, title]) => ({ title, value }))
  return [{ title: 'الكل', value: '' }, ...known]
})

const hasAuditFilters = computed(() => !!(actionFilter.value || modelTypeFilter.value))

const emptyAuditDescription = computed(() =>
  hasAuditFilters.value
    ? 'لا سجلات تطابق الإجراء أو نوع السجل المحدد. جرّب مسح المرشحات أو توسيع المعايير.'
    : 'لا سجلات تدقيق في هذا العرض بعد.',
)

function resetAuditFilters() {
  actionFilter.value = ''
  modelTypeFilter.value = ''
  applyFilters()
}
</script>

<template>
  <Head title="سجل التدقيق" />
  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center flex-wrap gap-2">
          <VBtn
            href="/permissions"
            variant="text"
            icon="tabler-arrow-right"
            size="small"
          />
          <span>سجل التدقيق</span>
        </VCardTitle>
        <VCardText>
          <div class="d-flex flex-wrap gap-2 mb-4">
            <VSelect
              v-model="actionFilter"
              :items="actionOptions"
              label="الإجراء"
              density="compact"
              class="audit-log-filter-action"
              hide-details
            />
            <VTextField
              v-model="modelTypeFilter"
              label="نوع السجل"
              density="compact"
              placeholder="مثال: auth, user"
              class="audit-log-filter-model"
              hide-details
              clearable
            />
            <VBtn color="primary" size="small" @click="applyFilters">
              تطبيق
            </VBtn>
            <VBtn
              v-if="hasAuditFilters"
              variant="tonal"
              color="secondary"
              size="small"
              @click="resetAuditFilters"
            >
              مسح المرشحات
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
                    المستخدم
                  </th>
                  <th class="text-start">
                    الإجراء
                  </th>
                  <th class="text-start">
                    نوع السجل
                  </th>
                  <th class="text-start">
                    الوصف
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="log in logs.data" :key="log.id">
                  <td>{{ formatDate(log.created_at) }}</td>
                  <td>
                    <span v-if="log.user">{{ log.user.name }}</span>
                    <span v-else class="text-disabled">—</span>
                  </td>
                  <td>
                    <VChip size="x-small" color="primary" variant="tonal">
                      {{ actionLabels[log.action] || log.action }}
                    </VChip>
                  </td>
                  <td class="text-medium-emphasis">
                    {{ log.model_type }}
                  </td>
                  <td class="text-wrap audit-log-desc-cell">
                    {{ log.description || '—' }}
                  </td>
                </tr>
                <tr v-if="!logs.data.length">
                  <td colspan="5" class="pa-0">
                    <DsEmptyState
                      compact
                      title="لا سجلات تدقيق"
                      :description="emptyAuditDescription"
                      icon="tabler-file-search"
                    >
                      <VBtn
                        v-if="hasAuditFilters"
                        variant="tonal"
                        color="secondary"
                        size="small"
                        @click="resetAuditFilters"
                      >
                        مسح المرشحات
                      </VBtn>
                    </DsEmptyState>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-if="logs.last_page > 1" class="d-flex align-center justify-space-between flex-wrap gap-2 mt-4">
            <span class="text-body-2">
              عرض {{ logs.data.length }} من {{ logs.total }}
            </span>
            <div class="d-flex gap-1">
              <VBtn
                size="small"
                variant="tonal"
                :disabled="logs.current_page <= 1"
                @click="goToPage(logs.current_page - 1)"
              >
                السابق
              </VBtn>
              <VBtn
                size="small"
                variant="tonal"
                :disabled="logs.current_page >= logs.last_page"
                @click="goToPage(logs.current_page + 1)"
              >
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
.audit-log-filter-action { max-width: min(200px, 100%); width: 100%; }
.audit-log-filter-model { max-width: min(220px, 100%); width: 100%; }
.audit-log-desc-cell { max-width: min(320px, 80vw); overflow-wrap: break-word; }
</style>
