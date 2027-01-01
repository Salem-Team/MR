import { float, round } from './numbers';

const SMALL = ['صفر', 'واحد', 'إثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة', 'إحدى عشر', 'إثنا عشر'];
const TENS = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];
const LARGE = [[1e15, 'كوادرليون'], [1e12, 'ترليون'], [1e9, 'مليار'], [1e6, 'مليون']] as const;

/** A whole number in Arabic words, by the rules of ICU that PHP's NumberFormatter follows. `counting`: in front of "thousand", "million"… */
export function spell(n: number, counting = false): string {
  const then = (words: string, rest: number) => (rest ? `${words} و${spell(rest, counting)}` : words);
  if (n < 13) return SMALL[n]!;
  if (n < 20) return `${SMALL[n - 10]!} عشر`;
  if (n < 100) return n % 10 ? `${SMALL[n % 10]!} و${TENS[Math.floor(n / 10)]!}` : TENS[n / 10]!;
  if (n < 1000) { const hundreds = Math.floor(n / 100); return then(hundreds === 1 ? 'مائة' : hundreds === 2 ? 'مائتان' : `${SMALL[hundreds]!} مائة`, n % 100); }
  if (n < 1e6) { const thousands = Math.floor(n / 1000); return then(thousands === 1 ? 'ألف' : thousands === 2 ? (counting ? 'ألفي' : 'ألفين') : thousands < 11 ? `${SMALL[thousands]!} آلاف` : `${spell(thousands, true)} ألف`, n % 1000); }
  const [size, name] = LARGE.find(([least]) => n >= least)!;
  const times = Math.floor(n / size);
  return then(times === 1 ? name : `${spell(times, true)} ${name}`, n % size);
}

const CURRENCIES: Record<string, [unit: string, fraction: string]> = {
  EGP: ['جنيهاً مصرياً', 'قرشاً'], SAR: ['ريالاً سعودياً', 'هللة'], AED: ['درهماً إماراتياً', 'فلساً'], KWD: ['ديناراً كويتياً', 'فلساً'], QAR: ['ريالاً قطرياً', 'درهماً'], USD: ['دولاراً أمريكياً', 'سنتاً'], EUR: ['يورو', 'سنتاً'], GBP: ['جنيهاً إسترلينياً', 'بنساً'],
};
/** A sum as it is written on papers: «فقط … جنيهاً مصرياً لا غير». App\Support\Money\ArabicAmountWords. */
export function amountInWords(amount: unknown, currency: string | null): string {
  const value = round(float(amount));
  if (value <= 0) return '';
  const whole = Math.floor(value);
  const fraction = Math.round((value - whole) * 100);
  const [unit, part] = CURRENCIES[(currency ?? '').toUpperCase()] ?? [currency ?? '', ''];
  return ['فقط', spell(whole), unit, ...(fraction && part ? [`و${spell(fraction)}`, part] : []), 'لا غير'].filter(Boolean).join(' ')
    .replace(/(ثلاث|أربع|خمس|ست|سبع|تسع)ة مائة/g, '$1مائة').replaceAll('ثمانية مائة', 'ثمانمائة').replace(/\s+/g, ' ');
}
