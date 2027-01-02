<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppPageHeader from '@/components/AppPageHeader.vue'
import type { PayType } from '@/utils/payType'
import { payRateLabel, payTypeHint, payTypeOptions } from '@/utils/payType'
import EmployeePayrollBlock from '@/Pages/HR/Employees/partials/EmployeePayrollBlock.vue'
import EmployeeInsuranceFields from '@/Pages/HR/Employees/partials/EmployeeInsuranceFields.vue'
import EmployeeShiftAssignmentBlock from '@/Pages/HR/Employees/partials/EmployeeShiftAssignmentBlock.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import PersonProfileFields from '@/components/PersonProfileFields.vue'
import { employeeLabel } from '@/utils/employeeLabel'

const props = defineProps<{
  departments: Array<{ id: number; name: string }>
  designations: Array<{ id: number; name: string; name_ar: string | null }>
  branches?: Array<{ id: number; name: string; code?: string }>
  roles?: Array<{ id: number; name: string; name_ar: string | null; slug: string }>
  permissions?: Array<{ id: number; name: string; name_ar: string | null; slug: string; module: string }>
  payrollSchemas?: Array<{ id: number; name: string; name_ar: string | null; is_default: boolean }>
  medicalPlans?: Array<{ id: number; name: string }>
  canEditSalary?: boolean
  prefill?: { name: string; phone: string; email: string | null; date_of_birth: string | null; experience_years: number | null; marital_status: string | null; gender: string | null } | null
  managers?: { id: number; name: string }[]
  costCenters?: { id: number; name: string; code: string }[]
  workSites?: { id: number; name: string }[]
  shifts?: Array<{
    id: number
    name: string
    name_ar: string | null
    start_time: string
    end_time: string
    working_days?: string[] | null
  }>
  areaOptions?: string[]
}>()

const { t } = useI18n()

const form = useForm({
  name: props.prefill?.name ?? '',
  email: props.prefill?.email ?? '',
  password: '',
  role: 'employee',
  department_id: null as number | null,
  manager_id: null as number | null,
  designation_id: null as number | null,
  branch_id: null as number | null,
  default_cost_center_id: null as number | null,
  work_site_id: null as number | null,
  extra_work_site_ids: [] as number[],
  project_cost_basis: 'hours',
  pay_type: 'monthly' as PayType,
  phone: props.prefill?.phone ?? '',
  date_of_birth: props.prefill?.date_of_birth ?? '',
  experience_years: props.prefill?.experience_years ?? null as number | null,
  marital_status: props.prefill?.marital_status ?? null as string | null,
  gender: props.prefill?.gender ?? null as string | null,
  joining_date: '',
  employment_type: 'full-time',
  salary: null as number | null,
  status: 'active',
  address: '',
  permissions: [] as string[],
  payroll_mode: 'schema' as 'schema' | 'custom',
  payroll_schema_id: null as number | null,
  payroll_custom_json: {
    transport_allowance_default: null as number | null,
    misconduct_deduction_default: null as number | null,
    late_deduction_value: null as number | null,
    late_deduction_type: null as string | null,
    leave_deduction_daily_ratio: null as number | null,
    bonus_default: null as number | null,
    incentive_items: [] as { label: string; amount: number | null }[],
  },
  social_insured: false,
  social_insurance_number: '',
  social_insurable_wage: null as number | null,
  social_insurance_start_date: '',
  medical_insured: false,
  medical_card_number: '',
  medical_plan_id: null as number | null,
  medical_insurance_start_date: '',
  shift_id: null as number | null,
  shift_effective_from: '',
  areas: [] as string[],
})

const areaSelectItems = computed(() => (props.areaOptions ?? []).map(name => ({ title: name, value: name })))

const permissionOptions = computed(() => {
  if (!props.permissions?.length)
    return []
  return props.permissions.map(p => ({
    title: p.name_ar || p.name,
    value: p.slug,
  }))
})

const roleOptions = computed(() => {
  if (props.roles && props.roles.length > 0) {
    return props.roles.map(r => ({
      title: r.name_ar || r.name,
      value: r.slug,
    }))
  }
  return [
    { title: t('hr.employees.roles.employee'), value: 'employee' },
    { title: t('hr.employees.roles.staff'), value: 'staff' },
    { title: t('hr.employees.roles.admin'), value: 'admin' },
  ]
})

