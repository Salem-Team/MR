<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { useBranding } from '@/composables/useBranding'
import { useIntersectionObserver, useWindowScroll } from '@vueuse/core'
import { route } from 'ziggy-js'

import { BRANCHES, EMAIL, PHONES, SERVICES } from '@/data/business'
import RootkMarkIcon from '@/components/RootkMarkIcon.vue'

definePage({
  meta: {
    layout: 'blank',
    public: true,
  },
})


const { displayName, logoUrl, branding, releaseVersion } = useBranding()
defineOptions({ inheritAttrs: false })

const page = usePage()

/** مسجّل دخول: يظهر رابط «لوحة التحكم» بدل «تسجيل الدخول» — بدون إجبار التوجيه بعيداً عن اللاندينغ */
const authUser = computed(() => {
  const u = (page.props as { auth?: { user?: Record<string, unknown> | null } }).auth?.user
  return u && typeof u === 'object' && u !== null ? u : null
})

const isLoggedIn = computed(() => {
  const id = authUser.value?.id
  return id != null && id !== ''
})

const loggedInDisplayName = computed(() => {
  const u = authUser.value
  if (!u)
    return ''
  const name = typeof u.name === 'string' ? u.name.trim() : ''
  if (name)
    return name
  const email = typeof u.email === 'string' ? u.email.trim() : ''
  return email || 'مستخدم'
})

const loggedInInitials = computed(() => {
  const n = loggedInDisplayName.value
  if (!n)
    return '؟'
  const parts = n.split(/\s+/).filter(Boolean)
  if (parts.length >= 2)
    return (parts[0][0] + parts[1][0]).toUpperCase().slice(0, 2)
  return n.slice(0, 2).toUpperCase()
})

const siteContactInfos = computed(() => (page.props.siteContactInfos as any[]) ?? [])
const siteServices = computed(() => (page.props.siteServices as any[]) ?? [])
const landingTrustHeadingProp = computed(() => (page.props.landingTrustHeading as string) || '')
interface LandingTrustedPartnerPayload { id?: number; name: string; show_name?: boolean; icon?: string | null; logo_url?: string | null }
const landingTrustedPartnersProp = computed(() => (page.props.landingTrustedPartners as LandingTrustedPartnerPayload[]) ?? [])

interface LandingArticleTeaser {
  id: number
  title: string
  slug: string
  meta_description: string | null
  published_at: string | null
  cover_image_url: string | null
  category?: string | null
  is_free?: boolean
  formatted_price?: string | null
}

const landingResourceArticles = computed(() => (page.props.landingResourceArticles as LandingArticleTeaser[]) ?? [])
const landingArticlesSectionLabel = computed(() => String((page.props as { landingArticlesSectionLabel?: string }).landingArticlesSectionLabel || '').trim() || 'المقالات')
const landingArticlesSectionDescription = computed(() => {
  const d = (page.props as { landingArticlesSectionDescription?: string | null }).landingArticlesSectionDescription
  return typeof d === 'string' && d.trim() !== '' ? d.trim() : ''
})

interface LandingStatPublic {
  icon: string
  value_prefix: string
  value_number: number | null
  value_suffix: string
  value_static: string | null
  title: string
  description: string | null
}

interface LandingStatsSectionPublic {
  is_visible: boolean
  eyebrow: string
  heading: string
  subheading: string | null
  trust_bar_items: Array<{ icon: string; text: string }>
}

const landingStatsSectionProp = computed(
  () => (page.props as { landingStatsSection?: LandingStatsSectionPublic | null }).landingStatsSection ?? null,
)
const landingStatsItemsProp = computed(
  () => (page.props as { landingStatsItems?: LandingStatPublic[] }).landingStatsItems ?? [],
)
const landingStatsFromCms = computed(
  () => !!(page.props as { landingStatsFromCms?: boolean }).landingStatsFromCms,
)
const landingStatsTableHasRows = computed(
  () => !!(page.props as { landingStatsTableHasRows?: boolean }).landingStatsTableHasRows,
)

interface LandingAboutHighlight { icon: string; label: string }
interface LandingAboutSectionPublic {
  is_visible: boolean
  why_is_visible?: boolean
  eyebrow: string
  title: string
  subtitle: string | null
  body: string | null
  cta_label: string | null
  cta_href: string | null
  visual_brand_label: string | null
  visual_tagline?: string | null
  highlights: LandingAboutHighlight[]
  why_eyebrow: string
  why_title: string
  why_subtitle: string | null
  hero_title?: string | null
  hero_subtitle?: string | null
  hero_cta_primary_label?: string | null
  hero_cta_primary_href?: string | null
  hero_cta_secondary_label?: string | null
  hero_cta_secondary_href?: string | null
  services_eyebrow?: string | null
  services_title?: string | null
  services_subtitle?: string | null
  services_cta_label?: string | null
  process_eyebrow?: string | null
  process_title?: string | null
  process_subtitle?: string | null
  cta_title?: string | null
  cta_subtitle?: string | null
  cta_button_label?: string | null
  cta_button_href?: string | null
  contact_eyebrow?: string | null
  contact_title?: string | null
  contact_subtitle?: string | null
  contact_form_intro?: string | null
  sticky_cta_text?: string | null
  articles_eyebrow?: string | null
}
interface LandingFeaturePublic {
  icon: string
  title: string
  desc: string | null
}
interface LandingProcessPublic {
  step: number
  icon: string
  title: string
  desc: string | null
}

const landingAboutSectionProp = computed(
  () => (page.props as { landingAboutSection?: LandingAboutSectionPublic | null }).landingAboutSection ?? null,
)
const landingFeatureItemsProp = computed(
  () => (page.props as { landingFeatureItems?: LandingFeaturePublic[] }).landingFeatureItems ?? [],
)
const landingProcessStepsProp = computed(
  () => (page.props as { landingProcessSteps?: LandingProcessPublic[] }).landingProcessSteps ?? [],
)

const DEFAULT_ABOUT_HIGHLIGHTS: LandingAboutHighlight[] = [
  { icon: 'tabler-award', label: 'خبرة عملية' },
  { icon: 'tabler-chart-arrows', label: 'دقة عالية' },
  { icon: 'tabler-shield-lock', label: 'سرية تامة' },
]

const aboutSectionVisible = computed(() => landingAboutSectionProp.value?.is_visible !== false)
const whySectionVisible = computed(() => landingAboutSectionProp.value?.why_is_visible !== false)

const aboutEyebrow = computed(() => landingAboutSectionProp.value?.eyebrow?.trim() || 'عن الشركة')
const aboutTitle = computed(() => landingAboutSectionProp.value?.title?.trim() || 'من نحن')
const aboutSubtitle = computed(() => landingAboutSectionProp.value?.subtitle?.trim() || 'شريكك الموثوق في إدارة الأعمال')
const aboutBody = computed(() => {
  const fromCms = landingAboutSectionProp.value?.body?.trim()
  if (fromCms)
    return fromCms
  return `${displayName.value} يقدم حلولاً احترافية لإدارة العمليات والخدمات تساعد الشركات والمؤسسات على النمو بثقة ووضوح.`
})
const aboutCtaLabel = computed(() => landingAboutSectionProp.value?.cta_label?.trim() || 'استكشف خدماتنا')
const aboutCtaHref = computed(() => landingAboutSectionProp.value?.cta_href?.trim() || '#services')
const aboutVisualBrand = computed(() => {
  const custom = landingAboutSectionProp.value?.visual_brand_label?.trim()
  if (custom)
    return custom
  return displayName.value
})
const aboutVisualTagline = computed(() => landingAboutSectionProp.value?.visual_tagline?.trim() || 'عمليات · استشارات · دعم')
const aboutHighlights = computed(() => {
  const fromCms = landingAboutSectionProp.value?.highlights
  if (Array.isArray(fromCms) && fromCms.length > 0)
    return fromCms.filter(h => (h?.label || '').trim() !== '')
  return DEFAULT_ABOUT_HIGHLIGHTS
})

const whyEyebrow = computed(() => landingAboutSectionProp.value?.why_eyebrow?.trim() || 'لماذا نحن')
const whyTitle = computed(() => {
  const t = landingAboutSectionProp.value?.why_title?.trim()
  return t || `لماذا تختار ${displayName.value}`
})
const whySubtitle = computed(() => landingAboutSectionProp.value?.why_subtitle?.trim() || 'قيمنا ومزايا نلتزم بها في كل تعامل')

const heroTitle = computed(() => landingAboutSectionProp.value?.hero_title?.trim() || 'شريكك للنمو بثقة')
const heroSubtitle = computed(() => landingAboutSectionProp.value?.hero_subtitle?.trim() || 'منصة إدارة أعمال بمعايير مؤسسية تدعم قرارك.')
const heroCtaPrimaryLabel = computed(() => landingAboutSectionProp.value?.hero_cta_primary_label?.trim() || 'احجز استشارة مجانية')
const heroCtaPrimaryHref = computed(() => landingAboutSectionProp.value?.hero_cta_primary_href?.trim() || '#contact')
const heroCtaSecondaryLabel = computed(() => landingAboutSectionProp.value?.hero_cta_secondary_label?.trim() || 'استكشف خدماتنا')
const heroCtaSecondaryHref = computed(() => landingAboutSectionProp.value?.hero_cta_secondary_href?.trim() || '#services')

const servicesEyebrow = computed(() => landingAboutSectionProp.value?.services_eyebrow?.trim() || 'ما نقدّمه')
const servicesTitle = computed(() => landingAboutSectionProp.value?.services_title?.trim() || 'خدماتنا')
const servicesSubtitle = computed(() => landingAboutSectionProp.value?.services_subtitle?.trim() || 'حلول شاملة تلبي احتياجات عملك')
const servicesCtaLabel = computed(() => landingAboutSectionProp.value?.services_cta_label?.trim() || 'احجز استشارة مجانية')

const processEyebrow = computed(() => landingAboutSectionProp.value?.process_eyebrow?.trim() || 'منهجيتنا')
const processTitle = computed(() => landingAboutSectionProp.value?.process_title?.trim() || 'خطوات العمل')
const processSubtitle = computed(() => landingAboutSectionProp.value?.process_subtitle?.trim() || 'مسار واضح من الاستشارة حتى التوصيات — بمعايير مهنية عالية')

const bandCtaTitle = computed(() => landingAboutSectionProp.value?.cta_title?.trim() || 'ابدأ الآن في تطوير أعمالك')
const bandCtaSubtitle = computed(() => landingAboutSectionProp.value?.cta_subtitle?.trim() || 'استشارة مهنية من خبراء يفهمون نمو أعمالك')
const bandCtaButtonLabel = computed(() => landingAboutSectionProp.value?.cta_button_label?.trim() || 'احجز استشارة الآن')
const bandCtaButtonHref = computed(() => landingAboutSectionProp.value?.cta_button_href?.trim() || '#contact')

const contactEyebrow = computed(() => landingAboutSectionProp.value?.contact_eyebrow?.trim() || 'تواصل معنا')
const contactTitleCms = computed(() => landingAboutSectionProp.value?.contact_title?.trim() || 'ابدأ محادثة مهنية معنا')
const contactSubtitleCms = computed(() => landingAboutSectionProp.value?.contact_subtitle?.trim() || 'أرسل استفسارك وسنعود إليك بسرعة وسرية تامة')
const contactFormIntro = computed(() => landingAboutSectionProp.value?.contact_form_intro?.trim() || 'املأ الحقول أدناه وسنتواصل معك في أسرع وقت ممكن.')
const stickyCtaText = computed(() => landingAboutSectionProp.value?.sticky_cta_text?.trim() || 'احصل على استشارة مجانية')
const articlesEyebrow = computed(() => landingAboutSectionProp.value?.articles_eyebrow?.trim() || 'معرفة عملية')

const DEFAULT_FEATURES: LandingFeaturePublic[] = [
  { icon: 'tabler-award', title: 'خبرة عملية', desc: 'فريق متخصص بخبرة سنوات في خدمة العملاء.' },
  { icon: 'tabler-chart-arrows', title: 'دقة عالية', desc: 'نضمن جودة المخرجات والتقارير.' },
  { icon: 'tabler-scale', title: 'التزام مهني', desc: 'العمل وفق أفضل الممارسات والمعايير.' },
  { icon: 'tabler-shield-lock', title: 'سرية البيانات', desc: 'حماية كاملة لبيانات العملاء.' },
]

const DEFAULT_PROCESS: LandingProcessPublic[] = [
  { step: 1, icon: 'tabler-message-2', title: 'استشارة أولية', desc: 'نستمع لاحتياجاتك ونحدد نطاق الخدمة والجدول الزمني المناسب' },
  { step: 2, icon: 'tabler-chart-histogram', title: 'تحليل وتنظيم', desc: 'مراجعة المتطلبات وتنظيم العمل وفق خطة واضحة' },
  { step: 3, icon: 'tabler-file-invoice', title: 'تنفيذ وتوثيق', desc: 'تنفيذ المهام مع توثيق شفاف للمخرجات' },
  { step: 4, icon: 'tabler-clipboard-check', title: 'مراجعة ومتابعة', desc: 'مراجعة النتائج وتقديم التوصيات مع متابعة مستمرة' },
]

const DEFAULT_STATS_FALLBACK: LandingStatPublic[] = [
  { icon: 'tabler-users', value_prefix: '+', value_number: 500, value_suffix: '', value_static: null, title: 'عميل راضٍ', description: 'شركات وأفراد يثقون بنا' },
  { icon: 'tabler-award', value_prefix: '+', value_number: 10, value_suffix: '', value_static: null, title: 'سنوات خبرة', description: 'في خدمة العملاء ونمو الأعمال' },
  { icon: 'tabler-file-invoice', value_prefix: '+', value_number: 5000, value_suffix: '', value_static: null, title: 'مشروع مُنجَز', description: 'عمليات وتقارير ومتابعة بمعايير واضحة' },
  { icon: 'tabler-heart-handshake', value_prefix: '', value_number: 98, value_suffix: '%', value_static: null, title: 'رضا العملاء', description: 'من عملائنا ينصحون بخدماتنا للآخرين' },
]

const DEFAULT_TRUST_BAR: Array<{ icon: string; text: string }> = [
  { icon: 'tabler-shield-check', text: 'معايير مهنية موثوقة' },
  { icon: 'tabler-certificate', text: 'فريق متخصص ومدعوم بالخبرة' },
  { icon: 'tabler-lock', text: 'سرية تامة لبيانات العملاء' },
]

const displayStats = computed<LandingStatPublic[]>(() => {
  const fromDb = landingStatsItemsProp.value.filter(s => (s?.title || '').trim() !== '')
  if (landingStatsFromCms.value) {
    if (fromDb.length > 0)
      return fromDb
    // جدول موجود لكن لا صفوف بعد: نعرض الافتراضي حتى يُشغَّل الـ seeder أو يُضاف من الإدارة
    if (!landingStatsTableHasRows.value)
      return DEFAULT_STATS_FALLBACK
    return []
  }
  if (fromDb.length > 0)
    return fromDb
  return DEFAULT_STATS_FALLBACK
})

const aboutCreds = computed(() => {
  return displayStats.value.slice(0, 3).map((s) => {
    const value = s.value_static
      ? String(s.value_static)
      : `${s.value_prefix || ''}${s.value_number ?? ''}${s.value_suffix || ''}`
    return {
      value,
      label: s.title,
    }
  })
})

const statsSectionFromDb = computed(() => landingStatsSectionProp.value !== null)

const statsSectionVisible = computed(() => {
  if (!statsSectionFromDb.value)
    return true
  return landingStatsSectionProp.value?.is_visible !== false
})

const statsEyebrow = computed(() => {
  const s = landingStatsSectionProp.value
  const t = s?.eyebrow?.trim()
  return t || 'إنجازاتنا بالأرقام'
})

const statsHeading = computed(() => {
  const s = landingStatsSectionProp.value
  const t = s?.heading?.trim()
  return t || 'أرقامنا تتحدث'
})

const statsSub = computed(() => {
  const s = landingStatsSectionProp.value
  const t = typeof s?.subheading === 'string' ? s.subheading.trim() : ''
  return t || 'ثقة مبنية على سنوات من الإنجازات الحقيقية مع عملائنا'
})

const trustBarItems = computed(() => {
  const raw = landingStatsSectionProp.value?.trust_bar_items
  if (Array.isArray(raw) && raw.length > 0) {
    return raw
      .map((r: { icon?: string; text?: string }) => ({
        icon: (r?.icon || '').trim(),
        text: (r?.text || '').trim(),
      }))
      .filter(r => r.text !== '')
  }
  return DEFAULT_TRUST_BAR
})

function landingArticleExcerpt(a: LandingArticleTeaser) {
  const m = a.meta_description?.trim()
  if (m)
    return m.length > 140 ? `${m.slice(0, 137)}…` : m
  return 'اطّلع على المقال للمزيد من التفاصيل والإرشادات العملية.'
}

function landingArticleDate(iso: string | null) {
  if (!iso)
    return ''
  try {
    return new Date(iso).toLocaleDateString('ar-EG', { year: 'numeric', month: 'short', day: 'numeric' })
  }
  catch {
    return ''
  }
}

const BRAND = computed(() => ({
  name: displayName.value,
  nameShort: branding.value.shortName || displayName.value,
}))

const seoProps = computed(() => {
  const fromServer = (page.props as {
    seo?: { title: string; description: string; keywords: string; canonicalPath: string }
  }).seo

  return fromServer ?? {
    title: branding.value.websiteTitle || displayName.value,
    description: branding.value.websiteDescription || `${displayName.value} — منصة إدارة الأعمال.`,
    keywords: `${displayName.value}، خدمات، إدارة أعمال`,
    canonicalPath: '/',
  }
})

const jsonLdGraph = computed(() => (page.props as { jsonLdGraph?: Record<string, unknown> }).jsonLdGraph)

// اشتقاق معلومات الاتصال: من قاعدة البيانات إن وُجدت، وإلا من business.ts
const CONTACT = computed(() => {
  const fromDb = siteContactInfos.value
  if (fromDb.length > 0) {
    const email = fromDb.find((c: any) => c.type === 'email')?.value ?? EMAIL
    const mobile = fromDb.find((c: any) => c.type === 'phone_mobile')
    const branch = fromDb.find((c: any) => c.type === 'branch')
    const mapExtra = branch?.value_extra ? String(branch.value_extra).trim() : ''
    const mapLink = /^https?:\/\//i.test(mapExtra) ? mapExtra : null
    return {
      phone: mobile?.value ?? PHONES.mobile[0]?.number ?? '',
      whatsapp: (mobile?.value_extra || mobile?.value || PHONES.mobile[0]?.tel) ?? '',
      email,
      location: branch?.value ?? BRANCHES[0]?.address ?? 'القاهرة - مصر',
      mapLink,
    }
  }
  return {
    phone: PHONES.mobile[0]?.number ?? '',
    whatsapp: PHONES.mobile[0]?.tel ?? '',
    email: EMAIL,
    location: BRANCHES[0]?.address ?? 'القاهرة - مصر',
    mapLink: null as string | null,
  }
})

/** إعدادات الفوتر من لوحة التحكم */
interface LandingFooterPublic {
  show_vendor_credit?: boolean
  footer_tagline?: string | null
  footer_intro?: string | null
  heading_about?: string | null
  heading_services?: string | null
  heading_quick_links?: string | null
  heading_contact?: string | null
  map_enabled?: boolean
  map_embed_url?: string | null
  map_external_url?: string | null
}

const landingFooter = computed(
  () => (page.props as { landingFooter?: LandingFooterPublic | null }).landingFooter ?? null,
)

const showFooterVendor = computed(() => true)

const footerTagline = computed(() => {
  const t = landingFooter.value?.footer_tagline
  return typeof t === 'string' && t.trim() !== '' ? t.trim() : ''
})
const footerIntro = computed(() => {
  const t = landingFooter.value?.footer_intro
  return typeof t === 'string' && t.trim() !== '' ? t.trim() : ''
})

const siteOrigin = ref('')
const logoLoaded = ref(true) // false when /branding/default-logo.svg fails (hide img, show text only)

const trustedByLogosFallback = [
  { name: 'مجموعة الأفق القابضة', icon: 'tabler-building-skyscraper', logoUrl: null },
  { name: 'متاجر النخبة', icon: 'tabler-building-store', logoUrl: null },
  { name: 'صناعات الوادي', icon: 'tabler-building-factory', logoUrl: null },
  { name: 'لوجستيكس النيل', icon: 'tabler-building-warehouse', logoUrl: null },
  { name: 'بيت المال للتمويل', icon: 'tabler-building-bank', logoUrl: null },
  { name: 'تك سوليوشنز مصر', icon: 'tabler-device-desktop', logoUrl: null },
  { name: 'عقارات المدينة الجديدة', icon: 'tabler-home-eco', logoUrl: null },
  { name: 'الرحاب للسياحة', icon: 'tabler-plane', logoUrl: null },
]

const TRUST_VISIBLE_LIMIT = 5
const trustPartnersExpanded = ref(false)

const trustSectionHeading = computed(() => {
  const h = landingTrustHeadingProp.value?.trim()
  return h || 'يثق بنا شركات ومؤسسات رائدة'
})

const trustedByLogos = computed(() => {
  const fromDb = landingTrustedPartnersProp.value.filter((p: { name?: string }) => (p?.name || '').trim() !== '')
  if (fromDb.length > 0) {
    return fromDb.map((p: LandingTrustedPartnerPayload, idx: number) => ({
      id: p.id ?? idx + 1,
      name: p.name,
      showName: p.show_name !== false,
      icon: p.icon || 'tabler-building',
      logoUrl: p.logo_url || null,
    }))
  }
  return trustedByLogosFallback.map((p, idx) => ({ ...p, id: idx + 1, showName: true }))
})

// شعار متعذّر التحميل يرجع للأيقونة بدل مربع صورة مكسورة
const failedTrustLogoIds = ref<Set<number | string>>(new Set())

function markTrustLogoFailed(id: number | string) {
  if (failedTrustLogoIds.value.has(id))
    return

  failedTrustLogoIds.value = new Set(failedTrustLogoIds.value).add(id)
}

const trustHasMore = computed(() => trustedByLogos.value.length > TRUST_VISIBLE_LIMIT)
const trustHiddenCount = computed(() => Math.max(0, trustedByLogos.value.length - TRUST_VISIBLE_LIMIT))

function isTrustedLogoVisible(index: number) {
  return trustPartnersExpanded.value || index < TRUST_VISIBLE_LIMIT
}

function toggleTrustPartnersExpanded() {
  trustPartnersExpanded.value = !trustPartnersExpanded.value
}

const navLinks = [
  { label: 'الرئيسية', href: '#hero', section: 'hero' },
  { label: 'الخدمات', href: '/services', section: null },
  { label: 'الفروع', href: '/locations', section: null },
  { label: 'المقالات', href: '/resources', section: null },
  { label: 'من نحن', href: '#about', section: 'about' },
  { label: 'لماذا نحن', href: '#why-us', section: 'why-us' },
  { label: 'تواصل معنا', href: '#contact', section: 'contact' },
]

const activeNavHref = ref('#hero')

function isLandingNavActive(href: string) {
  return activeNavHref.value === href
}

function updateActiveNavFromScroll() {
  const hashLinks = navLinks.filter(l => l.href.startsWith('#') && l.section)
  const offset = 120
  let current = '#hero'
  for (const link of hashLinks) {
    const el = document.getElementById(link.section as string)
    if (!el)
      continue
    const top = el.getBoundingClientRect().top
    if (top - offset <= 0)
      current = link.href
  }
  activeNavHref.value = current
}

function onLandingNavClick(event: Event, href: string) {
  if (href.startsWith('#')) {
    event.preventDefault()
    closeDrawer()
    const id = href.slice(1)
    const run = () => {
      const el = document.getElementById(id)
      if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'start' })
        history.replaceState(null, '', href === '#hero' ? window.location.pathname : href)
        activeNavHref.value = href
      }
      else if (href === '#hero') {
        window.scrollTo({ top: 0, behavior: 'smooth' })
        history.replaceState(null, '', window.location.pathname)
        activeNavHref.value = '#hero'
      }
    }
    // انتظر إغلاق الدراور ثم مرّر للقسم
    window.setTimeout(run, 180)
    return
  }
  closeDrawer()
}

function onNavClick() {
  closeDrawer()
}

// الخدمات: من قاعدة البيانات إن وُجدت، وإلا من business.ts
const services = computed(() => {
  const fromDb = siteServices.value
  if (fromDb.length > 0) {
    return fromDb.map((s: any) => ({
      icon: s.icon || 'tabler-briefcase',
      title: s.title,
      desc: s.description || '',
      slug: typeof s.slug === 'string' ? s.slug.trim() : '',
    }))
  }
  return SERVICES.map(s => ({
    icon: s.icon || 'tabler-briefcase',
    title: s.title,
    desc: s.description,
    slug: s.id,
  }))
})

const features = computed(() => {
  const fromDb = landingFeatureItemsProp.value.filter(f => (f?.title || '').trim() !== '')
  if (fromDb.length > 0)
    return fromDb.map(f => ({
      icon: f.icon || 'tabler-award',
      title: f.title,
      desc: f.desc || '',
    }))
  return DEFAULT_FEATURES
})

