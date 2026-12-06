<script setup lang="ts">
/**
 * Enterprise Navbar Action Group — single source for spacing, alignment, and visual consistency.
 * Design tokens: action height 40px, icon 20px, gap 10px, divider 28px height.
 */
</script>

<template>
  <div class="navbar-action-group" role="group" aria-label="إجراءات الشريط العلوي">
    <slot />
  </div>
</template>

<style lang="scss" scoped>
.navbar-action-group {
  --navbar-action-height: 40px;
  --navbar-action-icon-size: 20px;
  --navbar-action-gap: 10px;
  --navbar-action-radius: 10px;
  --navbar-divider-height: 28px;

  display: flex;
  align-items: center;
  gap: var(--navbar-action-gap);
  flex-shrink: 0;
  min-width: 0;
  min-height: var(--navbar-action-height);

  @media (max-width: 919px) {
    --navbar-action-gap: 8px;
  }
  @media (max-width: 479px) {
    --navbar-action-gap: 6px;
  }
  @media (max-width: 374px) {
    --navbar-action-gap: 4px;
  }
}
</style>