const branchOptions = computed(() => {
  const list = (props.branches ?? []).map(b => ({
    title: b.code ? `${b.name} (${b.code})` : b.name,
    value: b.id,
  }))
  return [{ title: t('hr.employees.branchNone'), value: null }, ...list]
})

const branchFieldHint = computed(() => ((props.branches?.length ?? 0) === 0 ? t('hr.employees.branchNoActiveHint') : ''))

const statusOptions = [
  { title: t('hr.employees.status.active'), value: 'active' },
  { title: t('hr.employees.status.inactive'), value: 'inactive' },
  { title: t('hr.employees.status.on_leave'), value: 'on_leave' },
  { title: t('hr.employees.status.terminated'), value: 'terminated' },
]

const employmentTypeOptions = [
  { title: t('hr.employees.employmentType.full-time'), value: 'full-time' },
  { title: t('hr.employees.employmentType.part-time'), value: 'part-time' },
  { title: t('hr.employees.employmentType.contract'), value: 'contract' },
]

type TabKey = 'personal' | 'account' | 'job' | 'attendance' | 'salary' | 'insurance'

// أسماء الحقول في كل تبويب: لتوجيه أخطاء التحقق (العميل والخادم) إلى مكانها
const tabs = computed(() => ([
  { key: 'personal', title: 'البيانات الشخصية', icon: 'tabler-id', fields: ['name', 'phone', 'date_of_birth', 'experience_years', 'marital_status', 'gender', 'address'] },
  { key: 'account', title: 'الحساب والصلاحيات', icon: 'tabler-shield-lock', fields: ['email', 'password', 'role', 'status', 'permissions'] },
  { key: 'job', title: 'بيانات الوظيفة', icon: 'tabler-briefcase', fields: ['department_id', 'manager_id', 'designation_id', 'branch_id', 'employment_type', 'joining_date', 'default_cost_center_id', 'project_cost_basis'] },
  { key: 'attendance', title: 'الوردية ومواقع العمل', icon: 'tabler-clock-hour-4', fields: ['work_site_id', 'extra_work_site_ids', 'shift_id', 'shift_effective_from'] },
  { key: 'salary', title: 'المرتب', icon: 'tabler-calculator', fields: ['pay_type', 'salary', 'payroll_mode', 'payroll_schema_id', 'payroll_custom_json'] },
  { key: 'insurance', title: 'التأمينات', icon: 'tabler-heart-plus', fields: ['social_insured', 'social_insurance_number', 'social_insurable_wage', 'social_insurance_start_date', 'medical_insured', 'medical_plan_id', 'medical_card_number', 'medical_insurance_start_date'] },
] as { key: TabKey; title: string; icon: string; fields: string[] }[])
  .filter(item => props.canEditSalary || (item.key !== 'salary' && item.key !== 'insurance')))

const tab = ref<TabKey>('personal')
const tabsCard = ref()
const tabIndex = computed(() => tabs.value.findIndex(item => item.key === tab.value))
const isLastTab = computed(() => tabIndex.value === tabs.value.length - 1)

const errorTabs = computed(() => {
  // أخطاء المصفوفات تأتي بصيغة field.0
  const keys = Object.keys(form.errors).map(k => k.split('.')[0])
  return new Set(tabs.value.filter(item => item.fields.some(f => keys.includes(f))).map(item => item.key))
})

// الإلزامي في كل تبويب، مطابق لقواعد الخادم في EmployeeController@store
function requiredFields(key: TabKey): string[] {
  if (key === 'personal')
    return ['name', 'phone', 'date_of_birth', 'experience_years', 'marital_status', 'gender']
  if (key === 'account')
    return ['email', 'password', 'role', 'status']
  if (key === 'attendance')
    return [...(props.shifts?.length ? ['shift_id'] : []), ...(form.shift_id ? ['shift_effective_from'] : [])]
  if (key === 'salary')
    return form.pay_type === 'monthly' ? [] : ['salary']
  if (key === 'insurance')
    return form.social_insured ? ['social_insurable_wage'] : []
  return []
}

// أخطاء وضعها المتصفح فقط: نمسحها عند إعادة الفحص دون لمس أخطاء الخادم
const clientErrors = new Set<string>()

