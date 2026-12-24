export interface PlatformTenant {
  id: number
  name: string
  slug: string
  domain: string | null
  primary_color: string
  secondary_color: string
  accent_color: string
  modules: string[]
  plan: Plan
  months: number | null
  error: string | null
  owner_name: string
  owner_email: string
  state: 'active' | 'grace' | 'expired' | 'suspended' | 'provisioning' | 'failed'
  logo_url: string | null
  host: string
  url: string
  starts_at: string
  ends_at: string | null
  days_left: number | null
}

export type Plan = 'lifetime' | 'monthly' | 'yearly' | 'custom'

export const PLANS: { value: Plan; title: string }[] = [
  { value: 'lifetime', title: 'مدى الحياة' },
  { value: 'monthly', title: 'شهري' },
  { value: 'yearly', title: 'سنوي' },
  { value: 'custom', title: 'عدد شهور' },
]

export function planLabel(t: Pick<PlatformTenant, 'plan' | 'months'>): string {
  return t.plan === 'custom' ? `${t.months} شهر` : PLANS.find(p => p.value === t.plan)!.title
}
