<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(defineProps<{
  /** الصفحة الحالية (1-based) */
  modelValue: number
  /** إجمالي عدد الصفحات */
  length: number
}>(), {
  modelValue: 1,
  length: 1,
})

const emit = defineEmits<{
  'update:modelValue': [value: number]
}>()

const current = computed(() => Math.min(Math.max(1, props.modelValue), Math.max(1, props.length)))
const canPrev = computed(() => current.value > 1)
const canNext = computed(() => current.value < props.length)

function go(page: number) {
  if (page < 1 || page > props.length || page === current.value)
    return
  emit('update:modelValue', page)
}
</script>

<template>
  <nav
    v-if="length > 1"
    class="crm-pagination"
    aria-label="ترقيم الصفحات"
  >
    <button
      type="button"
      class="crm-pagination__nav"
      :disabled="!canPrev"
      aria-label="الصفحة السابقة"
      @click="go(current - 1)"
    >
      <VIcon
        icon="tabler-chevron-right"
        size="18"
      />
    </button>

    <span
      class="crm-pagination__page"
      aria-current="page"
    >{{ current }}</span>

    <button
      type="button"
      class="crm-pagination__nav"
      :disabled="!canNext"
      aria-label="الصفحة التالية"
      @click="go(current + 1)"
    >
      <VIcon
        icon="tabler-chevron-left"
        size="18"
      />
    </button>
  </nav>
</template>

<style scoped>
.crm-pagination {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  direction: rtl;
}

.crm-pagination__nav,
.crm-pagination__page {
  width: 2.25rem;
  height: 2.25rem;
  border-radius: 0.55rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 0.95rem;
  font-weight: 700;
  line-height: 1;
  border: 1px solid rgba(var(--v-border-color), 0.22);
  user-select: none;
}

.crm-pagination__nav {
  background: rgb(var(--v-theme-surface));
  color: rgb(var(--v-theme-primary));
  cursor: pointer;
  transition: background-color 0.15s ease, opacity 0.15s ease;
}

.crm-pagination__nav:hover:not(:disabled) {
  background: rgba(var(--v-theme-primary), 0.06);
}

.crm-pagination__nav:disabled {
  opacity: 0.38;
  cursor: not-allowed;
}

.crm-pagination__page {
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
  border-color: rgb(var(--v-theme-primary));
}
</style>
