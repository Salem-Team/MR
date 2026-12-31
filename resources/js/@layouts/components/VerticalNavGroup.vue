<script lang="ts" setup>
import { TransitionGroup } from 'vue'
import { router as inertia } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { layoutConfig } from '@layouts'
import { TransitionExpand, VerticalNavLink } from '@layouts/components'
import { canViewNavMenuGroup } from '@layouts/plugins/casl'
import { useLayoutConfigStore } from '@layouts/stores/config'
import { injectionKeyIsVerticalNavHovered } from '@layouts/symbols'
import type { NavGroup } from '@layouts/types'
import { isNavGroupActive, openGroups } from '@layouts/utils'
import { useInertiaRoute, useInertiaRouter } from '@/composables/useInertiaRoute'
import { usePermission } from '@/composables/usePermission'

defineOptions({
  name: 'VerticalNavGroup',
})

const props = defineProps<{
  item: NavGroup
}>()

const router = useInertiaRouter()
const route = useInertiaRoute()
const configStore = useLayoutConfigStore()
const hideTitleAndBadge = configStore.isVerticalNavMini()

/*
  ℹ️ We provided default value `ref(false)` because inject will return `T | undefined`
  Docs: https://vuejs.org/api/composition-api-dependency-injection.html#inject
*/
const isVerticalNavHovered = inject(injectionKeyIsVerticalNavHovered, ref(false))

const isGroupActive = ref(false)
const isGroupOpen = ref(false)

/**
 * Checks if any of children group is open or not.
 * This is helpful in preventing closing inactive parent group when inactive child group is opened. (i.e. Do not close "Nav Levels" group if child "Nav Level 2.2" is opened/clicked)
 *
 * @param {NavGroup['children']} children  - Nav group children
 * @return {boolean} returns if any of children is open or not.
 */
function isAnyChildOpen(children: NavGroup['children']): boolean {
  return children.some((ch) => {
    let result = openGroups.value.includes(ch.title)

    if ('children' in ch)
      result = isAnyChildOpen(ch.children) || result

    return result
  })
}

function collapseChildren(children: NavGroup['children']) {
  children.forEach((ch) => {
    if ('children' in ch)
      collapseChildren(ch.children)

    openGroups.value = openGroups.value.filter(group => group !== ch.title)
  })
}

/*
  Watch for route changes, more specifically route path. Do note that this won't trigger if route's query is updated.

  updates isActive & isOpen based on active state of group.
*/
watch(
  () => route.value.path,
  () => {
    const isActive = isNavGroupActive(props.item.children, router)

    // Always open group if it's active, even on initial load
    if (isActive)
      isGroupOpen.value = !configStore.isVerticalNavMini(isVerticalNavHovered).value

    isGroupActive.value = isActive
  },
  { immediate: true },
)

/*
  Watch for isGroupOpen

    1. Find group index for adding/removing group from openGroups array
    2. update openGroups array for addition/removal of current group

  We need `immediate: true` because without it initially opened group is not added in openGroups array
*/
watch(isGroupOpen, (val: boolean) => {
  // Find group index for adding/removing group from openGroups array
  const grpIndex = openGroups.value.indexOf(props.item.title)

  // update openGroups array for addition/removal of current group

  // If group is opened => Add it to `openGroups` array
  if (val && grpIndex === -1) {
    openGroups.value.push(props.item.title)
  }

  // If group is closed remove itself and its children from the `openGroups`
  else if (!val && grpIndex !== -1) {
    openGroups.value.splice(grpIndex, 1)
    collapseChildren(props.item.children)
  }
}, { immediate: true })

/*
  Watch for openGroups

  It will help in making vertical nav adapting the behavior of accordion.
  If we open multiple groups without navigating to any route we must close the inactive or temporarily opened groups.

  😵‍💫 Gotchas:
    * If we open inactive group then it will auto close that group because we close groups based on active state.
      Goal of this watcher is auto close groups which are not active when openGroups array is updated.
      So, we have to find a way to do not close recently opened inactive group.
      For this we will fetch recently added group in openGroups array and won't perform closing operation if recently added group is current group
*/
watch(openGroups, (val) => {
  // Prevent closing recently opened inactive group.
  const lastOpenedGroup = val.at(-1)
  if (lastOpenedGroup === props.item.title)
    return

  const isActive = isNavGroupActive(props.item.children, router)

  // Goal of this watcher is to close inactive groups. So don't do anything for active groups.
  if (isActive)
    return

  // We won't close group if any of child group is open in current group
  if (isAnyChildOpen(props.item.children))
    return

  isGroupOpen.value = isActive
  isGroupActive.value = isActive
}, { deep: true })

