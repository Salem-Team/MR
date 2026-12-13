<script setup lang="ts">
/** تنقل الموبايل (بديل السايدبار تحت 920px): شريط سفلي + قائمة «المزيد» — نفس مبدأ ROOTK CRM */
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { useEventListener, useMediaQuery } from '@vueuse/core'
import navItems from '@/navigation/vertical'
import { type NavItemWithPermission, useFilteredNavItems } from '@/composables/useFilteredNavItems'
import { usePermission } from '@/composables/usePermission'
import { useBranding } from '@/composables/useBranding'
import { resolveRouteToPath } from '@/routes/app-paths'
import { normalizeNavIcon } from '@/utils/nav-icon'

interface Tile {
  key: string
  title: string
  icon: string
  accent: string
  to?: string
  children: Tile[]
}

const ACCENTS = ['primary', 'info', 'success', 'warning', 'error', 'secondary']

const page = usePage()
const { hasPermission } = usePermission()
const { displayName, logoUrl, releaseVersion } = useBranding()
const filtered = useFilteredNavItems(navItems as any)
const isMobile = useMediaQuery('(max-width: 919px)')

function toPath(item: NavItemWithPermission): string | undefined {
  const raw = item.to ?? item.href

  return !raw || typeof raw === 'string' ? raw : resolveRouteToPath(raw as any)
}

function tile(item: NavItemWithPermission, accent: string, parent = ''): Tile {
  const children = (item.children ?? [])
    .filter(child => !child.isSection && toPath(child))
    .map(child => tile(child, accent, item.title))
  const to = toPath(item)

  return {
    key: `${parent}/${item.title}`,
    title: item.title!,
    icon: normalizeNavIcon(item.icon),
    accent,
    // صفحة الموديول تُتجاهل إن لم تكن ضمن الروابط المسموحة للمستخدم
    to: children.length && !children.some(c => c.to === to) ? undefined : to,
    children,
  }
}

/** نفس قائمة السايدبار (ونفس الصلاحيات) */
const modules = computed(() =>
  (filtered.value as NavItemWithPermission[])
    .filter(item => !item.heading)
    .map((item, i) => tile(item, ACCENTS[i % ACCENTS.length]!))
    .filter(t => t.to || t.children.length))

const links = computed(() => modules.value.flatMap(m => (m.children.length ? m.children : [m])).map(t => t.to!))

const path = computed(() => page.url.split('?')[0] || '/')

/** رابط واحد نشط: تطابق كامل مع الـ query ثم أطول مسار */
const activeTo = computed(() => {
  const bare = (to: string) => to.split('?')[0]!

  return links.value.find(to => to === page.url)
    ?? links.value
      .filter(to => path.value === bare(to) || path.value.startsWith(`${bare(to)}/`))
      .sort((a, b) => bare(b).length - bare(a).length)[0]
})

const under = (prefix: string) => path.value === prefix || path.value.startsWith(`${prefix}/`)

const homeTo = computed(() => {
  const preferred = (page.props as any).auth?.user?.default_home_path || '/dashboard'

  return [preferred, '/dashboard'].find(to => links.value.includes(to))
})

const unread = computed(() => Number((page.props as any).notifications?.unread_count ?? 0))

const barItems = computed(() => {
  const start = [
    homeTo.value && { to: homeTo.value, label: 'الرئيسية', icon: 'tabler-smart-home', active: activeTo.value === homeTo.value, badge: 0 },
    links.value.includes('/leads') && { to: '/leads', label: 'العملاء', icon: 'tabler-users', active: under('/leads'), badge: 0 },
  ].filter(Boolean)

  const end = [
    { to: '/notifications/history', label: 'التنبيهات', icon: 'tabler-bell', active: under('/notifications'), badge: unread.value },
    { to: '/pages/user-profile/overview', label: 'حسابي', icon: 'tabler-user', active: under('/pages/user-profile'), badge: 0 },
  ]

  return { start: start as typeof end, end }
})

const showAdd = computed(() => under('/leads') && hasPermission('clients.create'))

/** صفحة العملاء تفتح حوار الإضافة عند ?new=1 — نُبقي الفلاتر الحالية */
const addHref = computed(() => {
  const query = new URLSearchParams(path.value === '/leads' ? page.url.split('?')[1] : '')

  query.set('new', '1')

  return `/leads?${query}`
})

