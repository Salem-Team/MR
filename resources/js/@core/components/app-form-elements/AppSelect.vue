<script lang="ts" setup>
import { computed, useAttrs } from 'vue'
import { useStableFormElementId } from '@core/utils/useStableFormElementId'
import { useSearchableSelectField } from '@core/composables/useSearchableSelectField'
import FormFieldInlineErrors from '@/components/FormFieldInlineErrors.vue'
import { normalizeFieldErrorMessages } from '@/utils/formFieldErrors'
import { RequiredLabel } from '@/utils/requiredStar'

defineOptions({
  name: 'AppSelect',
  inheritAttrs: false,
})

const attrs = useAttrs() as Record<string, unknown>

const labelId = useStableFormElementId('app-select')

const label = computed(() => attrs.label as string | undefined)
const fieldErrorLines = computed(() => normalizeFieldErrorMessages(attrs['error-messages']))

const baseContentClasses = ['app-inner-list', 'app-select__content', 'v-select__content']
if (attrs.multiple !== undefined)
  baseContentClasses.push('v-list-select-multiple')

const { isSearchable, fieldAttrs, mergedMenuProps } = useSearchableSelectField({
  attrs,
  baseContentClasses,
  fieldErrorCount: computed(() => fieldErrorLines.value.length),
})

const bindAttrs = computed(() => ({
  ...fieldAttrs.value,
  class: null,
  label: undefined,
  variant: 'outlined',
  'aria-labelledby': labelId,
  menuProps: mergedMenuProps.value,
  'error-messages': attrs['error-messages'],
}))
</script>

<template>
  <div
    class="app-select flex-grow-1"
    :class="$attrs.class"
  >
    <label
      v-if="label"
      :id="labelId"
      class="mb-1 text-body-2 lh-15 d-block"
    ><RequiredLabel :text="label" /></label>

    <VAutocomplete
      v-if="isSearchable"
      v-bind="bindAttrs"
    >
      <template
        v-if="!$slots['prepend-item']"
        #prepend-item
      >
        <VListItem
          density="compact"
          class="select-search-hint"
          disabled
        >
          <template #prepend>
            <VIcon
              icon="tabler-search"
              size="16"
              class="text-medium-emphasis"
            />
          </template>
          <VListItemTitle class="text-caption text-medium-emphasis">
            اكتب للبحث في القائمة...
          </VListItemTitle>
        </VListItem>
        <VDivider class="mb-1" />
      </template>

      <template
        v-for="(_, name) in $slots"
        #[name]="slotProps"
      >
        <slot
          :name="name"
          v-bind="slotProps || {}"
        />
      </template>
    </VAutocomplete>

    <VSelect
      v-else
      v-bind="bindAttrs"
      :searchable="false"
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
    </VSelect>

    <FormFieldInlineErrors :messages="attrs['error-messages']" />
  </div>
</template>
