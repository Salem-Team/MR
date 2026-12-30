<script setup lang="ts">
import { computed, watch } from 'vue'
import ExchangeRateField from '@/components/finance/ExchangeRateField.vue'
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  creditNote: {
    id: number
    credit_note_number: string
    invoice_id: number | null
    client_id: number
    client_name: string
    invoice_number: string | null
    amount: number
    currency: string
    exchange_rate: number
    status: string
    issue_date: string
    reason: string | null
    description: string | null
  }
  clients: Array<{ id: number; name: string; email: string }>
  invoices: Array<{ id: number; invoice_number: string; client_id: number; total: number; currency: string }>
}>()

const { t } = useI18n()

const form = useForm({
  client_id: props.creditNote.client_id,
  invoice_id: props.creditNote.invoice_id,
  amount: props.creditNote.amount,
  currency: props.creditNote.currency,
  exchange_rate: Number(props.creditNote.exchange_rate) === 1 ? null : props.creditNote.exchange_rate, // 1 = لم يُكتب سعر بعد
  status: props.creditNote.status,
  issue_date: props.creditNote.issue_date,
  reason: props.creditNote.reason ?? '',
  description: props.creditNote.description ?? '',
})

const selectedInvoice = computed(() => {
  if (!form.invoice_id)
    return null
  return props.invoices?.find(i => i.id === form.invoice_id)
})

watch(() => form.invoice_id, (invoiceId) => {
  if (invoiceId && selectedInvoice.value) {
    const inv = selectedInvoice.value
    form.client_id = inv.client_id
    form.currency = inv.currency
    form.amount = inv.total
  }
})

function submit() {
  form.put(`/finance/credit-notes/${props.creditNote.id}`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('Edit Credit Note')" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span>تعديل إشعار ائتمان — {{ creditNote.credit_note_number }}</span>
          <VBtn variant="text" :href="`/finance/credit-notes/${creditNote.id}`">
            <VIcon icon="tabler-arrow-right" start />
            رجوع
          </VBtn>
        </VCardTitle>
        <VDivider />
        <VCardText>
          <VForm @submit.prevent="submit">
            <FormFeedbackSummary :inertia-form="form" />

            <VRow>
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="form.client_id"
                  :items="clients?.map(c => ({ title: c.name, value: c.id })) || []"
                  label="العميل *"
                  placeholder="اختر العميل"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="form.invoice_id"
                  :items="invoices?.map(i => ({ title: i.invoice_number, value: i.id })) || []"
                  label="الفاتورة المرتبطة"
                  placeholder="اختر الفاتورة"
                  clearable
                />
              </VCol>
              <VCol cols="12" md="4">
                <AppTextField
                  v-model.number="form.amount"
                  label="المبلغ *"
                  type="number"
                  step="0.01"
                />
              </VCol>
              <VCol cols="12" md="4">
                <AppTextField
                  v-model="form.currency"
                  label="العملة *"
                />
              </VCol>
              <ExchangeRateField v-if="!form.invoice_id" :form="form" :amount="form.amount" />
              <VCol cols="12" md="4">
                <AppDateTimePicker
                  v-model="form.issue_date"
                  label="تاريخ الإصدار *"
                />
              </VCol>
              <VCol cols="12" md="6">
                <AppSelect
                  v-model="form.status"
                  :items="[
                    { title: 'مسودة', value: 'draft' },
                    { title: 'صادرة', value: 'issued' },
                  ]"
                  label="الحالة"
                />
              </VCol>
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
            </VRow>

            <div class="d-flex gap-2 mt-4">
              <VBtn type="submit" color="primary" :loading="form.processing">
                حفظ التعديلات
              </VBtn>
              <VBtn variant="outlined" :href="`/finance/credit-notes/${creditNote.id}`">
                إلغاء
              </VBtn>
            </div>
          </VForm>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>
