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
      <span class="sidebar-item__label">{{ title }}</span>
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
  margin: 0 0 2px;
  display: block;
  width: 100%;
  min-width: 0;

  &--icon-only .sidebar-item__link {
    justify-content: center;
    padding-inline: 12px;
    min-height: 48px;
  }

  &--icon-only .sidebar-item__icon-slot {
    margin: 0;
  }

  &--active .sidebar-item__link {
    background: rgb(var(--v-theme-primary));
    color: rgb(var(--v-theme-on-primary));
    font-weight: 600;

    .sidebar-item__icon-slot {
      background: rgba(var(--v-theme-on-primary), 0.2);
      color: rgb(var(--v-theme-on-primary));
    }

    .sidebar-item__icon,
    .sidebar-item__icon i,
    .sidebar-item__icon .v-icon {
      color: rgb(var(--v-theme-on-primary)) !important;
    }

    .sidebar-item__badge {
      background: rgba(var(--v-theme-on-primary), 0.3);
      color: rgb(var(--v-theme-on-primary));
    }

    &::before {
      background: rgb(var(--v-theme-on-primary));
      opacity: 1;
    }
  }
}

.sidebar-item__link {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 44px;
  padding: 10px 14px;
  border-radius: 12px;
  color: rgb(var(--v-theme-on-surface));
  text-decoration: none;
  font-size: 0.875rem;
  font-weight: 500;
  line-height: 1.4;
  transition: background 0.2s ease, color 0.2s ease;
  position: relative;
  text-align: start;
  width: 100%;
  box-sizing: border-box;
  border: none;
  cursor: pointer;
  -webkit-tap-highlight-color: transparent;
  user-select: none;

  &::before {
    content: '';
    position: absolute;
    inset-inline-start: 0;
    top: 50%;
    transform: translateY(-50%);
    width: 4px;
    height: 28px;
    background: rgb(var(--v-theme-secondary));
    border-radius: 0 4px 4px 0;
    opacity: 0;
    transition: opacity 0.22s ease, height 0.2s ease;
  }
  [dir='rtl'] &::before {
    border-radius: 4px 0 0 4px;
  }

  &:hover {
    background: rgba(var(--v-theme-on-surface), 0.06);
    color: rgb(var(--v-theme-on-surface));

    .sidebar-item__icon-slot {
      background: rgba(var(--v-theme-on-surface), 0.1);
      color: rgb(var(--v-theme-on-surface));
    }
  }

  &:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: 2px;
  }
}

.sidebar-item__icon-slot {
  width: 40px;
  height: 40px;
  min-width: 40px;
  min-height: 40px;
  border-radius: 10px;
  background: rgba(var(--v-theme-on-surface), 0.06);
  color: rgb(var(--v-theme-on-surface));
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  transition: background 0.2s ease, color 0.2s ease;
}

.sidebar-item__icon {
  flex-shrink: 0;
  opacity: 1;
  transition: color 0.18s;
}

.sidebar-item__label {
  flex: 1;
  min-width: 0;
  white-space: normal;
  overflow-wrap: break-word;
  word-break: break-word;
  line-height: 1.35;
}

.sidebar-item__badge {
  flex-shrink: 0;
  min-width: 20px;
  height: 20px;
  padding: 0 6px;
  border-radius: 10px;
  background: rgb(var(--v-theme-secondary));
  color: rgb(var(--v-theme-on-secondary));
  font-size: 0.6875rem;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
</style>
