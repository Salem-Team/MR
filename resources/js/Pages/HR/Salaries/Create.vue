<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'

import { computed, ref, watch } from 'vue'
import axios from 'axios'
import AppPageHeader from '@/components/AppPageHeader.vue'
import type { PayType } from '@/utils/payType'
import { payUnit } from '@/utils/payType'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  employees: Array<{ id: number; name: string; employee_code: string | null; salary: number | null; pay_type?: PayType }>
  currentYear: number
  currentMonth: number
}>()

const form = useForm({
  user_id: null as number | null,
  year: props.currentYear,
  month: props.currentMonth,
  base_salary: 0,
  bonuses: 0,
  deductions: 0,
  overtime: 0,
  notes: '',
  payment_method: null as string | null,
  bank_account_id: null as number | null,
  breakdown: [] as Array<{ key: string; label?: string; value: number; type: 'income' | 'deduction' }>,
  use_calculation_from_schema: false,
})

const loadingPreview = ref(false)
const previewError = ref('')
const payBasis = ref<string | null>(null)

const canCalculateFromSchema = computed(() =>
  Boolean(form.user_id && form.year && form.month),
)

async function loadFromSchema() {
  if (!canCalculateFromSchema.value)
    return
  previewError.value = ''
  loadingPreview.value = true
  try {
    const { data } = await axios.post('/hr/salaries/calculate-preview', {
      user_id: form.user_id,
      year: form.year,
      month: form.month,
    })
    form.base_salary = data.base_salary ?? 0
    payBasis.value = data.pay_basis
    form.bonuses = data.bonuses ?? 0
    form.overtime = data.overtime ?? 0
    form.deductions = data.total_deductions ?? 0
    form.breakdown = (data.breakdown || []).map((b: { key: string; label?: string; value: number; type: string }) => ({
      key: b.label || b.key,
      value: b.value,
      type: (b.type === 'deduction' ? 'deduction' : 'income') as 'income' | 'deduction',
    }))
    form.use_calculation_from_schema = true
  }
  catch (e: any) {
    previewError.value = e?.response?.data?.error || e?.message || 'فشل تحميل المعاينة'
  }
  finally {
    loadingPreview.value = false
  }
}

const employeeOptions = computed(() => [
  { title: 'اختر الموظف', value: null },
  ...props.employees.map(emp => ({
    title: `${emp.name}${emp.employee_code ? ` (${emp.employee_code})` : ''}${emp.salary ? ` - ${emp.salary} ج.م${payUnit(emp.pay_type)}` : ''}`,
    value: emp.id,
  })),
])

const monthOptions = [
  { title: 'يناير', value: 1 },
  { title: 'فبراير', value: 2 },
  { title: 'مارس', value: 3 },
  { title: 'أبريل', value: 4 },
  { title: 'مايو', value: 5 },
  { title: 'يونيو', value: 6 },
  { title: 'يوليو', value: 7 },
  { title: 'أغسطس', value: 8 },
  { title: 'سبتمبر', value: 9 },
  { title: 'أكتوبر', value: 10 },
  { title: 'نوفمبر', value: 11 },
  { title: 'ديسمبر', value: 12 },
]

const breakdownTypeOptions = [
  { title: 'إضافة', value: 'income' },
  { title: 'خصم', value: 'deduction' },
]

const netSalary = computed(() => {
  const base = form.base_salary || 0
  const bonuses = form.bonuses || 0
  const overtime = form.overtime || 0
  const deductions = form.deductions || 0

  const breakdownIncome = form.breakdown
    .filter(item => item.type === 'income')
    .reduce((sum, item) => sum + (Number.parseFloat(String(item.value)) || 0), 0)

  const breakdownDeductions = form.breakdown
    .filter(item => item.type === 'deduction')
    .reduce((sum, item) => sum + (Number.parseFloat(String(item.value)) || 0), 0)

  // الخصومات إجمالي يشمل بنود الخصم
  return Math.max(0, base + bonuses + overtime + breakdownIncome - Math.max(deductions, breakdownDeductions))
})

function addBreakdownItem() {
  form.breakdown.push({
    key: '',
    value: 0,
    type: 'income',
  })
}

function removeBreakdownItem(index: number) {
  form.breakdown.splice(index, 1)
}

