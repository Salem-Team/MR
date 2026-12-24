const LETTERS: Record<string, string> = {
  ا: 'a',
  أ: 'a',
  إ: 'e',
  آ: 'a',
  ب: 'b',
  ت: 't',
  ث: 'th',
  ج: 'g',
  ح: 'h',
  خ: 'kh',
  د: 'd',
  ذ: 'z',
  ر: 'r',
  ز: 'z',
  س: 's',
  ش: 'sh',
  ص: 's',
  ض: 'd',
  ط: 't',
  ظ: 'z',
  ع: 'a',
  غ: 'gh',
  ف: 'f',
  ق: 'q',
  ك: 'k',
  ل: 'l',
  م: 'm',
  ن: 'n',
  ه: 'h',
  ة: 'a',
  و: 'o',
  ؤ: 'o',
  ي: 'y',
  ى: 'a',
  ئ: 'e',
  ء: '',
}
/** Words that say what kind of company it is, not its name. */
const GENERIC = /^(شركة|شركه|مؤسسة|مؤسسه|مجموعة|مجموعه|مكتب|co|company|ltd|llc|inc|group|the)$/i

/** "شركة النخبة للمقاولات" → "nkhba": a short subdomain from the name; one more word when the first is too short. */
export function suggestSlug(name: string): string {
  const words = name.trim().split(/[\s.,_/&()-]+/).filter(w => w && !GENERIC.test(w))
  const latin = words
    .map(w => (/^ال.{2,}/.test(w) ? w.slice(2) : w))
    .map(w => [...w.toLowerCase()].map(c => LETTERS[c] ?? c).join('').replace(/[^a-z0-9]/g, ''))
    .filter(Boolean)
  return (latin[0]?.length >= 4 ? latin[0] : latin.slice(0, 2).join('-')).slice(0, 30) || ''
}
