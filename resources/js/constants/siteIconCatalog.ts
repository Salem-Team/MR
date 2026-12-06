export type SiteIconOption = {
  title: string
  value: string
  category: 'accounting' | 'trust' | 'growth' | 'process' | 'contact' | 'general'
  keywords?: string
}

export const SITE_ICON_CATEGORIES: Array<{ value: string; title: string; icon: string }> = [
  { value: 'all', title: 'الكل', icon: 'tabler-layout-grid' },
  { value: 'accounting', title: 'محاسبة وضرائب', icon: 'tabler-calculator' },
  { value: 'trust', title: 'ثقة وحماية', icon: 'tabler-shield-check' },
  { value: 'growth', title: 'نمو وأعمال', icon: 'tabler-trending-up' },
  { value: 'process', title: 'منهجية وعمل', icon: 'tabler-list-check' },
  { value: 'contact', title: 'تواصل', icon: 'tabler-message-circle' },
  { value: 'general', title: 'عامة', icon: 'tabler-apps' },
]

/** مكتبة أيقونات احترافية لمحتوى الموقع العام */
export const SITE_ICON_CATALOG: SiteIconOption[] = [
  // Accounting
  { title: 'محاسبة', value: 'tabler-calculator', category: 'accounting', keywords: 'calc accounting' },
  { title: 'ميزان / امتثال', value: 'tabler-scale', category: 'accounting', keywords: 'compliance law' },
  { title: 'تقارير مالية', value: 'tabler-report-money', category: 'accounting', keywords: 'report finance' },
  { title: 'فواتير', value: 'tabler-file-invoice', category: 'accounting', keywords: 'invoice' },
  { title: 'تحليلات', value: 'tabler-file-analytics', category: 'accounting', keywords: 'analytics' },
  { title: 'إيصال', value: 'tabler-receipt', category: 'accounting', keywords: 'receipt' },
  { title: 'مخطط أعمدة', value: 'tabler-chart-bar', category: 'accounting', keywords: 'chart bar' },
  { title: 'مخطط دائري', value: 'tabler-chart-pie', category: 'accounting', keywords: 'pie' },
  { title: 'اتجاهات تحليل', value: 'tabler-chart-arrows', category: 'accounting', keywords: 'arrows' },
  { title: 'مدرج تكراري', value: 'tabler-chart-histogram', category: 'accounting', keywords: 'histogram' },
  { title: 'عرض تقديمي', value: 'tabler-presentation', category: 'accounting', keywords: 'presentation' },
  { title: 'بنك', value: 'tabler-building-bank', category: 'accounting', keywords: 'bank' },
  { title: 'عملة', value: 'tabler-currency-dollar', category: 'accounting', keywords: 'money dollar' },
  { title: 'ضريبة / نسبة', value: 'tabler-percentage', category: 'accounting', keywords: 'tax percent' },

  // Trust
  { title: 'حماية', value: 'tabler-shield-check', category: 'trust', keywords: 'shield protect' },
  { title: 'سرية مشددة', value: 'tabler-shield-lock', category: 'trust', keywords: 'lock privacy' },
  { title: 'قفل', value: 'tabler-lock', category: 'trust', keywords: 'lock' },
  { title: 'اعتماد', value: 'tabler-certificate', category: 'trust', keywords: 'certificate' },
  { title: 'جائزة', value: 'tabler-award', category: 'trust', keywords: 'award' },
  { title: 'توثيق', value: 'tabler-rosette-discount-check', category: 'trust', keywords: 'verified' },
  { title: 'ثقة', value: 'tabler-heart-handshake', category: 'trust', keywords: 'handshake trust' },
  { title: 'تحقق', value: 'tabler-circle-check', category: 'trust', keywords: 'check ok' },
  { title: 'مستخدم موثوق', value: 'tabler-user-shield', category: 'trust', keywords: 'user shield' },
  { title: 'مراجعة', value: 'tabler-search', category: 'trust', keywords: 'audit search' },

  // Growth
  { title: 'نمو', value: 'tabler-trending-up', category: 'growth', keywords: 'growth up' },
  { title: 'هدف', value: 'tabler-target-arrow', category: 'growth', keywords: 'target' },
  { title: 'هدف مركزي', value: 'tabler-target', category: 'growth', keywords: 'bullseye' },
  { title: 'صاروخ / سرعة', value: 'tabler-rocket', category: 'growth', keywords: 'rocket speed' },
  { title: 'طاقة', value: 'tabler-bolt', category: 'growth', keywords: 'bolt energy' },
  { title: 'حقيبة أعمال', value: 'tabler-briefcase', category: 'growth', keywords: 'briefcase' },
  { title: 'عملاء', value: 'tabler-users', category: 'growth', keywords: 'users clients' },
  { title: 'عميل موثق', value: 'tabler-user-check', category: 'growth', keywords: 'user check' },
  { title: 'مبنى', value: 'tabler-building', category: 'growth', keywords: 'building' },
  { title: 'متجر', value: 'tabler-building-store', category: 'growth', keywords: 'store' },
  { title: 'استشارة', value: 'tabler-bulb', category: 'growth', keywords: 'idea bulb' },
  { title: 'شرارة', value: 'tabler-sparkles', category: 'growth', keywords: 'sparkles' },

  // Process
  { title: 'محادثة', value: 'tabler-message-2', category: 'process', keywords: 'message chat' },
  { title: 'قائمة تحقق', value: 'tabler-clipboard-check', category: 'process', keywords: 'clipboard' },
  { title: 'مهام', value: 'tabler-checklist', category: 'process', keywords: 'checklist' },
  { title: 'قائمة خطوات', value: 'tabler-list-check', category: 'process', keywords: 'steps list' },
  { title: 'تقويم', value: 'tabler-calendar-check', category: 'process', keywords: 'calendar' },
  { title: 'وقت', value: 'tabler-clock-hour-4', category: 'process', keywords: 'time clock' },
  { title: 'أدوات', value: 'tabler-tool', category: 'process', keywords: 'tools' },
  { title: 'إعدادات', value: 'tabler-settings', category: 'process', keywords: 'settings' },
  { title: 'حزمة', value: 'tabler-package', category: 'process', keywords: 'package' },
  { title: 'توصيل', value: 'tabler-truck-delivery', category: 'process', keywords: 'delivery' },

  // Contact
  { title: 'هاتف', value: 'tabler-phone', category: 'contact', keywords: 'phone' },
  { title: 'بريد', value: 'tabler-mail', category: 'contact', keywords: 'email mail' },
  { title: 'محادثة', value: 'tabler-message-circle', category: 'contact', keywords: 'chat' },
  { title: 'دعم', value: 'tabler-headset', category: 'contact', keywords: 'support headset' },
  { title: 'مساعدة', value: 'tabler-lifebuoy', category: 'contact', keywords: 'help' },
  { title: 'موقع', value: 'tabler-map-pin', category: 'contact', keywords: 'location map' },
  { title: 'إرسال', value: 'tabler-send', category: 'contact', keywords: 'send' },
  { title: 'تنبيه', value: 'tabler-bell-ringing', category: 'contact', keywords: 'bell' },

  // General
  { title: 'عالم', value: 'tabler-world', category: 'general', keywords: 'world' },
  { title: 'سطح مكتب', value: 'tabler-device-desktop', category: 'general', keywords: 'desktop' },
  { title: 'سحابة', value: 'tabler-cloud-computing', category: 'general', keywords: 'cloud' },
  { title: 'مسح', value: 'tabler-scan', category: 'general', keywords: 'scan' },
  { title: 'QR', value: 'tabler-qrcode', category: 'general', keywords: 'qr' },
  { title: 'API', value: 'tabler-api', category: 'general', keywords: 'api' },
  { title: 'كود', value: 'tabler-code', category: 'general', keywords: 'code' },
]

