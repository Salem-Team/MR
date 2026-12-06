/**
 * تحرير المقال كنص عادي — يُحوَّل إلى HTML بسيط (<p>, <br>) متوافق مع ArticleHtmlSanitizer.
 */

/** وسوم متقدمة لا نحوّلها تلقائياً من/إلى نص عادي */
export function hasDisallowedArticleTags(html: string): boolean {
  if (!html || !html.trim())
    return false
  return /<(table|thead|tbody|tr|td|th|img|iframe|script|style|video|object|embed)\b/i.test(html)
}

function decodeHtmlEntities(s: string): string {
  if (typeof document === 'undefined')
    return s.replace(/&nbsp;/g, ' ').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"')
  const ta = document.createElement('textarea')
  ta.innerHTML = s
  return ta.value
}

/** تحويل محتوى HTML المسموح إلى نص للتحرير */
export function articleHtmlToPlain(html: string): string {
  if (!html?.trim())
    return ''

  let s = html
    .replace(/<\/p>\s*<p[^>]*>/gi, '\n\n')
    .replace(/<p[^>]*>/gi, '')
    .replace(/<\/p>/gi, '\n\n')
    .replace(/<br\s*\/?>/gi, '\n')
    .replace(/<\/(h[1-6]|blockquote)>/gi, '\n\n')
    .replace(/<h[1-6][^>]*>/gi, '')
    .replace(/<\/(ul|ol)>/gi, '\n\n')
    .replace(/<li[^>]*>/gi, '• ')
    .replace(/<\/li>/gi, '\n')
    .replace(/<\/(div|section)>/gi, '\n')
    .replace(/<div[^>]*>/gi, '')
    .replace(/<section[^>]*>/gi, '')
    .replace(/<\/(strong|b|em|i|a|span)>/gi, '')
    .replace(/<(strong|b|em|i|span)[^>]*>/gi, '')
    .replace(/<a[^>]*>/gi, '')
    .replace(/<\/a>/gi, '')
    .replace(/<[^>]+>/g, '')

  return decodeHtmlEntities(s).replace(/\n{3,}/g, '\n\n').trim()
}

function escapeHtml(s: string): string {
  return s
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
}

/** نص عادي → فقرات <p> مع <br> داخل الفقرة */
export function plainTextToArticleHtml(plain: string): string {
  const t = plain.trim()
  if (!t)
    return ''

  return t
    .split(/\n\s*\n/)
    .map(block => block.trim())
    .filter(Boolean)
    .map(block => {
      const inner = escapeHtml(block).replace(/\n/g, '<br>')
      return `<p>${inner}</p>`
    })
    .join('\n')
}
