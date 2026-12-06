<script lang="ts" setup>
import { useI18n } from 'vue-i18n'
import { layoutConfig } from '@layouts'
import { can } from '@layouts/plugins/casl'
import { useLayoutConfigStore } from '@layouts/stores/config'
import type { NavSectionTitle } from '@layouts/types'

defineProps<{
  item: NavSectionTitle
}>()

const configStore = useLayoutConfigStore()
const shallRenderIcon = configStore.isVerticalNavMini()
const { t } = useI18n()
</script>

<template>
  <li
    v-if="can(item.action, item.subject)"
    class="nav-section-title"
  >
    <div class="title-wrapper">
      <Transition
        name="vertical-nav-section-title"
        mode="out-in"
      >
        <Component
          :is="shallRenderIcon ? layoutConfig.app.iconRenderer : 'span'"
          :key="shallRenderIcon"
          :class="shallRenderIcon ? 'placeholder-icon' : 'title-text'"
          v-bind="shallRenderIcon ? layoutConfig.icons.sectionTitlePlaceholder : {}"
        >
          {{ !shallRenderIcon ? (item.heading || '') : null }}
        </Component>
      </Transition>
    </div>
  </li>
</template>

<style lang="scss" scoped>
.nav-section-title {
  .title-wrapper {
    padding-inline: 16px; /* 32px is too much sometimes, let's align with links */
    padding-block: 10px; /* More breathing room */
    display: flex;
    align-items: center;
    position: relative;

    .title-text {
      font-size: 0.75rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.1em;
      color: rgba(var(--v-theme-on-surface), 0.4); /* Softer */
      white-space: nowrap;
      transition: color 0.2s ease;
    }
  }
}
</style>
