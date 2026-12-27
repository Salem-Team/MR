<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import BranchPicker from '@/components/finance/BranchPicker.vue'

/** فترات جاهزة لتقارير المالية؛ تحافظ على باقي معاملات الرابط. asOf للتقارير «حتى تاريخ». */
const props = defineProps<{ asOf?: boolean }>()

const day = (y: number, m: number, d: number) => {
  const date = new Date(y, m, d)

  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

const presets = computed(() => {
  const now = new Date()
  const [y, m, d] = [now.getFullYear(), now.getMonth(), now.getDate()]
  const q = m - m % 3
  const today = day(y, m, d)

  if (props.asOf) {
    return [
      { title: 'اليوم', query: { date: today } },
      { title: 'نهاية الشهر الماضي', query: { date: day(y, m, 0) } },
      { title: 'نهاية الربع الماضي', query: { date: day(y, q, 0) } },
      { title: 'نهاية السنة الماضية', query: { date: day(y - 1, 11, 31) } },
    ]
  }

  return [
    { title: 'هذا الشهر', query: { start_date: day(y, m, 1), end_date: today } },
    { title: 'الشهر الماضي', query: { start_date: day(y, m - 1, 1), end_date: day(y, m, 0) } },
    { title: 'هذا الربع', query: { start_date: day(y, q, 1), end_date: today } },
    { title: 'هذه السنة', query: { start_date: day(y, 0, 1), end_date: today } },
    { title: 'السنة الماضية', query: { start_date: day(y - 1, 0, 1), end_date: day(y - 1, 11, 31) } },
  ]
})

const page = usePage()

function isActive(query: Record<string, string>) {
  const current = new URLSearchParams(page.url.split('?')[1] ?? '')

  return Object.entries(query).every(([k, v]) => current.get(k) === v)
}

function apply(query: Record<string, string>) {
  const params = new URLSearchParams(window.location.search)

  for (const key of ['period_id', 'date', 'start_date', 'end_date'])
    params.delete(key)
  for (const [k, v] of Object.entries(query))
    params.set(k, v)

  // بدون preserveState حتى تُقرأ حقول التاريخ في الصفحة من القيم الجديدة
  router.get(window.location.pathname, Object.fromEntries(params), { preserveScroll: true, replace: true })
}
</script>

<template>
  <div
    class="d-flex flex-wrap align-center gap-2 my-3 d-print-none"
    role="group"
    aria-label="فترات جاهزة"
  >
    <VBtn
      v-for="preset in presets"
      :key="preset.title"
      size="small"
      class="rounded-lg"
      :variant="isActive(preset.query) ? 'flat' : 'tonal'"
      :aria-pressed="isActive(preset.query)"
      @click="apply(preset.query)"
    >
      {{ preset.title }}
    </VBtn>
    <VSpacer />
    <BranchPicker />
  </div>
</template>
