<script setup lang="ts">
import { computed, watch } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import AccountAttributeFields from '@/components/finance/AccountAttributeFields.vue'
import { defaultStatementImpact } from '@/utils/accountAttributes'

const props = defineProps<{
  parentAccounts: Array<{ id: number; account_code: string; account_name: string; account_type: string; level: number }>
}>()

const { t } = useI18n()

const form = useForm({
  account_code: '',
  account_name: '',
  account_type: 'assets',
  parent_account_id: null as number | null,
  description: '',
  opening_balance: 0,
  is_active: true,
  normal_balance: 'Debit',
  accepts_costs: false,
  activity_type: 'operating',
  activity_type_other: '',
  cost_center_policy: 'optional',
  analysis_type: 'general',
  statement_impact: 'balance_sheet',
})

// الافتراضي يتبع نوع الحساب عند الإنشاء
watch(() => form.account_type, (type) => {
  form.statement_impact = defaultStatementImpact(type)
  form.activity_type = type === 'equity' ? 'financing' : 'operating'
  form.accepts_costs = type === 'expenses'
  form.normal_balance = ['assets', 'expenses'].includes(type) ? 'Debit' : 'Credit'
})

const accountTypeOptions = [
  { title: 'الأصول', value: 'assets' },
  { title: 'الخصوم', value: 'liabilities' },
  { title: 'حقوق الملكية', value: 'equity' },
  { title: 'الإيرادات', value: 'revenue' },
  { title: 'المصروفات', value: 'expenses' },
]

const normalBalanceOptions = [
  { title: 'مدين', value: 'Debit' },
  { title: 'دائن', value: 'Credit' },
]

const filteredParentAccounts = computed(() => {
  if (!form.account_type)
    return props.parentAccounts
  return props.parentAccounts.filter(pa => pa.account_type === form.account_type)
})

function submit() {
  form.post('/finance/chart-of-accounts', {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('Add New Account')" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span class="text-h5">إضافة حساب جديد</span>
          <VBtn
            variant="text"
            @click="$inertia.visit('/finance/chart-of-accounts')"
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
                  v-model="form.account_code"
                  label="رمز الحساب (اختياري - سيتم توليده تلقائياً)"
                  placeholder="مثال: 1100"
                  :error-messages="form.errors.account_code"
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
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.account_type"
                  :items="accountTypeOptions"
                  label="نوع الحساب *"
                  :error-messages="form.errors.account_type"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.parent_account_id"
                  :items="filteredParentAccounts.map(pa => ({ title: `${pa.account_code} - ${pa.account_name}`, value: pa.id }))"
                  label="الحساب الأب (اختياري)"
                  clearable
                  :error-messages="form.errors.parent_account_id"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.normal_balance"
                  :items="normalBalanceOptions"
                  label="الرصيد الطبيعي"
                  hint="يتحدد من نوع الحساب"
                  persistent-hint
                  disabled
                  :error-messages="form.errors.normal_balance"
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

              <AccountAttributeFields :form="form" />

              <VCol cols="12">
                <AppTextarea
                  v-model="form.description"
                  label="الوصف"
                  placeholder="وصف الحساب"
                  rows="3"
                  :error-messages="form.errors.description"
                />
              </VCol>

              <VCol
                cols="12"
                md="6"
              >
                <VCheckbox
                  v-model="form.is_active"
                  label="نشط"
                  :error-messages="form.errors.is_active"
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
                    @click="$inertia.visit('/finance/chart-of-accounts')"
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
