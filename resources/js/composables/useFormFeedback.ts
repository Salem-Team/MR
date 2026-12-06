import { type MaybeRefOrGetter, computed, toValue } from 'vue'
import { usePage } from '@inertiajs/vue3'

type ErrorBag = Record<string, string | string[] | undefined>

function normalizeMessages(value: string | string[] | undefined): string[] {
  if (!value)
    return []
  return Array.isArray(value) ? value.filter(Boolean) : [value]
}

/**
 * دمج أخطاء Inertia useForm (كائن errors) في كيس موحد للملخص.
 */
export function inertiaFormErrorsToBag(errors?: Record<string, unknown> | null): ErrorBag {
  if (!errors || typeof errors !== 'object')
    return {}
  const out: ErrorBag = {}
  for (const [key, raw] of Object.entries(errors)) {
    if (raw === undefined || raw === null || raw === '')
      continue
    if (Array.isArray(raw)) {
      const strings = raw.filter((m): m is string => typeof m === 'string' && m.trim().length > 0)
      if (strings.length)
        out[key] = strings.length === 1 ? strings[0]! : strings
    }
    else if (typeof raw === 'string' && raw.trim() !== '') {
      out[key] = raw
    }
  }
  return out
}

export interface UseFormFeedbackScopeOptions {
  /** عند true: لا تُدمَج أخطاء/فلاش الصفحة (مناسب لنوافذ منبثقة مرتبطة بنموذج واحد فقط). */
  formScoped?: boolean
}

/**
 * ملخص أخطاء الصفحة (Inertia props.errors + flash) + أخطاء محلية اختيارية (useForm أو تعريف يدوي).
 * يقبل Ref/Getter لدمج form.errors المتفاعلة.
 */
export function useFormFeedback(
  localErrors?: MaybeRefOrGetter<ErrorBag | undefined>,
  scopeOptions?: MaybeRefOrGetter<UseFormFeedbackScopeOptions | undefined>,
) {
  const page = usePage()

  /** Inertia ‎usePage()‎ يعرض ‎props‎ و‎flash‎ كحقول محسوبة؛ نوحّد القراءة مع ‎?.‎ لتفادي أي لحظة قبل اكتمال الصفحة. */
  function pageProps(): { errors?: ErrorBag; flash?: { errors?: unknown; error?: string | null } } | undefined {
    const p = page.props as { errors?: ErrorBag; flash?: { errors?: unknown; error?: string | null } } | undefined
    return p ?? undefined
  }

  function pageFlash(): { errors?: unknown; error?: string | null } | undefined {
    const top = (page as { flash?: { errors?: unknown; error?: string | null } }).flash
    const nested = pageProps()?.flash
    return top ?? nested
  }

  const serverErrors = computed<ErrorBag>(() => {
    try {
      return pageProps()?.errors ?? {}
    }
    catch {
      return {}
    }
  })
  const flashErrors = computed<string[]>(() => {
    try {
      const flash = pageFlash()
      const raw = flash?.errors
      const singleError = typeof flash?.error === 'string' ? flash.error.trim() : ''
      const server = pageProps()?.errors ?? {}
      const hasInertiaValidation = Object.keys(server).length > 0

      // props.errors يحمل نفس حقيبة التحقق — لا نكرر نصوصاً من flash.errors
      if (hasInertiaValidation && raw && typeof raw === 'object' && !Array.isArray(raw))
        return singleError ? [singleError] : []

      if (!raw)
        return singleError ? [singleError] : []
      if (Array.isArray(raw))
        return raw.filter((m): m is string => typeof m === 'string' && m.trim().length > 0)
      if (typeof raw === 'object') {
        const all: string[] = []
        Object.values(raw as Record<string, unknown>).forEach((v) => {
          if (Array.isArray(v))
            v.forEach(msg => typeof msg === 'string' && all.push(msg))
        })
        return singleError ? [singleError, ...all] : all
      }
      return singleError ? [singleError] : []
    }
    catch {
      return []
    }
  })

  const summaryMessages = computed(() => {
    try {
      const local = localErrors !== undefined ? (toValue(localErrors) ?? {}) : {}
      const formScoped = toValue(scopeOptions)?.formScoped === true
      const bag: ErrorBag = formScoped ? { ...local } : { ...serverErrors.value, ...local }
      const general = normalizeMessages(bag.error).concat(normalizeMessages(bag.message))
      const fieldEntries = Object.entries(bag)
        .filter(([k]) => k !== 'error' && k !== 'message')
        .flatMap(([, v]) => normalizeMessages(v))
      const flash = formScoped ? [] : flashErrors.value

      return Array.from(new Set([...general, ...flash, ...fieldEntries])).filter(Boolean)
    }
    catch {
      return [] as string[]
    }
  })

  return {
    summaryMessages,
    hasFeedback: computed(() => summaryMessages.value.length > 0),
  }
}
