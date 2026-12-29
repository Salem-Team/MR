export const APPLICANT_STATUSES: Record<string, { title: string; color: string }> = {
  new: { title: 'جديد', color: 'info' },
  screening: { title: 'فرز', color: 'secondary' },
  interview: { title: 'مقابلة', color: 'warning' },
  offer: { title: 'عرض وظيفي', color: 'primary' },
  hired: { title: 'تم التعيين', color: 'success' },
  rejected: { title: 'مرفوض', color: 'error' },
}

export const statusOptions = Object.entries(APPLICANT_STATUSES).map(([value, s]) => ({ value, title: s.title }))
