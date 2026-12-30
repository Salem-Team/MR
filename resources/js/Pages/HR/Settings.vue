<script setup lang="ts">
import { computed } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import AppPageHeader from '@/components/AppPageHeader.vue'
import HrSettingsCrud, { type CrudField } from '@/components/HrSettingsCrud.vue'
import ModuleSettingsFields, { type Field } from '@/components/ModuleSettingsFields.vue'
import { usePermission } from '@/composables/usePermission'
import AwardTypes from '@/Pages/HR/AwardTypes/Index.vue'
import PayrollSchema from '@/Pages/HR/PayrollSchema/Index.vue'
import Openings from '@/Pages/HR/Recruitment/Openings.vue'
import WorkSites from '@/Pages/HR/WorkSites/Index.vue'
import InsurancePlans from '@/Pages/SystemSettings/InsurancePlans.vue'
import LeaveTypes from '@/Pages/SystemSettings/LeaveTypes.vue'

const props = defineProps<{
  categories: string[]
  category: string
  access: Record<string, any>
  data: Record<string, any>
  fields: Field[]
}>()

definePage({ meta: { layout: 'default' } })

const tabs: Record<string, { title: string; icon: string; section?: string }> = {
  organization: { title: 'التنظيم', icon: 'tabler-building' },
  leaves: { title: 'الإجازات', icon: 'tabler-calendar-off', section: 'الإجازات' },
  attendance: { title: 'الحضور', icon: 'tabler-clock', section: 'أيام العمل والحضور' },
  salaries: { title: 'الرواتب', icon: 'tabler-file-dollar', section: 'الرواتب' },
  insurance: { title: 'التأمينات', icon: 'tabler-shield-check', section: 'التأمينات الاجتماعية' },
  recruitment: { title: 'التوظيف', icon: 'tabler-user-search' },
}

const select = (category: unknown) => {
  if (category !== props.category)
    router.get('/hr/settings', { category: category as string }, { preserveScroll: true })
}

// حقول القيم توزَّع على التبويبات حسب القسم المعرّف في config/module_settings.php
const groups = computed(() => {
  const section = tabs[props.category].section
  const fields = props.fields.filter(f => f.section === section)

  return section && fields.length ? [{ title: section, fields }] : []
})

const page = usePage()
const flash = computed(() => page.props.flash as { success?: string; error?: string } | undefined)
const { hasPermission } = usePermission()

const name = (row: any) => row.name_ar || row.name
const status = { title: 'الحالة', value: (row: any) => (row.is_active ? 'مفعل' : 'معطل') }
const active: CrudField = { key: 'is_active', label: 'مفعل', type: 'switch' }

const departmentFields: CrudField[] = [
  { key: 'name', label: 'اسم القسم' },
  { key: 'code', label: 'الكود' },
  { key: 'color', label: 'اللون', type: 'color', default: '#808080' },
  { key: 'description', label: 'الوصف', type: 'textarea' },
  active,
]

const levels = [
  { value: 'junior', title: 'مبتدئ (Junior)' },
  { value: 'mid', title: 'متوسط (Mid)' },
  { value: 'senior', title: 'كبير (Senior)' },
  { value: 'lead', title: 'قائد (Lead)' },
  { value: 'manager', title: 'مدير (Manager)' },
  { value: 'director', title: 'مدير عام (Director)' },
  { value: 'executive', title: 'تنفيذي (Executive)' },
]

const designationFields = computed<CrudField[]>(() => [
  { key: 'name', label: 'المسمى' },
  { key: 'name_ar', label: 'المسمى بالعربية' },
  { key: 'level', label: 'المستوى', type: 'select', items: levels, default: 'mid' },
  { key: 'parent_id', label: 'يتبع', type: 'select', items: [{ value: null, title: 'بدون تبعية مباشرة' }, ...(props.data.designations ?? []).map((d: any) => ({ value: d.id, title: name(d) }))] },
  { key: 'min_salary', label: 'أقل راتب', type: 'number' },
  { key: 'max_salary', label: 'أعلى راتب', type: 'number' },
  { key: 'description', label: 'الوصف', type: 'textarea' },
  active,
])

const days = [
  { value: 'sunday', title: 'الأحد' },
  { value: 'monday', title: 'الاثنين' },
  { value: 'tuesday', title: 'الثلاثاء' },
  { value: 'wednesday', title: 'الأربعاء' },
  { value: 'thursday', title: 'الخميس' },
  { value: 'friday', title: 'الجمعة' },
  { value: 'saturday', title: 'السبت' },
]

