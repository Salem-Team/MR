const list: Array<[string, string, string, string]> = [
  ['مصر', '+20', 'eg', '10 1234 5678'], ['السعودية', '+966', 'sa', '50 123 4567'], ['الإمارات', '+971', 'ae', '50 123 4567'], ['الكويت', '+965', 'kw', '500 12345'], ['قطر', '+974', 'qa', '3312 3456'], ['البحرين', '+973', 'bh', '3600 1234'],
  ['عُمان', '+968', 'om', '9212 3456'], ['الأردن', '+962', 'jo', '7 9012 3456'], ['فلسطين', '+970', 'ps', '59 912 3456'], ['لبنان', '+961', 'lb', '71 123 456'], ['سوريا', '+963', 'sy', '944 567 890'], ['العراق', '+964', 'iq', '791 234 5678'],
  ['اليمن', '+967', 'ye', '712 345 678'], ['ليبيا', '+218', 'ly', '91 234 5678'], ['السودان', '+249', 'sd', '91 123 1234'], ['تونس', '+216', 'tn', '20 123 456'], ['الجزائر', '+213', 'dz', '551 23 45 67'], ['المغرب', '+212', 'ma', '650 123456'],
  ['تركيا', '+90', 'tr', '501 234 56 78'], ['أمريكا / كندا', '+1', 'us', '201 555 0123'], ['بريطانيا', '+44', 'gb', '7400 123456'], ['ألمانيا', '+49', 'de', '1512 3456789'], ['فرنسا', '+33', 'fr', '6 12 34 56 78'], ['إيطاليا', '+39', 'it', '312 345 6789'],
]

export const dialCountries = list.map(([name, value, iso, example]) => ({ title: `${name} (${value})`, value, example, flag: `https://flagcdn.com/${iso}.svg` }))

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
