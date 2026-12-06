<script setup lang="ts">
import axios from 'axios'
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import ClientPortalCredentialsCard from '@/components/ClientPortalCredentialsCard.vue'
import { useDialog } from '@/composables/useDialog'
import { usePermission } from '@/composables/usePermission'
import { jsonInertiaFetchHeaders } from '@/utils/xsrfHeaders'
import { authUserIsSuperAdmin } from '@/utils/permissionShared'

const props = withDefaults(
  defineProps<{
    client: {
      id: number
      branch_id?: number | null
      name: string
      company: string | null
      activity_type: string | null
      email: string
      phone: string | null
      address: string | null
      website: string | null
      tax_number: string | null
      settlement_file_number?: string | null
      settlement_legal_entity?: string | null
      settlement_ats?: string | null
      settlement_period?: string | null
      settlement_work_code?: string | null
      settlement_qm?: string | null
      settlement_activity?: string | null
      settlement_client_phone?: string | null
      settlement_phone_number?: string | null
      settlement_funder_name?: string | null
      settlement_funder_address?: string | null
      settlement_mailing_address?: string | null
      settlement_declaration_signature?: string | null
      settlement_card_number?: string | null
      status: string
      notes: string | null
      follow_up_at: string | null
    }
    portal_credentials_view?: { email: string; has_password: boolean; portal_linked?: boolean } | null
    has_portal_account?: boolean
    portal_force_password_change?: boolean
    branches?: Array<{ id: number; name: string; code?: string | null }>
    branch_selection_locked?: boolean
    locked_branch_id?: number | null
  }>(),
  {},
)

const { showAlert } = useDialog()
const { hasPermission, user: authUser } = usePermission()

const form = useForm({
  branch_id: props.locked_branch_id ?? props.client.branch_id ?? null as number | null,
  name: props.client.name,
  company: props.client.company || '',
  activity_type: props.client.activity_type || '',
  email: props.client.email,
  phone: props.client.phone || '',
  address: props.client.address || '',
  website: props.client.website || '',
  tax_number: props.client.tax_number || '',
  settlement_file_number: props.client.settlement_file_number || '',
  settlement_legal_entity: props.client.settlement_legal_entity || '',
  settlement_ats: props.client.settlement_ats || '',
  settlement_period: props.client.settlement_period || '',
  settlement_work_code: props.client.settlement_work_code || '',
  settlement_qm: props.client.settlement_qm || '',
  settlement_activity: props.client.settlement_activity || '',
  settlement_client_phone: props.client.settlement_client_phone || '',
  settlement_phone_number: props.client.settlement_phone_number || '',
  settlement_funder_name: props.client.settlement_funder_name || '',
  settlement_funder_address: props.client.settlement_funder_address || '',
  settlement_mailing_address: props.client.settlement_mailing_address || '',
  settlement_declaration_signature: props.client.settlement_declaration_signature || '',
  settlement_card_number: props.client.settlement_card_number || '',
  status: props.client.status,
  notes: props.client.notes || '',
  follow_up_at: props.client.follow_up_at
    ? props.client.follow_up_at.slice(0, 16)
    : '',
  portal_force_password_change: props.portal_force_password_change ?? false,
  portal_password: '',
  portal_password_confirmation: '',
})

const canViewPortalCredentials = computed(
  () => authUserIsSuperAdmin(authUser.value) || hasPermission('clients.copy_portal_credentials'),
)

const portalCredentials = computed(() => props.portal_credentials_view ?? null)
const hasPortalAccount = computed(() => Boolean(props.has_portal_account))

const editPortalPwdRevealed = ref(false)
const editPortalPwdPlain = ref<string | null>(null)
const editPortalPwdLoading = ref(false)

async function fetchEditPortalPasswordPlain(): Promise<string | null> {
  if (editPortalPwdPlain.value)
    return editPortalPwdPlain.value
  try {
    editPortalPwdLoading.value = true
    const { data } = await axios.get<{ password?: string }>(
      `/clients/${props.client.id}/portal-password`,
      { headers: jsonInertiaFetchHeaders() },
    )
    const p = data?.password
    if (typeof p !== 'string' || p === '') {
      showAlert('لا توجد كلمة مرور محفوظة لحساب البوابة.', 'warning')
      return null
    }
    editPortalPwdPlain.value = p
    return p
  }
  catch {
    showAlert('تعذّر جلب كلمة المرور. تحقق من الصلاحية.', 'error')
    return null
  }
  finally {
    editPortalPwdLoading.value = false
  }
}

