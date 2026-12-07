<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { nextTick, watch } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import FormFieldInlineErrors from '@/components/FormFieldInlineErrors.vue'

import { usePermission } from '@/composables/usePermission'

const props = withDefaults(defineProps<{
  branches?: Array<{ id: number; name: string; code?: string | null }>
  lead_statuses?: Array<{ id: number; name: string; label: string; is_default?: boolean; key?: string; sub_statuses?: Array<{ id: number; name: string }> }>
  sales_users?: Array<{ id: number; name: string }>
  crm_options?: Record<'lead_source' | 'loss_reason' | 'priority', string[]>
  branch_selection_locked?: boolean
  locked_branch_id?: number | null
}>(), {
  branches: () => [],
  lead_statuses: () => [],
  sales_users: () => [],
  branch_selection_locked: false,
  locked_branch_id: null,
})

const { hasPermission } = usePermission()

const isLostStage = computed(() => props.lead_statuses?.find(s => s.id === form.lead_status_id)?.key === 'lost')

const form = useForm({
  branch_id: props.locked_branch_id ?? props.branches[0]?.id ?? null as number | null,
  project_names: [] as string[],
  name: '',
  company: '',
  activity_type: '',
  email: '',
  phone: '',
  address: '',
  website: '',
  whatsapp: '',
  facebook: '',
  instagram: '',
  tax_number: '',
  status: 'active',
  notes: '',
  follow_up_at: '',
  lead_status_id: props.lead_statuses.find(s => s.is_default)?.id ?? null as number | null,
  lead_sub_status_id: null as number | null,
  loss_reason: '',
  source: null as string | null,
  priority: null as string | null,
  assigned_to: null as number | null,
  create_portal_account: false,
  portal_force_password_change: true,
  portal_password: '',
  portal_password_confirmation: '',
})

const subStatuses = computed(() => props.lead_statuses?.find(s => s.id === form.lead_status_id)?.sub_statuses ?? [])
watch(() => form.lead_status_id, () => { form.lead_sub_status_id = null })

const portalEnabled = computed({
  get: () => form.create_portal_account,
  set: (v: boolean) => {
    form.create_portal_account = v
  },
})

watch(portalEnabled, (on) => {
  if (!on) {
    form.portal_force_password_change = true
    form.portal_password = ''
    form.portal_password_confirmation = ''
  }
})

// القيمة المخزنة 'حملة' تُعرض «حملات إعلانية»؛ وقيمة العميل الحالية تبقى قابلة للاختيار حتى لو عُطلت
const optionItems = (names: string[] = [], current?: string | null) =>
  [...new Set([...names, ...(current ? [current] : [])])].map(v => ({ title: v === 'حملة' ? 'حملات إعلانية' : v, value: v }))
const sourceOptions = optionItems(props.crm_options?.lead_source)
const priorityOptions = optionItems(props.crm_options?.priority)

const statusOptions = [
  { title: 'نشط', value: 'active' },
  { title: 'غير نشط', value: 'inactive' },
  { title: 'قيد المراجعة', value: 'pending' },
  { title: 'عميل محتمل', value: 'prospect' },
]

const branchOptions = computed(() => props.branches.map(branch => ({
    title: branch.code ? `${branch.name} (${branch.code})` : branch.name,
    value: branch.id,
  })))

function submit() {
  form.post('/clients', {
    preserveScroll: true,
    onSuccess: () => {
      form.reset()
    },
    onError: () => {
      nextTick(() => {
        const el = document.querySelector('.form-field-inline-errors')
        el?.scrollIntoView({ behavior: 'smooth', block: 'center' })
      })
    },
  })
}

const goBack = () => router.visit('/clients')
</script>

