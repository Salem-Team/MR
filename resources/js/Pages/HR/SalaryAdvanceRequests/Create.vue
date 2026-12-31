<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import AppPageHeader from '@/components/AppPageHeader.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const form = useForm({
  amount: null as number | null,
  reason: '',
  payment_method: null as string | null,
  bank_account_id: null as number | null,
  repayment_type: 'single',
  installment_months: null as number | null,
  expected_repayment_date: '',
  repayment_start: null as string | null,
  attachment: null as File | null,
})

const repaymentTypeOptions = [
  { title: 'دفعة واحدة', value: 'single' },
  { title: 'أقساط', value: 'installments' },
]

const showInstallmentFields = computed(() => form.repayment_type === 'installments')
const showSinglePaymentFields = computed(() => form.repayment_type === 'single')

const calculateMonthlyDeduction = computed(() => {
  if (form.repayment_type === 'installments' && form.amount && form.installment_months)
    return Math.round((form.amount / form.installment_months) * 100) / 100

  return 0
})

const startMonthOptions = Array.from({ length: 24 }, (_, i) => {
  const d = new Date(new Date().getFullYear(), new Date().getMonth() + i, 1)

  return { title: `${d.getMonth() + 1}/${d.getFullYear()}`, value: `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}` }
})

const endMonth = computed(() => {
  if (!form.repayment_start || !form.installment_months)
    return ''
  const [year, month] = form.repayment_start.split('-').map(Number)
  const d = new Date(year, month - 1 + form.installment_months - 1, 1)

  return `${d.getMonth() + 1}/${d.getFullYear()}`
})

function submit() {
  form.post('/hr/salary-advance-requests', {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => {
      form.reset()
      router.visit('/hr/salary-advance-requests')
    },
  })
}
</script>

<template>
  <Head title="طلب سلف جديد" />

  <AppPageHeader
    title="طلب سلف جديد"
    icon="tabler-report-money"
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
                <AppTextField
                  v-model.number="form.amount"
                  label="المبلغ *"
                  type="number"
                  required
                  min="1"
                  max="50000"
                  :error-messages="form.errors.amount"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.repayment_type"
                  :items="repaymentTypeOptions"
                  label="نوع السداد *"
                  required
                  :error-messages="form.errors.repayment_type"
                />
              </VCol>

              <VCol
                v-if="showInstallmentFields"
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.installment_months"
                  label="عدد الأشهر *"
                  type="number"
                  required
                  min="1"
                  max="12"
                  :error-messages="form.errors.installment_months"
                />
              </VCol>

              <VCol
                v-if="showInstallmentFields && calculateMonthlyDeduction > 0"
                cols="12"
                md="6"
              >
                <VAlert
                  type="info"
                  variant="tonal"
                >
                  القسط الشهري المتوقع: {{ calculateMonthlyDeduction.toLocaleString('ar-SA') }} ج.م
                </VAlert>
              </VCol>

              <VCol
                v-if="showInstallmentFields"
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.repayment_start"
                  :items="startMonthOptions"
                  label="شهر بداية الخصم"
                  placeholder="شهر الصرف"
                  clearable
                  :hint="endMonth ? `آخر قسط في ${endMonth}` : ''"
                  persistent-hint
                  :error-messages="form.errors.repayment_start"
                />
              </VCol>

              <VCol
                v-if="showSinglePaymentFields"
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.expected_repayment_date"
                  label="تاريخ السداد المتوقع *"
                  required
                  :error-messages="form.errors.expected_repayment_date"
                />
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
                  v-model="form.reason"
                  label="السبب *"
                  required
                  rows="4"
                  :error-messages="form.errors.reason"
                />
              </VCol>

              <VCol cols="12">
                <AppFileInput
                  v-model="form.attachment"
                  label="مرفق (اختياري)"
                  accept=".pdf,.jpg,.jpeg,.png"
                  :error-messages="form.errors.attachment"
                />
              </VCol>

              <VCol cols="12">
                <div class="d-flex gap-4">
                  <VBtn
                    type="submit"
                    :loading="form.processing"
                  >
                    إرسال الطلب
                  </VBtn>
                  <VBtn
                    variant="tonal"
                    color="secondary"
                    @click="router.visit('/hr/salary-advance-requests')"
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