const processSteps = computed(() => {
  const fromDb = landingProcessStepsProp.value.filter(p => (p?.title || '').trim() !== '')
  if (fromDb.length > 0)
    return fromDb.map((p, i) => ({
      step: p.step || i + 1,
      icon: p.icon || 'tabler-circle-check',
      title: p.title,
      desc: p.desc || '',
    }))
  return DEFAULT_PROCESS
})

// Count animation for stats (قسم واحد + عناصر .landing-stat__value--anim)
const statsSectionRef = ref<HTMLElement | null>(null)
const statsSectionAnimated = ref(false)

function formatStatAnimNumber(current: number, end: number): string {
  const hasFraction = Math.abs(end % 1) > 0.001
  if (!hasFraction)
    return String(Math.round(current))
  return current.toFixed(1)
}

function animateStatValue(
  el: HTMLElement,
  start: number,
  end: number,
  prefix: string,
  suffix: string,
  duration = 1600,
) {
  const startTime = performance.now()
  function update(currentTime: number) {
    const elapsed = currentTime - startTime
    const progress = Math.min(elapsed / duration, 1)
    const easeOut = 1 - (1 - progress) ** 2
    const current = start + (end - start) * easeOut
    el.textContent = `${prefix}${formatStatAnimNumber(current, end)}${suffix}`
    if (progress < 1)
      requestAnimationFrame(update)
  }
  requestAnimationFrame(update)
}

function runStatsAnimations() {
  const root = statsSectionRef.value
  if (!root || statsSectionAnimated.value)
    return
  statsSectionAnimated.value = true
  const list = displayStats.value
  root.querySelectorAll('.landing-stat__value--anim').forEach((node) => {
    if (!(node instanceof HTMLElement))
      return
    const idx = Number(node.dataset.statIdx)
    if (Number.isNaN(idx) || idx < 0 || idx >= list.length)
      return
    const s = list[idx]
    if (!s || s.value_static)
      return
    const end = s.value_number
    if (end === null || Number.isNaN(end))
      return
    animateStatValue(node, 0, end, s.value_prefix || '', s.value_suffix || '')
  })
}

useIntersectionObserver(
  statsSectionRef,
  (entries) => {
    const e = entries[0]
    if (!e?.isIntersecting)
      return
    nextTick(() => runStatsAnimations())
  },
  { threshold: 0.22 },
)

const navbarScrolled = ref(false)
const { y } = useWindowScroll()
watch(y, (val) => {
  navbarScrolled.value = val > 48
})

// شريط «احصل على استشارة محاسبية مجانية» — إغلاق يدوي (زر أحمر) أو إخفاء تلقائي عند الوصول لآخر الصفحة
const STICKY_CTA_STORAGE_KEY = 'landing_sticky_cta_dismissed'
const stickyCtaBarDismissed = ref(false)
const stickyCtaAtBottom = ref(false) // يختفي الشريط أوتوماتيك عند الوصول لأسفل الموقع
const STICKY_CTA_BOTTOM_THRESHOLD = 120 // px من أسفل الصفحة

function initStickyCtaDismissed() {
  try {
    stickyCtaBarDismissed.value = sessionStorage.getItem(STICKY_CTA_STORAGE_KEY) === '1'
  }
  catch (_) {}
}
function dismissStickyCtaBar() {
  stickyCtaBarDismissed.value = true
  try {
    sessionStorage.setItem(STICKY_CTA_STORAGE_KEY, '1')
  }
  catch (_) {}
}

function checkStickyCtaAtBottom() {
  if (typeof document === 'undefined' || typeof window === 'undefined')
    return
  const scrollY = window.scrollY ?? document.documentElement.scrollTop
  const winH = window.innerHeight
  const docH = document.documentElement.scrollHeight
  stickyCtaAtBottom.value = scrollY + winH >= docH - STICKY_CTA_BOTTOM_THRESHOLD
}

const stickyCtaBarVisible = computed(
  () => navbarScrolled.value && !stickyCtaBarDismissed.value && !stickyCtaAtBottom.value,
)

watch(y, checkStickyCtaAtBottom)
onMounted(() => {
  initStickyCtaDismissed()
  checkStickyCtaAtBottom()
  window.addEventListener('resize', checkStickyCtaAtBottom)
  prefillContactFromUrl()
})
onUnmounted(() => {
  window.removeEventListener('resize', checkStickyCtaAtBottom)
})

// Mobile drawer (من اليمين، يغلق بالنقر خارجاً أو على رابط)
const drawerOpen = ref(false)
function openDrawer() {
  drawerOpen.value = true
  document.body.style.overflow = 'hidden'
}
function closeDrawer() {
  drawerOpen.value = false
  document.body.style.overflow = ''
}
onUnmounted(() => {
  document.body.style.overflow = ''
})

// Scroll-triggered animations for .landing-animate
const animateObserver = ref<IntersectionObserver | null>(null)
function observeAnimatedElements() {
  document.querySelectorAll('.landing-animate').forEach((el) => {
    if (el instanceof HTMLElement && !el.classList.contains('landing-visible'))
      animateObserver.value?.observe(el)
  })
}

onMounted(() => {
  siteOrigin.value = window.location.origin
  if (jsonLdGraph.value && typeof document !== 'undefined') {
    const id = 'ld-json-landing'
    if (!document.getElementById(id)) {
      const schemaScript = document.createElement('script')
      schemaScript.id = id
      schemaScript.type = 'application/ld+json'
      schemaScript.setAttribute('data-ld', 'landing-graph')
      schemaScript.textContent = JSON.stringify(jsonLdGraph.value)
      document.head.appendChild(schemaScript)
    }
  }
  animateObserver.value = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('landing-visible')
          animateObserver.value?.unobserve(entry.target)
        }
      })
    },
    { threshold: 0.12, rootMargin: '0px 0px -8% 0px' },
  )
  nextTick(observeAnimatedElements)
  setTimeout(observeAnimatedElements, 100)

  // Active nav from hash / scroll
  if (window.location.hash) {
    const hash = window.location.hash
    if (navLinks.some(l => l.href === hash))
      activeNavHref.value = hash
  }
  updateActiveNavFromScroll()
  window.addEventListener('scroll', updateActiveNavFromScroll, { passive: true })
})
onUnmounted(() => {
  animateObserver.value?.disconnect()
  document.getElementById('ld-json-landing')?.remove()
  window.removeEventListener('scroll', updateActiveNavFromScroll)
})

const stickyContactOpen = ref(false)
/** يظهر زر التواصل العائم بعد مغادرة الـ hero حتى لا يغطي أزرار الصفحة الأولى */
const heroSectionRef = ref<HTMLElement | null>(null)
const stickyContactPastHero = ref(false)
useIntersectionObserver(
  heroSectionRef,
  ([entry]) => {
    if (!entry) {
      stickyContactPastHero.value = false
      return
    }
    // أخفِ الزر طالما جزء معتبر من الـ hero ما زال ظاهرًا
    stickyContactPastHero.value = entry.intersectionRatio < 0.28
  },
  { threshold: [0, 0.28, 0.5, 1] },
)
watch(stickyContactPastHero, (visible) => {
  if (!visible)
    stickyContactOpen.value = false
})

function openWhatsApp() {
  stickyContactOpen.value = false
  const raw = CONTACT.value.whatsapp || CONTACT.value.phone || ''
  const digits = String(raw).replace(/\D/g, '')
  if (!digits)
    return
  window.open(`https://wa.me/${digits}`, '_blank', 'noopener')
}
function openCall() {
  stickyContactOpen.value = false
  const p = CONTACT.value.phone || ''
  window.location.href = `tel:${String(p).replace(/\s/g, '')}`
}
// Smooth scroll سريع جداً واحترافي لأي قسم في نفس الصفحة (مدة قصيرة + ease-out)
const SMOOTH_SCROLL_DURATION = 380

function easeOutCubic(t: number): number {
  return 1 - (1 - t) ** 3
}

function smoothScrollToId(id: string, durationMs = SMOOTH_SCROLL_DURATION) {
  const el = document.getElementById(id)
  if (!el)
    return
  const start = window.scrollY ?? document.documentElement.scrollTop
  const nav = document.getElementById('main-nav')
  const navH = nav ? Math.ceil(nav.getBoundingClientRect().height) : 72
  const extraGap = 10
  const end = el.getBoundingClientRect().top + start - navH - extraGap
  const distance = end - start
  const startTime = performance.now()

  function step(now: number) {
    const elapsed = now - startTime
    const progress = Math.min(elapsed / durationMs, 1)
    const eased = easeOutCubic(progress)
    window.scrollTo(0, start + distance * eased)
    if (progress < 1)
      requestAnimationFrame(step)
  }
  requestAnimationFrame(step)
}

function scrollToContact() {
  stickyContactOpen.value = false
  smoothScrollToId('contact')
}

function handleSamePageAnchorClick(e: MouseEvent) {
  const link = (e.target as Element).closest('a[href^="#"]') as HTMLAnchorElement | null
  if (!link)
    return
  const href = link.getAttribute('href')
  if (!href || href === '#')
    return
  const id = href.slice(1)
  if (!document.getElementById(id))
    return
  e.preventDefault()
  e.stopPropagation()
  closeDrawer()
  smoothScrollToId(id)
}
function openEmail() {
  stickyContactOpen.value = false
  window.location.href = `mailto:${CONTACT.value.email}`
}

// Contact form — إرسال إلى الباك اند وعرض رسالة نجاح/خطأ
const contactForm = reactive({
  name: '',
  phone: '',
  message: '',
})

// Pre-fill message from ?service= query param (when coming from service page CTA)
function prefillContactFromUrl() {
  if (typeof window === 'undefined') return
  const param = new URLSearchParams(window.location.search).get('service')
  if (param && param.trim() && !contactForm.message) {
    contactForm.message = `أرغب في الاستفسار عن خدمة: ${param.trim()}`
    // Scroll to contact section after short delay to ensure DOM is ready
    if (window.location.hash === '#contact') {
      setTimeout(() => {
        document.getElementById('contact')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
      }, 400)
    }
  }
}

const contactSending = ref(false)
const contactSuccess = computed(() => (page.props.flash as { success?: string })?.success)
const contactError = computed(() => (page.props.flash as { error?: string })?.error)
const contactErrors = computed(() => {
  const err = (page.props as { errors?: Record<string, string | string[]> }).errors || {}
  const out: Record<string, string> = {}
  for (const [k, v] of Object.entries(err))
    out[k] = Array.isArray(v) ? (v[0] ?? '') : (v ?? '')

  return out
})

function submitContact(e: Event) {
  e.preventDefault()
  if (contactSending.value)
    return
  contactSending.value = true
  router.post(route('landing.contact'), {
    name: contactForm.name,
    phone: contactForm.phone,
    message: contactForm.message,
  }, {
    preserveScroll: true,
    onFinish: () => {
      contactSending.value = false
    },
    onSuccess: () => {
      contactForm.name = ''
      contactForm.phone = ''
      contactForm.message = ''
    },
  })
}
</script>

