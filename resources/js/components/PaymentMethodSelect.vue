<script setup lang="ts">
import { paymentMethodItems } from '@/constants/paymentMethods'

/**
 * قائمة طريقة الدفع الموحّدة. مع `custodies` تظهر خيار «على العهدة» وقائمة العهد المفتوحة تحته.
 */
const props = withDefaults(defineProps<{
  modelValue: string | null
  custodyId?: number | null
  custodies?: { value: number; title: string }[] | null
  label?: string
  clearable?: boolean
  errorMessages?: string | string[]
  custodyErrorMessages?: string | string[]
}>(), {
  custodyId: null,
  custodies: null,
  label: 'طريقة الدفع',
  clearable: false,
  errorMessages: () => [],
  custodyErrorMessages: () => [],
})

const emit = defineEmits<{
  'update:modelValue': [value: string | null]
  'update:custodyId': [value: number | null]
}>()

const items = computed(() => paymentMethodItems(props.custodies !== null))

function onMethod(value: string | null) {
  emit('update:modelValue', value)
  if (value !== 'custody') emit('update:custodyId', null)
}
</script>

<template>
  <AppSelect
    :model-value="modelValue"
    :items="items"
    :label="label"
    :clearable="clearable"
    :error-messages="errorMessages"
    @update:model-value="onMethod"
  />
  <AppSelect
    v-if="modelValue === 'custody'"
    class="mt-3"
    :model-value="custodyId"
    :items="custodies ?? []"
    label="العهدة المستلمة عليها *"
    no-data-text="لا توجد عهدة معتمدة مفتوحة"
    :error-messages="custodyErrorMessages"
    @update:model-value="emit('update:custodyId', $event)"
  />
</template>
