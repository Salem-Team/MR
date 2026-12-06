<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'
import { computed, onMounted, onUnmounted, ref } from 'vue'
import RootkMarkIcon from '@/components/RootkMarkIcon.vue'

const { displayName, logoUrl } = useBranding()

const props = defineProps<{
  currentPage?: 'resources' | 'services' | 'landing' | 'article' | 'locations'
}>()

const page = usePage()

const authUser = computed(() => {
  const u = (page.props as any).auth?.user
  return u && typeof u === 'object' && u !== null ? u : null
})

const isLoggedIn = computed(() => {
  const id = authUser.value?.id
  return id != null && id !== ''
})

const loggedInDisplayName = computed(() => {
  const u = authUser.value
  if (!u) return ''
  const name = typeof u.name === 'string' ? u.name.trim() : ''
  if (name) return name
  const email = typeof u.email === 'string' ? u.email.trim() : ''
  return email || 'مستخدم'
})

const loggedInInitials = computed(() => {
  const n = loggedInDisplayName.value
  if (!n) return '؟'
  const parts = n.split(/\s+/).filter(Boolean)
  if (parts.length >= 2)
    return (parts[0][0] + parts[1][0]).toUpperCase().slice(0, 2)
  return n.slice(0, 2).toUpperCase()
})

const currentPath = computed(() => {
  const raw = String(page.url || '/')
  return raw.split('?')[0].split('#')[0] || '/'
})

const navLinks = [
  { label: 'الرئيسية', href: '/', match: 'home' as const },
  { label: 'الخدمات', href: '/services', match: 'services' as const },
  { label: 'الفروع', href: '/locations', match: 'locations' as const },
  { label: 'المقالات', href: '/resources', match: 'resources' as const },
  { label: 'تواصل معنا', href: '/#contact', match: 'contact' as const },
]

function isNavActive(match: typeof navLinks[number]['match']): boolean {
  const path = currentPath.value
  const pageKey = props.currentPage

  if (match === 'home')
    return path === '/' || pageKey === 'landing'
  if (match === 'services')
    return path.startsWith('/services') || pageKey === 'services'
  if (match === 'locations')
    return path.startsWith('/locations') || pageKey === 'locations'
  if (match === 'resources')
    return path.startsWith('/resources') || pageKey === 'resources' || pageKey === 'article'
  if (match === 'contact')
    return false
  return false
}

const logoLoaded = ref(true)
const drawerOpen = ref(false)
const navbarScrolled = ref(false)

function openDrawer() {
  drawerOpen.value = true
  document.body.style.overflow = 'hidden'
}
function closeDrawer() {
  drawerOpen.value = false
  document.body.style.overflow = ''
}
function onNavClick() {
  closeDrawer()
}

function onScroll() {
  navbarScrolled.value = window.scrollY > 48
}

onMounted(() => {
  window.addEventListener('scroll', onScroll, { passive: true })
  onScroll()
})
onUnmounted(() => {
  window.removeEventListener('scroll', onScroll)
  document.body.style.overflow = ''
})
</script>

