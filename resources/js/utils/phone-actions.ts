/** أرقام فقط لروابط tel / واتساب */
export function digitsOnly(phone: string | null | undefined): string {
  if (!phone || typeof phone !== 'string')
    return ''
  return phone.replace(/\D/g, '')
}

export function telUri(phone: string | null | undefined): string | null {
  const d = digitsOnly(phone)
  if (!d)
    return null
  return `tel:${d}`
}

/** رابط واتساب ويب/التطبيق — الرقم بصيغة دولية بدون + في المسار */
export function whatsappUri(phone: string | null | undefined, message?: string): string | null {
  const d = digitsOnly(phone)
  if (!d)
    return null
  const base = `https://wa.me/${d}`
  if (message && message.trim())
    return `${base}?text=${encodeURIComponent(message.trim())}`
  return base
}