<template>
  <Head :title="seoProps.title">
    <meta name="description" :content="seoProps.description">
    <meta name="keywords" :content="seoProps.keywords">
    <link rel="canonical" :href="siteOrigin ? `${siteOrigin}${seoProps.canonicalPath}` : ''">
    <meta property="og:type" content="website">
    <meta property="og:site_name" :content="displayName">
    <meta property="og:title" :content="seoProps.title">
    <meta property="og:description" :content="seoProps.description">
    <meta property="og:url" :content="siteOrigin ? `${siteOrigin}/` : ''">
    <meta property="og:image" :content="logoUrl">
    <meta property="og:image:width" content="512">
    <meta property="og:image:height" content="512">
    <meta property="og:locale" content="ar_EG">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" :content="seoProps.title">
    <meta name="twitter:description" :content="seoProps.description">
    <meta name="twitter:image" :content="logoUrl">
    <meta name="theme-color" :content="branding.colors.theme_color_dark || branding.colors.secondary_color">
  </Head>
  <div
    class="landing-site pe-public-shell"
    :class="{
      'landing-sticky-bar-visible': stickyCtaBarVisible,
    }"
    dir="rtl"
    @click.capture="handleSamePageAnchorClick"
  >
    <a href="#main-content" class="landing-skip-link">انتقل إلى المحتوى</a>

    <header
      id="main-nav"
      class="landing-navbar"
      role="banner"
      :class="{
        'landing-navbar--scrolled': navbarScrolled,
        'landing-navbar--over-hero': !navbarScrolled,
      }"
    >
      <div class="landing-navbar__inner">
        <Link href="/" class="landing-navbar__logo">
          <span v-show="logoLoaded" class="landing-navbar__logo-mark">
            <img
              :src="logoUrl"
              :alt="displayName"
              class="landing-navbar__logo-img"
              loading="eager"
              decoding="async"
              width="48"
              height="48"
              fetchpriority="high"
              @error="logoLoaded = false"
            >
          </span>
          <span class="landing-navbar__logo-text">{{ BRAND.nameShort }}</span>
        </Link>
        <nav class="landing-navbar__nav">
          <a
            v-for="item in navLinks"
            :key="item.href"
            :href="item.href"
            class="landing-navbar__link"
            :class="{ 'landing-navbar__link--active': isLandingNavActive(item.href) }"
            @click="onLandingNavClick($event, item.href)"
          >{{ item.label }}</a>
        </nav>
        <div class="landing-navbar__actions">
          <span
            v-if="isLoggedIn"
            class="landing-navbar__user-pill"
            :title="loggedInDisplayName"
          >
            <span class="landing-navbar__user-avatar">{{ loggedInInitials }}</span>
            <span class="landing-navbar__user-name text-truncate">{{ loggedInDisplayName }}</span>
          </span>
          <Link
            v-if="isLoggedIn"
            :href="route('dashboard')"
            class="landing-navbar__btn landing-navbar__btn--outline"
          >
            لوحة التحكم
          </Link>
          <Link
            v-else
            href="/login"
            class="landing-navbar__btn landing-navbar__btn--outline"
          >
            تسجيل الدخول
          </Link>
          <Link href="#contact" class="landing-navbar__btn landing-navbar__btn--primary" data-track="cta-navbar">
            احجز استشارة
          </Link>
        </div>
        <button type="button" class="landing-navbar__hamburger" aria-label="فتح القائمة" @click="openDrawer">
          <VIcon icon="tabler-menu-2" size="28" />
        </button>
      </div>
    </header>

    <!-- Mobile drawer overlay + panel -->
    <Transition name="landing-drawer-fade">
      <div v-if="drawerOpen" class="landing-drawer-overlay" aria-hidden="true" @click="closeDrawer" />
    </Transition>
    <Transition name="landing-drawer-slide">
      <aside v-if="drawerOpen" class="landing-drawer" role="dialog" aria-label="القائمة">
        <div class="landing-drawer__head">
          <span class="landing-drawer__title">{{ BRAND.nameShort }}</span>
          <button type="button" class="landing-drawer__close" aria-label="إغلاق" @click="closeDrawer">
            <VIcon icon="tabler-x" size="24" />
          </button>
        </div>
        <div v-if="isLoggedIn && loggedInDisplayName" class="landing-drawer__session pa-4 pb-0" dir="rtl">
          <div class="landing-drawer__session-card">
            <span class="landing-drawer__session-avatar">{{ loggedInInitials }}</span>
            <div class="landing-drawer__session-text">
              <span class="landing-drawer__session-label">مسجّل كـ</span>
              <span class="landing-drawer__session-name">{{ loggedInDisplayName }}</span>
            </div>
          </div>
          <Link
            href="/logout"
            method="post"
            as="button"
            class="landing-drawer__logout-link"
            @click="onNavClick"
          >
            تسجيل الخروج
          </Link>
        </div>
        <nav class="landing-drawer__nav">
          <a
            v-for="item in navLinks"
            :key="item.href"
            :href="item.href"
            class="landing-drawer__link"
            :class="{ 'landing-drawer__link--active': isLandingNavActive(item.href) }"
            @click="onLandingNavClick($event, item.href)"
          >{{ item.label }}</a>
          <Link
            v-if="isLoggedIn"
            :href="route('dashboard')"
            class="landing-drawer__link landing-drawer__link--outline"
            @click="onNavClick"
          >
            لوحة التحكم
          </Link>
          <Link
            v-else
            href="/login"
            class="landing-drawer__link landing-drawer__link--outline"
            @click="onNavClick"
          >
            تسجيل الدخول
          </Link>
          <a href="#contact" class="landing-drawer__btn" @click="onLandingNavClick($event, '#contact')">
            احجز استشارة
          </a>
        </nav>
      </aside>
    </Transition>

    <main id="main-content" role="main">
      <!-- Hero: full-bleed cinematic composition — brand first -->
      <section id="hero" ref="heroSectionRef" class="landing-hero" data-on-dark aria-labelledby="hero-brand">
        <div class="landing-hero__media" aria-hidden="true">
          <picture>
            <source srcset="/images/landing-hero.webp" type="image/webp">
            <img
              class="landing-hero__media-img"
              src="/images/landing-hero.jpg"
              alt=""
              width="1920"
              height="1280"
              decoding="async"
              fetchpriority="high"
            >
          </picture>
          <div class="landing-hero__media-veil" />
          <div class="landing-hero__media-glow" />
          <div class="landing-hero__media-grid" />
        </div>

        <div class="landing-hero__inner">
          <div class="landing-hero__content">
            <p id="hero-brand" class="landing-hero__brand landing-animate landing-animate--fade-up">
              {{ BRAND.name }}
            </p>
            <h1 id="hero-title" class="landing-hero__title landing-animate landing-animate--fade-up landing-animate--delay-1">
              {{ heroTitle }}
            </h1>
            <p class="landing-hero__subtitle landing-animate landing-animate--fade-up landing-animate--delay-2">
              {{ heroSubtitle }}
            </p>
            <div class="landing-hero__btns landing-animate landing-animate--fade-up landing-animate--delay-3">
              <Link :href="heroCtaPrimaryHref" class="landing-hero__btn landing-hero__btn--primary" data-track="cta-hero-primary">
                {{ heroCtaPrimaryLabel }}
              </Link>
              <Link :href="heroCtaSecondaryHref" class="landing-hero__btn landing-hero__btn--secondary">
                {{ heroCtaSecondaryLabel }}
              </Link>
            </div>
          </div>
        </div>

        <a href="#trust" class="landing-hero__scroll" aria-label="انتقل للأسفل">
          <span class="landing-hero__scroll-line" aria-hidden="true" />
        </a>
      </section>

      <!-- Trust Section -->
      <section
        v-if="trustedByLogos.length > 0"
        id="trust"
        class="landing-trusted"
        aria-labelledby="trust-label"
      >
        <p id="trust-label" class="landing-trusted__label">
          {{ trustSectionHeading }}
        </p>
        <div class="landing-trusted__track">
          <div
            class="landing-trusted__grid"
            :class="{ 'landing-trusted__grid--expanded': trustPartnersExpanded || !trustHasMore }"
          >
            <div
              v-for="(logo, trustIdx) in trustedByLogos"
              v-show="isTrustedLogoVisible(trustIdx)"
              :key="logo.id"
              class="landing-trusted__logo"
            >
              <span class="landing-trusted__icon-wrap" aria-hidden="true">
                <img
                  v-if="logo.logoUrl && !failedTrustLogoIds.has(logo.id)"
                  :src="logo.logoUrl"
                  :alt="logo.name"
                  width="120"
                  height="48"
                  class="landing-trusted__logo-image"
                  loading="lazy"
                  decoding="async"
                  @error="markTrustLogoFailed(logo.id)"
                >
                <VIcon v-else :icon="logo.icon" size="36" class="landing-trusted__icon" />
              </span>
              <span v-if="logo.showName !== false" class="landing-trusted__name">{{ logo.name }}</span>
            </div>
          </div>

          <div v-if="trustHasMore" class="landing-trusted__more-wrap">
            <button
              type="button"
              class="landing-trusted__more"
              :aria-expanded="trustPartnersExpanded"
              @click="toggleTrustPartnersExpanded"
            >
              <span class="landing-trusted__more-label">
                {{ trustPartnersExpanded ? 'عرض أقل' : `عرض المزيد (${trustHiddenCount})` }}
              </span>
              <VIcon
                :icon="trustPartnersExpanded ? 'tabler-chevron-up' : 'tabler-chevron-down'"
                size="18"
                class="landing-trusted__more-icon"
              />
            </button>
          </div>
        </div>
      </section>

      <!-- من نحن — يُدار من /landing/about -->
      <section
        v-if="aboutSectionVisible"
        id="about"
        class="landing-section landing-about"
        aria-labelledby="about-title"
      >
        <div class="landing-about__ambient" aria-hidden="true" />
        <div class="landing-about__stage landing-animate landing-animate--fade-up">
          <div class="landing-about__content">
            <p class="landing-about__eyebrow">
              <VIcon icon="tabler-building-bank" size="16" class="landing-about__eyebrow-icon" />
              {{ aboutEyebrow }}
            </p>
            <h2 id="about-title" class="landing-section__title landing-section__title--start">
              {{ aboutTitle }}
            </h2>
            <p class="landing-section__subtitle landing-section__subtitle--start">
              {{ aboutSubtitle }}
            </p>
            <p class="landing-about__text">
              {{ aboutBody }}
            </p>

            <ul
              v-if="aboutHighlights.length"
              class="landing-about__pillars"
              aria-label="مزايا المكتب"
            >
              <li
                v-for="(h, hi) in aboutHighlights"
                :key="`${h.label}-${hi}`"
                class="landing-about__pillar"
              >
                <span class="landing-about__pillar-icon" aria-hidden="true">
                  <VIcon :icon="h.icon || 'tabler-circle-check'" size="20" />
                </span>
                <span class="landing-about__pillar-label">{{ h.label }}</span>
              </li>
            </ul>

            <div class="landing-about__actions">
              <Link :href="aboutCtaHref" class="landing-section__cta landing-about__cta">
                {{ aboutCtaLabel }}
                <VIcon icon="tabler-arrow-left" size="18" class="landing-about__cta-icon" />
              </Link>
              <Link href="#contact" class="landing-about__ghost">
                تواصل معنا
              </Link>
            </div>
          </div>

          <aside class="landing-about__aside" aria-label="هوية المكتب">
            <div class="landing-about__profile">
              <div class="landing-about__profile-band" data-on-dark>
                <div class="landing-about__profile-mark">
                  <img
                    v-if="logoUrl"
                    :src="logoUrl"
                    :alt="aboutVisualBrand"
                    class="landing-about__profile-logo"
                    width="56"
                    height="56"
                    loading="lazy"
                    decoding="async"
                  >
                  <VIcon v-else icon="tabler-building-bank" size="28" />
                </div>
                <div class="landing-about__profile-copy">
                  <p class="landing-about__profile-brand">
                    {{ aboutVisualBrand }}
                  </p>
                  <p class="landing-about__profile-tag">
                    {{ aboutVisualTagline }}
                  </p>
                </div>
              </div>

              <div class="landing-about__profile-body">
                <blockquote class="landing-about__quote">
                  نبني ثقة عملائنا عبر وضوح الأرقام، امتثال تشريعي دقيق، وسرية تامة في كل تعامل.
                </blockquote>
                <div v-if="aboutCreds.length" class="landing-about__creds">
                  <div
                    v-for="(c, ci) in aboutCreds"
                    :key="`${c.label}-${ci}`"
                    class="landing-about__cred"
                  >
                    <span class="landing-about__cred-value">{{ c.value }}</span>
                    <span class="landing-about__cred-label">{{ c.label }}</span>
                  </div>
                </div>
                <div class="landing-about__profile-foot">
                  <span class="landing-about__profile-dot" aria-hidden="true" />
                  <span>التزام مهني · سرية · دقة</span>
                </div>
              </div>
            </div>
          </aside>
        </div>
      </section>

      <!-- Services: Title + Subtitle + Content + CTA -->
      <section id="services" class="landing-section landing-services" aria-labelledby="services-title">
        <div class="landing-section__bg-pattern" aria-hidden="true" />
        <header class="landing-section__head landing-animate landing-animate--fade-up">
          <p class="landing-section__eyebrow">{{ servicesEyebrow }}</p>
          <h2 id="services-title" class="landing-section__title">
            {{ servicesTitle }}
          </h2>
          <p class="landing-section__subtitle">
            {{ servicesSubtitle }}
          </p>
        </header>
        <div class="landing-services__grid">
          <Link
            v-for="(s, i) in services"
            :key="s.title"
            :href="s.slug ? `/services/${s.slug}` : '#services'"
            class="landing-card landing-card--service landing-animate landing-animate--fade-up landing-card--service-link"
            :style="{ transitionDelay: `${i * 50}ms` }"
          >
            <div class="landing-card__icon-wrap landing-card__icon-wrap--lg">
              <VIcon :icon="s.icon" size="48" class="landing-card__icon" />
            </div>
            <h3 class="landing-card__title landing-card__title--lg">
              {{ s.title }}
            </h3>
            <p class="landing-card__desc landing-card__desc--lg">
              {{ s.desc }}
            </p>
            <span class="landing-card__more">
              اعرف المزيد
              <VIcon icon="tabler-arrow-left" size="16" />
            </span>
          </Link>
        </div>
        <div class="landing-section__cta-wrap">
          <Link href="#contact" class="landing-section__cta">
            {{ servicesCtaLabel }}
          </Link>
        </div>
      </section>

      <!-- مقالات عامة: أحدث 3 منشورة — «المزيد» → /resources (بدون تسجيل دخول) -->
      <section
        v-if="landingResourceArticles.length > 0"
        id="articles"
        class="landing-section landing-articles"
        aria-labelledby="articles-title"
      >
        <header class="landing-section__head landing-animate landing-animate--fade-up">
          <p class="landing-section__eyebrow">{{ articlesEyebrow }}</p>
          <h2 id="articles-title" class="landing-section__title">
            {{ landingArticlesSectionLabel }}
          </h2>
          <p v-if="landingArticlesSectionDescription" class="landing-section__subtitle">
            {{ landingArticlesSectionDescription }}
          </p>
          <p v-else class="landing-section__subtitle">
            إرشادات ومقالات مختارة لمساعدتك على اتخاذ قرار أوضح
          </p>
        </header>
        <div class="landing-articles__grid">
          <Link
            v-for="(a, i) in landingResourceArticles"
            :key="a.id"
            :href="`/resources/${a.slug}`"
            class="landing-card landing-card--article landing-animate landing-animate--fade-up landing-card--article-link"
            :style="{ transitionDelay: `${i * 60}ms` }"
          >
            <div class="landing-card__article-media" :class="{ 'landing-card__article-media--empty': !a.cover_image_url }">
              <img
                v-if="a.cover_image_url"
                :src="a.cover_image_url"
                :alt="a.title"
                class="landing-card__article-img"
                width="400"
                height="225"
                loading="lazy"
                decoding="async"
              >
              <VIcon v-else icon="tabler-article" size="40" class="landing-card__article-placeholder-icon" />
            </div>
            <div class="landing-card__article-body">
              <p v-if="landingArticleDate(a.published_at)" class="landing-card__article-meta">
                {{ landingArticleDate(a.published_at) }}
                <template v-if="a.category">
                  · {{ a.category }}
                </template>
                <template v-if="a.is_free === false && a.formatted_price">
                  · {{ a.formatted_price }}
                </template>
              </p>
              <h3 class="landing-card__title landing-card__title--article">
                {{ a.title }}
              </h3>
              <p class="landing-card__desc landing-card__desc--article">
                {{ landingArticleExcerpt(a) }}
              </p>
              <span class="landing-card__article-more">قراءة المقال</span>
            </div>
          </Link>
        </div>
        <div class="landing-section__cta-wrap">
          <Link href="/resources" class="landing-section__cta landing-section__cta--secondary">
            المزيد من {{ landingArticlesSectionLabel }}
          </Link>
        </div>
      </section>

      <!-- Why us: يُدار من /landing/about -->
      <section
        v-if="whySectionVisible"
        id="why-us"
        class="landing-section landing-features"
        aria-labelledby="why-us-title"
      >
        <header class="landing-section__head landing-animate landing-animate--fade-up">
          <p class="landing-section__eyebrow">{{ whyEyebrow }}</p>
          <h2 id="why-us-title" class="landing-section__title">
            {{ whyTitle }}
          </h2>
          <p class="landing-section__subtitle">
            {{ whySubtitle }}
          </p>
        </header>
        <div class="landing-features__grid">
          <div
            v-for="(f, i) in features"
            :key="f.title"
            class="landing-card landing-card--feature landing-animate landing-animate--fade-up"
            :style="{ transitionDelay: `${i * 80}ms` }"
          >
            <div class="landing-card__icon-wrap landing-card__icon-wrap--feature">
              <VIcon :icon="f.icon" size="28" class="landing-card__icon-feature" />
            </div>
            <h3 class="landing-card__title">
              {{ f.title }}
            </h3>
            <p class="landing-card__desc">
              {{ f.desc }}
            </p>
          </div>
        </div>
      </section>

      <!-- أرقامنا تتحدث — يُدار من لوحة التحكم /landing/stats -->
      <section
        v-if="statsSectionVisible && displayStats.length > 0"
        ref="statsSectionRef"
        class="landing-section landing-stats"
        data-on-dark
        aria-labelledby="stats-title"
      >
        <!-- Decorative background elements -->
        <div class="landing-stats__bg-circle landing-stats__bg-circle--1" aria-hidden="true" />
        <div class="landing-stats__bg-circle landing-stats__bg-circle--2" aria-hidden="true" />
        <div class="landing-stats__bg-dots" aria-hidden="true" />

        <div class="landing-stats__inner">
          <header class="landing-stats__header">
            <span class="landing-stats__eyebrow">{{ statsEyebrow }}</span>
            <h2 id="stats-title" class="landing-stats__heading">
              {{ statsHeading }}
            </h2>
            <p class="landing-stats__sub">
              {{ statsSub }}
            </p>
          </header>

          <div class="landing-stats__grid">
            <div
              v-for="(s, idx) in displayStats"
              :key="`${s.title}-${idx}`"
              class="landing-stat landing-animate landing-animate--fade-up"
              :style="{ transitionDelay: `${idx * 70}ms` }"
            >
              <div v-if="s.icon" class="landing-stat__icon-wrap">
                <VIcon :icon="s.icon" size="28" class="landing-stat__icon" />
              </div>
              <span v-if="s.value_static" class="landing-stat__value">{{ s.value_static }}</span>
              <span
                v-else
                class="landing-stat__value landing-stat__value--anim"
                :data-stat-idx="idx"
              >{{ s.value_prefix }}0{{ s.value_suffix }}</span>
              <span class="landing-stat__label">{{ s.title }}</span>
              <span class="landing-stat__desc">{{ s.description }}</span>
            </div>
          </div>

          <!-- Trust bar -->
          <div v-if="trustBarItems.length > 0" class="landing-stats__trust-bar">
            <template v-for="(t, tIdx) in trustBarItems" :key="`${t.text}-${tIdx}`">
              <div v-if="tIdx > 0" class="landing-stats__trust-sep" aria-hidden="true" />
              <div class="landing-stats__trust-item">
                <VIcon v-if="t.icon" :icon="t.icon" size="16" />
                <span>{{ t.text }}</span>
              </div>
            </template>
          </div>
        </div>
      </section>

      <!-- خطوات العمل -->
      <section id="process" class="landing-section landing-process" aria-labelledby="process-title">
        <header class="landing-section__head landing-animate landing-animate--fade-up">
          <p class="landing-section__eyebrow">{{ processEyebrow }}</p>
          <h2 id="process-title" class="landing-section__title">
            {{ processTitle }}
          </h2>
          <p class="landing-section__subtitle">
            {{ processSubtitle }}
          </p>
        </header>
        <div class="landing-process__steps">
          <div
            v-for="(p, idx) in processSteps"
            :key="`${p.title}-${idx}`"
            class="landing-process__step landing-animate landing-animate--fade-up"
            :class="{ 'landing-process__step--last': idx === processSteps.length - 1 }"
            :style="{ transitionDelay: `${idx * 90}ms` }"
          >
            <div class="landing-process__step-inner">
              <span class="landing-process__num" aria-hidden="true">{{ String(p.step).padStart(2, '0') }}</span>
              <div class="landing-process__icon-wrap">
                <VIcon :icon="p.icon" size="26" class="landing-process__icon" />
              </div>
              <h3 class="landing-process__title">
                {{ p.title }}
              </h3>
              <p class="landing-process__desc">
                {{ p.desc }}
              </p>
            </div>
            <span v-if="idx < processSteps.length - 1" class="landing-process__connector" aria-hidden="true" />
          </div>
        </div>
      </section>

      <!-- CTA band -->
      <section class="landing-cta" data-on-dark aria-labelledby="landing-cta-title">
        <div class="landing-cta__glow" aria-hidden="true" />
        <div class="landing-cta__inner landing-animate landing-animate--fade-up">
          <h2 id="landing-cta-title" class="landing-cta__title">
            {{ bandCtaTitle }}
          </h2>
          <p class="landing-cta__subtitle">
            {{ bandCtaSubtitle }}
          </p>
          <Link :href="bandCtaButtonHref" class="landing-cta__btn is-on-light">
            {{ bandCtaButtonLabel }}
          </Link>
        </div>
      </section>

      <!-- Contact -->
      <section id="contact" class="landing-section landing-contact" aria-labelledby="contact-title" dir="rtl">
        <div class="landing-contact__bg-pattern" aria-hidden="true" />
        <div class="landing-contact__wrap">
          <header class="landing-contact__header">
            <p class="landing-section__eyebrow landing-animate landing-animate--fade-up">{{ contactEyebrow }}</p>
            <h2 id="contact-title" class="landing-contact__title landing-animate landing-animate--fade-up">
              {{ contactTitleCms }}
            </h2>
            <p id="contact-desc" class="landing-contact__subtitle landing-animate landing-animate--fade-up">
              {{ contactSubtitleCms }}
            </p>
          </header>

          <div class="landing-contact__card">
            <div class="landing-contact__card-accent" aria-hidden="true" />

            <form class="landing-contact__form" aria-labelledby="contact-title" aria-describedby="contact-desc" data-track="form-contact" @submit="submitContact">
              <p class="landing-contact__form-intro">
                <VIcon icon="tabler-edit-3" size="20" class="landing-contact__form-intro-icon" />
                {{ contactFormIntro }}
              </p>

              <div class="landing-contact__section">
                <span class="landing-contact__section-title">
                  <VIcon icon="tabler-user" size="18" />
                  معلوماتك
                </span>
              </div>
              <div class="landing-contact__grid landing-contact__grid--2">
                <div class="landing-contact__field" :class="{ 'landing-contact__field--invalid': contactErrors.name }">
                  <label for="contact-name" class="landing-contact__label">الاسم الكامل <span class="landing-contact__required">*</span></label>
                  <div class="landing-contact__input-wrap">
                    <VIcon icon="tabler-user-circle" size="20" class="landing-contact__input-icon" aria-hidden="true" />
                    <input id="contact-name" v-model="contactForm.name" type="text" class="landing-contact__input" placeholder="أدخل اسمك الكامل" maxlength="120" required autocomplete="name">
                  </div>
                  <span v-if="contactErrors.name" class="landing-contact__error" role="alert">{{ contactErrors.name }}</span>
                </div>
                <div class="landing-contact__field" :class="{ 'landing-contact__field--invalid': contactErrors.phone }">
                  <label for="contact-phone" class="landing-contact__label">رقم الموبايل <span class="landing-contact__required">*</span></label>
                  <div class="landing-contact__input-wrap">
                    <VIcon icon="tabler-phone" size="20" class="landing-contact__input-icon" aria-hidden="true" />
                    <input id="contact-phone" v-model="contactForm.phone" type="tel" class="landing-contact__input" placeholder="01xxxxxxxxx" maxlength="30" required autocomplete="tel" inputmode="tel">
                  </div>
                  <span v-if="contactErrors.phone" class="landing-contact__error" role="alert">{{ contactErrors.phone }}</span>
                </div>
              </div>

              <div class="landing-contact__section">
                <span class="landing-contact__section-title">
                  <VIcon icon="tabler-message" size="18" />
                  رسالتك
                </span>
              </div>
              <div class="landing-contact__field landing-contact__field--full" :class="{ 'landing-contact__field--invalid': contactErrors.message }">
                <div class="landing-contact__field-row">
                  <label for="contact-message" class="landing-contact__label">الرسالة <span class="landing-contact__required">*</span></label>
                  <span class="landing-contact__char-count" :class="{ 'landing-contact__char-count--warn': contactForm.message.length > 1800 }">{{ contactForm.message.length }} / 2000</span>
                </div>
                <div class="landing-contact__input-wrap landing-contact__input-wrap--textarea">
                  <VIcon icon="tabler-message-2" size="20" class="landing-contact__input-icon landing-contact__input-icon--textarea" aria-hidden="true" />
                  <textarea id="contact-message" v-model="contactForm.message" class="landing-contact__input landing-contact__textarea" placeholder="اكتب رسالتك أو استفسارك هنا..." rows="4" maxlength="2000" required />
                </div>
                <span v-if="contactErrors.message" class="landing-contact__error" role="alert">{{ contactErrors.message }}</span>
              </div>

              <div v-if="contactSuccess" class="landing-contact__alert landing-contact__alert--success" role="status">
                <VIcon icon="tabler-circle-check" size="22" class="landing-contact__alert-icon" />
                <span>{{ contactSuccess }}</span>
              </div>
              <div v-if="contactError" class="landing-contact__alert landing-contact__alert--error" role="alert">
                <VIcon icon="tabler-alert-circle" size="22" class="landing-contact__alert-icon" />
                <span>{{ contactError }}</span>
              </div>

              <div class="landing-contact__actions">
                <button type="submit" class="landing-contact__submit" :disabled="contactSending" :aria-busy="contactSending" data-track="form-contact-submit">
                  <span v-if="contactSending" class="landing-contact__spinner" aria-hidden="true" />
                  <VIcon v-else icon="tabler-send" size="20" class="landing-contact__submit-icon" />
                  <span>{{ contactSending ? 'جاري الإرسال...' : 'إرسال الرسالة' }}</span>
                </button>
                <p class="landing-contact__submit-hint">
                  <VIcon icon="tabler-circle-check" size="16" />
                  سنراجع رسالتك ونتواصل معك قريباً
                </p>
              </div>
            </form>
          </div>
        </div>
      </section>

      <!-- Footer مختصر واحترافي -->
      <footer class="landing-foot" data-on-dark role="contentinfo">
        <div class="landing-foot__main">
          <div class="landing-foot__brand-block">
            <Link href="/" class="landing-foot__brand">
              <span v-show="logoLoaded" class="landing-foot__logo-mark">
                <img
                  :src="logoUrl"
                  :alt="displayName"
                  class="landing-foot__logo"
                  width="36"
                  height="36"
                  loading="lazy"
                  @error="logoLoaded = false"
                >
              </span>
              <span class="landing-foot__name">{{ BRAND.nameShort }}</span>
            </Link>
            <p v-if="footerTagline || footerIntro" class="landing-foot__tagline">
              <span v-if="footerTagline" class="landing-foot__tagline-main">{{ footerTagline }}</span>
              <span v-if="footerIntro" class="landing-foot__tagline-intro">{{ footerIntro }}</span>
            </p>
          </div>

          <nav class="landing-foot__nav" aria-label="روابط الموقع">
            <a href="#hero" class="landing-foot__link">الرئيسية</a>
            <Link href="/services" class="landing-foot__link">الخدمات</Link>
            <Link href="/locations" class="landing-foot__link">الفروع</Link>
            <Link href="/resources" class="landing-foot__link">{{ landingArticlesSectionLabel }}</Link>
            <a href="#contact" class="landing-foot__link">تواصل معنا</a>
          </nav>

          <div class="landing-foot__contact">
            <a v-if="CONTACT.phone" :href="`tel:${CONTACT.phone}`" class="landing-foot__chip">
              <VIcon icon="tabler-phone" size="16" />
              <span>{{ CONTACT.phone }}</span>
            </a>
            <a v-if="CONTACT.email" :href="`mailto:${CONTACT.email}`" class="landing-foot__chip">
              <VIcon icon="tabler-mail" size="16" />
              <span>{{ CONTACT.email }}</span>
            </a>
            <Link href="/locations" class="landing-foot__chip landing-foot__chip--accent">
              <VIcon icon="tabler-map-pin" size="16" />
              <span>فروعنا</span>
            </Link>
          </div>
        </div>

        <div class="landing-foot__legal">
          <span class="landing-foot__copy">
            &copy; {{ new Date().getFullYear() }}
            <strong>{{ BRAND.nameShort }}</strong>
            . جميع الحقوق محفوظة.
            <span class="landing-foot__version" dir="ltr">{{ releaseVersion }}</span>
          </span>
          <a
            v-if="showFooterVendor"
            href="https://rootk-eg.com/"
            target="_blank"
            rel="noopener noreferrer"
            class="landing-foot__vendor"
            aria-label="ROOTK Systems — rootk-eg.com"
          >
            <RootkMarkIcon class="landing-foot__vendor-icon" />
            <span>Developed by ROOTK SYSTEMS</span>
          </a>
        </div>
      </footer>
    </main>

    <!-- Sticky CTA bar: احصل على استشارة محاسبية مجانية — زر إغلاق أحمر، ويختفي تلقائياً عند أسفل الصفحة -->
    <Transition name="landing-sticky-bar">
      <div v-if="stickyCtaBarVisible" class="landing-sticky-cta-bar" data-on-dark>
        <div class="landing-sticky-cta-bar__glow" aria-hidden="true" />
        <div class="landing-sticky-cta-bar__inner">
          <p class="landing-sticky-cta-bar__text">
            {{ stickyCtaText }}
          </p>
          <Link href="#contact" class="landing-sticky-cta-bar__btn" data-track="cta-sticky-bar">
            <span class="landing-sticky-cta-bar__btn-shine" aria-hidden="true" />
            <span class="landing-sticky-cta-bar__btn-label">احجز استشارة</span>
          </Link>
          <button
            type="button"
            class="landing-sticky-cta-bar__close"
            aria-label="إغلاق الشريط وإخفاؤه"
            title="إغلاق"
            @click="dismissStickyCtaBar"
          >
            <VIcon icon="tabler-x" size="22" />
          </button>
        </div>
      </div>
    </Transition>

    <!-- Floating Contact: يظهر بعد مغادرة الـ hero حتى لا يغطي أزرار الصفحة الأولى -->
    <Transition name="landing-sticky-fab">
      <div
        v-if="stickyContactPastHero"
        class="landing-sticky-contact"
      >
        <Transition name="landing-sticky-panel">
          <div v-if="stickyContactOpen" class="landing-sticky-contact__panel" dir="rtl">
            <span class="landing-sticky-contact__panel-title">اختر طريقة التواصل</span>
            <button type="button" class="landing-sticky-contact__action landing-sticky-contact__action--whatsapp" @click="openWhatsApp">
              <VIcon icon="tabler-brand-whatsapp" size="22" />
              <span>واتساب</span>
            </button>
            <button type="button" class="landing-sticky-contact__action" @click="openCall">
              <VIcon icon="tabler-phone" size="22" />
              <span>اتصال هاتفي</span>
            </button>
            <button type="button" class="landing-sticky-contact__action" @click="openEmail">
              <VIcon icon="tabler-mail" size="22" />
              <span>البريد الإلكتروني</span>
            </button>
            <button type="button" class="landing-sticky-contact__action landing-sticky-contact__action--primary" @click="scrollToContact">
              <VIcon icon="tabler-send" size="22" />
              <span>نموذج التواصل</span>
            </button>
          </div>
        </Transition>
        <button
          type="button"
          class="landing-sticky-contact__btn"
          :class="{ 'landing-sticky-contact__btn--open': stickyContactOpen }"
          aria-label="تواصل معنا — اختر طريقة التواصل"
          :aria-expanded="stickyContactOpen"
          @click="stickyContactOpen = !stickyContactOpen"
        >
          <span class="landing-sticky-contact__btn-aura" aria-hidden="true" />
          <span class="landing-sticky-contact__btn-content">
            <span class="landing-sticky-contact__btn-ring" aria-hidden="true" />
            <span class="landing-sticky-contact__btn-ring landing-sticky-contact__btn-ring--delay" aria-hidden="true" />
            <VIcon :icon="stickyContactOpen ? 'tabler-x' : 'tabler-message-circle'" size="24" class="landing-sticky-contact__btn-icon" />
            <span class="landing-sticky-contact__label">تواصل معنا</span>
          </span>
        </button>
      </div>
    </Transition>
  </div>
</template>

<style lang="scss" scoped>
@use "sass:math";
@use '@/styles/public-elite' as *;

/* ═══ Design System — ألوان من `--ds-brand-*` (موحّدة مع النظام + brandColors.ts) ═══ */
$radius: 8px;
$radius-card: 12px;
$radius-lg: 16px;
$max-content: 1280px;
$content-padding: 24px;
/* هوامش جانبية أوضح على الموبايل (412px وما دون) */
$content-padding-mobile: clamp(18px, 5vw, 22px);
$column-gap: 24px;
$section-spacing: 120px;
$section-spacing-tablet: 80px;
$section-spacing-mobile: 60px;
$mobile-stack-gap: clamp(0.9rem, 3.2vw, 1.1rem);
$anim-duration: 0.7s;
$ease-out: cubic-bezier(0.22, 1, 0.36, 1);
/* مقياس موحّد مع بقية النظام (−20%) */
$font-h1: 44.8px;
$font-h2: 32px;
$font-h3: 22.4px;
$font-body: 15px;
$font-small: 11.2px;
$touch-target: 44px;
$button-min-height: 48px;

/* Layout Grid: 12 columns, 24px gap (use .landing-container + .landing-grid) */

/* Skip link — Accessibility (Keyboard / Screen Reader) */
.landing-skip-link {
  position: absolute;
  top: -100px;
  right: $content-padding;
  z-index: 10000;
  padding: 12px 20px;
  background: var(--ds-brand-primary-dark);
  color: #fff;
  font-weight: 600;
  border-radius: $radius;
  text-decoration: none;
  transition: top 0.2s ease;
}
.landing-skip-link:focus {
  top: 16px;
  outline: 2px solid var(--ds-brand-accent);
  outline-offset: 2px;
}

.landing-site {
  font-family: 'Cairo', 'Segoe UI', Tahoma, sans-serif;
  font-size: $font-body;
  line-height: 1.7;
  color: var(--ds-brand-text);
  background: var(--brand-surface-warm, #fbf9f0);
  min-height: 100vh;
  min-height: 100dvh;
  overflow-x: hidden;
  box-sizing: border-box;
  max-width: 100vw;
  -webkit-tap-highlight-color: rgba(var(--ds-brand-primary-rgb), 0.12);
  -webkit-font-smoothing: antialiased;
  text-rendering: optimizeLegibility;
}

/* تثبيت أقسام عند الروابط الداخلية (احتياطي مع التمرير البرمجي) */
.landing-site main section[id],
.landing-site #hero {
  scroll-margin-top: calc(76px + env(safe-area-inset-top, 0px));
}

@media (max-width: 768px) {
  .landing-site main section[id],
  .landing-site #hero {
    /* شريط تنقل مرن الارتفاع على الموبايل */
    scroll-margin-top: calc(88px + env(safe-area-inset-top, 0px));
  }

  .landing-site {
    font-family: 'Cairo', 'Segoe UI', Tahoma, sans-serif;
    font-size: 16.5px;
    -webkit-font-smoothing: antialiased;
  }
}

/* شريط CTA السفلي الثابت: هامش سفلي حتى لا يُغطى آخر المحتوى */
.landing-site.landing-sticky-bar-visible {
  padding-bottom: max(5.5rem, calc(4.5rem + env(safe-area-inset-bottom, 0px)));
}

.landing-site *,
.landing-site *::before,
.landing-site *::after {
  box-sizing: border-box;
}

.landing-container {
  max-width: $max-content;
  margin: 0 auto;
  padding: 0 $content-padding;
  width: 100%;

  @media (max-width: 768px) {
    padding-inline: max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }
}

.landing-grid {
  display: grid;
  grid-template-columns: repeat(12, 1fr);
  gap: $column-gap;
}

.landing-site :deep(h1, h2, h3, h4) {
  font-family: 'Cairo', 'Segoe UI', Tahoma, sans-serif;
}

.landing-navbar__logo-text,
.landing-navbar__link,
.landing-hero__brand,
.landing-hero__title,
.landing-section__title,
.landing-footer__heading {
  font-family: 'Cairo', 'Segoe UI', Tahoma, sans-serif;
}

