/**
 * Central error state for global visibility and error pages.
 * Phase 1: no unhandled exceptions; all errors go through this store or logger.
 */
import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import type { ErrorType } from '@/offline/errorTypes'
import { getErrorMeta } from '@/offline/errorTypes'

export interface ErrorContext {
  type: ErrorType
  message?: string
  timestamp?: number
  operation?: string
  networkStatus?: string
  details?: Record<string, unknown>
}

export const useErrorStore = defineStore('error', () => {
  const current = ref<ErrorContext | null>(null)
  const showAsPage = ref(false)

  const hasError = computed(() => current.value !== null)
  const currentMeta = computed(() =>
    current.value ? getErrorMeta(current.value.type) : null,
  )

  function setError(ctx: ErrorContext, asPage = true) {
    current.value = {
      ...ctx,
      timestamp: ctx.timestamp ?? Date.now(),
    }
    showAsPage.value = asPage
  }

  function clearError() {
    current.value = null
    showAsPage.value = false
  }

  function setErrorAsToast(ctx: ErrorContext) {
    setError(ctx, false)
  }

  return {
    current,
    showAsPage,
    hasError,
    currentMeta,
    setError,
    clearError,
    setErrorAsToast,
  }
})
