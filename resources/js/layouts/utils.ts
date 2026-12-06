import type { Router } from 'vue-router'
import { layoutConfig } from '@layouts/config'
import { AppContentLayoutNav } from '@layouts/enums'
import { useLayoutConfigStore } from '@layouts/stores/config'
import type { NavGroup, NavLink, NavLinkProps } from '@layouts/types'

export { hexToRgb, rgbaToHex } from '@core/utils/colorConverter'

export const openGroups = ref<string[]>([])

/**
 * Return nav link props to use
 * @param {Object, String} link navigation link object/string
 */
export function getComputedNavLinkToProp(link: NavLink): NavLinkProps {
  const props: NavLinkProps = {
    target: link.target,
    rel: link.rel,
    prefetch: link.prefetch,
  }

  // For Inertia: prefer href, convert to to href if needed
  if (link.href) {
    props.href = link.href
  }
  else if (link.to) {
    // Convert route name/object to href for Inertia
    if (typeof link.to === 'string') {
      props.href = link.to.startsWith('/') ? link.to : `/${link.to.replace(/-/g, '/')}`
    }
    else if (typeof link.to === 'object' && link.to !== null && 'path' in link.to && typeof (link.to as { path: string }).path === 'string') {
      const p = (link.to as { path: string }).path
      props.href = p.startsWith('/') ? p : `/${p}`
    }
    else if (typeof link.to === 'object' && link.to !== null && 'name' in link.to && typeof (link.to as { name: string }).name === 'string') {
      const n = (link.to as { name: string }).name
      props.href = n.startsWith('/') ? n : `/${n.replace(/-/g, '/')}`
    }
    else {
      props.href = '/'
    }
  }

  if (!props.href)
    props.href = '/'
  return props
}

/**
 * Return route name for navigation link
 * If link is string then it will assume it is route-name
 * IF link is object it will resolve the object and will return the link
 // @param {Object, String} link navigation link object/string
 */
export function resolveNavLinkRouteName(link: NavLink, router: Router | any) {
  if (!link.to)
    return null

  if (typeof link.to === 'string')
    return link.to

  // For Inertia router mock
  if (!router.resolve)
    return link.to.name || null

  return router.resolve(link.to).name
}

/**
 * Check if nav-link is active
 * @param {object} link nav-link object
 */
export function isNavLinkActive(link: NavLink, router: Router | any) {
  if (!router)
    return false

  // For Inertia: check by href or current path
  if (router.currentRoute && !router.currentRoute.value?.matched) {
    const normalizePath = (path: string) => {
      const cleaned = (path || '').split('?')[0].split('#')[0]

      if (!cleaned)
        return ''

      return cleaned.length > 1 ? cleaned.replace(/\/+$/, '') : cleaned
    }

    const currentPath = normalizePath(router.currentRoute.value?.path || '')

    const linkPathRaw = link.href
      ?? (typeof link.to === 'string' ? link.to : null)
      ?? (typeof link.to === 'object' && link.to !== null && 'path' in link.to ? (link.to as { path: string }).path : null)
      ?? (typeof link.to === 'object' && link.to !== null && 'name' in link.to ? (link.to as { name: string }).name : null)
    if (linkPathRaw) {
      const linkPath = normalizePath(linkPathRaw)
      if (!linkPath)
        return false
      return currentPath === linkPath || (linkPath !== '/' && currentPath.startsWith(`${linkPath}/`))
    }

    return false
  }

  // Original Vue Router logic
  const matchedRoutes = router.currentRoute.value.matched

  // Check if provided route matches route's matched route
  const resolveRoutedName = resolveNavLinkRouteName(link, router)

  if (!resolveRoutedName)
    return false

  return matchedRoutes.some((route) => {
    return route.name === resolveRoutedName || route.meta.navActiveLink === resolveRoutedName
  })
}

/**
 * Check if nav group is active
 * @param {Array} children Group children
 */
export function isNavGroupActive(children: (NavLink | NavGroup)[], router: Router | any): boolean {
  if (!router || !children?.length)
    return false

  return children.some((child) => {
    // If child have children => It's group => Go deeper(recursive)
    if ('children' in child)
      return isNavGroupActive(child.children, router)

    // else it's link => Check for matched Route
    return isNavLinkActive(child, router)
  })
}

/**
 * Change `dir` attribute based on direction
 * @param dir 'ltr' | 'rtl'
 */
export function _setDirAttr(dir: 'ltr' | 'rtl') {
  // Check if document exists for SSR
  if (typeof document !== 'undefined')
    document.documentElement.setAttribute('dir', dir)
}

/**
 * Return dynamic i18n props based on i18n plugin is enabled or not
 * @param key i18n translation key
 * @param tag tag to wrap the translation with
 */
export function getDynamicI18nProps(key: string, tag = 'span') {
  if (!layoutConfig.app.i18n.enable)
    return {}

  return {
    keypath: key,
    tag,
    scope: 'global',
  }
}

export function switchToVerticalNavOnLtOverlayNavBreakpoint() {
  const configStore = useLayoutConfigStore()

  /*
      ℹ️ This is flag will hold nav type need to render when switching between lgAndUp from mdAndDown window width

      Requirement: When we nav is set to `horizontal` and we hit the `mdAndDown` breakpoint nav type shall change to `vertical` nav
      Now if we go back to `lgAndUp` breakpoint from `mdAndDown` how we will know which was previous nav type in large device?

      Let's assign value of `appContentLayoutNav` as default value of lgAndUpNav. Why 🤔?
        If template is viewed in lgAndUp
          We will assign `appContentLayoutNav` value to `lgAndUpNav` because at this point both constant is same
          Hence, for `lgAndUpNav` it will take value from theme config file
        else
          It will always show vertical nav and if user increase the window width it will fallback to `appContentLayoutNav` value
          But `appContentLayoutNav` will be value set in theme config file
    */
  const lgAndUpNav = ref(configStore.appContentLayoutNav)

  /*
      There might be case where we manually switch from vertical to horizontal nav and vice versa in `lgAndUp` screen
      So when user comes back from `mdAndDown` to `lgAndUp` we can set updated nav type
      For this we need to update the `lgAndUpNav` value if screen is `lgAndUp`
    */
  watch(
    () => configStore.appContentLayoutNav,
    (value) => {
      if (!configStore.isLessThanOverlayNavBreakpoint)
        lgAndUpNav.value = value
    },
  )

  /*
      This is layout switching part
      If it's `mdAndDown` => We will use vertical nav no matter what previous nav type was
      Or if it's `lgAndUp` we need to switch back to `lgAndUp` nav type. For this we will tracker property `lgAndUpNav`
    */
  watch(() => configStore.isLessThanOverlayNavBreakpoint, (val) => {
    configStore.appContentLayoutNav = val ? AppContentLayoutNav.Vertical : lgAndUpNav.value
  }, { immediate: true })
}
