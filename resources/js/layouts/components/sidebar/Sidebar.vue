<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, provide, ref, watch } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import { useLayoutConfigStore } from '@layouts/stores/config'
import SidebarSectionTitle from './SidebarSectionTitle.vue'
import SidebarItem from './SidebarItem.vue'
import SidebarDropdown from './SidebarDropdown.vue'
import { expandTabs } from '@/composables/useFilteredNavItems'
import { useCurrentUrl } from '@/composables/useCurrentUrl'
import NavbarThemeSwitcher from '@/layouts/components/NavbarThemeSwitcher.vue'
import { normalizeNavIcon } from '@/utils/nav-icon'
import { useBranding } from '@/composables/useBranding'

defineOptions({ name: 'Sidebar' })

const props = defineProps<{
  navItems: NavItem[]
  isOverlayNavActive: boolean
  toggleIsOverlayNavActive: (value: boolean) => void
}>()

const SIDEBAR_DRAWER_BP = 920

const isDrawerMode = ref(typeof window !== 'undefined' && window.innerWidth < SIDEBAR_DRAWER_BP)
function updateDrawerMode() {
  if (typeof window === 'undefined')
    return
  isDrawerMode.value = window.innerWidth < SIDEBAR_DRAWER_BP
}

/** Nav item shape from navigation/vertical (heading | link | group) */
interface NavItem {
  heading?: string
  title?: string
  to?: string | { path?: string; name?: string }
  href?: string
  icon?: { icon: string } | string
  children?: Array<{ title: string; to?: string; href?: string; icon?: { icon: string } | string; permission?: string; isSection?: boolean }>
  permission?: string
  badgeContent?: string
}

interface FlatNavLink {
  title: string
  path: string
  icon: string
  group?: string
}

const page = usePage()
const configStore = useLayoutConfigStore()
const { currentPath: currentPathFromUrl } = useCurrentUrl()
const { branding, displayName } = useBranding()

/** عنوان Inertia الحالي (مسار + query) — المصدر الوحيد المتفاعل مع الزيارات */
const inertiaFullUrl = computed(() => {
  const raw = (page as { url?: string }).url
  if (typeof raw === 'string' && raw.length > 0)
    return raw.startsWith('/') ? raw : `/${raw}`

  const path = currentPathFromUrl.value || '/'
  if (typeof window !== 'undefined' && window.location?.search)
    return path + (window.location.search || '')

  return path
})

/** المسار الحالي (بدون query) */
const currentPath = computed(() => {
  const u = inertiaFullUrl.value.split('?')[0]?.trim() || '/'
  return u || '/'
})

const sidebarSearchQuery = ref('')

const openDropdownKey = ref<string | null>(null)
function setOpenDropdownKey(key: string | null) {
  openDropdownKey.value = key
}
provide('sidebarOpenKey', openDropdownKey)
provide('sidebarSetOpenKey', setOpenDropdownKey)
/** إغلاق السايدبار (الـ overlay) على الموبايل عند النقر على أي رابط — للـ UX الاحترافي */
provide('sidebarCloseOverlay', () => props.toggleIsOverlayNavActive(false))

/** موبايل: عند فتح الدرج نُوسّع كل المجموعات نقرة واحدة للوصول لأي رابط دون «فتح ثم اختيار». */
const sidebarMobileExpandAll = ref(false)
provide('sidebarMobileExpandAll', sidebarMobileExpandAll)

/** موبايل: الدرج مفتوح فوق المحتوى (overlay) */
const sidebarMobileOverlayOpen = computed(() => Boolean(isDrawerMode.value && props.isOverlayNavActive))

watch(sidebarMobileOverlayOpen, (open) => {
  sidebarMobileExpandAll.value = open
})

function getItemUrl(item: NavItem | NavItem['children'][0]): string | null {
  const raw = item && ((item as NavItem).to ?? (item as NavItem).href)
  let path: string | null = null
  if (typeof raw === 'string')
    path = raw.trim()
  else if (raw && typeof raw === 'object' && 'path' in raw && typeof (raw as { path: string }).path === 'string')
    path = (raw as { path: string }).path
  if (!path || typeof path !== 'string')
    return null
  if (path === '' || path === '/')
    return '/dashboard'
  return path.startsWith('/') ? path : `/${path}`
}

function childrenWithUrl(children: NavItem['children']): NonNullable<NavItem['children']> {
  if (!children || !Array.isArray(children))
    return []
  return children.filter(c => getItemUrl(c))
}

function parseNavLocation(full: string): { path: string; params: URLSearchParams } {
  const q = full.indexOf('?')
  let pathPart = (q >= 0 ? full.slice(0, q) : full).trim() || '/'
  if (!pathPart.startsWith('/'))
    pathPart = `/${pathPart}`
  if (pathPart.length > 1 && pathPart.endsWith('/'))
    pathPart = pathPart.slice(0, -1)
  return {
    path: pathPart,
    params: new URLSearchParams(q >= 0 ? full.slice(q + 1) : ''),
  }
}