async function toggleEditPortalPasswordVisible() {
  if (editPortalPwdRevealed.value) {
    editPortalPwdRevealed.value = false
    return
  }
  const p = await fetchEditPortalPasswordPlain()
  if (p)
    editPortalPwdRevealed.value = true
}

async function copyEditPortalPassword() {
  const p = await fetchEditPortalPasswordPlain()
  if (p)
    await copyTextToClipboard('كلمة المرور', p)
}

async function copyEditPortalBoth() {
  const email = portalCredentials.value?.email ?? ''
  const p = await fetchEditPortalPasswordPlain()
  if (!p) {
    if (email)
      await copyTextToClipboard('البريد', email)
    return
  }
  await copyTextToClipboard('البريد وكلمة المرور', `البريد: ${email}\nكلمة المرور: ${p}`)
}

async function copyTextToClipboard(label: string, value: string): Promise<void> {
  const text = String(value ?? '')
  if (!text) {
    showAlert(`لا يوجد ${label} لنسخه حالياً.`, 'warning')
    return
  }

  try {
    if (navigator?.clipboard?.writeText) {
      await navigator.clipboard.writeText(text)
    }
    else {
      const ta = document.createElement('textarea')
      ta.value = text
      ta.setAttribute('readonly', '')
      ta.style.position = 'fixed'
      ta.style.opacity = '0'
      document.body.appendChild(ta)
      ta.select()
      document.execCommand('copy')
      document.body.removeChild(ta)
    }
    showAlert(`تم نسخ ${label} بنجاح.`, 'success')
  }
  catch {
    showAlert(`تعذّر نسخ ${label}. حاول النسخ يدوياً.`, 'error')
  }
}

const statusOptions = [
  { title: 'نشط', value: 'active' },
  { title: 'غير نشط', value: 'inactive' },
  { title: 'قيد المراجعة', value: 'pending' },
  { title: 'عميل محتمل', value: 'prospect' },
]

const settlementLegalEntityOptions = [
  { title: 'جمعية', value: 'جمعيه' },
  { title: 'شركة', value: 'شركه' },
  { title: 'فردي', value: 'فردي' },
]

const branchOptions = computed(() => [
  { title: 'بدون فرع', value: null as number | null },
  ...(props.branches || []).map(branch => ({
    title: branch.code ? `${branch.name} (${branch.code})` : branch.name,
    value: branch.id,
  })),
])

function submit() {
  form.put(`/clients/${props.client.id}`, {
    preserveScroll: true,
  })
}

const goBack = () => router.visit(`/clients/${props.client.id}`)
</script>

