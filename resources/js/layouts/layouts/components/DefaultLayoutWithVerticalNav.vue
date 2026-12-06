<script lang="ts" setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { safeRouterOn } from '@/utils/inertiaRouterSafe'
import navItems from '@/navigation/vertical'
import { useFilteredNavItems } from '@/composables/useFilteredNavItems'
import { resolveRouteToPath } from '@/routes/app-paths'

// Components — layout بدون VerticalNavLayout
import Sidebar from '@/layouts/components/sidebar/Sidebar.vue'
import Footer from '@/layouts/layouts/components/Footer.vue'
import UserProfile from '@/layouts/layouts/components/UserProfile.vue'
import NotificationPanel from '@/components/NotificationPanel.vue'
import MobileBottomNav from '@/components/MobileBottomNav.vue'
import NavbarThemeSwitcher from '@/layouts/components/NavbarThemeSwitcher.vue'

const filteredNavItems = useFilteredNavItems(navItems as any)
const isSidebarOverlayOpen = ref(false)
function toggleSidebarOverlay(value: boolean) {
  isSidebarOverlayOpen.value = value
}

// Search state
const searchQuery = ref('')
const showSearch = ref(false)
const showSearchResults = ref(false)
const searchInputRef = ref<HTMLInputElement | null>(null)

async function focusCommandSearch() {
  await nextTick()
  handleSearchFocus()
  searchInputRef.value?.focus()
}

// Search functionality
const searchableItems = computed(() => {
  const items: Array<{ title: string; to: string; icon: string; category: string }> = []

  const flattenItems = (navs: any[], category = '') => {
    navs.forEach((item) => {
      if ('heading' in item) {
        category = item.heading
      }
      else if ('to' in item || 'href' in item) {
        items.push({
          title: item.title,
          to: item.to || item.href,
          icon: item.icon?.icon || item.icon || 'tabler-circle',
          category,
        })
      }
      if (item.children)
        flattenItems(item.children, category)
    })
  }

  flattenItems(filteredNavItems.value)
  return items
})

const searchResults = computed(() => {
  if (!searchQuery.value)
    return []

  const query = searchQuery.value.toLowerCase().trim()
  return searchableItems.value
    .filter(item =>
      item.title.toLowerCase().includes(query)
      || item.category.toLowerCase().includes(query),
    )
    .slice(0, 8)
})

function handleSearchFocus() {
  showSearch.value = true
  showSearchResults.value = true
}

function handleSearchBlur() {
  setTimeout(() => {
    showSearch.value = false
    showSearchResults.value = false
  }, 200)
}

function navigateToResult(item: any) {
  const raw = item?.to ?? item?.href
  const url = typeof raw === 'string' ? raw : resolveRouteToPath(raw)
  toggleSidebarOverlay(false)
  if (url && url !== '/')
    router.visit(url, { preserveScroll: false })
  else
    router.visit('/dashboard', { preserveScroll: false })

  searchQuery.value = ''
  showSearchResults.value = false
}

/** تمرير منطقة المحتوى الرئيسية لأعلى بعد التنقل (ديسكتوب = .v3-main-frame؛ الموبايل نفس العنصر) ما لم يُطلب preserveScroll */
function scrollAppShellToTop() {
  const opts: ScrollToOptions = { top: 0, left: 0, behavior: 'auto' }
  const roots = document.querySelectorAll(
    '.v3-main-frame.layout-page-content, .v3-main-frame, main[role="main"], .app-overflow-guard',
  )
  roots.forEach((el) => {
    if (el instanceof HTMLElement)
      el.scrollTo(opts)
  })
  window.scrollTo(opts)
  document.documentElement.scrollTop = 0
  document.body.scrollTop = 0
}

let removeInertiaFinish: (() => void) | undefined
onMounted(() => {
  removeInertiaFinish = safeRouterOn('finish', (event) => {
    const visit = (event as CustomEvent<{ visit?: { preserveScroll?: boolean, prefetch?: boolean } }>).detail?.visit
    if (visit?.preserveScroll === true)
      return
    /* hover prefetch يُطلق finish بدون تنقل — كان يصفّر التمرير في .v3-main-frame */
    if (visit?.prefetch === true)
      return
    requestAnimationFrame(() => {
      requestAnimationFrame(scrollAppShellToTop)
    })
  })
})
onBeforeUnmount(() => {
  removeInertiaFinish?.()
})
</script>