function validateTab(key: TabKey): boolean {
  const errors = form.errors as Record<string, string>
  const fields = tabs.value.find(item => item.key === key)!.fields
  for (const field of fields) {
    if (clientErrors.delete(field))
      form.clearErrors(field as any)
  }

  const found: Record<string, string> = {}
  for (const field of requiredFields(key)) {
    const value = (form as any)[field]
    if (value === null || value === undefined || String(value).trim() === '')
      found[field] = 'هذا الحقل مطلوب'
  }
  if (key === 'account') {
    if (form.email && !/^\S+@\S+$/.test(form.email.trim()))
      found.email = 'البريد الإلكتروني غير صحيح'
    if (form.password && form.password.length < 8)
      found.password = 'كلمة المرور 8 أحرف على الأقل'
  }

  for (const [field, message] of Object.entries(found)) {
    clientErrors.add(field)
    errors[field] = message
  }
  return Object.keys(found).length === 0
}

function goTo(key: TabKey) {
  tab.value = key
  tabsCard.value?.$el.scrollIntoView({ block: 'nearest' })
}

function next() {
  if (validateTab(tab.value))
    goTo(tabs.value[tabIndex.value + 1].key)
}

function goToFirstError() {
  const first = tabs.value.find(item => errorTabs.value.has(item.key))
  if (first)
    goTo(first.key)
}

function submit() {
  // Enter قبل آخر تبويب = التالي
  if (!isLastTab.value) {
    next()
    return
  }
  const valid = tabs.value.map(item => validateTab(item.key)).every(Boolean)
  if (!valid) {
    goToFirstError()
    return
  }
  form.post('/hr/employees', {
    preserveScroll: true,
    onError: goToFirstError,
  })
}
</script>

