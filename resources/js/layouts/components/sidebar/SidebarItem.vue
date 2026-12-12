<script setup lang="ts">
import { computed, inject } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { SIDEBAR_ICON_SIZE, normalizeNavIcon } from '@/utils/nav-icon'

defineOptions({ name: 'SidebarItem' })

const props = withDefaults(
  defineProps<{
    title: string
    to: string
    icon?: string
    badge?: string
    /** اسم المجموعة — يظهر في نتائج البحث للتمييز بين العناوين المتشابهة */
    hint?: string
    visible?: boolean
    active?: boolean
  }>(),
  { visible: true, active: false },
)

const page = usePage()
const isLocalHost
  = typeof window !== 'undefined'
  && /^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i.test(window.location.host)
// Prefetch + إصدارات Inertia/Vite المتغيرة = طوابير 409 Conflict في الكونسول — عطّل في التطوير وعلى localhost بالكامل
const canPrefetch = computed(
  () =>
    !import.meta.env.DEV
    && !isLocalHost
    && !!(page.props as { auth?: { user?: unknown } }).auth?.user,
)

/** إغلاق الدرج عند النقر على رابط (لا نستخدم pointerdown هنا حتى لا يُغلق الدرج عند بدء سحب/تمرير القائمة باللمس على الرابط) */
const closeOverlay = inject<(() => void) | null>('sidebarCloseOverlay', null)

function onLinkClick() {
  closeOverlay?.()
}
</script>

<template>
  <li
    class="sidebar-item"
    :class="{
      'sidebar-item--icon-only': visible === false,
      'sidebar-item--active': active,
    }"
  >
    <!-- بدون VTooltip عند ظهور النصوص: يقلّل تأخير اللمس على الموبايل والدرج -->
    <VTooltip
      v-if="visible === false"
      location="end"
      :open-delay="280"
      :close-delay="0"
    >
      <template #activator="{ props: tooltipProps }">
        <Link
          :href="to"
          class="sidebar-item__link"
          :title="title"
          :prefetch="canPrefetch"
          :aria-current="active ? 'page' : undefined"
          v-bind="tooltipProps"
          @click="onLinkClick"
        >
          <span class="sidebar-item__icon-slot">
            <VIcon
              v-if="icon"
              :icon="normalizeNavIcon(icon)"
              class="sidebar-item__icon"
              :size="SIDEBAR_ICON_SIZE"
            />
          </span>
          <span v-show="visible" class="sidebar-item__label">{{ title }}</span>
          <span
            v-if="badge && visible"
            class="sidebar-item__badge"
          >
            {{ badge }}
          </span>
        </Link>
      </template>
      <span>{{ title }}</span>
    </VTooltip>
    <Link
      v-else
      :href="to"
      class="sidebar-item__link"
      :title="title"
      :prefetch="canPrefetch"
      :aria-current="active ? 'page' : undefined"
      @click="onLinkClick"
    >
      <span class="sidebar-item__icon-slot">
        <VIcon
          v-if="icon"
          :icon="normalizeNavIcon(icon)"
          class="sidebar-item__icon"
          :size="SIDEBAR_ICON_SIZE"
        />
      </span>
      <span class="sidebar-item__label">
        {{ title }}
        <small v-if="hint" class="sidebar-item__hint">{{ hint }}</small>
      </span>
      <span
        v-if="badge"
        class="sidebar-item__badge"
      >
        {{ badge }}
      </span>
    </Link>
  </li>
</template>

<style scoped lang="scss">
.sidebar-item {
  list-style: none;
  display: block;
  width: 100%;
  min-width: 0;
}

.sidebar-item__link {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  min-height: 38px;
  padding: 8px 10px;
  border-radius: 10px;
  box-sizing: border-box;
  position: relative;
  color: var(--sb-muted);
  font-size: 13px;
  font-weight: 500;
  line-height: 1.35;
  text-decoration: none;
  text-align: start;
  user-select: none;
  -webkit-tap-highlight-color: transparent;
  transition: background 0.2s ease, color 0.2s ease, box-shadow 0.2s ease;

  &:hover {
    background: var(--sb-surface-hover);
    color: var(--sb-fg);
    box-shadow: inset 0 0 0 1px rgba(244, 247, 251, 0.05);
  }

  &:focus-visible {
    outline: 2px solid var(--sb-accent);
    outline-offset: 2px;
  }
}

.sidebar-item--active .sidebar-item__link,
.sidebar-item--active .sidebar-item__link:hover {
  background: color-mix(in srgb, var(--sb-accent) 16%, transparent);
  box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--sb-accent) 48%, transparent), inset 0 1px 0 rgba(244, 247, 251, 0.06);
  color: var(--sb-fg);
  font-weight: 600;

  &::before {
    content: '';
    position: absolute;
    inset-inline-start: 1px;
    top: 18%;
    bottom: 18%;
    width: 2.5px;
    border-radius: 999px;
    background: var(--sb-accent);
  }
}

.sidebar-item--icon-only .sidebar-item__link {
  justify-content: center;
  min-height: 42px;
}

.sidebar-item__icon-slot {
  display: inline-flex;
  flex-shrink: 0;
}

.sidebar-item__label {
  flex: 1;
  min-width: 0;
  overflow-wrap: break-word;
}

.sidebar-item__hint {
  display: block;
  font-size: 11px;
  font-weight: 400;
  opacity: 0.75;
}

.sidebar-item__badge {
  flex-shrink: 0;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: 999px;
  background: var(--sb-accent);
  color: var(--sb-bg);
  font-size: 10px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
</style>
