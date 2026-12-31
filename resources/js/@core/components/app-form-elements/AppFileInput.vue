<script lang="ts" setup>
import { computed, useAttrs } from 'vue'
import { useStableFormElementId } from '@core/utils/useStableFormElementId'
import { RequiredLabel } from '@/utils/requiredStar'

defineOptions({
  name: 'AppFileInput',
  inheritAttrs: false,
})

const attrs = useAttrs()
const labelId = useStableFormElementId('app-file-input')
const label = computed(() => attrs.label as string | undefined)

const bindAttrs = computed(() => ({
  ...attrs,
  'class': null,
  'label': undefined,
  'variant': 'outlined',
  'aria-labelledby': labelId.value,
}))
</script>

<template>
  <div
    class="app-file-input flex-grow-1"
    :class="attrs.class"
  >
    <label
      v-if="label"
      :id="labelId"
      class="mb-1 text-body-2 lh-15 d-block"
    ><RequiredLabel :text="label" /></label>

    <VFileInput v-bind="bindAttrs">
      <template
        v-for="(_, name) in $slots"
        #[name]="slotProps"
      >
        <slot
          :name="name"
          v-bind="slotProps || {}"
        />
      </template>
    </VFileInput>
  </div>
</template>
