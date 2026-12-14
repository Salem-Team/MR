const list: Array<[string, string]> = [
  ['مصر', '+20'], ['السعودية', '+966'], ['الإمارات', '+971'], ['الكويت', '+965'], ['قطر', '+974'], ['البحرين', '+973'],
  ['عُمان', '+968'], ['الأردن', '+962'], ['فلسطين', '+970'], ['لبنان', '+961'], ['سوريا', '+963'], ['العراق', '+964'],
  ['اليمن', '+967'], ['ليبيا', '+218'], ['السودان', '+249'], ['تونس', '+216'], ['الجزائر', '+213'], ['المغرب', '+212'],
  ['تركيا', '+90'], ['أمريكا / كندا', '+1'], ['بريطانيا', '+44'], ['ألمانيا', '+49'], ['فرنسا', '+33'], ['إيطاليا', '+39'],
]

export const dialCountries = list.map(([name, value]) => ({ title: `${name} (${value})`, value }))

/** عكس fullPhone للتعديل. رقم قديم بدون كود أو بكود غير معروف يرجع كما هو. */
export function splitPhone(phone?: string | null): { code: string; local: string } {
  const s = String(phone || '')
  const code = list.map(([, c]) => c).find(c => s.startsWith(c))

  return code ? { code, local: s.slice(code.length).trim() } : { code: '+20', local: s }
}

/** كود الدولة + الرقم المحلي بدون صفر البداية. رقم مكتوب بـ + أو 00 يُحفظ كما هو. */
export function fullPhone(code: string, input: string): string {
  const s = String(input || '')
    .replace(/[٠-٩]/g, d => String(d.charCodeAt(0) - 0x0660))
    .replace(/[^\d+]/g, '')

  const international = s.startsWith('+') || s.startsWith('00')
  const digits = s.replace(/\+/g, '').replace(/^0+/, '')
  if (!digits)
    return ''

  return (international ? '+' : code) + digits
}
