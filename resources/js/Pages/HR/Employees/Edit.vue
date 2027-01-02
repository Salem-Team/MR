<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppPageHeader from '@/components/AppPageHeader.vue'
import { tenantDeniesPath } from '@/utils/tenantModules'

import type { PayType } from '@/utils/payType'
import { payRateLabel, payTypeHint, payTypeOptions } from '@/utils/payType'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import PersonProfileFields from '@/components/PersonProfileFields.vue'
import EmployeePayrollBlock from '@/Pages/HR/Employees/partials/EmployeePayrollBlock.vue'
import EmployeeInsuranceFields from '@/Pages/HR/Employees/partials/EmployeeInsuranceFields.vue'
import EmployeeShiftAssignmentBlock from '@/Pages/HR/Employees/partials/EmployeeShiftAssignmentBlock.vue'
import { employeeLabel } from '@/utils/employeeLabel'

const props = defineProps<{
  employee: {
    id: number
    name: string
    email: string
    role: string
    department_id: number | null
    manager_id?: number | null
    designation_id: number | null
    branch_id: number | null
    default_cost_center_id?: number | null
    work_site_id?: number | null
    extra_work_site_ids?: number[]
    project_cost_basis?: 'hours' | 'days'
    pay_type?: PayType
    employee_code: string | null
    phone: string | null
    date_of_birth: string | null
    experience_years?: number | null
    marital_status?: string | null
    gender?: string | null
    joining_date: string | null
    employment_type: string | null
    salary: number | null
    status: string
    address: string | null
    permissions?: string[]
    payroll_mode?: string | null
    payroll_schema_id?: number | null
    payroll_custom_json?: Record<string, unknown> | null
    shift_id?: number | null
    shift_effective_from?: string | null
    areas?: string[] | null
  }
  departments: Array<{ id: number; name: string }>
  designations: Array<{ id: number; name: string; name_ar: string | null }>
  branches: Array<{ id: number; name: string; code?: string }>
  costCenters?: Array<{ id: number; code: string; name: string }>
  workSites?: { id: number; name: string }[]
  custody_summary?: { total_disbursed: number; custodies_count: number; total_remaining: number }
  roles?: Array<{ id: number; name: string; name_ar: string | null; slug: string }>
  permissions?: Array<{ id: number; name: string; name_ar: string | null; slug: string; module: string }>
  payrollSchemas?: Array<{ id: number; name: string; name_ar: string | null; is_default: boolean }>
  medicalPlans?: Array<{ id: number; name: string }>
  canEditSalary?: boolean
  managers?: { id: number; name: string }[]
  shifts?: Array<{
    id: number
    name: string
    name_ar: string | null
    start_time: string
    end_time: string
    working_days?: string[] | null
  }>
  areaOptions?: string[]
  // Inertia shared data (declared to avoid "extraneous non-props" warning)
  errors?: Record<string, string>
  auth?: { user?: unknown }
  notifications?: { notifications: unknown[]; unread_count: number }
  appName?: string
  csrf_token?: string
  flash?: { success?: string; error?: string; errors?: Record<string, string[]> }
}>()

const { t } = useI18n()

function normalizePayrollCustom(raw: unknown) {
  const base = {
    transport_allowance_default: null as number | null,
    misconduct_deduction_default: null as number | null,
    late_deduction_value: null as number | null,
    late_deduction_type: null as string | null,
    leave_deduction_daily_ratio: null as number | null,
    bonus_default: null as number | null,
    incentive_items: [] as { label: string; amount: number | null }[],
  }
  if (!raw || typeof raw !== 'object')
    return base
  const o = raw as Record<string, unknown>
  const items = Array.isArray(o.incentive_items)
    ? (o.incentive_items as unknown[]).map((x) => {
        if (!x || typeof x !== 'object')
          return { label: '', amount: null as number | null }
        const r = x as Record<string, unknown>
        return { label: String(r.label ?? ''), amount: r.amount != null ? Number(r.amount) : null }
      })
    : []
  return {
    ...base,
    transport_allowance_default: o.transport_allowance_default != null ? Number(o.transport_allowance_default) : null,
    misconduct_deduction_default: o.misconduct_deduction_default != null ? Number(o.misconduct_deduction_default) : null,
    late_deduction_value: o.late_deduction_value != null ? Number(o.late_deduction_value) : null,
    late_deduction_type: o.late_deduction_type != null ? String(o.late_deduction_type) : null,
    leave_deduction_daily_ratio: o.leave_deduction_daily_ratio != null ? Number(o.leave_deduction_daily_ratio) : null,
    bonus_default: o.bonus_default != null ? Number(o.bonus_default) : null,
    incentive_items: items,
  }
}

