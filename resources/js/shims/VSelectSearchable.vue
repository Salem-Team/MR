<script lang="ts" setup>
/**
 * بديل VSelect مع بحث مدمج (VAutocomplete).
 * يُفعَّل عبر alias في vite.config — استيراد VSelect الأصلي من مسار عميق لتجنب التكرار الحلقي.
 */
import { computed, useAttrs, useSlots } from 'vue'
// @ts-expect-error استيراد مباشر يتجاوز alias العام لـ vuetify/components/VSelect
import { VSelect as VSelectNative } from 'vuetify/components/VSelect/VSelect'
import { useSearchableSelectField } from '@core/composables/useSearchableSelectField'

defineOptions({
  name: 'VSelectSearchable',
  inheritAttrs: false,
})

const attrs = useAttrs() as Record<string, unknown>
const slots = useSlots()

const hasPrependItemSlot = computed(() => Boolean(slots['prepend-item']))

const { isSearchable, fieldAttrs, mergedMenuProps } = useSearchableSelectField({
  attrs,
  baseContentClasses: ['app-inner-list', 'app-select__content', 'v-select__content', 'app-v-select-menu'],
})

const bindAttrs = computed(() => ({
  ...fieldAttrs.value,
  menuProps: mergedMenuProps.value,
}))
</script>

<template>
  <VAutocomplete
    v-if="isSearchable"
    v-bind="bindAttrs"
  >
    <template
      v-if="!hasPrependItemSlot"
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

  <VSelectNative
    v-else
    v-bind="bindAttrs"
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
  </VSelectNative>
</template>
