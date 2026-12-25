<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import { basicPaymentMethods, nonCashMethods, paymentMethodItems } from '@/constants/paymentMethods'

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
  /** نقدي / تحويل / إنستاباي فقط */
  basic?: boolean
  /** مع تمريره تظهر قائمة الحساب البنكي للدفع غير النقدي */
  bankAccountId?: number | null
  bankErrorMessages?: string | string[]
}>(), {
  basic: false,
  bankAccountId: undefined,
  bankErrorMessages: () => [],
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
  'update:bankAccountId': [value: number | null]
}>()

// القيمة المحفوظة قديماً تبقى ظاهرة حتى لو خارج الاختيارات الأساسية
const items = computed(() => paymentMethodItems(props.custodies !== null)
  .filter(i => !props.basic || basicPaymentMethods.includes(i.value) || i.value === props.modelValue))

const page = usePage()
const banks = computed(() => ((page.props as any).bank_account_options ?? []) as { value: number; title: string }[])
const needsBank = computed(() => props.bankAccountId !== undefined && nonCashMethods.includes(props.modelValue ?? ''))

// الحساب الوحيد يُختار تلقائياً، والنقدي لا يحمل حساباً
watch([needsBank, () => props.bankAccountId], ([needs, id]) => {
  if (id === undefined)
    return
  if (!needs && id !== null)
    emit('update:bankAccountId', null)
  else if (needs && id === null && banks.value.length === 1)
    emit('update:bankAccountId', banks.value[0].value)
}, { immediate: true })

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
    v-if="needsBank"
    class="mt-3"
    :model-value="bankAccountId"
    :items="banks"
    label="الحساب البنكي *"
    no-data-text="لا يوجد حساب بنكي مربوط بدليل الحسابات"
    :error-messages="bankErrorMessages"
    @update:model-value="emit('update:bankAccountId', $event)"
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
