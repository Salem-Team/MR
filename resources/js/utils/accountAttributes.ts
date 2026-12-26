export const activityTypeOptions = [
  { title: 'تشغيلي', value: 'operating' },
  { title: 'استثماري', value: 'investing' },
  { title: 'تمويلي', value: 'financing' },
  { title: 'أخرى', value: 'other' },
]

export const costCenterPolicyOptions = [
  { title: 'اختياري', value: 'optional' },
  { title: 'إلزامي', value: 'required' },
  { title: 'غير مقبول', value: 'not_accepted' },
]

export const analysisTypeOptions = [
  { title: 'عام', value: 'general' },
  { title: 'خاص', value: 'special' },
]

export const statementImpactOptions = [
  { title: 'الميزانية العمومية', value: 'balance_sheet' },
  { title: 'قائمة الدخل', value: 'income_statement' },
  { title: 'قائمة التدفقات النقدية', value: 'cash_flow' },
  { title: 'قائمة حقوق الملكية', value: 'equity_changes' },
]

/** الإيراد والمصروف: قائمة الدخل. باقي الأنواع: الميزانية */
export const statementImpactOptionsFor = (accountType: string) =>
  statementImpactOptions.filter(o => [defaultStatementImpact(accountType), 'cash_flow', 'equity_changes'].includes(o.value))

export const attributeLabel = (options: Array<{ title: string; value: string }>, value: string | null | undefined) =>
  options.find(o => o.value === value)?.title ?? '—'

export const activityLabel = (account: { activity_type?: string | null; activity_type_other?: string | null }) =>
  (account.activity_type === 'other' && account.activity_type_other) || attributeLabel(activityTypeOptions, account.activity_type)

export const defaultStatementImpact = (accountType: string) =>
  ['revenue', 'expenses'].includes(accountType) ? 'income_statement' : 'balance_sheet'
