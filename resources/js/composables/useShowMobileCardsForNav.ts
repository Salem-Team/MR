import { onMounted, onUnmounted, ref } from 'vue'

/**
 * مطابقة عرض السايدبار (920px): عرض بطاقات موبايل تحت 920px.
 * لا نستخدم useBreakpoints من @vueuse هنا — قيم أولية/تزامن قد تختلف مع v-if/v-else على الجدول وتسبب شاشة بيضاء.
 * الحل الهيكلي: غلاف `.inertia-page-root` في التخطيط + هذا الـ composable على صفحات الجداول الحساسة.
 */
export function useShowMobileCardsForNav() {
  const showMobileCards = ref(false)
  let removeListener: (() => void) | null = null

  onMounted(() => {
    try {
      const mq = window.matchMedia('(max-width: 919px)')
      const sync = () => {
        showMobileCards.value = Boolean(mq.matches)
      }
      sync()
      mq.addEventListener('change', sync)
      removeListener = () => {
        mq.removeEventListener('change', sync)
      }
    }
    catch {
      showMobileCards.value = false
    }
  })

  onUnmounted(() => {
    try {
      removeListener?.()
    }
    catch {
      /* noop */
    }
    removeListener = null
  })

  return showMobileCards
}