<template>
  <header class="ps-navbar" :class="{ 'ps-navbar--scrolled': navbarScrolled }">
    <div class="ps-navbar__inner">
      <Link href="/" class="ps-navbar__logo">
        <img
          v-show="logoLoaded"
          :src="logoUrl"
          :alt="displayName"
          class="ps-navbar__logo-img"
          width="44"
          height="44"
          loading="eager"
          decoding="async"
          @error="logoLoaded = false"
        />
        <span class="ps-navbar__logo-text">{{ displayName }}</span>
      </Link>

      <nav class="ps-navbar__nav" aria-label="تنقل رئيسي">
        <a
          v-for="item in navLinks"
          :key="item.href"
          :href="item.href"
          class="ps-navbar__link"
          :class="{ 'ps-navbar__link--active': isNavActive(item.match) }"
          :aria-current="isNavActive(item.match) ? 'page' : undefined"
        >
          {{ item.label }}
        </a>
      </nav>

      <div class="ps-navbar__actions">
        <span
          v-if="isLoggedIn"
          class="ps-navbar__user-pill"
          :title="loggedInDisplayName"
        >
          <span class="ps-navbar__user-avatar">{{ loggedInInitials }}</span>
          <span class="ps-navbar__user-name">{{ loggedInDisplayName }}</span>
        </span>
        <a
          v-if="isLoggedIn"
          href="/dashboard"
          class="ps-navbar__btn ps-navbar__btn--outline"
        >
          لوحة التحكم
        </a>
        <a
          v-else
          href="/login"
          class="ps-navbar__btn ps-navbar__btn--outline"
        >
          تسجيل الدخول
        </a>
        <a href="/#contact" class="ps-navbar__btn ps-navbar__btn--primary">
          احجز استشارة
        </a>
      </div>

      <button
        type="button"
        class="ps-navbar__hamburger"
        aria-label="فتح القائمة"
        @click="openDrawer"
      >
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <line x1="3" y1="6" x2="21" y2="6" />
          <line x1="3" y1="12" x2="21" y2="12" />
          <line x1="3" y1="18" x2="21" y2="18" />
        </svg>
      </button>
    </div>
  </header>

  <!-- Mobile drawer overlay -->
  <Transition name="ps-fade">
    <div v-if="drawerOpen" class="ps-drawer-overlay" aria-hidden="true" @click="closeDrawer" />
  </Transition>

  <!-- Mobile drawer -->
  <Transition name="ps-slide">
    <aside v-if="drawerOpen" class="ps-drawer" role="dialog" aria-label="القائمة" dir="rtl">
      <div class="ps-drawer__head">
        <span class="ps-drawer__title">{{ displayName }}</span>
        <button type="button" class="ps-drawer__close" aria-label="إغلاق" @click="closeDrawer">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
            <line x1="18" y1="6" x2="6" y2="18" />
            <line x1="6" y1="6" x2="18" y2="18" />
          </svg>
        </button>
      </div>

      <div v-if="isLoggedIn && loggedInDisplayName" class="ps-drawer__session">
        <div class="ps-drawer__session-card">
          <span class="ps-drawer__session-avatar">{{ loggedInInitials }}</span>
          <div>
            <span class="ps-drawer__session-label">مسجّل كـ</span>
            <span class="ps-drawer__session-name">{{ loggedInDisplayName }}</span>
          </div>
        </div>
      </div>

      <nav class="ps-drawer__nav">
        <a
          v-for="item in navLinks"
          :key="item.href"
          :href="item.href"
          class="ps-drawer__link"
          :class="{ 'ps-drawer__link--active': isNavActive(item.match) }"
          :aria-current="isNavActive(item.match) ? 'page' : undefined"
          @click="onNavClick"
        >
          {{ item.label }}
        </a>
        <a
          v-if="isLoggedIn"
          href="/dashboard"
          class="ps-drawer__link ps-drawer__link--outline"
          @click="onNavClick"
        >
          لوحة التحكم
        </a>
        <a
          v-else
          href="/login"
          class="ps-drawer__link ps-drawer__link--outline"
          @click="onNavClick"
        >
          تسجيل الدخول
        </a>
        <a href="/#contact" class="ps-drawer__cta" @click="onNavClick">
          احجز استشارة
        </a>
      </nav>
    </aside>
  </Transition>
</template>

<style scoped lang="scss">
@use '@/styles/public-elite' as *;

