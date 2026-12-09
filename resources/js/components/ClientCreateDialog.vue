<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import FormFieldInlineErrors from '@/components/FormFieldInlineErrors.vue'

import { usePermission } from '@/composables/usePermission'

const props = withDefaults(defineProps<{
  branches?: Array<{ id: number; name: string; code?: string | null }>
  lead_statuses?: Array<{ id: number; name: string; label: string; is_default?: boolean; key?: string; sub_statuses?: Array<{ id: number; name: string }> }>
  sales_users?: Array<{ id: number; name: string }>
  crm_options?: Record<'lead_source' | 'loss_reason' | 'priority' | 'unit_type' | 'unit_finishing', string[]>
  branch_selection_locked?: boolean
  locked_branch_id?: number | null
}>(), {
  branches: () => [],
  lead_statuses: () => [],
  sales_users: () => [],
  branch_selection_locked: false,
  locked_branch_id: null,
})

const emit = defineEmits<{ close: [] }>()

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
  unit_type: '',
  unit_location: '',
  unit_finishing: '',
  unit_area: '',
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
function optionItems(names: string[] = [], current?: string | null) {
  return [...new Set([...names, ...(current ? [current] : [])])].map(v => ({ title: v === 'حملة' ? 'حملات إعلانية' : v, value: v }))
}
const sourceOptions = optionItems(props.crm_options?.lead_source)
const priorityOptions = optionItems(props.crm_options?.priority)
const page = usePage<{ areas?: string[] }>()
const locationOptions = computed(() => optionItems(page.props.areas ?? [], form.unit_location || null))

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

const steps = ['التواصل', 'المصدر والإسناد', 'تفاصيل العميل', 'الإجراء التالي', 'المراجعة']
const REVIEW = steps.length - 1
const step = ref(0)
const nameMissing = ref('')

// خطوة كل حقل: للرجوع لأول خطأ يرجعه السيرفر
const stepFields = [
  ['name', 'phone', 'whatsapp', 'email', 'project_names', 'activity_type', 'unit_type', 'unit_location', 'unit_finishing', 'unit_area', 'lead_status_id', 'lead_sub_status_id', 'loss_reason'],
  ['source', 'priority', 'branch_id', 'assigned_to', 'status'],
  ['company', 'tax_number', 'website', 'facebook', 'instagram', 'address', 'notes'],
  ['follow_up_at', 'create_portal_account', 'portal_password', 'portal_password_confirmation'],
]

function titleOf(items: Array<{ title: string; value: unknown }>, value: unknown) {
  return items.find(i => i.value === value)?.title ?? value
}

const review = computed(() => {
  const stage = props.lead_statuses.find(s => s.id === form.lead_status_id)
  const rows: Array<Array<[string, unknown]>> = [
    [
      ['اسم العميل', form.name], ['الهاتف', form.phone], ['واتساب', form.whatsapp], ['البريد الإلكتروني', form.email],
      ['المشاريع', form.project_names.join('، ')], ['نوع النشاط', form.activity_type],
      ['نوع الوحدة', form.unit_type], ['مكان الوحدة', form.unit_location], ['حالة الوحدة', form.unit_finishing], ['مساحة الوحدة', form.unit_area], ['مرحلة المتابعة', stage?.label],
      ['الحالة الفرعية', subStatuses.value.find(s => s.id === form.lead_sub_status_id)?.name],
      ['سبب الخسارة', isLostStage.value ? form.loss_reason : ''],
    ],
    [
      ['المصدر', titleOf(sourceOptions, form.source)], ['الأولوية', titleOf(priorityOptions, form.priority)],
      ['الفرع', titleOf(branchOptions.value, form.branch_id)],
      ['مسؤول المبيعات', props.sales_users.find(u => u.id === form.assigned_to)?.name],
      ['الحالة', titleOf(statusOptions, form.status)],
    ],
    [
      ['الشركة', form.company], ['الرقم الضريبي', form.tax_number], ['الموقع الإلكتروني', form.website],
      ['فيسبوك', form.facebook], ['إنستغرام', form.instagram], ['العنوان', form.address], ['الملاحظات', form.notes],
    ],
    [
      ['موعد المتابعة', form.follow_up_at],
      ['حساب دخول للعميل', form.create_portal_account ? 'مفعّل' : ''],
      ['تغيير كلمة المرور عند أول دخول', form.create_portal_account ? (form.portal_force_password_change ? 'نعم' : 'لا') : ''],
    ],
  ]

  return rows.map((r, i) => ({ step: i, title: steps[i], rows: r.filter(([, v]) => v) }))
})

