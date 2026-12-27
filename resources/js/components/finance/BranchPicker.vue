<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'

/** الفرع المعروض في كل شاشات المالية؛ يبقى مختاراً أثناء التنقل. يختفي لشركة بلا فروع. */
const page = usePage()
const data = computed(() => page.props.finance_branches as { selected: number | null; locked: boolean; options: Array<{ id: number; name: string }> } | null)
const items = computed(() => [
  ...(data.value?.locked ? [] : [{ title: 'كل الفروع (مجمع)', value: 0 }]),
  ...(data.value?.options ?? []).map(b => ({ title: b.name, value: b.id })),
])

function choose(id: number) {
  const params = new URLSearchParams(window.location.search)

  params.delete('page')
  params.set('branch_id', String(id))
  router.get(window.location.pathname, Object.fromEntries(params), { preserveScroll: true, replace: true })
}
</script>

<template>
  <VSelect
    v-if="data"
    :model-value="data.selected ?? 0"
    :items="items"
    :readonly="data.locked"
    aria-label="الفرع"
    prepend-inner-icon="tabler-building-store"
    density="compact"
    variant="outlined"
    hide-details
    class="branch-picker d-print-none"
    :color="data.selected ? 'primary' : undefined"
    :base-color="data.selected ? 'primary' : undefined"
    @update:model-value="choose"
  />
</template>

<style scoped>
.branch-picker {
  flex: 0 1 230px;
  min-inline-size: 190px;
}
</style>