$primary:       var(--brand-secondary);
$primary-mid:   var(--brand-primary);
$text:          var(--brand-ink, #1a1510);
$muted:         var(--brand-muted-ink, #5f5748);
$border:        rgba(var(--brand-secondary-rgb), 0.08);
$radius:        10px;

/* ── Navbar ─────────────────────────────────────────────────────────────── */
.ps-navbar {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  z-index: 1000;
  height: 72px;
  display: flex;
  align-items: center;
  padding-inline: max(16px, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px), clamp(16px, 4vw, 40px));
  padding-top: env(safe-area-inset-top, 0px);
  background: rgba(255, 255, 255, 0.92);
  backdrop-filter: blur(16px) saturate(1.15);
  -webkit-backdrop-filter: blur(16px) saturate(1.15);
  box-shadow: 0 1px 0 rgba(var(--brand-secondary-rgb), 0.06);
  transition: box-shadow 0.35s cubic-bezier(0.22, 1, 0.36, 1), background 0.35s ease;

  &--scrolled {
    background: rgba(255, 255, 255, 0.96);
    box-shadow: 0 8px 28px rgba(var(--brand-secondary-rgb), 0.08);
  }

  @media (max-width: 768px) {
    height: 64px;
    min-height: calc(64px + env(safe-area-inset-top, 0px));
  }

  @media (max-width: 400px) {
    padding-inline: max(12px, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }
}

.ps-navbar__inner {
  max-width: 1100px;
  width: 100%;
  margin: 0 auto;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1.5rem;
}

.ps-navbar__logo {
  display: inline-flex;
  align-items: center;
  gap: 0.625rem;
  text-decoration: none;
  color: $primary;
  font-weight: 700;
  font-size: 1.1rem;
  flex-shrink: 0;
}

.ps-navbar__logo-img {
  height: 44px;
  width: auto;
  object-fit: contain;
  flex-shrink: 0;
  @media (max-width: 400px) { height: 36px; }
}

.ps-navbar__logo-text {
  font-family: 'Cairo', sans-serif;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  max-width: 200px;
  @media (max-width: 500px) { display: none; }
}

.ps-navbar__nav {
  display: flex;
  align-items: center;
  gap: 0.125rem;
  @media (max-width: 850px) { display: none; }
}

.ps-navbar__link {
  color: $text;
  text-decoration: none;
  font-size: 0.9375rem;
  font-weight: 500;
  padding: 8px 12px;
  border-radius: 8px;
  transition: color 0.3s cubic-bezier(0.22, 1, 0.36, 1), background 0.3s ease, transform 0.3s cubic-bezier(0.22, 1, 0.36, 1);
  position: relative;
  white-space: nowrap;

  &::after {
    content: '';
    position: absolute;
    bottom: 4px;
    right: 12px;
    width: 0;
    height: 2px;
    background: $primary;
    border-radius: 2px;
    transition: width 0.4s cubic-bezier(0.22, 1, 0.36, 1);
  }

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      color: $primary;
      transform: translateY(-1px);
      &::after { width: calc(100% - 24px); left: 12px; right: auto; }
    }
  }

  &--active {
    color: $primary;
    font-weight: 700;
    &::after { width: calc(100% - 24px); left: 12px; right: auto; }
  }
}

.ps-navbar__actions {
  display: flex;
  align-items: center;
  gap: 0.625rem;
  @media (max-width: 850px) { display: none; }
}

.ps-navbar__user-pill {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  max-width: 180px;
  padding: 0.2rem 0.55rem 0.2rem 0.35rem;
  border-radius: 999px;
  background: rgba(16, 185, 129, 0.1);
  border: 1px solid rgba(16, 185, 129, 0.28);
}

.ps-navbar__user-avatar {
  flex-shrink: 0;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.65rem;
  font-weight: 800;
  color: #fff;
  background: linear-gradient(135deg, rgb(16, 185, 129), rgb(5, 150, 105));
}

.ps-navbar__user-name {
  font-size: 0.8rem;
  font-weight: 700;
  color: $text;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: 120px;
}

.ps-navbar__btn {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  padding: 10px 20px;
  border-radius: 999px;
  font-size: 0.9rem;
  font-weight: 600;
  font-family: 'Cairo', inherit;
  text-decoration: none;
  white-space: nowrap;
  transition:
    transform 0.4s cubic-bezier(0.22, 1, 0.36, 1),
    box-shadow 0.4s cubic-bezier(0.22, 1, 0.36, 1),
    background 0.3s ease,
    border-color 0.3s ease;
  cursor: pointer;
  border: none;
  display: inline-flex;
  align-items: center;

  &::after {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(115deg, transparent 30%, rgba(255, 255, 255, 0.35) 50%, transparent 70%);
    background-size: 220% 100%;
    opacity: 0;
    pointer-events: none;
  }

  &--outline {
    color: $primary;
    background: transparent;
    border: 2px solid $primary;

    @media (hover: hover) and (pointer: fine) {
      &:hover {
        background: rgba(var(--brand-secondary-rgb), 0.06);
        transform: translateY(-2px);
        box-shadow: 0 10px 22px rgba(var(--brand-secondary-rgb), 0.14);
      }
    }
  }

  &--primary {
    color: #fff;
    background: $primary;

    @media (hover: hover) and (pointer: fine) {
      &:hover {
        background: var(--brand-primary-hover, var(--brand-secondary));
        transform: translateY(-2px) scale(1.02);
        box-shadow: 0 12px 28px rgba(var(--brand-secondary-rgb), 0.38);

        &::after {
          opacity: 1;
          animation: pe-shine 0.9s linear;
        }
      }
    }
  }

  &:active {
    transform: translateY(0) scale(0.99);
  }
}

.ps-navbar__hamburger {
  display: none;
  align-items: center;
  justify-content: center;
  width: 44px;
  height: 44px;
  padding: 0;
  border: none;
  background: transparent;
  color: $text;
  cursor: pointer;
  border-radius: $radius;
  transition: background 0.2s, color 0.2s;
  touch-action: manipulation;

  &:hover { background: rgba(var(--brand-secondary-rgb), 0.07); color: $primary; }

  @media (max-width: 850px) { display: inline-flex; }
}

