<script setup lang="ts">
import { computed, ref } from 'vue'
import FormDialogShell from '@/components/FormDialogShell.vue'
import AccountAnalysisSelect from '@/components/finance/AccountAnalysisSelect.vue'
import { type DistributeMode, distributionError, splitByWeights } from '@/utils/distributeLine'

const props = defineProps<{
  line: { account_id: number | null; debit_amount: number; credit_amount: number; tax_amount: number | string | null; cost_center_id: number | null; analysis_id: number | null }
  costCenters?: Array<{ id: number; code: string; name: string }>
  analyses?: Array<{ id: number; account_id: number; label: string }>
}>()

const emit = defineEmits<{ close: []; apply: [lines: any[]] }>()

const total = computed(() => Number(props.line.debit_amount) || Number(props.line.credit_amount) || 0)
const mode = ref<DistributeMode>('percent')
const part = () => ({ value: null as number | string | null, cost_center_id: props.line.cost_center_id, analysis_id: props.line.analysis_id })
const parts = ref([part(), part()])

const values = computed(() => parts.value.map(p => Number(p.value) || 0))
const error = computed(() => distributionError(total.value, mode.value, values.value))
const preview = computed(() => error.value ? [] : splitByWeights(total.value, values.value))

function apply() {
  if (error.value)
    return
  const side = Number(props.line.debit_amount) > 0 ? 'debit_amount' : 'credit_amount'
  const tax = Number(props.line.tax_amount) || 0
  const taxes = tax ? splitByWeights(tax, values.value) : []

  emit('apply', parts.value.map((p, i) => ({
    ...props.line,
    [side]: preview.value[i],
    tax_amount: tax ? taxes[i] : null,
    cost_center_id: p.cost_center_id,
    analysis_id: p.analysis_id,
  })))
}
</script>

<template>
  <FormDialogShell
    title="توزيع مبلغ السطر"
    :subtitle="`المبلغ: ${total.toFixed(2)} EGP`"
    submit-label="توزيع"
    :disabled="!!error"
    :max-width="900"
    @close="emit('close')"
    @submit="apply"
  >
    <VRow>
      <VCol
        cols="12"
        md="4"
      >
        <AppSelect
          v-model="mode"
          :items="[{ title: 'بنسبة مئوية', value: 'percent' }, { title: 'بقيمة', value: 'value' }]"
          label="طريقة التوزيع"
        />
      </VCol>
    </VRow>

    <VRow
      v-for="(row, i) in parts"
      :key="i"
      class="align-start"
    >
      <VCol
        cols="12"
        md="3"
      >
        <AppTextField
          v-model="row.value"
          type="number"
          step="0.01"
          min="0"
          :label="mode === 'percent' ? 'النسبة %' : 'القيمة'"
          :hint="mode === 'percent' && preview[i] ? `${preview[i].toFixed(2)} EGP` : ''"
          persistent-hint
        />
      </VCol>
      <VCol
        cols="12"
        md="4"
      >
        <AppSelect
          v-model="row.cost_center_id"
          :items="(costCenters ?? []).map(c => ({ title: `${c.code} - ${c.name}`, value: c.id }))"
          label="مركز التكلفة"
          clearable
        />
      </VCol>
      <VCol
        cols="10"
        md="4"
      >
        <AccountAnalysisSelect
          v-model="row.analysis_id"
          :account-id="line.account_id"
          :analyses="analyses"
        />
      </VCol>
      <VCol
        cols="2"
        md="1"
        class="d-flex align-end"
      >
        <VBtn
          v-if="parts.length > 2"
          icon
          size="small"
          color="error"
          variant="text"
          aria-label="حذف الجزء"
          @click="parts.splice(i, 1)"
        >
          <VIcon icon="tabler-trash" />
        </VBtn>
      </VCol>
    </VRow>

    <VBtn
      variant="tonal"
      prepend-icon="tabler-plus"
      class="mt-2"
      @click="parts.push(part())"
    >
      إضافة جزء
    </VBtn>

    <VAlert
      v-if="error"
      type="warning"
      variant="tonal"
      class="mt-4"
    >
      {{ error }}
    </VAlert>
  </FormDialogShell>
</template>
