<script setup lang="ts">
import { computed } from 'vue'
import { router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'

defineOptions({ inheritAttrs: false })

const props = defineProps<{ clientId?: number; label: string }>()

const { hasPermission } = usePermission()

const finalUrl = (type: string) => `/work/contracts/create?execution_type=${type}${props.clientId ? `&client_id=${props.clientId}` : ''}`

const options = computed(() => [
  ...[['cost_plus', 'عقد Cost Plus'], ['boq', 'عقد BOQ']].map(([type, title]) => ({
    title,
    icon: 'tabler-signature',
    show: hasPermission('work.contracts.create'),
    url: finalUrl(type),
  })),
  {
    title: 'عقد 3D',
    icon: 'tabler-cube',
    show: hasPermission('finance.price_quotes.create') && hasPermission('finance.price_quotes.offer3d'),
    url: props.clientId
      ? `/finance/price-quotes/create?client_id=${props.clientId}&return=journey`
      : '/finance/price-quotes/create?return=contracts',
  },
].filter(o => o.show))
</script>

<template>
  <VMenu v-if="options.length">
    <template #activator="{ props: menuProps }">
      <VBtn v-bind="{ ...$attrs, ...menuProps }" prepend-icon="tabler-plus" append-icon="tabler-chevron-down">
        {{ label }}
      </VBtn>
    </template>
    <VList>
      <VListItem v-for="o in options" :key="o.title" :prepend-icon="o.icon" :title="o.title" @click="router.visit(o.url)" />
    </VList>
  </VMenu>
</template>