/* ── Drawer overlay ─────────────────────────────────────────────────────── */
.ps-drawer-overlay {
  position: fixed;
  inset: 0;
  z-index: 1100;
  background: rgba(0, 0, 0, 0.42);
  backdrop-filter: blur(2px);
}

/* ── Mobile drawer ─────────────────────────────────────────────────────── */
.ps-drawer {
  position: fixed;
  top: 0;
  right: 0;
  bottom: 0;
  width: min(300px, calc(100vw - 48px));
  max-width: 100%;
  z-index: 1101;
  background: #fff;
  box-shadow: -4px 0 28px rgba(0, 0, 0, 0.12);
  display: flex;
  flex-direction: column;
  overflow-y: auto;
  overscroll-behavior: contain;
  -webkit-overflow-scrolling: touch;
  padding-top: env(safe-area-inset-top, 0);
  padding-bottom: env(safe-area-inset-bottom, 0);
}

.ps-drawer__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 1.25rem 1.5rem;
  border-bottom: 1px solid $border;
  font-weight: 700;
  color: $primary;
  font-family: 'Cairo', sans-serif;
}

.ps-drawer__title { font-size: 1rem; }

.ps-drawer__close {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 38px;
  height: 38px;
  border: none;
  background: transparent;
  color: $muted;
  border-radius: 8px;
  cursor: pointer;
  transition: background 0.15s, color 0.15s;
  &:hover { background: rgba(var(--brand-secondary-rgb), 0.07); color: $primary; }
}

.ps-drawer__session {
  padding: 12px 18px;
  border-bottom: 1px solid $border;
}

.ps-drawer__session-card {
  display: flex;
  align-items: center;
  gap: 0.625rem;
  padding: 10px 12px;
  border-radius: 10px;
  background: rgba(16, 185, 129, 0.08);
  border: 1px solid rgba(16, 185, 129, 0.22);
}

.ps-drawer__session-avatar {
  flex-shrink: 0;
  width: 34px;
  height: 34px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.7rem;
  font-weight: 800;
  color: #fff;
  background: linear-gradient(135deg, rgb(16, 185, 129), rgb(5, 150, 105));
}

.ps-drawer__session-label {
  display: block;
  font-size: 0.72rem;
  color: $muted;
}

.ps-drawer__session-name {
  display: block;
  font-size: 0.88rem;
  font-weight: 700;
  color: $text;
}

.ps-drawer__nav {
  display: flex;
  flex-direction: column;
  padding: 16px;
  gap: 4px;
  flex: 1;
}

.ps-drawer__link {
  display: block;
  padding: 12px 14px;
  border-radius: 10px;
  color: $text;
  text-decoration: none;
  font-size: 0.95rem;
  font-weight: 500;
  transition: background 0.15s, color 0.15s;
  touch-action: manipulation;

  &:hover { background: rgba(var(--brand-secondary-rgb), 0.06); color: $primary; }

  &--active {
    background: rgba(var(--brand-secondary-rgb), 0.1);
    color: $primary;
    font-weight: 800;
  }

  &--outline {
    color: $primary;
    border: 1.5px solid rgba(var(--brand-secondary-rgb), 0.3);
    text-align: center;
    font-weight: 600;
    margin-top: 8px;
    &:hover { background: rgba(var(--brand-secondary-rgb), 0.06); }
  }
}

.ps-drawer__cta {
  display: block;
  padding: 13px 14px;
  border-radius: 10px;
  background: $primary;
  color: #fff !important;
  text-decoration: none;
  font-size: 0.95rem;
  font-weight: 700;
  text-align: center;
  margin-top: 8px;
  transition: background 0.15s;
  &:hover { background: var(--brand-primary-hover, var(--brand-secondary)); }
}

/* ── Transitions ─────────────────────────────────────────────────────────── */
.ps-fade-enter-active,
.ps-fade-leave-active { transition: opacity 0.25s ease; }
.ps-fade-enter-from,
.ps-fade-leave-to { opacity: 0; }

.ps-slide-enter-active,
.ps-slide-leave-active { transition: transform 0.3s cubic-bezier(0.32, 0, 0.67, 0); }
.ps-slide-enter-from,
.ps-slide-leave-to { transform: translateX(100%); }
</style>
