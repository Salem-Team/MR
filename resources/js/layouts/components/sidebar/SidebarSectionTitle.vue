<script setup lang="ts">
defineOptions({ name: 'SidebarSectionTitle' })

defineProps<{
  title: string
  visible?: boolean
}>()
</script>

<template>
  <div
    v-if="title"
    class="sidebar-section"
    :class="{ 'sidebar-section--hidden': visible === false }"
  >
    <span class="sidebar-section__line" aria-hidden="true" />
    <span class="sidebar-section__text">{{ title }}</span>
  </div>
</template>

<style scoped lang="scss">
.sidebar-section {
  margin: 24px 0 12px;
  padding: 0 14px;
  display: flex;
  align-items: center;
  gap: 12px;

  &:first-child {
    margin-top: 6px;
  }

  &--hidden {
    margin: 16px 0 8px;
    padding: 0 14px;

    .sidebar-section__text {
      opacity: 0;
      pointer-events: none;
      width: 0;
      overflow: hidden;
    }

    .sidebar-section__line {
      flex: 1;
      max-width: 20px;
      height: 2px;
      border-radius: 1px;
      background: rgba(var(--v-theme-on-surface), 0.12);
    }
  }
}

.sidebar-section__line {
  width: 5px;
  height: 5px;
  border-radius: 3px;
  background: rgba(var(--v-theme-primary), 0.55);
  flex-shrink: 0;
  transition: opacity 0.2s ease;
}

.sidebar-section__text {
  display: block;
  padding: 6px 0;
  font-size: 0.6875rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.1em;
  color: rgba(var(--v-theme-on-surface), 0.55);
  transition: opacity 0.2s ease;
  line-height: 1.2;
}
</style>
