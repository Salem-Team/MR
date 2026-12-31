import { Inject, Injectable } from '@nestjs/common';
import type { site_services as Service } from '@prisma/client';
import { text } from '../../common/fields';
import { ENV, Env } from '../../config/env';
import { ShellService } from '../../web/shell';
import { latin, partsOf } from './contact-infos.controller';
import { IN_ORDER, SiteContent } from './site';

/** Takes two places, as mb_strwidth counts them. */
const WIDE = /[\u1100-\u115f\u2e80-\u303e\u3041-\ua4cf\ua960-\ua97f\uac00-\ud7a3\uf900-\ufaff\ufe10-\ufe19\ufe30-\ufe6f\uff00-\uff60\uffe0-\uffe6]|\p{Emoji_Presentation}/u;
/** Laravel's Str::limit. */
export function limit(value: string, width: number, end = ''): string {
  let used = 0;
  let kept = '';
  for (const letter of value) {
    used += WIDE.test(letter) ? 2 : 1;
    if (used > width) return kept.trimEnd() + end;
    kept += letter;
  }
  return value;
}
/** PHP's strip_tags: a "<" before a space is text. */
export const stripTags = (value: string) => value.replace(/<!--[\s\S]*?(?:-->|$)|<(?!\s)(?:"[^"]*(?:"|$)|'[^']*(?:'|$)|[^'">])*(?:>|$)/g, '');
/** The words of an HTML text on one line. */
export const wordsOf = (html: string | null) => stripTags(html ?? '').replace(/[ \t\n\v\f\r]+/g, ' ').trim();

export interface Branch { id: number; slug: string; label: string; address: string; locality: string; governorate: string; map_url: string | null; telephone: string | null; latitude: null; longitude: null; search_keywords: string[] }
export interface Seo { title: string; description: string; keywords: string; canonicalPath: string; coverImageUrl?: string | null }
type Node = Record<string, unknown>;
type Crumb = [name: string, path: string];
type ServiceWords = Pick<Service, 'title' | 'slug' | 'category'>;

const areaOf = ({ locality, governorate }: Branch) => [locality, governorate].filter(Boolean).join('، ');
const unique = (words: string[]) => [...new Set(words.map((word) => word.trim()).filter(Boolean))].join('، ');
/** Search engines get no empty facts. */
const known = (node: Node) => Object.fromEntries(Object.entries(node).filter(([, value]) => value !== null && value !== undefined && value !== '' && !(Array.isArray(value) && !value.length)));
const question = (name: unknown, answer: unknown) => ({ '@type': 'Question', name, acceptedAnswer: { '@type': 'Answer', text: answer } });
export const graph = (...nodes: (Node | null)[]) => ({ '@context': 'https://schema.org', '@graph': nodes.filter((node) => node !== null) });
export const faqNode = (rows: unknown): Node | null => {
  const asked = (rows !== null && typeof rows === 'object' ? Object.values(rows) : []).filter((row: Node | null) => row?.question && row.answer) as Node[];
  return asked.length ? { '@type': 'FAQPage', mainEntity: asked.map((row) => question(row.question, row.answer)) } : null;
};

/** What each public page tells search engines: App\Services\Seo\SeoService. The company's own facts come with the page layout. */
@Injectable()
export class SeoService {
  constructor(private readonly site: SiteContent, private readonly shell: ShellService, @Inject(ENV) private readonly env: Env) {}

  /** Read once per page. */
  async open(): Promise<CompanySeo> {
    const [{ organization, page }, rows] = await Promise.all([
      this.shell.current(), this.site.prisma.db.site_contact_infos.findMany({ where: { type: 'branch', is_active: true }, orderBy: IN_ORDER }),
    ]);
    const { branding, seo } = page.props as { branding?: { websiteDescription?: string }; seo?: { site_name?: string; default_keywords?: string } };
    const name = text(organization.name);
    const branches = rows.map((row, at): Branch => {
      const address = row.value.trim();
      const parts = partsOf(address);
      const label = row.label?.trim() ?? '';
      return {
        id: Number(row.id), slug: row.slug?.trim() || `${latin(parts.locality || label || `branch-${at + 1}`)}${parts.governorate && `-${latin(parts.governorate)}`}`, label: label || `فرع ${name}`, address,
        locality: row.locality?.trim() || parts.locality, governorate: row.governorate?.trim() || parts.governorate, map_url: row.value_extra?.trim() || null, telephone: row.telephone?.trim() || null, latitude: null, longitude: null, search_keywords: [],
      };
    });
    return new CompanySeo(this.env.seo, organization, name, branches, seo?.site_name || name, branding?.websiteDescription ?? '', seo?.default_keywords ?? '');
  }
}

export class CompanySeo {
  /** Address of the site, without a slash at the end. */
  readonly base: string;
  private readonly description: string;
  private readonly provider: Node;

