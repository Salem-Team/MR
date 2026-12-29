<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

interface KpiUiForm {
  calculationTypeOptions: Array<{ title: string; value: string }>
  calculationRuleOptions: Array<{ title: string; value: string }>
  performanceDirectionOptions: Array<{ title: string; value: string }>
  hrMetricOptions: Array<{ title: string; value: string }>
  unitOptions: Array<{ title: string; value: string }>
  periodTypeOptions: Array<{ title: string; value: string }>
  projectScopedRuleTypes: string[]
  defaultCalculationRule: Record<string, any>
  defaults: { target_value: number; unit: string }
}

const props = defineProps<{
  kpi: {
    id: number
    name: string
    description: string | null
    department_id: number | null
    calculation_type: string
    calculation_rule: any
    target_value: number
    unit: string
    is_active: boolean
    periods: Array<{
      id: number
      name: string
      period_type: string
      start_date: string
      end_date: string
      target_value: number
      order: number
    }>
  }
  departments: Array<{ id: number; name: string }>
  tasks: Array<{ id: number; name: string; status: string; assigned_to: number | null }>
  projects?: Array<{ id: number; name: string; code?: string | null }>
  kpiUi: KpiUiForm
}>()

function fallbackRule() {
  return JSON.parse(JSON.stringify(props.kpiUi.defaultCalculationRule ?? {})) as Record<string, any>
}

const form = useForm({
  name: props.kpi.name,
  description: props.kpi.description || '',
  department_id: props.kpi.department_id,
  calculation_type: props.kpi.calculation_type,
  calculation_rule: props.kpi.calculation_rule || fallbackRule(),
  target_value: props.kpi.target_value,
  unit: props.kpi.unit,
  is_active: props.kpi.is_active,
  periods: props.kpi.periods?.map(p => ({
    name: p.name,
    period_type: p.period_type,
    start_date: p.start_date,
    end_date: p.end_date,
    target_value: p.target_value,
  })) || [],
})

const showPeriodsSection = ref(props.kpi.periods && props.kpi.periods.length > 0)
const periodType = ref('month')
const year = ref(new Date().getFullYear())

const calculationTypeOptions = computed(() => props.kpiUi.calculationTypeOptions ?? [])
const calculationRuleOptions = computed(() => props.kpiUi.calculationRuleOptions ?? [])
const performanceDirectionOptions = computed(() => props.kpiUi.performanceDirectionOptions ?? [])
const hrMetricOptions = computed(() => props.kpiUi.hrMetricOptions ?? [])
const unitOptions = computed(() => props.kpiUi.unitOptions ?? [])
const periodTypeOptions = computed(() => props.kpiUi.periodTypeOptions ?? [])
const projectScopedRuleTypes = computed(() => props.kpiUi.projectScopedRuleTypes ?? [])

const departmentOptions = computed(() => [
  { title: 'اختر الإدارة', value: null },
  ...props.departments.map(dept => ({ title: dept.name, value: dept.id })),
])

const projectOptions = computed(() => [
  { title: 'كل المشاريع', value: null },
  ...(props.projects ?? []).map(p => ({ title: p.code ? `${p.name} (${p.code})` : p.name, value: p.id })),
])

function generatePeriods() {
  if (periodType.value === 'year') {
    form.periods = []
    for (let i = 1; i <= 12; i++) {
      const startDate = new Date(year.value, i - 1, 1)
      const endDate = new Date(year.value, i, 0)
      form.periods.push({
        name: `شهر ${i}`,
        period_type: 'month',
        start_date: startDate.toLocaleDateString('en-CA'),
        end_date: endDate.toLocaleDateString('en-CA'),
        target_value: form.target_value,
      })
    }
  }
  else if (periodType.value === 'quarter') {
    form.periods = []
    for (let i = 0; i < 4; i++) {
      const quarterStartMonth = i * 3
      const startDate = new Date(year.value, quarterStartMonth, 1)
      const endDate = new Date(year.value, quarterStartMonth + 3, 0)
      form.periods.push({
        name: `ربع ${i + 1}`,
        period_type: 'quarter',
        start_date: startDate.toLocaleDateString('en-CA'),
        end_date: endDate.toLocaleDateString('en-CA'),
        target_value: form.target_value,
      })
    }
  }
  showPeriodsSection.value = true
}

function addCustomPeriod() {
  form.periods.push({
    name: '',
    period_type: 'custom',
    start_date: '',
    end_date: '',
    target_value: form.target_value,
  })
  showPeriodsSection.value = true
}

function removePeriod(index: number) {
  form.periods.splice(index, 1)
}

function submit() {
  form.put(`/kpis/${props.kpi.id}`, {
    preserveScroll: true,
    onSuccess: () => {
      router.visit(`/kpis/${props.kpi.id}`)
    },
  })
}
</script>