<template>
  <div class="v3-enterprise-layout app-layout" dir="rtl">
    <div class="app-layout__sidebar-wrap app-shell-light-tokens">
      <Sidebar
        :nav-items="filteredNavItems"
        :is-overlay-nav-active="isSidebarOverlayOpen"
        :toggle-is-overlay-nav-active="toggleSidebarOverlay"
      />
    </div>
    <div
      class="app-layout__main app-layout__main--mobile-tab-bar"
      :class="{ 'drawer-open': isSidebarOverlayOpen }"
    >
      <div class="v3-master-navbar app-shell-light-tokens">
        <div class="header-left">
          <IconBtn
            class="app-layout__mobile-menu-btn"
            aria-label="فتح القائمة"
            @click="toggleSidebarOverlay(true)"
          >
            <VIcon icon="tabler-menu-2" />
          </IconBtn>

          <IconBtn
            class="app-layout__search-focus-btn"
            type="button"
            aria-label="البحث في القوائم"
            @click="focusCommandSearch"
          >
            <VIcon icon="tabler-search" />
          </IconBtn>
        </div>

        <div class="header-center">
          <div class="command-search" :class="{ focused: showSearch }">
            <VIcon icon="tabler-search" size="18" class="search-icon" />
            <input
              ref="searchInputRef"
              v-model="searchQuery"
              type="text"
              name="app-command-search"
              autocomplete="off"
              placeholder="ابحث في القوائم..."
              class="command-input"
              @focus="handleSearchFocus"
              @blur="handleSearchBlur"
            >

            <!-- Search Results Dropdown -->
            <Transition name="search-dropdown">
              <div v-if="showSearchResults && searchResults.length > 0" class="search-results">
                <div
                  v-for="result in searchResults"
                  :key="`${result.title}-${result.category}-${String(result.to || result.href || '')}`"
                  class="search-result-item"
                  role="button"
                  tabindex="0"
                  @mousedown.prevent
                  @click="navigateToResult(result)"
                  @keydown.enter.space.prevent="navigateToResult(result)"
                >
                  <VIcon :icon="result.icon" size="20" class="result-icon" />
                  <div class="result-content">
                    <div class="result-title">
                      {{ result.title }}
                    </div>
                    <div class="result-category">
                      {{ result.category }}
                    </div>
                  </div>
                  <VIcon icon="tabler-arrow-left" size="16" class="result-arrow" />
                </div>
              </div>
            </Transition>

            <!-- No Results -->
            <Transition name="search-dropdown">
              <div v-if="showSearchResults && searchQuery && searchResults.length === 0" class="search-no-results">
                <VIcon icon="tabler-search-off" size="32" class="no-results-icon" />
                <div class="no-results-text">
                  لا توجد نتائج
                </div>
              </div>
            </Transition>
          </div>
        </div>

        <div class="header-right">
          <div class="action-group">
            <div class="app-layout__navbar-theme-mobile">
              <NavbarThemeSwitcher />
            </div>
            <NotificationPanel />
            <div class="v3-divider navbar-divider" />
            <UserProfile />
          </div>
        </div>
      </div>

      <!-- موبايل: عند فتح السايدبار، نعطل التفاعل مع المحتوى والفوتر (inert) مع إبقاء شريط التنقل قابلاً للاستخدام -->
      <div
        class="app-layout__main-inert-when-drawer"
        :inert="isSidebarOverlayOpen ? true : undefined"
      >
        <div class="v3-main-frame layout-page-content app-overflow-guard" role="main">
          <!-- prepend-main: خارج غلاف الصفحة — نميز المحتوى بـ .inertia-page-root بدل :last-child (تعليقات Vue/Teleport قد تكسر :last-child) -->
          <slot name="prepend-main" />
          <div class="inertia-page-root">
            <slot />
          </div>
        </div>
        <footer class="app-layout__footer app-layout__footer--sticky-mobile">
          <Footer />
        </footer>
      </div>

      <div class="app-shell-light-tokens v3-bottom-nav-host">
        <MobileBottomNav
          v-show="!isSidebarOverlayOpen"
          :open-menu="() => toggleSidebarOverlay(true)"
        />
      </div>
    </div>
  </div>
</template>

<style lang="scss">
$layout-bp: 920px;