<template>
  <Head :title="t('hr.employees.add')" />

  <div class="hr-employee-create enterprise-dashboard" dir="rtl">
    <div class="hr-employee-create__shell">
      <AppPageHeader
        :title="t('hr.employees.add')"
        icon="tabler-user-plus"
      >
        <template #meta>
          <p>
            {{ t('hr.employees.createSubtitle') }}
          </p>
        </template>
        <template #actions>
          <VBtn
            variant="tonal"
            color="secondary"
            prepend-icon="tabler-arrow-narrow-right"
            @click="router.visit('/hr/employees')"
          >
            {{ t('CancelAndBack') }}
          </VBtn>
        </template>
      </AppPageHeader>

      <VForm
        id="hr-employee-create-form"
        class="hr-employee-create__form"
        @submit.prevent="submit"
      >
        <FormFeedbackSummary
          class="px-0 mb-4 mb-md-5"
          :inertia-form="form"
        />

        <VCard ref="tabsCard" class="hr-employee-create__card" rounded="lg">
          <VTabs v-model="tab" show-arrows color="primary">
            <VTab
              v-for="item in tabs"
              :key="item.key"
              :value="item.key"
              :prepend-icon="item.icon"
            >
              {{ item.title }}
              <VIcon
                v-if="errorTabs.has(item.key)"
                icon="tabler-alert-circle"
                color="error"
                class="ms-2"
                aria-label="يوجد خطأ"
              />
            </VTab>
          </VTabs>
          <VDivider />
          <VCardText class="pa-4 pa-sm-6">
            <!-- v-show وليس v-if: الحقول تبقى مركّبة فلا تضيع قيمها -->
            <VRow v-show="tab === 'personal'">
              <VCol cols="12" md="6">
                <AppTextField
                  v-model="form.name"
                  :label="`${t('hr.employees.fullName')} *`"
                  variant="outlined"
                  density="comfortable"
                  required
                  :error-messages="form.errors.name"
                  prepend-inner-icon="tabler-user"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppTextField
                  v-model="form.phone"
                  :label="`${t('hr.employees.phoneNumber')} *`"
                  variant="outlined"
                  density="comfortable"
                  :error-messages="form.errors.phone"
                  prepend-inner-icon="tabler-phone"
                />
              </VCol>
              <PersonProfileFields :form="form" />
              <VCol cols="12">
                <AppTextarea
                  v-model="form.address"
                  :label="t('hr.employees.address')"
                  variant="outlined"
                  density="comfortable"
                  rows="3"
                  :error-messages="form.errors.address"
                  prepend-inner-icon="tabler-map-pin"
                />
              </VCol>
            </VRow>

            <VRow v-show="tab === 'account'">
              <VCol cols="12" md="6">
                <AppTextField
                  v-model="form.email"
                  :label="`${t('Email')} *`"
                  type="email"
                  variant="outlined"
                  density="comfortable"
                  required
                  :error-messages="form.errors.email"
                  prepend-inner-icon="tabler-mail"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppTextField
                  v-model="form.password"
                  :label="`${t('Password')} *`"
                  type="password"
                  variant="outlined"
                  density="comfortable"
                  required
                  :error-messages="form.errors.password"
                  prepend-inner-icon="tabler-lock"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="form.role"
                  :items="roleOptions"
                  item-title="title"
                  item-value="value"
                  :label="`${t('hr.employees.role')} *`"
                  variant="outlined"
                  density="comfortable"
                  required
                  :error-messages="form.errors.role"
                  prepend-inner-icon="tabler-shield-lock"
                />
              </VCol>
              <VCol v-if="form.role === 'site_engineer'" cols="12">
                <AppSelect
                  v-model="form.areas"
                  :items="areaSelectItems"
                  label="مناطق المعاينة"
                  multiple
                  chips
                  closable-chips
                  clearable
                  :error-messages="form.errors.areas"
                  prepend-inner-icon="tabler-map-pin"
                  hint="من قائمة المناطق في إعدادات العملاء"
                  persistent-hint
                />
              </VCol>
              <VCol cols="12">
                <AppSelect
                  v-model="form.status"
                  :items="statusOptions"
                  :label="`${t('hr.employees.initialStatus')} *`"
                  variant="outlined"
                  density="comfortable"
                  required
                  :error-messages="form.errors.status"
                  prepend-inner-icon="tabler-circle-dotted"
                />
              </VCol>
              <VCol cols="12">
                <AppSelect
                  v-model="form.permissions"
                  :items="permissionOptions"
                  label="صلاحيات إضافية (اختياري)"
                  variant="outlined"
                  density="comfortable"
                  multiple
                  chips
                  closable-chips
                  prepend-inner-icon="tabler-key"
                  :error-messages="form.errors.permissions"
                  :menu-props="{ maxHeight: 320 }"
                  class="hr-employee-create__perms mb-2 mb-md-4"
                />
              </VCol>
            </VRow>

            <VRow v-show="tab === 'job'">
              <VCol cols="12" md="6">
                <AppTextField
                  :model-value="t('hr.employees.autoCode')"
                  :label="t('hr.employees.employeeCode')"
                  variant="outlined"
                  density="comfortable"
                  disabled
                  :hint="t('hr.employees.autoCodeHint')"
                  persistent-hint
                  prepend-inner-icon="tabler-hash"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="form.department_id"
                  :items="departments.map(d => ({ title: d.name, value: d.id }))"
                  :label="t('hr.employees.departmentSelect')"
                  variant="outlined"
                  density="comfortable"
                  :error-messages="form.errors.department_id"
                  prepend-inner-icon="tabler-hierarchy-2"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppAutocomplete
                  v-model="form.manager_id"
                  :items="managers ?? []"
                  :item-title="employeeLabel"
                  item-value="id"
                  label="المدير المباشر"
                  variant="outlined"
                  density="comfortable"
                  clearable
                  :error-messages="form.errors.manager_id"
                  prepend-inner-icon="tabler-user-check"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="form.designation_id"
                  :items="designations.map(d => ({ title: d.name_ar || d.name, value: d.id }))"
                  :label="t('hr.employees.designation')"
                  variant="outlined"
                  density="comfortable"
                  :error-messages="form.errors.designation_id"
                  prepend-inner-icon="tabler-id-badge-2"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="form.branch_id"
                  :items="branchOptions"
                  item-title="title"
                  item-value="value"
                  :label="t('hr.employees.branchSelect')"
                  variant="outlined"
                  density="comfortable"
                  clearable
                  :hint="branchFieldHint"
                  :persistent-hint="Boolean(branchFieldHint)"
                  :error-messages="form.errors.branch_id"
                  prepend-inner-icon="tabler-building-store"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="form.employment_type"
                  :items="employmentTypeOptions"
                  :label="t('hr.employees.employmentType.label')"
                  variant="outlined"
                  density="comfortable"
                  :error-messages="form.errors.employment_type"
                  prepend-inner-icon="tabler-file-certificate"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppDateTimePicker
                  v-model="form.joining_date"
                  :label="t('hr.employees.joiningDate')"
                  prepend-inner-icon="tabler-calendar-event"
                  :error-messages="form.errors.joining_date"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppAutocomplete
                  v-model="form.default_cost_center_id"
                  :items="costCenters ?? []"
                  :item-title="c => `${c.name} (${c.code})`"
                  item-value="id"
                  label="مركز تكلفة الراتب الافتراضي"
                  hint="يُحمَّل عليه الراتب لو لا توجد ساعات معتمدة على مشاريع"
                  persistent-hint
                  variant="outlined"
                  density="comfortable"
                  clearable
                  :error-messages="form.errors.default_cost_center_id"
                  prepend-inner-icon="tabler-chart-pie"
                />
              </VCol>
              <VCol v-if="form.pay_type === 'monthly'" cols="12" md="6">
                <AppSelect
                  v-model="form.project_cost_basis"
                  :items="[{ title: 'بالساعات', value: 'hours' }, { title: 'باليومية', value: 'days' }]"
                  label="حساب شغله على المشاريع"
                  :hint="form.project_cost_basis === 'days' ? 'كل يوم حضور في موقع المشروع = يومية كاملة عليه، مهما كانت ساعاته' : 'المشروع يتحمل عدد الساعات التي حضرها فيه'"
                  persistent-hint
                  variant="outlined"
                  density="comfortable"
                  prepend-inner-icon="tabler-clock-dollar"
                  :error-messages="form.errors.project_cost_basis"
                />
              </VCol>
            </VRow>

            <VRow v-show="tab === 'attendance'">
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="form.work_site_id"
                  :items="workSites ?? []"
                  item-title="name"
                  item-value="id"
                  label="موقع العمل"
                  hint="الحضور والانصراف من داخل نطاقه فقط. بدون موقع: من أي مكان"
                  persistent-hint
                  variant="outlined"
                  density="comfortable"
                  clearable
                  :error-messages="form.errors.work_site_id"
                  prepend-inner-icon="tabler-map-pin"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="form.extra_work_site_ids"
                  :items="workSites ?? []"
                  item-title="name"
                  item-value="id"
                  label="مواقع عمل إضافية"
                  hint="يُقبل الحضور من داخل أي موقع منها أيضاً"
                  persistent-hint
                  multiple
                  chips
                  closable-chips
                  variant="outlined"
                  density="comfortable"
                  :error-messages="Object.entries(form.errors).filter(([k]) => k.startsWith('extra_work_site_ids')).map(([, v]) => v)"
                  prepend-inner-icon="tabler-map-pins"
                />
              </VCol>
              <VCol cols="12">
                <EmployeeShiftAssignmentBlock
                  v-model:shift-id="form.shift_id"
                  v-model:shift-effective-from="form.shift_effective_from"
                  :joining-date="form.joining_date"
                  :shifts="props.shifts ?? []"
                  :errors="form.errors"
                  embedded
                />
              </VCol>
            </VRow>

            <VRow v-if="canEditSalary" v-show="tab === 'salary'">
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="form.pay_type"
                  :items="payTypeOptions"
                  label="نظام القبض"
                  variant="outlined"
                  density="comfortable"
                  :hint="payTypeHint(form.pay_type)"
                  persistent-hint
                  :error-messages="form.errors.pay_type"
                  prepend-inner-icon="tabler-calendar-dollar"
                  @update:model-value="form.salary = null"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppTextField
                  v-model.number="form.salary"
                  :label="payRateLabel(form.pay_type) ?? t('hr.employees.basicSalary')"
                  type="number"
                  variant="outlined"
                  density="comfortable"
                  :suffix="t('Currency.EGP')"
                  :error-messages="form.errors.salary"
                  prepend-inner-icon="tabler-currency-riyals"
                />
              </VCol>
              <EmployeePayrollBlock :form="form" :payroll-schemas="props.payrollSchemas ?? []" />
            </VRow>

            <VRow v-if="canEditSalary" v-show="tab === 'insurance'">
              <EmployeeInsuranceFields :form="form" :medical-plans="props.medicalPlans ?? []" />
            </VRow>
          </VCardText>
        </VCard>

        <!-- موبايل/تابلت: شريط ثابت فوق شريط التطبيق السفلي -->
        <div class="hr-employee-create__actions d-flex align-center gap-3 mt-4" aria-label="إجراءات النموذج">
          <VBtn
            variant="tonal"
            color="secondary"
            class="d-none d-md-inline-flex"
            @click="router.visit('/hr/employees')"
          >
            {{ t('Cancel') }}
          </VBtn>
          <VSpacer />
          <VBtn
            v-if="tabIndex > 0"
            variant="tonal"
            color="secondary"
            @click="goTo(tabs[tabIndex - 1].key)"
          >
            السابق
          </VBtn>
          <!-- مفتاحان مختلفان حتى لا يتحول زر «التالي» نفسه إلى زر إرسال أثناء النقرة -->
          <VBtn
            v-if="!isLastTab"
            key="next"
            color="primary"
            @click="next"
          >
            التالي
          </VBtn>
          <VBtn
            v-else
            key="save"
            color="primary"
            type="submit"
            :loading="form.processing"
            prepend-icon="tabler-user-check"
          >
            {{ t('ConfirmAdd') }}
          </VBtn>
        </div>
      </VForm>
    </div>
  </div>
