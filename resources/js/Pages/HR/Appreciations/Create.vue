<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  awardTypes: Array<{
    id: number
    name: string
    name_ar?: string | null
    display_name: string
    icon?: string | null
    color?: string | null
    default_amount?: number | string | null
    type?: string | null
  }>
  employees: Array<{
    id: number
    name: string
    employee_code?: string | null
    designation_name?: string | null
    department_name?: string | null
  }>
}>()

const form = useForm({
  user_id: null as number | null,
  award_type_id: null as number | null,
  award_name: '',
  description: '',
  value: null as number | null,
  award_date: new Date().toLocaleDateString('en-CA'),
  achievement: '',
  notes: '',
  is_public: true,
  certificate: null as File | null,
})

const certificateFiles = ref<File[]>([])

const employeeItems = computed(() =>
  (props.employees || []).map((e) => {
    const main = `${e.name}${e.employee_code ? ` (${e.employee_code})` : ''}`
    const extra = [e.department_name, e.designation_name].filter(Boolean).join(' · ')
    return {
      value: e.id,
      title: extra ? `${main} — ${extra}` : main,
      raw: e,
    }
  }),
)

const awardTypeItems = computed(() =>
  (props.awardTypes || []).map(t => ({
    value: t.id,
    title: t.display_name || t.name,
    subtitle: t.type ? String(t.type) : undefined,
    raw: t,
  })),
)
const selectedAwardType = computed(() => props.awardTypes?.find(t => t.id === form.award_type_id) ?? null)
const selectedEmployee = computed(() => props.employees?.find(e => e.id === form.user_id) ?? null)

/** ملخص من السيرفر: تقديرات، مهام، إجازات، أداء */
const employeeContext = ref<{
  appreciations_ytd_count: number
  appreciations_ytd_value: number
  last_appreciation: { award_date: string; award_name: string; value: string | number | null } | null
  tasks_completed_ytd: number
  tasks_open: number
  leave_days_ytd: number
  performance_current_month: {
    performance_score: number
    attendance_percentage: number
    total_appreciations: number
    late_count: number
    leave_days: number
  } | null
} | null>(null)

const contextLoading = ref(false)
const contextError = ref<string | null>(null)

async function loadEmployeeContext(userId: number | null) {
  employeeContext.value = null
  contextError.value = null
  if (userId == null)
    return
  contextLoading.value = true
  try {
    const { data } = await window.axios.get('/hr/appreciations/employee-context', {
      params: { user_id: userId },
      headers: { Accept: 'application/json' },
    })
    if (data?.success && data?.data)
      employeeContext.value = data.data
    else
      contextError.value = 'تعذّر تحميل الملخص'
  }
  catch {
    contextError.value = 'تعذّر تحميل بيانات الموظف'
  }
  finally {
    contextLoading.value = false
  }
}

watch(
  () => form.user_id,
  (id) => {
    loadEmployeeContext(id)
  },
)

watch(
  () => form.award_type_id,
  (id) => {
    const t = props.awardTypes?.find(a => a.id === id)
    if (!t)
      return
    if (!form.award_name?.trim())
      form.award_name = t.display_name || t.name
    const def = t.default_amount != null && t.default_amount !== '' ? Number(t.default_amount) : 0
    if ((form.value === null || form.value === undefined || Number.isNaN(Number(form.value))) && def > 0)
      form.value = def
  },
)

function onCertificateInput(files: File | File[] | null) {
  const arr = files == null ? [] : Array.isArray(files) ? files : [files]
  certificateFiles.value = arr
  form.certificate = arr[0] ?? null
}

