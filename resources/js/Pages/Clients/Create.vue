<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { nextTick, watch } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import FormFieldInlineErrors from '@/components/FormFieldInlineErrors.vue'

import { usePermission } from '@/composables/usePermission'

const props = withDefaults(defineProps<{
  branches?: Array<{ id: number; name: string; code?: string | null }>
  branch_selection_locked?: boolean
  locked_branch_id?: number | null
}>(), {
  branches: () => [],
  branch_selection_locked: false,
  locked_branch_id: null,
})

const { hasPermission } = usePermission()

const form = useForm({
  branch_id: props.locked_branch_id ?? props.branches[0]?.id ?? null as number | null,
  name: '',
  company: '',
  activity_type: '',
  email: '',
  phone: '',
  address: '',
  website: '',
  tax_number: '',
  settlement_file_number: '',
  settlement_legal_entity: '',
  settlement_ats: '',
  settlement_period: '',
  settlement_work_code: '',
  settlement_qm: '',
  settlement_activity: '',
  settlement_client_phone: '',
  settlement_phone_number: '',
  settlement_funder_name: '',
  settlement_funder_address: '',
  settlement_mailing_address: '',
  settlement_declaration_signature: '',
  settlement_card_number: '',
  status: 'active',
  notes: '',
  follow_up_at: '',
  create_portal_account: false,
  portal_force_password_change: true,
  portal_password: '',
  portal_password_confirmation: '',
})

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
                    label="البريد الإلكتروني *"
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

          <VCard class="glass-card mb-5 mb-lg-6" variant="outlined" elevation="0">
            <VCardText>
              <div class="section-title d-flex align-center gap-2">
                <VIcon icon="tabler-file-text" color="primary" size="22" />
                <h2 class="section-title__heading">
                  بيانات التسوية
                </h2>
              </div>
              <VRow dense>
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
