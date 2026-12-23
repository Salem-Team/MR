<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { paymentMethodItems } from '@/constants/paymentMethods'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  suppliers: { id: number; name: string }[]
  bankAccounts: { id: number; account_name: string; bank_name: string }[]
  methods: string[]
  supplierId: number | null
}>()

const form = useForm({
  supplier_id: props.supplierId,
  amount: '' as string,
  payment_date: new Date().toLocaleDateString('en-CA'),
  payment_method: 'cash',
  bank_account_id: null as number | null,
  notes: '',
})

const methodItems = paymentMethodItems().filter(m => props.methods.includes(m.value))

function submit() {
  if (form.supplier_id)
    form.post(`/finance/supplier-payments/${form.supplier_id}`)
  else
    form.setError('supplier_id', 'اختر المورد')
}
</script>

<template>
  <Head title="دفعة مورد جديدة" />

  <VCard
    dir="rtl"
    title="دفعة مورد جديدة"
  >
    <VCardText>
      <VForm @submit.prevent="submit">
        <FormFeedbackSummary :inertia-form="form" />
        <VRow>
          <VCol
            cols="12"
            md="6"
          >
            <AppAutocomplete
              v-model="form.supplier_id"
              :items="suppliers.map(s => ({ title: s.name, value: s.id }))"
              label="المورد *"
              :error-messages="form.errors.supplier_id"
            />
          </VCol>
          <VCol
            cols="12"
            md="6"
          >
            <AppTextField
              v-model="form.amount"
              label="المبلغ *"
              type="number"
              step="0.01"
              min="0.01"
              :error-messages="form.errors.amount"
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
              v-model="form.payment_method"
              :items="methodItems"
              label="طريقة الدفع *"
              :error-messages="form.errors.payment_method"
            />
          </VCol>
          <VCol
            v-if="form.payment_method !== 'cash'"
            cols="12"
            md="6"
          >
            <AppSelect
              v-model="form.bank_account_id"
              :items="bankAccounts.map(b => ({ title: `${b.account_name} - ${b.bank_name}`, value: b.id }))"
              label="الحساب البنكي"
              clearable
              :error-messages="form.errors.bank_account_id"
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
          <VCol
            cols="12"
            class="d-flex gap-4"
          >
            <VBtn
              type="submit"
              :loading="form.processing"
            >
              حفظ
            </VBtn>
            <VBtn
              variant="tonal"
              color="secondary"
              @click="router.visit('/finance/supplier-payments')"
            >
              إلغاء
            </VBtn>
          </VCol>
        </VRow>
      </VForm>
    </VCardText>
  </VCard>
</template>
