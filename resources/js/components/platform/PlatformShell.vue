<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import FlashToast from '@/components/FlashToast.vue'
import Sidebar from '@/layouts/components/sidebar/Sidebar.vue'
import NavbarThemeSwitcher from '@/layouts/components/NavbarThemeSwitcher.vue'

defineProps<{ title: string; subtitle?: string; icon: string }>()

const page = usePage()
const admin = computed(() => page.props.admin as { name: string; email: string; must_change_password: boolean } | null)

const navItems = [
  { heading: 'المستأجرون' },
  { title: 'كل المستأجرين', to: '/tenants', icon: 'tabler-building-community' },
  { title: 'إعدادات المستأجرين', to: '/settings', icon: 'tabler-settings' },
  { heading: 'الحساب' },
  { title: 'تغيير كلمة المرور', to: '/password', icon: 'tabler-lock' },
]
const drawerOpen = ref(false)
</script>

<template>
  <Head :title="title" />
  <!-- same classes as DefaultLayoutWithVerticalNav, whose styles are global -->
  <VApp>
    <div class="v3-enterprise-layout app-layout pf" dir="rtl">
      <div class="app-layout__sidebar-wrap app-shell-light-tokens">
        <Sidebar :nav-items="navItems" :is-overlay-nav-active="drawerOpen" :toggle-is-overlay-nav-active="(v: boolean) => { drawerOpen = v }" />
      </div>
      <div class="app-layout__main">
        <div class="v3-master-navbar app-shell-light-tokens">
          <div class="header-left">
            <VBtn icon="tabler-menu-2" variant="text" color="default" aria-label="فتح القائمة" @click="drawerOpen = true" />
          </div>
          <strong class="pf-place">إدارة المستأجرين</strong>
          <div class="header-right">
            <div class="action-group">
              <div class="app-layout__navbar-theme-mobile">
                <NavbarThemeSwitcher />
              </div>
              <VMenu location="bottom end">
                <template #activator="{ props: menu }">
                  <VBtn v-bind="menu" variant="text" color="default" append-icon="tabler-chevron-down" class="pf-user" :aria-label="`حساب ${admin?.email}`">
                    <VAvatar color="primary" size="32">
                      <VIcon icon="tabler-user" size="18" />
                    </VAvatar>
                    <span class="pf-mail" dir="ltr">{{ admin?.email }}</span>
                  </VBtn>
                </template>
                <VList density="comfortable" min-width="200">
                  <VListItem prepend-icon="tabler-lock" title="تغيير كلمة المرور" @click="router.visit('/password')" />
                  <VListItem prepend-icon="tabler-logout" title="تسجيل الخروج" @click="router.post('/logout')" />
                </VList>
              </VMenu>
            </div>
          </div>
        </div>

        <div class="app-layout__main-column">
          <main class="v3-main-frame layout-page-content app-overflow-guard">
            <div class="inertia-page-root">
              <div class="index-page-layout">
                <div class="page-header-wrapper">
                  <AppPageHeader :title="title" :icon="icon">
                    <template v-if="subtitle" #meta>
                      <p class="pf-sub">
                        {{ subtitle }}
                      </p>
                    </template>
                    <template v-if="$slots.actions" #actions>
                      <slot name="actions" />
                    </template>
                  </AppPageHeader>
                </div>
                <slot />
              </div>
            </div>
          </main>
        </div>
      </div>
    </div>
    <FlashToast />
  </VApp>
</template>

<style lang="scss">
.pf {
  /* not rgba(var(--v-theme-on-surface)): the dark theme stores it without commas, which makes that invalid */
  --pf-line: color-mix(in srgb, currentcolor 16%, transparent);
  --pf-soft: color-mix(in srgb, currentcolor 70%, transparent);
}

.pf-place { flex: 1; }
.pf-user { text-transform: none !important; }
.pf-user .v-btn__content { gap: 10px; text-transform: none; }
.pf-sub { margin: 4px 0 0; color: rgba(255, 255, 255, 0.78); font-size: 0.9375rem; }

@media (max-width: 919px) {
  .pf-place { order: 1; }
  .pf-mail { display: none; }
}
</style>
