<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppPageHeader from '@/components/AppPageHeader.vue'
import type { PayType } from '@/utils/payType'
import { payRateLabel, payUnit } from '@/utils/payType'
import UserAccessDialog from '@/components/components/dialogs/UserAccessDialog.vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'
import { formatDate } from '@/utils/date'
import { GENDERS, MARITAL_STATUSES, ageFrom } from '@/utils/personProfile'
import { useDialog } from '@/composables/useDialog'
import PenaltyTable from '@/Pages/HR/Penalties/PenaltyTable.vue'

interface EmployeeDocumentRow {
  id: number
  document_type: string
  type_label: string
  name: string
  original_filename: string
  formatted_file_size: string
  mime_type: string
  is_image: boolean
  is_pdf: boolean
  notes: string | null
  uploader_name: string | null
  created_at: string | null
}

const props = defineProps<{
  employee: {
    id: number
    name: string
    email: string
    employee_code: string | null
    phone: string | null
    date_of_birth: string | null
    experience_years?: number | null
    marital_status?: string | null
    gender?: string | null
    joining_date: string | null
    employment_type: string | null
    salary: number | null
    pay_type?: PayType
    status: string
    role?: string
    address: string | null
    social_insured?: boolean
    social_insurance_number?: string | null
    social_insurable_wage?: number | null
    social_insurance_start_date?: string | null
    medical_insured?: boolean
    medical_card_number?: string | null
    medical_insurance_start_date?: string | null
    department: { id: number; name: string } | null
    designation: { id: number; name: string; name_ar: string | null } | null
    leaves: any[]
    attendances: any[]
    salaries: any[]
    roles?: Array<{ id: number; name: string; name_ar: string | null; slug: string }>
    profile_picture?: string | null
    avatar?: string
    created_at: string
    updated_at: string
  }
  documents?: EmployeeDocumentRow[]
  documentTypes?: Record<string, string>
  canManageDocuments?: boolean
  canViewSalary?: boolean
  insurance?: { plan: string | null; shares: { social_employee: number; social_employer: number; medical_employee: number; medical_employer: number } | null }
  effective_permissions?: string[]
  penalties?: any[]
  canManagePenalties?: boolean
  performance?: {
    year: number
    month: number
    performance_score: number | string
    attendance_percentage: number
    late_count: number
    leave_days: number
    total_appreciations: number
  }
  canManageAccess?: boolean
  canEditAccess?: boolean
  employee_credentials_view?: { email: string; password: string } | null
  attendanceLateSummary?: {
    year: number
    month: number
    strict_mode: boolean
    grace_minutes: number
    late_deduction_type: string
    late_deduction_value: number
    total_late_minutes: number
    total_effective_late_minutes: number
    total_late_deduction: number
    late_movements: Array<{
      id: number
      date: string | null
      check_in: string | null
      late_minutes: number
      effective_late_minutes: number
      grace_applied_minutes: number
      deduction_amount: number
    }>
  }
  payrollPreview?: null | {
    year: number
    month: number
    total_income: number
    total_deductions: number
    net_salary: number
    pay_basis?: string | null
    deduction_late: number
    deduction_advance: number
    deduction_leave: number
    deduction_misconduct: number
    deduction_absence: number
    deduction_other: number
  }
  // Inertia shared data (declared to avoid "extraneous non-props" warning)
  errors?: Record<string, string>
  auth?: { user?: unknown }
  notifications?: { notifications: unknown[]; unread_count: number }
  appName?: string
  csrf_token?: string
  flash?: { success?: string; error?: string; errors?: Record<string, string[]> }
}>()

const { t, locale } = useI18n()

const isUserAccessDialogVisible = ref(false)

const profileRows = computed(() => [
  { label: 'النوع', icon: 'tabler-gender-bigender', value: GENDERS[props.employee.gender ?? ''] },
  { label: 'الحالة الاجتماعية', icon: 'tabler-heart', value: MARITAL_STATUSES[props.employee.marital_status ?? ''] },
  { label: 'سنوات الخبرة', icon: 'tabler-briefcase', value: props.employee.experience_years },
])
const userForAccess = computed(() => ({
  id: props.employee.id,
  name: props.employee.name,
  email: props.employee.email,
  profile_picture: props.employee.profile_picture ?? props.employee.avatar ?? null,
}))

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    active: 'success',
    inactive: 'error',
    on_leave: 'warning',
    terminated: 'secondary',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    active: t('hr.employees.status.active'),
    inactive: t('hr.employees.status.inactive'),
    on_leave: t('hr.employees.status.on_leave'),
    terminated: t('hr.employees.status.terminated'),
  }
  return labels[status] || 'غير محدد'
}

function getEmploymentTypeLabel(type: string | null) {
  const labels: Record<string, string> = {
    'full-time': t('hr.employees.employmentType.full-time'),
    'part-time': t('hr.employees.employmentType.part-time'),
    'contract': t('hr.employees.employmentType.contract'),
  }
  return labels[type || ''] || type || '-'
}

