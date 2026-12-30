<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import AccountAttributeFields from './AccountAttributeFields.vue'
import type { AccountRow } from './accountRows'
import { accountTypes } from './overviewFormat'
import FormDialogShell from '@/components/FormDialogShell.vue'
import { defaultStatementImpact, statementImpactOptionsFor } from '@/utils/accountAttributes'

const props = defineProps<{
  accounts: AccountRow[]
  account?: AccountRow
  parent?: AccountRow
  type?: string
  suggestedCode: string | null
  branches: Array<{ id: number; name: string }>
  branch: number | null
  /** الحساب نفسه وما تحته: لا يوضع تحتها */
  excluded: number[]
}>()

const emit = defineEmits<{ close: [] }>()

const { account } = props
const type = account?.account_type ?? props.parent?.account_type ?? props.type ?? 'assets'
function typeDefaults(value: string) {
  return {
    accepts_costs: value === 'expenses',
    activity_type: value === 'equity' ? 'financing' : 'operating',
    statement_impact: defaultStatementImpact(value),
  }
}

const form = useForm({
  account_code: account?.account_code ?? '',
  account_name: account?.account_name ?? '',
  account_type: type,
  parent_account_id: (account ? account.parent_account_id : props.parent?.id) ?? null,
  branch_id: account ? account.branch_id : props.parent?.branch_id ?? props.branch,
  description: account?.description ?? '',
  opening_balance: account?.opening_balance ?? 0,
  is_active: account?.is_active ?? true,
  cost_center_policy: account?.cost_center_policy ?? 'optional',
  analysis_type: account?.analysis_type ?? 'general',
  activity_type_other: account?.activity_type_other ?? '',
  ...(account
    ? { accepts_costs: account.accepts_costs, activity_type: account.activity_type, statement_impact: account.statement_impact }
    : typeDefaults(type)),
})

const parents = computed(() => props.accounts
  .filter(a => !props.excluded.includes(a.id) && (a.is_active || a.id === form.parent_account_id) && (!account || a.account_type === form.account_type))
  .map(a => ({ title: `${a.account_code} ${a.account_name}`, value: a.id })))

// النوع يتبع الحساب العام
watch(() => form.parent_account_id, (id) => {
  const parent = props.accounts.find(a => a.id === id)
  if (parent)
    form.account_type = parent.account_type
})
watch(() => form.account_type, value => Object.assign(form, typeDefaults(value)))

const suggesting = ref(false)
function suggest() {
  if (account)
    return
  router.reload({
    data: { under: form.parent_account_id ?? undefined, type: form.account_type },
    only: ['suggestedCode'],
    replace: true,
    onStart: () => { suggesting.value = true },
    onFinish: () => { suggesting.value = false },
  } as any)
}
watch(() => [form.parent_account_id, form.account_type], suggest, { immediate: true })

const path = computed(() => {
  const names: string[] = []
  const seen = new Set<number>()
  for (let up = props.accounts.find(a => a.id === form.parent_account_id); up && !seen.has(up.id); up = props.accounts.find(a => a.id === up?.parent_account_id)) {
    seen.add(up.id)
    names.unshift(up.account_name)
  }

  return [accountTypes[form.account_type], ...names]
})

const extras = ref(!!account)
const extraFields = ['account_code', 'activity_type', 'activity_type_other', 'cost_center_policy', 'analysis_type', 'accepts_costs', 'statement_impact', 'description', 'is_active']

/** another: يبقى النموذج مفتوحاً على نفس الحساب العام لإدخال التالي. */
function submit(another = false) {
  const options = {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
      if (!another)
        return emit('close')
      Object.assign(form, { account_code: '', account_name: '', opening_balance: 0, description: '' })
      suggest()
    },
    onError: (errors: Record<string, string>) => { extras.value ||= extraFields.some(f => errors[f]) },
  }
  account ? form.put(`/finance/chart-of-accounts/${account.id}`, options) : form.post('/finance/chart-of-accounts', options)
}
</script>

