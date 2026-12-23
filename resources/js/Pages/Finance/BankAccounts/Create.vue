<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

defineProps<{ accounts: Array<{ id: number; account_code: string; account_name: string }> }>()

const { t } = useI18n()

const form = useForm({
  account_name: '',
  bank_name: '',
  account_number: '',
  iban: '',
  swift_code: '',
  currency: 'EGP',
  balance: 0,
  opening_balance: 0,
  status: 'active',
  opening_date: new Date().toLocaleDateString('en-CA'),
  closing_date: '',
  notes: '',
  account_id: null as number | null,
})

const currencyOptions = [
  { title: 'جنيه مصري (EGP)', value: 'EGP' },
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
  form.post('/finance/bank-accounts', {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('Add New Bank Account')" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span class="text-h5">إضافة حساب بنكي جديد</span>
          <VBtn
            variant="text"
            @click="$inertia.visit('/finance/bank-accounts')"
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
                <AppTextField
                  v-model="form.account_name"
                  label="اسم الحساب *"
                  placeholder="أدخل اسم الحساب"
                  :error-messages="form.errors.account_name"
                />
              </VCol>

              <VCol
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
                  hint="حركات البنك تترحل عليه وتتطابق مع كشف البنك. بدونه تترحل على النقدية."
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
                  label="الرصيد الافتتاحي"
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
                  min="0"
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
                    @click="$inertia.visit('/finance/bank-accounts')"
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
