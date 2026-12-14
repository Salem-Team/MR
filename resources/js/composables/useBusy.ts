import { ref } from 'vue'

// يمنع إرسال الطلب مرتين بالضغط المزدوج قبل رد السيرفر
export function useBusy() {
  const busy = ref(false)
  const once = (visit: (opts: { onFinish: () => void }) => void) => {
    if (busy.value) return
    busy.value = true
    visit({ onFinish: () => { busy.value = false } })
  }

  return { busy, once }
}
