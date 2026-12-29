<script setup lang="ts">
import { computed } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const props = defineProps<{
  budget: {
    id: number
    type: string
    year: number
    quarter: number | null
    project_id: number | null
    account_id: number | null
    amount: number
    variance_reason: string | null
  } | null
  types: Record<string, string>
  projects: Array<{ id: number; name: string; code: string; budget: { total?: number } | null }>
  accounts: Array<{ id: number; account_code: string; account_name: string }>
}>()

const title = props.budget ? 'تعديل موازنة' : 'إضافة موازنة'

const form = useForm({
  type: props.budget?.type ?? 'project',
  year: props.budget?.year ?? new Date().getFullYear(),
  quarter: props.budget?.quarter ?? 0,
  project_id: props.budget?.project_id ?? null,
  account_id: props.budget?.account_id ?? null,
  amount: props.budget?.amount ?? null,
  variance_reason: props.budget?.variance_reason ?? '',
})

const typeItems = Object.entries(props.types).map(([value, title]) => ({ title, value }))
const periods = [
  { title: 'سنوية', value: 0 },
  ...[1, 2, 3, 4].map(q => ({ title: `الربع ${q}`, value: q })),
]
const projectItems = props.projects.map(p => ({ title: `${p.code} - ${p.name}`, value: p.id }))
const accountItems = props.accounts.map(a => ({ title: `${a.account_code} - ${a.account_name}`, value: a.id }))

const projectBudget = computed(() => props.projects.find(p => p.id === form.project_id)?.budget?.total)

function submit() {
  form.transform(data => ({ ...data, quarter: data.quarter || null }))
  if (props.budget)
    form.put(`/finance/budgets/${props.budget.id}`)
  else
    form.post('/finance/budgets')
}
</script>

<template>
  <Head :title="title" />

  <div dir="rtl">
    <VCard>
      <VCardTitle>{{ title }}</VCardTitle>
      <VDivider />
      <VCardText>
        <VForm @submit.prevent="submit">
          <FormFeedbackSummary :inertia-form="form" />
          <VRow>
            <VCol
              cols="12"
              md="4"
            >
              <AppSelect
                v-model="form.type"
                :items="typeItems"
                label="نوع الموازنة *"
                :error-messages="form.errors.type"
              />
            </VCol>
            <VCol
              cols="12"
              md="4"
            >
              <AppTextField
                v-model.number="form.year"
                type="number"
                label="السنة *"
                :error-messages="form.errors.year"
              />
            </VCol>
            <VCol
              cols="12"
              md="4"
            >
              <AppSelect
                v-model="form.quarter"
                :items="periods"
                label="الفترة"
                :error-messages="form.errors.quarter"
              />
            </VCol>
            <VCol
              v-if="form.type !== 'stores' && form.type !== 'training'"
              cols="12"
              md="6"
            >
              <AppAutocomplete
                v-model="form.project_id"
                :items="projectItems"
                :label="form.type === 'project' ? 'المشروع *' : 'المشروع (اختياري)'"
                :hint="projectBudget !== undefined ? `موازنة ملف المشروع: ${projectBudget}` : ''"
                persistent-hint
                clearable
                :error-messages="form.errors.project_id"
              />
            </VCol>
            <VCol
              v-if="form.type === 'project' || form.type === 'expense'"
              cols="12"
              md="6"
            >
              <AppAutocomplete
                v-model="form.account_id"
                :items="accountItems"
                :label="form.type === 'expense' ? 'بند المصروف *' : 'بند المصروف (اختياري)'"
                clearable
                :error-messages="form.errors.account_id"
              />
            </VCol>
            <VCol
              cols="12"
              md="6"
            >
              <AppTextField
                v-model="form.amount"
                type="number"
                min="0"
                step="0.01"
                label="مبلغ الموازنة *"
                :error-messages="form.errors.amount"
              />
            </VCol>
            <VCol cols="12">
              <AppTextarea
                v-model="form.variance_reason"
                label="سبب الانحراف"
                rows="3"
                :error-messages="form.errors.variance_reason"
              />
            </VCol>
            <VCol
              cols="12"
              class="d-flex gap-3"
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
                @click="router.visit('/finance/budgets')"
              >
                إلغاء
              </VBtn>
            </VCol>
          </VRow>
        </VForm>
      </VCardText>
    </VCard>
  </div>
</template>
