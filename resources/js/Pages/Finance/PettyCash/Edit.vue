<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3'
import ExchangeRateField from '@/components/finance/ExchangeRateField.vue'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  projects: Array<{ id: number; name: string }>
  costCenters: Array<{ id: number; code: string; name: string }>
  expense: {
    project_id: number | null
    cost_center_id: number | null
    id: number
    expense_number: string
    expense_date: string
    description: string
    amount: number
    currency: string
    exchange_rate: number
    employee_name: string
    category: string | null
    payment_method?: string | null
    receipt_notes: string | null
    receipt_file: string | null
    receipt_file_url: string | null
  }
  employees: Array<string>
}>()

const { t } = useI18n()

const form = useForm({
  expense_date: props.expense.expense_date,
  description: props.expense.description,
  amount: props.expense.amount,
  currency: props.expense.currency,
  exchange_rate: Number(props.expense.exchange_rate) === 1 ? null : props.expense.exchange_rate, // 1 = لم يُكتب سعر بعد
  employee_name: props.expense.employee_name,
  category: props.expense.category || '',
  payment_method: (props.expense.payment_method ?? null) as string | null,
  bank_account_id: (props.expense.bank_account_id ?? null) as number | null,
  project_id: (props.expense.project_id ?? null) as number | null,
  cost_center_id: (props.expense.cost_center_id ?? null) as number | null,
  receipt_notes: props.expense.receipt_notes || '',
  receipt_file: null as File[] | null,
  remove_receipt: false,
})

const currencyOptions = [
  { title: 'جنيه مصري (EGP)', value: 'EGP' },
  { title: 'دولار أمريكي (USD)', value: 'USD' },
  { title: 'يورو (EUR)', value: 'EUR' },
  { title: 'جنيه إسترليني (GBP)', value: 'GBP' },
]

const categoryOptions = [
  { title: 'نقل', value: 'transport' },
  { title: 'طعام', value: 'food' },
  { title: 'مستلزمات مكتبية', value: 'office_supplies' },
  { title: 'اتصالات', value: 'communications' },
  { title: 'أخرى', value: 'other' },
]

function submit() {
  // PHP لا يقرأ الملفات في PUT
  form.transform(data => ({ ...data, _method: 'put' })).post(`/finance/petty-cash/${props.expense.id}`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('Edit Petty Cash')" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span class="text-h5">تعديل النثرية - {{ expense.expense_number }}</span>
          <VBtn
            variant="text"
            @click="$inertia.visit(`/finance/petty-cash/${expense.id}`)"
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
                <AppDateTimePicker
                  v-model="form.expense_date"
                  label="تاريخ المصروف *"
                  :error-messages="form.errors.expense_date"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.employee_name"
                  :items="employees.map(e => ({ title: e, value: e }))"
                  label="اسم الموظف *"
                  :error-messages="form.errors.employee_name"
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
                  min="0.01"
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
                <AppSelect
                  v-model="form.category"
                  :items="categoryOptions"
                  label="الفئة"
                  clearable
                  :error-messages="form.errors.category"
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
                  يوجد ملف إيصال موجود:
                  <a
                    :href="expense.receipt_file_url"
                    target="_blank"
                    class="text-primary"
                  >
                    عرض الملف
                  </a>
                </VAlert>
                <VCheckbox
                  v-model="form.remove_receipt"
                  label="حذف ملف الإيصال الموجود"
                  class="mt-2"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppAutocomplete
                  v-model="form.project_id"
                  :items="projects.map(p => ({ title: p.name, value: p.id }))"
                  label="المشروع (اختياري)"
                  clearable
                  :error-messages="form.errors.project_id"
                />
              </VCol>

              <VCol cols="12" md="6">
                <AppAutocomplete v-model="form.cost_center_id" :items="costCenters.map(c => ({ title: `${c.code} - ${c.name}`, value: c.id }))" label="مركز التكلفة (بلا مشروع)" :disabled="!!form.project_id" clearable :error-messages="form.errors.cost_center_id" />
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
                  v-model="form.receipt_notes"
                  label="ملاحظات الإيصال"
                  placeholder="ملاحظات حول الإيصال"
                  rows="3"
                  :error-messages="form.errors.receipt_notes"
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
                    @click="$inertia.visit(`/finance/petty-cash/${expense.id}`)"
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
