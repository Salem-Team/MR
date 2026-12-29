<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(defineProps<{
  /** الصفحة الحالية (1-based) */
  modelValue: number
  /** إجمالي عدد الصفحات */
  length: number
  /** يعرض الترقيم حتى مع صفحة واحدة */
  showSingle?: boolean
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

// أرقام الصفحات مع "…" عند الاختصار: 1 … 4 5 6 … 20
const items = computed<(number | string)[]>(() => {
  const last = Math.max(1, props.length)
  const c = current.value
  const nums = [...new Set([1, c - 1, c, c + 1, last])].filter(n => n >= 1 && n <= last).sort((a, b) => a - b)
  const out: (number | string)[] = []
  nums.forEach((n, i) => {
    if (i && n - (nums[i - 1] as number) > 1)
      out.push(`gap${i}`)
    out.push(n)
  })
  return out
})

function go(page: number) {
  if (page < 1 || page > props.length || page === current.value)
    return
  emit('update:modelValue', page)
}
</script>

<template>
  <nav
    v-if="length > 1 || showSingle"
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

    <template
      v-for="it in items"
      :key="it"
    >
      <span
        v-if="typeof it === 'string'"
        class="crm-pagination__gap"
      >…</span>
      <button
        v-else
        type="button"
        class="crm-pagination__nav"
        :class="{ 'crm-pagination__page': it === current }"
        :aria-current="it === current ? 'page' : undefined"
        @click="go(it)"
      >
        {{ it }}
      </button>
    </template>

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

.crm-pagination__gap {
  opacity: 0.6;
  user-select: none;
}

.crm-pagination__nav.crm-pagination__page {
  cursor: default;
}

.crm-pagination__page {
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
  border-color: rgb(var(--v-theme-primary));
}
</style>
