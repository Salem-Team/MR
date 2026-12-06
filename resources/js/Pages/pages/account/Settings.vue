<script lang="ts" setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { route } from 'ziggy-js'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  user: {
    id: number
    name: string
    email: string
  }
  securityPreview: {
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
  }
}>()

const page = usePage()
const flashErrors = computed(() => (page.props.flash as { errors?: Record<string, string[]> })?.errors ?? {})

const isCurrentPasswordVisible = ref(false)
const isNewPasswordVisible = ref(false)
const isConfirmPasswordVisible = ref(false)

const passwordForm = useForm({
  current_password: '',
  password: '',
  password_confirmation: '',
})

const passwordRequirements = [
  '8 أحرف على الأقل',
  'حرف صغير واحد على الأقل',
  'رقم أو رمز واحد على الأقل',
]

function submitPassword() {
  passwordForm.put('/user/password', {
    preserveScroll: true,
    onSuccess: () => passwordForm.reset(),
  })
}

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
  <Head title="إعدادات الحساب والأمان" />
  <div class="account-settings-page" dir="rtl">
    <VRow>
      <VCol cols="12">
        <p class="text-h5 font-weight-bold mb-1">
          إعدادات الحساب والأمان
        </p>
        <p class="text-body-2 text-medium-emphasis mb-6">
          مراجعة نشاط تسجيل الدخول والخروج، الجهاز، والموقع التقريبي، وتغيير كلمة المرور.
        </p>

        <!-- الأمان -->
        <VCard class="mb-6 security-card">
          <VCardTitle class="d-flex flex-wrap align-center justify-space-between gap-3 pb-2">
            <span class="d-flex align-center gap-2">
              <VIcon icon="tabler-shield-lock" size="28" color="primary" />
              الأمان ونشاط الحساب
            </span>
            <Link :href="route('account.security')" class="text-decoration-none">
              <VBtn color="primary" variant="tonal" size="small" prepend-icon="tabler-list-details">
                السجل الكامل
              </VBtn>
            </Link>
          </VCardTitle>
          <VCardText class="pt-0">
            <VAlert
              v-for="(tip, i) in securityPreview.tips"
              :key="i"
              type="info"
              variant="tonal"
              density="compact"
              class="mb-2"
              border="start"
            >
              {{ tip }}
            </VAlert>
            <VAlert
              v-if="!securityPreview.geoEnabled"
              type="warning"
              variant="tonal"
              density="compact"
              class="mb-4"
              border="start"
            >
              استعلام الموقع التقريبي معطّل على الخادم؛ يُعرض عنوان IP والجهاز فقط.
            </VAlert>

            <VTable v-if="securityPreview.events.length" class="security-preview-table text-no-wrap">
              <thead>
                <tr>
                  <th>الوقت</th>
                  <th>الحدث</th>
                  <th>الجهاز</th>
                  <th>IP</th>
                  <th>الموقع</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                <tr v-for="ev in securityPreview.events" :key="ev.id">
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
                  <td class="text-body-2" style="max-width: 200px; white-space: normal;">
                    {{ ev.device_label || '—' }}
                  </td>
                  <td class="text-body-2" dir="ltr">
                    {{ ev.ip_address || '—' }}
                  </td>
                  <td class="text-body-2" style="max-width: 160px; white-space: normal;">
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
            <DsEmptyState
              v-else
              compact
              class="py-4"
              title="لا سجل أمان بعد"
              description="سيظهر هنا نشاط تسجيل الدخول والخروج وتغيير كلمة المرور بعد حدوثه."
              icon="tabler-shield-check"
            />

            <p class="text-caption text-medium-emphasis mt-4 mb-0">
              معرّف الجلسة الحالية (للدعم):
              <code class="session-code" dir="ltr">{{ securityPreview.currentSessionId }}</code>
            </p>
          </VCardText>
        </VCard>

        <!-- كلمة المرور -->
        <VCard class="mb-6">
          <VCardTitle class="text-h5 d-flex align-center gap-2">
            <VIcon icon="tabler-lock" size="28" />
            تغيير كلمة المرور
          </VCardTitle>
          <VCardText class="pt-0">
            <VForm @submit.prevent="submitPassword">
              <FormFeedbackSummary
                title="تعذر تحديث كلمة المرور:"
                :inertia-form="passwordForm"
              />
              <VRow>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="passwordForm.current_password"
                    :type="isCurrentPasswordVisible ? 'text' : 'password'"
                    :append-inner-icon="isCurrentPasswordVisible ? 'tabler-eye-off' : 'tabler-eye'"
                    :error-messages="passwordForm.errors.current_password || flashErrors.current_password"
                    label="كلمة المرور الحالية"
                    autocomplete="current-password"
                    placeholder="············"
                    density="comfortable"
                    @click:append-inner="isCurrentPasswordVisible = !isCurrentPasswordVisible"
                  />
                </VCol>
              </VRow>
              <VRow>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="passwordForm.password"
                    :type="isNewPasswordVisible ? 'text' : 'password'"
                    :append-inner-icon="isNewPasswordVisible ? 'tabler-eye-off' : 'tabler-eye'"
                    :error-messages="passwordForm.errors.password || flashErrors.password"
                    label="كلمة المرور الجديدة"
                    autocomplete="new-password"
                    placeholder="············"
                    density="comfortable"
                    @click:append-inner="isNewPasswordVisible = !isNewPasswordVisible"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="passwordForm.password_confirmation"
                    :type="isConfirmPasswordVisible ? 'text' : 'password'"
                    :append-inner-icon="isConfirmPasswordVisible ? 'tabler-eye-off' : 'tabler-eye'"
                    :error-messages="passwordForm.errors.password_confirmation || flashErrors.password_confirmation"
                    label="تأكيد كلمة المرور الجديدة"
                    autocomplete="new-password"
                    placeholder="············"
                    density="comfortable"
                    @click:append-inner="isConfirmPasswordVisible = !isConfirmPasswordVisible"
                  />
                </VCol>
              </VRow>
              <VCardText class="px-0 pt-2">
                <h6 class="text-subtitle-1 text-medium-emphasis mb-3">
                  متطلبات كلمة المرور:
                </h6>
                <VList class="card-list">
                  <VListItem
                    v-for="item in passwordRequirements"
                    :key="item"
                    :title="item"
                    class="text-medium-emphasis"
                  >
                    <template #prepend>
                      <VIcon size="10" icon="tabler-circle-filled" />
                    </template>
                  </VListItem>
                </VList>
              </VCardText>
              <VCardText class="d-flex flex-wrap gap-3 px-0">
                <VBtn
                  type="submit"
                  color="primary"
                  :loading="passwordForm.processing"
                  :disabled="passwordForm.processing"
                >
                  حفظ التغييرات
                </VBtn>
                <VBtn
                  type="button"
                  variant="tonal"
                  color="secondary"
                  :disabled="passwordForm.processing"
                  @click="passwordForm.reset()"
                >
                  إلغاء
                </VBtn>
              </VCardText>
            </VForm>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style lang="scss" scoped>
.account-settings-page {
  max-width: 100%;
  min-width: 0;
}

.card-list {
  --v-card-list-gap: 12px;
}

.security-card {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  border-radius: 14px;
}

.security-preview-table :deep(th),
.security-preview-table :deep(td) {
  vertical-align: top;
}

.session-code {
  font-size: 0.75rem;
  word-break: break-word;
  overflow-wrap: anywhere;
  user-select: all;
}
</style>