export type IconOption = {
  title: string
  value: string
}

/** توافق مع الشاشات القديمة */
export const LANDING_ABOUT_ICON_OPTIONS: IconOption[] = [
  { title: 'افتراضي', value: '' },
  ...SITE_ICON_CATALOG.map(i => ({ title: i.title, value: i.value })),
]

export const LANDING_STATS_ICON_OPTIONS: IconOption[] = [
  { title: 'افتراضي (تلقائي)', value: '' },
  { title: 'مستخدمون', value: 'tabler-users' },
  { title: 'نمو الأعمال', value: 'tabler-trending-up' },
  { title: 'جوائز', value: 'tabler-award' },
  { title: 'تقارير', value: 'tabler-file-analytics' },
  { title: 'فواتير', value: 'tabler-file-invoice' },
  { title: 'تحليلات', value: 'tabler-chart-bar' },
  { title: 'نِسَب', value: 'tabler-chart-pie' },
  { title: 'حماية', value: 'tabler-shield-check' },
  { title: 'اعتماد', value: 'tabler-certificate' },
  { title: 'ثقة', value: 'tabler-heart-handshake' },
  { title: 'خبرة', value: 'tabler-briefcase' },
  { title: 'سرعة', value: 'tabler-rocket' },
  { title: 'دقة', value: 'tabler-target-arrow' },
]

export const LANDING_TRUST_ICON_OPTIONS: IconOption[] = [
  { title: 'بدون أيقونة (اختياري)', value: '' },
  { title: 'حماية', value: 'tabler-shield-check' },
  { title: 'اعتماد', value: 'tabler-certificate' },
  { title: 'سرية', value: 'tabler-lock' },
  { title: 'توثيق', value: 'tabler-rosette-discount-check' },
  { title: 'ثقة', value: 'tabler-heart-handshake' },
  { title: 'التزام', value: 'tabler-circle-check' },
]

export function resolveSiteIconTitle(value: string): string {
  if (!value)
    return 'بدون أيقونة'
  const found = SITE_ICON_CATALOG.find(i => i.value === value)
  return found?.title || value.replace(/^tabler-/, '')
}
