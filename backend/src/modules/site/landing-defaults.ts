import type { landing_about_settings as About } from '@prisma/client';
import { text } from '../../common/fields';

/** What the home page says until someone writes their own. */
export const HIGHLIGHTS = [{ icon: 'tabler-award', label: 'خبرة عملية' }, { icon: 'tabler-chart-arrows', label: 'دقة عالية' }, { icon: 'tabler-shield-lock', label: 'سرية تامة' }];

/** Texts of the page, in the order the screen gets them. */
export const TEXTS = {
  eyebrow: 'عن الشركة', title: 'من نحن', subtitle: 'شريكك الموثوق في إدارة الأعمال', body: 'نقدم حلولاً احترافية لإدارة العمليات والخدمات تساعد الشركات والمؤسسات على النمو بثقة ووضوح.', cta_label: 'استكشف خدماتنا', cta_href: '#services',
  visual_tagline: 'عمليات · استشارات · دعم', why_eyebrow: 'لماذا نحن', why_title: 'لماذا تختارنا', why_subtitle: 'قيمنا ومزايا نلتزم بها في كل تعامل', hero_title: 'شريكك للنمو بثقة', hero_subtitle: 'منصة إدارة أعمال بمعايير مؤسسية تدعم قرارك.',
  hero_cta_primary_label: 'احجز استشارة مجانية', hero_cta_primary_href: '#contact', hero_cta_secondary_label: 'استكشف خدماتنا', hero_cta_secondary_href: '#services',
  services_eyebrow: 'ما نقدّمه', services_title: 'خدماتنا', services_subtitle: 'حلول شاملة تلبي احتياجات عملك', services_cta_label: 'احجز استشارة مجانية',
  process_eyebrow: 'منهجيتنا', process_title: 'خطوات العمل', process_subtitle: 'مسار واضح من الاستشارة حتى التوصيات — بمعايير مهنية عالية',
  cta_title: 'ابدأ الآن في تطوير أعمالك', cta_subtitle: 'استشارة مهنية من خبراء يفهمون نمو أعمالك', cta_button_label: 'احجز استشارة الآن', cta_button_href: '#contact',
  contact_eyebrow: 'تواصل معنا', contact_title: 'ابدأ محادثة مهنية معنا', contact_subtitle: 'أرسل استفسارك وسنعود إليك بسرعة وسرية تامة', contact_form_intro: 'املأ الحقول أدناه وسنتواصل معك في أسرع وقت ممكن.', sticky_cta_text: 'احصل على استشارة مجانية', articles_eyebrow: 'معرفة عملية',
};
export type TextName = keyof typeof TEXTS;

/** The longest each may be. */
export const LENGTHS: Record<TextName | 'visual_brand_label', number> = {
  eyebrow: 120, title: 200, subtitle: 300, body: 5000, cta_label: 120, cta_href: 255, visual_brand_label: 120, visual_tagline: 160, why_eyebrow: 120, why_title: 200, why_subtitle: 400, hero_title: 200, hero_subtitle: 500, hero_cta_primary_label: 120, hero_cta_primary_href: 255,
  hero_cta_secondary_label: 120, hero_cta_secondary_href: 255, services_eyebrow: 120, services_title: 200, services_subtitle: 400, services_cta_label: 120, process_eyebrow: 120, process_title: 200, process_subtitle: 400, cta_title: 200, cta_subtitle: 400, cta_button_label: 120, cta_button_href: 255,
  contact_eyebrow: 120, contact_title: 200, contact_subtitle: 400, contact_form_intro: 300, sticky_cta_text: 200, articles_eyebrow: 120,
};

export const NUMBERS = {
  is_visible: true, eyebrow: 'إنجازاتنا بالأرقام', heading: 'أرقامنا تتحدث', subheading: 'ثقة مبنية على سنوات من الإنجازات الحقيقية مع عملائنا',
  trust_bar_items: [{ icon: 'tabler-shield-check', text: 'عضو في نقابة المحاسبين والمراجعين' }, { icon: 'tabler-certificate', text: 'معتمدون لدى هيئة الضرائب المصرية' }, { icon: 'tabler-lock', text: 'سرية تامة لبيانات العملاء' }],
};

export const ABOUT = { is_visible: true, why_is_visible: true, ...TEXTS, highlights: HIGHLIGHTS };
export const BLOG = { is_visible: true, section_label: 'المقالات', section_description: null };

export const highlights = (rows: unknown) => (rows !== null && typeof rows === 'object' ? Object.values(rows) : []).flatMap((row: { icon?: unknown; label?: unknown } | null) => {
  const label = text(row?.label).trim();
  return label ? [{ icon: text(row?.icon).trim() || 'tabler-circle-check', label }] : [];
});
/** The section as pages show it: whatever was left empty says the usual. */
export function aboutSection(about: About) {
  const written = highlights(about.highlights);
  return {
    is_visible: about.is_visible, why_is_visible: about.why_is_visible, visual_brand_label: about.visual_brand_label, highlights: written.length ? written : HIGHLIGHTS,
    ...Object.fromEntries((Object.keys(TEXTS) as TextName[]).map((name) => [name, about[name]?.trim() || TEXTS[name]])),
  };
}