function formatMoney(value: number | null | undefined) {
  const num = Number(value ?? 0)
  return `${new Intl.NumberFormat(locale.value === 'ar' ? 'ar-EG' : 'en-US').format(num)} ${t('Currency.EGP')}`
}

const employeeCredentials = computed(() => {
  const c = props.employee_credentials_view
  if (!c || typeof c.email !== 'string' || typeof c.password !== 'string')
    return null

  return c
})

async function copyText(text: string) {
  try {
    await navigator.clipboard.writeText(text)
  }
  catch {
    // silent fallback to keep UX clean on browsers that block clipboard
  }
}

// ===== مستندات الموظف =====
const { showConfirmDelete } = useDialog()

const isUploadDialogVisible = ref(false)
const isUploading = ref(false)
const uploadFile = ref<File | null>(null)
const uploadType = ref('id_card')
const uploadName = ref('')
const uploadNotes = ref('')
const uploadError = ref('')

const documentTypeOptions = computed(() =>
  Object.entries(props.documentTypes || {}).map(([value, title]) => ({ value, title })),
)

const documentTypeIcons: Record<string, string> = {
  id_card: 'tabler-id',
  passport: 'tabler-plane',
  contract: 'tabler-file-certificate',
  certificate: 'tabler-certificate',
  cv: 'tabler-file-cv',
  other: 'tabler-file',
}

const documentTypeColors: Record<string, string> = {
  id_card: 'primary',
  passport: 'info',
  contract: 'warning',
  certificate: 'success',
  cv: 'secondary',
  other: 'secondary',
}

function documentFileIcon(doc: EmployeeDocumentRow): string {
  if (doc.is_image)
    return 'tabler-photo'
  if (doc.is_pdf)
    return 'tabler-file-type-pdf'
  return documentTypeIcons[doc.document_type] || 'tabler-file'
}

function openUploadDialog() {
  uploadFile.value = null
  uploadType.value = 'id_card'
  uploadName.value = ''
  uploadNotes.value = ''
  uploadError.value = ''
  isUploadDialogVisible.value = true
}

function onFileSelected(files: File | File[] | null) {
  const file = Array.isArray(files) ? files[0] : files
  uploadFile.value = file ?? null
  if (file && !uploadName.value)
    uploadName.value = file.name.replace(/\.[^.]+$/, '')
}

function submitUpload() {
  if (!uploadFile.value) {
    uploadError.value = 'اختر ملفاً أولاً'
    return
  }
  uploadError.value = ''
  isUploading.value = true
  router.post(`/hr/employees/${props.employee.id}/documents`, {
    file: uploadFile.value,
    document_type: uploadType.value,
    name: uploadName.value || undefined,
    notes: uploadNotes.value || undefined,
  }, {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      isUploadDialogVisible.value = false
    },
    onError: (errors) => {
      uploadError.value = errors.file || errors.document_type || 'تعذر رفع الملف. تأكد من النوع والحجم (10MB كحد أقصى).'
    },
    onFinish: () => {
      isUploading.value = false
    },
  })
}

async function deleteDocument(doc: EmployeeDocumentRow) {
  if (await showConfirmDelete(`هل أنت متأكد من حذف المستند «${doc.name}»؟ لا يمكن التراجع عن هذا الإجراء.`)) {
    router.delete(`/hr/employees/${props.employee.id}/documents/${doc.id}`, {
      preserveScroll: true,
    })
  }
}

function documentViewUrl(doc: EmployeeDocumentRow): string {
  return `/hr/employees/${props.employee.id}/documents/${doc.id}/view`
}

function documentDownloadUrl(doc: EmployeeDocumentRow): string {
  return `/hr/employees/${props.employee.id}/documents/${doc.id}/download`
}
</script>

