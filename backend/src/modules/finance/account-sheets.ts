/** The columns of the chart of accounts as a file: the one that goes out is the one that comes back in. App\\Imports\\ChartOfAccountsImport. */
export const COLUMNS = {
  account_code: 'رقم الحساب', account_name: 'اسم الحساب *', parent_code: 'رقم الحساب العام', account_type: 'النوع', opening_balance: 'الرصيد الافتتاحي', branch: 'الفرع', cost_center_policy: 'مركز التكلفة', is_active: 'الحالة',
  analysis_type: 'نوع التحليل', activity_type: 'نوع النشاط', activity_type_other: 'اسم النشاط الآخر', statement_impact: 'يظهر في', accepts_costs: 'يقبل التكاليف', description: 'الوصف',
} as const;
export const ANALYSIS_COLUMNS = { account_code: 'رقم الحساب', general: 'التحليل العام', special: 'التحليل الخاص' } as const;
