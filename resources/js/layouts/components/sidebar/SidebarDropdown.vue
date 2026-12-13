<script setup lang="ts">
import type { Ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { computed, inject, ref } from 'vue'
import SidebarItem from './SidebarItem.vue'
import { SIDEBAR_ICON_SIZE, normalizeNavIcon } from '@/utils/nav-icon'

defineOptions({ name: 'SidebarDropdown' })

const props = withDefaults(
  defineProps<{
    title: string
    icon?: string
    /** صفحة تُفتح عند فتح المجموعة (تُتجاهل إن لم تكن ضمن الروابط المسموحة للمستخدم) */
    to?: string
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
  const target = props.to && panelRows.value.some(r => r.type === 'link' && r.to === props.to) ? props.to : null
  const go = Boolean(target) && !isActiveUrl(target!)
  // الضغط على الموديول من صفحة داخلية يفتح النظرة العامة ولا يطوي المجموعة
  setOpenKeyFn(go || !isOpen.value ? props.title : null)
  if (go)
    router.visit(target!)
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
              icon="tabler-chevron-down"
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
          icon="tabler-chevron-down"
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
      <div class="sidebar-dropdown__clip">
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
    </div>
  </li>
</template>

<style scoped lang="scss">
.sidebar-dropdown {
  list-style: none;
}

.sidebar-dropdown__trigger {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  min-height: 38px;
  padding: 8px 10px;
  border: none;
  border-radius: 10px;
  background: transparent;
  color: var(--sb-muted);
  font-size: 13px;
  font-weight: 500;
  line-height: 1.35;
  text-align: start;
  cursor: pointer;
  transition: background 0.2s ease, color 0.2s ease;

  &:hover {
    background: var(--sb-surface-hover);
    color: var(--sb-fg);
  }

  &:focus-visible {
    outline: 2px solid var(--sb-accent);
    outline-offset: 2px;
  }
}

.sidebar-dropdown--child-active .sidebar-dropdown__trigger {
  color: var(--sb-fg);
  font-weight: 600;
}

.sidebar-dropdown--icon-only.sidebar-dropdown--child-active .sidebar-dropdown__trigger {
  background: color-mix(in srgb, var(--sb-accent) 16%, transparent);
  color: var(--sb-accent);
}

.sidebar-dropdown--icon-only {
  .sidebar-dropdown__trigger {
    justify-content: center;
    min-height: 42px;
  }

  .sidebar-dropdown__panel {
    display: none;
  }
}

.sidebar-dropdown__icon-slot {
  display: inline-flex;
  flex-shrink: 0;
}

.sidebar-dropdown__label {
  flex: 1;
  min-width: 0;
  overflow-wrap: break-word;
}

.sidebar-dropdown__arrow-slot {
  display: inline-flex;
  flex-shrink: 0;
  opacity: 0.7;
}

.sidebar-dropdown__arrow {
  transition: transform 0.2s ease;

  .sidebar-dropdown--open & {
    transform: rotate(180deg);
  }
}

/* CSS-only expand/collapse — no Vue Transition */
.sidebar-dropdown__panel {
  display: grid;
  grid-template-rows: 0fr;
  opacity: 0;
  visibility: hidden;
  transition: grid-template-rows 0.25s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.2s ease, visibility 0.25s;

  &--open {
    grid-template-rows: 1fr;
    opacity: 1;
    visibility: visible;
  }
}

.sidebar-dropdown__clip {
  min-height: 0;
  overflow: hidden;
}

.sidebar-dropdown__list {
  list-style: none;
  margin: 2px 0 4px;
  margin-inline-start: 18px;
  padding: 2px 0;
  padding-inline-start: 8px;
  border-inline-start: 1px solid var(--sb-border);
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.sidebar-dropdown__section {
  list-style: none;
  margin: 8px 0 2px;
  padding: 0 8px;
}

.sidebar-dropdown__section-text {
  display: block;
  font-size: 11px;
  font-weight: 700;
  color: var(--sb-group);
}
</style>
