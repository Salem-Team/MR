<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import ExchangeRateField from '@/components/finance/ExchangeRateField.vue'
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  costCenters?: { id: number; code: string; name: string }[]
  accounts: { id: number; account_code: string; account_name: string }[]
  payment: {
    id: number
    payment_number: string
    invoice_id: number | null
    client_id: number | null
    client_name: string
    invoice_number: string | null
    amount: number
    currency: string
    exchange_rate: number
    payment_method: string
    custody_id: number | null
    status: string
    payment_date: string
    reference_number: string | null
    transaction_id: string | null
    description: string | null
    notes: string | null
    bank_account_id: number | null
  }
  clients: Array<{ id: number; name: string; email: string; phone: string | null }>
  invoices: Array<{ id: number; invoice_number: string; client_id: number; client_name: string; total: number; currency: string; exchange_rate: number }>
  bankAccounts: Array<{ id: number; account_name: string; bank_name: string; account_number: string; balance: number; currency: string }>
  collectableCustodies: { value: number; title: string }[]
}>()

const { t } = useI18n()

const form = useForm({
  cost_center_id: (props.payment as any).cost_center_id as number | null,
  invoice_id: props.payment.invoice_id,
  counter_account_id: (props.payment as any).counter_account_id as number | null,
  is_advance: !!(props.payment as any).is_advance,
  client_id: props.payment.client_id,
  client_name: props.payment.client_name,
  amount: props.payment.amount,
  currency: props.payment.currency,
  exchange_rate: Number(props.payment.exchange_rate) === 1 ? null : props.payment.exchange_rate, // 1 = لم يُكتب سعر بعد
  payment_method: props.payment.payment_method,
  custody_id: props.payment.custody_id as number | null,
  payment_date: props.payment.payment_date,
  status: props.payment.status,
  reference_number: props.payment.reference_number || '',
  transaction_id: props.payment.transaction_id || '',
  description: props.payment.description || '',
  notes: props.payment.notes || '',
  bank_account_id: props.payment.bank_account_id,
})

const selectedInvoice = computed(() => {
  if (!form.invoice_id)
    return null
  return props.invoices.find(i => i.id === form.invoice_id)
})

watch(() => form.invoice_id, (invoiceId) => {
  if (invoiceId && selectedInvoice.value) {
    const invoice = selectedInvoice.value
    form.client_id = invoice.client_id
    form.client_name = invoice.client_name
    form.currency = invoice.currency
  }
})

watch(() => form.client_id, (clientId) => {
  if (clientId) {
    const client = props.clients.find(c => c.id === clientId)
    if (client)
      form.client_name = client.name
  }
})

const currencyOptions = [
  { title: 'جنيه مصري (EGP)', value: 'EGP' },
  { title: 'ريال سعودي (SAR)', value: 'SAR' },
  { title: 'دولار أمريكي (USD)', value: 'USD' },
  { title: 'يورو (EUR)', value: 'EUR' },
  { title: 'جنيه إسترليني (GBP)', value: 'GBP' },
]

const statusOptions = [
  { title: 'قيد الانتظار', value: 'pending' },
  { title: 'قيد المعالجة', value: 'processing' },
  { title: 'مكتملة', value: 'completed' },
  { title: 'فاشلة', value: 'failed' },
  { title: 'ملغاة', value: 'cancelled' },
  { title: 'مستردة', value: 'refunded' },
]

const filteredBankAccounts = computed(() => {
  if (!form.currency)
    return props.bankAccounts
  return props.bankAccounts.filter(ba => ba.currency === form.currency)
})

function submit() {
  form.put(`/finance/payments/${props.payment.id}`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('Edit Payment')" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span class="text-h5">تعديل الدفعة - {{ payment.payment_number }}</span>
          <VBtn
            variant="text"
            @click="$inertia.visit(`/finance/payments/${payment.id}`)"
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
                  v-model="form.invoice_id"
                  :items="invoices.filter(i => form.invoice_id || !form.client_id || i.client_id === form.client_id).map(i => ({ title: `${i.invoice_number} - ${i.client_name} (${i.total} ${i.currency})`, value: i.id }))"
                  label="الفاتورة (اختياري)"
                  clearable
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.client_id"
                  :items="clients.map(c => ({ title: c.name + (c.email ? ` (${c.email})` : ''), value: c.id }))"
                  label="العميل (اختياري)"
                  clearable
                  :disabled="!!form.invoice_id"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.client_name"
                  label="اسم العميل *"
                  placeholder="أدخل اسم العميل"
                  :error-messages="form.errors.client_name"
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
              <ExchangeRateField :form="form" :amount="form.amount" :invoice-rate="selectedInvoice?.exchange_rate" />

              <VCol
                cols="12"
                md="6"
              >
                <PaymentMethodSelect
                  v-model="form.payment_method"
                  v-model:custody-id="form.custody_id"
                  :custodies="collectableCustodies"
                  label="طريقة الدفع *"
                  :error-messages="form.errors.payment_method"
                  :custody-error-messages="form.errors.custody_id"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.payment_date"
                  label="تاريخ الدفع *"
                  :error-messages="form.errors.payment_date"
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
                  v-model="form.bank_account_id"
                  :items="filteredBankAccounts.map(ba => ({ title: `${ba.account_name} - ${ba.bank_name} (${ba.currency})`, value: ba.id }))"
                  :label="['bank_transfer', 'instapay', 'cheque', 'online', 'credit_card'].includes(form.payment_method) ? 'الحساب البنكي *' : 'الحساب البنكي (اختياري)'"
                  clearable
                  :error-messages="form.errors.bank_account_id"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.reference_number"
                  label="رقم المرجع"
                  placeholder="رقم المرجع"
                  :error-messages="form.errors.reference_number"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.transaction_id"
                  label="رقم المعاملة"
                  placeholder="رقم المعاملة"
                  :error-messages="form.errors.transaction_id"
                />
              </VCol>

              <VCol
                v-if="form.client_id && !form.invoice_id"
                cols="12"
              >
                <VCheckbox
                  v-model="form.is_advance"
                  label="دفعة مقدمة تُسترد من مستخلصات العميل (تُسجل التزاماً لا إيراداً)"
                  hide-details
                />
              </VCol>

              <VCol
                v-if="!form.invoice_id && !form.is_advance"
                cols="12"
              >
                <AppAutocomplete
                  v-model="form.counter_account_id"
                  :items="accounts.map(a => ({ title: `${a.account_code} - ${a.account_name}`, value: a.id }))"
                  label="الحساب المقابل (اختياري)"
                  placeholder="الإيرادات"
                  hint="اتركه فارغاً ليُسجل إيراداً، أو اختر الحساب الذي يخصه التحصيل"
                  persistent-hint
                  clearable
                  :error-messages="form.errors.counter_account_id"
                />
              </VCol>

              <VCol cols="12">
                <CostCenterSelect
                  v-model="form.cost_center_id"
                  :centers="costCenters"
                  :error-messages="form.errors.cost_center_id"
                />
              </VCol>

              <VCol cols="12">
                <AppTextarea
                  v-model="form.description"
                  label="الوصف"
                  placeholder="وصف الدفعة"
                  rows="3"
                  :error-messages="form.errors.description"
                />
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
                    @click="$inertia.visit(`/finance/payments/${payment.id}`)"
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
