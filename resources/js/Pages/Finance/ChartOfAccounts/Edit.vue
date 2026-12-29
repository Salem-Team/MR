<script setup lang="ts">
import { computed, watch } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import AccountAttributeFields from '@/components/finance/AccountAttributeFields.vue'
import { defaultStatementImpact, statementImpactOptionsFor } from '@/utils/accountAttributes'

const props = defineProps<{
  account: {
    id: number
    account_code: string
    account_name: string
    account_type: string
    parent_account_id: number | null
    description: string | null
    opening_balance: number
    is_active: boolean
    normal_balance: string | null
    accepts_costs: boolean
    activity_type: string
    activity_type_other: string | null
    cost_center_policy: string
    analysis_type: string
    statement_impact: string | null
  }
  parentAccounts: Array<{ id: number; account_code: string; account_name: string; account_type: string; level: number }>
}>()

const { t } = useI18n()

const form = useForm({
  account_code: props.account.account_code,
  account_name: props.account.account_name,
  account_type: props.account.account_type,
  parent_account_id: props.account.parent_account_id,
  description: props.account.description || '',
  opening_balance: props.account.opening_balance,
  is_active: props.account.is_active,
  normal_balance: props.account.normal_balance || 'Debit',
  accepts_costs: !!props.account.accepts_costs,
  activity_type: props.account.activity_type || 'operating',
  activity_type_other: props.account.activity_type_other || '',
  cost_center_policy: props.account.cost_center_policy || 'optional',
  analysis_type: props.account.analysis_type || 'general',
  statement_impact: props.account.statement_impact || defaultStatementImpact(props.account.account_type),
})

watch(() => form.account_type, (type) => {
  form.statement_impact = defaultStatementImpact(type)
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
  return props.parentAccounts.filter(pa => pa.account_type === form.account_type && pa.id !== props.account.id)
})

function submit() {
  form.put(`/finance/chart-of-accounts/${props.account.id}`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('Edit Account')" />

  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center justify-space-between">
          <span class="text-h5">تعديل الحساب - {{ account.account_code }}</span>
          <VBtn
            variant="text"
            @click="$inertia.visit(`/finance/chart-of-accounts/${account.id}`)"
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
                  label="رمز الحساب *"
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
                  label="الرصيد الافتتاحي *"
                  type="number"
                  step="0.01"
                  min="0"
                  placeholder="0.00"
                  :error-messages="form.errors.opening_balance"
                />
              </VCol>

              <AccountAttributeFields :form="form" />

              <VCol
                cols="12"
                md="6"
              >
                <AppSelect
                  v-model="form.statement_impact"
                  :items="statementImpactOptionsFor(form.account_type)"
                  label="أثره على القوائم المالية *"
                  hint="إيراد أو مصروف أثره «حقوق الملكية» يظهر فيها مباشرة ولا يدخل صافي الربح"
                  persistent-hint
                  :error-messages="form.errors.statement_impact"
                />
              </VCol>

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
                    @click="$inertia.visit(`/finance/chart-of-accounts/${account.id}`)"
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