<template>
  <Head title="تعديل العميل" />

  <div class="edit-client-page" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard class="edit-client-card">
          <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2">
            <span class="text-h5">تعديل العميل</span>
            <VBtn
              variant="text"
              @click="goBack"
            >
              <VIcon
                icon="tabler-arrow-right"
                start
              />
              رجوع
            </VBtn>
          </VCardTitle>

          <VDivider />

          <VCardText>
            <VForm @submit.prevent="submit">
              <FormFeedbackSummary :inertia-form="form" />

              <VRow>
                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.name"
                    label="اسم العميل *"
                    placeholder="أدخل اسم العميل"
                    :error-messages="form.errors.name"
                  />
                </VCol>

                <VCol cols="12">
                  <VDivider class="my-2" />
                  <p class="text-subtitle-1 font-weight-medium mb-3">
                    دخول العميل للنظام
                  </p>
                </VCol>

                <VCol cols="12" md="6">
                  <AppTextField
                    :model-value="client.email"
                    label="بريد دخول العميل"
                    readonly
                    :disabled="true"
                  />
                </VCol>

                <VCol v-if="hasPortalAccount" cols="12" md="6">
                  <VSwitch
                    v-model="form.portal_force_password_change"
                    color="primary"
                    label="إجبار العميل على تغيير كلمة المرور عند أول تسجيل دخول"
                    hint="يمكنك تعطيله إذا كان العميل غيّر كلمة المرور بالفعل"
                    persistent-hint
                  />
                </VCol>

                <VCol v-if="hasPortalAccount" cols="12" md="6">
                  <AppTextField
                    v-model="form.portal_password"
                    label="تعيين كلمة مرور جديدة (اختياري)"
                    type="password"
                    autocomplete="new-password"
                    placeholder="اتركه فارغاً إن لم ترغب بالتغيير"
                    :error-messages="form.errors.portal_password"
                  />
                </VCol>

                <VCol v-if="hasPortalAccount" cols="12" md="6">
                  <AppTextField
                    v-model="form.portal_password_confirmation"
                    label="تأكيد كلمة المرور الجديدة"
                    type="password"
                    autocomplete="new-password"
                    :error-messages="form.errors.portal_password_confirmation"
                  />
                </VCol>

                <VCol v-if="hasPortalAccount && canViewPortalCredentials" cols="12">
                  <ClientPortalCredentialsCard
                    v-if="portalCredentials"
                    :email="portalCredentials.email"
                    :portal-linked="portalCredentials.portal_linked !== false"
                    :has-recoverable-password="portalCredentials.has_password"
                    :password-display="editPortalPwdRevealed && editPortalPwdPlain ? editPortalPwdPlain : '****'"
                    :loading="editPortalPwdLoading"
                    :password-revealed="Boolean(editPortalPwdRevealed && editPortalPwdPlain)"
                    visual="primary"
                    @copy-email="copyTextToClipboard('البريد', portalCredentials.email)"
                    @copy-password="copyEditPortalPassword"
                    @toggle-reveal="toggleEditPortalPasswordVisible"
                    @copy-all="copyEditPortalBoth"
                    @copy-email-only="copyTextToClipboard('البريد', portalCredentials.email)"
                  >
                    <template #intro>
                      <p>
                        كلمة المرور المعروضة **** حتى تطلب إظهارها أو نسخها؛ الإجراء يتطلب صلاحية «كشف ونسخ كلمة مرور بوابة العميل».
                      </p>
                    </template>
                  </ClientPortalCredentialsCard>
                  <VAlert
                    v-else
                    type="warning"
                    variant="tonal"
                  >
                    لا تتوفر بيانات دخول البوابة للعرض في هذه الشاشة (تحقق من بريد العميل).
                  </VAlert>
                </VCol>

                <VCol v-else-if="hasPortalAccount" cols="12">
                  <VAlert type="info" variant="tonal">
                    يوجد حساب بوابة مرتبط بهذا العميل، لكن صلاحية عرض بيانات النسخ غير متاحة لك.
                  </VAlert>
                </VCol>

                <VCol v-else cols="12">
                  <VAlert type="warning" variant="tonal">
                    لا يوجد حساب بوابة مرتبط بهذا العميل حالياً. يمكنك إنشاؤه من شاشة «إضافة عميل».
                  </VAlert>
                </VCol>

                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.company"
                    label="اسم الشركة"
                    placeholder="أدخل اسم الشركة"
                    :error-messages="form.errors.company"
                  />
                </VCol>

                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.email"
                    label="البريد الإلكتروني *"
                    type="email"
                    placeholder="example@email.com"
                    :error-messages="form.errors.email"
                  />
                </VCol>

                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.phone"
                    label="رقم الهاتف"
                    placeholder="+20 123 456 7890"
                    :error-messages="form.errors.phone"
                  />
                </VCol>

                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.activity_type"
                    label="نوع النشاط"
                    placeholder="نوع النشاط التجاري"
                    :error-messages="form.errors.activity_type"
                  />
                </VCol>

                <VCol
                  cols="12"
                  md="6"
                >
                  <AppSelect
                    v-model="form.status"
                    label="الحالة *"
                    :items="statusOptions"
                    :error-messages="form.errors.status"
                  />
                </VCol>

                <VCol
                  cols="12"
                  md="6"
                >
                  <AppSelect
                    v-model="form.branch_id"
                    label="العميل تابع لأي فرع؟"
                    placeholder="اختر الفرع التابع له العميل"
                    :items="branchOptions"
                    :disabled="props.branch_selection_locked"
                    :hint="props.branch_selection_locked ? 'مقفل حسب صلاحياتك كمدير فرع' : ''"
                    :persistent-hint="Boolean(props.branch_selection_locked)"
                    :error-messages="form.errors.branch_id"
                    clearable
                  />
                </VCol>

                <VCol
                  cols="12"
                  md="6"
                >
                  <AppDateTimePicker
                    v-model="form.follow_up_at"
                    label="موعد المتابعة (التقويم)"
                    clearable
                    :error-messages="form.errors.follow_up_at"
                  />
                  <div class="text-caption text-medium-emphasis mt-1">
                    يظهر في التقويم الموحد للفريق كحدث CRM.
                  </div>
                </VCol>

                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.website"
                    label="الموقع الإلكتروني"
                    placeholder="example.com أو https://example.com"
                    :error-messages="form.errors.website"
                  />
                </VCol>

                <VCol
                  cols="12"
                  md="6"
                >
                  <AppTextField
                    v-model="form.tax_number"
                    label="الرقم الضريبي"
                    placeholder="الرقم الضريبي"
                    :error-messages="form.errors.tax_number"
                  />
                </VCol>

                <VCol cols="12">
                  <AppTextarea
                    v-model="form.address"
                    label="العنوان"
                    placeholder="أدخل العنوان الكامل"
                    rows="3"
                    :error-messages="form.errors.address"
                  />
                </VCol>

                <VCol cols="12">
                  <VDivider class="my-2" />
                  <p class="text-subtitle-1 font-weight-medium mb-3">
                    بيانات التسوية
                  </p>
                </VCol>

                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.settlement_file_number"
                    label="رقم ملف التسوية"
                    placeholder="اتركه فارغاً للترقيم التلقائي حسب إعداد النظام"
                    hint="مع بيانات تسوية أخرى ورقم فارغ: يُنشأ رقم مثل 2026-0001 وفق إعداد الفروع"
                    persistent-hint
                    :error-messages="form.errors.settlement_file_number"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.settlement_legal_entity"
                    label="الكيان القانوني"
                    placeholder="اختر الكيان القانوني"
                    :items="settlementLegalEntityOptions"
                    item-title="title"
                    item-value="value"
                    clearable
                    :error-messages="form.errors.settlement_legal_entity"
                  />
                </VCol>
                <VCol cols="12" md="4">
                  <AppTextField v-model="form.settlement_ats" label="معرّف ATS (النظام)" :error-messages="form.errors.settlement_ats" />
                </VCol>
                <VCol cols="12" md="4">
                  <AppTextField v-model="form.settlement_period" label="الفترة" :error-messages="form.errors.settlement_period" />
                </VCol>
                <VCol cols="12" md="4">
                  <AppTextField v-model="form.settlement_work_code" label="كود العمل" :error-messages="form.errors.settlement_work_code" />
                </VCol>
                <VCol cols="12" md="4">
                  <AppTextField v-model="form.settlement_qm" label="معرّف QM (الجودة)" :error-messages="form.errors.settlement_qm" />
                </VCol>
                <VCol cols="12" md="4">
                  <AppTextField v-model="form.settlement_activity" label="نشاط التسوية" :error-messages="form.errors.settlement_activity" />
                </VCol>
                <VCol cols="12" md="4">
                  <AppTextField v-model="form.settlement_client_phone" label="هاتف العميل (تسوية)" :error-messages="form.errors.settlement_client_phone" />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField v-model="form.settlement_phone_number" label="رقم الهاتف (تسوية)" :error-messages="form.errors.settlement_phone_number" />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField v-model="form.settlement_funder_name" label="اسم الممول" :error-messages="form.errors.settlement_funder_name" />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField v-model="form.settlement_declaration_signature" label="توقيع الإقرار" :error-messages="form.errors.settlement_declaration_signature" />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField v-model="form.settlement_card_number" label="رقم البطاقة" :error-messages="form.errors.settlement_card_number" />
                </VCol>
                <VCol cols="12">
                  <AppTextarea v-model="form.settlement_funder_address" label="عنوان الممول" rows="2" :error-messages="form.errors.settlement_funder_address" />
                </VCol>
                <VCol cols="12">
                  <AppTextarea v-model="form.settlement_mailing_address" label="عنوان المراسلات" rows="2" :error-messages="form.errors.settlement_mailing_address" />
                </VCol>

                <VCol id="admin-notes-section" cols="12">
                  <AppTextarea
                    v-model="form.notes"
                    label="ملاحظات إدارية"
                    placeholder="سجل داخلي للفريق (متابعة، تفضيلات، تحذيرات…) — لا يظهر للعميل"
                    rows="5"
                    :error-messages="form.errors.notes"
                  />
                </VCol>

                <VCol cols="12">
                  <div class="d-flex flex-wrap gap-4">
                    <VBtn
                      type="submit"
                      color="primary"
                      :loading="form.processing"
                      prepend-icon="tabler-device-floppy"
                    >
                      حفظ التغييرات
                    </VBtn>
                    <VBtn
                      variant="tonal"
                      color="secondary"
                      @click="goBack"
                    >
                      إلغاء
                    </VBtn>
                  </div>
                </VCol>
              </VRow>
            </VForm>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped lang="scss">
.edit-client-card {
  border-radius: 16px;
}
</style>