function loadEmployeeSalary() {
  if (form.user_id) {
    const employee = props.employees.find(emp => emp.id === form.user_id)
    payBasis.value = null
    if (employee && employee.salary && !isWage.value)
      form.base_salary = employee.salary
  }
}

// salary عنده سعر اليوم أو الساعة لا مرتب الشهر، فالأساسي يُحسب من حضور الشهر المختار
const isWage = computed(() => (props.employees.find(emp => emp.id === form.user_id)?.pay_type ?? 'monthly') !== 'monthly')
watch(() => [form.user_id, form.year, form.month], () => {
  if (isWage.value) {
    form.base_salary = 0
    loadFromSchema()
  }
})

function submit() {
  form.post('/hr/salaries', {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => {
      router.visit('/hr/salaries')
    },
  })
}
</script>

<template>
  <Head title="إضافة راتب جديد" />

  <AppPageHeader
    title="إضافة راتب جديد"
    icon="tabler-cash"
  />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.user_id"
                  :items="employeeOptions"
                  label="الموظف *"
                  required
                  :error-messages="form.errors.user_id"
                  @update:model-value="loadEmployeeSalary"
                />
              </VCol>

              <VCol
                cols="12"
                md="3"
              >
                <AppTextField
                  v-model.number="form.year"
                  label="السنة *"
                  type="number"
                  required
                  :error-messages="form.errors.year"
                />
              </VCol>

              <VCol
                cols="12"
                md="3"
              >
                <AppSelect
                  v-model="form.month"
                  :items="monthOptions"
                  label="الشهر *"
                  required
                  :error-messages="form.errors.month"
                />
              </VCol>

              <!-- حساب من السكيما (حضور، إجازات، سلف، تأخير) -->
              <VCol cols="12">
                <VAlert
                  v-if="previewError"
                  type="error"
                  variant="tonal"
                  closable
                  class="mb-3"
                >
                  {{ previewError }}
                </VAlert>
                <VBtn
                  type="button"
                  variant="tonal"
                  color="primary"
                  :disabled="!canCalculateFromSchema"
                  :loading="loadingPreview"
                  prepend-icon="tabler-calculator"
                  @click="loadFromSchema"
                >
                  حساب من البيانات (حضور، إجازات، سلف، تأخير)
                </VBtn>
                <span v-if="form.use_calculation_from_schema" class="text-success text-body-2 ms-3">
                  <VIcon icon="tabler-check" size="18" /> تم تعبئة الحقول من السكيما
                </span>
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.base_salary"
                  label="الراتب الأساسي *"
                  type="number"
                  required
                  min="0"
                  :hint="payBasis ?? undefined"
                  persistent-hint
                  :error-messages="form.errors.base_salary"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.bonuses"
                  label="المكافآت"
                  type="number"
                  min="0"
                  :error-messages="form.errors.bonuses"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.overtime"
                  label="ساعات إضافية"
                  type="number"
                  min="0"
                  :error-messages="form.errors.overtime"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.deductions"
                  label="الخصومات"
                  type="number"
                  min="0"
                  :error-messages="form.errors.deductions"
                />
              </VCol>

              <!-- Breakdown Section -->
              <VCol cols="12">
                <VDivider class="my-4" />
                <div class="d-flex align-center justify-space-between mb-4">
                  <VCardTitle class="pa-0">
                    تقسيم الراتب
                  </VCardTitle>
                  <VBtn
                    variant="tonal"
                    color="primary"
                    prepend-icon="tabler-plus"
                    @click="addBreakdownItem"
                  >
                    إضافة عنصر
                  </VBtn>
                </div>

                <VCard
                  v-if="form.breakdown.length > 0"
                  variant="outlined"
                  class="mb-4"
                >
                  <VCardText>
                    <VList>
                      <VListItem
                        v-for="(item, index) in form.breakdown"
                        :key="index"
                      >
                        <template #prepend>
                          <VIcon
                            :color="item.type === 'income' ? 'success' : 'error'"
                            icon="tabler-circle-dot"
                          />
                        </template>
                        <VRow class="align-center">
                          <VCol
                            cols="12"
                            md="4"
                          >
                            <AppTextField
                              v-model="item.key"
                              label="الاسم/الوصف *"
                              placeholder="مثال: بدل سكن"
                              required
                              density="compact"
                            />
                          </VCol>
                          <VCol
                            cols="12"
                            md="3"
                          >
                            <AppTextField
                              v-model.number="item.value"
                              label="القيمة *"
                              type="number"
                              required
                              min="0"
                              density="compact"
                            />
                          </VCol>
                          <VCol
                            cols="12"
                            md="3"
                          >
                            <AppSelect
                              v-model="item.type"
                              :items="breakdownTypeOptions"
                              label="النوع"
                              required
                              density="compact"
                            />
                          </VCol>
                          <VCol
                            cols="12"
                            md="2"
                          >
                            <VBtn
                              icon
                              size="small"
                              color="error"
                              variant="text"
                              @click="removeBreakdownItem(index)"
                            >
                              <VIcon
                                size="20"
                                icon="tabler-trash"
                              />
                            </VBtn>
                          </VCol>
                        </VRow>
                      </VListItem>
                    </VList>
                  </VCardText>
                </VCard>

                <VAlert
                  v-else
                  type="info"
                  variant="tonal"
                >
                  يمكنك إضافة عناصر إضافية لتقسيم الراتب (مثل: بدل سكن، بدل مواصلات، خصم تأمين، إلخ)
                </VAlert>
              </VCol>

              <!-- Summary -->
              <VCol cols="12">
                <VDivider class="my-4" />
                <VCard
                  variant="tonal"
                  color="primary"
                >
                  <VCardText>
                    <VRow>
                      <VCol
                        cols="12"
                        md="6"
                      >
                        <div class="d-flex align-center justify-space-between mb-2">
                          <span class="text-body-2">الراتب الأساسي:</span>
                          <span class="text-body-1 font-weight-medium">
                            {{ form.base_salary.toLocaleString('ar-SA') }} ج.م
                          </span>
                        </div>
                        <div class="d-flex align-center justify-space-between mb-2">
                          <span class="text-body-2">المكافآت:</span>
                          <span class="text-body-1 font-weight-medium">
                            {{ (form.bonuses || 0).toLocaleString('ar-SA') }} ج.م
                          </span>
                        </div>
                        <div class="d-flex align-center justify-space-between mb-2">
                          <span class="text-body-2">ساعات إضافية:</span>
                          <span class="text-body-1 font-weight-medium">
                            {{ (form.overtime || 0).toLocaleString('ar-SA') }} ج.م
                          </span>
                        </div>
                        <div
                          v-for="(item, index) in form.breakdown.filter(i => i.type === 'income')"
                          :key="`income-${index}`"
                          class="d-flex align-center justify-space-between mb-2"
                        >
                          <span class="text-body-2">{{ item.key || 'عنصر إضافي' }}:</span>
                          <span class="text-body-1 font-weight-medium text-success">
                            +{{ (item.value || 0).toLocaleString('ar-SA') }} ج.م
                          </span>
                        </div>
                        <VDivider class="my-2" />
                        <div class="d-flex align-center justify-space-between mb-2">
                          <span class="text-body-2">الخصومات:</span>
                          <span class="text-body-1 font-weight-medium text-error">
                            -{{ (form.deductions || 0).toLocaleString('ar-SA') }} ج.م
                          </span>
                        </div>
                        <div
                          v-for="(item, index) in form.breakdown.filter(i => i.type === 'deduction')"
                          :key="`deduction-${index}`"
                          class="d-flex align-center justify-space-between mb-2"
                        >
                          <span class="text-body-2">{{ item.key || 'عنصر خصم' }}:</span>
                          <span class="text-body-1 font-weight-medium text-error">
                            -{{ (item.value || 0).toLocaleString('ar-SA') }} ج.م
                          </span>
                        </div>
                        <VDivider class="my-2" />
                        <div class="d-flex align-center justify-space-between">
                          <span class="text-h6 font-weight-bold">صافي الراتب:</span>
                          <span class="text-h5 font-weight-bold text-primary">
                            {{ netSalary.toLocaleString('ar-SA') }} ج.م
                          </span>
                        </div>
                      </VCol>
                    </VRow>
                  </VCardText>
                </VCard>
              </VCol>

              <VCol cols="12" md="6">
                <PaymentMethodSelect
                  v-model="form.payment_method"
                  basic
                  v-model:bank-account-id="form.bank_account_id"
                  :bank-error-messages="form.errors.bank_account_id"
                  clearable
                  :error-messages="form.errors.payment_method"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.notes"
                  label="ملاحظات"
                  rows="3"
                  :error-messages="form.errors.notes"
                />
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
                    @click="router.visit('/hr/salaries')"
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