function sidebarLinkKey(raw: string): string {
  const { path, params } = parseNavLocation(raw.trim())
  if (!raw.includes('?'))
    return path
  const keys = [...new Set(params.keys())].sort()
  const parts = keys.map(k => `${k}=${params.get(k) ?? ''}`)
  return `${path}?${parts.join('&')}`
}

const allSidebarTargetUrls = computed((): string[] => {
  const out: string[] = []
  const seen = new Set<string>()
  for (const item of props.navItems) {
    if (item.heading)
      continue
    if (item.children?.length) {
      for (const ch of childrenWithUrl(item.children)) {
        const u = getItemUrl(ch)
        if (u) {
          const k = sidebarLinkKey(u)
          if (!seen.has(k)) {
            seen.add(k)
            out.push(u)
          }
        }
      }
    }
    else {
      const u = getItemUrl(item)
      if (u) {
        const k = sidebarLinkKey(u)
        if (!seen.has(k)) {
          seen.add(k)
          out.push(u)
        }
      }
    }
  }
  return out
})

/**
 * يبرز رابطاً واحداً «الأدق»: أطول مسار مطابق (لا يُفعّل /finance لكل صفحات المالية)،
 * مع دعم ?type=adjustment للجرد مقابل حركة المخزون.
 */
function isActive(url: string): boolean {
  if (!url?.trim())
    return false
  const cur = parseNavLocation(inertiaFullUrl.value)
  // عرض السعر المفتوح من رحلة العميل أو من العقود يتبع «العقود» في الـCRM لا «المقايسات»
  const curPath = cur.path.startsWith('/finance/price-quotes') && /return=(journey|contracts)/.test(inertiaFullUrl.value)
    ? '/work/contracts'
    // تفاصيل مشتركة بين أكثر من تبويب، رابطها خارج رابط القائمة
    : cur.path.replace('/finance/progress-claims/', '/finance/client-claims/').replace('/finance/bank-instruments/', '/finance/facilities/')
  const all = allSidebarTargetUrls.value

  const candidates = all.filter((u) => {
    const { path: lp } = parseNavLocation(u)
    if (curPath === lp)
      return true
    if (lp !== '/' && curPath.startsWith(`${lp}/`))
      return true
    return false
  })
  if (candidates.length === 0)
    return false

  function score(u: string): number {
    const { path: lp, params: lParams } = parseNavLocation(u)
    if (curPath === lp) {
      if (u.includes('?')) {
        for (const [k, v] of lParams.entries()) {
          if (cur.params.get(k) !== v)
            return -1
        }

        return lp.length * 1000 + 500
      }
      if (cur.params.get('type') === 'adjustment')
        return -1
      return lp.length * 1000 + 100
    }
    if (lp !== '/' && curPath.startsWith(`${lp}/`))
      return u.includes('?') ? lp.length * 1000 - 1 : lp.length * 1000 // صفحة التفاصيل تبرز الرابط الأساسي
    return -1
  }

  let best = candidates[0]!
  let bestScore = score(best)
  for (let i = 1; i < candidates.length; i++) {
    const c = candidates[i]!
    const s = score(c)
    if (s > bestScore) {
      best = c
      bestScore = s
    }
    else if (s === bestScore && s >= 0) {
      const lenC = parseNavLocation(c).path.length
      const lenB = parseNavLocation(best).path.length
      if (lenC > lenB || (lenC === lenB && c.length > best.length))
        best = c
    }
  }
  if (bestScore < 0)
    return false

  return sidebarLinkKey(url) === sidebarLinkKey(best)
}

provide('sidebarIsActive', isActive)

const isHovered = ref(false)
const isCollapsed = computed(() => configStore.isVerticalNavCollapsed)
/** على الموبايل (درج) نعرض النصوص دائماً حتى لو كان السايدبار «مطوي» على سطح المكتب */
const showLabels = computed(() => isDrawerMode.value || !isCollapsed.value || isHovered.value)

const sidebarWidth = computed(() => {
  if (isDrawerMode.value)
    return 'min(300px, 92vw)'
  if (isCollapsed.value && !isHovered.value)
    return '72px'
  return '288px'
})

function hasActiveChild(children: NavItem['children']): boolean {
  return (children || []).some((ch) => {
    const u = getItemUrl(ch)
    return u != null && isActive(u)
  })
}

function getItemIcon(item: NavItem | NavItem['children'][0]): string {
  const icon = item && (item as NavItem).icon
  return normalizeNavIcon(icon)
}

/** Flatten nav tree to list of { title, path, icon } for search */
const flatNavLinks = computed((): FlatNavLink[] => {
  const out: FlatNavLink[] = []
  for (const item of props.navItems) {
    if (item.heading)
      continue
    if (item.children?.length) {
      for (const ch of expandTabs(childrenWithUrl(item.children))) {
        const url = getItemUrl(ch)
        if (url)
          out.push({ title: ch.title, path: url, icon: getItemIcon(ch), group: item.title })
      }
    }
    else {
      const url = getItemUrl(item)
      if (url && item.title)
        out.push({ title: item.title, path: url, icon: getItemIcon(item) })
    }
  }
  return out
})