// ─── قائمة «المزيد» ────────────────────────────────────────────────
// shortcut: زر رجوع المتصفح لا يغلق القائمة (يتعارض مع history الخاص بـ Inertia)، يُضاف إن طُلب
const open = ref(false)
const drillKey = ref<string | null>(null)
const closeBtn = ref<HTMLButtonElement | null>(null)
const body = ref<HTMLElement | null>(null)

const drilled = computed(() => modules.value.find(m => m.key === drillKey.value))
const tiles = computed(() => (drilled.value ? [drilled.value, ...drilled.value.children] : modules.value))

function isTileActive(t: Tile) {
  return t.children.length
    ? t.children.some(c => c.to === activeTo.value)
    : t.to === activeTo.value
}

/** موديول بلا صفحة رئيسية يعرض صفحاته، وزر رأس القائمة المفتوحة يغلقها */
function drills(t: Tile) {
  return t.children.length > 0 && (!t.to || Boolean(drilled.value))
}

function toggleDrill(t: Tile) {
  drillKey.value = drilled.value ? null : t.key
  body.value?.scrollTo({ top: 0 })
}

function setScrollLock(locked: boolean) {
  document.documentElement.style.overflow = document.body.style.overflow = locked ? 'hidden' : ''
}

watch(open, async (value) => {
  setScrollLock(value)
  // داخل موديول له نظرة عامة: القائمة تفتح على صفحاته مباشرة
  drillKey.value = modules.value.find(m => m.to && m.children.some(c => c.to === activeTo.value))?.key ?? null
  if (value) {
    await nextTick()
    closeBtn.value?.focus()
  }
})
watch([() => page.url, isMobile], () => { open.value = false })
useEventListener('keydown', (e: KeyboardEvent) => {
  if (e.key === 'Escape')
    open.value = false
})
onBeforeUnmount(() => {
  if (open.value)
    setScrollLock(false)
})
</script>

<template>
  <div v-if="isMobile" class="mobile-shell" dir="rtl">
    <Transition name="more">
      <div v-if="open" class="more">
        <button type="button" class="more__backdrop" aria-label="إغلاق القائمة" tabindex="-1" @click="open = false" />
        <aside class="more__sheet" role="dialog" aria-modal="true" aria-label="المزيد">
          <button type="button" class="more__grabber" aria-hidden="true" tabindex="-1" @click="open = false">
            <span />
          </button>

          <header class="more__header">
            <div>
              <button v-if="drilled" type="button" class="more__back" @click="drillKey = null">
                <VIcon icon="tabler-chevron-right" size="16" />
                رجوع
              </button>
            </div>
            <Link :href="homeTo ?? '/dashboard'" class="more__brand">
              <img :src="logoUrl" alt="" width="24" height="24">
              <span dir="auto">{{ displayName }}</span>
            </Link>
            <div class="more__header-end">
              <button ref="closeBtn" type="button" class="more__close" aria-label="إغلاق القائمة" @click="open = false">
                <VIcon icon="tabler-x" size="18" />
              </button>
            </div>
          </header>

          <div ref="body" class="more__body">
            <p class="more__eyebrow">
              {{ drilled ? drilled.title : 'الأقسام' }}
            </p>
            <TransitionGroup tag="ul" name="tile" class="more__grid" :class="{ 'more__grid--drilled': drilled }">
              <li v-for="(t, i) in tiles" :key="t.key" :style="{ '--i': i, '--accent': `var(--v-theme-${t.accent})` }">
                <Component
                  :is="drills(t) ? 'button' : Link"
                  v-bind="drills(t)
                    ? { 'type': 'button', 'aria-expanded': Boolean(drilled) }
                    : { 'href': t.to, 'aria-current': isTileActive(t) ? 'page' : undefined }"
                  class="more-tile"
                  :class="{ 'more-tile--active': isTileActive(t) || t.key === drillKey }"
                  @click="drills(t) ? toggleDrill(t) : (open = false)"
                >
                  <span v-if="drills(t)" class="more-tile__count">{{ t.children.length }}</span>
                  <span class="more-tile__icon"><VIcon :icon="t.icon" size="22" /></span>
                  <span class="more-tile__label">{{ t.title }}</span>
                </Component>
              </li>
            </TransitionGroup>

            <Link href="/logout" method="post" as="button" class="more__signout">
              <VIcon icon="tabler-logout" size="18" />
              تسجيل الخروج
            </Link>
            <p class="more__version" dir="ltr">
              {{ releaseVersion }}
            </p>
          </div>
        </aside>
      </div>
    </Transition>

    <nav class="bar" :class="{ 'bar--add': showAdd }" aria-label="التنقل السريع">
      <template v-for="(cluster, side) in barItems" :key="side">
        <div v-if="side === 'end' && showAdd" class="bar__slot">
          <Link :href="addHref" class="bar__add" aria-label="إضافة عميل">
            <VIcon icon="tabler-plus" size="26" />
          </Link>
        </div>
        <div class="bar__cluster">
          <Link
            v-for="item in cluster"
            :key="item.to"
            :href="item.to"
            class="bar__item"
            :class="{ 'bar__item--active': item.active && !open }"
            :aria-current="item.active ? 'page' : undefined"
            @click="open = false"
          >
            <span class="bar__icon">
              <VIcon :icon="item.icon" size="22" />
              <span v-if="item.badge" class="bar__badge">{{ item.badge > 99 ? '99+' : item.badge }}</span>
            </span>
            <span class="bar__label">{{ item.label }}</span>
          </Link>
          <button
            v-if="side === 'end'"
            type="button"
            class="bar__item"
            :class="{ 'bar__item--active': open }"
            aria-label="فتح القائمة"
            :aria-expanded="open"
            @click="open = !open"
          >
            <span class="bar__icon"><VIcon icon="tabler-dots" size="22" /></span>
            <span class="bar__label">المزيد</span>
          </button>
        </div>
      </template>
    </nav>
  </div>