const form = useForm({
  name: props.employee.name,
  email: props.employee.email,
  password: '',
  role: props.employee.role,
  department_id: props.employee.department_id,
  manager_id: props.employee.manager_id ?? null as number | null,
  designation_id: props.employee.designation_id,
  branch_id: props.employee.branch_id ?? null as number | null,
  default_cost_center_id: props.employee.default_cost_center_id ?? null as number | null,
  work_site_id: props.employee.work_site_id ?? null as number | null,
  extra_work_site_ids: props.employee.extra_work_site_ids ?? [] as number[],
  project_cost_basis: props.employee.project_cost_basis ?? 'hours',
  pay_type: (props.employee.pay_type ?? 'monthly') as PayType,
  phone: props.employee.phone || '',
  date_of_birth: props.employee.date_of_birth || '',
  experience_years: props.employee.experience_years ?? null as number | null,
  marital_status: props.employee.marital_status ?? null as string | null,
  gender: props.employee.gender ?? null as string | null,
  joining_date: props.employee.joining_date || '',
  employment_type: props.employee.employment_type || 'full-time',
  salary: props.employee.salary,
  status: props.employee.status,
  address: props.employee.address || '',
  permissions: (props.employee.permissions && Array.isArray(props.employee.permissions))
    ? props.employee.permissions.filter((p: unknown) => typeof p === 'string' && p !== '' && !p.startsWith('!'))
    : [] as string[],
  payroll_mode: (props.employee.payroll_mode === 'custom' ? 'custom' : 'schema') as 'schema' | 'custom',
  payroll_schema_id: props.employee.payroll_schema_id ?? null,
  payroll_custom_json: normalizePayrollCustom(props.employee.payroll_custom_json ?? null),
  social_insured: !!props.employee.social_insured,
  social_insurance_number: props.employee.social_insurance_number ?? '',
  social_insurable_wage: props.employee.social_insurable_wage ?? null as number | null,
  social_insurance_start_date: props.employee.social_insurance_start_date ?? '',
  medical_insured: !!props.employee.medical_insured,
  medical_card_number: props.employee.medical_card_number ?? '',
  medical_plan_id: props.employee.medical_plan_id ?? null as number | null,
  medical_insurance_start_date: props.employee.medical_insurance_start_date ?? '',
  shift_id: props.employee.shift_id ?? null,
  shift_effective_from: props.employee.shift_effective_from ?? '',
  areas: Array.isArray(props.employee.areas) ? [...props.employee.areas] : [] as string[],
})

// وردية جديدة تبدأ من اليوم حتى لا تمسح تاريخ الوردية السابقة
watch(() => form.shift_id, (id) => {
  form.shift_effective_from = id === (props.employee.shift_id ?? null)
    ? props.employee.shift_effective_from ?? ''
    : new Date().toLocaleDateString('en-CA')
})

const areaSelectItems = computed(() => (props.areaOptions ?? []).map(name => ({ title: name, value: name })))

const permissionOptions = computed(() => {
  if (!props.permissions?.length)
    return []
  return props.permissions.map(p => ({
    title: `${p.name_ar || p.name} (${p.module || ''})`,
    value: p.slug,
  }))
})

const branchOptions = computed(() => {
  if (!props.branches?.length)
    return [{ title: '— لا فرع —', value: null }]
  return [
    { title: '— لا فرع —', value: null },
    ...props.branches.map(b => ({ title: b.name + (b.code ? ` (${b.code})` : ''), value: b.id })),
  ]
})

