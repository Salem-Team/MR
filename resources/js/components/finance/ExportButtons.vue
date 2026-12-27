<script setup lang="ts">
/** أزرار تصدير Excel وPDF بنفس فلاتر الصفحة. */
const props = defineProps<{ path: string; filters?: Record<string, unknown> }>()

function url(format: string) {
  const q = new URLSearchParams({ format })
  for (const [key, value] of Object.entries(props.filters ?? {})) {
    if (value)
      q.set(key, String(value))
  }

  return `${props.path}?${q}`
}
</script>

<template>
  <VBtn v-for="f in ['xlsx', 'pdf']" :key="f" variant="tonal" prepend-icon="tabler-download" :href="url(f)">
    {{ f === 'pdf' ? 'PDF' : 'Excel' }}
  </VBtn>
</template>
