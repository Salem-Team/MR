<script lang="ts" setup>
import { computed, useAttrs } from 'vue'
import { useStableFormElementId } from '@core/utils/useStableFormElementId'
import FormFieldInlineErrors from '@/components/FormFieldInlineErrors.vue'
import { normalizeFieldErrorMessages } from '@/utils/formFieldErrors'
import { RequiredLabel } from '@/utils/requiredStar'

defineOptions({
  name: 'AppTextarea',
  inheritAttrs: false,
})

const attrs = useAttrs()
const labelId = useStableFormElementId('app-textarea')
const label = computed(() => attrs.label as string | undefined)

const fieldErrorLines = computed(() => normalizeFieldErrorMessages(attrs['error-messages']))

const vTextareaAttrs = computed(() => ({
  ...attrs,
  class: null,
  label: undefined,
  variant: 'outlined',
  'aria-labelledby': labelId.value,
  'hide-details': fieldErrorLines.value.length > 0 ? true : (attrs['hide-details'] ?? false),
}))
</script>

<template>
  <div
    class="app-textarea flex-grow-1"
    :class="attrs.class"
  >
    <label
      v-if="label"
      :id="labelId"
      class="mb-1 text-body-2 lh-15 d-block"
    ><RequiredLabel :text="label" /></label>
    <VTextarea
      v-bind="vTextareaAttrs"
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
    </VTextarea>
    <FormFieldInlineErrors :messages="attrs['error-messages']" />
  </div>
</template>