</template>

<style scoped lang="scss">
$bar-offset: calc(var(--app-mobile-bottom-nav-height, 60px) + env(safe-area-inset-bottom, 0px));
$line: rgba(var(--v-theme-on-surface), 0.1);

button {
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  cursor: pointer;
}

a,
button {
  -webkit-tap-highlight-color: transparent;
  touch-action: manipulation;

  &:focus-visible {
    outline: 2px solid rgb(var(--v-theme-primary));
    outline-offset: 2px;
  }
}

.bar {
  position: fixed;
  z-index: 1011;
  inset-inline: 0;
  inset-block-end: 0;
  display: flex;
  align-items: stretch;
  box-sizing: border-box;
  min-height: $bar-offset;
  padding: 0 6px env(safe-area-inset-bottom, 0px);
  background: rgb(var(--v-theme-surface));
  border-block-start: 1px solid $line;
  box-shadow: 0 -4px 24px rgba(0, 0, 0, 0.06);

  // زر الإضافة في المنتصف تماماً
  &--add {
    display: grid;
    grid-template-columns: 1fr auto 1fr;
  }

  &__cluster {
    display: flex;
    flex: 1 1 0;
    min-width: 0;
  }

  &__slot {
    display: flex;
    align-items: center;
    justify-content: center;
  }

  &__add {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 52px;
    height: 52px;
    border-radius: 18px;
    background: rgb(var(--v-theme-primary));
    color: rgb(var(--v-theme-on-primary));
    box-shadow: 0 8px 20px -10px rgb(var(--v-theme-primary));
  }

  &__item {
    display: flex;
    flex: 1 1 0;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 2px;
    min-width: 0;
    margin-block: 4px;
    padding: 4px 2px;
    border-radius: 14px;
    color: rgba(var(--v-theme-on-surface), 0.6);
    text-decoration: none;

    &--active {
      color: rgb(var(--v-theme-primary));
      background: rgba(var(--v-theme-primary), 0.1);
      font-weight: 700;
    }
  }

  &__icon {
    position: relative;
    line-height: 0;
  }

  &__badge {
    position: absolute;
    top: -6px;
    inset-inline-end: -10px;
    min-width: 17px;
    padding-inline: 3px;
    border-radius: 999px;
    background: rgb(var(--v-theme-error));
    color: rgb(var(--v-theme-on-error));
    font-size: 0.55rem;
    font-weight: 700;
    line-height: 17px;
    text-align: center;
  }

  &__label {
    font-size: 0.625rem;
    line-height: 1.15;
    text-align: center;
  }
}

