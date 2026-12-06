// Performance optimization composable (الخطوط من Bunny CDN في app.blade.php — لا preconnect لـ Google)
import { onMounted } from 'vue'

export function usePerformance() {
  onMounted(() => {
    // موارد إضافية يمكن تحميلها لاحقاً عند الحاجة
  })

  return {
    // Debounce helper
    debounce: <T extends (...args: any[]) => any>(fn: T, delay: number) => {
      let timeoutId: ReturnType<typeof setTimeout>
      return (...args: Parameters<T>) => {
        clearTimeout(timeoutId)
        timeoutId = setTimeout(() => fn(...args), delay)
      }
    },

    // Throttle helper
    throttle: <T extends (...args: any[]) => any>(fn: T, limit: number) => {
      let inThrottle: boolean
      return (...args: Parameters<T>) => {
        if (!inThrottle) {
          fn(...args)
          inThrottle = true
          setTimeout(() => inThrottle = false, limit)
        }
      }
    },
  }
}
