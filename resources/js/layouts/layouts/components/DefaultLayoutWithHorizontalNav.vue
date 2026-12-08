<script lang="ts" setup>
import { Link } from '@inertiajs/vue3'
import { HorizontalNavLayout } from '@layouts'
import BrandMark from '@/components/branding/BrandMark.vue'
import navItems from '@/navigation/horizontal'

import Footer from '@/layouts/layouts/components/Footer.vue'
import UserProfile from '@/layouts/components/UserProfile.vue'
import NotificationPanel from '@/components/NotificationPanel.vue'
import NavbarThemeSwitcher from '@/layouts/components/NavbarThemeSwitcher.vue'
import MobileBottomNav from '@/components/MobileBottomNav.vue'
</script>

<template>
  <div class="horizontal-layout-mobile-shell">
    <HorizontalNavLayout :nav-items="navItems">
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

    <MobileBottomNav />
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
