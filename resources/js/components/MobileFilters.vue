<script setup lang="ts">
import { ref } from 'vue'

/** الموبايل: الفلاتر مطوية خلف زر «الفلاتر». من 600px فأعلى تظهر دائماً. */
defineProps<{ count?: number }>()

const open = ref(false)
</script>

<template>
  <div>
    <VBtn
      class="mobile-filters__toggle"
      block
      variant="outlined"
      color="secondary"
      prepend-icon="tabler-filter"
      :aria-expanded="open"
      @click="open = !open"
    >
      الفلاتر<template v-if="count">
        ({{ count }})
      </template>
    </VBtn>
    <div :class="['mobile-filters__body', { 'mobile-filters__body--open': open }]">
      <slot />
    </div>
  </div>
</template>

<style scoped lang="scss">
.mobile-filters__toggle {
  display: none !important;
}

@media (max-width: 599px) {
  .mobile-filters__toggle {
    display: inline-grid !important;
  }

  .mobile-filters__body {
    display: none;
  }

  .mobile-filters__body--open {
    display: block;
    margin-top: 0.75rem;
  }
}
</style>
