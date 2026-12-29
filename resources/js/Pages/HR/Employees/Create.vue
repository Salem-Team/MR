<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { PayType } from '@/utils/payType'
import { payRateLabel, payTypeHint, payTypeOptions } from '@/utils/payType'
import EmployeePayrollBlock from '@/Pages/HR/Employees/partials/EmployeePayrollBlock.vue'
import EmployeeShiftAssignmentBlock from '@/Pages/HR/Employees/partials/EmployeeShiftAssignmentBlock.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  departments: Array<{ id: number; name: string }>
  designations: Array<{ id: number; name: string; name_ar: string | null }>
  branches?: Array<{ id: number; name: string; code?: string }>
  roles?: Array<{ id: number; name: string; name_ar: string | null; slug: string }>
  permissions?: Array<{ id: number; name: string; name_ar: string | null; slug: string; module: string }>
  payrollSchemas?: Array<{ id: number; name: string; name_ar: string | null; is_default: boolean }>
  canEditSalary?: boolean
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
}>()

const { t } = useI18n()

const form = useForm({
  name: '',
  email: '',
  password: '',
  role: 'employee',
  department_id: null as number | null,
  manager_id: null as number | null,
  designation_id: null as number | null,
  branch_id: null as number | null,
  default_cost_center_id: null as number | null,
  work_site_id: null as number | null,
  project_cost_basis: 'hours',
  pay_type: 'monthly' as PayType,
  employee_code: '',
  phone: '',
  date_of_birth: '',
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
  shift_id: null as number | null,
  shift_effective_from: '',
})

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