<template>
  <FormDialogShell
    :title="account ? `تعديل ${account.account_name}` : 'حساب جديد'"
    :subtitle="account ? 'كل تغيير يُسجَّل في سجل الحساب بالقيمة قبل وبعد' : 'اكتب الاسم واختر مكانه، والرقم والنوع يتحددان تلقائياً'"
    submit-label="حفظ الحساب"
    :loading="form.processing"
    @close="emit('close')"
    @submit="submit()"
  >
    <template v-if="!account" #footer-extra>
      <VBtn variant="tonal" :disabled="form.processing" @click="submit(true)">
        حفظ وإضافة آخر
      </VBtn>
    </template>

    <div class="accounts-page" :class="`acc-${form.account_type}`">
      <div class="place mb-5" :aria-busy="suggesting">
        <span class="code" dir="ltr">{{ form.account_code || (suggesting ? '…' : suggestedCode) }}</span>
        <div>
          <p class="text-body-2 mb-0">
            {{ path.join(' ‹ ') }}
          </p>
          <p class="font-weight-bold mb-0">
            {{ form.account_name || 'اسم الحساب' }}
          </p>
        </div>
      </div>

      <VRow>
        <VCol v-if="!form.parent_account_id" cols="12">
          <fieldset class="types">
            <legend>النوع *</legend>
            <label v-for="(title, value) in accountTypes" :key="value" :class="[`acc-${value}`, { 'is-on': form.account_type === value }]">
              <input v-model="form.account_type" type="radio" name="account_type" :value="value" class="d-sr-only">
              {{ title }}
            </label>
          </fieldset>
          <p v-if="form.errors.account_type" class="text-error text-body-2 mt-1 mb-0" role="alert">
            {{ form.errors.account_type }}
          </p>
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model="form.account_name" label="اسم الحساب *" placeholder="مثال: خزنة الفرع" maxlength="255" autofocus :error-messages="form.errors.account_name" />
        </VCol>
        <VCol cols="12" md="6">
          <AppAutocomplete v-model="form.parent_account_id" :items="parents" label="يتبع" placeholder="حساب رئيسي" persistent-placeholder clearable no-data-text="لا توجد حسابات بعد" :error-messages="form.errors.parent_account_id" />
        </VCol>
        <VCol v-if="branches.length" cols="12" md="6">
          <AppSelect
            v-model="form.branch_id"
            :items="branches.map(b => ({ title: b.name, value: b.id }))"
            label="الفرع"
            placeholder="كل الفروع"
            persistent-placeholder
            clearable
            :hint="account ? 'التغيير يسري على القيود الجديدة فقط' : ''"
            persistent-hint
            :error-messages="form.errors.branch_id"
          />
        </VCol>
        <VCol cols="12" md="6">
          <AppTextField v-model.number="form.opening_balance" label="الرصيد الافتتاحي (ج.م)" type="number" step="0.01" min="0" :error-messages="form.errors.opening_balance" />
        </VCol>
        <VCol cols="12">
          <VBtn variant="text" class="px-0" :append-icon="extras ? 'tabler-chevron-up' : 'tabler-chevron-down'" :aria-expanded="extras" @click="extras = !extras">
            إعدادات إضافية
          </VBtn>
        </VCol>
        <template v-if="extras">
          <VCol cols="12" md="6">
            <AppTextField v-model="form.account_code" :label="account ? 'رقم الحساب *' : 'رقم الحساب'" :placeholder="suggestedCode ?? ''" maxlength="20" :error-messages="form.errors.account_code" />
          </VCol>
          <VCol cols="12" md="6">
            <AppSelect
              v-model="form.statement_impact"
              :items="statementImpactOptionsFor(form.account_type)"
              label="يظهر في *"
              hint="«حقوق الملكية» لا تدخل صافي الربح"
              persistent-hint
              :error-messages="form.errors.statement_impact"
            />
          </VCol>
          <AccountAttributeFields :form="form" />
          <VCol cols="12" md="6">
            <VCheckbox v-model="form.is_active" label="نشط" :error-messages="form.errors.is_active" />
          </VCol>
          <VCol cols="12">
            <AppTextarea v-model="form.description" label="الوصف" rows="2" :error-messages="form.errors.description" />
          </VCol>
        </template>
      </VRow>
    </div>
  </FormDialogShell>
</template>

<style scoped>
.place {
  display: flex;
  align-items: center;
  border-radius: 10px;
  background: color-mix(in srgb, var(--acc) 9%, transparent);
  border-inline-start: 5px solid var(--acc);
  gap: 16px;
  overflow-wrap: anywhere;
  padding-block: 12px;
  padding-inline: 16px;
}

.place .code {
  color: var(--acc);
  font-size: 1.5rem;
  font-variant-numeric: tabular-nums;
  font-weight: 700;
}

.types {
  display: flex;
  flex-wrap: wrap;
  border: 0;
  gap: 8px;
}

.types legend {
  margin-block-end: 6px;
}

.types label {
  flex: 1 0 auto;
  border: 1px solid color-mix(in srgb, var(--acc) 45%, transparent);
  border-radius: 8px;
  color: var(--acc);
  cursor: pointer;
  font-weight: 600;
  padding-block: 10px;
  padding-inline: 14px;
  text-align: center;
}

.types label.is-on {
  background: var(--acc);
  color: rgb(var(--v-theme-surface));
}

.types label:focus-within {
  outline: 2px solid var(--acc);
  outline-offset: 2px;
}
</style>
