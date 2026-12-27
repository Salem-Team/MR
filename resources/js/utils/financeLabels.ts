// للعرض فقط: القيم المخزنة تبقى كما هي، وغير المعروف (مثل بنود المقايسة) يظهر كما هو
const label = (map: Record<string, string>) => (value: string | null | undefined) => (value ? map[value] ?? value : '—')

export const expenseCategoryLabel = label({
  operating: 'مصروفات تشغيلية',
  administrative: 'مصروفات إدارية',
  marketing: 'مصروفات تسويقية',
  maintenance: 'مصروفات صيانة',
  travel: 'مصروفات سفر',
  other: 'مصروفات أخرى',
})

export const entryTypeLabel = label({
  Manual: 'يدوي',
  Adjustment: 'تسوية',
  Closing: 'إقفال',
  AutoExpense: 'تلقائي - مصروف',
  AutoPayment: 'تلقائي - تحصيل/سداد',
  AutoPayroll: 'تلقائي - رواتب',
  AutoSales: 'تلقائي - مبيعات',
})

export const accountTypeLabel = label({
  assets: 'الأصول',
  liabilities: 'الخصوم',
  equity: 'حقوق الملكية',
  revenue: 'الإيرادات',
  expenses: 'المصروفات',
})
