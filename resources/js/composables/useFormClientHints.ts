/**
 * تحقق خفيف على العميل قبل الإرسال — رسائل قصيرة، بدون حجب الإرسال للخادم
 * (الخادم يظل المصدر النهائي للتحقق).
 */
export function missingRequiredKeys(
  data: Record<string, unknown>,
  keys: string[],
): string[] {
  return keys.filter((k) => {
    const v = data[k]
    if (v === null || v === undefined)
      return true
    if (typeof v === 'string')
      return v.trim() === ''
    if (Array.isArray(v))
      return v.length === 0
    return false
  })
}

export function clientRequiredHints(
  data: Record<string, unknown>,
  keys: string[],
  labels: Record<string, string>,
): string[] {
  return missingRequiredKeys(data, keys).map(k => `${labels[k] ?? k} مطلوب`)
}