// ℹ️ Previously instead of below watcher we were using two individual watcher for `isVerticalNavHovered`, `isVerticalNavCollapsed` & `isLessThanOverlayNavBreakpoint`
watch(
  configStore.isVerticalNavMini(isVerticalNavHovered),
  (val) => {
    isGroupOpen.value = val ? false : isGroupActive.value
  },
)

const { hasPermission } = usePermission()

function toggle() {
  isGroupOpen.value = !isGroupOpen.value

  const { to, toPermission } = props.item
  if (isGroupOpen.value && to && route.value.path !== to && (!toPermission || hasPermission(toPermission)))
    inertia.visit(to)
}

const { t } = useI18n()
</script>

<template>
  <li
    v-if="canViewNavMenuGroup(item)"
    class="nav-group"
    :class="[
      {
        active: isGroupActive,
        open: isGroupOpen,
        disabled: item.disable,
      },
    ]"
  >
    <div
      class="nav-group-label"
      :class="{ 'axial-centered': hideTitleAndBadge }"
      :title="hideTitleAndBadge ? item.title : undefined"
      @click="toggle"
    >
      <Component
        :is="layoutConfig.app.iconRenderer || 'div'"
        v-if="!hideTitleAndBadge"
        v-bind="layoutConfig.icons.chevronRight"
        key="arrow"
        class="nav-group-arrow"
      />
      <div class="nav-item-content-wrapper">
        <Component
          :is="layoutConfig.app.iconRenderer || 'div'"
          v-bind="item.icon || layoutConfig.verticalNav.defaultNavItemIconProps"
          class="nav-item-icon"
        />
        <Component
          :is="TransitionGroup"
          name="transition-slide-x"
        >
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
        </Component>
      </div>
    </div>
    <TransitionExpand :open="isGroupOpen">
      <div class="nav-group-children-wrapper">
        <ul class="nav-group-children">
          <Component
            :is="'children' in subItem ? 'VerticalNavGroup' : VerticalNavLink"
            v-for="subItem in item.children"
            :key="subItem.title"
            :item="subItem"
          />
        </ul>
      </div>
    </TransitionExpand>
  </li>
</template>

<style lang="scss">
.layout-vertical-nav {
  .nav-group {
    &-label {
      display: flex;
      align-items: center;
      cursor: pointer;
      gap: 0.75rem;
      padding: 0.5rem 0.75rem;
      margin: 0 0.375rem;
      border-radius: 0.5rem;
      transition: background-color 0.2s ease, color 0.2s ease;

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

      .nav-group-arrow {
        flex-shrink: 0;
        margin-inline-start: auto;
        font-size: 1.125rem;
        transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1);
      }

      .nav-item-badge {
        flex-shrink: 0;
        margin-inline-start: auto;
      }
    }

    &-children-wrapper {
      overflow: hidden;
    }

    &-children {
      padding-inline-start: 0.5rem;
      padding-block: 0.25rem;
      margin-inline-start: 0.5rem;
      border-inline-start: 2px solid rgba(var(--v-border-color), 0.2);

      .nav-link,
      .nav-group {
        > :first-child {
          padding-inline-start: 1rem;
        }
      }
    }

    // 👉 دروب داون احترافي: سهم يدور عند الفتح + تمييز القسم المفتوح/النشط
    &.open .nav-group-arrow {
      transform: rotate(90deg);
    }

    &.open > .nav-group-label {
      background: rgba(var(--v-theme-primary), 0.08);
      color: rgb(var(--v-theme-primary));
    }

    &.active > .nav-group-label {
      background: rgba(var(--v-theme-primary), 0.12);
      color: rgb(var(--v-theme-primary));
      font-weight: 600;
    }

    &.open.active > .nav-group-label {
      background: rgba(var(--v-theme-primary), 0.14);
    }
  }
}
</style>
