<script lang="ts" setup>
import { computed, useAttrs } from 'vue'
import { useStableFormElementId } from '@core/utils/useStableFormElementId'
import { useSearchableSelectField } from '@core/composables/useSearchableSelectField'
import { RequiredLabel } from '@/utils/requiredStar'

defineOptions({
  name: 'AppAutocomplete',
  inheritAttrs: false,
})

const attrs = useAttrs() as Record<string, unknown>

const labelId = useStableFormElementId('app-autocomplete')

const label = computed(() => attrs.label as string | undefined)

const { fieldAttrs, mergedMenuProps } = useSearchableSelectField({
  attrs, // بدون نسخ: النسخة تجمّد القيمة والعناصر وقت الفتح
  baseContentClasses: ['app-inner-list', 'app-autocomplete__content', 'v-autocomplete__content'],
})

const bindAttrs = computed(() => ({
  ...fieldAttrs.value,
  class: null,
  label: undefined,
  variant: 'outlined',
  'aria-labelledby': labelId.value,
  'error-messages': attrs['error-messages'],
  menuProps: mergedMenuProps.value,
}))
</script>

<template>
  <div
    class="app-autocomplete flex-grow-1"
    :class="$attrs.class"
  >
    <label
      v-if="label"
      :id="labelId"
      class="app-field-label text-body-2"
    ><RequiredLabel :text="label" /></label>
    <VAutocomplete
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
  </div>
</template>

<style lang="scss" scoped>
/* نفس مسافة تسمية AppTextField حتى تتحاذى الحقول المتجاورة */
.app-field-label {
  display: block;
  line-height: 1.4;
  margin-block-end: 0.5rem;
}
@media (min-width: 600px) {
  .app-field-label {
    margin-block-end: 0.625rem;
  }
}
</style>
