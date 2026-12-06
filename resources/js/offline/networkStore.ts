/**
 * Phase 2 — Global network state engine
 * Detects online/offline/unstable and exposes via Pinia store.
 */
import { defineStore } from 'pinia'
import { ref } from 'vue'
import type { NetworkStatus } from './types'

const PING_URL = '/ping' // lightweight endpoint to avoid 500 from heavy routes
/** فحص الاتصال — فاصل طويل لتقليل طلبات /ping في الإنتاج */
export const PING_INTERVAL_MS = 90000
/** بعد فشل ping: انتظر قبل المحاولة التالية (يقلل ضجيج الشبكة عند انقطاع DNS/الإنترنت) */
const PING_BACKOFF_AFTER_FAIL_MS = 180000

export const useNetworkStore = defineStore('offline-network', () => {
  const status = ref<NetworkStatus>(typeof navigator !== 'undefined' && navigator.onLine ? 'online' : 'offline')
  const lastChecked = ref<number>(0)
  const wasOffline = ref(false)
  /** لا نُجري HEAD /ping قبل هذا الوقت بعد فشل سابق */
  const nextPingAllowedAt = ref(0)

  function setStatus(value: NetworkStatus) {
    if (status.value !== value) {
      status.value = value
      lastChecked.value = Date.now()
      if (value === 'offline')
        wasOffline.value = true
    }
  }

  function updateFromNavigator() {
    if (typeof navigator === 'undefined')
      return
    setStatus(navigator.onLine ? 'online' : 'offline')
  }

  function resetPingBackoff() {
    nextPingAllowedAt.value = 0
  }

  function checkStability(): void {
    if (typeof window === 'undefined' || !navigator.onLine) {
      setStatus('offline')
      return
    }
    const controller = new AbortController()
    const timeout = setTimeout(() => controller.abort(), 5000)
    fetch(PING_URL, { method: 'HEAD', signal: controller.signal, cache: 'no-store' })
      .then(() => {
        clearTimeout(timeout)
        setStatus('online')
      })
      .catch(() => {
        clearTimeout(timeout)
        setStatus('unstable')
      })
  }

  const isOnline = () => status.value === 'online'
  const isOffline = () => status.value === 'offline'
  const isUnstable = () => status.value === 'unstable'
  const canSync = () => status.value === 'online'

  return {
    status,
    lastChecked,
    wasOffline,
    setStatus,
    updateFromNavigator,
    resetPingBackoff,
    checkStability,
    isOnline,
    isOffline,
    isUnstable,
    canSync,
  }
})