/* Scroll-triggered animations — premium easing + soft blur */
.landing-animate {
  opacity: 0;
  transform: translateY(32px);
  filter: blur(6px);
  transition:
    opacity $anim-duration $ease-out,
    transform $anim-duration $ease-out,
    filter calc(#{$anim-duration} * 0.85) $ease-out;
  will-change: opacity, transform, filter;
}
.landing-animate.landing-visible {
  opacity: 1;
  transform: translateY(0);
  filter: blur(0);
}
.landing-animate--fade-up { transform: translateY(32px); }
.landing-animate--fade-in {
  transform: none;
  filter: blur(4px);
}
.landing-animate--slide-up { transform: translateY(44px); }
.landing-animate--scale-in { transform: translateY(14px) scale(0.96); }
.landing-animate.landing-visible.landing-animate--scale-in { transform: translateY(0) scale(1); }
.landing-animate--delay-1 { transition-delay: 0.1s; }
.landing-animate--delay-2 { transition-delay: 0.2s; }
.landing-animate--delay-3 { transition-delay: 0.32s; }
.landing-animate--delay-4 { transition-delay: 0.44s; }

@media (prefers-reduced-motion: reduce) {
  .landing-animate,
  .landing-animate.landing-visible,
  .landing-hero__media-glow,
  .landing-hero__media-img,
  .landing-hero__scroll-line,
  .landing-hero__content .landing-animate,
  .landing-cta__glow {
    transition: none !important;
    animation: none !important;
    opacity: 1 !important;
    transform: none !important;
    filter: none !important;
  }
}

/* Navbar */
.landing-navbar {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  z-index: 1000;
  height: 80px;
  min-height: 64px;
  display: flex;
  align-items: center;
  padding: 0 $content-padding;
  padding-top: env(safe-area-inset-top, 0);
  padding-inline: max(#{$content-padding}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  background: rgba(255, 255, 255, 0.92);
  backdrop-filter: blur(16px) saturate(1.2);
  -webkit-backdrop-filter: blur(16px) saturate(1.2);
  box-shadow: 0 1px 0 rgba(var(--brand-secondary-rgb), 0.06);
  transition: box-shadow 0.35s $ease-out, background 0.35s $ease-out, color 0.35s $ease-out, border-color 0.35s $ease-out;

  &--over-hero {
    background: transparent;
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
    box-shadow: none;
    color: #fff;

    .landing-navbar__logo-text,
    .landing-navbar__link,
    .landing-navbar__hamburger {
      color: #fff;
    }

    .landing-navbar__logo-mark {
      background: #fff;
      box-shadow: 0 8px 28px rgba(0, 0, 0, 0.28);
    }

    .landing-navbar__link {
      opacity: 0.88;
      &::after { background: #fff; }
      &:hover { color: #fff; opacity: 1; }
      &--active {
        color: #fff;
        opacity: 1;
        font-weight: 700;
        &::after { width: 100%; }
      }
    }

    .landing-navbar__btn--outline {
      color: #fff;
      border-color: rgba(255, 255, 255, 0.55);
      &:hover {
        background: rgba(255, 255, 255, 0.12);
        border-color: #fff;
      }
    }

    .landing-navbar__btn--primary {
      background: #fff;
      color: var(--ds-brand-primary-dark);
      &:hover {
        background: var(--brand-surface-warm, #f8fafc);
        box-shadow: 0 8px 28px rgba(0, 0, 0, 0.22);
      }
    }
  }

  &--scrolled {
    background: rgba(255, 255, 255, 0.94);
    box-shadow: 0 8px 32px rgba(var(--ds-brand-primary-dark-rgb), 0.08);
  }

  @media (max-width: 768px) {
    height: auto;
    min-height: 64px;
    padding-block: 12px;
    padding-inline: max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }

  @media (max-width: 400px) {
    padding-inline: max(16px, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }
}

.landing-navbar__inner {
  max-width: $max-content;
  width: 100%;
  margin: 0 auto;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: clamp(0.75rem, 2vw, 2rem);
  min-width: 0;
}

.landing-navbar__logo {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  text-decoration: none;
  color: var(--ds-brand-text);
  font-weight: 700;
  font-size: 1.25rem;
  min-width: 0;
  flex: 0 1 auto;
}

/* خلفية فاتحة حول اللوجو — اللوجو ألوانه غامقة فيختفي على الـ hero الداكن بدونها */
.landing-navbar__logo-mark {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 48px;
  height: 48px;
  padding: 4px;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 1px 0 rgba(var(--brand-secondary-rgb), 0.06), 0 6px 18px rgba(0, 0, 0, 0.12);
}

.landing-navbar__logo-img {
  height: 100%;
  width: 100%;
  object-fit: contain;
  display: block;
}

.landing-navbar__logo-text {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: min(12rem, 42vw);
  @media (max-width: 400px) {
    max-width: min(9rem, 38vw);
    font-size: 1.05rem;
  }
}

.landing-navbar__nav {
  display: flex;
  align-items: center;
  gap: 2rem;
}

.landing-navbar__link {
  color: var(--ds-brand-text);
  text-decoration: none;
  font-size: 0.9375rem;
  font-weight: 500;
  opacity: 0.9;
  transition: color 0.3s $ease-out, opacity 0.3s ease, transform 0.3s $ease-out;
  padding: 8px 0;
  border-radius: 4px;
  position: relative;

  &::after {
    content: '';
    position: absolute;
    bottom: 4px;
    right: 0;
    width: 0;
    height: 2px;
    background: var(--ds-brand-primary);
    border-radius: 2px;
    transition: width 0.4s $ease-out;
  }

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      color: var(--ds-brand-primary-dark);
      opacity: 1;
      transform: translateY(-1px);
      &::after { width: 100%; left: auto; right: 0; }
    }
  }

  &--active {
    color: var(--ds-brand-primary-dark);
    opacity: 1;
    font-weight: 700;
    &::after { width: 100%; left: auto; right: 0; }
  }

  &:focus-visible {
    outline: 2px solid var(--ds-brand-accent);
    outline-offset: 4px;
  }

  &--sm {
    font-size: 0.875rem;
  }
}

.landing-navbar__actions {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  min-width: 0;
}

.landing-navbar__user-pill {
  display: none;
  align-items: center;
  gap: 0.45rem;
  max-width: min(200px, 28vw);
  padding: 0.2rem 0.55rem 0.2rem 0.35rem;
  border-radius: 999px;
  background: rgba(16, 185, 129, 0.1);
  border: 1px solid rgba(16, 185, 129, 0.28);
}

@media (min-width: 1300px) {
  .landing-navbar__user-pill {
    display: inline-flex;
  }
}

.landing-navbar__user-avatar {
  flex-shrink: 0;
  width: 30px;
  height: 30px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.65rem;
  font-weight: 800;
  color: #fff;
  background: linear-gradient(135deg, rgb(16, 185, 129), rgb(5, 150, 105));
}

.landing-navbar__user-name {
  font-size: 0.8125rem;
  font-weight: 700;
  color: var(--ds-brand-text);
}

/* CTA: blue bg, border-radius pill */
.landing-navbar__btn {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  padding: 12px 24px;
  border-radius: 999px;
  font-size: 0.9375rem;
  font-weight: 600;
  text-decoration: none;
  transition:
    transform 0.4s $ease-out,
    box-shadow 0.4s $ease-out,
    background 0.3s ease,
    border-color 0.3s ease,
    color 0.3s ease;

  &::after {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(115deg, transparent 30%, rgba(255, 255, 255, 0.35) 50%, transparent 70%);
    background-size: 220% 100%;
    opacity: 0;
    pointer-events: none;
  }

  &--outline {
    color: var(--ds-brand-primary);
    background: transparent;
    border: 2px solid var(--ds-brand-primary);

    @media (hover: hover) and (pointer: fine) {
      &:hover {
        background: rgba(var(--ds-brand-primary-rgb), 0.08);
        transform: translateY(-2px);
        box-shadow: 0 10px 24px rgba(var(--ds-brand-primary-rgb), 0.16);
      }
    }
  }

  &--primary {
    color: #fff;
    background: var(--ds-brand-primary);

    @media (hover: hover) and (pointer: fine) {
      &:hover {
        background: color-mix(in srgb, var(--ds-brand-primary) 86%, #000);
        transform: translateY(-2px) scale(1.02);
        box-shadow: 0 12px 28px rgba(var(--ds-brand-primary-rgb), 0.38);

        &::after {
          opacity: 1;
          animation: pe-shine 0.9s linear;
        }
      }
    }
  }

  &:active {
    transform: translateY(0) scale(0.99);
  }
}

.landing-navbar__hamburger {
  display: none;
  align-items: center;
  justify-content: center;
  width: 48px;
  height: 48px;
  min-width: 48px;
  min-height: 48px;
  padding: 0;
  border: none;
  background: transparent;
  color: var(--ds-brand-text);
  cursor: pointer;
  border-radius: $radius;
  transition: background 0.2s, color 0.2s;
  touch-action: manipulation;

  &:hover {
    background: rgba(var(--ds-brand-primary-dark-rgb), 0.08);
    color: var(--ds-brand-primary-dark);
  }
}

/* Mobile drawer */
.landing-drawer-overlay {
  position: fixed;
  inset: 0;
  z-index: 1100;
  background: rgba(0, 0, 0, 0.4);
  backdrop-filter: blur(2px);
}

.landing-drawer {
  position: fixed;
  top: 0;
  right: 0;
  bottom: 0;
  width: min(320px, min(88vw, 100vw - 12px));
  max-width: 100%;
  max-height: 100dvh;
  z-index: 1101;
  background: #fff;
  box-shadow: -4px 0 24px rgba(0, 0, 0, 0.12);
  display: flex;
  flex-direction: column;
  padding-top: env(safe-area-inset-top, 0);
  padding-bottom: env(safe-area-inset-bottom, 0);
  box-sizing: border-box;
  overflow-y: auto;
  overscroll-behavior: contain;
  -webkit-overflow-scrolling: touch;
}

.landing-drawer__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 1.25rem 1.5rem;
  border-bottom: 1px solid rgba(0, 0, 0, 0.08);
}

.landing-drawer__session {
  border-bottom: 1px solid rgba(0, 0, 0, 0.06);
}

.landing-drawer__session-card {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
  border-radius: 12px;
  background: rgba(16, 185, 129, 0.08);
  border: 1px solid rgba(16, 185, 129, 0.22);
}

.landing-drawer__session-avatar {
  flex-shrink: 0;
  width: 40px;
  height: 40px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.8rem;
  font-weight: 800;
  color: #fff;
  background: linear-gradient(135deg, rgb(16, 185, 129), rgb(5, 150, 105));
}

.landing-drawer__session-text {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  min-width: 0;
}

.landing-drawer__session-label {
  font-size: 0.7rem;
  font-weight: 600;
  color: rgba(0, 0, 0, 0.55);
}

.landing-drawer__session-name {
  font-size: 0.9rem;
  font-weight: 700;
  color: var(--ds-brand-text);
  word-break: break-word;
}

.landing-drawer__logout-link {
  display: block;
  margin-top: 0.65rem;
  text-align: center;
  font-size: 0.875rem;
  font-weight: 600;
  color: rgba(0, 0, 0, 0.55);
  text-decoration: underline;
  text-underline-offset: 3px;

  &:hover {
    color: var(--ds-brand-primary);
  }
}

.landing-drawer__title {
  font-weight: 700;
  font-size: 1.125rem;
  color: var(--ds-brand-text);
}

.landing-drawer__close {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 44px;
  height: 44px;
  min-width: 44px;
  min-height: 44px;
  padding: 0;
  border: none;
  background: transparent;
  color: var(--ds-brand-text);
  cursor: pointer;
  border-radius: $radius;
  transition: background 0.2s;

  &:hover {
    background: rgba(var(--ds-brand-primary-dark-rgb), 0.08);
  }
}

.landing-drawer__nav {
  flex: 1;
  padding: 1rem 1.25rem 1.5rem;
  padding-bottom: max(1.5rem, env(safe-area-inset-bottom, 0px));
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.landing-drawer__link {
  display: flex;
  align-items: center;
  min-height: 48px;
  padding: 0.625rem 1rem;
  color: var(--ds-brand-text);
  text-decoration: none;
  font-weight: 600;
  font-size: 1rem;
  border-radius: 12px;
  transition: background 0.2s, color 0.2s;
  touch-action: manipulation;

  &:hover {
    background: rgba(var(--ds-brand-primary-dark-rgb), 0.08);
    color: var(--ds-brand-primary-dark);
  }

  &--active {
    background: rgba(var(--ds-brand-primary-dark-rgb), 0.1);
    color: var(--ds-brand-primary-dark);
    font-weight: 800;
  }

  &--outline {
    text-align: center;
    justify-content: center;
    border: 2px solid var(--ds-brand-primary);
    color: var(--ds-brand-primary);
    margin-top: 0.5rem;

    &:hover {
      background: rgba(var(--ds-brand-primary-rgb), 0.08);
      color: var(--ds-brand-primary);
    }
  }
}

.landing-drawer__btn {
  display: flex;
  align-items: center;
  justify-content: center;
  margin-top: 0.75rem;
  min-height: 52px;
  padding: 0.875rem 1.25rem;
  background: var(--ds-brand-primary);
  color: #fff;
  text-align: center;
  font-weight: 700;
  font-size: 1rem;
  text-decoration: none;
  border-radius: 12px;
  transition: background 0.2s, transform 0.2s;
  touch-action: manipulation;

  &:hover {
    background: color-mix(in srgb, var(--ds-brand-primary) 88%, #000);
  }
}

.landing-drawer-fade-enter-active,
.landing-drawer-fade-leave-active {
  transition: opacity 0.25s ease;
}
.landing-drawer-fade-enter-from,
.landing-drawer-fade-leave-to {
  opacity: 0;
}

.landing-drawer-slide-enter-active,
.landing-drawer-slide-leave-active {
  transition: transform 0.3s ease;
}
.landing-drawer-slide-enter-from,
.landing-drawer-slide-leave-to {
  transform: translateX(100%);
}

/* شاشات أقل من 1300px: إظهار القائمة الجانبية (هامبرجر) وزر تسجيل الدخول داخل الدراور */
@media (max-width: 1299px) {
  .landing-navbar__nav,
  .landing-navbar__actions {
    display: none;
  }
  .landing-navbar__hamburger {
    display: flex;
  }
}

/* Hero — full-bleed cinematic */
.landing-hero {
  position: relative;
  min-height: 100vh;
  min-height: 100dvh;
  display: flex;
  align-items: flex-end;
  overflow: hidden;
  color: #fff;
  padding: 0;
}

.landing-hero__media {
  position: absolute;
  inset: 0;
  z-index: 0;
  pointer-events: none;
}

.landing-hero__media-img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center 35%;
  transform: scale(1.04);
  animation: landing-hero-kenburns 22s ease-in-out infinite alternate;
}

.landing-hero__media-veil {
  position: absolute;
  inset: 0;
  background:
    linear-gradient(
      105deg,
      rgba(var(--brand-secondary-rgb), 0.96) 0%,
      rgba(var(--brand-secondary-rgb), 0.84) 42%,
      rgba(var(--brand-primary-rgb), 0.58) 72%,
      rgba(var(--brand-secondary-rgb), 0.38) 100%
    ),
    linear-gradient(180deg, rgba(0, 0, 0, 0.46) 0%, transparent 28%, rgba(0, 0, 0, 0.72) 100%);
}

.landing-hero__media-glow {
  position: absolute;
  width: min(52vw, 640px);
  height: min(52vw, 640px);
  right: -8%;
  bottom: 8%;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(var(--ds-brand-primary-rgb), 0.45) 0%, transparent 68%);
  filter: blur(8px);
  animation: landing-hero-glow 8s ease-in-out infinite alternate;
}

.landing-hero__media-grid {
  position: absolute;
  inset: 0;
  opacity: 0.18;
  background-image:
    linear-gradient(rgba(255, 255, 255, 0.07) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255, 255, 255, 0.07) 1px, transparent 1px);
  background-size: 72px 72px;
  mask-image: radial-gradient(ellipse 70% 60% at 70% 40%, #000 0%, transparent 75%);
}

.landing-hero__inner {
  position: relative;
  z-index: 1;
  max-width: $max-content;
  margin: 0 auto;
  width: 100%;
  padding: 7.5rem max(#{$content-padding}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px)) 5.5rem;
  display: block;
  min-width: 0;
}

.landing-hero__content {
  max-width: min(720px, 100%);
}

.landing-hero__brand {
  margin: 0 0 1rem;
  font-size: clamp(2.6rem, 7.2vw, 5.2rem);
  font-weight: 800;
  line-height: 1.08;
  letter-spacing: -0.02em;
  color: #fff;
  text-shadow: 0 12px 40px rgba(0, 0, 0, 0.28);
}

.landing-hero__title {
  font-size: clamp(1.35rem, 2.4vw, 1.85rem);
  font-weight: 600;
  color: rgba(255, 255, 255, 0.94);
  line-height: 1.45;
  margin: 0 0 1rem;
  max-width: 22ch;
}

.landing-hero__subtitle {
  font-size: clamp(1rem, 1.5vw, 1.15rem);
  line-height: 1.75;
  color: rgba(255, 255, 255, 0.78);
  margin: 0 0 2rem;
  max-width: 36ch;
}

.landing-hero__content .landing-animate {
  animation: landing-hero-enter 0.9s $ease-out both;
}
.landing-hero__content .landing-animate--delay-1 { animation-delay: 0.12s; }
.landing-hero__content .landing-animate--delay-2 { animation-delay: 0.24s; }
.landing-hero__content .landing-animate--delay-3 { animation-delay: 0.36s; }

@keyframes landing-hero-enter {
  from {
    opacity: 0;
    transform: translateY(28px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

.landing-hero__btns {
  display: flex;
  flex-wrap: wrap;
  gap: 0.9rem;
}

.landing-hero__btn {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  padding: 0.95rem 1.85rem;
  border-radius: 999px;
  font-size: 1rem;
  font-weight: 700;
  text-decoration: none;
  transition:
    transform 0.4s $ease-out,
    box-shadow 0.4s $ease-out,
    background 0.35s $ease-out,
    border-color 0.35s $ease-out,
    color 0.35s $ease-out;
  min-height: 54px;
  display: inline-flex;
  align-items: center;
  justify-content: center;

  &::after {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(115deg, transparent 30%, rgba(255, 255, 255, 0.45) 50%, transparent 70%);
    background-size: 220% 100%;
    opacity: 0;
    pointer-events: none;
    z-index: 0;
  }

  > * { position: relative; z-index: 1; }

  &--primary {
    color: var(--ds-brand-primary-dark);
    background: #fff;
    box-shadow: 0 12px 36px rgba(0, 0, 0, 0.22);

    @media (hover: hover) and (pointer: fine) {
      &:hover {
        transform: translateY(-4px) scale(1.02);
        box-shadow: 0 20px 48px rgba(0, 0, 0, 0.3);
        background: var(--brand-surface-warm, #f8fafc);

        &::after {
          opacity: 1;
          animation: pe-shine 0.95s linear;
        }
      }
    }
    &:active { transform: translateY(0) scale(0.99); }
  }

  &--secondary {
    color: #fff;
    border: 1.5px solid rgba(255, 255, 255, 0.55);
    background: rgba(255, 255, 255, 0.08);
    backdrop-filter: blur(8px);

    @media (hover: hover) and (pointer: fine) {
      &:hover {
        background: rgba(255, 255, 255, 0.18);
        border-color: #fff;
        transform: translateY(-4px);
        box-shadow: 0 14px 32px rgba(0, 0, 0, 0.18);
      }
    }
    &:active { transform: translateY(0); }
  }
}

.landing-hero__scroll {
  position: absolute;
  z-index: 2;
  left: 50%;
  bottom: 1.4rem;
  transform: translateX(-50%);
  width: 28px;
  height: 44px;
  border-radius: 999px;
  border: 1.5px solid rgba(255, 255, 255, 0.4);
  display: flex;
  align-items: flex-start;
  justify-content: center;
  padding-top: 8px;
  text-decoration: none;
  opacity: 0.75;
  transition: opacity 0.25s ease;

  &:hover { opacity: 1; }
}

.landing-hero__scroll-line {
  width: 3px;
  height: 10px;
  border-radius: 999px;
  background: #fff;
  animation: landing-scroll-pulse 1.6s $ease-out infinite;
}

@keyframes landing-hero-kenburns {
  from { transform: scale(1.04) translate3d(0, 0, 0); }
  to { transform: scale(1.1) translate3d(-1.2%, -0.8%, 0); }
}

@keyframes landing-hero-glow {
  from { opacity: 0.55; transform: translate3d(0, 0, 0) scale(1); }
  to { opacity: 0.95; transform: translate3d(-4%, -3%, 0) scale(1.08); }
}

@keyframes landing-scroll-pulse {
  0% { transform: translateY(0); opacity: 1; }
  70% { transform: translateY(12px); opacity: 0.2; }
  100% { transform: translateY(0); opacity: 1; }
}

/* من نحن — editorial firm profile (no blocky blue square) */
.landing-about {
  position: relative;
  overflow: hidden;
  background:
    radial-gradient(ellipse 55% 50% at 100% 0%, rgba(var(--ds-brand-primary-rgb), 0.07), transparent 60%),
    radial-gradient(ellipse 40% 45% at 0% 100%, rgba(var(--ds-brand-primary-dark-rgb), 0.05), transparent 55%),
    var(--brand-surface-warm, #fbf9f0);
}

.landing-about__ambient {
  position: absolute;
  inset: 0;
  pointer-events: none;
  background-image:
    linear-gradient(rgba(var(--brand-secondary-rgb), 0.035) 1px, transparent 1px),
    linear-gradient(90deg, rgba(var(--brand-secondary-rgb), 0.035) 1px, transparent 1px);
  background-size: 48px 48px;
  mask-image: radial-gradient(ellipse 70% 65% at 50% 40%, #000 20%, transparent 75%);
  opacity: 0.7;
}

.landing-about__stage {
  position: relative;
  z-index: 1;
  display: grid;
  grid-template-columns: minmax(0, 1.15fr) minmax(280px, 0.85fr);
  gap: clamp(1.75rem, 4.5vw, 3.75rem);
  align-items: center;
}

.landing-about__content {
  text-align: start;
  max-width: 640px;
}

.landing-about__eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  margin: 0 0 0.95rem;
  padding: 0.4rem 0.85rem;
  font-size: 0.8125rem;
  font-weight: 700;
  letter-spacing: 0.04em;
  color: var(--ds-brand-primary);
  background: rgba(var(--ds-brand-primary-rgb), 0.08);
  border: 1px solid rgba(var(--ds-brand-primary-rgb), 0.12);
  border-radius: 999px;
}

.landing-about__eyebrow-icon {
  opacity: 0.9;
}

.landing-about__text {
  font-size: 1.08rem;
  line-height: 1.95;
  color: rgba(var(--ds-brand-text-rgb), 0.84);
  margin: 0 0 1.5rem;
  font-family: 'Cairo', 'Segoe UI', Tahoma, sans-serif;
  max-width: 38rem;
}

.landing-about__pillars {
  list-style: none;
  margin: 0 0 1.75rem;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 0.75rem;
}

.landing-about__pillar {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.7rem;
  padding: 1rem 0.95rem;
  border-radius: 16px;
  background: rgba(255, 255, 255, 0.88);
  border: 1px solid rgba(var(--ds-brand-primary-dark-rgb), 0.08);
  box-shadow: 0 10px 28px rgba(var(--brand-secondary-rgb), 0.05);
  transition:
    transform 0.45s $ease-out,
    box-shadow 0.45s $ease-out,
    border-color 0.3s ease;
}

@media (hover: hover) and (pointer: fine) {
  .landing-about__pillar:hover {
    transform: translateY(-4px);
    border-color: rgba(var(--ds-brand-primary-rgb), 0.22);
    box-shadow: 0 18px 36px rgba(var(--brand-secondary-rgb), 0.1);

    .landing-about__pillar-icon {
      transform: scale(1.06);
      background: linear-gradient(145deg, rgba(var(--ds-brand-primary-rgb), 0.2), rgba(var(--ds-brand-primary-dark-rgb), 0.12));
    }
  }
}

.landing-about__pillar-icon {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  color: var(--ds-brand-primary);
  background: linear-gradient(145deg, rgba(var(--ds-brand-primary-rgb), 0.12), rgba(var(--ds-brand-primary-dark-rgb), 0.07));
  transition: transform 0.4s cubic-bezier(0.34, 1.4, 0.64, 1), background 0.3s ease;
}

.landing-about__pillar-label {
  font-size: 0.9rem;
  font-weight: 800;
  line-height: 1.4;
  color: var(--ds-brand-primary-dark);
}

.landing-about__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem 1rem;
}

.landing-about__cta {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  margin-top: 0;
}

.landing-about__cta-icon {
  transition: transform 0.4s cubic-bezier(0.34, 1.45, 0.64, 1);
}

.landing-about__cta:hover .landing-about__cta-icon {
  transform: translateX(-6px);
}

.landing-about__ghost {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 48px;
  padding: 0 1.25rem;
  border-radius: 999px;
  font-weight: 700;
  font-size: 0.95rem;
  text-decoration: none;
  color: var(--ds-brand-primary-dark);
  border: 1.5px solid rgba(var(--ds-brand-primary-dark-rgb), 0.18);
  background: transparent;
  transition:
    transform 0.4s $ease-out,
    border-color 0.3s ease,
    background 0.3s ease,
    box-shadow 0.35s ease;

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      transform: translateY(-2px);
      border-color: rgba(var(--ds-brand-primary-rgb), 0.4);
      background: rgba(var(--ds-brand-primary-rgb), 0.05);
      box-shadow: 0 10px 24px rgba(var(--brand-secondary-rgb), 0.08);
    }
  }
}

.landing-section__title--start {
  display: block;
  text-align: start;
  &::after {
    left: auto;
    right: 0;
    transform: none;
    background: linear-gradient(270deg, var(--ds-brand-primary), transparent);
  }
}

.landing-section__subtitle--start {
  text-align: start;
  margin-left: 0;
  margin-right: 0;
  max-width: 36rem;
}

.landing-about__aside {
  display: flex;
  justify-content: center;
  align-items: stretch;
}

.landing-about__profile {
  width: min(100%, 400px);
  border-radius: 24px;
  overflow: hidden;
  background: #fff;
  border: 1px solid rgba(var(--ds-brand-primary-dark-rgb), 0.08);
  box-shadow:
    0 1px 0 rgba(255, 255, 255, 0.85) inset,
    0 22px 54px rgba(var(--brand-secondary-rgb), 0.1);
  transition: transform 0.5s $ease-out, box-shadow 0.5s $ease-out;

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      transform: translateY(-6px);
      box-shadow:
        0 1px 0 rgba(255, 255, 255, 0.9) inset,
        0 28px 60px rgba(var(--brand-secondary-rgb), 0.14);
    }
  }
}

.landing-about__profile-band {
  display: flex;
  align-items: center;
  gap: 1rem;
  padding: 1.35rem 1.35rem 1.25rem;
  background:
    radial-gradient(ellipse 70% 90% at 15% 20%, rgba(var(--brand-accent-rgb), 0.4), transparent 55%),
    linear-gradient(
      135deg,
      color-mix(in srgb, var(--brand-primary) 74%, var(--brand-secondary)) 0%,
      var(--brand-secondary) 58%,
      color-mix(in srgb, var(--brand-secondary) 86%, #000) 100%
    );
  color: #fff;
}

.landing-about__profile-mark {
  flex-shrink: 0;
  width: 64px;
  height: 64px;
  border-radius: 16px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #fff;
  color: var(--ds-brand-primary-dark);
  box-shadow: 0 10px 24px rgba(0, 0, 0, 0.18);
  overflow: hidden;
}

.landing-about__profile-logo {
  width: 100%;
  height: 100%;
  object-fit: contain;
  padding: 6px;
}

.landing-about__profile-copy {
  min-width: 0;
}

.landing-about__profile-brand {
  margin: 0;
  font-size: 1.15rem;
  font-weight: 800;
  line-height: 1.35;
  color: #fff;
}

.landing-about__profile-tag {
  margin: 0.35rem 0 0;
  font-size: 0.8rem;
  font-weight: 600;
  letter-spacing: 0.03em;
  color: rgba(255, 255, 255, 0.78);
}

.landing-about__profile-body {
  padding: 1.35rem 1.35rem 1.25rem;
}

.landing-about__quote {
  margin: 0 0 1.25rem;
  padding: 0;
  border: none;
  font-size: 0.95rem;
  line-height: 1.85;
  color: rgba(var(--ds-brand-text-rgb), 0.78);
  position: relative;
}

.landing-about__quote::before {
  content: '';
  display: block;
  width: 36px;
  height: 3px;
  border-radius: 999px;
  background: linear-gradient(90deg, var(--ds-brand-primary), transparent);
  margin-bottom: 0.85rem;
}

.landing-about__creds {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 0.55rem;
  margin-bottom: 1.15rem;
}

.landing-about__cred {
  text-align: center;
  padding: 0.75rem 0.4rem;
  border-radius: 14px;
  background: rgba(var(--ds-brand-primary-dark-rgb), 0.035);
  border: 1px solid rgba(var(--ds-brand-primary-dark-rgb), 0.06);
}

.landing-about__cred-value {
  display: block;
  font-size: 1.05rem;
  font-weight: 800;
  color: var(--ds-brand-primary-dark);
  line-height: 1.2;
  margin-bottom: 0.25rem;
}

.landing-about__cred-label {
  display: block;
  font-size: 0.7rem;
  font-weight: 700;
  color: rgba(var(--ds-brand-text-rgb), 0.62);
  line-height: 1.35;
}

.landing-about__profile-foot {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.78rem;
  font-weight: 700;
  color: rgba(var(--ds-brand-text-rgb), 0.58);
}

.landing-about__profile-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--ds-brand-primary), var(--ds-brand-accent));
  box-shadow: 0 0 0 4px rgba(var(--ds-brand-primary-rgb), 0.12);
  flex-shrink: 0;
}

@media (max-width: 1024px) {
  .landing-hero__brand {
    font-size: clamp(2.2rem, 6vw, 3.6rem);
  }
  .landing-about__stage {
    grid-template-columns: 1fr;
    gap: 2rem;
  }
  .landing-about__content {
    max-width: none;
  }
  .landing-about__aside {
    order: 2;
  }
  .landing-about__content {
    order: 1;
  }
  .landing-about__profile {
    width: min(100%, 440px);
    margin-inline: auto;
  }
  .landing-about__pillars {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (max-width: 640px) {
  .landing-about__pillars {
    grid-template-columns: 1fr;
  }
  .landing-about__pillar {
    flex-direction: row;
    align-items: center;
    padding: 0.85rem 0.95rem;
  }
  .landing-about__actions {
    flex-direction: column;
    align-items: stretch;
  }
  .landing-about__cta,
  .landing-about__ghost {
    width: 100%;
    justify-content: center;
  }
  .landing-about__creds {
    gap: 0.45rem;
  }
  .landing-about__cred-value {
    font-size: 0.95rem;
  }
  .landing-about__cred-label {
    font-size: 0.65rem;
  }
}

@media (max-width: 400px) {
  .landing-about__profile-band {
    flex-direction: column;
    align-items: flex-start;
    text-align: start;
  }
  .landing-about__creds {
    grid-template-columns: 1fr;
  }
  .landing-about__cred {
    display: flex;
    align-items: center;
    justify-content: space-between;
    text-align: start;
    padding: 0.7rem 0.9rem;
  }
  .landing-about__cred-value {
    margin-bottom: 0;
  }
}

.landing-card__icon-wrap--feature {
  background: linear-gradient(145deg, rgba(var(--ds-brand-primary-rgb), 0.16), rgba(var(--ds-brand-primary-dark-rgb), 0.1));
  border: 1px solid rgba(var(--ds-brand-primary-rgb), 0.12);
}

/* Trusted By */
.landing-trusted {
  padding: 3rem $content-padding 3.25rem;
  background:
    linear-gradient(180deg, rgba(var(--ds-brand-primary-dark-rgb), 0.02) 0%, transparent 55%),
    rgba(255, 255, 255, 0.96);
  border-top: 1px solid rgba(var(--brand-secondary-rgb), 0.06);
  border-bottom: 1px solid rgba(var(--brand-secondary-rgb), 0.04);
}

.landing-trusted__track {
  max-width: $max-content;
  margin: 0 auto;
}

.landing-trusted__label {
  text-align: center;
  font-size: 1rem;
  color: rgba(var(--ds-brand-text-rgb), 0.62);
  margin: 0 0 1.75rem;
  font-weight: 600;
  letter-spacing: 0.01em;
}

.landing-trusted__grid {
  position: relative;
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 1.25rem 1.5rem;
  max-width: $max-content;
  margin: 0 auto;
  align-items: stretch;
  justify-items: center;
}

.landing-trusted__grid--expanded {
  grid-template-columns: repeat(4, minmax(0, 1fr));
}

.landing-trusted__logo {
  width: 100%;
  max-width: 168px;
  color: rgba(var(--ds-brand-primary-dark-rgb), 0.72);
  opacity: 1;
  filter: none !important;
  transition:
    color 0.3s $ease-out,
    transform 0.35s $ease-out,
    box-shadow 0.35s $ease-out,
    border-color 0.3s ease,
    background 0.3s ease;
  display: flex;
  flex-direction: column;
  gap: 0.55rem;
  align-items: center;
  justify-content: center;
  padding: 1rem 0.85rem 0.95rem;
  border-radius: 16px;
  border: 1px solid transparent;
  background: transparent;
}

.landing-trusted__logo-image {
  object-fit: contain;
  width: 100%;
  max-width: 120px;
  height: 48px;
  filter: none;
  opacity: 1;
}

.landing-trusted__icon-wrap {
  width: 64px;
  height: 64px;
  border-radius: 16px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(145deg, rgba(var(--ds-brand-primary-rgb), 0.1), rgba(var(--ds-brand-primary-dark-rgb), 0.06));
  border: 1px solid rgba(var(--ds-brand-primary-dark-rgb), 0.06);
  transition:
    transform 0.45s cubic-bezier(0.34, 1.4, 0.64, 1),
    background 0.35s ease,
    box-shadow 0.35s ease,
    border-color 0.3s ease;
}

.landing-trusted__icon {
  color: inherit !important;
}

.landing-trusted__name {
  font-size: 0.8rem;
  font-weight: 700;
  line-height: 1.35;
  opacity: 0.9;
  text-align: center;
  max-inline-size: 148px;
  color: var(--ds-brand-primary-dark);
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  white-space: normal;
}

@media (hover: hover) and (pointer: fine) {
  .landing-trusted__logo:hover {
    color: var(--ds-brand-primary-dark);
    transform: translateY(-6px);
    background: #fff;
    border-color: rgba(var(--ds-brand-primary-rgb), 0.16);
    box-shadow: 0 16px 36px rgba(var(--ds-brand-primary-dark-rgb), 0.1);

    .landing-trusted__icon-wrap {
      transform: scale(1.08) rotate(-3deg);
      background: linear-gradient(145deg, rgba(var(--ds-brand-primary-rgb), 0.18), rgba(var(--ds-brand-primary-dark-rgb), 0.1));
      border-color: rgba(var(--ds-brand-primary-rgb), 0.18);
      box-shadow: 0 10px 20px rgba(var(--ds-brand-primary-rgb), 0.14);
    }
  }
}

.landing-trusted__more-wrap {
  display: flex;
  justify-content: center;
  margin-top: 1.75rem;
}

.landing-trusted__more {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.4rem;
  min-height: 44px;
  padding: 0.65rem 1.35rem;
  border-radius: 999px;
  border: 1.5px solid rgba(var(--ds-brand-primary-dark-rgb), 0.14);
  background: #fff;
  color: var(--ds-brand-primary-dark);
  font-family: inherit;
  font-size: 0.9rem;
  font-weight: 800;
  cursor: pointer;
  box-shadow: 0 8px 22px rgba(var(--ds-brand-primary-dark-rgb), 0.06);
  transition:
    transform 0.4s cubic-bezier(0.34, 1.4, 0.64, 1),
    box-shadow 0.4s $ease-out,
    border-color 0.3s ease,
    background 0.3s ease,
    color 0.3s ease;
  touch-action: manipulation;

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      transform: translateY(-3px);
      border-color: rgba(var(--ds-brand-primary-rgb), 0.35);
      color: var(--ds-brand-primary);
      background: linear-gradient(180deg, #fff 0%, rgba(var(--ds-brand-primary-rgb), 0.05) 100%);
      box-shadow: 0 14px 32px rgba(var(--ds-brand-primary-rgb), 0.14);

      .landing-trusted__more-icon {
        transform: translateY(2px);
      }
    }
  }

  &:active {
    transform: translateY(0) scale(0.98);
  }

  &:focus-visible {
    outline: 2px solid var(--ds-brand-accent);
    outline-offset: 3px;
  }
}

.landing-trusted__more-icon {
  transition: transform 0.35s $ease-out;
}

.landing-trusted__more[aria-expanded='true'] .landing-trusted__more-icon {
  transform: translateY(-1px);
}

@media (max-width: 1024px) {
  .landing-trusted__grid,
  .landing-trusted__grid--expanded {
    grid-template-columns: repeat(4, minmax(0, 1fr));
  }
}

@media (max-width: 768px) {
  .landing-trusted {
    padding-inline: max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }
  .landing-trusted__grid,
  .landing-trusted__grid--expanded {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 1rem;
  }
}

@media (max-width: 520px) {
  .landing-trusted {
    padding: 2.1rem max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px)) 2.35rem;
  }
  .landing-trusted__label {
    font-size: 0.9rem;
    margin-bottom: 1.25rem;
  }
  .landing-trusted__grid,
  .landing-trusted__grid--expanded {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.85rem;
  }
  .landing-trusted__logo {
    max-width: none;
    padding: 0.85rem 0.65rem;
  }
  .landing-trusted__icon-wrap {
    width: 56px;
    height: 56px;
  }
  .landing-trusted__name {
    font-size: 0.74rem;
    max-inline-size: none;
  }
  .landing-trusted__more {
    width: 100%;
    max-width: 280px;
  }
}

@media (max-width: 1200px) {
  .landing-hero__inner {
    padding-top: 7rem;
  }
}

@media (max-width: 768px) {
  .landing-hero {
    align-items: center;
    min-height: 100svh;
  }
  .landing-hero__inner {
    padding: 6.5rem max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px)) 4.5rem;
    text-align: center;
  }
  .landing-hero__content {
    max-width: 36rem;
    margin-inline: auto;
    width: 100%;
  }
  .landing-hero__brand {
    font-size: clamp(2rem, 9vw, 2.75rem);
    margin-bottom: 0.85rem;
  }
  .landing-hero__title {
    font-size: clamp(1.15rem, 4.2vw, 1.4rem);
    margin-inline: auto;
    margin-bottom: 0.85rem;
    max-width: 18ch;
  }
  .landing-hero__subtitle {
    font-size: 1rem;
    margin-bottom: 1.5rem;
    margin-inline: auto;
    max-width: 32ch;
  }
  .landing-hero__btns {
    flex-direction: column;
    gap: 0.75rem;
    width: 100%;
    max-width: 100%;
  }
  .landing-hero__btn {
    width: 100%;
    min-height: $touch-target;
    touch-action: manipulation;
  }
  .landing-hero__scroll {
    display: none;
  }
}

