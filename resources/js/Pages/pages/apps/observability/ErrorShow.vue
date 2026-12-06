<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { formatDateTime } from '@/utils/date'
import { useDialog } from '@/composables/useDialog'

const props = defineProps<{
  error: {
    id: number
    error_type: string
    severity: string
    message: string
    stack_trace: string | null
    route: string | null
    method: string | null
    request_data: Record<string, unknown> | null
    ip_address: string | null
    user_agent: string | null
    resolved: boolean
    resolved_at: string | null
    created_at: string
    user?: { id: number; name: string; email: string } | null
    resolved_by_user?: { id: number; name: string; email: string } | null
  }
}>()

const { showConfirm } = useDialog()

async function resolve() {
  const ok = await showConfirm({
    title: 'تأكيد حل الخطأ',
    message: 'هل أنت متأكد من حل هذا الخطأ؟',
    confirmText: 'نعم، حل الخطأ',
    variant: 'primary',
  })
  if (ok)
    router.post(`/observability/errors/${props.error.id}/resolve`)
}
</script>

<template>
  <Head :title="`خطأ #${error.id} — Observability`" />
  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center flex-wrap gap-2">
          <VBtn icon variant="text" href="/observability/errors" class="me-2">
            <VIcon icon="tabler-arrow-right" />
          </VBtn>
          <span>تفاصيل الخطأ #{{ error.id }}</span>
          <VChip v-if="error.resolved" color="success" size="small">
            محلول
          </VChip>
          <VSpacer />
          <VBtn v-if="!error.resolved" color="primary" size="small" @click="resolve">
            حل الخطأ
          </VBtn>
        </VCardTitle>
        <VCardText>
          <VTable density="compact" class="mb-4">
            <tbody>
              <tr>
                <td class="text-medium-emphasis col-label-140">
                  النوع
                </td><td>{{ error.error_type }}</td>
              </tr>
              <tr>
                <td class="text-medium-emphasis">
                  الخطورة
                </td><td>{{ error.severity }}</td>
              </tr>
              <tr>
                <td class="text-medium-emphasis">
                  الرسالة
                </td><td class="text-wrap">
                  {{ error.message }}
                </td>
              </tr>
              <tr>
                <td class="text-medium-emphasis">
                  المسار
                </td><td>{{ error.route ?? '—' }}</td>
              </tr>
              <tr>
                <td class="text-medium-emphasis">
                  الطريقة
                </td><td>{{ error.method ?? '—' }}</td>
              </tr>
              <tr>
                <td class="text-medium-emphasis">
                  المستخدم
                </td><td>{{ error.user?.name ?? '—' }}</td>
              </tr>
              <tr>
                <td class="text-medium-emphasis">
                  IP
                </td><td>{{ error.ip_address ?? '—' }}</td>
              </tr>
              <tr>
                <td class="text-medium-emphasis">
                  الوقت
                </td><td>{{ formatDateTime(error.created_at) }}</td>
              </tr>
              <tr v-if="error.resolved">
                <td class="text-medium-emphasis">
                  حل بواسطة
                </td><td>{{ error.resolved_by_user?.name ?? '—' }} — {{ error.resolved_at ? formatDateTime(error.resolved_at) : '' }}</td>
              </tr>
            </tbody>
          </VTable>
          <VExpansionPanels v-if="error.stack_trace" class="mb-3">
            <VExpansionPanel>
              <VExpansionPanelTitle>Stack trace</VExpansionPanelTitle>
              <VExpansionPanelText>
                <pre class="text-caption pa-2 bg-surface-variant rounded overflow-auto">{{ error.stack_trace }}</pre>
              </VExpansionPanelText>
            </VExpansionPanel>
          </VExpansionPanels>
          <VExpansionPanels v-if="error.request_data && Object.keys(error.request_data).length">
            <VExpansionPanel>
              <VExpansionPanelTitle>بيانات الطلب</VExpansionPanelTitle>
              <VExpansionPanelText>
                <pre class="text-caption pa-2 bg-surface-variant rounded overflow-auto">{{ JSON.stringify(error.request_data, null, 2) }}</pre>
              </VExpansionPanelText>
            </VExpansionPanel>
          </VExpansionPanels>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>
