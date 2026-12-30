<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  bankAccount: {
    kind: string
    branch_id: number | null
    id: number
    account_name: string
    bank_name: string
    account_number: string
    iban: string | null
    swift_code: string | null
    currency: string
    balance: number
    opening_balance: number
    status: string
    opening_date: string
    closing_date: string | null
    notes: string | null
    account_id: number | null
  }
  accounts: Array<{ id: number; account_code: string; account_name: string }>
  branches: { id: number; name: string }[]
}>()

const { t } = useI18n()

const form = useForm({
  kind: props.bankAccount.kind,
  branch_id: props.bankAccount.branch_id,
  account_name: props.bankAccount.account_name,
  bank_name: props.bankAccount.bank_name,
  account_number: props.bankAccount.account_number,
  iban: props.bankAccount.iban || '',
  swift_code: props.bankAccount.swift_code || '',
  currency: props.bankAccount.currency,
  balance: props.bankAccount.balance,
  opening_balance: props.bankAccount.opening_balance,
  status: props.bankAccount.status,
  opening_date: props.bankAccount.opening_date,
  closing_date: props.bankAccount.closing_date || '',
  notes: props.bankAccount.notes || '',
  account_id: props.bankAccount.account_id,
})

const currencyOptions = [
  { title: 'جنيه مصري (EGP)', value: 'EGP' },
  { title: 'ريال سعودي (SAR)', value: 'SAR' },
  { title: 'دولار أمريكي (USD)', value: 'USD' },
  { title: 'يورو (EUR)', value: 'EUR' },
  { title: 'جنيه إسترليني (GBP)', value: 'GBP' },
]

const statusOptions = [
  { title: 'نشط', value: 'active' },
  { title: 'غير نشط', value: 'inactive' },
  { title: 'مغلق', value: 'closed' },
]

function submit() {
  form.put(`/finance/bank-accounts/${props.bankAccount.id}`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('Edit Bank Account')" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span class="text-h5">تعديل الحساب البنكي - {{ bankAccount.account_name }}</span>
          <VBtn
            variant="text"
            @click="$inertia.visit(`/finance/bank-accounts/${bankAccount.id}`)"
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
                  v-model="form.kind"
                  :items="[{ title: 'حساب بنكي', value: 'bank' }, { title: 'خزينة نقدية', value: 'cash' }]"
                  label="النوع *"
                  :error-messages="form.errors.kind"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.branch_id"
                  :items="branches"
                  item-title="name"
                  item-value="id"
                  label="الفرع"
                  clearable
                  :error-messages="form.errors.branch_id"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.account_name"
                  label="اسم الحساب *"
                  placeholder="أدخل اسم الحساب"
                  :error-messages="form.errors.account_name"
                />
              </VCol>

              <VCol
                v-if="form.kind === 'bank'"
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.bank_name"
                  label="اسم البنك *"
                  placeholder="أدخل اسم البنك"
                  :error-messages="form.errors.bank_name"
                />
              </VCol>

              <VCol
                v-if="form.kind === 'bank'"
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.account_number"
                  label="رقم الحساب *"
                  placeholder="أدخل رقم الحساب"
                  :error-messages="form.errors.account_number"
                />
              </VCol>

              <VCol
                v-if="form.kind === 'bank'"
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.iban"
                  label="IBAN"
                  placeholder="SA1234567890123456789012"
                  :error-messages="form.errors.iban"
                />
              </VCol>

              <VCol
                v-if="form.kind === 'bank'"
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model="form.swift_code"
                  label="SWIFT Code"
                  placeholder="ABCDSAJE"
                  :error-messages="form.errors.swift_code"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppAutocomplete
                  v-model="form.account_id"
                  :items="accounts.map(a => ({ title: `${a.account_code} - ${a.account_name}`, value: a.id }))"
                  label="الحساب في دليل الحسابات"
                  :hint="form.kind === 'cash' ? 'حركات الخزينة تترحل عليه' : 'حركات البنك تترحل عليه وتتطابق مع كشف البنك. بدونه لا يُختار البنك في الدفعات والتحويلات.'"
                  persistent-hint
                  clearable
                  :error-messages="form.errors.account_id"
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

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.opening_balance"
                  :label="form.currency === 'EGP' ? 'الرصيد الافتتاحي' : 'الرصيد الافتتاحي (بالجنيه المصري)'"
                  type="number"
                  step="0.01"
                  min="0"
                  placeholder="0.00"
                  :error-messages="form.errors.opening_balance"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppTextField
                  v-model.number="form.balance"
                  label="الرصيد الحالي"
                  type="number"
                  step="0.01"
                  :readonly="!!form.account_id"
                  :hint="form.account_id ? 'يُحسب تلقائياً من القيود المرحّلة على حساب الدليل' : ''"
                  persistent-hint
                  placeholder="0.00"
                  :error-messages="form.errors.balance"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.status"
                  :items="statusOptions"
                  label="الحالة"
                  :error-messages="form.errors.status"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.opening_date"
                  label="تاريخ الافتتاح *"
                  :error-messages="form.errors.opening_date"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppDateTimePicker
                  v-model="form.closing_date"
                  label="تاريخ الإغلاق"
                  :error-messages="form.errors.closing_date"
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
                    @click="$inertia.visit(`/finance/bank-accounts/${bankAccount.id}`)"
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
