<script setup lang="ts">
import { money } from './overviewFormat'

/** صف أرقام إجمالية أعلى القوائم المالية. */
defineProps<{ items: { label: string; value: number; color?: string }[] }>()
</script>

<template>
  <VRow class="mb-2">
    <VCol v-for="item in items" :key="item.label" cols="12" sm="6" md="3">
      <VCard class="pa-4 h-100">
        <div class="text-body-2 text-medium-emphasis">
          {{ item.label }}
        </div>
        <div class="text-h6 font-weight-bold" :class="item.color ? `text-${item.color}` : ''">
          <span dir="ltr">{{ money(item.value) }}</span>
        </div>
      </VCard>
    </VCol>
  </VRow>
</template>
