/** Normalize phone digits for tel:/wa.me (Egypt-friendly). */
export function normalizePhoneDigits(phone?: string | null): string | null {
  const digits = String(phone || '').replace(/\D/g, '')
  if (!digits)
    return null
  if (digits.startsWith('00'))
    return digits.slice(2)
  if (digits.startsWith('0'))
    return `20${digits.slice(1)}`
  return digits
}

export function telHref(phone?: string | null): string | null {
  const n = normalizePhoneDigits(phone)
  return n ? `tel:+${n}` : null
}

export function whatsappHref(phone?: string | null): string | null {
  const n = normalizePhoneDigits(phone)
  return n ? `https://wa.me/${n}` : null
}
