<script setup lang="ts">
/**
 * ROOTK white-label brand chrome — logo + display name from useBranding only.
 */
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'

const props = withDefaults(defineProps<{
  href?: string | null
  imgClass?: string
  titleClass?: string
  showTitle?: boolean
  size?: number
}>(), {
  href: '/',
  imgClass: '',
  titleClass: '',
  showTitle: true,
  size: 40,
})

const { displayName, logoUrl } = useBranding()

const tag = computed(() => (props.href ? Link : 'div'))
const bind = computed(() => (props.href ? { href: props.href } : {}))
const logoStyle = computed(() => ({
  height: `${props.size}px`,
  width: 'auto',
  maxWidth: '140px',
  objectFit: 'contain' as const,
}))
</script>

<template>
  <component :is="tag" v-bind="bind" class="brand-mark">
    <img
      :src="logoUrl"
      :alt="displayName"
      class="brand-mark__logo"
      :class="imgClass"
      :width="size"
      :height="size"
      :style="logoStyle"
    >
    <span v-if="showTitle" class="brand-mark__title" :class="titleClass">{{ displayName }}</span>
  </component>
</template>

<style scoped>
.brand-mark {
  display: inline-flex;
  align-items: center;
  gap: 0.75rem;
  text-decoration: none;
  color: inherit;
}

.brand-mark__title {
  font-weight: 700;
  letter-spacing: -0.02em;
  line-height: 1.2;
}
</style>
