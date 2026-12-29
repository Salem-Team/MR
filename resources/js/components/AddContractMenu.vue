<script setup lang="ts">
import { computed, ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import FormDialogShell from '@/components/FormDialogShell.vue'
import { usePermission } from '@/composables/usePermission'

defineOptions({ inheritAttrs: false })

const props = defineProps<{ clientId?: number; label: string }>()

const { hasPermission } = usePermission()

type DocumentType = 'boq' | 'cost_plus'
const picking = ref<DocumentType | null>(null)
const clientId = ref<number | null>(null)
const clients = computed(() => (usePage().props.boqClients as { id: number; name: string }[] | undefined) ?? [])

// عقد BOQ و Cost Plus يُفتحان على شكل المستند نفسه، ويحتاجان عميلاً
const start = (id: number, type: DocumentType) => router.post(`/work/boq-contract/${id}`, { type })
function add(type: DocumentType) {
  if (props.clientId)
    return start(props.clientId, type)
  picking.value = type
  router.reload({ only: ['boqClients'] })
}

const options = computed(() => [
  ...([['cost_plus', 'عقد Cost Plus'], ['boq', 'عقد BOQ']] as const).map(([type, title]) => ({
    title,
    icon: 'tabler-signature',
    show: hasPermission('work.contracts.create'),
    run: () => add(type),
  })),
  {
    title: 'عقد 3D',
    icon: 'tabler-cube',
    show: hasPermission('finance.price_quotes.create') && hasPermission('finance.price_quotes.offer3d'),
    run: () => router.visit(props.clientId
      ? `/finance/price-quotes/create?client_id=${props.clientId}&return=journey`
      : '/finance/price-quotes/create?return=contracts'),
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
      <VListItem v-for="o in options" :key="o.title" :prepend-icon="o.icon" :title="o.title" @click="o.run()" />
    </VList>
  </VMenu>
  <FormDialogShell v-if="picking" :title="picking === 'boq' ? 'عقد BOQ' : 'عقد Cost Plus'" subtitle="اختر العميل" submit-label="فتح العقد" :disabled="!clientId" :max-width="480" @close="picking = null" @submit="clientId && start(clientId, picking)">
    <AppAutocomplete v-model="clientId" :items="clients" item-title="name" item-value="id" label="العميل *" />
  </FormDialogShell>
</template>