<template>
  <Head title="إضافة عميل جديد" />

  <div class="form-page-layout" dir="rtl">
    <div class="page-header-wrapper">
      <VCard class="page-header hero-card" variant="flat">
        <VCardText class="pa-5 pa-sm-6 pa-md-8">
          <div class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between gap-4">
            <div class="d-flex align-center gap-4">
              <div class="header-icon-box">
                <VIcon icon="tabler-user-plus" size="28" color="white" />
              </div>
              <div class="min-width-0">
                <h1 class="text-h4 text-sm-h3 font-weight-bold mb-1 mb-sm-2 text-white">
                  إضافة عميل جديد
                </h1>
                <p class="text-body-2 text-sm-body-1 mb-0 text-white opacity-90">
                  بيانات العميل، واختيارياً تفعيل دخوله للبوابة بنفس البريد ودور «عميل» (صلاحيات ثابتة من إعداد الدور وقابلة للتعديل من الأدوار).
                </p>
              </div>
            </div>
            <VBtn
              variant="tonal"
              color="white"
              size="default"
              class="header-btn flex-shrink-0"
              prepend-icon="tabler-arrow-right"
              @click="goBack"
            >
              العودة للقائمة
            </VBtn>
          </div>
        </VCardText>
      </VCard>
    </div>

    <VForm @submit.prevent="submit">
      <FormFeedbackSummary
        :inertia-form="form"
        form-scoped
        title="تعذّر الحفظ — يوجد خطأ في أحد الحقول"
        prepend-icon="tabler-alert-triangle"
        :max-items="12"
      />

      <VRow>
        <VCol cols="12" lg="8">
          <VCard class="glass-card mb-5 mb-lg-6" variant="outlined" elevation="0">
            <VCardText>
              <div class="section-title d-flex align-center gap-2">
                <VIcon icon="tabler-info-circle" color="primary" size="22" />
                <h2 class="section-title__heading">
                  المعلومات الأساسية
                </h2>
              </div>
              <VRow dense>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.name"
                    label="اسم العميل *"
                    placeholder="أدخل اسم العميل"
                    :error-messages="form.errors.name"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.company"
                    label="اسم الشركة"
                    placeholder="أدخل اسم الشركة"
                    :error-messages="form.errors.company"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.email"
                    label="البريد الإلكتروني"
                    type="email"
                    placeholder="example@email.com"
                    :error-messages="form.errors.email"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.phone"
                    label="رقم الهاتف"
                    placeholder="+20 123 456 7890"
                    :error-messages="form.errors.phone"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.activity_type"
                    label="نوع النشاط"
                    placeholder="نوع النشاط التجاري"
                    :error-messages="form.errors.activity_type"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.status"
                    label="الحالة *"
                    :items="statusOptions"
                    :error-messages="form.errors.status"
                  />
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
                <VCol cols="12" md="6">
                  <AppSelect
                    v-model="form.branch_id"
                    label="الفرع التابع له العميل *"
                    placeholder="اختر الفرع التابع له العميل"
                    :items="branchOptions"
                    :disabled="props.branch_selection_locked"
                    :hint="props.branch_selection_locked ? 'مقفل حسب صلاحياتك كمدير فرع' : ''"
                    :persistent-hint="Boolean(props.branch_selection_locked)"
                    :error-messages="form.errors.branch_id"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <div>
                    <AppDateTimePicker
                      v-model="form.follow_up_at"
                      label="موعد المتابعة (التقويم)"
                      clearable
                      :error-messages="form.errors.follow_up_at"
                    />
                    <FormFieldInlineErrors :messages="form.errors.follow_up_at" />
                  </div>
                  <div class="text-caption text-medium-emphasis mt-1">
                    اختياري — يظهر للفريق في التقويم الموحد.
                  </div>
                </VCol>
              </VRow>
            </VCardText>
          </VCard>

          <VCard class="glass-card mb-5 mb-lg-6" variant="outlined" elevation="0">
            <VCardText>
              <div class="section-title d-flex align-center gap-2">
                <VIcon icon="tabler-lock" color="primary" size="22" />
                <h2 class="section-title__heading">
                  دخول العميل للنظام (اختياري)
                </h2>
              </div>
              <p class="text-body-2 text-medium-emphasis mb-4">
                عند التفعيل يُنشأ مستخدم بدور <strong>عميل</strong> بنفس البريد أعلاه، مع الصلاحيات المعرّفة لدور العميل في النظام (يمكن تعديلها لاحقاً من «الأدوار والصلاحيات» دون مسح الدور).
              </p>
              <VSwitch
                v-model="portalEnabled"
                color="primary"
                label="تفعيل حساب دخول للعميل"
                hide-details
                class="mb-4"
              />
              <VRow v-if="form.create_portal_account" dense>
                <VCol cols="12">
                  <VSwitch
                    v-model="form.portal_force_password_change"
                    color="primary"
                    label="إجبار العميل على تغيير كلمة المرور عند أول تسجيل دخول"
                    hint="مفعّل افتراضياً لرفع الأمان"
                    persistent-hint
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.portal_password"
                    label="كلمة المرور *"
                    type="password"
                    autocomplete="new-password"
                    placeholder="8 أحرف على الأقل، حرف كبير وصغير ورقم"
                    :error-messages="form.errors.portal_password"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    v-model="form.portal_password_confirmation"
                    label="تأكيد كلمة المرور *"
                    type="password"
                    autocomplete="new-password"
                    :error-messages="form.errors.portal_password_confirmation"
                  />
                </VCol>
                <VCol v-if="hasPermission('clients.copy_portal_credentials')" cols="12">
                  <VAlert type="info" variant="tonal" density="compact" class="mb-0">
                    بعد حفظ العميل يمكن في صفحة بروفايله <strong>نسخ البريد وكلمة المرور</strong> في أي وقت (صلاحية حساسة). تُخزَّن كلمة المرور مشفّرة وتُحدَّث عند تغيير العميل لها من البوابة.
                  </VAlert>
                </VCol>
              </VRow>
            </VCardText>
          </VCard>

          <VCard class="glass-card mb-5 mb-lg-6" variant="outlined" elevation="0">
            <VCardText>
              <div class="section-title d-flex align-center gap-2">
                <VIcon icon="tabler-link" color="primary" size="22" />
                <h2 class="section-title__heading">
                  الموقع والتفاصيل الضريبية
                </h2>
              </div>
              <VRow dense>
                <VCol cols="12" md="6">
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
                <VCol cols="12" md="6">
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
              </VRow>
            </VCardText>
          </VCard>
        </VCol>

        <VCol cols="12" lg="4">
          <div class="form-actions-sticky">
            <VCard class="glass-card border-primary mb-5 mb-lg-6" variant="outlined" elevation="0">
              <VCardText>
                <div class="section-title d-flex align-center gap-2">
                  <VIcon icon="tabler-note" color="primary" size="22" />
                  <h2 class="section-title__heading">
                    ملاحظات
                  </h2>
                </div>
                <AppTextarea
                  v-model="form.notes"
                  placeholder="ملاحظات إضافية"
                  rows="4"
                  :error-messages="form.errors.notes"
                />
              </VCardText>
            </VCard>

            <div class="d-flex flex-column gap-2">
              <VBtn
                type="submit"
                color="primary"
                size="large"
                block
                class="primary-submit-btn"
                :loading="form.processing"
                prepend-icon="tabler-device-floppy"
              >
                حفظ العميل
              </VBtn>
              <VBtn variant="tonal" color="secondary" size="default" block @click="goBack">
                إلغاء
              </VBtn>
            </div>
          </div>
        </VCol>
      </VRow>
    </VForm>
  </div>
</template>

<style scoped lang="scss">
.primary-submit-btn {
  box-shadow: 0 4px 14px rgba(var(--v-theme-primary), 0.25);
}
</style>