<template>
  <Head title="تعديل مؤشر الأداء" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle>تعديل مؤشر الأداء</VCardTitle>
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
                  label="اسم المؤشر *"
                  required
                  :error-messages="form.errors.name"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.department_id"
                  :items="departmentOptions"
                  label="الإدارة (اختياري)"
                  :error-messages="form.errors.department_id"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.description"
                  label="الوصف"
                  rows="3"
                  :error-messages="form.errors.description"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.calculation_type"
                  :items="calculationTypeOptions"
                  label="نوع الحساب *"
                  required
                  :error-messages="form.errors.calculation_type"
                />
              </VCol>

              <VCol
                v-if="form.calculation_type === 'dynamic'"
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.calculation_rule.type"
                  :items="calculationRuleOptions"
                  label="مصدر البيانات / قاعدة الحساب *"
                  :error-messages="form.errors['calculation_rule.type']"
                />
              </VCol>

              <VCol
                v-if="form.calculation_type === 'dynamic'"
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.calculation_rule.performance_direction"
                  :items="performanceDirectionOptions"
                  label="اتجاه الأداء المستهدف"
                />
              </VCol>

              <VCol
                v-if="form.calculation_type === 'dynamic' && projectScopedRuleTypes.includes(form.calculation_rule.type)"
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.calculation_rule.project_id"
                  :items="projectOptions"
                  label="مشروع (اختياري)"
                  clearable
                />
              </VCol>

              <VCol
                v-if="form.calculation_type === 'dynamic' && form.calculation_rule.type === 'hr_employee_performance_avg'"
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.calculation_rule.metric"
                  :items="hrMetricOptions"
                  label="حقل الأداء"
                />
              </VCol>

              <VCol
                v-if="form.calculation_type === 'dynamic' && form.calculation_rule.type === 'hr_attendance_rate'"
                cols="12"
                md="6"
              >
                <VSwitch
                  v-model="form.calculation_rule.count_incomplete_as_present"
                  label="اعتبار الحضور غير المكتمل كحضور"
                  color="primary"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.target_value"
                  label="القيمة المستهدفة *"
                  type="number"
                  required
                  :error-messages="form.errors.target_value"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.unit"
                  :items="unitOptions"
                  label="وحدة القياس *"
                  required
                  :error-messages="form.errors.unit"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <VSwitch
                  v-model="form.is_active"
                  label="نشط"
                  color="success"
                />
              </VCol>

              <!-- Periods Section -->
              <VCol cols="12">
                <VDivider class="my-4" />
                <div class="d-flex align-center justify-space-between mb-4">
                  <VCardTitle class="pa-0">
                    المراحل/الفترات الزمنية
                  </VCardTitle>
                  <div class="d-flex gap-2">
                    <VBtn
                      variant="tonal"
                      prepend-icon="tabler-calendar"
                      @click="generatePeriods"
                    >
                      توليد فترات
                    </VBtn>
                    <VBtn
                      variant="tonal"
                      prepend-icon="tabler-plus"
                      @click="addCustomPeriod"
                    >
                      إضافة فترة مخصصة
                    </VBtn>
                  </div>
                </div>

                <VCard
                  v-if="showPeriodsSection"
                  variant="outlined"
                  class="mb-4"
                >
                  <VCardText>
                    <VRow class="mb-4">
                      <VCol
                        cols="12"
                        md="4"
                      >
                        <AppSelect
                          v-model="periodType"
                          :items="periodTypeOptions"
                          label="نوع الفترة"
                        />
                      </VCol>
                      <VCol
                        cols="12"
                        md="4"
                      >
                        <AppTextField
                          v-model.number="year"
                          label="السنة"
                          type="number"
                        />
                      </VCol>
                      <VCol
                        cols="12"
                        md="4"
                      >
                        <VBtn
                          color="primary"
                          @click="generatePeriods"
                        >
                          توليد
                        </VBtn>
                      </VCol>
                    </VRow>

                    <VExpansionPanels>
                      <VExpansionPanel
                        v-for="(period, index) in form.periods"
                        :key="index"
                      >
                        <VExpansionPanelTitle>
                          {{ period.name || `فترة ${index + 1}` }}
                        </VExpansionPanelTitle>
                        <VExpansionPanelText>
                          <VRow>
                            <VCol
                              cols="12"
                              md="6"
                            >
                              <AppTextField
                                v-model="period.name"
                                label="اسم الفترة *"
                                required
                              />
                            </VCol>
                            <VCol
                              cols="12"
                              md="6"
                            >
                              <AppSelect
                                v-model="period.period_type"
                                :items="periodTypeOptions"
                                label="نوع الفترة"
                                required
                              />
                            </VCol>
                            <VCol
                              cols="12"
                              md="6"
                            >
                              <AppDateTimePicker
                                v-model="period.start_date"
                                label="تاريخ البدء *"
                                required
                              />
                            </VCol>
                            <VCol
                              cols="12"
                              md="6"
                            >
                              <AppDateTimePicker
                                v-model="period.end_date"
                                label="تاريخ الانتهاء *"
                                required
                              />
                            </VCol>
                            <VCol
                              cols="12"
                              md="6"
                            >
                              <AppTextField
                                v-model.number="period.target_value"
                                label="القيمة المستهدفة"
                                type="number"
                                required
                              />
                            </VCol>
                            <VCol
                              cols="12"
                              md="6"
                            >
                              <VBtn
                                color="error"
                                variant="tonal"
                                @click="removePeriod(index)"
                              >
                                حذف الفترة
                              </VBtn>
                            </VCol>
                          </VRow>
                        </VExpansionPanelText>
                      </VExpansionPanel>
                    </VExpansionPanels>
                  </VCardText>
                </VCard>
              </VCol>

              <VCol cols="12">
                <div class="d-flex gap-4">
                  <VBtn
                    type="submit"
                    :loading="form.processing"
                  >
                    حفظ
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="router.visit(`/kpis/${props.kpi.id}`)"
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
</template>
