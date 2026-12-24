<script lang="ts">
import { computed } from 'vue'
import navItems from '@/navigation/vertical'
import type { NavItemWithPermission } from '@/composables/useFilteredNavItems'

export interface Module { key: string; label: string; icon: string; requires: string[]; paths: string[]; core_paths: string[] }
</script>

<script setup lang="ts">
const props = withDefaults(defineProps<{ modules: Module[]; title?: string }>(), { title: 'الموديولات' })
const selected = defineModel<string[]>({ required: true })

/** What a module really opens: the links of the system's own sidebar, so this text never drifts from it. */
const pages = computed(() => {
  const found: Record<string, Set<string>> = {}
  const rules = props.modules.flatMap(m => [...m.paths.map(prefix => ({ key: m.key, prefix })), ...m.core_paths.map(prefix => ({ key: '', prefix }))])
  const owner = (item: NavItemWithPermission) => {
    const path = String(item.to ?? '').replace(/^\//, '').split('?')[0]
    return rules.filter(r => path === r.prefix || path.startsWith(`${r.prefix}/`)).sort((a, b) => b.prefix.length - a.prefix.length)[0]?.key
  }
  const add = (key: string | undefined, title: string) => {
    if (key)
      (found[key] ??= new Set()).add(title)
  }
  const walk = (items: NavItemWithPermission[]) => items.forEach((item) => {
    if (item.children)
      walk(item.children)
    else if (item.tabs)
      item.tabs.forEach(tab => add(owner(tab), owner(tab) === owner(item) ? item.title! : tab.title!))
    else
      add(owner(item), item.title!)
  })
  walk(navItems as NavItemWithPermission[])
  return Object.fromEntries(Object.entries(found).map(([key, titles]) => [key, [...titles].join('، ')]))
})

/** Modules that stay on because a selected one needs them. */
const neededBy = computed(() => {
  const map: Record<string, string> = {}
  for (const m of props.modules) {
    if (selected.value.includes(m.key))
      m.requires.forEach((r) => { map[r] ??= m.label })
  }
  return map
})
function toggle(m: Module) {
  if (!selected.value.includes(m.key))
    selected.value = [...new Set([...selected.value, m.key, ...m.requires])]
  else if (!neededBy.value[m.key])
    selected.value = selected.value.filter(k => k !== m.key)
}
</script>

<template>
  <div class="head">
    <h2>{{ title }}</h2>
    <VBtn variant="text" size="small" @click="selected = selected.length === modules.length ? [] : modules.map(m => m.key)">
      {{ selected.length === modules.length ? 'إلغاء الكل' : 'تحديد الكل' }}
    </VBtn>
  </div>
  <div class="modules">
    <button
      v-for="m in modules" :key="m.key" type="button" role="switch" class="module"
      :aria-checked="selected.includes(m.key)" :aria-disabled="Boolean(neededBy[m.key])" @click="toggle(m)"
    >
      <VIcon :icon="m.icon" size="22" class="module__icon" />
      <span class="module__text">
        <strong>{{ m.label }}</strong>
        <small v-if="pages[m.key] && pages[m.key] !== m.label">{{ pages[m.key] }}</small>
        <small v-if="neededBy[m.key]" class="module__needed">مطلوب مع «{{ neededBy[m.key] }}»</small>
      </span>
      <VIcon :icon="selected.includes(m.key) ? 'tabler-circle-check-filled' : 'tabler-circle'" size="22" class="module__check" />
    </button>
  </div>
</template>

<style scoped lang="scss">
.head { display: flex; align-items: center; justify-content: space-between; }
.head h2 { font-size: 1.125rem; font-weight: 700; }
.modules { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
.module { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border: 1px solid var(--pf-line); border-radius: 10px; text-align: start; transition: border-color 0.15s, background-color 0.15s; }
.module:hover { border-color: rgba(var(--v-theme-primary), 0.5); }
.module:focus-visible { outline: 2px solid rgb(var(--v-theme-primary)); outline-offset: 2px; }
.module[aria-checked="true"] { border-color: rgb(var(--v-theme-primary)); background: rgba(var(--v-theme-primary), 0.06); }
.module[aria-checked="true"] .module__icon, .module[aria-checked="true"] .module__check { color: rgb(var(--v-theme-primary)); }
.module[aria-disabled="true"] { cursor: default; }
.module__text { display: grid; flex: 1; min-inline-size: 0; }
.module__text small { color: var(--pf-soft); font-size: 0.8125rem; line-height: 1.5; }
.module__text .module__needed { color: rgb(var(--v-theme-primary)); }
.module__check { opacity: 0.7; }

@media (max-width: 599px) {
  .modules { grid-template-columns: minmax(0, 1fr); }
}
</style>
