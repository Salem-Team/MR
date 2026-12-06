<script setup lang="ts">
import type { Ref } from 'vue'
import { computed, inject, ref } from 'vue'
import SidebarItem from './SidebarItem.vue'
import { SIDEBAR_ICON_SIZE, normalizeNavIcon } from '@/utils/nav-icon'

defineOptions({ name: 'SidebarDropdown' })

const props = withDefaults(
  defineProps<{
    title: string
    icon?: string
    children: SidebarDropdownChild[]
    visible?: boolean
    hasActiveChild?: boolean
  }>(),
  { visible: true, hasActiveChild: false },
)

export interface SidebarDropdownChild {
  title: string
  to?: string
  href?: string | { path?: string }
  icon?: { icon: string } | string
  /** عنوان فرعي داخل القائمة (بدون رابط) — يُعرض فقط إذا وُجدت روابط تحته بعد الفلترة */
  isSection?: boolean
}

type PanelRow =
  | { type: 'section'; title: string }
  | { type: 'link'; title: string; to: string; icon: string }

const openKeyRef = inject<Ref<string | null>>('sidebarOpenKey', () => ref(null))
const setOpenKeyFn = inject<(key: string | null) => void>('sidebarSetOpenKey', () => () => {})
const isActiveUrl = inject<(url: string) => boolean>('sidebarIsActive', () => () => false)
/** موبايل: فتح الدرج يوسّع كل المجموعات (نقرة واحدة لأي رابط) */
const mobileExpandAllRef = inject<Ref<boolean>>('sidebarMobileExpandAll', ref(false))

const isOpen = computed(() => mobileExpandAllRef.value === true || openKeyRef.value === props.title)

function toggle() {
  setOpenKeyFn(isOpen.value ? null : props.title)
}

function getItemUrl(item: SidebarDropdownChild): string | null {
  const raw = item?.to ?? item?.href
  if (typeof raw === 'string') {
    const path = raw.trim()
    if (!path || path === '/')
      return '/dashboard'
    return path.startsWith('/') ? path : `/${path}`
  }
  if (raw && typeof raw === 'object' && 'path' in raw && typeof (raw as { path: string }).path === 'string')
    return (raw as { path: string }).path.startsWith('/') ? (raw as { path: string }).path : `/${(raw as { path: string }).path}`
  return null
}

function getItemIcon(item: SidebarDropdownChild): string {
  const icon = item?.icon
  if (!icon)
    return 'tabler-point'
  if (typeof icon === 'object' && icon && 'icon' in icon)
    return (icon as { icon: string }).icon
  if (typeof icon === 'string')
    return icon
  return 'tabler-point'
}

/** تجميع بصري: قسم ← روابطه؛ إسقاط أقسام فارغة (صلاحيات / بيانات) */
const panelRows = computed((): PanelRow[] => {
  const raw = props.children || []
  const blocks: Array<{ sectionTitle?: string; links: Array<{ title: string; to: string; icon: string }> }> = []
  let cur: { sectionTitle?: string; links: Array<{ title: string; to: string; icon: string }> } | null = null

  for (const item of raw) {
    if (item.isSection) {
      if (cur && cur.links.length)
        blocks.push(cur)
      cur = { sectionTitle: item.title || '', links: [] }
      continue
    }
    const url = getItemUrl(item)
    if (!url)
      continue
    if (!cur)
      cur = { links: [] }
    cur.links.push({ title: item.title, to: url, icon: getItemIcon(item) })
  }
  if (cur && cur.links.length)
    blocks.push(cur)

  const out: PanelRow[] = []
  for (const b of blocks) {
    if (b.sectionTitle)
      out.push({ type: 'section', title: b.sectionTitle })
    for (const l of b.links) out.push({ type: 'link', ...l })
  }
  return out
})
</script>

