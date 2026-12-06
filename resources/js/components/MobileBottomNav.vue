<script setup lang="ts">
import { computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import {
  type MobileBottomNavEntry,
  isMenuEntry,
  normalizeBottomNavPath,
  pickWinnerBottomNavTo,
  useMobileBottomNavItems,
} from '@/composables/useMobileBottomNavItems'
import { useCurrentUrl } from '@/composables/useCurrentUrl'

const props = defineProps<{
  openMenu: () => void
}>()

const { entries } = useMobileBottomNavItems()
const page = usePage()
const { currentPath } = useCurrentUrl()

/** مسار من Inertia (متفاعل مع الزيارات) — لا يعتمد على window فقط */
const resolvedNavPath = computed(() => {
  const u = (page as { url?: string }).url
  if (typeof u === 'string' && u.length > 0) {
    const p = u.split('?')[0]?.trim() || '/'
    return p.startsWith('/') ? p : `/${p}`
  }
  return currentPath.value || '/'
})

function onTap(item: MobileBottomNavEntry) {
  if (isMenuItem(item))
    props.openMenu()
}

function isMenuItem(item: MobileBottomNavEntry) {
  return isMenuEntry(item)
}

const winnerBottomTo = computed(() => {
  const list = entries.value.filter(e => !isMenuEntry(e))
  return pickWinnerBottomNavTo(resolvedNavPath.value, list)
})

function active(item: MobileBottomNavEntry): boolean {
  if (isMenuItem(item))
    return false
  const w = winnerBottomTo.value
  if (w == null)
    return false
  return normalizeBottomNavPath(item.to) === normalizeBottomNavPath(w)
}
</script>

<template>
  <nav
    class="mobile-bottom-nav"
    aria-label="التنقل السريع"
    dir="rtl"
  >
    <template v-for="item in entries" :key="item.id">
      <Link
        v-if="!isMenuItem(item)"
        :href="item.to"
        :prefetch="false"
        class="mobile-bottom-nav__item"
        :class="{ 'mobile-bottom-nav__item--active': active(item) }"
        :aria-current="active(item) ? 'page' : undefined"
      >
        <span class="mobile-bottom-nav__icon-wrap">
          <VIcon :icon="item.icon" size="22" />
        </span>
        <span class="mobile-bottom-nav__label">{{ item.label }}</span>
      </Link>
      <button
        v-else
        type="button"
        class="mobile-bottom-nav__item"
        @click="onTap(item)"
      >
        <span class="mobile-bottom-nav__icon-wrap">
          <VIcon :icon="item.icon" size="22" />
        </span>
        <span class="mobile-bottom-nav__label">{{ item.label }}</span>
      </button>
    </template>
  </nav>
</template>

<style scoped lang="scss">
$nav-bp: 920px;

.mobile-bottom-nav {
  display: none;
  position: fixed;
  inset-inline: 0;
  inset-block-end: 0;
  /* تحت درج السايدبار (1030/1031) وفوق محتوى الصفحة العادي */
  z-index: 1002;
  min-height: calc(var(--app-mobile-bottom-nav-height, 60px) + env(safe-area-inset-bottom, 0px));
  padding-block-end: env(safe-area-inset-bottom, 0px);
  padding-inline: 6px;
  box-sizing: border-box;
  align-items: stretch;
  justify-content: space-around;
  gap: 2px;
  background: var(--app-chrome-bg, rgb(var(--v-theme-surface)));
  border-block-start: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  box-shadow: 0 -4px 24px rgba(0, 0, 0, 0.06);

  @media (max-width: #{$nav-bp - 1}) {
    display: flex;
  }
}

.mobile-bottom-nav__item {
  flex: 1 1 0;
  min-width: 0;
  max-width: 88px;
  min-height: 48px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 2px;
  padding: 8px 4px;
  margin-block: 2px;
  border: none;
  border-radius: 10px;
  background: transparent;
  color: rgba(var(--v-theme-on-surface), 0.55);
  text-decoration: none;
  font: inherit;
  cursor: pointer;
  transition:
    color 0.22s var(--ds-ease-standard, cubic-bezier(0.4, 0, 0.2, 1)),
    background 0.22s var(--ds-ease-standard, cubic-bezier(0.4, 0, 0.2, 1)),
    box-shadow 0.22s var(--ds-ease-standard, cubic-bezier(0.4, 0, 0.2, 1)),
    transform 0.2s var(--ds-ease-out-expo, cubic-bezier(0.16, 1, 0.3, 1));
  -webkit-tap-highlight-color: transparent;
  touch-action: manipulation;

  &:active {
    transform: scale(0.96);
  }

  &:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: 2px;
  }

  @media (prefers-reduced-motion: reduce) {
    &:active {
      transform: none;
    }
  }

  &--active {
    color: rgb(var(--v-theme-primary));
    background: rgba(var(--v-theme-primary), 0.08);
    font-weight: 600;
  }
}

.mobile-bottom-nav__icon-wrap {
  display: flex;
  align-items: center;
  justify-content: center;
  line-height: 0;
}

.mobile-bottom-nav__label {
  font-size: 0.65rem;
  line-height: 1.15;
  text-align: center;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  max-width: 100%;
}

@media (max-width: 360px) {
  .mobile-bottom-nav__label {
    font-size: 0.6rem;
  }
}
</style>
