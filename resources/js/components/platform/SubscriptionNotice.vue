<script setup lang="ts">
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'

/** Shared by HandleInertiaRequests for a tenant's managers only, when the operator turned it on. */
interface Notice { ends_at: string; days_left: number; grace_left: number; contact: string | null }
const notice = computed(() => usePage().props.subscription_notice as Notice | null | undefined)

const text = computed(() => {
  const n = notice.value!
  if (n.days_left > 1)
    return `ينتهي اشتراك النظام في ${n.ends_at} (باقي ${n.days_left} يوم).`
  if (n.days_left === 1)
    return 'ينتهي اشتراك النظام اليوم.'
  return n.grace_left > 1 ? `انتهى اشتراك النظام في ${n.ends_at}، ويتوقف بعد ${n.grace_left} يوم.` : `انتهى اشتراك النظام في ${n.ends_at}، ويتوقف بنهاية اليوم.`
})
</script>

<template>
  <VAlert v-if="notice" :type="notice.days_left > 0 ? 'warning' : 'error'" variant="tonal" density="compact" class="mx-4 mt-4" role="status">
    {{ text }} {{ notice.contact }}
  </VAlert>
</template>
