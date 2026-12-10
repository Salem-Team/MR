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

/** أرقام مع اختصار: 1 2 … 6 */
const items = computed<(number | 'gap')[]>(() => {
  const last = Math.max(1, props.length)
  const c = current.value
  const nums = [...new Set([1, c - 1, c, c + 1, last])]
    .filter(n => n >= 1 && n <= last)
    .sort((a, b) => a - b)

  const out: (number | 'gap')[] = []
  nums.forEach((n, i) => {
    if (i && n - nums[i - 1]! > 1)
      out.push('gap')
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
    v-if="length > 1"
    class="inv-pagination"
    aria-label="ترقيم الصفحات"
    dir="rtl"
  >
    <!-- السابق (يمين في RTL) -->
    <button
      type="button"
      class="inv-pagination__btn"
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
      v-for="(it, idx) in items"
      :key="typeof it === 'number' ? `p-${it}` : `g-${idx}`"
    >
      <span
        v-if="it === 'gap'"
        class="inv-pagination__gap"
        aria-hidden="true"
      >…</span>
      <button
        v-else
        type="button"
        class="inv-pagination__btn"
        :class="{ 'inv-pagination__btn--active': it === current }"
        :aria-current="it === current ? 'page' : undefined"
        :aria-label="`الصفحة ${it}`"
        @click="go(it)"
      >
        {{ it }}
      </button>
    </template>

    <!-- التالي (يسار في RTL) -->
    <button
      type="button"
      class="inv-pagination__btn"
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
.inv-pagination {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
}

.inv-pagination__btn {
  box-sizing: border-box;
  inline-size: 2.25rem;
  block-size: 2.25rem;
  margin: 0;
  padding: 0;
  border: 1px solid #e5e7eb;
  border-radius: 0.5rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: #fff;
  color: #111;
  font-size: 0.9375rem;
  font-weight: 600;
  line-height: 1;
  cursor: pointer;
  user-select: none;
  transition: background-color 0.15s ease, border-color 0.15s ease, opacity 0.15s ease;
}

.inv-pagination__btn:hover:not(:disabled):not(.inv-pagination__btn--active) {
  background: #f9fafb;
  border-color: #d1d5db;
}

.inv-pagination__btn--active {
  background: #111;
  border-color: #111;
  color: #fff;
  cursor: default;
}

.inv-pagination__btn:disabled {
  opacity: 0.35;
  cursor: not-allowed;
  background: transparent;
  border-color: transparent;
  color: #9ca3af;
}

.inv-pagination__gap {
  inline-size: 1.25rem;
  text-align: center;
  color: #9ca3af;
  font-size: 1rem;
  line-height: 1;
  user-select: none;
}
</style>
