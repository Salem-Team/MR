const list: Array<[string, string, string]> = [
  ['مصر', '+20', 'eg'], ['السعودية', '+966', 'sa'], ['الإمارات', '+971', 'ae'], ['الكويت', '+965', 'kw'], ['قطر', '+974', 'qa'], ['البحرين', '+973', 'bh'],
  ['عُمان', '+968', 'om'], ['الأردن', '+962', 'jo'], ['فلسطين', '+970', 'ps'], ['لبنان', '+961', 'lb'], ['سوريا', '+963', 'sy'], ['العراق', '+964', 'iq'],
  ['اليمن', '+967', 'ye'], ['ليبيا', '+218', 'ly'], ['السودان', '+249', 'sd'], ['تونس', '+216', 'tn'], ['الجزائر', '+213', 'dz'], ['المغرب', '+212', 'ma'],
  ['تركيا', '+90', 'tr'], ['أمريكا / كندا', '+1', 'us'], ['بريطانيا', '+44', 'gb'], ['ألمانيا', '+49', 'de'], ['فرنسا', '+33', 'fr'], ['إيطاليا', '+39', 'it'],
]

export const dialCountries = list.map(([name, value, iso]) => ({ title: `${name} (${value})`, value, flag: `https://flagcdn.com/${iso}.svg` }))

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
