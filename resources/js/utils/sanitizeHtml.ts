import DOMPurify from 'dompurify'

/**
 * Safe HTML for v-html: strips scripts/on* handlers and typical XSS vectors.
 * Browser-only; returns empty string during SSR or when input is empty.
 */
export function sanitizeHtml(dirty: string | null | undefined): string {
  if (dirty == null || String(dirty).trim() === '')
    return ''

  if (typeof window === 'undefined')
    return ''

  return DOMPurify.sanitize(String(dirty), {
    USE_PROFILES: { html: true },
  })
}
