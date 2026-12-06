import { AppContentLayoutNav, NavbarType } from '@layouts/enums'
import { injectionKeyIsVerticalNavHovered } from '@layouts/symbols'
import { _setDirAttr } from '@layouts/dom'
import { themeConfig as layoutConfig } from '@themeConfig'

// ℹ️ We should not import themeConfig here but in urgency we are doing it for now
// import { layoutConfig } from '@themeConfig'

export const namespaceConfig = (str: string) => `${layoutConfig?.app?.title ?? 'app'}-${str}`

export function cookieRef<T>(key: string, defaultValue: T) {
  return useCookie<T>(namespaceConfig(key), { default: () => defaultValue })
}

export const useLayoutConfigStore = defineStore('layoutConfig', () => {
  // Use computed page from Inertia instead of useRoute from vue-router
  const page = computed(() => {
    try {
      return (globalThis as any).$page || {}
    }
    catch {
      return {}
    }
  })

  // 👉 Navbar Type
  const navbarType = ref(layoutConfig?.navbar?.type ?? NavbarType.Sticky)

  // 👉 Navbar Type
  const isNavbarBlurEnabled = cookieRef('isNavbarBlurEnabled', layoutConfig?.navbar?.navbarBlur ?? true)

  // 👉 Vertical Nav Collapsed
  const isVerticalNavCollapsed = cookieRef('isVerticalNavCollapsed', layoutConfig?.verticalNav?.isVerticalNavCollapsed ?? false)

  // 👉 App Content Width
  const appContentWidth = cookieRef('appContentWidth', layoutConfig?.app?.contentWidth ?? 'boxed')

  // 👉 App Content Layout Nav
  const appContentLayoutNav = ref(layoutConfig?.app?.contentLayoutNav ?? AppContentLayoutNav.Vertical)

  watch(appContentLayoutNav, (val) => {
    // If Navbar type is hidden while switching to horizontal nav => Reset it to sticky
    if (val === AppContentLayoutNav.Horizontal) {
      if (navbarType.value === NavbarType.Hidden)
        navbarType.value = NavbarType.Sticky

      isVerticalNavCollapsed.value = false
    }
  })

  // 👉 Horizontal Nav Type
  const horizontalNavType = ref(layoutConfig?.horizontalNav?.type ?? 'sticky')

  //  👉 Horizontal Nav Popover Offset
  const horizontalNavPopoverOffset = ref(layoutConfig?.horizontalNav?.popoverOffset ?? 0)

  // 👉 Footer Type
  const footerType = ref(layoutConfig?.footer?.type ?? 'static')

  // 👉 Misc
  const isLessThanOverlayNavBreakpoint = computed(() => useMediaQuery(`(max-width: ${layoutConfig?.app?.overlayNavFromBreakpoint ?? 1279}px)`).value)

  // 👉 Layout Classes
  const _layoutClasses = computed(() => {
    const { y: windowScrollY } = useWindowScroll()

    return [
      `layout-nav-type-${appContentLayoutNav.value}`,
      `layout-navbar-${navbarType.value}`,
      `layout-footer-${footerType.value}`,
      {
        'layout-vertical-nav-collapsed':
          isVerticalNavCollapsed.value
          && appContentLayoutNav.value === 'vertical'
          && !isLessThanOverlayNavBreakpoint.value,
      },
      { [`horizontal-nav-${horizontalNavType.value}`]: appContentLayoutNav.value === 'horizontal' },
      `layout-content-width-${appContentWidth.value}`,
      { 'layout-overlay-nav': isLessThanOverlayNavBreakpoint.value },
      { 'window-scrolled': unref(windowScrollY) },
      page.value?.props?.layoutWrapperClasses || null,
    ]
  })

  // 👉 RTL
  const isAppRTL = ref((layoutConfig as any)?.app?.i18n?.langConfig?.find((l: any) => l.i18nLang === cookieRef('language', (layoutConfig as any)?.app?.i18n?.defaultLocale || 'en').value)?.isRTL ?? false)

  watch(isAppRTL, (val) => {
    _setDirAttr(val ? 'rtl' : 'ltr')
  })

  // 👉 Is Vertical Nav Mini
  /*
    This function will return true if current state is mini. Mini state means vertical nav is:
      - Collapsed
      - Isn't hovered by mouse
      - nav is not less than overlay breakpoint (hence, isn't overlay menu)

    ℹ️ We are getting `isVerticalNavHovered` as param instead of via `inject` because
        we are using this in `VerticalNav.vue` component which provide it and I guess because
        same component is providing & injecting we are getting undefined error
  */
  const isVerticalNavMini = (isVerticalNavHovered: Ref<boolean> | null = null) => {
    const isVerticalNavHoveredLocal = isVerticalNavHovered || inject(injectionKeyIsVerticalNavHovered) || ref(false)

    return computed(() => isVerticalNavCollapsed.value && !isVerticalNavHoveredLocal.value && !isLessThanOverlayNavBreakpoint.value)
  }

  return {
    appContentWidth,
    appContentLayoutNav,
    navbarType,
    isNavbarBlurEnabled,
    isVerticalNavCollapsed,
    horizontalNavType,
    horizontalNavPopoverOffset,
    footerType,
    isLessThanOverlayNavBreakpoint,
    isAppRTL,
    _layoutClasses,
    isVerticalNavMini,
  }
})
