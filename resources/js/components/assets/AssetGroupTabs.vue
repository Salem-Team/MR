<script setup lang="ts">
defineProps<{
  modelValue: string
  tabs: Array<{ key: string; label: string; count: number }>
}>()

const emit = defineEmits<{ 'update:modelValue': [string] }>()
</script>

<template>
  <VTabs
    :model-value="modelValue || 'all'"
    class="mb-4"
    density="comfortable"
    show-arrows
    @update:model-value="(v: unknown) => emit('update:modelValue', v === 'all' ? '' : String(v))"
  >
    <VTab v-for="tab in tabs" :key="tab.key" :value="tab.key">
      {{ tab.label }}
      <VChip size="x-small" variant="tonal" class="ms-2">
        {{ tab.count }}
      </VChip>
    </VTab>
  </VTabs>
</template>