// تقويم التاريخ يُلحق بالـ body فيُحسب ضغطًا خارج النافذة
function onOutside(e: MouseEvent) {
  if (!(e.target as Element).closest('.flatpickr-calendar'))
    emit('close')
}

function next() {
  nameMissing.value = form.name.trim() ? '' : 'اسم العميل مطلوب'
  if (step.value === 0 && nameMissing.value)
    return
  step.value++
}

function submit() {
  if (step.value < REVIEW)
    return next()

  form.post('/leads', {
    preserveScroll: true,
    onError: (errors) => {
      const keys = Object.keys(errors).map(k => k.split('.')[0])
      const bad = stepFields.findIndex(fields => fields.some(f => keys.includes(f)))
      if (bad >= 0)
        step.value = bad
    },
  })
}
</script>

<template>
  <VDialog :model-value="true" max-width="720" scrollable persistent no-click-animation class="client-wizard-overlay" @click:outside="onOutside" @keydown.esc="emit('close')">
    <VCard tag="form" class="client-wizard" dir="rtl" novalidate @submit.prevent="submit">
      <div class="d-flex align-start gap-3 pa-4 pa-sm-6">
        <div class="flex-grow-1">
          <h2 class="text-h6 font-weight-bold mb-1">
            عميل جديد
          </h2>
          <p class="text-body-2 text-medium-emphasis mb-0">
            جهّز العميل لفريق المبيعات.
          </p>
        </div>
        <VBtn icon="tabler-x" variant="outlined" color="secondary" size="small" rounded="lg" aria-label="إغلاق" @click="emit('close')" />
      </div>
      <VDivider />

      <VCardText class="pa-4 pa-sm-6">
        <div class="wizard-steps mb-5">
          <button
            v-for="(title, i) in steps"
            :key="title"
            type="button"
            class="wizard-step"
            :class="{ 'wizard-step--active': i === step }"
            :disabled="i > step"
            :aria-current="i === step ? 'step' : undefined"
            @click="step = i"
          >
            <VIcon :icon="i < step ? 'tabler-circle-check' : i === step ? 'tabler-circle-dot' : 'tabler-circle'" size="16" />
            {{ title }}
          </button>
        </div>

        <FormFeedbackSummary
          :inertia-form="form"
          form-scoped
          title="تعذّر الحفظ — يوجد خطأ في أحد الحقول"
          prepend-icon="tabler-alert-triangle"
          :max-items="12"
        />

        <VRow v-show="step === 0" dense>
          <VCol cols="12">
            <AppTextField
              v-model="form.name"
              label="اسم العميل *"
              placeholder="أدخل اسم العميل"
              :error-messages="form.errors.name || nameMissing"
            />
          </VCol>
          <VCol cols="12">
            <AppTextField
              v-model="form.phone"
              type="tel"
              label="الهاتف"
              placeholder="+20 123 456 7890"
              :error-messages="form.errors.phone"
            />
          </VCol>
          <VCol cols="12" md="6">
            <AppTextField
              v-model="form.whatsapp"
              type="tel"
              label="واتساب"
              placeholder="01012345678"
              :error-messages="form.errors.whatsapp"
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
          <VCol cols="12">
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
          <VCol v-if="subStatuses.length" cols="12">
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
        </VRow>
        <VRow v-show="step === 1" dense>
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
          <VCol cols="12">
            <AppSelect
              v-model="form.status"
              label="الحالة *"
              :items="statusOptions"
              :error-messages="form.errors.status"
            />
          </VCol>
        </VRow>
        <VRow v-show="step === 2" dense>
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
              v-model="form.tax_number"
              label="الرقم الضريبي"
              placeholder="الرقم الضريبي"
              :error-messages="form.errors.tax_number"
            />
          </VCol>
          <VCol cols="12">
            <AppTextField
              v-model="form.website"
              label="الموقع الإلكتروني"
              placeholder="example.com أو https://example.com"
              :error-messages="form.errors.website"
            />
          </VCol>
          <VCol cols="12" md="6">
            <AppTextField
              v-model="form.facebook"
              label="فيسبوك"
              placeholder="facebook.com/page"
              :error-messages="form.errors.facebook"
            />
          </VCol>
          <VCol cols="12" md="6">
            <AppTextField
              v-model="form.instagram"
              label="إنستغرام"
              placeholder="instagram.com/account"
              :error-messages="form.errors.instagram"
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
            <AppTextarea
              v-model="form.notes"
              label="الملاحظات"
              placeholder="ملاحظات إضافية"
              rows="4"
              :error-messages="form.errors.notes"
            />
          </VCol>
        </VRow>
        <VRow v-show="step === 3" dense>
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
          <VCol cols="12">
            <VSwitch
              v-model="portalEnabled"
              color="primary"
              label="تفعيل حساب دخول للعميل"
              hint="يُنشأ مستخدم بدور «عميل» بنفس البريد المُدخل في خطوة التواصل"
              persistent-hint
            />
          </VCol>
          <template v-if="form.create_portal_account">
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
          </template>
        </VRow>

        <div v-if="step === REVIEW" class="d-flex flex-column gap-3">
          <VCard v-for="section in review" :key="section.step" variant="outlined">
            <VCardText>
              <div class="d-flex align-center justify-space-between mb-2">
                <span class="text-subtitle-2 text-medium-emphasis">{{ section.title }}</span>
                <VBtn variant="text" size="small" @click="step = section.step">
                  تعديل
                </VBtn>
              </div>
              <div v-for="[label, value] in section.rows" :key="label" class="d-flex justify-space-between gap-4 py-1">
                <span class="text-body-2 text-medium-emphasis flex-shrink-0">{{ label }}</span>
                <span class="text-body-2 font-weight-medium wizard-value" dir="auto">{{ value }}</span>
              </div>
              <div v-if="!section.rows.length" class="text-body-2 text-disabled">
                لم تُضف
              </div>
            </VCardText>
          </VCard>
        </div>
      </VCardText>

      <VDivider />
      <div class="wizard-footer d-flex align-center gap-2 pa-4">
        <VBtn v-if="step" variant="text" color="secondary" @click="step--">
          رجوع
        </VBtn>
        <VBtn v-else variant="text" color="secondary" @click="emit('close')">
          إلغاء
        </VBtn>
        <VSpacer />
        <VBtn type="submit" color="primary" :loading="form.processing">
          {{ step === REVIEW ? 'حفظ العميل' : 'متابعة' }}
        </VBtn>
      </div>
    </VCard>
  </VDialog>
</template>

<style scoped lang="scss">
.wizard-steps {
  display: flex;
  gap: 4px;
  overflow-x: auto;
}

.wizard-step {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  border-radius: 8px;
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  font-size: 0.8125rem;
  gap: 6px;
  padding-block: 8px;
  padding-inline: 10px;

  &:not(:disabled) {
    cursor: pointer;
  }

  &--active {
    background: rgba(var(--v-theme-primary), 0.1);
    color: rgb(var(--v-theme-primary));
    font-weight: 700;
  }
}

.wizard-footer {
  background: rgba(var(--v-theme-on-surface), 0.03);
}

.wizard-value {
  min-inline-size: 0;
  overflow-wrap: anywhere;
  white-space: pre-line;
  text-align: end;
}
</style>

<style lang="scss">
.client-wizard-overlay > .v-overlay__scrim {
  backdrop-filter: blur(6px);
}
</style>