const shiftFields: CrudField[] = [
  { key: 'name', label: 'اسم الوردية' },
  { key: 'name_ar', label: 'الاسم بالعربية' },
  { key: 'shift_type', label: 'النوع', type: 'select', default: 'regular', items: [{ value: 'regular', title: 'عادية' }, { value: 'night', title: 'ليلية' }, { value: 'flexible', title: 'مرنة' }, { value: 'split', title: 'مقسمة' }] },
  { key: 'color', label: 'اللون', type: 'color', default: '#808080' },
  { key: 'start_time', label: 'من', type: 'time', default: '08:00' },
  { key: 'end_time', label: 'إلى', type: 'time', default: '17:00' },
  { key: 'break_start_time', label: 'بداية الراحة', type: 'time' },
  { key: 'break_end_time', label: 'نهاية الراحة', type: 'time' },
  { key: 'working_days', label: 'أيام العمل', type: 'select', multiple: true, items: days, default: ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday'] },
  { key: 'description', label: 'الوصف', type: 'textarea' },
  active,
]

// المدة تُحسب هنا لأن الخادم عند التعديل يحسبها من المواعيد القديمة
const minutes = (from: string, to: string) => {
  if (!from || !to)
    return null
  const value = (time: string) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5))

  return (value(to) - value(from) + 1440) % 1440
}

const shiftPayload = (data: Record<string, any>) => ({
  ...data,
  duration_minutes: minutes(data.start_time, data.end_time),
  break_duration_minutes: minutes(data.break_start_time, data.break_end_time),
})
</script>

<template>
  <Head title="إعدادات الموارد البشرية" />
  <div dir="rtl">
    <VBreadcrumbs
      class="px-0"
      :items="[{ title: 'الموارد البشرية', href: '/hr' }, { title: 'إعدادات الموارد البشرية', disabled: true }]"
    >
      <template #item="{ item }">
        <Link
          v-if="!item.disabled && hasPermission('hr.dashboard.view')"
          :href="item.href"
        >
          {{ item.title }}
        </Link>
        <span v-else>{{ item.title }}</span>
      </template>
      <template #divider>
        <VIcon icon="tabler-chevron-left" />
      </template>
    </VBreadcrumbs>

    <AppPageHeader
      title="إعدادات الموارد البشرية"
      icon="tabler-settings"
    >
      <template #meta>
        <p>التنظيم والإجازات والحضور والرواتب والتأمينات والتوظيف</p>
      </template>
    </AppPageHeader>

    <VTabs
      :model-value="category"
      class="mb-4"
      @update:model-value="select"
    >
      <VTab
        v-for="key in categories"
        :key="key"
        :value="key"
        :prepend-icon="tabs[key].icon"
      >
        {{ tabs[key].title }}
      </VTab>
    </VTabs>

    <VAlert
      v-if="flash?.success || flash?.error"
      :type="flash?.error ? 'error' : 'success'"
      variant="tonal"
      class="mb-4"
    >
      {{ flash?.error || flash?.success }}
    </VAlert>

    <ModuleSettingsFields
      v-if="groups.length"
      :key="category"
      class="mb-4"
      :groups="groups"
      url="/system/settings/modules/hr"
      :can-edit="access.system.edit"
      partial
    />

    <template v-if="category === 'organization'">
      <HrSettingsCrud
        v-if="access.departments.view"
        title="الأقسام"
        url="/hr/departments"
        :rows="data.departments"
        :columns="[{ title: 'القسم', value: name }, { title: 'الكود', value: row => row.code }, status]"
        :fields="departmentFields"
        :can="access.departments"
      />
      <HrSettingsCrud
        v-if="access.designations.view"
        title="المسميات الوظيفية"
        url="/hr/designations"
        :rows="data.designations"
        :columns="[{ title: 'المسمى', value: name }, { title: 'المستوى', value: row => levels.find(l => l.value === row.level)?.title }, status]"
        :fields="designationFields"
        :can="access.designations"
      />
      <AwardTypes
        v-if="access.awardTypes.view"
        embedded
        :award-types="data.awardTypes"
        :can="access.awardTypes"
      />
    </template>

    <LeaveTypes
      v-else-if="category === 'leaves' && access.system.view"
      embedded
      :types="data.leaveTypes"
      :can-edit="access.system.edit"
    />

    <template v-else-if="category === 'attendance'">
      <HrSettingsCrud
        v-if="access.shifts.view"
        title="الورديات"
        url="/hr/shifts"
        :rows="data.shifts"
        :columns="[{ title: 'الوردية', value: name }, { title: 'المواعيد', value: row => `${row.start_time?.slice(0, 5)} - ${row.end_time?.slice(0, 5)}` }, status]"
        :fields="shiftFields"
        :can="access.shifts"
        :payload="shiftPayload"
      />
      <WorkSites
        v-if="data.workSites"
        embedded
        v-bind="(data.workSites as any)"
      />
    </template>

    <PayrollSchema
      v-else-if="category === 'salaries' && access.payroll.view"
      embedded
      :schemas="data.schemas"
    />

    <InsurancePlans
      v-else-if="category === 'insurance' && access.system.view"
      embedded
      :plans="data.plans"
      :can-edit="access.system.edit"
    />

    <Openings
      v-else-if="category === 'recruitment'"
      embedded
      v-bind="(data.openings as any)"
      :can="access.recruitment"
    />
  </div>
</template>
