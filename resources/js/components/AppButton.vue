<script setup lang="ts">
/**
 * AppButton — Enterprise Design System
 * زر موحد: Primary #1180ee، Hover #0B2A6F، radius 8px، height 44px
 * يستخدم VBtn مع قيم افتراضية مطابقة للـ Design System
 */
import { VBtn } from 'vuetify/components'

withDefaults(
  defineProps<{
    /** لون الزر: primary (أزرق غامق)، secondary (أزرق رئيسي)، accent، outlined، text */
    color?: 'primary' | 'secondary' | 'accent' | 'success' | 'error' | 'warning' | 'info' | 'default'
    variant?: 'flat' | 'outlined' | 'text' | 'tonal' | 'plain'
    size?: 'x-small' | 'small' | 'default' | 'large'
    block?: boolean
    disabled?: boolean
    loading?: boolean
    rounded?: string | boolean
    to?: string | object
    href?: string
  }>(),
  {
    color: 'secondary',
    variant: 'flat',
    size: 'default',
    block: false,
    disabled: false,
    loading: false,
    rounded: 'lg',
  },
)
</script>

<template>
  <VBtn
    v-bind="$attrs"
    :color="color"
    :variant="variant"
    :size="size"
    :block="block"
    :disabled="disabled"
    :loading="loading"
    :rounded="rounded"
    :to="to"
    :href="href"
    class="app-button"
  >
    <slot />
  </VBtn>
</template>

<style scoped>
.app-button {
  min-height: var(--ds-button-height, 44px);
  border-radius: var(--ds-radius-button, 8px);
}
</style>
