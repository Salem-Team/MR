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
      email: string | null
      phone: string | null
      address: string | null
      website: string | null
      whatsapp?: string | null
      facebook?: string | null
      instagram?: string | null
      tax_number: string | null
      status: string
      notes: string | null
      unit_type: string | null
      unit_location: string | null
      unit_finishing: string | null
      unit_area: string | null
      project_names?: string[] | null
      follow_up_at: string | null
      lead_status_id?: number | null
      lead_sub_status_id?: number | null
      loss_reason?: string | null
      source?: string | null
      priority?: string | null
      assigned_to?: number | null
    }
    lead_statuses?: Array<{ id: number; name: string; label: string; key?: string; sub_statuses?: Array<{ id: number; name: string }> }>
    sales_users?: Array<{ id: number; name: string }>
    crm_options?: Record<'lead_source' | 'loss_reason' | 'priority' | 'area' | 'unit_type' | 'unit_finishing', string[]>
    portal_credentials_view?: { email: string; has_password: boolean; portal_linked?: boolean } | null
    has_portal_account?: boolean
    portal_force_password_change?: boolean
    branches?: Array<{ id: number; name: string; code?: string | null }>
    branch_selection_locked?: boolean
    locked_branch_id?: number | null
  }>(),
  {},
)

// القيمة المخزنة 'حملة' تُعرض «حملات إعلانية»؛ وقيمة العميل الحالية تبقى قابلة للاختيار حتى لو عُطلت
const optionItems = (names: string[] = [], current?: string | null) =>
  [...new Set([...names, ...(current ? [current] : [])])].map(v => ({ title: v === 'حملة' ? 'حملات إعلانية' : v, value: v }))
const sourceOptions = optionItems(props.crm_options?.lead_source, props.client.source)
const priorityOptions = optionItems(props.crm_options?.priority, props.client.priority)
const locationOptions = optionItems(props.crm_options?.area, props.client.unit_location)

const { showAlert } = useDialog()
const { hasPermission, user: authUser } = usePermission()

const isLostStage = computed(() => props.lead_statuses?.find(s => s.id === form.lead_status_id)?.key === 'lost')

const form = useForm({
  branch_id: props.locked_branch_id ?? props.client.branch_id ?? null as number | null,
  name: props.client.name,
  company: props.client.company || '',
  activity_type: props.client.activity_type || '',
  email: props.client.email,
  phone: props.client.phone || '',
  address: props.client.address || '',
  website: props.client.website || '',
  whatsapp: props.client.whatsapp || '',
  facebook: props.client.facebook || '',
  instagram: props.client.instagram || '',
  tax_number: props.client.tax_number || '',
  status: props.client.status,
  notes: props.client.notes || '',
  unit_type: props.client.unit_type || '',
  unit_location: props.client.unit_location || '',
  unit_finishing: props.client.unit_finishing || '',
  unit_area: props.client.unit_area || '',
  project_names: (props.client.project_names || []) as string[],
  lead_status_id: props.client.lead_status_id ?? null,
  lead_sub_status_id: props.client.lead_sub_status_id ?? null,
  loss_reason: props.client.loss_reason ?? '',
  source: props.client.source ?? null,
  priority: props.client.priority ?? null,
  assigned_to: props.client.assigned_to ?? null,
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
      `/leads/${props.client.id}/portal-password`,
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

const branchOptions = computed(() => [
  { title: 'بدون فرع', value: null as number | null },
  ...(props.branches || []).map(branch => ({
    title: branch.code ? `${branch.name} (${branch.code})` : branch.name,
    value: branch.id,
  })),
])

const subStatuses = computed(() => props.lead_statuses?.find(s => s.id === form.lead_status_id)?.sub_statuses ?? [])
watch(() => form.lead_status_id, () => { form.lead_sub_status_id = null })

function submit() {
  form.put(`/leads/${props.client.id}`, {
    preserveScroll: true,
  })
}

const goBack = () => router.visit(`/leads/${props.client.id}`)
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
                  <AppSelect
                    v-model="form.lead_status_id"
                    label="مرحلة المتابعة"
                    :items="props.lead_statuses"
                    item-title="label"
                    item-value="id"
                    clearable
                    :error-messages="form.errors.lead_status_id"
                  />
                </VCol>
                <VCol v-if="subStatuses.length" cols="12" md="6">
                  <AppSelect
                    v-model="form.lead_sub_status_id"
                    label="الحالة الفرعية (اختياري)"
                    :items="subStatuses"
                    item-title="name"
                    item-value="id"
                    clearable
                    :error-messages="form.errors.lead_sub_status_id"
                  />
                </VCol>
                <VCol v-if="isLostStage" cols="12">
                  <AppCombobox
                    v-model="form.loss_reason"
                    label="سبب الخسارة"
                    :items="props.crm_options?.loss_reason ?? []"
                    placeholder="اختر سببًا أو اكتبه"
                    clearable
                    :error-messages="form.errors.loss_reason"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.source"
                    label="المصدر"
                    :items="sourceOptions"
                    clearable
                    :error-messages="form.errors.source"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.priority"
                    label="الأولوية"
                    :items="priorityOptions"
                    clearable
                    :error-messages="form.errors.priority"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.assigned_to"
                    label="مسؤول المبيعات"
                    :items="props.sales_users"
                    item-title="name"
                    item-value="id"
                    clearable
                    :error-messages="form.errors.assigned_to"
                  />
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
                    label="البريد الإلكتروني"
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
                    type="tel"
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
                <VCol cols="12" md="6">
                  <AppCombobox
                    v-model="form.unit_type"
                    label="نوع الوحدة"
                    :items="props.crm_options?.unit_type ?? []"
                    clearable
                    :error-messages="form.errors.unit_type"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppCombobox
                    v-model="form.unit_location"
                    label="مكان الوحدة"
                    :items="locationOptions"
                    item-title="title"
                    item-value="value"
                    clearable
                    :error-messages="form.errors.unit_location"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppCombobox
                    v-model="form.unit_finishing"
                    label="حالة الوحدة"
                    :items="props.crm_options?.unit_finishing ?? []"
                    clearable
                    :error-messages="form.errors.unit_finishing"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.unit_area"
                    label="مساحة الوحدة"
                    :error-messages="form.errors.unit_area"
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
                  <AppCombobox
                    v-model="form.project_names"
                    label="المشاريع التابعة للعميل"
                    placeholder="اكتب اسم المشروع واضغط Enter"
                    multiple
                    chips
                    closable-chips
                    clearable
                    hide-no-data
                    :error-messages="form.errors.project_names"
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
                <VCol cols="12" md="4">
                  <AppTextField
                    v-model="form.whatsapp"
                    type="tel"
                    label="واتساب"
                    placeholder="01012345678"
                    :error-messages="form.errors.whatsapp"
                  />
                </VCol>
                <VCol cols="12" md="4">
                  <AppTextField
                    v-model="form.facebook"
                    label="فيسبوك"
                    placeholder="facebook.com/page"
                    :error-messages="form.errors.facebook"
                  />
                </VCol>
                <VCol cols="12" md="4">
                  <AppTextField
                    v-model="form.instagram"
                    label="إنستغرام"
                    placeholder="instagram.com/account"
                    :error-messages="form.errors.instagram"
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

                <VCol id="admin-notes-section" cols="12">
                  <AppTextarea
                    v-model="form.notes"
                    label="الملاحظات"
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