/* السايدبار دائماً على الحافة (يمين في RTL، يسار في LTR) — أبداً لا في المنتصف */
.app-layout {
  display: flex;
  flex-direction: row;
  justify-content: flex-start;
  align-items: stretch;
  min-height: 100vh;
  min-height: 100dvh;
  width: 100%;
  max-width: 100vw;
  overflow-x: hidden;
  box-sizing: border-box;
}

[dir="rtl"] .app-layout {
  flex-direction: row;
}

[dir="ltr"] .app-layout {
  flex-direction: row;
}

.app-layout__sidebar-wrap {
  flex-shrink: 0;
  min-width: 0;
  overflow: visible;
  @media (min-width: $layout-bp) {
    /* السايدبار position:fixed — نحجز عرضاً يطابق --app-sidebar-width (يُحدَّث من Sidebar.vue) */
    flex: 0 0 var(--app-sidebar-width, 260px) !important;
    width: var(--app-sidebar-width, 260px) !important;
    min-width: var(--app-sidebar-width, 260px) !important;
    max-width: var(--app-sidebar-width, 260px) !important;
    align-self: stretch;
  }
  @media (max-width: #{$layout-bp - 1}) {
    width: 0 !important;
    min-width: 0 !important;
    max-width: 0 !important;
    overflow: hidden;
  }
}

/* زر القائمة للموبايل — يظهر تحت 920px؛ الضغط يفتح السايدبار (drawer) */
.app-layout__mobile-menu-btn {
  display: none !important;
  flex-shrink: 0;
  min-width: 44px;
  min-height: 44px;
  margin-inline-end: 4px;
  touch-action: manipulation;
  -webkit-tap-highlight-color: transparent;
  @media (max-width: #{$layout-bp - 1}) {
    display: inline-flex !important;
  }
}

/* تركيز حقل البحث بنقرة واحدة (موبايل/تابلت تحت 920px) */
.app-layout__search-focus-btn {
  display: none !important;
  flex-shrink: 0;
  min-width: 44px;
  min-height: 44px;
  margin-inline-end: 2px;
  touch-action: manipulation;
  -webkit-tap-highlight-color: transparent;
  @media (max-width: #{$layout-bp - 1}) {
    display: inline-flex !important;
  }
}

/* تبديل الثيم في الهيدر للموبايل/التابلت فقط — السايدبار غالباً مغلق أو يعرض زر الإغلاق بدل الثيم */
.app-layout__navbar-theme-mobile {
  display: none;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  @media (max-width: #{$layout-bp - 1}) {
    display: flex;
  }
  :deep(.navbar-theme-switcher) {
    display: flex;
    align-items: center;
    justify-content: center;
  }
  :deep(button),
  :deep(.v-btn) {
    min-width: 44px !important;
    min-height: 44px !important;
    width: 44px !important;
    height: 44px !important;
    border-radius: 10px;
    border: 1px solid rgba(var(--v-theme-on-surface), 0.1);
    background: rgba(var(--v-theme-on-surface), 0.04);
  }
  :deep(.v-icon) {
    font-size: 22px !important;
    width: 22px !important;
    height: 22px !important;
  }
}
.app-layout__main {
  flex: 1 1 0%;
  min-width: 0;
  display: flex;
  flex-direction: column;
  min-height: 100dvh;
  width: 100%;
  max-width: 100%;
  overflow-x: hidden;
  transition: margin-inline-start 0.25s ease;

  /* تحت 920px: السايدبار overlay فقط — لا ندفع المحتوى لليمين حتى لا يظهر أي جزء منه */
  @media (max-width: #{$layout-bp - 1}) {
    &.drawer-open {
      /* لا margin: السايدبار يظهر فوق المحتوى (overlay) وليس بجانبه */
    }
  }
}

.app-layout__footer {
  flex-shrink: 0;
}

/* موبايل: فوتر الائتمان مثبت فوق شريط التنقل السفلي (لا يختفي مع السكرول) */
.app-layout__main--mobile-tab-bar {
  /* يُحجز مع padding-bottom لـ .v3-main-frame — رَقِّبه إذا تغيّر ارتفاع الفوتر */
  /* صف اعتماد ROOTK فوق شريط التبويب — يُراعى في padding المحتوى */
  /* Footer.vue: min-height 52px على العلامة التجارية — 48px كان يقصّ احتياطياً فيُرصّ المحتوى تحت الشريط المثبت */
  --app-mobile-sticky-footer-height: 56px;
}

