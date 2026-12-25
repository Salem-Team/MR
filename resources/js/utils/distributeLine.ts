export type DistributeMode = 'percent' | 'value'

/** يقسم المبلغ على الأوزان بالقرش، والباقي من التقريب على آخر جزء فيبقى المجموع كما هو. */
export function splitByWeights(total: number, weights: number[]): number[] {
  const cents = Math.round(total * 100)
  const sum = weights.reduce((s, w) => s + w, 0)
  let used = 0

  return weights.map((w, i) => {
    const part = i === weights.length - 1 ? cents - used : Math.round((cents * w) / sum)
    used += part

    return part / 100
  })
}

/** رسالة الخطأ، أو فارغ إن كان التوزيع صالحاً. */
export function distributionError(total: number, mode: DistributeMode, values: number[]): string {
  if (values.length < 2)
    return 'أضف جزأين على الأقل'
  if (values.some(v => !(v > 0)))
    return 'كل جزء يجب أن يكون أكبر من صفر'

  const expected = mode === 'percent' ? 100 : total
  const sum = values.reduce((s, v) => s + v, 0)
  if (Math.abs(sum - expected) >= 0.005)
    return `المجموع ${sum.toFixed(2)} والمطلوب ${expected.toFixed(2)}`

  const parts = splitByWeights(total, values)

  return parts.some(p => p <= 0) ? 'المبلغ أصغر من أن يقسم على هذه الأجزاء' : ''
}