</template>

<style lang="scss" scoped>
/* لا حشو أفقي هنا: الإطار الرئيسي (.v3-main-frame) يوفّر var(--app-gutter-x) بالفعل */
.hr-employee-create.enterprise-dashboard {
  padding: 0;
  padding-block-end: max(16px, env(safe-area-inset-bottom, 0px));
  background: transparent;
  min-height: 100%;
  box-sizing: border-box;
  max-width: 100%;
  overflow-x: hidden;

  /* شريط الإجراءات الثابت فقط تحت breakpoint الـ md (960px) */
  @media (max-width: 959.98px) {
    padding-block-end: calc(84px + env(safe-area-inset-bottom, 0px));
    @media (max-width: 919.98px) {
      padding-block-end: calc(
        84px + var(--app-mobile-bottom-nav-height, 60px) + env(safe-area-inset-bottom, 0px)
      );
    }
  }

  @media (min-width: 960px) {
    padding-block-end: max(24px, env(safe-area-inset-bottom, 0px));
  }
}

/* يقيّد عرض النموذج على الشاشات العريضة — قراءة أوضح وتوازن أفضل بين الأعمدة */
.hr-employee-create__shell {
  width: 100%;
  max-width: 100%;
  margin-inline: auto;
  box-sizing: border-box;

  @media (min-width: 1536px) {
    max-width: min(100%, 1480px);
  }
}