/* يحافظ على عمود التمرير (main + footer) كما قبل إضافة الغلاف inert */
.app-layout__main-inert-when-drawer {
  flex: 1 1 auto;
  min-height: 0;
  min-width: 0;
  width: 100%;
  display: flex;
  flex-direction: column;
}

/* ديسكتوب: تمرير مستقل للمحتوى — السايدبار fixed لا يتحرك مع السكرول */
@media (min-width: $layout-bp) {
  .app-layout__main {
    max-height: 100vh;
    max-height: 100dvh;
    overflow: hidden;
  }
  /* عمود flex + ارتفاع يملأ العمود الأب حتى لا ينهار المحتوى الداخلي (.enterprise-dashboard) */
  .v3-enterprise-layout .v3-main-frame.layout-page-content {
    display: flex;
    flex-direction: column;
    flex: 1 1 auto;
    min-height: 0;
    height: 100%;
    max-height: 100%;
    overflow: auto;
    overflow-x: hidden;
    overscroll-behavior: contain;
    -webkit-overflow-scrolling: touch;
  }
}

.v3-enterprise-layout {
  background: rgb(var(--v-theme-surface)) !important;
  min-height: 100vh;
  min-height: 100dvh;

  /* ─── هيدر متجاوب: موبايل أولاً ثم تابلت وديسكتوب ─── */
  .v3-master-navbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    row-gap: 8px;
    padding: 10px 12px;
    padding-top: max(10px, env(safe-area-inset-top, 0px));
    min-height: 52px;
    height: auto;
    /* ألوان الهيدر: ‎@core/scss/base/_light.scss‎ + ‎_dark.scss‎ — لا تُفرض هنا لتجنب تعارض ترتيب حزم Vue */
    width: 100%;
    max-width: 100%;
    min-width: 0;
    box-sizing: border-box;
    overflow: visible;
    flex-shrink: 0;
  }

  /* 320px - أصغر شاشات */
  @media (max-width: 360px) {
    .v3-master-navbar {
      padding: 8px 10px;
      gap: 6px;
      row-gap: 6px;
      min-height: 48px;
    }
    .navbar-divider {
      margin-inline: 4px !important;
    }
  }

  /* 361–480px */
  @media (min-width: 361px) and (max-width: 480px) {
    .v3-master-navbar {
      padding: 10px 12px;
      gap: 8px;
      row-gap: 8px;
    }
    .navbar-divider {
      margin-inline: 6px !important;
    }
  }

  /* 481–599px */
  @media (min-width: 481px) and (max-width: 599px) {
    .v3-master-navbar {
      padding: 10px 14px;
      gap: 10px;
      row-gap: 10px;
    }
    .navbar-divider {
      margin-inline: 8px !important;
    }
  }

  /* 600–919px تابلت */
  @media (min-width: 600px) and (max-width: #{$layout-bp - 1}) {
    .v3-master-navbar {
      padding: 12px 16px;
      min-height: 56px;
      gap: 12px;
      row-gap: 10px;
    }
    .navbar-divider {
      margin-inline: 12px !important;
    }
  }

  /* 920px+ ديسكتوب */
  @media (min-width: $layout-bp) {
    .v3-master-navbar {
      padding: 0 24px;
      padding-top: max(0px, env(safe-area-inset-top, 0px));
      min-height: calc(64px + env(safe-area-inset-top, 0px));
      height: auto;
      gap: 16px;
      row-gap: 0;
      flex-wrap: nowrap;
    }
    .navbar-divider {
      margin-inline: 16px !important;
    }
  }

  /* تحت 920: ترتيب الصفوف — صف1: يسار + يمين، صف2: بحث بعرض كامل */
  @media (max-width: #{$layout-bp - 1}) {
    .header-left {
      order: 1;
      flex: 0 0 auto;
      min-width: 0;
      max-width: none;
      gap: 8px;
    }
    .header-right {
      order: 2;
      flex: 0 0 auto;
      min-width: 0;
    }
    .header-center {
      order: 3;
      flex: 1 1 100%;
      width: 100%;
      min-width: 0;
      max-width: 100%;
    }
  }

  /* أزرار القائمة/البحث السريع تظهر فقط تحت 920px؛ على الديسكتوب لا يوجد محتوى */
  .header-left {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
    flex-shrink: 0;

    @media (min-width: $layout-bp) {
      display: none !important;
    }
  }

    .header-center {
      min-width: 0;
      width: 100%;
      max-width: 100%;

      @media (max-width: #{$layout-bp - 1}) {
        flex: 1 1 100%;
        order: 3;
      }

      @media (min-width: $layout-bp) {
        flex: 1.5 1 auto;
        max-width: 420px;
        width: auto;
        order: unset;
      }

      .command-search {
        display: flex;
        align-items: center;
        background: rgba(var(--v-theme-on-surface), 0.04);
        border-radius: 10px;
        padding: 8px 12px;
        border: 1px solid rgba(var(--v-theme-on-surface), 0.1);
        transition: all 0.2s ease;
        position: relative;
        direction: rtl;
        min-width: 0;
        width: 100%;
        max-width: 100%;
        box-sizing: border-box;

        @media (min-width: 600px) {
          padding: 8px 14px;
          width: auto;
          min-width: 180px;
          max-width: none;
        }
        @media (min-width: $layout-bp) {
          min-width: 240px;
        }

        &:focus-within, &.focused {
          border-color: rgba(var(--v-theme-primary), 0.4);
          box-shadow: 0 0 0 2px rgba(var(--v-theme-primary), 0.1);
        }

        .search-icon {
          color: rgb(var(--v-theme-on-surface));
          opacity: 0.6;
          flex-shrink: 0;
        }

        .command-input {
          flex: 1;
          min-width: 0;
          border: none;
          background: transparent;
          margin-left: 8px;
          font-size: 0.8125rem;
          color: rgb(var(--v-theme-on-surface));
          text-align: right;
          &:focus { outline: none; }
          &::placeholder { color: rgba(var(--v-theme-on-surface), 0.5); }

          /* iOS: خط ≥16px يمنع التكبير التلقائي عند التركيز */
          @media (max-width: 599px) {
            font-size: 1rem;
          }

          @media (min-width: 600px) {
            margin-left: 10px;
            font-size: 0.875rem;
          }
        }

        // Search Results Dropdown
        .search-results {
          position: absolute;
          top: calc(100% + 8px);
          left: 0;
          right: 0;
          background: rgb(var(--v-theme-surface));
          border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
          border-radius: 12px;
          box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
          max-height: 400px;
          overflow-y: auto;
          z-index: 1000;
          padding: 8px;

          &::-webkit-scrollbar {
            width: 4px;
          }

          &::-webkit-scrollbar-thumb {
            background: rgba(var(--v-theme-on-surface), 0.2);
            border-radius: 2px;
          }

          .search-result-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
            direction: rtl;

            .result-icon {
              color: rgb(var(--v-theme-primary));
              flex-shrink: 0;
            }

            .result-content {
              flex: 1;
              min-width: 0;
              text-align: right;

              .result-title {
                font-size: 0.9rem;
                font-weight: 600;
                color: rgb(var(--v-theme-on-surface));
                margin-bottom: 2px;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
              }

              .result-category {
                font-size: 0.75rem;
                color: rgb(var(--v-theme-on-surface));
                opacity: 0.7;
              }
            }

            .result-arrow {
              color: rgb(var(--v-theme-on-surface));
              opacity: 0;
              flex-shrink: 0;
              transform: translateX(4px);
              transition: all 0.2s;
            }

            &:hover {
              background: rgba(var(--v-theme-primary), 0.08);

              .result-arrow {
                opacity: 1;
                transform: translateX(0);
              }
            }

            &:focus-visible {
              outline: none;
              background: rgba(var(--v-theme-primary), 0.1);
              box-shadow: 0 0 0 2px rgba(var(--v-theme-primary), 0.35);

              .result-arrow {
                opacity: 1;
                transform: translateX(0);
              }
            }
          }
        }

        .search-no-results {
          position: absolute;
          top: calc(100% + 8px);
          left: 0;
          right: 0;
          background: rgb(var(--v-theme-surface));
          border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
          border-radius: 12px;
          box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
          padding: 32px;
          text-align: center;
          z-index: 1000;

          .no-results-icon {
            color: rgb(var(--v-theme-on-surface));
            opacity: 0.5;
            margin-bottom: 12px;
          }

          .no-results-text {
            font-size: 0.875rem;
            color: rgb(var(--v-theme-on-surface));
            opacity: 0.8;
          }
        }
      }

      // Search Dropdown Animation
      .search-dropdown-enter-active,
      .search-dropdown-leave-active {
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
      }

      .search-dropdown-enter-from {
        opacity: 0;
        transform: translateY(-8px);
      }

      .search-dropdown-leave-to {
        opacity: 0;
        transform: translateY(-4px);
      }
    }

    .header-right {
      display: flex;
      justify-content: flex-end;
      min-width: 0;
      /* كان hidden فيقص قائمة الملف الشخصي المنسدلة (بدون VMenu/overlay) */
      overflow: visible;

      @media (max-width: #{$layout-bp - 1}) {
        flex: 0 0 auto;
        order: 2;
      }

      @media (min-width: $layout-bp) {
        flex: 0 1 auto;
        order: unset;
      }

      .action-group {
        display: flex;
        align-items: center;
        flex-wrap: nowrap;
        gap: 6px;
        min-width: 0;
        flex-shrink: 0;
        justify-content: flex-end;
      }

      .navbar-divider,
      .action-group .v3-divider {
        width: 1px;
        height: 22px;
        background: rgba(var(--v-theme-on-surface), 0.12);
        flex-shrink: 0;
        margin: 0;
      }

      @media (max-width: 599px) {
        .navbar-divider {
          display: none;
        }
        .action-group {
          gap: 6px;
        }
      }

      @media (min-width: 600px) {
        .action-group .v3-divider,
        .navbar-divider {
          height: 24px;
        }
        .action-group {
          gap: 10px;
        }
      }

      @media (min-width: $layout-bp) {
        .action-group .v3-divider,
        .navbar-divider {
          height: 28px;
        }
        .action-group {
          gap: 12px;
        }
      }
    }

  .v3-main-frame {
    --app-gutter-x: 12px;
    display: flex;
    flex-direction: column;
    padding: 12px;
    padding-inline: var(--app-gutter-x);
    min-height: calc(100dvh - 120px);
    background: var(--bg, rgb(var(--v-theme-background))) !important;
    color: var(--text, rgb(var(--v-theme-on-surface)));
    box-sizing: border-box;
    overflow-x: auto;
    overflow-y: auto;
    width: 100%;
    max-width: 100%;
  }

  @media (min-width: 360px) {
    .v3-main-frame {
      --app-gutter-x: 14px;
      padding-inline: 14px;
    }
  }
  @media (min-width: 600px) {
    .v3-main-frame {
      --app-gutter-x: 20px;
      padding-inline: 20px;
      min-height: calc(100dvh - 64px - 52px);
    }
  }
  @media (min-width: $layout-bp) {
    .v3-main-frame {
      --app-gutter-x: 24px;
      padding-inline: 24px;
    }
  }

  /* شريط تنقل سفلي + فوتر مثبت: مساحة تمرير كافية فوق الشريطين */
  .app-layout__main--mobile-tab-bar .v3-main-frame {
    @media (max-width: #{$layout-bp - 1}) {
      padding-bottom: calc(
        var(--app-mobile-bottom-nav-height, 60px) + var(--app-mobile-sticky-footer-height, 56px) +
          env(safe-area-inset-bottom, 0px) + 16px
      );
    }
  }

  .app-layout__main--mobile-tab-bar.drawer-open .v3-main-frame {
    @media (max-width: #{$layout-bp - 1}) {
      /* شريط التنقل مخفي عند فتح القائمة — يبقى فقط ارتفاع الفوتر المثبت */
      padding-bottom: calc(var(--app-mobile-sticky-footer-height, 56px) + env(safe-area-inset-bottom, 0px) + 16px);
    }
  }

  @media (max-width: #{$layout-bp - 1}) {
    .app-layout__footer--sticky-mobile {
      position: fixed;
      inset-inline: 0;
      /* مباشرة فوق شريط التبويب — نفس طبقة الكروم البصرية */
      z-index: 1001;
      width: 100%;
      max-width: 100%;
      margin: 0;
      padding: 0;
      pointer-events: none;
      bottom: calc(var(--app-mobile-bottom-nav-height, 60px) + env(safe-area-inset-bottom, 0px));
      box-sizing: border-box;
    }

    .app-layout__main.drawer-open .app-layout__footer--sticky-mobile {
      bottom: env(safe-area-inset-bottom, 0px);
    }

    .app-layout__footer--sticky-mobile :deep(.app-footer) {
      pointer-events: auto;
      margin: 0;
      border-top: 1px solid rgba(var(--v-theme-on-surface), 0.08);
      border-bottom: none;
      border-radius: 0;
      /* سطح صلب — لا يعتمد على متغير قد يكون شفافاً في سياقات أخرى */
      background-color: rgb(var(--v-theme-surface)) !important;
      background-image: none !important;
      backdrop-filter: none !important;
      -webkit-backdrop-filter: none !important;
      box-shadow: 0 -1px 0 rgba(0, 0, 0, 0.04);
    }

    html.v-theme--dark .app-layout__footer--sticky-mobile :deep(.app-footer),
    html[data-theme='dark'] .app-layout__footer--sticky-mobile :deep(.app-footer) {
      border-top-color: rgba(148, 163, 184, 0.14);
      box-shadow: 0 -1px 0 rgba(0, 0, 0, 0.35);
      background-color: rgb(var(--v-theme-surface)) !important;
      background-image: none !important;
      backdrop-filter: none !important;
      -webkit-backdrop-filter: none !important;
    }

    /* صف واحد: اعتماد ROOTK فقط — إخفاء حقوق النسخ دون إخفاء الرابط */
    .app-layout__footer--sticky-mobile :deep(.app-footer__copy-wrap) {
      display: none;
    }

    .app-layout__footer--sticky-mobile :deep(.app-footer__brand) {
      padding: 0;
      min-height: 0;
    }

    .app-layout__footer--sticky-mobile :deep(.app-footer__inner) {
      max-width: none;
      margin: 0;
      padding: 0;
      min-height: 0;
    }

    .app-layout__footer--sticky-mobile :deep(.app-footer__top) {
      justify-content: center;
      align-items: center;
      flex-wrap: nowrap;
      gap: 0;
      min-height: var(--app-mobile-sticky-footer-height, 52px);
      padding-block: 4px;
      padding-inline: 10px;
    }

    .app-layout__footer--sticky-mobile :deep(.app-footer__rootk-desktop) {
      display: none;
    }

    .app-layout__footer--sticky-mobile :deep(.app-footer__rootk-sticky) {
      display: inline-flex;
    }

    .app-layout__footer--sticky-mobile :deep(.app-footer__powered.app-footer__rootk) {
      width: 100%;
      max-width: 100%;
      justify-content: center;
      gap: 8px;
      padding: 10px 14px;
      min-height: 44px;
      box-sizing: border-box;
      opacity: 1;
      font-size: 0.8125rem;
      font-weight: 600;
      white-space: nowrap;
      border-radius: 10px;
      -webkit-tap-highlight-color: rgba(var(--v-theme-primary), 0.18);
      touch-action: manipulation;
    }

    .app-layout__footer--sticky-mobile :deep(.app-footer__rootk-icon--sticky) {
      width: 1.125rem;
      height: 1.125rem;
    }

    .app-layout__footer--sticky-mobile :deep(.app-footer__external-icon) {
      opacity: 0.62;
    }

    @media (max-width: 360px) {
      .app-layout__footer--sticky-mobile :deep(.app-footer__powered.app-footer__rootk) {
        font-size: 0.75rem;
        gap: 6px;
        padding: 8px 10px;
        min-height: 40px;
      }

      .app-layout__footer--sticky-mobile :deep(.app-footer__rootk-icon--sticky) {
        width: 1rem;
        height: 1rem;
      }
    }
  }

  /*
   * لا نعطي flex-grow لكل الأبناء — GlobalFormFeedback وغيرها تبقى بارتفاع المحتوى فقط.
   * لا نستخدم :last-child: تعليقات Vue (v-if) ووسوم Teleport قد تكون آخر عقدة في DOM
   * فيفقد .inertia-page-root الـ flex-grow وتظهر منطقة بيضاء على الإنتاج.
   */
  .v3-main-frame > *:not(.inertia-page-root) {
    flex: 0 0 auto;
    align-self: stretch;
    min-width: 0;
    max-width: 100%;
    box-sizing: border-box;
  }

  .v3-main-frame > .inertia-page-root {
    flex: 1 1 auto;
    align-self: stretch;
    min-width: 0;
    min-height: 0;
    max-width: 100%;
    box-sizing: border-box;
  }
}

// الشريط السفلي (موبايل): ‎styles.scss‎ + ‎--app-chrome-bg‎ — لا تكرار هنا

.v3-bottom-nav-host {
  flex-shrink: 0;
  min-height: 0;
}
</style>