function formatMoney(n: number) {
  try {
    return new Intl.NumberFormat('ar-EG', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(n)
  }
  catch {
    return String(n)
  }
}

function submit() {
  form.transform((data) => {
    const out: Record<string, unknown> = { ...data }
    if (out.certificate == null)
      delete out.certificate
    return out
  }).post('/hr/appreciations', {
    forceFormData: true,
    preserveScroll: true,
  })
}
</script>

<template>
  <Head title="إضافة تقدير" />
  <div class="appreciation-create-page" dir="rtl">
    <VContainer fluid class="pa-4 pa-sm-6 appreciation-create-page__container">
      <div class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between gap-3 mb-4 mb-sm-6">
        <div class="min-w-0">
          <div class="d-flex align-center gap-2 mb-1">
            <a href="/hr/appreciations" class="text-decoration-none flex-shrink-0" aria-label="العودة لقائمة التقديرات">
              <VBtn icon variant="text" density="comfortable">
                <VIcon icon="tabler-arrow-right" />
              </VBtn>
            </a>
            <h1 class="text-h5 text-sm-h4 font-weight-bold text-truncate">
              إضافة تقدير / حافز
            </h1>
          </div>
          <p class="text-body-2 text-medium-emphasis mb-0 ps-1 ps-sm-0">
            اختر موظفاً معتمداً، راجع ملخص أدائه من النظام، ثم سجّل التقدير.
          </p>
        </div>
        <a href="/hr/appreciations" class="text-decoration-none align-self-stretch align-sm-auto">
          <VBtn variant="tonal" color="secondary" class="text-none" block>
            العودة للقائمة
          </VBtn>
        </a>
      </div>

      <VForm @submit.prevent="submit">
        <FormFeedbackSummary :inertia-form="form" />

        <VRow class="appreciation-create-page__grid">
          <!-- عمود الملخص: يظهر أولاً على الموبايل تحت العنوان، على الديسكتوب يمين -->
          <VCol cols="12" lg="4" order="2" order-lg="1">
            <VCard variant="outlined" class="appreciation-create-page__sticky-card h-100" rounded="lg">
              <VCardTitle class="text-subtitle-1 font-weight-bold d-flex align-center gap-2">
                <VIcon icon="tabler-chart-infographic" size="22" color="primary" />
                سياق الموظف
              </VCardTitle>
              <VCardText class="text-body-2">
                <template v-if="form.user_id == null">
                  <VAlert type="info" variant="tonal" density="compact" class="mb-0">
                    اختر موظفاً لعرض: تقديرات السنة، المهام، الإجازات، وأداء الشهر الحالي.
                  </VAlert>
                </template>
                <template v-else-if="contextLoading">
                  <div class="d-flex align-center justify-center py-8">
                    <VProgressCircular indeterminate color="primary" size="40" />
                  </div>
                </template>
                <template v-else-if="contextError">
                  <VAlert type="warning" variant="tonal" density="compact">
                    {{ contextError }}
                  </VAlert>
                </template>
                <template v-else-if="employeeContext">
                  <div class="d-flex flex-column gap-3">
                    <div class="context-stat-grid">
                      <div class="context-stat">
                        <span class="context-stat__label">تقديرات السنة</span>
                        <span class="context-stat__value">{{ employeeContext.appreciations_ytd_count }}</span>
                      </div>
                      <div class="context-stat">
                        <span class="context-stat__label">قيمة التقديرات (السنة)</span>
                        <span class="context-stat__value">{{ formatMoney(employeeContext.appreciations_ytd_value) }}</span>
                      </div>
                      <div class="context-stat">
                        <span class="context-stat__label">مهام مكتملة (السنة)</span>
                        <span class="context-stat__value">{{ employeeContext.tasks_completed_ytd }}</span>
                      </div>
                      <div class="context-stat">
                        <span class="context-stat__label">مهام جارية</span>
                        <span class="context-stat__value">{{ employeeContext.tasks_open }}</span>
                      </div>
                      <div class="context-stat context-stat--wide">
                        <span class="context-stat__label">أيام إجازة معتمدة (السنة)</span>
                        <span class="context-stat__value">{{ employeeContext.leave_days_ytd }}</span>
                      </div>
                    </div>

                    <VDivider class="my-1" />

                    <div v-if="employeeContext.performance_current_month" class="context-perf">
                      <div class="text-caption text-medium-emphasis mb-2">
                        أداء الشهر الحالي (محسوب من الحضور والتقديرات والإجازات)
                      </div>
                      <div class="d-flex flex-wrap gap-2">
                        <VChip size="small" variant="tonal" color="primary">
                          درجة: {{ employeeContext.performance_current_month.performance_score }}
                        </VChip>
                        <VChip size="small" variant="tonal">
                          حضور: {{ employeeContext.performance_current_month.attendance_percentage }}٪
                        </VChip>
                        <VChip size="small" variant="tonal">
                          تقديرات الشهر: {{ employeeContext.performance_current_month.total_appreciations }}
                        </VChip>
                      </div>
                    </div>
                    <VAlert
                      v-else
                      type="info"
                      variant="tonal"
                      density="compact"
                      class="mb-0"
                    >
                      لا يوجد سجل أداء محسوب لهذا الشهر بعد؛ سيُحدَّث تلقائياً بعد الحفظ.
                    </VAlert>

                    <template v-if="employeeContext.last_appreciation">
                      <VDivider />
                      <div class="text-caption text-medium-emphasis">
                        آخر تقدير: <strong>{{ employeeContext.last_appreciation.award_name }}</strong>
                        — {{ employeeContext.last_appreciation.award_date }}
                      </div>
                    </template>
                  </div>
                </template>
              </VCardText>
            </VCard>
          </VCol>

          <VCol cols="12" lg="8" order="1" order-lg="2">
            <VCard variant="flat" class="appreciation-create-page__main-card" rounded="lg">
              <VCardText class="pa-4 pa-sm-6">
                <h2 class="text-subtitle-1 font-weight-bold mb-4">
                  بيانات التقدير
                </h2>

                <VAlert type="info" variant="tonal" density="comfortable" class="mb-4">
                  عند الحفظ سيتم إنشاء شهادة PDF احترافية تلقائيا إذا لم يتم رفع ملف شهادة يدوي.
                </VAlert>

                <VRow dense>
                  <VCol cols="12" md="6">
                    <VAutocomplete
                      v-model="form.user_id"
                      :items="employeeItems"
                      item-title="title"
                      item-value="value"
                      label="الموظف *"
                      placeholder="ابحث بالاسم أو الكود..."
                      clearable
                      autocomplete="off"
                      density="comfortable"
                      variant="outlined"
                      hide-no-data
                      :error-messages="form.errors.user_id"
                      :loading="contextLoading"
                    />
                  </VCol>
                  <VCol cols="12" md="6">
                    <VAutocomplete
                      v-model="form.award_type_id"
                      :items="awardTypeItems"
                      item-title="title"
                      item-value="value"
                      label="نوع التقدير *"
                      density="comfortable"
                      variant="outlined"
                      clearable
                      :error-messages="form.errors.award_type_id"
                    />
                  </VCol>

                  <VCol cols="12">
                    <VTextField
                      v-model="form.award_name"
                      label="اسم التقدير الظاهر *"
                      density="comfortable"
                      variant="outlined"
                      maxlength="255"
                      counter
                      :error-messages="form.errors.award_name"
                    />
                  </VCol>
                  <VCol cols="12">
                    <VTextarea
                      v-model="form.description"
                      label="الوصف *"
                      rows="3"
                      auto-grow
                      density="comfortable"
                      variant="outlined"
                      :error-messages="form.errors.description"
                    />
                  </VCol>
                  <VCol cols="12" sm="6">
                    <VTextField
                      v-model.number="form.value"
                      type="number"
                      label="القيمة المالية (اختياري)"
                      density="comfortable"
                      variant="outlined"
                      min="0"
                      step="0.01"
                      hint="يُقترح تلقائياً من نوع التقدير إن وُجدت قيمة افتراضية"
                      persistent-hint
                      :error-messages="form.errors.value"
                    />
                  </VCol>
                  <VCol cols="12" sm="6">
                    <AppDateTimePicker
                      v-model="form.award_date"
                      label="تاريخ التقدير *"
                      density="comfortable"
                      variant="outlined"
                      :error-messages="form.errors.award_date"
                    />
                  </VCol>
                  <VCol cols="12">
                    <VTextField
                      v-model="form.achievement"
                      label="الإنجاز / سبب المنح *"
                      density="comfortable"
                      variant="outlined"
                      maxlength="500"
                      counter
                      :error-messages="form.errors.achievement"
                    />
                  </VCol>
                  <VCol cols="12">
                    <VTextarea
                      v-model="form.notes"
                      label="ملاحظات داخلية"
                      rows="2"
                      auto-grow
                      density="comfortable"
                      variant="outlined"
                      :error-messages="form.errors.notes"
                    />
                  </VCol>
                  <VCol cols="12">
                    <VFileInput
                      :model-value="certificateFiles"
                      label="شهادة أو مرفق (PDF / صورة)"
                      accept=".pdf,image/png,image/jpeg,image/jpg"
                      prepend-icon="tabler-certificate"
                      show-size
                      density="comfortable"
                      variant="outlined"
                      clearable
                      :error-messages="form.errors.certificate"
                      @update:model-value="onCertificateInput"
                    />
                  </VCol>
                  <VCol cols="12">
                    <VSwitch
                      v-model="form.is_public"
                      color="primary"
                      inset
                      label="عرض على لوحة التقديرات العامة"
                      :error-messages="form.errors.is_public"
                    />
                  </VCol>
                </VRow>

                <VDivider class="my-4" />

                <div class="certificate-preview mb-4">
                  <div class="certificate-preview__frame">
                    <div class="certificate-preview__header">
                      معاينة الشهادة
                    </div>
                    <div class="certificate-preview__body">
                      <div class="certificate-preview__title">
                        شهادة تقدير
                      </div>
                      <div class="certificate-preview__recipient">
                        {{ selectedEmployee?.name || 'اسم الموظف' }}
                      </div>
                      <div class="certificate-preview__text">
                        تقديرا لـ <strong>{{ form.award_name || selectedAwardType?.display_name || 'الإنجاز المتميز' }}</strong>
                      </div>
                      <div class="certificate-preview__text">
                        {{ form.achievement || form.description || 'سيتم عرض نص الإنجاز هنا' }}
                      </div>
                    </div>
                  </div>
                </div>

                <div class="d-flex flex-column flex-sm-row gap-2 gap-sm-3">
                  <VBtn
                    type="submit"
                    color="primary"
                    size="large"
                    class="text-none flex-grow-1 flex-sm-grow-0"
                    :loading="form.processing"
                    block
                  >
                    حفظ التقدير
                  </VBtn>
                  <a href="/hr/appreciations" class="text-decoration-none d-flex flex-grow-1 flex-sm-grow-0">
                    <VBtn variant="outlined" color="secondary" size="large" class="text-none flex-grow-1" block>
                      إلغاء
                    </VBtn>
                  </a>
                </div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>
      </VForm>
    </VContainer>
  </div>
</template>

<style scoped>
.appreciation-create-page {
  min-height: 100%;
  background: rgb(var(--v-theme-surface));
}

.appreciation-create-page__container {
  max-width: 1200px;
  margin-inline: auto;
}

.appreciation-create-page__main-card {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);
}