.more {
  position: fixed;
  z-index: 1010;
  inset: 0 0 $bar-offset;

  &__backdrop {
    position: absolute;
    inset: 0;
    width: 100%;
    background: rgba(0, 0, 0, 0.45);
  }

  &__sheet {
    position: absolute;
    inset: max(12dvh, 5rem) 0 0;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border-radius: 22px 22px 0 0;
    background: rgb(var(--v-theme-surface));
    color: rgb(var(--v-theme-on-surface));
    box-shadow: 0 -12px 32px rgba(0, 0, 0, 0.18);
  }

  &__grabber {
    display: flex;
    flex-shrink: 0;
    justify-content: center;
    padding: 10px 0 6px;

    span {
      width: 40px;
      height: 4px;
      border-radius: 999px;
      background: rgba(var(--v-theme-on-surface), 0.25);
    }
  }

  &__header {
    display: grid;
    flex-shrink: 0;
    grid-template-columns: 1fr auto 1fr;
    align-items: center;
    gap: 12px;
    padding: 0 16px 10px;
  }

  &__header-end {
    display: flex;
    justify-content: flex-end;
  }

  &__brand {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
    max-width: 55vw;
    color: inherit;
    font-weight: 700;
    text-decoration: none;

    img {
      flex-shrink: 0;
      width: auto;
      max-width: 64px;
      height: 36px;
      object-fit: contain;
    }

    span {
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    @media (max-width: 399px) {
      max-width: none;
      font-size: 0.8125rem;

      img {
        max-width: 44px;
      }
    }
  }

  &__back,
  &__close {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 38px;
    height: 38px;
    border: 1px solid $line;
    border-radius: 999px;
    background: rgba(var(--v-theme-on-surface), 0.04);
  }

  &__back {
    gap: 2px;
    padding-inline: 8px 12px;
    font-size: 0.78rem;
    font-weight: 600;
  }

  &__body {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 2px 10px 14px;
  }

  &__eyebrow {
    margin: 0 0 6px;
    color: rgba(var(--v-theme-on-surface), 0.6);
    font-size: 0.7rem;
    font-weight: 700;
  }

  &__grid {
    position: relative;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    grid-auto-rows: minmax(78px, auto);
    gap: 4px;
    margin: 0;
    padding: 0;
    list-style: none;

    li {
      display: flex;
      min-width: 0;
    }

    // القسم المفتوح يبقى وحده في الصف الأول والعناصر الفرعية تحته
    &--drilled li:nth-child(2) {
      grid-column-start: 1;
    }
  }

  &__signout {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    min-height: 44px;
    margin-block-start: 12px;
    border: 1px solid rgba(var(--v-theme-error), 0.35);
    border-radius: 14px;
    background: rgba(var(--v-theme-error), 0.1);
    color: rgb(var(--v-theme-error));
    font-weight: 600;
  }

  &__version {
    margin: 12px 0 0;
    color: rgba(var(--v-theme-on-surface), 0.55);
    font-size: 0.7rem;
    text-align: center;
  }
}

.more-tile {
  position: relative;
  display: flex;
  flex: 1;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 6px;
  width: 100%;
  padding: 10px 8px;
  border: 1px solid $line;
  border-radius: 14px;
  background: rgba(var(--v-theme-on-surface), 0.03);
  color: inherit;
  text-align: center;
  text-decoration: none;

  &--active {
    border-color: rgba(var(--v-theme-primary), 0.55);
    background: rgba(var(--v-theme-primary), 0.14);
  }

  &__count {
    position: absolute;
    top: 6px;
    inset-inline-end: 6px;
    min-width: 19px;
    border-radius: 999px;
    background: rgba(var(--v-theme-primary), 0.16);
    color: rgb(var(--v-theme-primary));
    font-size: 0.68rem;
    font-weight: 700;
    line-height: 19px;
  }

  &__icon {
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    border-radius: 15px;
    background: rgba(var(--accent), 0.16);
    color: rgb(var(--accent));
  }

  &__label {
    font-size: 0.78rem;
    font-weight: 600;
    line-height: 1.25;
  }
}

.more-enter-active,
.more-leave-active {
  transition: opacity 0.25s ease;

  .more__sheet {
    transition: transform 0.3s cubic-bezier(0.22, 1, 0.36, 1);
  }
}

.more-enter-from,
.more-leave-to {
  opacity: 0;

  .more__sheet {
    transform: translateY(100%);
  }
}

.tile-move {
  transition: transform 0.34s cubic-bezier(0.22, 1, 0.36, 1);
}

.tile-enter-active {
  transition: opacity 0.3s ease, transform 0.3s ease;
  transition-delay: calc(var(--i) * 30ms);
}

.tile-enter-from {
  opacity: 0;
  transform: translateY(14px) scale(0.96);
}

.tile-leave-active {
  display: none !important;
}

@media (prefers-reduced-motion: reduce) {
  .more-enter-active,
  .more-leave-active,
  .more-enter-active .more__sheet,
  .more-leave-active .more__sheet,
  .tile-move,
  .tile-enter-active {
    transition: none;
  }
}
</style>