function submit() {
  form.post('/hr/employees', {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('hr.employees.add')" />

  <div class="hr-employee-create enterprise-dashboard" dir="rtl">
    <div class="hr-employee-create__shell">
      <!-- Hero: عمودي على الموبايل، صف واحد من md فما فوق -->
      <header class="hr-employee-create__hero dashboard-hero mb-5 mb-md-6 mb-lg-8">
        <div class="hr-employee-create__hero-inner d-flex flex-column flex-sm-row align-stretch align-sm-center justify-space-between gap-3 gap-sm-4 gap-md-6">
          <div class="hr-employee-create__hero-text min-width-0 flex-grow-1">
            <div class="d-flex align-start gap-3 gap-sm-4">
              <div class="brand-logo flex-shrink-0">
                <VIcon icon="tabler-user-plus" size="28" class="d-sm-none" color="primary" />
                <VIcon icon="tabler-user-plus" size="32" class="d-none d-sm-block" color="primary" />
              </div>
              <div class="min-width-0">
                <h1 class="hr-employee-create__title text-h5 text-sm-h4 text-lg-h4 font-weight-bold letter-spacing-tight mb-1">
                  {{ t('hr.employees.add') }}
                </h1>
                <p class="text-body-2 text-sm-body-1 text-medium-emphasis mb-0 hr-employee-create__subtitle">
                  {{ t('hr.employees.createSubtitle') }}
                </p>
              </div>
            </div>
          </div>

          <div class="hr-employee-create__hero-actions flex-shrink-0 align-self-stretch align-self-sm-auto">
            <VBtn
              variant="tonal"
              color="secondary"
              size="large"
              class="glass-btn-compact hr-employee-create__back-btn"
              prepend-icon="tabler-arrow-narrow-right"
              @click="router.visit('/hr/employees')"
            >
              {{ t('CancelAndBack') }}
            </VBtn>
          </div>
        </div>
      </header>

      <VForm
        id="hr-employee-create-form"
        class="hr-employee-create__form"
        @submit.prevent="submit"
      >
        <FormFeedbackSummary
          class="px-0 mb-4 mb-md-5"
          :inertia-form="form"
        />

        <VRow class="hr-employee-create__layout-row hr-employee-form__split-row" align="stretch">
          <!-- المحتوى الرئيسي: عمود كامل تحت 1400px ثم تقسيم مع الشريط الجانبي (أوسع للوردية/المرتب) -->
          <VCol cols="12" class="hr-employee-form__main-col">
            <!-- Account & Basic Info -->
            <VCard class="glass-morph hr-employee-create__card mb-4 mb-md-5" elevation="2" rounded="lg">
              <VCardTitle class="hr-employee-create__card-title px-4 py-3 px-sm-6 py-sm-4 d-flex align-center gap-2">
                <VIcon icon="tabler-id" color="primary" class="opacity-70 flex-shrink-0" size="22" />
                <span class="font-weight-bold text-body-1 text-sm-h6">{{ t('hr.employees.basicInfoAndAccount') }}</span>
              </VCardTitle>
              <VDivider />
              <VCardText class="pa-4 pa-sm-6">
                <VRow>
                  <VCol cols="12" md="6">
                    <VTextField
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
                    <VTextField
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
                    <VTextField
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
                    <VSelect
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
                  <VCol cols="12" md="6">
                    <VTextField
                      v-model="form.employee_code"
                      :label="t('hr.employees.employeeCodeOptional')"
                      variant="outlined"
                      density="comfortable"
                      :placeholder="t('hr.employees.autoGeneratePlaceholder')"
                      :error-messages="form.errors.employee_code"
                      prepend-inner-icon="tabler-hash"
                    />
                  </VCol>
                  <VCol cols="12" md="6">
                    <VTextField
                      v-model="form.phone"
                      :label="t('hr.employees.phoneNumber')"
                      variant="outlined"
                      density="comfortable"
                      :error-messages="form.errors.phone"
                      prepend-inner-icon="tabler-phone"
                    />
                  </VCol>
                </VRow>
              </VCardText>
            </VCard>

            <!-- Professional Info -->
            <VCard class="glass-morph hr-employee-create__card mb-4 mb-md-5 mb-lg-0" elevation="2" rounded="lg">
              <VCardTitle class="hr-employee-create__card-title px-4 py-3 px-sm-6 py-sm-4 d-flex align-center gap-2">
                <VIcon icon="tabler-briefcase" color="secondary" class="opacity-70 flex-shrink-0" size="22" />
                <span class="font-weight-bold text-body-1 text-sm-h6">{{ t('hr.employees.professionalAndFinancialInfo') }}</span>
              </VCardTitle>
              <VDivider />
              <VCardText class="pa-4 pa-sm-6">
                <VRow>
                  <VCol cols="12" md="6">
                    <VSelect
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
                    <VAutocomplete
                      v-model="form.manager_id"
                      :items="managers ?? []"
                      item-title="name"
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
                    <VAutocomplete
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
                    <VSelect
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
                  <VCol cols="12" md="6">
                    <VSelect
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
                    <VSelect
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
                    <VSelect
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
                    <VSelect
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
                    <VSelect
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
                  <VCol v-if="canEditSalary" cols="12" md="6">
                    <VTextField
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
                </VRow>
              </VCardText>
            </VCard>
          </VCol>

          <!-- Sidebar: على الديسكتوب لاصق بحد أقصى للارتفاع؛ على الموبايل أسفل النموذج -->
          <VCol cols="12" class="hr-employee-form__aside-col">
            <VCard class="glass-morph hr-employee-create__card hr-employee-create__sidebar-card" elevation="2" rounded="lg">
              <VCardTitle class="hr-employee-create__card-title px-4 py-3 px-sm-6 py-sm-4 d-flex align-center gap-2">
                <VIcon icon="tabler-settings" color="info" class="opacity-70 flex-shrink-0" size="22" />
                <span class="font-weight-bold text-body-1 text-sm-h6">{{ t('hr.employees.settingsAndStatus') }}</span>
              </VCardTitle>
              <VDivider />
              <VCardText class="pa-4 pa-sm-6">
                <div class="d-flex flex-column gap-4 gap-md-6">
                  <VSelect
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
                  <VSelect
                    v-model="form.status"
                    :items="statusOptions"
                    :label="`${t('hr.employees.initialStatus')} *`"
                    variant="outlined"
                    density="comfortable"
                    required
                    :error-messages="form.errors.status"
                    prepend-inner-icon="tabler-circle-dotted"
                  />

                  <AppDateTimePicker
                    v-model="form.date_of_birth"
                    :label="t('hr.employees.birthDate')"
                    :placeholder="t('SelectDate')"
                    prepend-inner-icon="tabler-cake"
                    :error-messages="form.errors.date_of_birth"
                  />

                  <VTextarea
                    v-model="form.address"
                    :label="t('hr.employees.address')"
                    variant="outlined"
                    density="comfortable"
                    rows="3"
                    :error-messages="form.errors.address"
                    prepend-inner-icon="tabler-map-pin"
                  />

                  <VDivider />

                  <div class="d-flex flex-column gap-3 hr-employee-create__desktop-actions d-none d-md-flex">
                    <VBtn
                      block
                      size="large"
                      color="primary"
                      type="submit"
                      form="hr-employee-create-form"
                      :loading="form.processing"
                      prepend-icon="tabler-user-check"
                      class="elevation-2"
                    >
                      {{ t('ConfirmAdd') }}
                    </VBtn>
                    <VBtn
                      block
                      size="large"
                      variant="tonal"
                      color="secondary"
                      @click="router.visit('/hr/employees')"
                    >
                      {{ t('Cancel') }}
                    </VBtn>
                  </div>
                </div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>

        <!-- موبايل/تابلت: شريط ثابت فوق شريط التطبيق السفلي — يبقى زر الإرسال reachable أثناء التمرير -->
        <div class="hr-employee-create__mobile-action-dock d-md-none" aria-label="إجراءات النموذج">
          <div class="hr-employee-create__mobile-action-dock-inner">
            <VBtn
              block
              size="large"
              color="primary"
              type="submit"
              form="hr-employee-create-form"
              :loading="form.processing"
              prepend-icon="tabler-user-check"
              class="hr-employee-create__mobile-submit"
            >
              {{ t('ConfirmAdd') }}
            </VBtn>
            <p class="text-caption text-medium-emphasis text-center mt-2 mb-0 px-1">
              {{ t('hr.employees.mobileSubmitHint') }}
            </p>
          </div>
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
    padding-block-end: calc(118px + env(safe-area-inset-bottom, 0px));
    @media (max-width: 919.98px) {
      padding-block-end: calc(
        118px + var(--app-mobile-bottom-nav-height, 60px) + env(safe-area-inset-bottom, 0px)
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

.hr-employee-create__hero.dashboard-hero {
  background: linear-gradient(135deg, rgba(var(--v-theme-primary), 0.12) 0%, rgba(var(--v-theme-surface), 0.06) 100%);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  border-radius: 16px;
  padding: 16px;
  position: relative;
  overflow: hidden;

  @media (min-width: 600px) {
    border-radius: 20px;
    padding: 24px;
  }

  @media (min-width: 960px) {
    border-radius: 24px;
    padding: 28px 32px;
  }

  &::before {
    content: '';
    position: absolute;
    top: -40%;
    inset-inline-end: -8%;
    width: min(280px, 70vw);
    height: min(280px, 70vw);
    background: radial-gradient(circle, rgba(var(--v-theme-primary), 0.12) 0%, transparent 70%);
    pointer-events: none;
  }
}

.hr-employee-create__subtitle {
  line-height: 1.5;
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

@media (min-width: 600px) {
  .hr-employee-create__subtitle {
    -webkit-line-clamp: unset;
    display: block;
  }
}

.hr-employee-create__hero-actions :deep(.v-btn) {
  width: 100%;
  min-height: 48px;
  @media (min-width: 600px) {
    width: auto;
    min-width: min(100%, 220px);
  }
}

.hr-employee-create__layout-row {
  margin-inline: 0 !important;
}

.hr-employee-create__mobile-action-dock {
  position: fixed;
  inset-inline: 0;
  z-index: 1001;
  bottom: env(safe-area-inset-bottom, 0px);
  pointer-events: none;

  @media (max-width: 919.98px) {
    bottom: calc(var(--app-mobile-bottom-nav-height, 60px) + env(safe-area-inset-bottom, 0px));
  }
  padding-inline: max(12px, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  padding-block-start: 8px;
  padding-block-end: 10px;
  background: linear-gradient(
    180deg,
    transparent 0%,
    rgba(var(--v-theme-surface), 0.92) 28%,
    rgba(var(--v-theme-surface), 0.98) 100%
  );
  border-block-start: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  box-shadow: 0 -8px 32px rgba(0, 0, 0, 0.06);
}

.hr-employee-create__mobile-action-dock-inner {
  max-width: min(100%, 1240px);
  margin-inline: auto;
  pointer-events: auto;
}

.hr-employee-create__mobile-submit {
  min-height: 44px;
  max-height: 52px;
  font-weight: 600;
  letter-spacing: 0.01em;
}

.hr-employee-create__mobile-action-dock-inner .text-caption {
  line-height: 1.35;
  max-width: 36rem;
  margin-inline: auto;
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

@media (min-width: 960px) {
  .hr-employee-create__mobile-action-dock {
    display: none !important;
  }
}

@media (min-width: 1400px) {
  .hr-employee-create__sidebar-card {
    position: sticky;
    top: 12px;
    z-index: 1;
    align-self: flex-start;
    max-height: calc(100dvh - 120px);
    display: flex;
    flex-direction: column;
    overflow: hidden;
  }

  .hr-employee-create__sidebar-card :deep(.v-card-text) {
    overflow-y: auto;
    overscroll-behavior: contain;
    -webkit-overflow-scrolling: touch;
    flex: 1 1 auto;
    min-height: 0;
  }
}

.letter-spacing-tight {
  letter-spacing: -0.02em;
}

.glass-btn-compact {
  backdrop-filter: blur(4px);
  -webkit-backdrop-filter: blur(4px);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.1);
  background: rgba(var(--v-theme-surface), 0.5);
}

:deep(.v-field) {
  border-radius: 12px !important;
}

/*
 * min-width:0 على كل الأعمدة المتداخلة كان يضيّق حقول الوردية/التاريخ حتى تتكدس الحروف.
 * نقتصر على صف التخطيط الرئيسي فقط.
 */
.hr-employee-create__layout-row > .v-col {
  min-width: 0;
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
