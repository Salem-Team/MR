/** تنسيق الأرقام في صفحتي «نظرة عامة»: أرقام 0-9 كباقي النظام (الصفر العربي يظهر كنقطة). */
export const formatNumber = (value: number) => new Intl.NumberFormat('ar-EG-u-nu-latn', { maximumFractionDigits: 0 }).format(value)

export const formatCompact = (value: number) => new Intl.NumberFormat('ar-EG-u-nu-latn', { notation: 'compact', maximumFractionDigits: 1 }).format(value)

export function formatMoney(value: number, currency = 'EGP') {
  return new Intl.NumberFormat('ar-EG-u-nu-latn', { style: 'currency', currency, maximumFractionDigits: 0 }).format(value)
}

export function formatDay(value: string) {
  return new Intl.DateTimeFormat('ar-EG-u-nu-latn', { day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(`${value}T00:00:00`))
}

/** مبلغ بقرشين للجداول المالية. */
export function money(value: number | string | null | undefined) {
  return Number(value ?? 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

export const today = () => new Date().toLocaleDateString('en-CA')

/** {value: title} من الباكند إلى عناصر قائمة. */
export const toItems = (options: Record<string, string>) => Object.entries(options).map(([value, title]) => ({ value, title }))

export const accountTypes: Record<string, string> = { assets: 'الأصول', liabilities: 'الخصوم', equity: 'حقوق الملكية', revenue: 'الإيرادات', expenses: 'المصروفات' }
