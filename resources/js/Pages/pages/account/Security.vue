<script lang="ts" setup>
import { Head, Link } from '@inertiajs/vue3'
import { route } from 'ziggy-js'

defineProps<{
  events: Array<{
    id: number
    event_type: string
    event_label: string
    ip_address: string | null
    device_label: string | null
    location_summary: string | null
    session_id: string | null
    is_current_session: boolean
    meta: Record<string, unknown> | null
    created_at: string | null
    created_at_human: string | null
  }>
  currentSessionId: string
  geoEnabled: boolean
  tips: string[]
}>()

function typeChipColor(type: string) {
  switch (type) {
    case 'login':
      return 'success'
    case 'logout':
      return 'secondary'
    case 'password_changed':
    case 'password_reset':
      return 'warning'
    case 'login_failed':
      return 'error'
    default:
      return 'primary'
  }
}
</script>

<template>
  <Head title="نشاط الأمان" />
  <div class="account-security-page" dir="rtl">
    <VRow>
      <VCol cols="12">
        <div class="d-flex flex-wrap align-center justify-space-between gap-3 mb-4">
          <div>
            <h1 class="text-h4 font-weight-bold mb-1">
              نشاط الأمان
            </h1>
            <p class="text-body-2 text-medium-emphasis mb-0">
              سجل تسجيل الدخول والخروج، الجهاز، العنوان، ووقت تغيير كلمة المرور — خاص بحسابك فقط.
            </p>
          </div>
          <Link :href="route('account.settings')" class="text-decoration-none">
            <VBtn
              variant="tonal"
              color="primary"
              prepend-icon="tabler-settings"
            >
              إعدادات الحساب
            </VBtn>
          </Link>
        </div>

        <VAlert
          v-for="(tip, i) in tips"
          :key="i"
          type="info"
          variant="tonal"
          density="compact"
          class="mb-3"
          border="start"
        >
          {{ tip }}
        </VAlert>

        <VAlert
          v-if="!geoEnabled"
          type="warning"
          variant="tonal"
          density="compact"
          class="mb-4"
          border="start"
        >
          استعلام الموقع التقريبي معطّل على الخادم؛ سيظهر عنوان IP والجهاز فقط.
        </VAlert>

        <VCard>
          <VCardTitle class="d-flex align-center gap-2">
            <VIcon icon="tabler-shield-lock" size="26" />
            السجل الزمني
          </VCardTitle>
          <VCardText class="pt-0">
            <VTable v-if="events.length" class="security-table text-no-wrap">
              <thead>
                <tr>
                  <th>الوقت</th>
                  <th>الحدث</th>
                  <th>الجهاز</th>
                  <th>IP</th>
                  <th>الموقع (تقريبي)</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                <tr v-for="ev in events" :key="ev.id">
                  <td class="text-body-2">
                    {{ ev.created_at_human || '—' }}
                  </td>
                  <td>
                    <div class="d-flex flex-wrap align-center gap-2">
                      <VChip
                        :color="typeChipColor(ev.event_type)"
                        size="small"
                        variant="flat"
                        label
                      >
                        {{ ev.event_label }}
                      </VChip>
                      <span
                        v-if="ev.event_type === 'login_failed' && ev.meta?.email"
                        class="text-caption text-medium-emphasis"
                        dir="ltr"
                      >{{ ev.meta.email }}</span>
                    </div>
                  </td>
                  <td class="text-body-2" style="max-width: 220px; white-space: normal;">
                    {{ ev.device_label || '—' }}
                  </td>
                  <td class="text-body-2" dir="ltr">
                    {{ ev.ip_address || '—' }}
                  </td>
                  <td class="text-body-2" style="max-width: 200px; white-space: normal;">
                    {{ ev.location_summary || '—' }}
                  </td>
                  <td>
                    <VChip
                      v-if="ev.is_current_session"
                      color="primary"
                      size="x-small"
                      variant="outlined"
                    >
                      جلستك الحالية
                    </VChip>
                  </td>
                </tr>
              </tbody>
            </VTable>
            <p v-else class="text-body-1 text-medium-emphasis py-8 text-center mb-0">
              لا يوجد سجل بعد. بعد تسجيل الدخول أو الخروج سيظهر النشاط هنا.
            </p>
          </VCardText>
        </VCard>

        <p class="text-caption text-medium-emphasis mt-4 mb-0">
          معرّف الجلسة الحالية (للدعم الفني عند الحاجة):
          <code class="security-session-code" dir="ltr">{{ currentSessionId }}</code>
        </p>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
.account-security-page {
  padding: 1rem 0;
}

.security-table :deep(th),
.security-table :deep(td) {
  vertical-align: top;
}

.security-session-code {
  font-size: 0.75rem;
  word-break: break-word;
  overflow-wrap: anywhere;
  user-select: all;
}
</style>
