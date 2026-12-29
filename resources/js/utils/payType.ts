export type PayType = 'monthly' | 'daily' | 'hourly'

export const payTypeOptions = [
  { title: 'مرتب شهري', value: 'monthly' },
  { title: 'باليومية', value: 'daily' },
  { title: 'بالساعة', value: 'hourly' },
]

export function payUnit(type?: PayType) {
  return ({ daily: ' / يوم', hourly: ' / ساعة' } as Record<string, string>)[type ?? ''] ?? ''
}

/** undefined للشهري: الحقل يبقى "الراتب الأساسي". */
export function payRateLabel(type?: PayType) {
  return ({ daily: 'سعر اليومية', hourly: 'سعر الساعة' } as Record<string, string | undefined>)[type ?? '']
}

export function payTypeHint(type?: PayType) {
  return ({
    daily: 'المرتب = عدد أيام الحضور × سعر اليومية، وعلى المشاريع باليوم',
    hourly: 'المرتب = عدد ساعات الحضور × سعر الساعة، وعلى المشاريع بالساعة',
  } as Record<string, string>)[type ?? ''] ?? 'مرتب ثابت كل شهر'
}
