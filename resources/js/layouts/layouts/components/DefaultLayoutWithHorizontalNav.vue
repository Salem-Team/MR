<script lang="ts" setup>
import BrandMark from '@/components/branding/BrandMark.vue'
import { computed, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { HorizontalNavLayout } from '@layouts'
import navItems from '@/navigation/horizontal'
import verticalNavItems from '@/navigation/vertical'
import { useFilteredNavItems } from '@/composables/useFilteredNavItems'
import { resolveRouteToPath } from '@/routes/app-paths'

import Footer from '@/layouts/layouts/components/Footer.vue'
import UserProfile from '@/layouts/components/UserProfile.vue'
import NotificationPanel from '@/components/NotificationPanel.vue'
import NavbarThemeSwitcher from '@/layouts/components/NavbarThemeSwitcher.vue'
import MobileBottomNav from '@/components/MobileBottomNav.vue'

const mobileDrawer = ref(false)
const filteredVertical = useFilteredNavItems(verticalNavItems as any)

interface DrawerLink { title: string; to: string }

/** مسطح لقائمة السايدبار العمودي (نفس صلاحيات المستخدم) — للموبايل مع التخطيط الأفقي */
function flattenDrawer(items: unknown[]): DrawerLink[] {
  const out: DrawerLink[] = []
  const seen = new Set<string>()
  function walk(arr: unknown[]) {
    if (!Array.isArray(arr))
      return
    for (const raw of arr) {
      const item = raw as Record<string, unknown>
      if (item.children && Array.isArray(item.children))
        walk(item.children)
      if (item.isSection === true || item.heading)
        continue
      const title = typeof item.title === 'string' ? item.title : ''
      if (!title)
        continue
      const hrefOrTo = item.to ?? item.href
      if (hrefOrTo == null)
        continue
      const to = typeof hrefOrTo === 'string' ? hrefOrTo : resolveRouteToPath(hrefOrTo as Parameters<typeof resolveRouteToPath>[0])
      if (!to)
        continue
      const key = `${to}|${title}`
      if (seen.has(key))
        continue
      seen.add(key)
      out.push({ title, to })
    }
  }
  walk(items)
  return out
}

const drawerLinks = computed(() => flattenDrawer(filteredVertical.value))

function visitDrawer(to: string) {
  mobileDrawer.value = false
  router.visit(to)
}

function openMobileDrawer() {
  mobileDrawer.value = true
}
</script>

<template>
  <div class="horizontal-layout-mobile-shell">
    <HorizontalNavLayout
      :nav-items="navItems"
      :content-inert="mobileDrawer"
    >
      <!-- 👉 navbar -->
      <template #navbar>
        <Link
          href="/dashboard"
          class="app-logo d-flex align-center gap-x-3"
        >
          <BrandMark :href="null" title-class="app-title font-weight-bold leading-normal text-xl text-capitalize" :size="36" />
        </Link>
        <VSpacer />

        <div class="horizontal-nav-actions flex-shrink-0">
          <NavbarThemeSwitcher />
          <NotificationPanel />
          <div class="v3-divider navbar-divider" />
          <UserProfile />
        </div>
      </template>

      <!-- 👉 Pages: prepend خارج الغلاف — صفحة Inertia فقط داخل inertia-page-root -->
      <slot name="prepend-main" />
      <div class="inertia-page-root">
        <slot />
      </div>

      <!-- 👉 Footer -->
      <template #footer>
        <Footer />
      </template>

      <!-- 👉 Customizer -->
      <TheCustomizer />
    </HorizontalNavLayout>

    <VNavigationDrawer
      v-model="mobileDrawer"
      temporary
      location="end"
      width="300"
      class="horizontal-mobile-full-nav"
      aria-label="التنقل السريع"
    >
      <div class="pa-4 pb-2">
        <span class="text-h6 font-weight-bold">التنقل السريع</span>
        <p class="text-caption text-medium-emphasis mb-0 mt-1">
          كل الصفحات المتاحة لصلاحياتك
        </p>
      </div>
      <VDivider />
      <VList nav density="compact" class="pa-2">
        <VListItem
          v-for="(link, idx) in drawerLinks"
          :key="`${link.to}-${idx}`"
          :title="link.title"
          rounded="lg"
          @click="visitDrawer(link.to)"
        />
      </VList>
    </VNavigationDrawer>

    <MobileBottomNav
      v-show="!mobileDrawer"
      :open-menu="openMobileDrawer"
    />
  </div>
</template>

<style scoped lang="scss">
/* مثل التخطيط العمودي: تقليل تأخير النقر 300ms وتقليل وميض WebKit على الهاتف */
.horizontal-layout-mobile-shell :deep(button),
.horizontal-layout-mobile-shell :deep(.v-btn),
.horizontal-layout-mobile-shell :deep(.v-list-item),
.horizontal-layout-mobile-shell a.app-logo {
  touch-action: manipulation;
  -webkit-tap-highlight-color: transparent;
}

.horizontal-mobile-full-nav :deep(.v-navigation-drawer__content) {
  display: flex;
  flex-direction: column;
  max-height: 100dvh;
}

.horizontal-mobile-full-nav :deep(.v-list) {
  overflow-y: auto;
  flex: 1 1 auto;
  -webkit-overflow-scrolling: touch;
}

.horizontal-nav-actions {
  display: flex;
  align-items: center;
  flex-wrap: nowrap;
  gap: 6px;
  min-width: 0;
}

.horizontal-nav-actions .v3-divider.navbar-divider {
  width: 1px;
  height: 22px;
  background: rgba(var(--v-theme-on-surface), 0.12);
  flex-shrink: 0;
  margin: 0 4px;
}

@media (max-width: 599px) {
  .horizontal-nav-actions .navbar-divider {
    display: none;
  }
}

@media (min-width: 600px) {
  .horizontal-nav-actions .v3-divider.navbar-divider {
    height: 24px;
    margin: 0 8px;
  }
}
</style>
