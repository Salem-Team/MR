<script setup lang="ts">
import { computed } from 'vue'

/** سعر الصرف لمستند بعملة أجنبية؛ لا يظهر للجنيه لأن الدفاتر بالجنيه. */
const props = defineProps<{ form: any; amount?: number | string | null; invoiceRate?: number | string | null }>()

const hint = computed(() => {
  const parts = [`كم جنيهاً لكل 1 ${props.form.currency}`]
  const egp = Number(props.amount) * Number(props.form.exchange_rate)
  if (egp > 0)
    parts.push(`المعادل: ${new Intl.NumberFormat('ar-EG', { maximumFractionDigits: 2 }).format(egp)} ج.م`)
  if (Number(props.invoiceRate) > 0)
    parts.push(`سعر الفاتورة: ${Number(props.invoiceRate)} (الفرق يُسجل فروق عملة)`)

  return parts.join(' — ')
})
</script>

<template>
  <VCol
    v-if="form.currency && form.currency !== 'EGP'"
    cols="12"
    md="6"
  >
    <AppTextField
      v-model="form.exchange_rate"
      type="number"
      step="any"
      min="0"
      label="سعر الصرف *"
      :hint="hint"
      persistent-hint
      :error-messages="form.errors.exchange_rate"
    />
  </VCol>
</template>