<template>
  <Head :title="employee.name" />

  <div class="enterprise-dashboard" dir="rtl">
    <AppPageHeader
      :title="employee.name"
      icon="tabler-user"
    >
      <template #title-append>
        <VChip
          :color="getStatusColor(employee.status)"
          size="small"
          variant="tonal"
          class="px-4 font-weight-medium"
        >
          {{ getStatusLabel(employee.status) }}
        </VChip>
      </template>
      <template #meta>
        <div class="d-flex align-center gap-4 flex-wrap mt-1">
          <div class="d-flex align-center gap-2">
            <VIcon icon="tabler-hash" size="18" />
            <span class="text-h6 font-weight-medium">{{ employee.employee_code || '—' }}</span>
          </div>
          <div class="d-flex align-center gap-2">
            <VIcon icon="tabler-mail" size="18" />
            <span class="text-body-1">{{ employee.email }}</span>
          </div>
        </div>
      </template>
      <template #actions>
        <VBtn
          variant="tonal"
          color="secondary"
          prepend-icon="tabler-arrow-narrow-right"
          @click="router.visit('/hr/employees')"
        >
          {{ t('Back') }}
        </VBtn>
        <VBtn
          v-if="canViewSalary"
          variant="tonal"
          color="primary"
          prepend-icon="tabler-report-money"
          @click="router.visit(`/hr/employees/${employee.id}/statement`)"
        >
          كشف الحساب
        </VBtn>
        <VBtn
          v-if="canManageAccess"
          variant="tonal"
          color="primary"
          prepend-icon="tabler-shield-lock"
          @click="isUserAccessDialogVisible = true"
        >
          {{ canEditAccess ? 'إدارة الصلاحيات' : 'عرض الصلاحيات' }}
        </VBtn>
        <VBtn
          color="primary"
          prepend-icon="tabler-edit"
          @click="router.visit(`/hr/employees/${employee.id}/edit`)"
        >
          {{ t('EditData') }}
        </VBtn>
      </template>
    </AppPageHeader>

    <VRow>
      <!-- Employment Details Card -->
      <VCol cols="12" md="8">
        <VCard class="mb-6 overflow-hidden">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-briefcase" color="primary" class="opacity-70" />
            <span class="font-weight-bold">{{ t('hr.employees.employmentDetails') }}</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-6">
            <VRow>
              <VCol cols="12" sm="6">
                <div class="info-item">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ t('hr.employees.department') }}</span>
                  <div class="d-flex align-center gap-3 mt-1">
                    <VIcon icon="tabler-hierarchy-2" size="20" color="primary" />
                    <span class="text-h6">{{ employee.department?.name || '—' }}</span>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="6">
                <div class="info-item">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ t('hr.employees.designation') }}</span>
                  <div class="d-flex align-center gap-3 mt-1">
                    <VIcon icon="tabler-id-badge-2" size="20" color="secondary" />
                    <span class="text-h6">{{ employee.designation?.name_ar || employee.designation?.name || '—' }}</span>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="6">
                <div class="info-item">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ t('hr.employees.employmentType.label') }}</span>
                  <div class="d-flex align-center gap-3 mt-1">
                    <VIcon icon="tabler-file-certificate" size="20" color="info" />
                    <span class="text-h6">{{ getEmploymentTypeLabel(employee.employment_type) }}</span>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="6">
                <div class="info-item">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ t('hr.employees.joiningDate') }}</span>
                  <div class="d-flex align-center gap-3 mt-1">
                    <VIcon icon="tabler-calendar-event" size="20" color="success" />
                    <span class="text-h6">{{ employee.joining_date ? formatDate(employee.joining_date) : '—' }}</span>
                  </div>
                </div>
              </VCol>

              <VCol v-if="canViewSalary" cols="12" sm="6">
                <div class="info-item">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ payRateLabel(employee.pay_type) ?? t('hr.employees.basicSalary') }}</span>
                  <div class="d-flex align-center gap-3 mt-1">
                    <VIcon icon="tabler-currency-riyals" size="20" color="warning" />
                    <span class="text-h6 font-weight-bold text-warning">{{ employee.salary ? `${new Intl.NumberFormat().format(employee.salary)} ${t('Currency.EGP')}${payUnit(employee.pay_type)}` : '—' }}</span>
                  </div>
                </div>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>

        <VCard class="mb-6">
          <VCardTitle class="d-flex align-center gap-2">
            <VIcon icon="tabler-shield-check" color="primary" size="22" />
            <span class="font-weight-bold">التأمينات</span>
          </VCardTitle>
          <VDivider />
          <VCardText>
            <VRow>
              <VCol cols="12" sm="6">
                <div class="font-weight-bold mb-1">
                  التأمين الاجتماعي: {{ employee.social_insured ? 'مؤمَّن' : 'غير مؤمَّن' }}
                </div>
                <template v-if="employee.social_insured">
                  <div>الرقم التأميني: {{ employee.social_insurance_number || '—' }}</div>
                  <div>تاريخ البدء: {{ employee.social_insurance_start_date ? formatDate(employee.social_insurance_start_date) : '—' }}</div>
                  <template v-if="insurance?.shares">
                    <div>أجر الاشتراك (الشريحة): {{ employee.social_insurable_wage }}</div>
                    <div>حصة الموظف: {{ insurance.shares.social_employee }} · حصة الشركة: {{ insurance.shares.social_employer }}</div>
                  </template>
                </template>
              </VCol>
              <VCol cols="12" sm="6">
                <div class="font-weight-bold mb-1">
                  التأمين الطبي: {{ employee.medical_insured ? 'مؤمَّن' : 'غير مؤمَّن' }}
                </div>
                <template v-if="employee.medical_insured">
                  <div>رقم البطاقة: {{ employee.medical_card_number || '—' }}</div>
                  <div>الفئة: {{ insurance?.plan || '—' }}</div>
                  <div>تاريخ البدء: {{ employee.medical_insurance_start_date ? formatDate(employee.medical_insurance_start_date) : '—' }}</div>
                  <div v-if="insurance?.shares">
                    حصة الموظف: {{ insurance.shares.medical_employee }} · حصة الشركة: {{ insurance.shares.medical_employer }}
                  </div>
                </template>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>

        <!-- Stats Section -->
        <VRow>
          <VCol cols="12" sm="4">
            <VCard class="pa-6 text-center h-100">
              <VAvatar color="primary" variant="tonal" size="48" class="mb-3">
                <VIcon icon="tabler-calendar-stats" size="24" />
              </VAvatar>
              <div class="text-h4 font-weight-bold">
                {{ employee.attendances?.length || 0 }}
              </div>
              <div class="text-body-2 text-medium-emphasis">
                {{ t('hr.employees.attendanceDays') }}
              </div>
            </VCard>
          </VCol>
          <VCol cols="12" sm="4">
            <VCard class="pa-6 text-center h-100">
              <VAvatar color="warning" variant="tonal" size="48" class="mb-3">
                <VIcon icon="tabler-plane-departure" size="24" />
              </VAvatar>
              <div class="text-h4 font-weight-bold">
                {{ employee.leaves?.length || 0 }}
              </div>
              <div class="text-body-2 text-medium-emphasis">
                {{ t('hr.employees.leaves') }}
              </div>
            </VCard>
          </VCol>
          <VCol v-if="canViewSalary" cols="12" sm="4">
            <VCard class="pa-6 text-center h-100">
              <VAvatar color="success" variant="tonal" size="48" class="mb-1">
                <VIcon icon="tabler-wallet" size="24" />
              </VAvatar>
              <div class="text-h4 font-weight-bold">
                {{ employee.salaries?.length || 0 }}
              </div>
              <div class="text-body-2 text-medium-emphasis">
                {{ t('hr.employees.payroll') }}
              </div>
            </VCard>
          </VCol>
        </VRow>

        <VCard class="mt-6">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-timeline-event" color="warning" class="opacity-70" />
            <span class="font-weight-bold">حركة التأخير والخصم - الشهر الحالي</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-6">
            <VRow class="mb-4">
              <VCol cols="12" sm="6" md="3">
                <VCard variant="tonal" color="warning" class="pa-4 text-center h-100">
                  <div class="text-caption">
                    إجمالي دقائق التأخير
                  </div>
                  <div class="text-h5 font-weight-bold">
                    {{ attendanceLateSummary?.total_late_minutes ?? 0 }}
                  </div>
                </VCard>
              </VCol>
              <VCol cols="12" sm="6" md="3">
                <VCard variant="tonal" color="info" class="pa-4 text-center h-100">
                  <div class="text-caption">
                    الدقائق المحتسبة بعد المرونة
                  </div>
                  <div class="text-h5 font-weight-bold">
                    {{ attendanceLateSummary?.total_effective_late_minutes ?? 0 }}
                  </div>
                </VCard>
              </VCol>
              <VCol v-if="canViewSalary" cols="12" sm="6" md="3">
                <VCard variant="tonal" color="error" class="pa-4 text-center h-100">
                  <div class="text-caption">
                    خصم التأخير
                  </div>
                  <div class="text-h6 font-weight-bold">
                    {{ formatMoney(attendanceLateSummary?.total_late_deduction) }}
                  </div>
                </VCard>
              </VCol>
              <VCol cols="12" sm="6" md="3">
                <VCard variant="tonal" :color="attendanceLateSummary?.strict_mode ? 'error' : 'success'" class="pa-4 text-center h-100">
                  <div class="text-caption">
                    سياسة الانضباط
                  </div>
                  <div class="text-body-1 font-weight-bold">
                    {{ attendanceLateSummary?.strict_mode ? 'التزام بالدقيقة' : `مرونة ${attendanceLateSummary?.grace_minutes ?? 0} دقيقة` }}
                  </div>
                </VCard>
              </VCol>
            </VRow>

            <div class="mobile-late-list d-md-none">
              <DsEmptyState
                v-if="!(attendanceLateSummary?.late_movements?.length)"
                compact
                title="لا تأخير هذا الشهر"
                description="لم تُسجّل حالات تأخير ضمن الشهر المعروض."
                icon="tabler-clock-check"
              />
              <VCard
                v-for="row in attendanceLateSummary?.late_movements || []"
                :key="row.id"
                variant="outlined"
                class="mb-3 pa-3"
              >
                <div class="d-flex justify-space-between align-center">
                  <div class="font-weight-medium">
                    {{ row.date || '—' }}
                  </div>
                  <VChip size="small" color="warning" variant="tonal">
                    {{ row.late_minutes }} دقيقة
                  </VChip>
                </div>
                <div class="text-caption text-medium-emphasis mt-2">
                  الدخول: {{ row.check_in || '—' }}
                </div>
                <div v-if="canViewSalary" class="text-caption text-medium-emphasis">
                  خصم: {{ formatMoney(row.deduction_amount) }}
                </div>
              </VCard>
            </div>

            <VTable class="d-none d-md-table">
              <thead>
                <tr>
                  <th>التاريخ</th>
                  <th>وقت الدخول</th>
                  <th>التأخير (د)</th>
                  <th>سماح (د)</th>
                  <th>المحتسب (د)</th>
                  <th v-if="canViewSalary">الخصم</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in attendanceLateSummary?.late_movements || []" :key="row.id">
                  <td>{{ row.date || '—' }}</td>
                  <td>{{ row.check_in || '—' }}</td>
                  <td>{{ row.late_minutes }}</td>
                  <td>{{ row.grace_applied_minutes }}</td>
                  <td>{{ row.effective_late_minutes }}</td>
                  <td v-if="canViewSalary" class="text-error font-weight-medium">
                    {{ formatMoney(row.deduction_amount) }}
                  </td>
                </tr>
                <tr v-if="!(attendanceLateSummary?.late_movements?.length)">
                  <td colspan="6" class="pa-0">
                    <DsEmptyState
                      compact
                      title="لا تأخير هذا الشهر"
                      description="لم تُسجّل حالات تأخير ضمن الشهر المعروض."
                      icon="tabler-clock-check"
                    />
                  </td>
                </tr>
              </tbody>
            </VTable>
          </VCardText>
        </VCard>

        <VCard v-if="performance" class="mt-6">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-chart-bar" color="success" class="opacity-70" />
            <span class="font-weight-bold">مؤشرات الأداء - شهر {{ performance.month }}/{{ performance.year }}</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="d-flex flex-wrap gap-6 pa-6">
            <div><div class="text-caption">درجة الأداء من 100</div><div class="text-h5 font-weight-bold">{{ performance.attendance_percentage ? Number(performance.performance_score) : '-' }}</div></div>
            <div><div class="text-caption">نسبة الحضور</div><div class="text-h5 font-weight-bold">{{ performance.attendance_percentage }}%</div></div>
            <div><div class="text-caption">مرات التأخير</div><div class="text-h5 font-weight-bold">{{ performance.late_count }}</div></div>
            <div><div class="text-caption">أيام الإجازة</div><div class="text-h5 font-weight-bold">{{ performance.leave_days }}</div></div>
            <div><div class="text-caption">التقديرات</div><div class="text-h5 font-weight-bold">{{ performance.total_appreciations }}</div></div>
          </VCardText>
        </VCard>

        <!-- العقوبات مخفية بطلب العميل -->
        <VCard v-if="false" class="mt-6">
          <VCardTitle class="px-6 py-4 d-flex align-center justify-space-between flex-wrap gap-2">
            <div class="d-flex align-center gap-2">
              <VIcon icon="tabler-gavel" color="error" class="opacity-70" />
              <span class="font-weight-bold">العقوبات</span>
            </div>
            <VBtn v-if="canManagePenalties" color="primary" size="small" prepend-icon="tabler-plus" @click="router.visit(`/hr/penalties?user_id=${employee.id}`)">
              تسجيل عقوبة
            </VBtn>
          </VCardTitle>
          <VDivider />
          <PenaltyTable :rows="penalties ?? []" />
        </VCard>

        <!-- Employee Documents Card -->
        <VCard class="mt-6">
          <VCardTitle class="px-6 py-4 d-flex align-center justify-space-between flex-wrap gap-2">
            <div class="d-flex align-center gap-2">
              <VIcon icon="tabler-folder-open" color="info" class="opacity-70" />
              <span class="font-weight-bold">مستندات الموظف</span>
              <VChip v-if="documents?.length" size="x-small" color="info" variant="tonal" class="font-weight-bold">
                {{ documents.length }}
              </VChip>
            </div>
            <VBtn
              v-if="canManageDocuments"
              color="primary"
              size="small"
              prepend-icon="tabler-upload"
              @click="openUploadDialog"
            >
              رفع مستند
            </VBtn>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-4 pa-sm-6">
            <div v-if="documents?.length" class="documents-grid">
              <div
                v-for="doc in documents"
                :key="doc.id"
                class="document-item"
              >
                <div class="document-item__icon" :class="`document-item__icon--${documentTypeColors[doc.document_type] || 'secondary'}`">
                  <VIcon :icon="documentFileIcon(doc)" size="26" />
                </div>
                <div class="document-item__body">
                  <div class="d-flex align-center gap-2 flex-wrap">
                    <span class="document-item__name" :title="doc.original_filename">{{ doc.name }}</span>
                    <VChip
                      size="x-small"
                      :color="documentTypeColors[doc.document_type] || 'secondary'"
                      variant="tonal"
                      class="font-weight-bold flex-shrink-0"
                    >
                      {{ doc.type_label }}
                    </VChip>
                  </div>
                  <div class="text-caption text-medium-emphasis mt-1">
                    {{ doc.formatted_file_size }}
                    <template v-if="doc.created_at"> · {{ formatDate(doc.created_at) }}</template>
                    <template v-if="doc.uploader_name"> · بواسطة {{ doc.uploader_name }}</template>
                  </div>
                  <div v-if="doc.notes" class="text-caption text-medium-emphasis mt-1 document-item__notes">
                    {{ doc.notes }}
                  </div>
                </div>
                <div class="document-item__actions">
                  <VTooltip v-if="doc.is_image || doc.is_pdf" text="معاينة" location="top">
                    <template #activator="{ props: tp }">
                      <VBtn
                        v-bind="tp"
                        icon
                        variant="tonal"
                        color="info"
                        size="x-small"
                        :href="documentViewUrl(doc)"
                        target="_blank"
                        rel="noopener"
                      >
                        <VIcon icon="tabler-eye" size="16" />
                      </VBtn>
                    </template>
                  </VTooltip>
                  <VTooltip text="تحميل" location="top">
                    <template #activator="{ props: tp }">
                      <VBtn
                        v-bind="tp"
                        icon
                        variant="tonal"
                        color="primary"
                        size="x-small"
                        :href="documentDownloadUrl(doc)"
                      >
                        <VIcon icon="tabler-download" size="16" />
                      </VBtn>
                    </template>
                  </VTooltip>
                  <VTooltip v-if="canManageDocuments" text="حذف" location="top">
                    <template #activator="{ props: tp }">
                      <VBtn
                        v-bind="tp"
                        icon
                        variant="tonal"
                        color="error"
                        size="x-small"
                        @click="deleteDocument(doc)"
                      >
                        <VIcon icon="tabler-trash" size="16" />
                      </VBtn>
                    </template>
                  </VTooltip>
                </div>
              </div>
            </div>
            <DsEmptyState
              v-else
              compact
              title="لا توجد مستندات"
              description="ارفع صورة البطاقة، عقد العمل، أو أي مستندات أخرى تخص الموظف."
              icon="tabler-folder-open"
            >
              <VBtn
                v-if="canManageDocuments"
                color="primary"
                prepend-icon="tabler-upload"
                @click="openUploadDialog"
              >
                رفع أول مستند
              </VBtn>
            </DsEmptyState>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Personal Information Card -->
      <VCol cols="12" md="4">
        <!-- Roles & Permissions Card -->
        <VCard v-if="employee.roles !== undefined" class="mb-6">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-shield-lock" color="primary" class="opacity-70" />
            <span class="font-weight-bold">الأدوار والصلاحيات</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-6">
            <div v-if="employee.roles?.length" class="d-flex flex-wrap gap-2 mb-3">
              <VChip
                v-for="r in employee.roles"
                :key="r.id"
                size="small"
                color="primary"
                variant="tonal"
                prepend-icon="tabler-user"
              >
                {{ r.name_ar || r.name || r.slug }}
              </VChip>
            </div>
            <DsEmptyState
              v-else
              compact
              :premium="false"
              title="لا أدوار معيّنة"
              description="الصلاحيات تُحدد حسب الدور عند الربط."
              icon="tabler-shield-off"
            />
            <div v-if="effective_permissions?.length" class="mt-4">
              <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-2">الصلاحيات الفعالة ({{ effective_permissions.length }})</span>
              <div class="d-flex flex-wrap gap-1">
                <VChip
                  v-for="slug in effective_permissions.slice(0, 20)"
                  :key="slug"
                  size="x-small"
                  color="success"
                  variant="tonal"
                >
                  {{ slug }}
                </VChip>
                <VChip v-if="effective_permissions.length > 20" size="x-small" variant="text">
                  +{{ effective_permissions.length - 20 }}
                </VChip>
              </div>
            </div>
            <VBtn
              v-if="canManageAccess"
              block
              variant="outlined"
              color="primary"
              class="mt-4"
              prepend-icon="tabler-settings"
              @click="isUserAccessDialogVisible = true"
            >
              {{ canEditAccess ? 'إدارة الصلاحيات المتقدمة' : 'عرض الصلاحيات' }}
            </VBtn>
          </VCardText>
        </VCard>

        <VCard class="sticky-top">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-user-circle" color="secondary" class="opacity-70" />
            <span class="font-weight-bold">{{ t('hr.employees.personalInformation') }}</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-6">
            <div class="d-flex flex-column gap-6">
              <div class="info-block">
                <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-1">{{ t('hr.employees.phoneNumber') }}</span>
                <div class="d-flex align-center gap-2">
                  <VIcon icon="tabler-phone" size="18" color="medium-emphasis" />
                  <span class="text-body-1 font-weight-medium">{{ employee.phone || '—' }}</span>
                </div>
              </div>

              <div class="info-block">
                <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-1">{{ t('hr.employees.birthDate') }}</span>
                <div class="d-flex align-center gap-2">
                  <VIcon icon="tabler-cake" size="18" color="medium-emphasis" />
                  <span class="text-body-1 font-weight-medium">{{ employee.date_of_birth ? formatDate(employee.date_of_birth) : '—' }}<template v-if="ageFrom(employee.date_of_birth) !== null"> ({{ ageFrom(employee.date_of_birth) }} سنة)</template></span>
                </div>
              </div>

              <div v-for="item in profileRows" :key="item.label" class="info-block">
                <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-1">{{ item.label }}</span>
                <div class="d-flex align-center gap-2">
                  <VIcon :icon="item.icon" size="18" color="medium-emphasis" />
                  <span class="text-body-1 font-weight-medium">{{ item.value ?? '—' }}</span>
                </div>
              </div>

              <div class="info-block">
                <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-1">{{ t('hr.employees.address') }}</span>
                <div class="d-flex align-center gap-2">
                  <VIcon icon="tabler-map-pin" size="18" color="medium-emphasis" />
                  <span class="text-body-1 font-weight-medium">{{ employee.address || '—' }}</span>
                </div>
              </div>

              <VDivider />

              <div class="info-block">
                <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-2">{{ t('CreatedAt') }}</span>
                <div class="text-caption text-medium-emphasis">
                  {{ formatDate(employee.created_at) }}
                </div>
              </div>
            </div>
          </VCardText>
        </VCard>

        <VCard v-if="employeeCredentials" class="mt-6">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-key" color="warning" class="opacity-70" />
            <span class="font-weight-bold">بيانات دخول الموظف</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-6">
            <div class="text-caption text-medium-emphasis mb-4">
              هذه البيانات ظاهرة لك حسب صلاحية
              <code>hr.employees.copy_credentials</code>
            </div>

            <VTextField
              :model-value="employeeCredentials.email"
              label="البريد الإلكتروني"
              variant="outlined"
              readonly
              append-inner-icon="tabler-copy"
              @click:append-inner="copyText(employeeCredentials.email)"
            />

            <VTextField
              :model-value="employeeCredentials.password"
              label="كلمة المرور"
              variant="outlined"
              readonly
              append-inner-icon="tabler-copy"
              class="mt-3"
              @click:append-inner="copyText(employeeCredentials.password)"
            />
          </VCardText>
        </VCard>

        <VCard v-if="canViewSalary" class="mt-6">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-calculator" color="success" class="opacity-70" />
            <span class="font-weight-bold">ملخص الراتب المتوقع (بعد تطبيق الاسكيما)</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-6">
            <div class="text-caption text-medium-emphasis mb-3">
              الشهر: {{ payrollPreview?.month || '—' }} / {{ payrollPreview?.year || '—' }}
              <template v-if="payrollPreview?.pay_basis"> — {{ payrollPreview.pay_basis }}</template>
            </div>

            <div class="d-flex flex-column gap-3">
              <div class="salary-row d-flex justify-space-between">
                <span>إجمالي المستحقات</span>
                <strong class="text-success">{{ formatMoney(payrollPreview?.total_income) }}</strong>
              </div>
              <div class="salary-row d-flex justify-space-between">
                <span>إجمالي الخصومات</span>
                <strong class="text-error">{{ formatMoney(payrollPreview?.total_deductions) }}</strong>
              </div>
              <VDivider />
              <div class="salary-row d-flex justify-space-between">
                <span>صافي المرتب المتوقع</span>
                <strong class="text-primary text-h6">{{ formatMoney(payrollPreview?.net_salary) }}</strong>
              </div>
            </div>

            <VExpansionPanels class="mt-4" variant="accordion">
              <VExpansionPanel>
                <VExpansionPanelTitle>تفاصيل الخصومات</VExpansionPanelTitle>
                <VExpansionPanelText>
                  <div class="text-body-2 d-flex justify-space-between py-1">
                    <span>خصم التأخير</span>
                    <span>{{ formatMoney(payrollPreview?.deduction_late) }}</span>
                  </div>
                  <div class="text-body-2 d-flex justify-space-between py-1">
                    <span>خصم السلف</span>
                    <span>{{ formatMoney(payrollPreview?.deduction_advance) }}</span>
                  </div>
                  <div class="text-body-2 d-flex justify-space-between py-1">
                    <span>خصم الإجازات</span>
                    <span>{{ formatMoney(payrollPreview?.deduction_leave) }}</span>
                  </div>
                  <div class="text-body-2 d-flex justify-space-between py-1">
                    <span>خصم سوء السلوك</span>
                    <span>{{ formatMoney(payrollPreview?.deduction_misconduct) }}</span>
                  </div>
                  <div class="text-body-2 d-flex justify-space-between py-1">
                    <span>خصم الغياب</span>
                    <span>{{ formatMoney(payrollPreview?.deduction_absence) }}</span>
                  </div>
                  <div class="text-body-2 d-flex justify-space-between py-1">
                    <span>خصومات أخرى</span>
                    <span>{{ formatMoney(payrollPreview?.deduction_other) }}</span>
                  </div>
                </VExpansionPanelText>
              </VExpansionPanel>
            </VExpansionPanels>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <UserAccessDialog
      v-model:is-dialog-visible="isUserAccessDialogVisible"
      :user="userForAccess"
      :can-edit="canEditAccess ?? false"
      @saved="() => router.reload()"
    />

    <!-- Upload Document Dialog -->
    <VDialog v-model="isUploadDialogVisible" max-width="520" persistent>
      <VCard class="upload-dialog-card">
        <VCardTitle class="px-6 py-4 d-flex align-center justify-space-between">
          <div class="d-flex align-center gap-2">
            <VIcon icon="tabler-upload" color="primary" />
            <span class="font-weight-bold">رفع مستند للموظف</span>
          </div>
          <VBtn icon variant="text" size="small" :disabled="isUploading" @click="isUploadDialogVisible = false">
            <VIcon icon="tabler-x" size="20" />
          </VBtn>
        </VCardTitle>
        <VDivider />
        <VCardText class="pa-6">
          <VAlert v-if="uploadError" type="error" variant="tonal" density="compact" class="mb-4">
            {{ uploadError }}
          </VAlert>

          <VSelect
            v-model="uploadType"
            :items="documentTypeOptions"
            label="نوع المستند *"
            variant="outlined"
            prepend-inner-icon="tabler-category"
            class="mb-4"
            hide-details
          />

          <VFileInput
            label="الملف (PDF، صور، Word، Excel — حتى 10MB) *"
            variant="outlined"
            prepend-icon=""
            prepend-inner-icon="tabler-paperclip"
            accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.zip"
            class="mb-4"
            hide-details
            show-size
            @update:model-value="onFileSelected"
          />

          <VTextField
            v-model="uploadName"
            label="اسم المستند (اختياري)"
            variant="outlined"
            prepend-inner-icon="tabler-tag"
            class="mb-4"
            hide-details
          />

          <VTextarea
            v-model="uploadNotes"
            label="ملاحظات (اختياري)"
            variant="outlined"
            rows="2"
            prepend-inner-icon="tabler-note"
            hide-details
          />
        </VCardText>
        <VDivider />
        <VCardActions class="px-6 py-4">
          <VSpacer />
          <VBtn variant="tonal" color="secondary" :disabled="isUploading" @click="isUploadDialogVisible = false">
            إلغاء
          </VBtn>
          <VBtn
            color="primary"
            variant="elevated"
            prepend-icon="tabler-upload"
            :loading="isUploading"
            @click="submitUpload"
          >
            رفع المستند
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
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

  .info-item {
    transition: transform 0.2s ease;
    &:hover {
      transform: translateX(-4px);
    }
  }

  /* مستندات الموظف */
  .documents-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 12px;

    @media (max-width: 599px) {
      grid-template-columns: 1fr;
    }
  }

  .document-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px;
    border-radius: 14px;
    border: 1px solid rgba(var(--v-border-color), 0.14);
    background: rgba(var(--v-theme-surface), 0.5);
    transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
    min-width: 0;

    &:hover {
      transform: translateY(-2px);
      border-color: rgba(var(--v-theme-primary), 0.3);
      box-shadow: 0 6px 18px rgba(var(--v-theme-primary), 0.1);
    }

    &__icon {
      width: 48px;
      height: 48px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;

      &--primary { background: rgba(var(--v-theme-primary), 0.12); color: rgb(var(--v-theme-primary)); }
      &--info { background: rgba(var(--v-theme-info), 0.12); color: rgb(var(--v-theme-info)); }
      &--warning { background: rgba(var(--v-theme-warning), 0.12); color: rgb(var(--v-theme-warning)); }
      &--success { background: rgba(var(--v-theme-success), 0.12); color: rgb(var(--v-theme-success)); }
      &--secondary { background: rgba(var(--v-theme-secondary), 0.12); color: rgb(var(--v-theme-secondary)); }
    }

    &__body {
      flex: 1;
      min-width: 0;
    }

    &__name {
      font-weight: 700;
      font-size: 0.9rem;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      max-width: 100%;
    }

    &__notes {
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }

    &__actions {
      display: flex;
      flex-direction: column;
      gap: 6px;
      flex-shrink: 0;

      @media (max-width: 599px) {
        flex-direction: row;
      }
    }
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