/* شارات الثقة القديمة في الهيرو أُزيلت — يبقى قسم #trust أسفل الهيرو */

@media (max-width: 480px) {
  .landing-hero__inner {
    padding-block: 5.75rem 4rem;
  }
  .landing-hero__brand {
    font-size: clamp(1.75rem, 9.5vw, 2.35rem);
  }
  .landing-hero__title {
    max-width: none;
    font-size: clamp(1.05rem, 4.5vw, 1.25rem);
  }
  .landing-hero__subtitle {
    font-size: 0.95rem;
    max-width: none;
  }
}

/* Trust */
.landing-trust {
  padding: 3rem 1.5rem;
  background: #fff;
  text-align: center;
  border-top: 1px solid rgba(0, 0, 0, 0.06);
  border-bottom: 1px solid rgba(0, 0, 0, 0.06);
}

.landing-trust__title {
  font-size: 1rem;
  color: rgba(var(--ds-brand-text-rgb), 0.7);
  margin: 0 0 2rem;
  font-weight: 500;
}

.landing-trust__logos {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 2rem;
}

@media (max-width: 768px) {
  .landing-trust {
    padding: 2rem max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }
  .landing-trust__logos {
    gap: 1.25rem;
  }
}

.landing-trust__logo {
  color: rgba(var(--ds-brand-primary-dark-rgb), 0.4);
  transition: color 0.2s;
  &:hover {
    color: var(--ds-brand-primary-dark);
  }
}

/* Section common: Grid 1280px, 12-col gap 24px, padding Desktop 120 / Tablet 80 / Mobile 60 */
.landing-section {
  position: relative;
  padding: $section-spacing $content-padding;
  max-width: $max-content;
  margin: 0 auto;
  width: 100%;
  overflow-x: hidden;
}

.landing-section__bg-pattern {
  position: absolute;
  inset: 0;
  background: radial-gradient(circle at 0% 20%, rgba(var(--ds-brand-primary-dark-rgb), 0.02) 0%, transparent 40%);
  pointer-events: none;
}

.landing-section__head {
  text-align: center;
  margin-bottom: 0.25rem;
}

.landing-section__eyebrow {
  margin: 0 0 0.65rem;
  font-size: 0.8125rem;
  font-weight: 700;
  color: var(--ds-brand-primary);
  letter-spacing: 0.04em;
}

.landing-section__title {
  font-size: clamp($font-h3, 3vw, $font-h2);
  font-weight: 700;
  color: var(--ds-brand-primary-dark);
  text-align: center;
  margin: 0 0 16px;
  padding-bottom: 20px;
  line-height: 1.3;
  position: relative;
  display: inline-block;
  &::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 50%;
    transform: translateX(-50%);
    width: 48px;
    height: 3px;
    background: linear-gradient(90deg, transparent, var(--ds-brand-primary), transparent);
    border-radius: 2px;
    opacity: 0.8;
  }
}
.landing-section__subtitle {
  font-size: $font-body;
  color: var(--ds-brand-text-muted);
  text-align: center;
  margin: 0 0 3rem;
  max-width: min(560px, 100%);
  width: 100%;
  margin-left: auto;
  margin-right: auto;
  line-height: 1.6;
  box-sizing: border-box;
}
.landing-section__cta-wrap {
  text-align: center;
  margin-top: 2rem;
}
.landing-section__cta {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.4rem;
  min-height: $button-min-height;
  padding: 12px 28px;
  background: var(--ds-brand-primary);
  color: #fff;
  font-weight: 700;
  border-radius: 999px;
  text-decoration: none;
  position: relative;
  overflow: hidden;
  isolation: isolate;
  transition: transform 0.45s $ease-out, box-shadow 0.45s $ease-out, background 0.3s ease;

  &::after {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(115deg, transparent 30%, rgba(255, 255, 255, 0.28) 50%, transparent 70%);
    background-size: 220% 100%;
    opacity: 0;
    pointer-events: none;
  }
}
@media (hover: hover) and (pointer: fine) {
  .landing-section__cta:hover {
    transform: translateY(-4px) scale(1.015);
    box-shadow: 0 16px 36px rgba(var(--ds-brand-primary-rgb), 0.4);
    background: color-mix(in srgb, var(--ds-brand-primary) 88%, #000);

    &::after {
      opacity: 1;
      animation: pe-shine 0.9s linear;
    }
  }
}
.landing-section__cta:active {
  transform: translateY(0) scale(0.99);
}
.landing-section__cta:focus-visible {
  outline: 2px solid var(--ds-brand-accent);
  outline-offset: 2px;
}

@media (max-width: 1024px) {
  .landing-section {
    padding: $section-spacing-tablet $content-padding;
  }
}

@media (max-width: 768px) {
  .landing-section {
    padding: $section-spacing-mobile max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }
  .landing-section__title {
    margin-bottom: 0.9rem;
    line-height: 1.35;
  }
  .landing-section__subtitle {
    margin-bottom: 2.2rem;
    font-size: 16px;
    line-height: 1.75;
    max-width: min(34ch, 100%);
  }
}

@media (max-width: 480px) {
  .landing-section {
    padding: 48px max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }
  .landing-section__title {
    font-size: clamp(1.35rem, 5vw, 1.65rem);
    padding-bottom: 14px;
  }
  .landing-section__subtitle {
    margin-bottom: 1.9rem;
    font-size: 0.96rem;
  }
  .landing-section__cta {
    width: 100%;
    max-width: 100%;
    min-height: 52px;
    touch-action: manipulation;
  }
  .landing-sticky-contact {
    bottom: 16px;
    right: max(12px, env(safe-area-inset-right, 0px));
  }
}

/* Services: 3 col, gap 24px, card elevate */
.landing-services__grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 24px;
  max-width: 100%;
}

.landing-card--service {
  max-width: 380px;
  justify-self: center;
  width: 100%;
}

.landing-card--service-link {
  text-decoration: none;
  color: inherit;
  display: flex;
  flex-direction: column;
  cursor: pointer;
  position: relative;
  overflow: hidden;

  &::before {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(120deg, transparent 30%, rgba(255, 255, 255, 0.45) 50%, transparent 70%);
    background-size: 200% 100%;
    opacity: 0;
    transition: opacity 0.3s ease;
    pointer-events: none;
  }

  &:hover::before {
    opacity: 1;
    animation: pe-shine 1.1s linear;
  }
}

.landing-card__more {
  margin-top: auto;
  padding-top: 1.1rem;
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  font-size: 0.875rem;
  font-weight: 800;
  color: var(--ds-brand-primary);
  opacity: 0.85;
  transition: gap 0.35s $ease-out, opacity 0.25s ease, transform 0.35s $ease-out;
}

.landing-card--service-link:hover .landing-card__more {
  gap: 0.7rem;
  opacity: 1;
  transform: translateX(-2px);
}

@keyframes pe-shine {
  0% { background-position: 200% center; }
  100% { background-position: -200% center; }
}

@media (max-width: 1024px) {
  .landing-services__grid {
    grid-template-columns: repeat(2, 1fr);
  }
}

@media (max-width: 768px) {
  .landing-services__grid {
    grid-template-columns: 1fr;
    gap: 1.2rem;
  }
}

/* Articles teaser (homepage → /resources) */
.landing-articles__grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 24px;
  max-width: 100%;
}

.landing-card--article {
  max-width: 400px;
  justify-self: center;
  width: 100%;
  padding: 0;
  overflow: hidden;
  display: flex;
  flex-direction: column;
}

.landing-card--article-link {
  text-decoration: none;
  color: inherit;
  cursor: pointer;
}

.landing-card__article-media {
  position: relative;
  aspect-ratio: 16 / 10;
  background: rgba(var(--ds-brand-primary-dark-rgb), 0.06);
  display: flex;
  align-items: center;
  justify-content: center;
}

.landing-card__article-media--empty {
  min-height: 140px;
}

.landing-card__article-img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  transition: transform 0.7s $ease-out;
}

@media (hover: hover) and (pointer: fine) {
  .landing-card--article-link:hover .landing-card__article-img {
    transform: scale(1.06);
  }
}

.landing-card__article-placeholder-icon {
  color: rgba(var(--ds-brand-primary-dark-rgb), 0.35) !important;
}

.landing-card__article-body {
  padding: 1.25rem 1.35rem 1.5rem;
  display: flex;
  flex-direction: column;
  flex: 1;
}

.landing-card__article-meta {
  margin: 0 0 0.5rem;
  font-size: 0.8125rem;
  color: rgba(var(--ds-brand-text-rgb), 0.55);
  line-height: 1.5;
}

.landing-card__title--article {
  font-size: 1.05rem;
  margin-bottom: 0.5rem;
  line-height: 1.45;
}

.landing-card__desc--article {
  font-size: 0.9rem;
  margin-bottom: 0.75rem;
  flex: 1;
}

.landing-card__article-more {
  font-size: 0.875rem;
  font-weight: 600;
  color: var(--ds-brand-primary-dark);
  margin-top: auto;
}

.landing-section__cta--secondary {
  background: transparent;
  color: var(--ds-brand-primary-dark);
  border: 2px solid rgba(var(--ds-brand-primary-dark-rgb), 0.35);
  box-shadow: none;
}

@media (hover: hover) and (pointer: fine) {
  .landing-section__cta--secondary:hover {
    background: rgba(var(--ds-brand-primary-dark-rgb), 0.06);
    border-color: rgba(var(--ds-brand-primary-dark-rgb), 0.55);
    box-shadow: 0 12px 28px rgba(var(--ds-brand-primary-dark-rgb), 0.12);
    transform: translateY(-4px) scale(1.015);

    &::after {
      background: linear-gradient(115deg, transparent 30%, rgba(var(--brand-primary-rgb), 0.2) 50%, transparent 70%);
      background-size: 220% 100%;
    }
  }
}

@media (max-width: 1024px) {
  .landing-articles__grid {
    grid-template-columns: repeat(2, 1fr);
  }
}

@media (max-width: 768px) {
  .landing-articles__grid {
    grid-template-columns: 1fr;
    gap: 1.2rem;
  }
}

.landing-card {
  background: #fff;
  border-radius: 20px;
  padding: 32px;
  border: 1px solid rgba(var(--ds-brand-primary-dark-rgb), 0.07);
  box-shadow:
    0 1px 0 rgba(255, 255, 255, 0.7) inset,
    0 10px 30px rgba(var(--ds-brand-primary-dark-rgb), 0.05);
  transition:
    transform 0.55s $ease-out,
    box-shadow 0.55s $ease-out,
    border-color 0.3s ease,
    background 0.3s ease;

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      transform: translateY(-10px);
      box-shadow:
        0 1px 0 rgba(255, 255, 255, 0.85) inset,
        0 26px 56px rgba(var(--ds-brand-primary-dark-rgb), 0.14);
      border-color: rgba(var(--ds-brand-primary-rgb), 0.28);
    }
  }

  &:focus-within {
    outline: 2px solid rgba(var(--ds-brand-primary-dark-rgb), 0.3);
    outline-offset: 2px;
  }
}

@media (max-width: 768px) {
  .landing-card {
    padding: 1.5rem 1.35rem;
    border-radius: 14px;
    @media (hover: hover) and (pointer: fine) {
      &:hover {
        transform: translateY(-4px);
        box-shadow: 0 12px 28px rgba(var(--ds-brand-primary-dark-rgb), 0.08);
      }
    }
  }

  .landing-card__icon-wrap {
    margin-bottom: 1rem;
  }

  .landing-card__title {
    margin-bottom: 0.65rem;
    line-height: 1.5;
  }

  .landing-card__desc {
    line-height: 1.75;
  }
}

.landing-card__icon-wrap {
  width: 56px;
  height: 56px;
  border-radius: 16px;
  background: linear-gradient(145deg, rgba(var(--ds-brand-primary-rgb), 0.12), rgba(var(--ds-brand-primary-dark-rgb), 0.08));
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 1.25rem;
  transition:
    transform 0.45s cubic-bezier(0.34, 1.45, 0.64, 1),
    background 0.35s ease,
    box-shadow 0.35s ease;
}

.landing-card--service:hover .landing-card__icon-wrap,
.landing-card--feature:hover .landing-card__icon-wrap {
  transform: translateY(-4px) scale(1.08) rotate(-3deg);
  background: linear-gradient(145deg, rgba(var(--ds-brand-primary-rgb), 0.22), rgba(var(--ds-brand-primary-dark-rgb), 0.14));
  box-shadow: 0 12px 24px rgba(var(--ds-brand-primary-rgb), 0.18);
}

.landing-card--service:hover .landing-card__title,
.landing-card--feature:hover .landing-card__title,
.landing-card--article-link:hover .landing-card__title {
  color: var(--ds-brand-primary-dark);
}

.landing-card__icon-wrap--lg {
  width: 72px;
  height: 72px;
  margin-bottom: 1.5rem;
}

.landing-card__icon {
  color: var(--ds-brand-primary-dark) !important;
}

.landing-card__title {
  font-size: 1.125rem;
  font-weight: 600;
  color: var(--ds-brand-text);
  margin: 0 0 0.5rem;
  line-height: 1.4;
}

.landing-card__title--lg {
  font-size: 20px;
  margin-bottom: 0.75rem;
}