@media (max-width: 959.98px) {
  .hr-employee-create__actions {
    position: fixed;
    inset-inline: 0;
    z-index: 1001;
    bottom: env(safe-area-inset-bottom, 0px);
    padding: 8px 12px 10px;
    background: rgb(var(--v-theme-surface));
    border-block-start: 1px solid rgba(var(--v-theme-on-surface), 0.08);
    box-shadow: 0 -8px 32px rgba(0, 0, 0, 0.06);
  }
}

@media (max-width: 919.98px) {
  .hr-employee-create__actions {
    bottom: calc(var(--app-mobile-bottom-nav-height, 60px) + env(safe-area-inset-bottom, 0px));
  }
}

.hr-employee-create .brand-logo {
  width: 48px;
  height: 48px;
  background: rgb(var(--v-theme-surface));
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 4px 14px rgba(0, 0, 0, 0.08);
  transition: transform 0.2s ease;

  @media (min-width: 600px) {
    width: 56px;
    height: 56px;
    border-radius: 16px;
  }

  @media (min-width: 960px) {
    width: 64px;
    height: 64px;
  }
}

.hr-employee-create .glass-morph {
  background: rgba(var(--v-theme-surface), 0.92) !important;
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08) !important;
}

.hr-employee-create__card-title {
  word-break: break-word;
}

:deep(.v-field) {
  border-radius: 12px !important;
}

.hr-employee-create__card .v-card-text > .v-row > .v-col {
  min-width: 0;
}

.hr-employee-create__perms :deep(.v-field__input) {
  flex-wrap: wrap;
  gap: 4px 6px;
  min-height: 48px;
}

.hr-employee-create__perms :deep(.v-chip) {
  max-width: 100%;
}

.hr-employee-create__perms :deep(.v-chip__content) {
  overflow: hidden;
  text-overflow: ellipsis;
}
</style>
