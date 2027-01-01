<script setup lang="ts">
import AccountAnalysisSelect from '@/components/finance/AccountAnalysisSelect.vue'
import ExchangeRateField from '@/components/finance/ExchangeRateField.vue'
import { computed, ref, watch } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  expense: {
    id: number
    expense_number: string
    category: string
    description: string
    amount: number
    currency: string
    exchange_rate: number
    expense_date: string
    status: string
    receipt_number: string | null
    receipt_file: string | null
    notes: string | null
    account_id: number | null
    analysis_id: number | null
    bank_account_id: number | null
    payment_method: string | null
    project_id: number | null
    department_id: number | null
    cost_center_id: number | null
    supplier_id: number | null
  }
  suppliers?: Array<{ id: number; name: string }>
  bankAccounts: Array<{ id: number; account_name: string; bank_name: string; account_number: string; balance: number; currency: string }>
  accounts: Array<{ id: number; account_code: string; account_name: string }>
  projects: Array<{ id: number; name: string; client_id: number }>
  departments: Array<{ id: number; name: string }>
  canApprove?: boolean
  boqCategories?: Record<number, string[]>
  analyses?: Array<{ id: number; account_id: number; label: string }>
  costCenters?: Array<{ id: number; code: string; name: string; project_id: number | null }>
}>()

const { t } = useI18n()

const form = useForm({
  category: props.expense.category,
  description: props.expense.description,
  amount: props.expense.amount,
  currency: props.expense.currency,
  exchange_rate: Number(props.expense.exchange_rate) === 1 ? null : props.expense.exchange_rate, // 1 = لم يُكتب سعر بعد
  expense_date: props.expense.expense_date,
  status: props.expense.status,
  receipt_number: props.expense.receipt_number || '',
  receipt_file: null as File[] | null,
  notes: props.expense.notes || '',
  account_id: props.expense.account_id ?? null,
  analysis_id: props.expense.analysis_id ?? null,
  bank_account_id: props.expense.bank_account_id ?? null,
  payment_method: props.expense.payment_method || 'cash',
  project_id: props.expense.project_id ?? null,
  department_id: props.expense.department_id ?? null,
  cost_center_id: props.expense.cost_center_id ?? null,
  supplier_id: props.expense.supplier_id ?? null,
})

// مركز التكلفة الافتراضي هو مركز المشروع المختار
watch(() => form.project_id, (projectId) => {
  const center = props.costCenters?.find(c => projectId && c.project_id === projectId)
  if (center)
    form.cost_center_id = center.id
})

const currencyOptions = [
  { title: 'جنيه مصري (EGP)', value: 'EGP' },
  { title: 'دولار أمريكي (USD)', value: 'USD' },
  { title: 'يورو (EUR)', value: 'EUR' },
  { title: 'جنيه إسترليني (GBP)', value: 'GBP' },
]

const statusOptions = [
  { title: 'مسودة', value: 'draft' },
  { title: 'قيد المراجعة', value: 'pending' },
  { title: 'موافق عليه', value: 'approved' },
  { title: 'مدفوعة', value: 'paid' },
  { title: 'مرفوض', value: 'rejected' },
].filter(s => props.canApprove || ['draft', 'pending', props.expense.status].includes(s.value))

const paymentMethodOptions = [
  { title: 'نقد', value: 'cash' },
  { title: 'تحويل بنكي', value: 'bank_transfer' },
  { title: 'إنستاباي', value: 'instapay' },
  { title: 'بطاقة ائتمانية', value: 'credit_card' },
  { title: 'شيك', value: 'cheque' },
  { title: 'دفع إلكتروني', value: 'online' },
  { title: 'أخرى', value: 'other' },
]

const categoryOptions = [
  { title: 'مصروفات تشغيلية', value: 'operating' },
  { title: 'مصروفات إدارية', value: 'administrative' },
  { title: 'مصروفات تسويقية', value: 'marketing' },
  { title: 'مصروفات صيانة', value: 'maintenance' },
  { title: 'مصروفات سفر', value: 'travel' },
  { title: 'مصروفات أخرى', value: 'other' },
]

// مع اختيار مشروع تظهر بنود مقايسته ضمن أنواع المصروف
const categoryItems = computed(() => [
  ...categoryOptions,
  ...(props.boqCategories?.[form.project_id ?? 0] ?? []).map(value => ({ title: value, value })),
])

