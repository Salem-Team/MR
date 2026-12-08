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
  display: flex;
  align-items: center;
  gap: 7px;
  margin-top: 9px;
  padding: 12px 10px 6px;
  border-top: 1px solid var(--sb-border);

  &:first-child {
    margin-top: 0;
    padding-top: 2px;
    border-top: 0;
  }

  &--hidden {
    justify-content: center;
    padding-block: 8px 2px;

    .sidebar-section__text {
      display: none;
    }
  }
}

.sidebar-section__line {
  width: 2.5px;
  height: 10px;
  border-radius: 999px;
  background: var(--sb-group);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--sb-group) 16%, transparent);
  flex-shrink: 0;
}

.sidebar-section__text {
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: color-mix(in srgb, var(--sb-group) 58%, var(--sb-muted));
}
</style>
