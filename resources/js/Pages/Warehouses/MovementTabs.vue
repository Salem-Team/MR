<script setup lang="ts">
import { computed } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'

const page = usePage()
const { hasPermission } = usePermission()

const allTabs = [
  { key: 'movements', title: 'حركات المخزون', to: '/inventory/warehouses/movements', permission: 'warehouses.movements.view' },
  { key: 'transfers', title: 'التحويلات', to: '/inventory/warehouses/transfers', permission: 'warehouses.transfers.view' },
  { key: 'adjustment', title: 'تسويات الكمية', to: '/inventory/warehouses/movements?type=adjustment', permission: 'warehouses.count.view' },
  { key: 'damage', title: 'التالف', to: '/inventory/warehouses/damage', permission: 'warehouses.damage.view' },
]

const tabs = computed(() => allTabs.filter(t => hasPermission(t.permission)))

const active = computed(() => {
  const url = page.url || ''
  if (url.startsWith('/inventory/warehouses/transfers')) return 'transfers'
  if (url.startsWith('/inventory/warehouses/damage')) return 'damage'
  return /[?&]type=adjustment(&|$)/.test(url) ? 'adjustment' : 'movements'
})

function go(key: string) {
  const tab = allTabs.find(t => t.key === key)
  if (tab && key !== active.value) router.visit(tab.to)
}
</script>

<template>
  <VTabs :model-value="active" class="mb-4" @update:model-value="go($event as string)">
    <VTab v-for="t in tabs" :key="t.key" :value="t.key">
      {{ t.title }}
    </VTab>
  </VTabs>
</template>