/** يساوي بين أ/إ/آ/ا و ة/ه و ى/ي حتى لا يفشل البحث بسبب الهمزات */
function normalizeSearch(s: string): string {
  return s.toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[\u064B-\u0652]/g, '')
}

const searchResults = computed(() => {
  const q = normalizeSearch(sidebarSearchQuery.value.trim())
  if (!q)
    return []
  return flatNavLinks.value.filter(
    link => normalizeSearch(`${link.title} ${link.group ?? ''} ${link.path}`).includes(q),
  )
})

function openFirstResult(e: KeyboardEvent) {
  const first = searchResults.value[0]
  if (!first || e.isComposing)
    return
  sidebarSearchQuery.value = ''
  router.visit(first.path)
}

/** يُظهر رابط الصفحة الحالية داخل القائمة (بعد انتهاء حركة فتح المجموعة) */
function revealActiveLink() {
  setTimeout(() => {
    sidebarNavRef.value?.querySelector('[aria-current="page"]')?.scrollIntoView({ block: 'nearest' })
  }, 300)
}

const hasSearchQuery = computed(() => sidebarSearchQuery.value.trim().length > 0)

/** عند تغيير المسار أو query (مثل ?type=adjustment) — إغلاق الـ overlay وفتح القائمة التي فيها الرابط النشط */
watch(
  inertiaFullUrl,
  async () => {
    props.toggleIsOverlayNavActive(false)
    await nextTick()
    for (const item of props.navItems) {
      if (item.children && hasActiveChild(item.children) && item.title) {
        openDropdownKey.value = String(item.title)
        break
      }
    }
    revealActiveLink()
  },
  { immediate: true },
)

// Lock body scroll when sidebar overlay is open on mobile (prevents background scroll)
watch(
  () => props.isOverlayNavActive,
  (open) => {
    if (typeof document === 'undefined')
      return
    if (open)
      document.body.classList.add('sidebar-overlay-open')
    else
      document.body.classList.remove('sidebar-overlay-open')
  },
  { immediate: true },
)
/** عرض السايدبار كـ CSS variable للمحتوى الرئيسي (سايدبار ثابت على الديسكتوب) */
function syncSidebarWidthCssVar() {
  if (typeof document === 'undefined')
    return
  const w = isDrawerMode.value ? '0px' : sidebarWidth.value
  document.documentElement.style.setProperty('--app-sidebar-width', w)
}

watch([sidebarWidth, isDrawerMode], syncSidebarWidthCssVar, { immediate: true })

function onGlobalKeydown(e: KeyboardEvent) {
  if (e.key !== 'Escape')
    return
  if (!isDrawerMode.value || !props.isOverlayNavActive)
    return
  e.preventDefault()
  props.toggleIsOverlayNavActive(false)
}

onMounted(() => {
  updateDrawerMode()
  window.addEventListener('resize', updateDrawerMode)
  window.addEventListener('keydown', onGlobalKeydown)
  for (const item of props.navItems) {
    if (item.children && hasActiveChild(item.children) && item.title) {
      openDropdownKey.value = String(item.title)
      break
    }
  }
  revealActiveLink()
})
onBeforeUnmount(() => {
  if (typeof document !== 'undefined') {
    document.body.classList.remove('sidebar-overlay-open')
    document.removeEventListener('keydown', onOverlayFocusTrapKeydown, true)
  }
  if (typeof window !== 'undefined')
    window.removeEventListener('resize', updateDrawerMode)
})

/** موبايل: عند فتح الدرج — تمرير من الأعلى + مصيدة تركيز + Escape (تسجيل مستمع فقط أثناء الفتح) */
const sidebarNavRef = ref<HTMLElement | null>(null)
const sidebarAsideRef = ref<HTMLElement | null>(null)
const sidebarMobileCloseBtnRef = ref<HTMLButtonElement | null>(null)
const sidebarSearchInputRef = ref<HTMLInputElement | null>(null)

/** عنصر كان عليه التركيز قبل فتح درج الموبايل — يُستعاد عند الإغلاق إن كان لا يزال في DOM */
let lastFocusedBeforeOverlay: HTMLElement | null = null

function onOverlayFocusTrapKeydown(e: KeyboardEvent) {
  if (e.key !== 'Tab' || !sidebarAsideRef.value)
    return
  const root = sidebarAsideRef.value
  const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
  const nodes = Array.from(root.querySelectorAll<HTMLElement>(focusableSelector)).filter((el) => {
    if (el.tabIndex < -1)
      return false
    if (el.getAttribute('aria-hidden') === 'true')
      return false
    const st = typeof window !== 'undefined' ? window.getComputedStyle(el) : null
    if (st && (st.display === 'none' || st.visibility === 'hidden'))
      return false
    return true
  })
  if (nodes.length === 0)
    return
  const first = nodes[0]!
  const last = nodes[nodes.length - 1]!
  const active = document.activeElement as HTMLElement | null
  if (!active || !root.contains(active)) {
    e.preventDefault()
    first.focus()
    return
  }
  if (e.shiftKey) {
    if (active === first) {
      e.preventDefault()
      last.focus()
    }
  }
  else if (active === last) {
    e.preventDefault()
    first.focus()
  }
}

