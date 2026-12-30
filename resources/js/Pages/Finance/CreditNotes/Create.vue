<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import ExchangeRateField from '@/components/finance/ExchangeRateField.vue'
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  clients?: Array<{ id: number; name: string; email: string }>
  invoices?: Array<{ id: number; invoice_number: string; client_id: number; total: number; currency: string }>
}>()

const { t } = useI18n()

const form = useForm({
  client_id: null as number | null,
  invoice_id: null as number | null,
  credit_note_number: '',
  amount: 0,
  currency: 'EGP',
  exchange_rate: null as number | null,
  status: 'draft',
  issue_date: new Date().toLocaleDateString('en-CA'),
  reason: '',
  description: '',
  notes: '',
})

const selectedInvoice = computed(() => {
  if (!form.invoice_id)
    return null
  return props.invoices?.find(i => i.id === form.invoice_id)
})

watch(() => form.invoice_id, (invoiceId) => {
  if (invoiceId && selectedInvoice.value) {
    const invoice = selectedInvoice.value
    form.client_id = invoice.client_id
    form.currency = invoice.currency
    form.amount = invoice.total
  }
})

// رابط «إشعار ائتمان» من الفاتورة يمرّر رقمها
const requested = Number(new URLSearchParams(window.location.search).get('invoice_id'))
if (props.invoices?.some(i => i.id === requested))
  form.invoice_id = requested

function submit() {
  form.post('/finance/credit-notes', {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('Add New Credit Note')" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle>إنشاء إشعار ائتمان جديد</VCardTitle>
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
                  v-model="form.client_id"
                  :items="props.clients?.map(c => ({ title: c.name, value: c.id })) || []"
                  label="العميل *"
                  placeholder="اختر العميل"
                />
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.invoice_id"
                  :items="props.invoices?.map(i => ({ title: i.invoice_number, value: i.id })) || []"
                  label="الفاتورة المرتبطة"
                  placeholder="اختر الفاتورة"
                />
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.credit_note_number"
                  label="رقم إشعار الائتمان"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppDateTimePicker
                  v-model="form.issue_date"
                  label="تاريخ الإصدار *"
                />
              </VCol>
              <VCol
                cols="12"
                md="3"
              >
                <AppSelect
                  v-model="form.status"
                  :items="[
                    { title: 'مسودة', value: 'draft' },
                    { title: 'صادرة', value: 'issued' },
                  ]"
                  label="الحالة"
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
                />
              </VCol>
              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.currency"
                  label="العملة *"
                />
              </VCol>
              <ExchangeRateField v-if="!form.invoice_id" :form="form" :amount="form.amount" />
              <VCol cols="12">
                <AppTextarea
                  v-model="form.reason"
                  label="سبب الإشعار"
                  rows="2"
                />
              </VCol>
              <VCol cols="12">
                <AppTextarea
                  v-model="form.description"
                  label="الوصف"
                  rows="3"
                />
              </VCol>
              <VCol cols="12">
                <AppTextarea
                  v-model="form.notes"
                  label="ملاحظات"
                  rows="3"
                />
              </VCol>
            </VRow>

            <div class="d-flex gap-4 mt-4">
              <VBtn
                type="submit"
                color="primary"
              >
                حفظ
              </VBtn>
              <VBtn
                variant="outlined"
                @click="$inertia.visit('/finance/credit-notes')"
              >
                إلغاء
              </VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>
