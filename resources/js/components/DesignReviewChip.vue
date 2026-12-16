<script setup lang="ts">
defineProps<{ version: number; status?: 'approved' | 'revision' | null; note?: string | null }>()

const meta = {
  pending: { text: 'بانتظار رد العميل', color: 'warning' },
  approved: { text: 'العميل وافق', color: 'success' },
  revision: { text: 'طلب تعديل', color: 'error' },
}
</script>

<template>
  <div class="d-flex flex-wrap align-center gap-2 mt-1">
    <VChip size="x-small" variant="outlined" dir="ltr">
      v{{ version }}
    </VChip>
    <VChip size="x-small" variant="tonal" :color="meta[status ?? 'pending'].color">
      {{ meta[status ?? 'pending'].text }}
    </VChip>
    <span v-if="note" class="text-caption text-medium-emphasis">{{ note }}</span>
  </div>
</template>