watch(sidebarMobileOverlayOpen, (open) => {
  if (typeof document === 'undefined')
    return
  if (open) {
    lastFocusedBeforeOverlay = document.activeElement instanceof HTMLElement ? document.activeElement : null
    document.addEventListener('keydown', onOverlayFocusTrapKeydown, true)
    nextTick(() => {
      const el = sidebarNavRef.value
      if (el)
        el.scrollTop = 0
      requestAnimationFrame(() => {
        sidebarMobileCloseBtnRef.value?.focus()
        if (!sidebarAsideRef.value?.contains(document.activeElement as Node))
          sidebarSearchInputRef.value?.focus()
      })
    })
  }
  else {
    document.removeEventListener('keydown', onOverlayFocusTrapKeydown, true)
    const prev = lastFocusedBeforeOverlay
    lastFocusedBeforeOverlay = null
    nextTick(() => {
      if (prev && prev.isConnected && typeof prev.focus === 'function')
        prev.focus({ preventScroll: true })
    })
  }
})

const user = computed(() => (page.props.auth as { user?: { name?: string } })?.user ?? {})
const userInitials = computed(() => {
  const name = user.value?.name ?? 'مستخدم'
  return name
    .split(' ')
    .map((n: string) => n[0])
    .join('')
    .toUpperCase()
    .slice(0, 2)
})
</script>

<template>
  <Teleport to="#app-sidebar-portal">
    <Transition name="sidebar-backdrop">
      <div
        v-show="props.isOverlayNavActive"
        class="sidebar-backdrop"
        aria-hidden="true"
        @click="props.toggleIsOverlayNavActive(false)"
      />
    </Transition>
  </Teleport>

  <Teleport to="#app-sidebar-portal" :disabled="!isDrawerMode">
    <aside
      ref="sidebarAsideRef"
      class="sidebar sidebar--mobile-from-right"
      :class="{
        'sidebar--collapsed': isCollapsed && !isHovered && !isDrawerMode,
        'sidebar--mobile-open': props.isOverlayNavActive,
        'sidebar--rtl': configStore.isAppRTL,
      }"
      :dir="configStore.isAppRTL ? 'rtl' : 'ltr'"
      :style="{ width: sidebarWidth }"
      aria-label="القائمة الرئيسية"
      :role="sidebarMobileOverlayOpen ? 'dialog' : undefined"
      :aria-modal="sidebarMobileOverlayOpen ? true : undefined"
      @mouseenter="isHovered = true"
      @mouseleave="isHovered = false"
    >
      <div class="sidebar__header">
        <div class="sidebar__brand">
          <div class="sidebar__logo" :class="{ 'sidebar__logo--tenant': page.props.tenant_modules }">
            <!-- the sidebar is dark in both themes -->
            <img :src="branding.logoDarkUrl" alt="" width="32" height="32" loading="lazy" decoding="async">
          </div>
          <div v-show="showLabels" class="sidebar__brand-text">
            <h1>{{ displayName }}</h1>
            <span>نظام إدارة متكامل</span>
          </div>
        </div>
        <button
          v-if="props.isOverlayNavActive"
          ref="sidebarMobileCloseBtnRef"
          type="button"
          class="sidebar__close-mobile-btn"
          aria-label="إغلاق القائمة"
          @click="props.toggleIsOverlayNavActive(false)"
        >
          <VIcon icon="tabler-x" size="24" />
        </button>
        <!--
        مبدّل الثيم في الشريط العلوي فقط تحت 920px (app-layout__navbar-theme-mobile).
        لا نُكرّر NavbarThemeSwitcher هنا — يقلّل العناصر المخفية في DOM وأي سلوك مرتبط بها.
      -->
        <div v-else-if="!isDrawerMode" class="sidebar__header-theme" v-show="showLabels">
          <NavbarThemeSwitcher />
        </div>
      </div>

      <!-- Sidebar search (Phase 4) -->
      <div v-show="showLabels" class="sidebar__search-wrap">
        <div class="sidebar__search">
          <VIcon icon="tabler-search" size="18" class="sidebar__search-icon" />
          <input
            ref="sidebarSearchInputRef"
            v-model="sidebarSearchQuery"
            type="text"
            class="sidebar__search-input"
            placeholder="بحث في القوائم..."
            aria-label="بحث في القوائم"
            enterkeyhint="go"
            @keydown.enter="openFirstResult"
            @keydown.esc="sidebarSearchQuery = ''"
          >
          <button
            v-if="sidebarSearchQuery"
            type="button"
            class="sidebar__search-clear"
            aria-label="مسح"
            @click="sidebarSearchQuery = ''"
          >
            <VIcon icon="tabler-x" size="16" />
          </button>
        </div>
      </div>

      <nav ref="sidebarNavRef" class="sidebar__nav">
        <!-- Main navigation (or placeholder when search is active) -->
        <template v-if="!hasSearchQuery">
          <ul class="sidebar__list">
            <template v-for="(item, index) in props.navItems" :key="item.heading ?? item.title ?? `nav-${index}`">
              <SidebarSectionTitle
                v-if="item.heading"
                :title="item.heading"
                :visible="showLabels"
              />
              <SidebarDropdown
                v-else-if="item.children && item.children.length > 0"
                :title="item.title!"
                :icon="getItemIcon(item)"
                :to="typeof item.to === 'string' ? item.to : undefined"
                :children="item.children"
                :visible="showLabels"
                :has-active-child="hasActiveChild(item.children)"
              />
              <SidebarItem
                v-else-if="getItemUrl(item)"
                :title="item.title!"
                :to="getItemUrl(item)!"
                :icon="getItemIcon(item)"
                :badge="item.badgeContent"
                :visible="showLabels"
                :active="isActive(getItemUrl(item)!)"
              />
            </template>
          </ul>
        </template>

        <template v-else>
          <ul v-if="searchResults.length > 0" class="sidebar__list">
            <SidebarItem
              v-for="(link, idx) in searchResults"
              :key="`search-${link.path}-${idx}`"
              :title="link.title"
              :hint="link.group"
              :to="link.path"
              :icon="link.icon"
              :visible="true"
              :active="isActive(link.path)"
            />
          </ul>
          <div v-else class="sidebar__search-no-results" role="status">
            لا توجد نتائج لـ «{{ sidebarSearchQuery.trim() }}»
          </div>
        </template>
      </nav>

      <div class="sidebar__footer">
        <div class="sidebar__user">
          <div class="sidebar__user-avatar">
            <span>{{ userInitials }}</span>
          </div>
          <div v-show="showLabels" class="sidebar__user-info">
            <span class="sidebar__user-name">{{ user?.name || 'مستخدم' }}</span>
          </div>
          <Link
            v-show="showLabels"
            href="/logout"
            method="post"
            as="button"
            class="sidebar__logout"
            title="تسجيل الخروج"
          >
            <VIcon :icon="normalizeNavIcon('tabler-logout')" size="18" />
          </Link>
        </div>
      </div>
    </aside>
  </Teleport>
