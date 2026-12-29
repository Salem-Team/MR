<script lang="ts" setup>
import { computed, nextTick, useAttrs, useSlots, watch } from 'vue'
import { useStableFormElementId } from '@core/utils/useStableFormElementId'
import FormFieldInlineErrors from '@/components/FormFieldInlineErrors.vue'
import { normalizeHtmlDateInputValue } from '@/utils/date'
import { normalizeFieldErrorMessages } from '@/utils/formFieldErrors'
import { RequiredLabel } from '@/utils/requiredStar'

defineOptions({
  name: 'AppTextField',
  inheritAttrs: false,
})

const attrs = useAttrs()
const slots = useSlots()
const showPassword = ref(false)

const isDateField = computed(() => String(attrs.type ?? '').toLowerCase() === 'date')

/** مزامنة نموذج الوالد عند وصول تاريخ بصيغة غير ISO (مثلاً بعد toLocaleDateString). */
watch(
  () => [attrs.type, attrs.modelValue] as const,
  () => {
    if (!isDateField.value)
      return
    const v = attrs.modelValue
    if (v == null || v === '')
      return
    const n = normalizeHtmlDateInputValue(v)
    if (n !== v && typeof attrs['onUpdate:modelValue'] === 'function') {
      nextTick(() => {
        (attrs['onUpdate:modelValue'] as (x: string) => void)(n)
      })
    }
  },
  { immediate: true },
)

const labelId = useStableFormElementId('app-text-field')

const label = computed(() => attrs.label as string | undefined)
const isPasswordField = computed(() => String(attrs.type ?? '').toLowerCase() === 'password')

const fieldErrorLines = computed(() => normalizeFieldErrorMessages(attrs['error-messages']))

const mergedTextFieldAttrs = computed(() => {
  const hasCustomAppendIcon = Boolean(attrs['append-inner-icon']) || Boolean(slots['append-inner'])
  const hideDetailsForInlineErrors = fieldErrorLines.value.length > 0

  const base: Record<string, unknown> = {
    ...attrs,
    'class': null,
    'label': undefined,
    'variant': 'outlined',
    'aria-labelledby': labelId.value,
    'type': isPasswordField.value ? (showPassword.value ? 'text' : 'password') : attrs.type,
    'hide-details': hideDetailsForInlineErrors ? true : (attrs['hide-details'] ?? false),
    'append-inner-icon': isPasswordField.value && !hasCustomAppendIcon
      ? (showPassword.value ? 'tabler-eye-off' : 'tabler-eye')
      : attrs['append-inner-icon'],
  }

  if (isDateField.value) {
    if (base.modelValue != null && base.modelValue !== '')
      base.modelValue = normalizeHtmlDateInputValue(base.modelValue)
    const orig = base['onUpdate:modelValue'] as ((v: unknown) => void) | undefined
    if (typeof orig === 'function') {
      base['onUpdate:modelValue'] = (v: unknown) => {
        orig(normalizeHtmlDateInputValue(v))
      }
    }
  }

  return base
})

function onClickAppendInner(event: Event) {
  if (isPasswordField.value)
    showPassword.value = !showPassword.value

  const handler = attrs.onClickAppendInner || attrs['onClick:appendInner']
  if (typeof handler === 'function')
    handler(event)
}
</script>

<template>
  <div
    class="app-text-field app-text-field--labeled flex-grow-1"
    :class="[$attrs.class, label ? 'app-text-field--has-label' : '']"
  >
    <label
      v-if="label"
      :id="labelId"
      class="app-field-label text-body-2 text-wrap"
    ><RequiredLabel :text="label" /></label>
    <VTextField
      v-bind="mergedTextFieldAttrs"
      @click:append-inner="onClickAppendInner"
    >
      <template
        v-for="(_, name) in $slots"
        #[name]="slotProps"
      >
        <slot
          :name="name"
          v-bind="slotProps || {}"
        />
      </template>
    </VTextField>
    <FormFieldInlineErrors :messages="attrs['error-messages']" />
  </div>
</template>

<style lang="scss" scoped>
/* مسافة مريحة بين التسمية والحقل في كل النظام */
.app-field-label {
  display: block;
  line-height: 15px;
  margin-block-end: 0.25rem; /* نفس AppSelect و AppDateTimePicker ليصطف الحقلان */
  color: rgba(var(--v-theme-on-surface), 0.85);
}
</style>