.appreciation-create-page__sticky-card {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

@media (min-width: 1280px) {
  .appreciation-create-page__sticky-card {
    position: sticky;
    top: 1rem;
  }
}

.context-stat-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0.75rem;
}

.context-stat {
  padding: 0.65rem 0.75rem;
  border-radius: 10px;
  background: rgba(var(--v-theme-on-surface), 0.04);
}

.context-stat--wide {
  grid-column: 1 / -1;
}

.context-stat__label {
  display: block;
  font-size: 0.7rem;
  color: rgba(var(--v-theme-on-surface), 0.65);
  margin-bottom: 0.25rem;
}

.context-stat__value {
  font-weight: 700;
  font-size: 1rem;
  word-break: break-word;
}

.context-perf {
  padding-top: 0.25rem;
}

.certificate-preview__frame {
  border: 2px solid var(--brand-primary);
  border-radius: 14px;
  background: linear-gradient(180deg, #f8fbff 0%, #ffffff 100%);
  overflow: hidden;
}

.certificate-preview__header {
  padding: 0.45rem 0.9rem;
  font-weight: 700;
  color: var(--brand-primary);
  border-bottom: 1px solid rgba(var(--brand-primary-rgb), 0.22);
}

.certificate-preview__body {
  padding: 1rem;
  text-align: center;
}

.certificate-preview__title {
  font-size: 1.25rem;
  font-weight: 800;
  margin-bottom: 0.45rem;
}

.certificate-preview__recipient {
  font-size: 1.1rem;
  font-weight: 700;
  color: #0b3d91;
  margin-bottom: 0.35rem;
}

.certificate-preview__text {
  font-size: 0.9rem;
  color: rgba(var(--v-theme-on-surface), 0.8);
  line-height: 1.7;
}

@media (max-width: 600px) {
  .appreciation-create-page__container {
    padding-inline: 0.5rem !important;
  }

  .certificate-preview__body {
    padding: 0.75rem;
  }
}
</style>
