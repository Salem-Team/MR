export const GENDERS: Record<string, string> = { male: 'ذكر', female: 'أنثى' }

export const MARITAL_STATUSES: Record<string, string> = {
  single: 'أعزب',
  married: 'متزوج',
  divorced: 'مطلق',
  widowed: 'أرمل',
}

export const toOptions = (map: Record<string, string>) => Object.entries(map).map(([value, title]) => ({ value, title }))

export function ageFrom(dateOfBirth?: string | null): number | null {
  if (!dateOfBirth)
    return null
  const born = new Date(dateOfBirth)
  const now = new Date()
  const beforeBirthday = now.getMonth() < born.getMonth() || (now.getMonth() === born.getMonth() && now.getDate() < born.getDate())
  const age = now.getFullYear() - born.getFullYear() - (beforeBirthday ? 1 : 0)
  return Number.isNaN(age) ? null : age
}