  constructor(
    private readonly words: Env['seo'], readonly organization: Node, readonly name: string, readonly branches: Branch[], private readonly siteTitle: string,
    /** Empty when the company wrote none. */
    readonly ownDescription: string, readonly keywords: string,
  ) {
    this.base = text(organization.url).replace(/\/+$/, '');
    this.description = text(organization.description);
    const type = organization['@type'];
    this.provider = { '@type': Array.isArray(type) ? (type[0] as unknown) : (type ?? 'Organization'), name, url: this.base ? `${this.base}/` : null };
  }

  branch = (slug: string) => this.branches.find((branch) => branch.slug === slug) ?? null;
  private branchKeywords = (branch: Branch) => unique([`${this.name} ${branch.locality}`, `${this.name} ${branch.governorate}`]);

  home = (): Seo => ({ title: this.words.titleSuffix ? `${this.name} | ${this.words.titleSuffix}` : this.siteTitle, description: limit(this.description, 160), keywords: this.keywords, canonicalPath: '/' });
  locations(): Seo {
    const areas = this.branches.map(areaOf).filter(Boolean).join(' و');
    return {
      title: `فروع ${this.name}${areas && ` | ${areas}`}`, description: limit(`تعرّف على فروع ${this.name}${areas && ` في: ${areas}`}. ${this.description}`, 160),
      keywords: unique([this.words.locationKeywords, ...this.branches.map(this.branchKeywords)].flatMap((some) => some.split(','))), canonicalPath: '/locations',
    };
  }
  location(branch: Branch): Seo {
    const area = areaOf(branch);
    return { title: `${this.name} في ${area}`, description: limit(`${this.name}${area && ` في ${area}`}. ${this.description}`, 160), keywords: this.branchKeywords(branch), canonicalPath: `/locations/${branch.slug}` };
  }
  locationService(branch: Branch, service: Service): Seo {
    const area = areaOf(branch);
    return {
      title: limit(`${service.title} في ${area} | ${this.name}`, 255), description: limit(service.meta_description || limit(`${service.title} من ${this.name} في ${area}. ${wordsOf(service.description)}`, 158), 160),
      keywords: `${this.branchKeywords(branch)}, ${service.title}`, canonicalPath: `/locations/${branch.slug}/${service.slug}`,
    };
  }

  crumbs = (...items: Crumb[]): Node => ({ '@type': 'BreadcrumbList', itemListElement: items.map(([name, path], at) => ({ '@type': 'ListItem', position: at + 1, name, item: this.base ? this.base + path : null })) });
  service = ({ title, category }: ServiceWords, path: string, description: string, area: Node): Node => ({
    '@type': 'Service', name: title, description, url: this.base + path, serviceType: category || this.words.serviceType, provider: this.provider, areaServed: area,
  });
  website = (): Node => known({
    '@type': 'WebSite', '@id': `${this.base}/#website`, name: this.name, url: this.base && `${this.base}/`, inLanguage: 'ar-EG', publisher: { '@id': `${this.base}/#organization` },
    potentialAction: { '@type': 'SearchAction', target: `${this.base}/resources?q={search_term_string}`, 'query-input': 'required name=search_term_string' },
  });
  business(branch: Branch): Node {
    const { organization: own, name, base } = this;
    const area = areaOf(branch);
    const types = this.words.branchTypes;
    return known({
      '@type': types.length === 1 ? types[0] : types, '@id': `${base}/locations/${branch.slug}#localbusiness`, name: `${name} — ${branch.label}`, alternateName: own.alternateName, description: `${name}${area && ` — ${area}`}. ${this.description}`,
      url: `${base}/locations/${branch.slug}`, image: own.logo, telephone: branch.telephone ?? own.telephone, email: own.email,
      address: { '@type': 'PostalAddress', streetAddress: branch.address, addressLocality: branch.locality, addressRegion: branch.governorate, addressCountry: 'EG' }, areaServed: { '@type': 'City', name: area }, priceRange: '$$',
      openingHoursSpecification: { '@type': 'OpeningHoursSpecification', dayOfWeek: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'], opens: '09:00', closes: '17:00' }, parentOrganization: this.provider, hasMap: branch.map_url,
    });
  }
  businesses = () => this.branches.map((branch) => this.business(branch));
  branchQuestions(branch: Branch): Node {
    const area = areaOf(branch);
    return { '@type': 'FAQPage', mainEntity: [
      question(`أين يقع ${this.name} في ${area}؟`, `يقع فرع ${this.name} في ${area} على العنوان: ${branch.address}.`),
      question(`ما الخدمات المتاحة في فرع ${branch.locality}؟`, 'نقدم خدمات مهنية متنوعة بحسب احتياجات عملك — راجع صفحة الخدمات أو تواصل معنا للتفاصيل.'),
      question(`هل يمكن حجز استشارة مجانية في ${area}؟`, 'نعم، يمكنك حجز استشارة مجانية عبر نموذج التواصل في الموقع أو الاتصال بأرقام الفرع مباشرة.'),
    ] };
  }
}
