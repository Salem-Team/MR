<script lang="ts" setup>
import { layoutConfig } from '@layouts'
import { can } from '@layouts/plugins/casl'
import { useLayoutConfigStore } from '@layouts/stores/config'
import type { NavLink } from '@layouts/types'
import { getComputedNavLinkToProp, isNavLinkActive } from '@layouts/utils'
import { useI18n } from 'vue-i18n'
import { useInertiaRouter } from '@/composables/useInertiaRoute'
import { Link } from '@/lib/inertia-prefetch.js'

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
      :class="{ 'router-link-active router-link-exact-active': isNavLinkActive(item, router), 'active': isNavLinkActive(item, router) }"
    >
      <div class="nav-item-content-wrapper" :class="{ 'axial-centered': hideTitleAndBadge }">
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

<style lang="scss" scoped>
/* ألوان متجاوبة مع الثيم الفاتح والغامق — لا ألوان ثابتة */
.layout-vertical-nav {
  .nav-link {
    position: relative;
    margin-block: 4px;

    a {
      display: flex;
      align-items: center;
      padding: 10px 16px;
      margin-inline: 12px;
      border-radius: 8px;
      color: rgba(var(--v-theme-on-surface), 0.85);
      text-decoration: none;
      transition: all 0.2s ease-in-out;
      border: 1px solid transparent;
      position: relative;
      overflow: hidden;

      .nav-item-content-wrapper {
        display: flex;
        align-items: center;
        gap: 12px;
        width: 100%;
      }

      .nav-item-icon {
        font-size: 1.35rem;
        flex-shrink: 0;
        opacity: 0.9;
        transition: all 0.2s ease;
        color: inherit;
      }

      .nav-item-title {
        font-size: 0.9rem;
        font-weight: 500;
        letter-spacing: 0.01em;
        flex: 1;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        transition: color 0.2s ease;
      }

      .nav-item-badge {
        padding: 4px 8px;
        border-radius: 6px;
        font-size: 0.7rem;
        font-weight: 600;
        line-height: 1;
        background: rgba(var(--v-theme-primary), 0.15);
        color: rgb(var(--v-theme-primary));
        transition: all 0.2s ease;
      }

      /* Hover — يعمل في الفاتح والغامق */
      &:hover {
        background: rgba(var(--v-theme-on-surface), 0.06);
        color: rgb(var(--v-theme-on-surface));

        .nav-item-icon {
          opacity: 1;
        }

        .nav-item-title {
          color: rgb(var(--v-theme-on-surface));
        }
      }

      /* Active — لون النص والأيقونة on-primary لظهور واضح على خلفية primary */
      &.active,
      &.router-link-active,
      &.router-link-exact-active {
        background: rgb(var(--v-theme-primary));
        color: rgb(var(--v-theme-on-primary));
        border-color: transparent;
        border-inline-start-width: 3px;
        border-inline-start-style: solid;
        border-inline-start-color: rgb(var(--v-theme-on-primary));
        box-shadow: 0 2px 8px rgba(var(--v-theme-primary), 0.35);

        .nav-item-icon,
        .nav-item-icon :deep(i),
        .nav-item-icon :deep(span) {
          opacity: 1;
          color: rgb(var(--v-theme-on-primary)) !important;
        }

        .nav-item-title {
          font-weight: 600;
          color: rgb(var(--v-theme-on-primary));
        }

        .nav-item-badge {
          background: rgb(var(--v-theme-on-primary));
          color: rgb(var(--v-theme-primary));
        }
      }

      /* RTL: حد اليسار يصبح حد اليمين */
      [dir='rtl'] &.active,
      [dir='rtl'] &.router-link-active,
      [dir='rtl'] &.router-link-exact-active {
        border-inline-start: none;
        border-inline-end: 3px solid rgb(var(--v-theme-on-primary));
      }
    }

    &.disabled {
      opacity: 0.5;
      pointer-events: none;
    }
  }
}
</style>
