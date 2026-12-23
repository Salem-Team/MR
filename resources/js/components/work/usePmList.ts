import { computed, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import type { Ref } from 'vue'

export interface Paged<T> {
  data: T[]
  current_page: number
  last_page: number
  per_page: number
  total: number
}

/** ينتقل داخل نفس الصفحة مع إبقاء التبويب والفلاتر في الرابط. */
export function pmVisit(params: Record<string, string | number | null | undefined>, loading?: Ref<boolean>) {
  const query = Object.fromEntries(new URLSearchParams(window.location.search)) as Record<string, string | number | undefined>
  for (const [key, value] of Object.entries(params))
    query[key] = value ?? undefined

  router.get(window.location.pathname, query, {
    preserveState: true,
    preserveScroll: true,
    onStart: () => { if (loading) loading.value = true },
    onFinish: () => { if (loading) loading.value = false },
  })
}

/** تحديد الصفوف مثل قوائم CRM: صفوف الصفحة، أو كل المطابق (all_ids كسولة، حتى 500). */
export function usePmSelection(pageIds: () => number[], resetKey: () => unknown) {
  const selected = ref<number[]>([])
  const allSelected = computed(() => pageIds().length > 0 && pageIds().every(id => selected.value.includes(id)))

  function toggle(id: number) {
    selected.value = selected.value.includes(id) ? selected.value.filter(x => x !== id) : [...selected.value, id]
  }

  function togglePage() {
    selected.value = allSelected.value
      ? selected.value.filter(id => !pageIds().includes(id))
      : [...new Set([...selected.value, ...pageIds()])]
  }

  function selectAllMatching() {
    router.reload({
      only: ['all_ids'],
      onSuccess: (page) => { selected.value = (page.props.all_ids as number[] | undefined) ?? selected.value },
    })
  }

  // تغيّر الفلتر أو التبويب يلغي التحديد؛ تقليب الصفحات لا يلغيه
  watch(resetKey, () => { selected.value = [] })

  return { selected, allSelected, toggle, togglePage, selectAllMatching }
}
