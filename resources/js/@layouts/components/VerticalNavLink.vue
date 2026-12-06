<script lang="ts" setup>
import { Link } from '@inertiajs/vue3'
import { layoutConfig } from '@layouts'
import { can } from '@layouts/plugins/casl'
import { useLayoutConfigStore } from '@layouts/stores/config'
import type { NavLink } from '@layouts/types'
import { getComputedNavLinkToProp, isNavLinkActive } from '@layouts/utils'
import { useI18n } from 'vue-i18n'
import { useInertiaRouter } from '@/composables/useInertiaRoute'

defineProps<{
  item: NavLink
}>()

const configStore = useLayoutConfigStore()
const hideTitleAndBadge = configStore.isVerticalNavMini()
const router = useInertiaRouter()
const { t } = useI18n()
</script>

<template>
  <li
    v-if="can(item.action, item.subject)"
    class="nav-link"
    :class="{ disabled: item.disable }"
  >
    <Component
      :is="(item.href || item.to) ? Link : 'a'"
      v-bind="getComputedNavLinkToProp(item)"
      :class="{ 'router-link-active router-link-exact-active': isNavLinkActive(item, router) }"
      :title="hideTitleAndBadge ? item.title : undefined"
    >
      <div class="nav-item-content-wrapper">
        <Component
          :is="layoutConfig.app.iconRenderer || 'div'"
          v-bind="item.icon || layoutConfig.verticalNav.defaultNavItemIconProps"
          class="nav-item-icon"
        />
        <TransitionGroup name="transition-slide-x">
          <!-- 👉 Title -->
          <span
            v-if="!hideTitleAndBadge"
            key="title"
            class="nav-item-title"
          >
            {{ item.title || '' }}
          </span>

          <!-- 👉 Badge -->
          <span
            v-if="item.badgeContent && !hideTitleAndBadge"
            key="badge"
            class="nav-item-badge"
            :class="item.badgeClass"
          >
            {{ item.badgeContent || '' }}
          </span>
        </TransitionGroup>
      </div>
    </Component>
  </li>
</template>

<style lang="scss">
.layout-vertical-nav {
  .nav-link a {
    display: flex;
    align-items: center;
    gap: 0.75rem;

    .nav-item-content-wrapper {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      flex: 1;
      min-width: 0;
    }

    .nav-item-icon {
      flex-shrink: 0;
      font-size: 1.375rem;
      width: 1.5rem;
      height: 1.5rem;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .nav-item-title {
      flex: 1;
      min-width: 0;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      font-size: 0.9375rem;
      font-weight: 500;
      letter-spacing: 0.01em;
    }

    .nav-item-badge {
      flex-shrink: 0;
      margin-inline-start: auto;
    }
  }
}
</style>
