/**
 * Neutral local fallbacks for public/demo surfaces when CMS data is empty.
 * Company display name comes from useBranding() — do not hardcode product names here.
 * Tenant-specific contact/services must come from the database after install/sync.
 */

export const COMPANY = {
  /** @deprecated Prefer useBranding().displayName — kept as neutral fallback for local/static refs */
  name: 'Default Company',
  nameShort: 'Company',
  tagline: 'Business management platform',
} as const

/** Branch with address and optional Google Maps embed URL */
export interface Branch {
  id: string
  label: string
  labelEn?: string
  address: string
  /** Optional: Google Maps embed or place URL for "عرض على الخريطة" */
  mapUrl?: string
}

/** Empty by default — ROOTK/CMS seed real branches per tenant. */
export const BRANCHES: Branch[] = []

/** Phone entry: display label (optional) and number for tel: link */
export interface PhoneEntry {
  label?: string
  number: string
  /** Normalized for tel: (digits only or with +) */
  tel: string
}

export const PHONES = {
  mobile: [] as PhoneEntry[],
  landline: [] as PhoneEntry[],
} as const

/** Neutral placeholder only — prefer CMS site_contact_infos.email */
export const EMAIL = 'contact@example.com'

/** Single source for mailto */
export function mailtoLink(): string {
  return `mailto:${EMAIL}`
}

/** All phone numbers flattened for footer/contact (mobile first, then landlines) */
export function allPhonesForDisplay(): { number: string; tel: string; label?: string }[] {
  return [
    ...PHONES.mobile,
    ...PHONES.landline,
  ]
}

// ─── Services (API-ready schema: id, title, category, description) ───

export interface ServiceItem {
  id: string
  title: string
  /** Short label for chips/cards */
  label: string
  description: string
  category: string
  /** Icon name (e.g. tabler-report-money) */
  icon?: string
}

/** Category id used for grouping; display name for UI */
export const SERVICE_CATEGORIES: Record<string, string> = {
  operations: 'العمليات',
  consulting: 'الاستشارات',
  support: 'الدعم',
  other: 'خدمات أخرى',
}

/** Industry-neutral demo catalog used only when CMS services are empty. */
export const SERVICES: ServiceItem[] = [
  {
    id: 'operations',
    title: 'إدارة العمليات',
    label: 'العمليات',
    description: 'تنظيم ومتابعة العمليات اليومية بمعايير واضحة وقابلة للقياس.',
    category: 'operations',
    icon: 'tabler-briefcase',
  },
  {
    id: 'consulting',
    title: 'الاستشارات',
    label: 'الاستشارات',
    description: 'حلول استشارية تساعد الفرق على اتخاذ قرارات أفضل ونمو مستدام.',
    category: 'consulting',
    icon: 'tabler-bulb',
  },
  {
    id: 'reporting',
    title: 'التقارير والتحليل',
    label: 'التقارير',
    description: 'تقارير ولوحات متابعة تساعد على متابعة الأداء بوضوح.',
    category: 'operations',
    icon: 'tabler-chart-bar',
  },
  {
    id: 'support',
    title: 'دعم العملاء',
    label: 'الدعم',
    description: 'قنوات دعم ومتابعة تضمن تجربة سلسة للعملاء والفرق الداخلية.',
    category: 'support',
    icon: 'tabler-headset',
  },
]

/** Group services by category for display */
export function servicesByCategory(): Record<string, ServiceItem[]> {
  const map: Record<string, ServiceItem[]> = {}
  for (const s of SERVICES) {
    if (!map[s.category])
      map[s.category] = []
    map[s.category].push(s)
  }
  return map
}