function formatCurrency(n: number) {
  if (n == null || Number.isNaN(n))
    return '0.00'
  return Number(n).toLocaleString('ar-SA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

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

function submit() {
  form.put(`/hr/employees/${props.employee.id}`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="`${t('EditTitle')}: ${employee.name}`" />

  <div class="enterprise-dashboard" dir="rtl">
    <AppPageHeader
      :title="t('hr.employees.editTitle')"
      icon="tabler-user-edit"
    >
      <template #meta>
        <p>
          {{ t('hr.employees.updateSubtitle') }} <span class="font-weight-bold">{{ employee.name }}</span>
        </p>
      </template>
      <template #actions>
        <VBtn
          variant="tonal"
          color="secondary"
          prepend-icon="tabler-arrow-narrow-right"
          @click="router.visit(`/hr/employees/${employee.id}`)"
        >
          {{ t('CancelAndBack') }}
        </VBtn>
      </template>
    </AppPageHeader>

    <VForm @submit.prevent="submit">
      <FormFeedbackSummary :inertia-form="form" />

      <VRow class="hr-employee-form__split-row">
        <!-- Info Cards -->
        <VCol cols="12" class="hr-employee-form__main-col">
          <!-- Account & Basic Info -->
          <VCard class="mb-6">
            <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
              <VIcon icon="tabler-id" color="primary" class="opacity-70" />
              <span class="font-weight-bold">{{ t('hr.employees.basicInfoAndAccount') }}</span>
            </VCardTitle>
            <VDivider />
            <VCardText class="pa-6">
              <VRow>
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
                    :label="t('Password')"
                    :placeholder="t('hr.employees.passwordUpdatePlaceholder')"
                    type="password"
                    variant="outlined"
                    density="comfortable"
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
                <VCol v-if="form.role === 'site_engineer'" cols="12" md="6">
                  <VSelect
                    v-model="form.areas"
                    :items="areaSelectItems"
                    item-title="title"
                    item-value="value"
                    label="مناطق المعاينة"
                    variant="outlined"
                    density="comfortable"
                    multiple
                    chips
                    closable-chips
                    clearable
                    :error-messages="form.errors.areas"
                    prepend-inner-icon="tabler-map-pin"
                    hint="تظهر فقط لمهندس الموقع — من قائمة المناطق في إعدادات العملاء"
                    persistent-hint
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField
                    :model-value="employee.employee_code"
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
              </VRow>
            </VCardText>
          </VCard>

          <!-- Professional Info -->
          <VCard class="mb-6">
            <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
              <VIcon icon="tabler-briefcase" color="secondary" class="opacity-70" />
              <span class="font-weight-bold">{{ t('hr.employees.professionalAndFinancialInfo') }}</span>
            </VCardTitle>
            <VDivider />
            <VCardText class="pa-6">
              <VRow>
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
                    v-model="form.employment_type"
                    :items="employmentTypeOptions"
                    :label="t('hr.employees.employmentType.label')"
                    variant="outlined"
                    density="comfortable"
                    :error-messages="form.errors.employment_type"
                    prepend-inner-icon="tabler-file-certificate"
                  />
                </VCol>
                <VCol v-if="canEditSalary" cols="12" md="6">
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
                    @update:model-value="form.salary = form.pay_type === (employee.pay_type ?? 'monthly') ? employee.salary : null"
                  />
                </VCol>
                <VCol v-if="canEditSalary" cols="12" md="6">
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
                <VCol cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.joining_date"
                    :label="t('hr.employees.joiningDate')"
                    prepend-inner-icon="tabler-calendar-event"
                    :error-messages="form.errors.joining_date"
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
                <EmployeePayrollBlock v-if="canEditSalary" :form="form" :payroll-schemas="props.payrollSchemas ?? []" />
                <EmployeeInsuranceFields v-if="canEditSalary" :form="form" :medical-plans="props.medicalPlans ?? []" />
              </VRow>
            </VCardText>
          </VCard>
        </VCol>

        <!-- Sidebar Actions & Status -->
        <VCol cols="12" class="hr-employee-form__aside-col">
          <VCard class="sticky-top hr-employee-edit__sidebar-card">
            <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
              <VIcon icon="tabler-settings" color="info" class="opacity-70" />
              <span class="font-weight-bold">{{ t('hr.employees.settingsAndStatus') }}</span>
            </VCardTitle>
            <VDivider />
            <VCardText class="pa-6">
              <div class="d-flex flex-column gap-6">
                <AppSelect
                  v-model="form.permissions"
                  :items="permissionOptions"
                  item-title="title"
                  item-value="value"
                  label="صلاحيات إضافية (من إدارة الصلاحيات)"
                  variant="outlined"
                  density="comfortable"
                  multiple
                  chips
                  closable-chips
                  prepend-inner-icon="tabler-key"
                  :error-messages="form.errors.permissions"
                  :hint="permissionOptions.length ? 'يتم التحقق من القيم حسب جدول الصلاحيات — الحفظ يطبق الصلاحيات فوراً' : 'لا توجد صلاحيات في النظام. أضفها من إدارة الصلاحيات أولاً.'"
                  persistent-hint
                  clearable
                />
                <AppSelect
                  v-model="form.branch_id"
                  :items="branchOptions"
                  item-title="title"
                  item-value="value"
                  label="الفرع التابع له"
                  variant="outlined"
                  density="comfortable"
                  prepend-inner-icon="tabler-building-store"
                  :error-messages="form.errors.branch_id"
                />
                <AppSelect
                  v-model="form.default_cost_center_id"
                  :items="[{ title: '— غير محدد —', value: null }, ...(props.costCenters ?? []).map(c => ({ title: `${c.name} (${c.code})`, value: c.id }))]"
                  item-title="title"
                  item-value="value"
                  label="مركز تكلفة الراتب الافتراضي"
                  hint="يُحمَّل عليه راتب الموظف إن لم تتوفر ساعات عمل معتمدة على مشاريع"
                  persistent-hint
                  variant="outlined"
                  density="comfortable"
                  prepend-inner-icon="tabler-chart-pie"
                  :error-messages="form.errors.default_cost_center_id"
                />
                <AppSelect
                  v-if="form.pay_type === 'monthly'"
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
                <AppSelect
                  v-model="form.work_site_id"
                  :items="workSites ?? []"
                  item-title="name"
                  item-value="id"
                  label="موقع العمل"
                  hint="الحضور والانصراف من داخل نطاقه فقط. بدون موقع: من أي مكان"
                  persistent-hint
                  clearable
                  variant="outlined"
                  density="comfortable"
                  prepend-inner-icon="tabler-map-pin"
                  :error-messages="form.errors.work_site_id"
                />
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
                  prepend-inner-icon="tabler-map-pins"
                  :error-messages="Object.entries(form.errors).filter(([k]) => k.startsWith('extra_work_site_ids')).map(([, v]) => v)"
                />
                <VCard
                  v-if="props.custody_summary && (props.custody_summary.custodies_count > 0 || props.custody_summary.total_disbursed > 0)"
                  variant="tonal"
                  color="warning"
                  class="mb-4"
                >
                  <VCardText class="pa-4">
                    <div class="text-subtitle-2 font-weight-bold mb-2">
                      <VIcon icon="tabler-cash" class="me-1" />
                      ملخص العهد المالية لهذا الموظف
                    </div>
                    <div class="d-flex flex-wrap gap-4">
                      <div>
                        <span class="text-caption text-medium-emphasis">عدد العهد:</span>
                        <span class="font-weight-medium ms-1">{{ props.custody_summary.custodies_count }}</span>
                      </div>
                      <div>
                        <span class="text-caption text-medium-emphasis">إجمالي المنصرف من العهد (نازل منه):</span>
                        <span class="font-weight-medium ms-1">{{ formatCurrency(props.custody_summary.total_disbursed) }} ج.م</span>
                      </div>
                      <div>
                        <span class="text-caption text-medium-emphasis">المتبقي في العهد:</span>
                        <span class="font-weight-medium ms-1">{{ formatCurrency(props.custody_summary.total_remaining) }} ج.م</span>
                      </div>
                    </div>
                    <VBtn
                      v-if="!tenantDeniesPath('/custodies')"
                      variant="text"
                      size="small"
                      color="warning"
                      class="mt-2 px-0"
                      :href="`/custodies?page=1&per_page=15&employee_id=${employee.id}`"
                    >
                      عرض تفاصيل العهد
                    </VBtn>
                  </VCardText>
                </VCard>
                <AppSelect
                  v-model="form.status"
                  :items="statusOptions"
                  :label="`${t('hr.employees.status.label')} *`"
                  variant="outlined"
                  density="comfortable"
                  required
                  :error-messages="form.errors.status"
                  prepend-inner-icon="tabler-circle-dotted"
                />

                <AppTextarea
                  v-model="form.address"
                  :label="t('hr.employees.address')"
                  variant="outlined"
                  density="comfortable"
                  rows="3"
                  :error-messages="form.errors.address"
                  prepend-inner-icon="tabler-map-pin"
                />

                <VDivider />

                <div class="d-flex flex-column gap-3">
                  <VBtn
                    block
                    size="large"
                    color="primary"
                    type="submit"
                    :loading="form.processing"
                    prepend-icon="tabler-device-floppy"
                    class="elevation-4"
                  >
                    {{ t('SaveSubstantiveChanges') }}
                  </VBtn>
                  <VBtn
                    block
                    size="large"
                    variant="tonal"
                    color="secondary"
                    @click="router.visit(`/hr/employees/${employee.id}`)"
                  >
                    {{ t('Cancel') }}
                  </VBtn>
                </div>
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>
    </VForm>
  </div>
</template>

<style lang="scss" scoped>
.enterprise-dashboard {
  padding: 24px;
  background: transparent;
  min-height: 100vh;

  .sticky-top {
    position: sticky;
    top: 24px;
  }

}

:deep(.v-field) {
  border-radius: 12px !important;
}

@media (max-width: 1399.98px) {
  .enterprise-dashboard .hr-employee-edit__sidebar-card.sticky-top {
    position: static;
  }
}

@media (max-width: 960px) {
  .enterprise-dashboard {
    padding: 16px;

    .sticky-top {
      position: static;
    }
  }
}
</style>