</template>

<style scoped lang="scss">
$bp: 920px;
$radius-sm: 10px;
$radius-md: 12px;
$radius-lg: 14px;
$shadow-sidebar: 0 2px 12px rgba(0, 0, 0, 0.06);
$shadow-sidebar-strong: 0 8px 32px rgba(0, 0, 0, 0.12);

/* انتقال ظهور/اختفاء الخلفية */
.sidebar-backdrop-enter-active,
.sidebar-backdrop-leave-active {
  transition: opacity 0.3s cubic-bezier(0.32, 0.72, 0, 1);
}
.sidebar-backdrop-enter-from,
.sidebar-backdrop-leave-to {
  opacity: 0;
}

/*
 * فوق شريط التنقل السفلي (~1002) وفوق طبقات Vuetify الافتراضية (~2000–2400)
 * حتى لا يغطي القائمة/الـ overlay أي حوار أو قائمة منبثقة بالخطأ.
 */
.sidebar-backdrop {
  position: fixed;
  inset: 0;
  background: var(--ds-sidebar-overlay);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
  z-index: 2200;
  touch-action: none;
  @media (min-width: $bp) {
    display: none;
  }
}

.sidebar {
  /* ROOTK CRM look: dark navy in both themes, tinted by the tenant brand color */
  --sb-bg: var(--brand-panel-color, color-mix(in srgb, var(--brand-secondary, #0B2A6F) 22%, #05080f));
  /* lift dark brand colors (e.g. black) so the accent stays visible on the dark panel */
  --sb-accent: oklch(from var(--brand-primary, #1C75BC) max(l, 0.72) c h);
  --sb-fg: #f4f7fb;
  --sb-muted: #8fa0b8;
  --sb-group: color-mix(in srgb, var(--sb-accent) 70%, #f4f7fb);
  --sb-border: rgba(244, 247, 251, 0.09);
  --sb-surface-hover: rgba(244, 247, 251, 0.075);

  /* the header, search and footer rules below read these */
  --ds-sidebar-text: var(--sb-fg);
  --ds-sidebar-text-muted: var(--sb-muted);
  --ds-sidebar-border: var(--sb-border);
  --ds-sidebar-hover: var(--sb-surface-hover);
  --ds-sidebar-active: var(--sb-accent);
  --ds-sidebar-on-active: var(--sb-bg);
  --ds-sidebar-card-bg: rgba(244, 247, 251, 0.035);
  --ds-sidebar-card-border: var(--sb-border);
  --ds-sidebar-card-hover-bg: var(--sb-surface-hover);
  --ds-sidebar-input-bg: rgba(244, 247, 251, 0.05);
  --ds-sidebar-input-border: var(--sb-border);
  --ds-sidebar-input-focus-bg: rgba(244, 247, 251, 0.08);
  --ds-sidebar-input-focus-border: color-mix(in srgb, var(--sb-accent) 48%, transparent);
  --ds-sidebar-btn-hover: var(--sb-surface-hover);
  --ds-sidebar-results-bg: rgba(0, 0, 0, 0.2);
  --ds-sidebar-results-border: var(--sb-border);
  --ds-sidebar-no-results-bg: rgba(0, 0, 0, 0.15);
  --ds-sidebar-no-results-text: var(--sb-muted);
  --ds-sidebar-scrollbar: rgba(244, 247, 251, 0.18);
  --ds-sidebar-scrollbar-hover: rgba(244, 247, 251, 0.3);

  color: var(--sb-fg);
  background-color: var(--sb-bg);
  background-image:
    radial-gradient(120% 48% at 50% -10%, color-mix(in srgb, var(--sb-accent) 24%, transparent), transparent 58%),
    radial-gradient(80% 36% at 0% 100%, color-mix(in srgb, var(--sb-accent) 11%, transparent), transparent 55%);
  display: flex;
  flex-direction: column;
  border-inline-end: 1px solid var(--ds-sidebar-border);
  transition: width 0.25s cubic-bezier(0.4, 0, 0.2, 1), transform 0.35s cubic-bezier(0.32, 0.72, 0, 1);
  flex-shrink: 0;
  overflow-x: hidden;
  overflow-y: hidden;
  box-sizing: border-box;
  /* أقصى ارتفاع الشاشة — التمرير داخل .sidebar__nav */
  max-height: 100vh;
  max-height: 100dvh;

  @media (min-width: $bp) {
    position: fixed;
    top: 0;
    height: 100vh;
    height: 100svh;
    max-height: 100dvh;
    z-index: 25;
    overscroll-behavior: contain;
    box-shadow: $shadow-sidebar;
    padding-top: env(safe-area-inset-top, 0px);
    padding-bottom: env(safe-area-inset-bottom, 0px);

    &.sidebar--rtl {
      right: 0;
      left: auto;
    }
    &:not(.sidebar--rtl) {
      left: 0;
      right: auto;
    }
  }

  /* تحت 920px: درج من اليمين — حركة احترافية */
  @media (max-width: #{$bp - 1px}) {
    position: fixed !important;
    top: 0 !important;
    bottom: 0 !important;
    left: auto !important;
    right: 0 !important;
    margin: 0 !important;
    z-index: 2201 !important;
    box-sizing: border-box !important;
    width: min(300px, 92vw, 100vw) !important;
    max-width: min(300px, 92vw, 100vw) !important;
    min-width: 0 !important;
    height: 100dvh !important;
    min-height: 100dvh !important;
    padding-inline-start: env(safe-area-inset-left);
    padding-inline-end: env(safe-area-inset-right);
    padding-top: env(safe-area-inset-top);
    padding-bottom: env(safe-area-inset-bottom);
    border-inline-start: 1px solid var(--ds-sidebar-border);
    box-shadow: $shadow-sidebar-strong;
    transform: translateX(100%);
    will-change: transform;
    visibility: visible;
    pointer-events: none;
    transition: transform 0.35s cubic-bezier(0.32, 0.72, 0, 1), box-shadow 0.35s ease;

    & * {
      visibility: inherit;
    }

    &.sidebar--mobile-open {
      transform: translateX(0);
      pointer-events: auto;
      box-shadow: -12px 0 48px rgba(0, 0, 0, 0.2);
    }

    @media (max-width: 399px) {
      width: min(280px, 90vw, 100vw) !important;
      max-width: min(280px, 90vw, 100vw) !important;
    }
    @media (max-width: 359px) {
      width: min(260px, 88vw, 100vw) !important;
      max-width: min(260px, 88vw, 100vw) !important;
    }
  }
}

.sidebar__header {
  min-height: 76px;
  padding: 18px 16px;
  border-bottom: 1px solid var(--ds-sidebar-border);
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-shrink: 0;
  gap: 12px;
  background: linear-gradient(180deg, rgba(255, 255, 255, 0.04) 0%, transparent 100%);

  @media (max-width: #{$bp - 1px}) {
    min-height: 64px;
    padding: 14px 16px;
    gap: 10px;
  }
  @media (max-width: 399px) {
    min-height: 58px;
    padding: 12px 14px;
  }
}

.sidebar__brand {
  display: flex;
  align-items: center;
  gap: 14px;
  flex: 1;
  min-width: 0;
}

.sidebar__logo {
  width: 46px;
  height: 46px;
  flex-shrink: 0;
  border-radius: $radius-md;
  overflow: hidden;
  background: var(--ds-sidebar-card-bg);
  border: 1px solid var(--ds-sidebar-card-border);
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 2px 12px rgba(0, 0, 0, 0.2);
  transition: box-shadow var(--ds-transition-base, 0.2s ease);
  img {
    width: 100%;
    height: 100%;
    object-fit: contain;
  }
  // شعار المستأجر ملف واحد بأي لون، فالخلفية البيضاء تضمن ظهوره على السايدبار الداكن
  &--tenant {
    background: #fff;
    padding: 4px;
  }
  @media (max-width: #{$bp - 1px}) {
    width: 42px;
    height: 42px;
  }
}

.sidebar__brand-text {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
  h1 {
    font-size: 1.125rem;
    font-weight: 700;
    color: var(--ds-sidebar-text);
    margin: 0;
    line-height: 1.25;
    letter-spacing: -0.02em;
    font-family: var(--ds-font-heading, inherit);
  }
  span {
    font-size: 0.6875rem;
    color: var(--ds-sidebar-text-muted);
    font-weight: 500;
    letter-spacing: 0.03em;
    line-height: 1.3;
  }
}

.sidebar__close-mobile-btn {
  width: 42px;
  height: 42px;
  min-width: 42px;
  min-height: 42px;
  border-radius: $radius-sm;
  border: 1px solid var(--ds-sidebar-border);
  background: var(--ds-sidebar-input-bg);
  color: var(--ds-sidebar-text);
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: background 0.2s, color 0.2s, border-color 0.2s, transform 0.2s, box-shadow 0.2s;
  flex-shrink: 0;
  @media (max-width: #{$bp - 1px}) {
    min-width: 44px;
    min-height: 44px;
    width: 44px;
    height: 44px;
  }
  &:hover {
    background: var(--ds-sidebar-hover);
    color: var(--ds-sidebar-text);
    border-color: var(--ds-sidebar-border);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
  }
  &:active {
    transform: scale(0.96);
  }
  &:focus-visible {
    outline: 2px solid var(--ds-sidebar-active);
    outline-offset: 2px;
  }
}

.sidebar__header-theme {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 42px;
  height: 42px;
  min-width: 42px;
  min-height: 42px;
  flex-shrink: 0;
  :deep(.navbar-theme-switcher) {
    display: flex;
    align-items: center;
    justify-content: center;
  }
  :deep(button),
  :deep(.v-btn) {
    width: 42px;
    height: 42px;
    min-width: 42px;
    min-height: 42px;
    border-radius: $radius-sm;
    border: 1px solid var(--ds-sidebar-border);
    background: var(--ds-sidebar-input-bg);
    color: var(--ds-sidebar-text);
    transition: background 0.2s, color 0.2s, border-color 0.2s, transform 0.2s, box-shadow 0.2s;
  }
  :deep(button:hover),
  :deep(.v-btn:hover) {
    background: var(--ds-sidebar-hover);
    color: var(--ds-sidebar-text);
    border-color: var(--ds-sidebar-border);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
  }
  :deep(button:active),
  :deep(.v-btn:active) {
    transform: scale(0.96);
  }
  :deep(.v-icon) {
    font-size: 20px !important;
    height: 20px !important;
    width: 20px !important;
  }
}

.sidebar__close-mobile-btn {
  @media (min-width: $bp) {
    display: none !important;
  }
}

.sidebar__search-wrap {
  flex-shrink: 0;
  padding: 14px 14px;
  border-bottom: 1px solid var(--ds-sidebar-border);
  @media (max-width: #{$bp - 1px}) {
    padding: 12px 12px;
  }
  @media (max-width: 399px) {
    padding: 10px 10px;
  }
}

.sidebar__search {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 44px;
  padding: 10px 14px;
  background: var(--ds-sidebar-input-bg);
  border: 1px solid var(--ds-sidebar-input-border);
  border-radius: $radius-md;
  transition: border-color 0.2s ease, background 0.2s ease, box-shadow 0.2s ease;
  &:focus-within {
    background: var(--ds-sidebar-input-focus-bg);
    border-color: var(--ds-sidebar-input-focus-border);
    box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.08);
    .sidebar__search-icon {
      color: var(--ds-sidebar-active);
    }
  }
}

.sidebar__search-icon {
  color: var(--ds-sidebar-text-muted);
  flex-shrink: 0;
  transition: color 0.2s;
}

.sidebar__search-input {
  flex: 1;
  min-width: 0;
  border: none;
  background: transparent;
  font-size: 0.8125rem;
  color: var(--ds-sidebar-text);
  outline: none;
  &::placeholder {
    color: var(--ds-sidebar-text-muted);
  }
}

.sidebar__search-clear {
  width: 26px;
  height: 26px;
  border: none;
  background: transparent;
  color: var(--ds-sidebar-text-muted);
  border-radius: 6px;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  flex-shrink: 0;
  transition: color 0.2s, background 0.2s;
  &:hover {
    color: var(--ds-sidebar-text);
    background: var(--ds-sidebar-btn-hover);
  }
}

.sidebar__search-no-results {
  margin-top: 10px;
  padding: 14px;
  font-size: 0.8125rem;
  color: var(--ds-sidebar-no-results-text);
  text-align: center;
  border-radius: $radius-sm;
  background: var(--ds-sidebar-no-results-bg);
}

/* منطقة التمرير الرئيسية للقائمة (المواصفات: overflow-y عند تجاوز 100vh — الهيدر/الفوتر ثابتان، التمرير هنا) */
.sidebar__nav {
  flex: 1 1 0;
  min-height: 0;
  overflow-y: auto;
  overflow-x: hidden;
  padding: 14px 10px;
  scroll-behavior: smooth;
  overscroll-behavior-y: contain;
  scrollbar-gutter: stable;
  scrollbar-width: thin;
  scrollbar-color: var(--ds-sidebar-scrollbar) transparent;
  -webkit-overflow-scrolling: touch;
  &::-webkit-scrollbar {
    width: 6px;
  }
  &::-webkit-scrollbar-track {
    background: transparent;
  }
  &::-webkit-scrollbar-thumb {
    background: var(--ds-sidebar-scrollbar);
    border-radius: 3px;
  }
  &::-webkit-scrollbar-thumb:hover {
    background: var(--ds-sidebar-scrollbar-hover);
  }
  @media (max-width: #{$bp - 1px}) {
    padding: 14px 12px;
  }
  @media (max-width: 399px) {
    padding: 12px 10px;
  }
}

.sidebar__list {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.sidebar__list > li {
  min-width: 0;
}
@media (max-width: #{$bp - 1px}) {
  .sidebar__nav .sidebar__list > li :deep(a),
  .sidebar__nav .sidebar__list > li :deep(button) {
    min-height: 48px;
  }
}

.sidebar__footer {
  padding: 16px 14px 18px;
  padding-bottom: max(18px, env(safe-area-inset-bottom));
  border-top: 1px solid var(--ds-sidebar-border);
  flex-shrink: 0;
  background: linear-gradient(0deg, rgba(0, 0, 0, 0.06) 0%, transparent 100%);
  display: flex;
  flex-direction: column;
  gap: 10px;

  @media (max-width: #{$bp - 1px}) {
    padding: 14px 14px 16px;
    padding-bottom: max(16px, env(safe-area-inset-bottom));
    gap: 8px;
  }
  @media (max-width: 399px) {
    padding: 12px 12px 14px;
    padding-bottom: max(14px, env(safe-area-inset-bottom));
    gap: 8px;
  }
}

.sidebar__user {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 14px;
  border-radius: $radius-md;
  background: var(--ds-sidebar-card-bg);
  border: 1px solid var(--ds-sidebar-card-border);
  transition: background 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
  min-height: 56px;
  &:hover {
    background: var(--ds-sidebar-card-hover-bg);
    border-color: var(--ds-sidebar-input-focus-border);
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.15);
  }
  @media (max-width: #{$bp - 1px}) {
    min-height: 52px;
    padding: 10px 12px;
  }
}

.sidebar__user-avatar {
  width: 42px;
  height: 42px;
  border-radius: 10px;
  background: linear-gradient(145deg, var(--ds-sidebar-active), var(--ds-sidebar-avatar-gradient-end));
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  box-shadow: 0 2px 12px rgba(0, 0, 0, 0.25);
  border: 1px solid rgba(255, 255, 255, 0.15);
  span {
    font-size: 0.875rem;
    font-weight: 700;
    color: var(--ds-sidebar-on-active);
    letter-spacing: 0.02em;
  }
  @media (max-width: #{$bp - 1px}) {
    width: 40px;
    height: 40px;
  }
}

.sidebar__user-info {
  flex: 1;
  min-width: 0;
}

.sidebar__user-name {
  font-size: 0.875rem;
  font-weight: 600;
  color: var(--ds-sidebar-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  display: block;
}

.sidebar__logout {
  width: 38px;
  height: 38px;
  border-radius: $radius-sm;
  border: 1px solid rgba(255, 255, 255, 0.15);
  background: rgba(255, 255, 255, 0.08);
  color: rgba(255, 255, 255, 0.9);
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: background 0.2s ease, border-color 0.2s ease, transform 0.2s ease, color 0.2s ease;
  flex-shrink: 0;
  &:hover {
    background: rgba(255, 255, 255, 0.14);
    border-color: rgba(255, 255, 255, 0.25);
    color: #fff;
  }
  &:active {
    transform: scale(0.96);
  }
  &:focus-visible {
    outline: 2px solid rgba(255, 255, 255, 0.5);
    outline-offset: 2px;
  }
}

// وضع الطي (72px): اللوجو والصورة فقط في المنتصف
.sidebar--collapsed {
  .sidebar__header,
  .sidebar__footer {
    padding-inline: 8px;
  }
  .sidebar__brand,
  .sidebar__user {
    justify-content: center;
  }
  .sidebar__user {
    padding-inline: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sidebar,
  .sidebar :deep(*) {
    transition: none !important;
    scroll-behavior: auto !important;
  }
}
</style>