.landing-card__desc {
  font-size: 0.9375rem;
  line-height: 1.7;
  color: rgba(var(--ds-brand-text-rgb), 0.75);
  margin: 0;
}

.landing-card__desc--lg {
  font-size: 16px;
  line-height: 1.7;
}

/* Why us */
.landing-features {
  background: var(--ds-brand-surface-muted);
  margin-left: 0;
  margin-right: 0;
  padding-left: $content-padding;
  padding-right: $content-padding;
  max-width: 100%;
}

@media (max-width: 768px) {
  .landing-features {
    padding-left: max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
    padding-right: max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }

  .landing-features__grid {
    gap: 1.1rem;
  }
}

.landing-card__icon-feature {
  color: var(--ds-brand-primary) !important;
  margin-bottom: 0;
}

.landing-features .landing-section__title {
  margin-bottom: 16px;
}

.landing-features__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 260px), 1fr));
  gap: 1.5rem;
  max-width: $max-content;
  margin: 0 auto;
}

/* ══════════════════════════════════════════════════════════════════════════
   Statistics — أرقامنا تتحدث  (premium redesign)
══════════════════════════════════════════════════════════════════════════ */
.landing-stats {
  position: relative;
  background: linear-gradient(
    150deg,
    color-mix(in srgb, var(--brand-secondary) 88%, #000) 0%,
    var(--brand-secondary) 42%,
    color-mix(in srgb, var(--brand-secondary) 78%, var(--brand-primary)) 72%,
    color-mix(in srgb, var(--brand-secondary) 90%, #000) 100%
  );
  color: #fff;
  padding: 5rem $content-padding 4rem;
  overflow: hidden;
}

/* Decorative blobs */
.landing-stats__bg-circle {
  position: absolute;
  border-radius: 50%;
  pointer-events: none;

  &--1 {
    width: 500px;
    height: 500px;
    top: -180px;
    left: -140px;
    background: radial-gradient(circle, rgba(var(--brand-primary-rgb), 0.22) 0%, transparent 70%);
  }

  &--2 {
    width: 360px;
    height: 360px;
    bottom: -120px;
    right: -80px;
    background: radial-gradient(circle, rgba(var(--brand-accent-rgb), 0.18) 0%, transparent 70%);
  }
}

.landing-stats__bg-dots {
  position: absolute;
  inset: 0;
  background-image: radial-gradient(rgba(255, 255, 255, 0.04) 1px, transparent 1px);
  background-size: 28px 28px;
  pointer-events: none;
}

/* Inner wrapper */
.landing-stats__inner {
  max-width: $max-content;
  margin: 0 auto;
  width: 100%;
  position: relative;
  z-index: 1;
}

/* Header */
.landing-stats__header {
  text-align: center;
  margin-bottom: 3rem;
}

.landing-stats__eyebrow {
  display: inline-block;
  padding: 5px 16px;
  border-radius: 20px;
  background: rgba(255, 255, 255, 0.1);
  border: 1px solid rgba(255, 255, 255, 0.18);
  font-size: 0.78rem;
  font-weight: 700;
  letter-spacing: 1.2px;
  text-transform: uppercase;
  color: rgba(255, 255, 255, 0.85);
  margin-bottom: 14px;
}

.landing-stats__heading {
  font-size: clamp(1.6rem, 3.5vw, 2.2rem);
  font-weight: 800;
  margin: 0 0 10px;
  color: #fff;
  font-family: 'Cairo', 'Poppins', sans-serif;
  letter-spacing: -0.02em;
  line-height: 1.25;
}

.landing-stats__sub {
  color: rgba(255, 255, 255, 0.75);
  font-size: 1rem;
  margin: 0;
  font-weight: 400;
  max-width: 500px;
  margin: 0 auto;
  line-height: 1.6;
}

/* Stats Grid — يتوسّط بأي عدد بطاقات (3 أو 4) بدون أعمدة فارغة */
.landing-stats__grid {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  align-items: stretch;
  gap: 20px;
  margin-bottom: 2.5rem;
}

/* Stat Card */
.landing-stat {
  position: relative;
  flex: 1 1 260px;
  max-width: 340px;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  padding: 28px 20px 24px;
  background: rgba(255, 255, 255, 0.06);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 18px;
  backdrop-filter: blur(6px);
  transition: transform 0.45s $ease-out, background 0.35s ease, border-color 0.35s ease, box-shadow 0.45s $ease-out;
  overflow: hidden;

  /* Shimmer top line */
  &::before {
    content: '';
    position: absolute;
    top: 0;
    left: 20%;
    right: 20%;
    height: 2px;
    background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.45), transparent);
    border-radius: 2px;
    opacity: 0;
    transition: opacity 0.3s;
  }

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      transform: translateY(-8px) scale(1.01);
      background: rgba(255, 255, 255, 0.12);
      border-color: rgba(255, 255, 255, 0.28);
      box-shadow: 0 24px 56px rgba(0, 0, 0, 0.32), 0 0 0 1px rgba(255, 255, 255, 0.1);

      &::before { opacity: 1; }
      .landing-stat__icon-wrap {
        transform: scale(1.12) rotate(-4deg);
        background: rgba(255, 255, 255, 0.2);
      }
    }
  }
}

.landing-stat__icon-wrap {
  width: 52px;
  height: 52px;
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.1);
  border: 1px solid rgba(255, 255, 255, 0.14);
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 16px;
  transition: transform 0.25s, background 0.25s;
}

.landing-stat__icon {
  color: rgba(255, 255, 255, 0.9) !important;
}

.landing-stat__value {
  display: block;
  font-size: clamp(2.2rem, 4vw, 2.8rem);
  font-weight: 800;
  font-family: 'Cairo', 'Poppins', sans-serif;
  color: #fff;
  letter-spacing: -0.04em;
  line-height: 1;
  margin-bottom: 8px;
  background: linear-gradient(135deg, #fff 0%, rgba(255, 255, 255, 0.82) 100%);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.landing-stat__label {
  font-size: 0.95rem;
  color: rgba(255, 255, 255, 0.95);
  font-weight: 700;
  margin-bottom: 6px;
  line-height: 1.3;
}

.landing-stat__desc {
  font-size: 0.78rem;
  color: rgba(255, 255, 255, 0.55);
  font-weight: 400;
  line-height: 1.45;
}

/* Trust bar */
.landing-stats__trust-bar {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 20px;
  padding: 14px 24px;
  background: rgba(255, 255, 255, 0.06);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 50px;
  width: fit-content;
  margin: 0 auto;
  flex-wrap: wrap;
}

.landing-stats__trust-item {
  display: flex;
  align-items: center;
  gap: 7px;
  font-size: 0.8rem;
  color: rgba(255, 255, 255, 0.75);
  font-weight: 500;
  white-space: nowrap;

  .v-icon { color: rgba(255, 255, 255, 0.6) !important; }
}

.landing-stats__trust-sep {
  width: 1px;
  height: 14px;
  background: rgba(255, 255, 255, 0.2);
  flex-shrink: 0;
}

/* Responsive */
@media (max-width: 1024px) {
  .landing-stats__grid {
    gap: 14px;
  }

  /* flex-grow: 0 يمنع تمدد البطاقة الوحيدة في السطر الأخير لكامل العرض */
  .landing-stat {
    flex: 0 1 calc(50% - 7px);
    max-width: none;
  }
}

@media (max-width: 640px) {
  .landing-stats {
    padding: 3.6rem max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px)) 3rem;
  }

  .landing-stats__header { margin-bottom: 2.2rem; }

  .landing-stats__grid {
    gap: 10px;
  }

  .landing-stat {
    flex: 0 1 calc(50% - 5px);
    max-width: none;
    padding: 22px 14px 18px;
    border-radius: 14px;
  }

  .landing-stat__icon-wrap {
    width: 42px;
    height: 42px;
    border-radius: 11px;
    margin-bottom: 12px;
  }

  .landing-stat__value {
    font-size: clamp(1.7rem, 7vw, 2.1rem);
    margin-bottom: 5px;
  }

  .landing-stat__label {
    font-size: 0.83rem;
  }

  .landing-stat__desc {
    font-size: 0.72rem;
  }

  .landing-stats__trust-bar {
    gap: 11px;
    padding: 12px 14px;
  }

  .landing-stats__trust-sep { display: none; }

  .landing-stats__trust-item {
    font-size: 0.73rem;
    white-space: normal;
    text-align: center;
  }
}

@media (max-width: 420px) {
  .landing-stats {
    padding: 3rem max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px)) 2.5rem max(#{$content-padding-mobile}, env(safe-area-inset-right, 0px));
  }

  .landing-stats__grid {
    gap: 12px;
  }

  .landing-stat {
    flex: 1 1 100%;
    max-width: none;
    padding: 18px 16px 16px;
  }

  .landing-stats__trust-bar {
    flex-direction: column;
    align-items: stretch;
    width: 100%;
    max-width: 100%;
    border-radius: 16px;
    padding: 12px 14px;
    gap: 12px;
  }

  .landing-stats__trust-item {
    justify-content: center;
    text-align: center;
    font-size: 0.78rem;
  }
}

/* Process — خطوات العمل */
.landing-process {
  background: linear-gradient(180deg, rgba(var(--ds-brand-primary-dark-rgb), 0.02) 0%, transparent 50%, rgba(var(--ds-brand-primary-dark-rgb), 0.02) 100%);
}

.landing-process__steps {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 1.25rem;
  position: relative;
  max-width: 100%;
}

.landing-process__step {
  position: relative;
  display: flex;
  align-items: stretch;
}

.landing-process__step-inner {
  width: 100%;
  background: #fff;
  border: 1px solid rgba(var(--ds-brand-primary-dark-rgb), 0.07);
  border-radius: 20px;
  padding: 1.5rem 1.25rem 1.35rem;
  box-shadow: 0 10px 28px rgba(var(--ds-brand-primary-dark-rgb), 0.04);
  transition:
    transform 0.5s $ease-out,
    box-shadow 0.5s $ease-out,
    border-color 0.3s ease;

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      transform: translateY(-8px);
      border-color: rgba(var(--ds-brand-primary-rgb), 0.28);
      box-shadow: 0 24px 48px rgba(var(--ds-brand-primary-dark-rgb), 0.12);

      .landing-process__icon-wrap {
        transform: scale(1.08) rotate(-4deg);
        background: linear-gradient(145deg, rgba(var(--ds-brand-primary-rgb), 0.2), rgba(var(--ds-brand-primary-dark-rgb), 0.12));
        box-shadow: 0 10px 22px rgba(var(--ds-brand-primary-rgb), 0.16);
      }

      .landing-process__title {
        color: var(--ds-brand-primary-dark);
      }
    }
  }
}

.landing-process__num {
  display: inline-block;
  font-size: 0.75rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  color: var(--ds-brand-primary);
  margin-bottom: 0.85rem;
}

.landing-process__icon-wrap {
  width: 48px;
  height: 48px;
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(145deg, rgba(var(--ds-brand-primary-rgb), 0.12), rgba(var(--ds-brand-primary-dark-rgb), 0.08));
  margin-bottom: 1rem;
  transition: transform 0.45s cubic-bezier(0.34, 1.45, 0.64, 1), background 0.3s ease, box-shadow 0.3s ease;
}

.landing-process__icon {
  color: var(--ds-brand-primary-dark) !important;
}

.landing-process__title {
  margin: 0 0 0.55rem;
  font-size: 1.05rem;
  font-weight: 800;
  color: var(--ds-brand-primary-dark);
}

.landing-process__desc {
  margin: 0;
  font-size: 0.9rem;
  line-height: 1.7;
  color: rgba(var(--ds-brand-text-rgb), 0.72);
}

.landing-process__connector {
  display: none;
}

@media (max-width: 1024px) {
  .landing-process__steps {
    grid-template-columns: repeat(2, 1fr);
  }
}

@media (max-width: 640px) {
  .landing-process__steps {
    grid-template-columns: 1fr;
  }
  .landing-process__step-inner {
    padding: 1.25rem 1.1rem 1.2rem;
  }
  .landing-process__title {
    font-size: 1rem;
  }
  .landing-process__desc {
    font-size: 0.88rem;
  }
}

@media (max-width: 360px) {
  .landing-hero__title {
    font-size: 24px;
  }
  .landing-section {
    padding: 40px max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }
}

/* CTA band */
.landing-cta {
  position: relative;
  padding: $section-spacing $content-padding;
  background:
    radial-gradient(ellipse 60% 80% at 80% 20%, rgba(var(--brand-accent-rgb), 0.38), transparent 55%),
    linear-gradient(
      135deg,
      color-mix(in srgb, var(--brand-primary) 70%, var(--brand-secondary)) 0%,
      var(--brand-secondary) 52%,
      color-mix(in srgb, var(--brand-secondary) 88%, #000) 100%
    );
  color: #fff;
  text-align: center;
  overflow: hidden;
}

.landing-cta__glow {
  position: absolute;
  inset: auto auto -30% -10%;
  width: 55%;
  height: 70%;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(var(--ds-brand-primary-rgb), 0.35), transparent 70%);
  pointer-events: none;
  animation: landing-hero-glow 9s ease-in-out infinite alternate;
}

.landing-cta__inner {
  position: relative;
  z-index: 1;
  max-width: $max-content;
  margin: 0 auto;
}

.landing-cta__title {
  font-size: clamp(1.65rem, 3.2vw, 2.5rem);
  font-weight: 800;
  margin: 0 0 0.85rem;
  line-height: 1.35;
  letter-spacing: -0.02em;
  color: #fff;
  text-shadow: 0 8px 28px rgba(0, 0, 0, 0.22);
}

.landing-cta__subtitle {
  font-size: 1.125rem;
  color: rgba(255, 255, 255, 0.88);
  margin: 0 auto 2rem;
  line-height: 1.7;
  max-width: 34ch;
  opacity: 1;
}

.landing-cta__btn {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 1rem 2.5rem;
  min-height: 56px;
  background: #fff;
  color: var(--ds-brand-primary-dark);
  font-weight: 800;
  font-size: 1.0625rem;
  border-radius: 999px;
  text-decoration: none;
  transition: transform 0.45s $ease-out, box-shadow 0.45s $ease-out, background 0.25s ease;
  line-height: 1.4;
  box-shadow: 0 14px 36px rgba(0, 0, 0, 0.22);

  &::after {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(115deg, transparent 30%, rgba(var(--brand-primary-rgb), 0.16) 50%, transparent 70%);
    background-size: 220% 100%;
    opacity: 0;
    pointer-events: none;
  }

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      transform: translateY(-4px) scale(1.02);
      box-shadow: 0 22px 48px rgba(0, 0, 0, 0.3);
      background: var(--brand-surface-warm, #f8fafc);
      color: var(--ds-brand-primary-dark);

      &::after {
        opacity: 1;
        animation: pe-shine 0.95s linear;
      }
    }
  }
  &:active {
    transform: translateY(0) scale(0.99);
  }
}

@media (max-width: 768px) {
  .landing-cta {
    padding: 60px max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }
  .landing-cta__btn {
    width: 100%;
    max-width: 100%;
    min-height: 56px;
    touch-action: manipulation;
  }
}

/* Contact — قسم تواصل معنا (تصميم احترافي ومتناسق) */
.landing-contact {
  background: linear-gradient(180deg, rgba(var(--ds-brand-primary-dark-rgb), 0.02) 0%, rgba(var(--ds-brand-primary-dark-rgb), 0.06) 35%, rgba(var(--ds-brand-primary-rgb), 0.04) 70%, rgba(var(--ds-brand-primary-dark-rgb), 0.02) 100%);
  position: relative;
  padding-top: 4rem;
  padding-bottom: 5rem;
}

.landing-contact__bg-pattern {
  position: absolute;
  inset: 0;
  opacity: 0.4;
  background-image: radial-gradient(rgba(var(--ds-brand-primary-dark-rgb), 0.06) 1px, transparent 1px);
  background-size: 24px 24px;
  pointer-events: none;
}

.landing-contact__wrap {
  max-width: 720px;
  margin: 0 auto;
  width: 100%;
  position: relative;
  z-index: 1;
}

.landing-contact__header {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  margin-bottom: 2.5rem;
  padding-inline: 0.5rem;
}

.landing-contact__title {
  font-size: clamp(1.55rem, 3.2vw, 2.15rem);
  font-weight: 800;
  color: var(--ds-brand-primary-dark);
  margin: 0 0 0.75rem;
  line-height: 1.3;
  letter-spacing: -0.02em;
  font-family: 'Cairo', 'Segoe UI', Tahoma, sans-serif;
}

.landing-contact__subtitle {
  font-size: 1.125rem;
  color: var(--ds-brand-text-muted);
  margin: 0 0 1rem;
  line-height: 1.65;
  max-width: 440px;
  margin-left: auto;
  margin-right: auto;
}

.landing-contact__trust-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 1rem 1.75rem;
}

.landing-contact__trust-item {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.9375rem;
  font-weight: 500;
  color: var(--ds-brand-text-muted);
  padding: 0.5rem 1rem;
  background: rgba(255, 255, 255, 0.9);
  border-radius: 100px;
  border: 1px solid rgba(var(--ds-brand-primary-dark-rgb), 0.08);
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
  transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
  &:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(var(--ds-brand-primary-dark-rgb), 0.08);
    border-color: rgba(var(--ds-brand-primary-rgb), 0.15);
  }
}

.landing-contact__trust-icon {
  color: var(--ds-brand-primary);
  flex-shrink: 0;
  opacity: 0.95;
}

.landing-contact__card {
  position: relative;
  max-width: 640px;
  margin: 0 auto;
  padding: 2.5rem 2.25rem 2.75rem;
  background: #fff;
  border-radius: 20px;
  box-shadow: 0 4px 20px rgba(var(--ds-brand-primary-dark-rgb), 0.06), 0 10px 40px rgba(0, 0, 0, 0.06), 0 0 0 1px rgba(var(--ds-brand-primary-dark-rgb), 0.05);
  border: 1px solid rgba(var(--ds-brand-primary-dark-rgb), 0.06);
  overflow: hidden;
  transition: box-shadow 0.5s $ease-out, transform 0.5s $ease-out, border-color 0.35s ease;

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      transform: translateY(-4px);
      border-color: rgba(var(--ds-brand-primary-rgb), 0.16);
      box-shadow:
        0 12px 36px rgba(var(--ds-brand-primary-dark-rgb), 0.1),
        0 20px 56px rgba(0, 0, 0, 0.08),
        0 0 0 1px rgba(var(--ds-brand-primary-dark-rgb), 0.08);
    }
  }
}

.landing-contact__card-accent {
  position: absolute;
  top: 0;
  inset-inline-start: 0;
  width: 4px;
  height: 88px;
  background: linear-gradient(180deg, var(--ds-brand-primary) 0%, var(--ds-brand-accent) 100%);
  border-radius: 0 8px 8px 0;
  opacity: 0.95;
}

.landing-contact__alert {
  display: flex;
  align-items: flex-start;
  gap: 0.75rem;
  width: 100%;
  margin: 0 0 1.5rem;
  padding: 1rem 1.25rem;
  border-radius: 14px;
  font-size: 0.9375rem;
  line-height: 1.55;
  box-sizing: border-box;
  text-align: start;

  .landing-contact__alert-icon {
    flex-shrink: 0;
    margin-top: 0.1em;
  }
  &--success {
    background: linear-gradient(135deg, rgba(22, 163, 74, 0.08) 0%, rgba(22, 163, 74, 0.04) 100%);
    color: #15803d;
    border: 1px solid rgba(22, 163, 74, 0.2);
  }
  &--success .landing-contact__alert-icon {
    color: #16a34a;
  }
  &--error {
    background: linear-gradient(135deg, rgba(220, 38, 38, 0.06) 0%, rgba(220, 38, 38, 0.02) 100%);
    color: #b91c1c;
    border: 1px solid rgba(220, 38, 38, 0.2);
  }
  &--error .landing-contact__alert-icon {
    color: #dc2626;
  }
}

.landing-contact__form-intro {
  display: flex;
  align-items: center;
  gap: 0.625rem;
  margin: 0 0 1.5rem;
  padding: 1rem 1.125rem;
  background: linear-gradient(135deg, rgba(var(--ds-brand-primary-rgb), 0.06) 0%, rgba(var(--ds-brand-primary-dark-rgb), 0.03) 100%);
  border-radius: 14px;
  border: 1px solid rgba(var(--ds-brand-primary-rgb), 0.08);
  font-size: 0.9375rem;
  color: var(--ds-brand-text);
  line-height: 1.55;
}

.landing-contact__form-intro-icon {
  color: var(--ds-brand-primary);
  flex-shrink: 0;
  opacity: 0.95;
}

.landing-contact__form {
  width: 100%;
}

.landing-contact__section {
  margin-bottom: 0.75rem;
}

.landing-contact__section-title {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.875rem;
  font-weight: 700;
  color: var(--ds-brand-primary-dark);
  letter-spacing: 0.02em;
}

.landing-contact__grid {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 1.25rem 1.5rem;
  margin-bottom: 1.5rem;
}