<template>
  <li
    class="sidebar-dropdown"
    :class="{
      'sidebar-dropdown--open': isOpen,
      'sidebar-dropdown--child-active': hasActiveChild,
      'sidebar-dropdown--icon-only': visible === false,
    }"
  >
    <VTooltip
      v-if="visible === false"
      location="end"
      :open-delay="280"
      :close-delay="0"
    >
      <template #activator="{ props: tooltipProps }">
        <button
          type="button"
          class="sidebar-dropdown__trigger"
          :aria-expanded="isOpen"
          v-bind="tooltipProps"
          @click="toggle"
        >
          <span class="sidebar-dropdown__icon-slot">
            <VIcon
              v-if="icon"
              :icon="normalizeNavIcon(icon)"
              class="sidebar-dropdown__icon"
              :size="SIDEBAR_ICON_SIZE"
            />
          </span>
          <span v-show="visible" class="sidebar-dropdown__label">{{ title }}</span>
          <span v-show="visible" class="sidebar-dropdown__arrow-slot">
            <VIcon
              :icon="isOpen ? 'tabler-chevron-down' : 'tabler-chevron-left'"
              class="sidebar-dropdown__arrow"
              size="18"
            />
          </span>
        </button>
      </template>
      <span>{{ title }}</span>
    </VTooltip>
    <button
      v-else
      type="button"
      class="sidebar-dropdown__trigger"
      :aria-expanded="isOpen"
      @click="toggle"
    >
      <span class="sidebar-dropdown__icon-slot">
        <VIcon
          v-if="icon"
          :icon="normalizeNavIcon(icon)"
          class="sidebar-dropdown__icon"
          :size="SIDEBAR_ICON_SIZE"
        />
      </span>
      <span class="sidebar-dropdown__label">{{ title }}</span>
      <span class="sidebar-dropdown__arrow-slot">
        <VIcon
          :icon="isOpen ? 'tabler-chevron-down' : 'tabler-chevron-left'"
          class="sidebar-dropdown__arrow"
          size="18"
        />
      </span>
    </button>

    <!-- CSS-only expand/collapse: no Vue Transition to avoid "child" / single-root issues -->
    <div
      class="sidebar-dropdown__panel"
      :class="{ 'sidebar-dropdown__panel--open': isOpen && visible }"
      :aria-hidden="!(isOpen && visible)"
    >
      <ul class="sidebar-dropdown__list">
        <template v-for="(row, idx) in panelRows" :key="row.type === 'section' ? `sec-${row.title}-${idx}` : `lnk-${row.to}-${idx}`">
          <li
            v-if="row.type === 'section'"
            class="sidebar-dropdown__section"
            role="presentation"
          >
            <span class="sidebar-dropdown__section-text">{{ row.title }}</span>
          </li>
          <SidebarItem
            v-else
            :title="row.title"
            :to="row.to"
            :icon="row.icon"
            :visible="visible"
            :active="isActiveUrl(row.to)"
          />
        </template>
      </ul>
    </div>
  </li>
</template>

<style scoped lang="scss">
.sidebar-dropdown {
  list-style: none;
  margin: 0 0 4px;

  &--icon-only {
    .sidebar-dropdown__trigger {
      justify-content: center;
      padding-inline: 12px;
      min-height: 48px;
    }
    .sidebar-dropdown__icon-slot {
      margin: 0;
    }
    .sidebar-dropdown__panel {
      display: none;
    }
  }

  /* تمييز خفيف للمجموعة التي فيها الصفحة الحالية — التمييز القوي يبقى على الرابط الفرعي فقط */
  &--child-active .sidebar-dropdown__trigger {
    color: rgb(var(--v-theme-on-surface));
    font-weight: 600;
    .sidebar-dropdown__icon-slot {
      background: rgba(var(--v-theme-primary), 0.08);
      color: rgb(var(--v-theme-primary));
    }
    .sidebar-dropdown__icon {
      color: rgb(var(--v-theme-primary));
    }
    &::before {
      opacity: 0.45;
      background: rgb(var(--v-theme-primary));
    }
  }

  &--open .sidebar-dropdown__trigger .sidebar-dropdown__arrow {
    transform: rotate(0deg);
  }
}

