<script lang="ts" setup>
import { computed, ref, toRef, watch } from 'vue'
import { syncRef, useToggle, useWindowSize } from '@vueuse/core'
import { VerticalNav } from '@layouts/components'
import { useLayoutConfigStore } from '@layouts/stores/config'
import type { VerticalNavItems } from '@layouts/types'

interface Props {
  navItems: VerticalNavItems
  verticalNavAttrs?: {
    wrapper?: string
    wrapperProps?: Record<string, unknown>
  }
}

const props = withDefaults(defineProps<Props>(), {
  verticalNavAttrs: () => ({}),
})

const { width: windowWidth } = useWindowSize()
const configStore = useLayoutConfigStore()

const isOverlayNavActive = ref(false)
const isLayoutOverlayVisible = ref(false)
const toggleIsOverlayNavActive = useToggle(isOverlayNavActive)

// We want to show overlay if overlay nav is visible and want to hide overlay if overlay is hidden and vice versa.
syncRef(isOverlayNavActive, isLayoutOverlayVisible)

watch(windowWidth, () => {
  if (!configStore.isLessThanOverlayNavBreakpoint && isLayoutOverlayVisible.value)
    isLayoutOverlayVisible.value = false
})

const verticalNavAttrs = computed(() => {
  const vNavAttrs = toRef(props, 'verticalNavAttrs')
  const { wrapper: verticalNavWrapper, wrapperProps: verticalNavWrapperProps, ...additionalVerticalNavAttrs } = vNavAttrs.value

  return {
    verticalNavWrapper,
    verticalNavWrapperProps,
    additionalVerticalNavAttrs,
  }
})
</script>

<template>
  <div
    class="layout-wrapper"
    :class="configStore._layoutClasses"
  >
    <component
      :is="verticalNavAttrs.verticalNavWrapper ? verticalNavAttrs.verticalNavWrapper : 'div'"
      v-bind="verticalNavAttrs.verticalNavWrapperProps"
      class="vertical-nav-wrapper"
    >
      <slot
        name="vertical-nav"
        :is-overlay-nav-active="isOverlayNavActive"
        :toggle-is-overlay-nav-active="toggleIsOverlayNavActive"
      >
        <VerticalNav
          :nav-items="props.navItems"
          :is-overlay-nav-active="isOverlayNavActive"
          :toggle-is-overlay-nav-active="toggleIsOverlayNavActive"
          v-bind="verticalNavAttrs.additionalVerticalNavAttrs"
        >
          <template #nav-header>
            <slot name="nav-header" />
          </template>
          <template #before-nav-items>
            <slot name="before-vertical-nav-items" />
          </template>
        </VerticalNav>
      </slot>
    </component>

    <div class="layout-content-wrapper">
      <header
        class="layout-navbar"
        :class="[
          { 'navbar-blur': configStore.isNavbarBlurEnabled },
          configStore.navbarType,
        ]"
      >
        <div class="navbar-content-container">
          <slot
            name="navbar"
            :toggle-vertical-overlay-nav-active="toggleIsOverlayNavActive"
          />
        </div>
      </header>

      <main class="layout-page-content">
        <div class="page-content-container">
          <slot />
        </div>
      </main>

      <footer class="layout-footer">
        <div class="footer-content-container">
          <slot name="footer" />
        </div>
      </footer>
    </div>

    <div
      class="layout-overlay"
      :class="[{ visible: isLayoutOverlayVisible }]"
      @click="toggleIsOverlayNavActive(false)"
    />
  </div>
</template>

<style lang="scss">
@use "@layouts/styles/default-layout";
@use "@configured-variables" as variables;
@use "@layouts/styles/placeholders";
@use "@layouts/styles/mixins";

$sidebar-width: 250px;
$sidebar-width-collapsed: 72px;
/* 970px: تحته السايدبار يصبح drawer؛ من 970 فما فوق يكون في التدفق */
$breakpoint-desktop: 970px;

/* AppLayout: Sidebar + MainWrapper (Header + PageContent). Sidebar never overlaps content. */
.layout-wrapper.layout-nav-type-vertical {
  display: flex;
  flex-direction: row;
  min-height: 100vh;
  min-height: 100dvh;
  width: 100%;
  max-width: 100%;
  overflow-x: hidden;
  direction: inherit;
  box-sizing: border-box;

  /* Sidebar: below $breakpoint-desktop = 0 width (drawer). Desktop = 260px in flow. */
  .vertical-nav-wrapper {
    flex-shrink: 0;
    width: 0;
    min-width: 0;
    overflow: hidden;
  }

  @media screen and (min-width: $breakpoint-desktop) {
    .vertical-nav-wrapper {
      width: $sidebar-width;
      min-width: $sidebar-width;
      max-width: $sidebar-width;
      overflow: visible;
      position: relative;
    }
  }

  &.layout-vertical-nav-collapsed .vertical-nav-wrapper {
    @media screen and (min-width: $breakpoint-desktop) {
      width: $sidebar-width-collapsed;
      min-width: $sidebar-width-collapsed;
      max-width: $sidebar-width-collapsed;
    }
  }

  /* MainWrapper: Header + PageContent */
  .layout-content-wrapper {
    display: flex;
    flex-direction: column;
    flex: 1;
    min-width: 0;
    min-height: 100dvh;
    overflow-x: hidden;
  }

  .layout-navbar {
    flex-shrink: 0;
    z-index: variables.$layout-vertical-nav-layout-navbar-z-index;

    .navbar-content-container {
      block-size: variables.$layout-vertical-nav-navbar-height;
      @include mixins.boxed-content;
    }
  }

  &.layout-navbar-sticky .layout-navbar {
    @extend %layout-navbar-sticky;
  }

  &.layout-navbar-hidden .layout-navbar {
    @extend %layout-navbar-hidden;
  }

  .layout-page-content {
    flex: 1;
    min-height: 0;
    overflow-x: hidden;
  }

  .layout-footer {
    flex-shrink: 0;
    @include mixins.boxed-content;
  }

  .layout-overlay {
    position: fixed;
    z-index: variables.$layout-overlay-z-index;
    background-color: rgb(0 0 0 / 50%);
    cursor: pointer;
    inset: 0;
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.25s ease;
  }

  .layout-overlay.visible {
    opacity: 1;
    pointer-events: auto;
  }

  &.layout-content-height-fixed {
    .layout-content-wrapper {
      max-block-size: 100dvh;
    }
    .layout-page-content {
      display: flex;
      overflow: hidden;
      .page-content-container {
        inline-size: 100%;
        > :first-child {
          max-block-size: 100%;
          overflow-y: auto;
        }
      }
    }
  }
}
</style>