.landing-contact__grid--3 {
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.landing-contact__grid--2 {
  grid-template-columns: repeat(2, minmax(0, 1fr));
}

@media (max-width: 1024px) {
  .landing-contact__grid--3 {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

.landing-contact__field {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;

  &--full {
    grid-column: 1 / -1;
  }
  &--invalid .landing-contact__input-wrap {
    border-color: rgba(220, 38, 38, 0.4);
    box-shadow: 0 0 0 2px rgba(220, 38, 38, 0.08);
  }
}

.landing-contact__field-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.landing-contact__label {
  font-size: 0.875rem;
  font-weight: 600;
  color: var(--ds-brand-text);
  letter-spacing: 0.01em;
}

.landing-contact__required {
  color: #dc2626;
  font-weight: 700;
}

.landing-contact__optional {
  font-weight: 500;
  font-size: 0.8125rem;
  color: var(--ds-brand-text-muted);
}

.landing-contact__input-wrap {
  display: flex;
  align-items: center;
  gap: 0;
  position: relative;
  padding-inline-end: 0.75rem;
  padding-inline-start: 1rem;
  min-height: 52px;
  border: 1px solid rgba(var(--ds-brand-primary-dark-rgb), 0.12);
  border-radius: 14px;
  background: rgba(var(--ds-brand-bg-app-rgb), 0.6);
  transition: border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
  &:hover {
    border-color: rgba(var(--ds-brand-primary-dark-rgb), 0.2);
    background: rgba(var(--ds-brand-bg-app-rgb), 0.9);
  }
  &:focus-within {
    border-color: var(--ds-brand-primary);
    box-shadow: 0 0 0 3px rgba(var(--ds-brand-primary-rgb), 0.12);
    background: #fff;
  }
  &--textarea {
    align-items: flex-start;
    min-height: auto;
    padding: 0.75rem 1rem 0.75rem 0.75rem;
  }
}

.landing-contact__input-icon {
  flex-shrink: 0;
  color: var(--ds-brand-text-muted);
  opacity: 0.75;
  margin-inline-end: 0.75rem;
  pointer-events: none;
  &--textarea {
    margin-top: 0.5rem;
    margin-inline-end: 0.625rem;
  }
}

.landing-contact__input {
  flex: 1;
  min-width: 0;
  padding: 0.875rem 0;
  border: none;
  background: transparent;
  font-size: 1rem;
  font-family: inherit;
  color: var(--ds-brand-text);
  box-sizing: border-box;
  text-align: right;
  direction: rtl;
  &::placeholder {
    color: rgba(var(--ds-brand-text-muted-rgb), 0.75);
  }
  &:focus {
    outline: none;
  }
}

.landing-contact__textarea {
  flex: 1;
  min-width: 0;
  resize: vertical;
  min-height: 130px;
  padding: 0.5rem 0;
  border: none;
  background: transparent;
  font-size: 1rem;
  font-family: inherit;
  line-height: 1.6;
  color: var(--ds-brand-text);
  text-align: right;
  direction: rtl;
  &::placeholder {
    color: rgba(var(--ds-brand-text-muted-rgb), 0.75);
  }
  &:focus {
    outline: none;
  }
}

.landing-contact__char-count {
  font-size: 0.75rem;
  font-weight: 500;
  color: var(--ds-brand-text-muted);
  letter-spacing: 0.02em;
  &--warn {
    color: #b45309;
  }
}

.landing-contact__error {
  font-size: 0.8125rem;
  color: #b91c1c;
  margin-top: 0.25rem;
  display: flex;
  align-items: center;
  gap: 0.35rem;
}

.landing-contact__actions {
  margin-top: 1.75rem;
  padding-top: 1.5rem;
  border-top: 1px solid rgba(var(--ds-brand-primary-dark-rgb), 0.06);
}

.landing-contact__submit {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  width: 100%;
  padding: 1rem 1.5rem;
  min-height: 56px;
  background: linear-gradient(145deg, var(--ds-brand-primary) 0%, color-mix(in srgb, var(--ds-brand-primary) 88%, #000) 100%);
  color: #fff;
  border: none;
  border-radius: 14px;
  font-size: 1.0625rem;
  font-weight: 600;
  cursor: pointer;
  transition: transform 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
  letter-spacing: 0.02em;

  &:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 10px 28px rgba(var(--ds-brand-primary-rgb), 0.4);
    background: linear-gradient(145deg, color-mix(in srgb, var(--ds-brand-primary) 94%, #000) 0%, color-mix(in srgb, var(--ds-brand-primary) 86%, #000) 100%);
  }
  &:active:not(:disabled) {
    transform: translateY(0);
  }
  &:focus-visible {
    outline: 2px solid var(--ds-brand-accent);
    outline-offset: 2px;
  }
  &:disabled {
    opacity: 0.85;
    cursor: not-allowed;
    transform: none;
    box-shadow: none;
  }
}

.landing-contact__submit-icon {
  flex-shrink: 0;
}

.landing-contact__submit-hint {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.4rem;
  margin: 0.75rem 0 0;
  font-size: 0.8125rem;
  color: var(--ds-brand-text-muted);
}

.landing-contact__spinner {
  width: 22px;
  height: 22px;
  border: 2px solid rgba(255, 255, 255, 0.35);
  border-top-color: #fff;
  border-radius: 50%;
  animation: landing-contact-spin 0.65s linear infinite;
  flex-shrink: 0;
}

@keyframes landing-contact-spin {
  to { transform: rotate(360deg); }
}

@media (max-width: 900px) {
  .landing-contact__grid {
    grid-template-columns: repeat(2, 1fr);
  }
}

@media (max-width: 768px) {
  .landing-contact {
    padding-top: 3rem;
    padding-bottom: 4rem;
  }
  .landing-contact__header {
    margin-bottom: 2.25rem;
  }
  .landing-contact__badge {
    margin-bottom: 1rem;
  }
  .landing-contact__header-icon-wrap {
    gap: 0.75rem;
  }
  .landing-contact__header-icon {
    width: 56px;
    height: 56px;
  }
  .landing-contact__subtitle {
    font-size: 1rem;
  }
  .landing-contact__promise {
    font-size: 0.875rem;
    padding: 0.5rem 1rem;
    margin-bottom: 1.5rem;
  }
  .landing-contact__promise-icon {
    width: 20px;
    height: 20px;
  }
  .landing-contact__trust-list {
    gap: 0.9rem 1.35rem;
  }
  .landing-contact__trust-item {
    font-size: 0.875rem;
    padding: 0.4rem 0.875rem;
  }
  .landing-contact__card {
    padding: 1.65rem 1.35rem 2.1rem;
    border-radius: 18px;
  }
  .landing-contact__card-accent {
    height: 64px;
    width: 4px;
  }
  .landing-contact__alert {
    padding: 0.875rem 1rem;
    margin-bottom: 1.25rem;
  }
  .landing-contact__form-intro {
    margin-bottom: 1.25rem;
    padding: 0.875rem 1rem;
  }
  .landing-contact__section {
    margin-bottom: 0.5rem;
  }
  .landing-contact__grid {
    grid-template-columns: 1fr;
    gap: 1.1rem;
    margin-bottom: 1.35rem;
  }
  .landing-contact__input-wrap {
    min-height: 52px;
  }
  .landing-contact__input-wrap--textarea {
    padding: 0.625rem 0.75rem;
  }
  .landing-contact__textarea {
    min-height: 120px;
  }
  .landing-contact__field-row {
    margin-bottom: 0.125rem;
  }
  .landing-contact__char-count {
    font-size: 0.6875rem;
  }
  .landing-contact__actions {
    margin-top: 1.5rem;
    padding-top: 1.25rem;
  }
  .landing-contact__submit {
    min-height: 52px;
    font-size: 1rem;
  }
  .landing-contact__submit-hint {
    margin-top: 0.5rem;
    font-size: 0.75rem;
  }
}

@media (max-width: 480px) {
  .landing-contact {
    padding-top: 2.8rem;
    padding-bottom: 3.6rem;
  }

  .landing-contact__header {
    margin-bottom: 2rem;
  }

  .landing-contact__input,
  .landing-contact__textarea {
    font-size: 16px;
  }

  .landing-contact__card {
    padding: 1.5rem 1.2rem 1.85rem;
    border-radius: 16px;
  }

  .landing-contact__submit {
    min-height: 54px;
    font-size: 1.0625rem;
    touch-action: manipulation;
  }
}

@keyframes landing-footer-contact-in {
  from {
    opacity: 0;
    transform: translateY(16px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

/* Compact professional footer */
.landing-foot {
  background: var(--brand-secondary);
  color: rgba(255, 255, 255, 0.75);
  margin-top: 0;
}

.landing-foot__main {
  max-width: $max-content;
  margin: 0 auto;
  padding: 28px max(#{$content-padding}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  display: flex;
  align-items: center;
  gap: 1.25rem 1.75rem;
  flex-wrap: wrap;
}

.landing-foot__brand {
  display: inline-flex;
  align-items: center;
  gap: 0.55rem;
  text-decoration: none;
  color: #fff;
  font-weight: 800;
  font-size: 1.05rem;
}

.landing-foot__brand-block {
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
  max-width: 280px;
}

.landing-foot__tagline {
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
}

.landing-foot__tagline-main {
  color: rgba(255, 255, 255, 0.88);
  font-size: 0.8125rem;
  font-weight: 600;
  line-height: 1.45;
}

.landing-foot__tagline-intro {
  color: rgba(255, 255, 255, 0.55);
  font-size: 0.75rem;
  line-height: 1.5;
}

.landing-foot__logo-mark {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 40px;
  height: 40px;
  padding: 4px;
  border-radius: 10px;
  background: #fff;
  box-shadow: 0 4px 14px rgba(0, 0, 0, 0.2);
}

.landing-foot__logo {
  height: 100%;
  width: 100%;
  object-fit: contain;
  display: block;
}

.landing-foot__nav {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem 1.15rem;
  margin-inline-start: auto;
}

.landing-foot__link {
  color: rgba(255, 255, 255, 0.62);
  text-decoration: none;
  font-size: 0.875rem;
  font-weight: 600;
  transition: color 0.18s ease;

  &:hover { color: #fff; }
}

.landing-foot__contact {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  width: 100%;
}

.landing-foot__chip {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.4rem 0.85rem;
  border-radius: 999px;
  border: 1px solid rgba(255, 255, 255, 0.12);
  background: rgba(255, 255, 255, 0.04);
  color: rgba(255, 255, 255, 0.82);
  text-decoration: none;
  font-size: 0.8125rem;
  font-weight: 600;
  transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease;

  &:hover {
    background: rgba(255, 255, 255, 0.1);
    border-color: rgba(255, 255, 255, 0.22);
    color: #fff;
  }

  &--accent {
    border-color: rgba(var(--brand-accent-rgb), 0.35);
    color: var(--brand-accent);
  }
}

.landing-foot__legal {
  border-top: 1px solid rgba(255, 255, 255, 0.07);
  background: rgba(0, 0, 0, 0.22);
  padding: 12px max(#{$content-padding}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  flex-wrap: wrap;
}

.landing-foot__copy {
  font-size: 0.8rem;
  color: rgba(255, 255, 255, 0.42);
}

.landing-foot__version {
  margin-inline-start: 0.4rem;
  padding: 1px 7px;
  border-radius: 999px;
  font-size: 0.6875rem;
  font-weight: 700;
  color: rgba(255, 255, 255, 0.7);
  background: rgba(255, 255, 255, 0.08);
  border: 1px solid rgba(255, 255, 255, 0.12);
}

.landing-foot__vendor {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  text-decoration: none;
  color: rgba(255, 255, 255, 0.45);
  font-size: 0.78rem;
  font-weight: 600;

  &:hover { color: rgba(255, 255, 255, 0.82); }
}

.landing-foot__vendor-icon {
  width: 1rem;
  height: 1rem;
  opacity: 0.7;
}

@media (max-width: 768px) {
  .landing-foot__main {
    flex-direction: column;
    align-items: flex-start;
    padding-inline: max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }

  .landing-foot__nav {
    margin-inline-start: 0;
  }

  .landing-foot__legal {
    padding-inline: max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }
}

/* Footer — طبقات لونية، زجاج خفيف، روابط واضحة، خريطة بإطار مميز */
.landing-footer {
  position: relative;
  isolation: isolate;
  overflow-x: clip;
  color: rgba(255, 255, 255, 0.93);
  padding: clamp(2.25rem, 5vw, 3.2rem) max(1rem, env(safe-area-inset-right, 0px)) 0 max(1rem, env(safe-area-inset-left, 0px));
  background:
    linear-gradient(
      168deg,
      color-mix(in srgb, var(--brand-secondary) 88%, #000) 0%,
      var(--brand-secondary) 42%,
      color-mix(in srgb, var(--brand-secondary) 90%, var(--brand-primary)) 74%,
      color-mix(in srgb, var(--brand-secondary) 92%, #000) 100%
    );

  &::before {
    content: '';
    position: absolute;
    inset: 0 0 auto 0;
    z-index: 2;
    height: 3px;
    background: linear-gradient(
      90deg,
      transparent 0%,
      rgba(var(--brand-accent-rgb), 0.35) 18%,
      rgba(var(--brand-accent-rgb), 0.75) 50%,
      rgba(var(--brand-primary-rgb), 0.55) 82%,
      transparent 100%
    );
    opacity: 0.98;
    pointer-events: none;
  }

  &::after {
    content: '';
    position: absolute;
    inset: 0;
    z-index: 0;
    background:
      radial-gradient(ellipse 130% 70% at 50% 115%, rgba(var(--brand-primary-rgb), 0.14), transparent 52%),
      radial-gradient(ellipse 55% 45% at 100% 0%, rgba(var(--brand-primary-rgb), 0.09), transparent 48%),
      radial-gradient(ellipse 45% 38% at 0% 35%, rgba(var(--brand-accent-rgb), 0.07), transparent 42%);
    pointer-events: none;
  }
}

.landing-footer__contact-block {
  position: relative;
  z-index: 1;
  max-width: $max-content;
  margin: 0 auto clamp(1.15rem, 3vw, 1.75rem);
  padding: clamp(1rem, 2.6vw, 1.35rem) clamp(0.95rem, 2.8vw, 1.35rem);
  border: 1px solid rgba(255, 255, 255, 0.12);
  border-radius: 16px;
  background: linear-gradient(155deg, rgba(255, 255, 255, 0.07) 0%, rgba(255, 255, 255, 0.025) 55%, rgba(15, 23, 42, 0.35) 100%);
  box-shadow:
    0 12px 32px rgba(0, 0, 0, 0.24),
    inset 0 1px 0 rgba(255, 255, 255, 0.08);
  backdrop-filter: blur(14px);
}

.landing-footer__contact-block :deep(.app-footer-contact) {
  padding: 0;
  border-bottom: none;
}

.landing-footer__contact-block :deep(.app-footer-contact__inner) {
  gap: clamp(0.8rem, 2.1vw, 1.2rem);
}

.landing-footer__contact-block :deep(.app-footer-contact__item) {
  background: rgba(255, 255, 255, 0.05);
  border-color: rgba(255, 255, 255, 0.1);
  box-shadow: 0 4px 14px rgba(0, 0, 0, 0.1);
  animation: landing-footer-contact-in 0.4s cubic-bezier(0.22, 1, 0.36, 1) backwards;
}

.landing-footer__contact-block :deep(.app-footer-contact__item:nth-child(1)) {
  animation-delay: 0.05s;
}
.landing-footer__contact-block :deep(.app-footer-contact__item:nth-child(2)) {
  animation-delay: 0.11s;
}
.landing-footer__contact-block :deep(.app-footer-contact__item:nth-child(3)) {
  animation-delay: 0.17s;
}
.landing-footer__contact-block :deep(.app-footer-contact__item:nth-child(4)) {
  animation-delay: 0.23s;
}

.landing-footer__contact-block :deep(.app-footer-contact__item:hover) {
  border-color: rgba(255, 255, 255, 0.22);
  box-shadow: 0 8px 24px rgba(0, 0, 0, 0.18);
}

.landing-footer__contact-block :deep(.app-footer-contact__icon) {
  color: var(--ds-brand-accent);
}

.landing-footer__contact-block :deep(.app-footer-contact__label) {
  color: rgba(255, 255, 255, 0.92);
}

.landing-footer__contact-block :deep(.app-footer-contact__text) {
  color: rgba(255, 255, 255, 0.8);
  line-height: 1.7;
}

.landing-footer__contact-block :deep(.app-footer-contact__link) {
  color: var(--ds-brand-accent);
}

.landing-footer__contact-block :deep(.app-footer-contact__link:hover) {
  color: #fff;
}

.landing-footer__contact-block :deep(.app-footer-contact__landline-label) {
  color: rgba(255, 255, 255, 0.62);
}

.landing-footer__contact-block :deep(.app-footer-contact__map-link) {
  margin-top: 8px;
  padding: 8px 12px;
  border-radius: 10px;
  color: #fff;
  background-color: rgba(255, 255, 255, 0.1);
  border: 1px solid rgba(255, 255, 255, 0.22);
  transition:
    background-color 0.22s ease,
    border-color 0.22s ease,
    transform 0.22s ease,
    box-shadow 0.22s ease;
}

.landing-footer__contact-block :deep(.app-footer-contact__map-link:hover) {
  color: #fff;
  background-color: rgba(255, 255, 255, 0.16);
  border-color: rgba(255, 255, 255, 0.35);
  transform: translateY(-2px);
  box-shadow: 0 6px 20px rgba(0, 0, 0, 0.25);
}

.landing-footer__contact-block :deep(.app-footer-contact__copy-btn) {
  background-color: rgba(255, 255, 255, 0.08) !important;
  border: 1px solid rgba(255, 255, 255, 0.18) !important;
  color: #fff !important;
}

.landing-footer__inner {
  position: relative;
  z-index: 1;
  max-width: $max-content;
  margin: 0 auto;
  padding: 0 $content-padding clamp(1.25rem, 3vw, 1.9rem);
}

.landing-footer__brand {
  position: relative;
  text-align: center;
  max-width: 620px;
  margin: 0 auto clamp(1.2rem, 3vw, 1.85rem);
  padding: clamp(1.15rem, 3vw, 1.65rem) clamp(1rem, 3vw, 1.5rem);
  border-radius: 16px;
  border: 1px solid rgba(255, 255, 255, 0.12);
  background: linear-gradient(168deg, rgba(255, 255, 255, 0.08) 0%, rgba(255, 255, 255, 0.025) 100%);
  box-shadow:
    0 14px 34px rgba(0, 0, 0, 0.28),
    inset 0 1px 0 rgba(255, 255, 255, 0.1);
  backdrop-filter: blur(10px);
}

.landing-footer__brand-logo {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  gap: 0.75rem;
  text-decoration: none;
  color: #fff;
  margin-bottom: 0.75rem;
  transition: opacity 0.2s;
  &:hover { opacity: 0.92; }
  &:focus-visible {
    outline: 2px solid var(--ds-brand-accent);
    outline-offset: 4px;
    border-radius: 8px;
  }
}

.landing-footer__logo-img {
  width: 52px;
  height: 52px;
  object-fit: contain;
  border-radius: 14px;
  background: linear-gradient(145deg, rgba(255, 255, 255, 0.12), rgba(255, 255, 255, 0.04));
  border: 1px solid rgba(255, 255, 255, 0.16);
  box-shadow: 0 8px 28px rgba(0, 0, 0, 0.25);
}

.landing-footer__brand-name {
  font-size: clamp(1.2rem, 3.5vw, 1.45rem);
  font-weight: 800;
  font-family: 'Cairo', 'Poppins', sans-serif;
  letter-spacing: -0.02em;
  line-height: 1.3;
  text-wrap: balance;
  background: linear-gradient(120deg, #fff 0%, rgba(224, 242, 254, 0.92) 100%);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.landing-footer__brand-subtitle {
  margin: 0 0 0.45rem;
  font-size: 0.9rem;
  color: rgba(255, 255, 255, 0.86);
  font-weight: 600;
}

.landing-footer__tagline {
  font-size: 0.875rem;
  color: rgba(226, 232, 240, 0.78);
  margin: 0;
  max-width: 400px;
  margin-inline: auto;
  line-height: 1.6;
  text-wrap: pretty;
}

.landing-footer__grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: clamp(0.95rem, 2vw, 1.35rem) clamp(0.9rem, 1.8vw, 1.25rem);
  margin-bottom: clamp(1.15rem, 2.8vw, 1.7rem);
  padding: 0;
  border-top: none;
}

@media (max-width: 1100px) {
  .landing-footer__grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem 0.95rem;
  }
}

.landing-footer__text--intro {
  white-space: pre-wrap;
  line-height: 1.75;
}

.landing-footer__heading {
  font-size: 0.98rem;
  font-weight: 800;
  color: #f8fafc;
  margin: 0 0 0.8rem;
  padding: 0 0 0.45rem;
  border-bottom: 1px solid rgba(var(--brand-accent-rgb), 0.35);
  display: block;
  width: 100%;
  min-width: 0;
  font-family: 'Cairo', 'Poppins', sans-serif;
  letter-spacing: -0.02em;
}

.landing-footer__col {
  padding: 0.95rem 0.9rem 1rem;
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 12px;
  background: rgba(15, 23, 42, 0.38);
  box-shadow: 0 6px 20px rgba(0, 0, 0, 0.2);
  backdrop-filter: blur(6px);
  transition: border-color 0.25s ease, box-shadow 0.25s ease, transform 0.25s ease;
}

@media (hover: hover) and (min-width: 769px) {
  .landing-footer__col:hover {
    transform: translateY(-2px);
    border-color: rgba(125, 211, 252, 0.28);
    box-shadow: 0 12px 28px rgba(0, 0, 0, 0.26);
  }
}

.landing-footer__text {
  font-size: 0.92rem;
  color: rgba(248, 250, 252, 0.9);
  margin-bottom: 0.45rem;
  line-height: 1.6;

  &--muted {
    color: rgba(203, 213, 225, 0.82);
    font-size: 0.88rem;
  }
}

.landing-footer__links {
  display: flex;
  flex-direction: column;
  gap: 0.1rem;
}

.landing-footer__link {
  display: inline-flex;
  align-items: center;
  width: 100%;
  font-size: 0.875rem;
  font-weight: 600;
  color: rgba(241, 245, 249, 0.92);
  text-decoration: none;
  padding: 0.35rem 0.55rem;
  margin: 0;
  border-radius: 8px;
  border: 1px solid transparent;
  transition: color 0.2s ease, background 0.2s ease, border-color 0.2s ease, padding-inline-start 0.2s ease;

  &:hover {
    color: #fff;
    padding-inline-start: 8px;
    background: rgba(var(--brand-accent-rgb), 0.1);
    border-color: rgba(var(--brand-accent-rgb), 0.2);
  }
  &:focus-visible {
    outline: 2px solid rgba(125, 211, 252, 0.85);
    outline-offset: 2px;
    border-radius: 10px;
  }
}

.landing-footer__contact-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 0.45rem;
}

.landing-footer__contact-item {
  display: inline-flex;
  align-items: center;
  width: 100%;
  gap: 0.6rem;
  font-size: 0.86rem;
  font-weight: 600;
  color: rgba(248, 250, 252, 0.95);
  text-decoration: none;
  padding: 0.45rem 0.7rem;
  margin: 0;
  border-radius: 10px;
  border: 1px solid rgba(255, 255, 255, 0.1);
  background: rgba(255, 255, 255, 0.04);
  transition: color 0.2s ease, background 0.2s ease, border-color 0.2s ease, transform 0.2s ease;

  &:hover {
    color: #fff;
    background: rgba(var(--brand-accent-rgb), 0.12);
    border-color: rgba(var(--brand-accent-rgb), 0.35);
    transform: translateY(-1px);
  }
  &:focus-visible {
    outline: 2px solid rgba(125, 211, 252, 0.85);
    outline-offset: 2px;
    border-radius: 12px;
  }

  &--text {
    cursor: default;
    color: rgba(226, 232, 240, 0.85);
    &:hover {
      background: rgba(255, 255, 255, 0.04);
      border-color: rgba(255, 255, 255, 0.1);
      transform: none;
    }
  }
}

.landing-footer__contact-icon {
  flex-shrink: 0;
  opacity: 0.85;
  color: var(--ds-brand-accent);
}

.landing-footer__map-shell {
  margin-bottom: 0;
  padding: 0.85rem 0.95rem 0.95rem;
  border-radius: 14px;
  background: linear-gradient(165deg, rgba(255, 255, 255, 0.06) 0%, rgba(255, 255, 255, 0.02) 100%);
  border: 1px solid rgba(255, 255, 255, 0.12);
  box-shadow:
    0 14px 34px rgba(0, 0, 0, 0.24),
    inset 0 1px 0 rgba(255, 255, 255, 0.08);
}

.landing-footer__map-head {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin-bottom: 0.55rem;
  color: rgba(255, 255, 255, 0.88);
  font-weight: 700;
  font-size: 0.88rem;
}

.landing-footer__map-head-icon {
  color: var(--ds-brand-accent);
  opacity: 0.95;
}

.landing-footer__map {
  border-radius: 14px;
  overflow: hidden;
  max-width: 100%;
  box-shadow:
    inset 0 0 0 1px rgba(0, 0, 0, 0.2),
    0 0 0 1px rgba(var(--brand-accent-rgb), 0.12);
  background: var(--brand-secondary);
}

.landing-footer__map iframe {
  display: block;
  width: 100%;
  min-height: 180px;
  vertical-align: middle;
}

.landing-footer__map-link {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  margin-top: 0.65rem;
  font-size: 0.84rem;
  font-weight: 600;
  color: #e0f2fe;
  text-decoration: none;
  padding: 0.35rem 0.7rem;
  border-radius: 8px;
  background: rgba(var(--brand-accent-rgb), 0.12);
  border: 1px solid rgba(var(--brand-accent-rgb), 0.28);
  transition: background 0.2s ease, border-color 0.2s ease, transform 0.2s ease;
}

.landing-footer__map-link-ico {
  opacity: 0.9;
}

.landing-footer__map-link:hover {
  background: rgba(var(--brand-accent-rgb), 0.2);
  border-color: rgba(125, 211, 252, 0.45);
  transform: translateY(-1px);
}

/* شريط سفلي — مطابق تقريباً لفوتر الداشبورد (Footer.vue) */
.landing-footer__legal {
  position: relative;
  z-index: 2;
  width: 100%;
  border-top: 1px solid rgba(15, 23, 42, 0.1);
  background-color: #f1f5f9;
  background-color: rgb(var(--v-theme-surface));
  color: rgba(30, 41, 59, 0.72);
  color: rgba(var(--v-theme-on-surface), 0.72);
  font-size: 0.875rem;
  line-height: 1.45;
  box-shadow: 0 -6px 18px rgba(0, 0, 0, 0.18);
}

.landing-footer__legal-brand {
  padding: 10px max(var(--app-gutter-x, 20px), env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  padding-bottom: max(10px, env(safe-area-inset-bottom, 0px));
  min-height: 46px;
  box-sizing: border-box;
  display: flex;
  align-items: center;
}

.landing-footer__legal-inner {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 0;
  max-width: 1400px;
  margin: 0 auto;
  width: 100%;
}

.landing-footer__legal-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  flex-wrap: wrap;
  min-height: 32px;
}

.landing-footer__legal-top--solo {
  justify-content: center;
}

.landing-footer__legal-copy-wrap {
  display: flex;
  align-items: center;
  gap: 8px;
}

.landing-footer__legal-logo {
  width: 24px;
  height: 24px;
  object-fit: contain;
  border-radius: 4px;
  opacity: 0.95;
  flex-shrink: 0;
}

.landing-footer__legal-copy {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  white-space: nowrap;
}

.landing-footer__legal-name {
  font-weight: 600;
  color: rgba(30, 41, 59, 0.78);
  color: rgba(var(--v-theme-on-surface), 0.78);
}

.landing-footer__legal-version {
  margin-inline-start: 8px;
  padding: 2px 8px;
  border-radius: 999px;
  font-size: 0.6875rem;
  font-weight: 700;
  letter-spacing: 0.03em;
  color: rgba(var(--v-theme-on-surface), 0.62);
  background: rgba(var(--v-theme-on-surface), 0.06);
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity, 0.14));
  vertical-align: middle;
}

.landing-footer__legal-powered.landing-footer__legal-rootk {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.landing-footer__legal-rootk-desktop {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
}

.landing-footer__legal-rootk-sticky {
  display: none;
  align-items: center;
  gap: 6px;
  min-width: 0;
  font-size: 0.8125rem;
  font-weight: 500;
  letter-spacing: 0.01em;
}

.landing-footer__legal-rootk-sticky-pre {
  color: rgba(30, 41, 59, 0.52);
  color: rgba(var(--v-theme-on-surface), 0.52);
  font-weight: 500;
}

.landing-footer__legal-rootk-sticky-mark {
  font-weight: 700;
  color: rgba(30, 41, 59, 0.72);
  color: rgba(var(--v-theme-on-surface), 0.72);
}

.landing-footer__legal-rootk-icon {
  flex-shrink: 0;
  width: 1.375rem;
  height: 1.375rem;
  display: block;
  color: currentColor;
}

.landing-footer__legal-rootk-icon--sticky {
  width: 1.125rem;
  height: 1.125rem;
}

.landing-footer__legal-external-icon {
  flex-shrink: 0;
  opacity: 0.62;
  transition: opacity 0.2s ease, color 0.2s ease;
}

.landing-footer__legal-powered {
  color: rgba(30, 41, 59, 0.82);
  color: rgba(var(--v-theme-on-surface), 0.82);
  text-decoration: none;
  transition: background-color 0.2s ease, color 0.2s ease, box-shadow 0.2s ease;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
  -webkit-tap-highlight-color: rgba(var(--brand-primary-rgb), 0.15);
  -webkit-tap-highlight-color: rgba(var(--v-theme-primary), 0.15);
  touch-action: manipulation;
  min-height: 44px;
  padding: 8px 14px;
  margin: -4px -6px;
  border-radius: 10px;
  align-self: center;
  box-sizing: border-box;
}

.landing-footer__legal-powered:focus-visible {
  outline: 2px solid rgba(var(--brand-primary-rgb), 0.55);
  outline: 2px solid rgba(var(--v-theme-primary), 0.55);
  outline-offset: 2px;
}

.landing-footer__legal-powered:hover {
  color: var(--brand-primary);
  color: rgb(var(--v-theme-primary));
  background: rgba(var(--brand-primary-rgb), 0.08);
  background: rgba(var(--v-theme-primary), 0.08);
}

.landing-footer__legal-powered:hover .landing-footer__legal-rootk-icon {
  color: var(--brand-primary);
  color: rgb(var(--v-theme-primary));
}

.landing-footer__legal-powered:hover .landing-footer__legal-external-icon {
  opacity: 0.95;
  color: var(--brand-primary);
  color: rgb(var(--v-theme-primary));
}

.landing-footer__legal-powered:hover .landing-footer__legal-rootk-sticky-pre,
.landing-footer__legal-powered:hover .landing-footer__legal-rootk-sticky-mark {
  color: var(--brand-primary);
  color: rgb(var(--v-theme-primary));
}

@media (max-width: 599px) {
  .landing-footer__legal-brand {
    padding: 10px max(var(--app-gutter-x, 16px), env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
    padding-bottom: max(10px, env(safe-area-inset-bottom, 0px));
    font-size: 0.8125rem;
    min-height: 48px;
  }

  .landing-footer__legal-top {
    justify-content: center;
    gap: 6px;
  }

  .landing-footer__legal-copy-wrap {
    gap: 6px;
  }

  .landing-footer__legal-logo {
    width: 20px;
    height: 20px;
  }

  .landing-footer__legal-rootk-desktop {
    display: none;
  }

  .landing-footer__legal-rootk-sticky {
    display: inline-flex;
  }

  .landing-footer__legal-powered {
    min-height: 40px;
    padding: 6px 12px;
    margin: -2px -4px;
    border-radius: 8px;
    font-size: 0.8125rem;
  }
}

@media (max-width: 768px) {
  .landing-footer {
    padding: 2.2rem max(#{$content-padding-mobile}, env(safe-area-inset-right, 0px)) 0 max(#{$content-padding-mobile}, env(safe-area-inset-left, 0px));
    padding-bottom: max(0.9rem, env(safe-area-inset-bottom, 0px));
  }
  .landing-footer__contact-block {
    margin-inline: 0;
    padding: 0.95rem 0.85rem;
    border-radius: 14px;
  }
  .landing-footer__brand {
    margin-bottom: 1.15rem;
    padding: 1rem 0.85rem;
    max-width: 100%;
    border-radius: 14px;
  }
  .landing-footer__brand-logo {
    gap: 0.5rem;
    margin-bottom: 0.5rem;
  }
  .landing-footer__logo-img {
    width: 48px;
    height: 48px;
  }
  .landing-footer__brand-name {
    font-size: 1.05rem;
  }
  .landing-footer__brand-subtitle {
    font-size: 0.82rem;
    margin-bottom: 0.2rem;
  }
  .landing-footer__tagline {
    font-size: 0.82rem;
    line-height: 1.5;
    max-width: 100%;
  }
  .landing-footer__grid {
    grid-template-columns: 1fr;
    gap: 0.8rem;
    margin-bottom: 1.35rem;
  }
  .landing-footer__col {
    padding: 0.9rem 0.8rem;
    border-radius: 14px;
    background: rgba(15, 23, 42, 0.5);
  }
  .landing-footer__heading {
    margin-bottom: 0.65rem;
    font-size: 0.88rem;
  }
  .landing-footer__link {
    display: inline-flex;
    align-items: center;
    width: 100%;
    min-height: 42px;
    padding: 0.3rem 0.45rem;
    font-size: 0.84rem;
    touch-action: manipulation;
  }
  .landing-footer__contact-item {
    min-height: 44px;
    padding: 0.45rem 0.65rem;
    font-size: 0.84rem;
    touch-action: manipulation;
    &:hover {
      transform: none;
    }
  }
  .landing-footer__map-shell {
    padding: 0.7rem 0.8rem;
    border-radius: 12px;
    margin-top: 0.4rem;
  }
  .landing-footer__map-head {
    margin-bottom: 0.35rem;
    font-size: 0.82rem;
  }
  .landing-footer__map {
    display: none;
  }
  .landing-footer__map-link {
    margin-top: 0;
    width: 100%;
    justify-content: center;
    min-height: 40px;
    font-size: 0.82rem;
  }
  .landing-footer__map iframe {
    min-height: 200px;
  }
}

/* Sticky CTA Bar — احجز استشارة (Conversion) — luxury motion */
.landing-sticky-cta-bar {
  position: fixed;
  bottom: 0;
  left: 0;
  right: 0;
  z-index: 998;
  background:
    linear-gradient(180deg, rgba(255, 255, 255, 0.06) 0%, transparent 40%),
    rgba(var(--ds-brand-primary-dark-rgb), 0.98);
  backdrop-filter: blur(16px) saturate(1.2);
  -webkit-backdrop-filter: blur(16px) saturate(1.2);
  box-shadow:
    0 -8px 40px rgba(0, 0, 0, 0.18),
    0 -1px 0 rgba(255, 255, 255, 0.08) inset;
  padding: 14px max(#{$content-padding}, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  padding-bottom: max(14px, env(safe-area-inset-bottom, 0px));
  overflow: hidden;
}

.landing-sticky-cta-bar__glow {
  position: absolute;
  inset-inline: 10% auto;
  top: -40%;
  width: 42%;
  height: 120%;
  background: radial-gradient(ellipse at center, rgba(var(--ds-brand-primary-rgb), 0.35), transparent 70%);
  pointer-events: none;
  animation: landing-sticky-bar-glow 4.5s ease-in-out infinite alternate;
}

@keyframes landing-sticky-bar-glow {
  from { opacity: 0.35; transform: translateX(0) scale(1); }
  to { opacity: 0.7; transform: translateX(18%) scale(1.08); }
}

.landing-sticky-bar-enter-active {
  transition:
    opacity 0.55s $ease-out,
    transform 0.7s cubic-bezier(0.22, 1, 0.36, 1);
}

.landing-sticky-bar-leave-active {
  transition:
    opacity 0.35s ease,
    transform 0.4s cubic-bezier(0.4, 0, 0.2, 1);
}

.landing-sticky-bar-enter-from {
  opacity: 0;
  transform: translateY(110%) scale(0.98);
}

.landing-sticky-bar-leave-to {
  opacity: 0;
  transform: translateY(100%);
}

.landing-sticky-bar-enter-active .landing-sticky-cta-bar__text {
  animation: landing-sticky-bar-item 0.65s $ease-out 0.12s both;
}

.landing-sticky-bar-enter-active .landing-sticky-cta-bar__btn {
  animation: landing-sticky-bar-item 0.7s cubic-bezier(0.34, 1.4, 0.64, 1) 0.22s both;
}

.landing-sticky-bar-enter-active .landing-sticky-cta-bar__close {
  animation: landing-sticky-bar-close 0.55s $ease-out 0.08s both;
}

@keyframes landing-sticky-bar-item {
  from {
    opacity: 0;
    transform: translateY(14px);
    filter: blur(4px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
    filter: blur(0);
  }
}

@keyframes landing-sticky-bar-close {
  from {
    opacity: 0;
    transform: translateY(calc(-50% + 10px)) scale(0.85);
    filter: blur(4px);
  }
  to {
    opacity: 1;
    transform: translateY(-50%) scale(1);
    filter: blur(0);
  }
}

.landing-sticky-cta-bar__inner {
  max-width: $max-content;
  margin: 0 auto;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  flex-wrap: wrap;
  position: relative;
  z-index: 1;
  padding-inline-start: 52px;
}

.landing-sticky-cta-bar__close {
  position: absolute;
  top: 50%;
  inset-inline-start: 0;
  transform: translateY(-50%);
  display: flex;
  align-items: center;
  justify-content: center;
  width: 40px;
  height: 40px;
  min-width: 40px;
  min-height: 40px;
  padding: 0;
  border: none;
  background: #dc2626;
  color: #fff;
  border-radius: 10px;
  cursor: pointer;
  flex-shrink: 0;
  box-shadow: 0 6px 16px rgba(220, 38, 38, 0.35);
  transition:
    background 0.3s ease,
    color 0.2s ease,
    transform 0.4s cubic-bezier(0.34, 1.4, 0.64, 1),
    box-shadow 0.35s ease;

  @media (hover: hover) and (pointer: fine) {
    &:hover {
      background: #b91c1c;
      transform: translateY(-50%) scale(1.08) rotate(90deg);
      box-shadow: 0 10px 22px rgba(185, 28, 28, 0.45);
    }
  }

  &:active {
    transform: translateY(-50%) scale(0.96);
  }

  &:focus-visible {
    outline: 2px solid #fff;
    outline-offset: 2px;
  }
}

.landing-sticky-cta-bar__text {
  margin: 0;
  color: #fff;
  font-size: 0.95rem;
  font-weight: 600;
  letter-spacing: 0.01em;
  text-shadow: 0 1px 12px rgba(0, 0, 0, 0.2);
}

.landing-sticky-cta-bar__btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: $touch-target;
  padding: 0 26px;
  background: linear-gradient(135deg, var(--ds-brand-primary) 0%, color-mix(in srgb, var(--ds-brand-primary) 78%, var(--brand-secondary)) 100%);
  color: #fff;
  font-weight: 800;
  border-radius: 999px;
  text-decoration: none;
  position: relative;
  overflow: hidden;
  isolation: isolate;
  box-shadow:
    0 10px 28px rgba(var(--ds-brand-primary-rgb), 0.45),
    0 0 0 1px rgba(255, 255, 255, 0.12) inset;
  transition:
    transform 0.45s cubic-bezier(0.34, 1.4, 0.64, 1),
    box-shadow 0.45s $ease-out,
    filter 0.3s ease;
}

.landing-sticky-cta-bar__btn-shine {
  position: absolute;
  inset: 0;
  background: linear-gradient(115deg, transparent 28%, rgba(255, 255, 255, 0.45) 48%, transparent 68%);
  background-size: 220% 100%;
  opacity: 0.35;
  pointer-events: none;
  z-index: 0;
  animation: pe-shine 3.2s linear infinite;
  animation-delay: 0.8s;
}

.landing-sticky-cta-bar__btn-label {
  position: relative;
  z-index: 1;
}

@media (hover: hover) and (pointer: fine) {
  .landing-sticky-cta-bar__btn:hover {
    transform: translateY(-3px) scale(1.04);
    filter: brightness(1.06);
    box-shadow:
      0 16px 36px rgba(var(--ds-brand-primary-rgb), 0.55),
      0 0 0 1px rgba(255, 255, 255, 0.2) inset,
      0 0 24px rgba(var(--ds-brand-primary-rgb), 0.35);

    .landing-sticky-cta-bar__btn-shine {
      opacity: 1;
      animation: pe-shine 0.85s linear;
    }
  }
}

.landing-sticky-cta-bar__btn:active {
  transform: translateY(0) scale(0.98);
}

.landing-sticky-cta-bar__btn:focus-visible {
  outline: 2px solid var(--ds-brand-accent);
  outline-offset: 2px;
}

@media (max-width: 768px) {
  .landing-sticky-cta-bar__inner {
    justify-content: center;
    padding-inline-start: 52px;
  }
  .landing-sticky-cta-bar__close {
    inset-inline-start: 8px;
  }
  .landing-sticky-cta-bar__text {
    width: 100%;
    text-align: center;
    font-size: 0.9rem;
  }
  .landing-sticky-cta-bar__btn {
    width: 100%;
    min-height: $button-min-height;
  }
}

/* When sticky CTA bar is visible, lift floating button above it */
.landing-sticky-bar-visible .landing-sticky-contact {
  bottom: max(5.75rem, calc(4.5rem + env(safe-area-inset-bottom, 0px)));
}

/* Sticky Contact Button (RTL: bottom-right) — luxury FAB */
.landing-sticky-contact {
  position: fixed;
  bottom: max(#{$content-padding}, env(safe-area-inset-bottom, 0px));
  right: max(#{$content-padding}, env(safe-area-inset-right, 0px));
  left: auto;
  z-index: 999;
  transition: bottom 0.45s $ease-out;
  display: flex;
  flex-direction: column-reverse;
  align-items: flex-end;
  gap: 0.85rem;
  max-width: calc(100vw - 1.25rem);
}

.landing-sticky-contact__panel {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  background: rgba(255, 255, 255, 0.96);
  backdrop-filter: blur(16px) saturate(1.15);
  -webkit-backdrop-filter: blur(16px) saturate(1.15);
  border-radius: 18px;
  padding: 1rem;
  box-shadow:
    0 18px 56px rgba(var(--ds-brand-primary-dark-rgb), 0.16),
    0 0 0 1px rgba(var(--ds-brand-primary-dark-rgb), 0.07);
  border: 1px solid rgba(var(--ds-brand-primary-dark-rgb), 0.08);
  min-width: min(230px, calc(100vw - 2.5rem));
  max-width: calc(100vw - 1.5rem);
  transform-origin: bottom right;
}

.landing-sticky-contact__panel-title {
  font-size: 0.75rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: var(--ds-brand-text-muted);
  margin-bottom: 0.25rem;
  padding-inline: 0.25rem;
}

.landing-sticky-contact__action {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
  min-height: 48px;
  border: none;
  background: rgba(var(--ds-brand-primary-dark-rgb), 0.06);
  color: var(--ds-brand-primary-dark);
  border-radius: 12px;
  font-size: 0.9375rem;
  font-weight: 600;
  cursor: pointer;
  transition:
    background 0.35s ease,
    transform 0.4s cubic-bezier(0.34, 1.4, 0.64, 1),
    box-shadow 0.35s ease;
  white-space: nowrap;
  text-align: right;
  width: 100%;
  justify-content: flex-end;
  touch-action: manipulation;
}

@media (hover: hover) and (pointer: fine) {
  .landing-sticky-contact__action:hover {
    background: rgba(var(--ds-brand-primary-dark-rgb), 0.12);
    transform: translateX(-5px) scale(1.01);
    box-shadow: 0 8px 18px rgba(var(--ds-brand-primary-dark-rgb), 0.1);
  }
  [dir="rtl"] .landing-sticky-contact__action:hover {
    transform: translateX(5px) scale(1.01);
  }
}

.landing-sticky-contact__action--whatsapp {
  background: rgba(37, 211, 102, 0.08);
  color: #25d366;
}
@media (hover: hover) and (pointer: fine) {
  .landing-sticky-contact__action--whatsapp:hover {
    background: rgba(37, 211, 102, 0.16);
  }
}

.landing-sticky-contact__action--primary {
  background: linear-gradient(135deg, rgba(var(--ds-brand-primary-rgb), 0.15) 0%, rgba(var(--ds-brand-primary-dark-rgb), 0.1) 100%);
  color: var(--ds-brand-primary);
  font-weight: 700;
}
@media (hover: hover) and (pointer: fine) {
  .landing-sticky-contact__action--primary:hover {
    background: linear-gradient(135deg, rgba(var(--ds-brand-primary-rgb), 0.22) 0%, rgba(var(--ds-brand-primary-dark-rgb), 0.15) 100%);
  }
}

.landing-sticky-contact__btn {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 56px;
  min-width: 56px;
  padding: 0.8rem 1.45rem;
  -webkit-appearance: none;
  appearance: none;
  color: #fff;
  border: 1px solid rgba(255, 255, 255, 0.32);
  border-radius: 999px;
  font-size: 0.9375rem;
  font-weight: 800;
  cursor: pointer;
  overflow: visible;
  touch-action: manipulation;
  background-color: var(--brand-primary);
  background-color: var(--ds-brand-primary, var(--brand-primary));
  background-image: linear-gradient(145deg, var(--brand-primary) 0%, var(--brand-primary-hover) 52%, var(--brand-secondary) 100%);
  background-image: linear-gradient(
    145deg,
    var(--ds-brand-primary, var(--brand-primary)) 0%,
    var(--brand-primary-hover) 52%,
    var(--ds-brand-primary-dark, var(--brand-secondary)) 100%
  );
  box-shadow:
    0 10px 32px rgba(var(--brand-primary-rgb), 0.48),
    0 2px 8px rgba(0, 0, 0, 0.12),
    inset 0 1px 0 rgba(255, 255, 255, 0.22);
  animation: landing-sticky-fab-float 3.6s ease-in-out infinite;
  transition:
    transform 0.45s cubic-bezier(0.34, 1.4, 0.64, 1),
    box-shadow 0.45s $ease-out,
    filter 0.3s ease,
    border-color 0.3s ease;
}

.landing-sticky-contact__btn-aura {
  position: absolute;
  inset: -10px;
  border-radius: 999px;
  background: radial-gradient(circle, rgba(var(--ds-brand-primary-rgb), 0.45) 0%, transparent 70%);
  opacity: 0.55;
  filter: blur(10px);
  pointer-events: none;
  z-index: 0;
  animation: landing-sticky-fab-aura 2.8s ease-in-out infinite;
}

@keyframes landing-sticky-fab-float {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-5px); }
}

@keyframes landing-sticky-fab-aura {
  0%, 100% { opacity: 0.4; transform: scale(0.92); }
  50% { opacity: 0.75; transform: scale(1.08); }
}

.landing-sticky-contact__btn-content {
  display: flex;
  flex-direction: row;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  position: relative;
  z-index: 1;
}

.landing-sticky-contact__btn-ring {
  position: absolute;
  inset: -6px;
  border-radius: 999px;
  border: 2px solid rgba(var(--ds-brand-primary-rgb), 0.45);
  opacity: 0;
  animation: landing-sticky-ring 2.4s cubic-bezier(0.22, 1, 0.36, 1) infinite;
  pointer-events: none;
}

.landing-sticky-contact__btn-ring--delay {
  animation-delay: 1.1s;
  border-color: rgba(255, 255, 255, 0.35);
}

@keyframes landing-sticky-ring {
  0% { transform: scale(0.92); opacity: 0.65; }
  100% { transform: scale(1.28); opacity: 0; }
}

.landing-sticky-contact__btn-icon {
  flex-shrink: 0;
  display: block;
  opacity: 0.98;
  transition: transform 0.4s cubic-bezier(0.34, 1.4, 0.64, 1);
}

.landing-sticky-contact__btn:focus-visible {
  outline: 2px solid var(--ds-brand-accent);
  outline-offset: 3px;
}

@media (hover: hover) and (pointer: fine) {
  .landing-sticky-contact__btn:hover {
    animation: none;
    transform: translateY(-6px) scale(1.05);
    filter: brightness(1.05);
    border-color: rgba(255, 255, 255, 0.5);
    box-shadow:
      0 18px 44px rgba(var(--brand-primary-rgb), 0.58),
      0 6px 16px rgba(0, 0, 0, 0.16),
      inset 0 1px 0 rgba(255, 255, 255, 0.28),
      0 0 28px rgba(var(--ds-brand-primary-rgb), 0.4);

    .landing-sticky-contact__btn-icon {
      transform: scale(1.12) rotate(-8deg);
    }

    .landing-sticky-contact__btn-aura {
      opacity: 0.9;
      transform: scale(1.15);
    }
  }
}

.landing-sticky-contact__btn--open {
  animation: none;
  background-image: linear-gradient(
    145deg,
    var(--ds-brand-primary-dark, var(--brand-secondary)) 0%,
    var(--brand-primary-hover, var(--brand-secondary)) 55%,
    var(--brand-secondary) 100%
  );

  .landing-sticky-contact__btn-ring,
  .landing-sticky-contact__btn-aura {
    animation: none;
    opacity: 0;
  }
}

.landing-sticky-contact__btn:active {
  transform: translateY(-1px) scale(0.98);
}

.landing-sticky-contact__label {
  font-family: 'Cairo', 'Poppins', sans-serif;
  font-size: 0.9375rem;
  line-height: 1.2;
  white-space: nowrap;
  letter-spacing: 0.01em;
}

@media (max-width: 480px) {
  .landing-sticky-contact__btn-content {
    flex-direction: column;
    gap: 0.15rem;
  }
  .landing-sticky-contact__label {
    font-size: 0.7rem;
  }
  .landing-sticky-contact__btn {
    min-height: 52px;
    padding: 0.55rem 0.95rem;
    right: max(12px, env(safe-area-inset-right, 0px));
  }
  .landing-sticky-contact {
    right: max(12px, env(safe-area-inset-right, 0px));
    bottom: max(12px, env(safe-area-inset-bottom, 0px));
    max-width: calc(100vw - 24px);
  }
  .landing-sticky-contact__panel {
    min-width: min(100%, calc(100vw - 24px));
    max-width: calc(100vw - 24px);
  }
  .landing-sticky-cta-bar {
    padding-inline: max(12px, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  }
  .landing-sticky-cta-bar__text {
    font-size: 0.84rem;
    line-height: 1.45;
  }
  .landing-about__pillars {
    gap: 0.55rem;
  }
  .landing-about__profile {
    width: 100%;
    max-width: none;
  }
  .landing-features__grid,
  .landing-services__grid,
  .landing-articles__grid {
    gap: 0.9rem;
  }
  .landing-section__title {
    font-size: clamp(1.25rem, 5.5vw, 1.55rem);
  }
  .landing-section__subtitle {
    font-size: 0.94rem;
    max-width: none;
  }
}

@media (max-width: 360px) {
  .landing-hero__title {
    font-size: 1.05rem;
  }
  .landing-stat__value {
    font-size: 1.55rem;
  }
  .landing-trusted__grid,
  .landing-trusted__grid--expanded {
    grid-template-columns: 1fr 1fr;
    gap: 0.65rem;
  }
  .landing-navbar__logo-text {
    font-size: 0.95rem;
  }
  .landing-sticky-contact__label {
    display: none;
  }
  .landing-sticky-contact__btn {
    width: 52px;
    height: 52px;
    min-width: 52px;
    padding: 0;
    border-radius: 50%;
  }
  .landing-sticky-contact__btn-content {
    gap: 0;
  }
}

.landing-sticky-panel-enter-active {
  transition:
    opacity 0.4s $ease-out,
    transform 0.5s cubic-bezier(0.34, 1.4, 0.64, 1),
    filter 0.4s ease;
}
.landing-sticky-panel-leave-active {
  transition:
    opacity 0.25s ease,
    transform 0.3s ease,
    filter 0.25s ease;
}
.landing-sticky-panel-enter-from,
.landing-sticky-panel-leave-to {
  opacity: 0;
  transform: translateY(14px) scale(0.92);
  filter: blur(6px);
}

.landing-sticky-fab-enter-active {
  transition:
    opacity 0.55s $ease-out,
    transform 0.7s cubic-bezier(0.34, 1.4, 0.64, 1),
    filter 0.5s ease;
}
.landing-sticky-fab-leave-active {
  transition:
    opacity 0.3s ease,
    transform 0.35s ease,
    filter 0.3s ease;
}
.landing-sticky-fab-enter-from,
.landing-sticky-fab-leave-to {
  opacity: 0;
  transform: translateY(28px) scale(0.82);
  filter: blur(8px);
}

/* Global typography: line-height 1.7 for body */
.landing-site p,
.landing-contact__input,
.landing-contact__textarea {
  line-height: 1.7;
}

/* Light entrance (GPU-friendly) */
@keyframes landing-fade-up {
  from {
    opacity: 0;
    transform: translateY(12px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@media (min-width: 769px) {
  .landing-section {
    animation: landing-fade-up 0.45s ease-out backwards;
  }
}

@media (prefers-reduced-motion: reduce) {
  .landing-animate {
    opacity: 1 !important;
    transform: none !important;
    transition: none !important;
  }
  .landing-animate.landing-visible {
    transform: none !important;
  }
  .landing-section {
    animation: none !important;
  }
  .landing-sticky-cta-bar,
  .landing-sticky-cta-bar__glow,
  .landing-sticky-cta-bar__btn-shine,
  .landing-sticky-bar-enter-active .landing-sticky-cta-bar__text,
  .landing-sticky-bar-enter-active .landing-sticky-cta-bar__btn,
  .landing-sticky-bar-enter-active .landing-sticky-cta-bar__close,
  .landing-sticky-contact__btn,
  .landing-sticky-contact__btn-aura,
  .landing-sticky-contact__btn-ring,
  .landing-sticky-contact__btn-ring--delay {
    animation: none !important;
  }
  .landing-sticky-bar-enter-from,
  .landing-sticky-bar-leave-to,
  .landing-sticky-fab-enter-from,
  .landing-sticky-fab-leave-to,
  .landing-sticky-panel-enter-from,
  .landing-sticky-panel-leave-to {
    opacity: 1 !important;
    transform: none !important;
    filter: none !important;
  }
  .landing-footer__contact-block :deep(.app-footer-contact__item) {
    animation: none !important;
  }
}
</style>
