<script lang="ts" setup>
import { computed, useAttrs } from 'vue'
import { useStableFormElementId } from '@core/utils/useStableFormElementId'
import { useSearchableSelectField } from '@core/composables/useSearchableSelectField'
import { RequiredLabel } from '@/utils/requiredStar'

defineOptions({
  name: 'AppCombobox',
  inheritAttrs: false,
})

const attrs = useAttrs() as Record<string, unknown>

const labelId = useStableFormElementId('app-combobox')

const label = computed(() => attrs.label as string | undefined)

const baseContentClasses = [
  'app-inner-list',
  'app-combobox__content',
  'v-combobox__content',
]
if (attrs.multiple !== undefined)
  baseContentClasses.push('v-list-select-multiple')

const { fieldAttrs, mergedMenuProps } = useSearchableSelectField({
  attrs,
  baseContentClasses,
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
    class="app-combobox flex-grow-1"
    :class="$attrs.class"
  >
    <label
      v-if="label"
      :id="labelId"
      class="mb-1 text-body-2 lh-15 d-block"
    ><RequiredLabel :text="label" /></label>

    <VCombobox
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
    </VCombobox>
  </div>
</template>