.sidebar-dropdown__trigger {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  width: 100%;
  min-height: 44px;
  padding: 10px 14px;
  border-radius: 12px;
  border: none;
  background: transparent;
  color: rgb(var(--v-theme-on-surface));
  font-size: 0.875rem;
  font-weight: 500;
  line-height: 1.4;
  cursor: pointer;
  text-align: start;
  transition: background 0.2s ease, color 0.2s ease;
  position: relative;

  &::before {
    content: '';
    position: absolute;
    inset-inline-start: 0;
    top: 50%;
    transform: translateY(-50%);
    width: 3px;
    height: 24px;
    background: rgb(var(--v-theme-secondary));
    border-radius: 0 3px 3px 0;
    opacity: 0;
    transition: opacity 0.2s ease;
  }
  [dir='rtl'] &::before {
    border-radius: 3px 0 0 3px;
  }

  &:hover {
    background: rgba(var(--v-theme-on-surface), 0.06);
    color: rgb(var(--v-theme-on-surface));
    .sidebar-dropdown__icon-slot {
      background: rgba(var(--v-theme-on-surface), 0.1);
      color: rgb(var(--v-theme-on-surface));
    }
  }

  &:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: 2px;
  }

  &:active {
    background: rgba(var(--v-theme-on-surface), 0.08);
  }
}

.sidebar-dropdown__icon-slot {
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
  transition: background 0.18s ease, color 0.18s ease;
}

.sidebar-dropdown__icon {
  flex-shrink: 0;
  opacity: 1;
  transition: color 0.18s;
}

.sidebar-dropdown__label {
  flex: 1;
  min-width: 0;
  white-space: normal;
  overflow-wrap: break-word;
  word-break: break-word;
  line-height: 1.35;
}

.sidebar-dropdown__arrow-slot {
  width: 28px;
  height: 28px;
  min-width: 28px;
  min-height: 28px;
  border-radius: 8px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  color: rgba(var(--v-theme-on-surface), 0.65);
  transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1), color 0.18s;
}

.sidebar-dropdown__arrow {
  flex-shrink: 0;

  [dir='rtl'] & {
    transform: rotate(180deg);
  }
}

/* CSS-only expand/collapse — no Vue Transition */
.sidebar-dropdown__panel {
  overflow: hidden;
  max-height: 0;
  opacity: 0;
  transition: max-height 0.35s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.2s ease;

  &--open {
    max-height: 70vh;
    opacity: 1;
    overflow: visible;
  }
}

.sidebar-dropdown__section {
  list-style: none;
  margin: 10px 0 6px;
  padding: 0 4px 0 0;
  &:first-child {
    margin-top: 2px;
  }
}

.sidebar-dropdown__section-text {
  display: block;
  font-size: 0.75rem;
  font-weight: 700;
  color: rgba(var(--v-theme-on-surface), 0.5);
  line-height: 1.35;
  padding-inline-end: 4px;
  font-family: var(--ds-font-arabic, 'Cairo', sans-serif);
}

.sidebar-dropdown__list {
  padding: 10px 0 14px;
  padding-inline-start: 16px;
  margin-inline-start: 14px;
  border-inline-start: 2px solid rgba(var(--v-theme-primary), 0.2);
  list-style: none;
  margin: 8px 0 0 0;
  max-height: 65vh;
  overflow-y: auto;
  overflow-x: hidden;
  scroll-behavior: smooth;
  -webkit-overflow-scrolling: touch;
  &::-webkit-scrollbar {
    width: 4px;
  }
  &::-webkit-scrollbar-thumb {
    background: rgba(var(--v-theme-on-surface), 0.12);
    border-radius: 2px;
  }
  &::-webkit-scrollbar-thumb:hover {
    background: rgba(var(--v-theme-on-surface), 0.2);
  }
}
</style>