const filteredBankAccounts = computed(() => {
  if (!form.currency)
    return props.bankAccounts
  return props.bankAccounts.filter(ba => ba.currency === form.currency)
})

function submit() {
  // PHP لا يقرأ الملفات في PUT
  form.transform(data => ({ ...data, _method: 'put' })).post(`/finance/expenses/${props.expense.id}`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('Edit Expense')" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span class="text-h5">تعديل المصروف - {{ expense.expense_number }}</span>
          <VBtn
            variant="text"
            @click="$inertia.visit(`/finance/expenses/${expense.id}`)"
          >
            <VIcon
              icon="tabler-arrow-right"
              start
            />
            رجوع
          </VBtn>
        </VCardTitle>

        <VDivider />

        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.category"
                  :items="categoryItems"
                  hint="بنود المقايسة تظهر بعد اختيار المشروع"
                  label="الفئة *"
                  :error-messages="form.errors.category"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.amount"
                  label="المبلغ *"
                  type="number"
                  step="0.01"
                  min="0"
                  placeholder="0.00"
                  :error-messages="form.errors.amount"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.currency"
                  :items="currencyOptions"
                  label="العملة *"
                  :error-messages="form.errors.currency"
                />
              </VCol>
              <ExchangeRateField :form="form" :amount="form.amount" />

              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.expense_date"
                  label="تاريخ المصروف *"
                  :error-messages="form.errors.expense_date"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.description"
                  label="الوصف *"
                  placeholder="وصف المصروف"
                  rows="3"
                  :error-messages="form.errors.description"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.account_id"
                  @update:model-value="form.analysis_id = null"
                  :items="accounts.map(a => ({ title: `${a.account_code} - ${a.account_name}`, value: a.id }))"
                  label="حساب المصروف (اختياري)"
                  clearable
                  :error-messages="form.errors.account_id"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AccountAnalysisSelect
                  v-model="form.analysis_id"
                  :account-id="form.account_id"
                  :analyses="analyses"
                  :error-messages="form.errors.analysis_id"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.bank_account_id"
                  :items="filteredBankAccounts.map(ba => ({ title: `${ba.account_name} - ${ba.bank_name} (${ba.currency})`, value: ba.id }))"
                  label="الحساب البنكي (اختياري)"
                  clearable
                  :error-messages="form.errors.bank_account_id"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.payment_method"
                  :items="paymentMethodOptions"
                  label="طريقة الدفع"
                  hint="إلزامية عند الصرف"
                  persistent-hint
                  :error-messages="form.errors.payment_method"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.supplier_id"
                  :items="(suppliers ?? []).map(s => ({ title: s.name, value: s.id }))"
                  label="المورد (اختياري)"
                  hint="مصروف المورد المعتمد يُسجَّل مستحقاً له حتى تصبح الحالة مدفوعة"
                  persistent-hint
                  clearable
                  :error-messages="form.errors.supplier_id"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.status"
                  :items="statusOptions"
                  label="الحالة *"
                  :error-messages="form.errors.status"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.project_id"
                  :items="projects.map(p => ({ title: p.name, value: p.id }))"
                  label="المشروع (اختياري)"
                  clearable
                  :error-messages="form.errors.project_id"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.cost_center_id"
                  :items="(costCenters ?? []).map(c => ({ title: `${c.code} - ${c.name}`, value: c.id }))"
                  label="مركز التكلفة (اختياري)"
                  clearable
                  :error-messages="form.errors.cost_center_id"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.department_id"
                  :items="departments.map(d => ({ title: d.name, value: d.id }))"
                  label="القسم (اختياري)"
                  clearable
                  :error-messages="form.errors.department_id"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.receipt_number"
                  label="رقم الإيصال"
                  placeholder="رقم الإيصال"
                  :error-messages="form.errors.receipt_number"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppFileInput
                  v-model="form.receipt_file"
                  label="ملف الإيصال"
                  accept="image/*,application/pdf"
                  prepend-icon="tabler-file"
                  :error-messages="form.errors.receipt_file"
                />
                <VAlert
                  v-if="expense.receipt_file"
                  type="info"
                  variant="tonal"
                  class="mt-2"
                >
                  يوجد ملف إيصال موجود: {{ expense.receipt_file }}
                </VAlert>
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.notes"
                  label="ملاحظات"
                  placeholder="ملاحظات إضافية"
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
                    @click="$inertia.visit(`/finance/expenses/${expense.id}`)"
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
