import { Controller, Get, Inject, Param, Res } from '@nestjs/common';
import type { Prisma, resource_articles as Article, site_services as Service } from '@prisma/client';
import type { Response } from 'express';
import { web } from '../../common/context';
import { iso8601 } from '../../common/dates';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { float } from '../../common/numbers';
import { ENV, Env } from '../../config/env';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { fileUrl } from '../clients/documents';
import { asked } from '../inventory/lookups';
import { aboutSection } from './landing-defaults';
import { FOOTER_TEXTS, TRUST } from './landing.controller';
import { faqNode, graph, limit, Seo, SeoService, stripTags, wordsOf } from './seo';
import { IN_ORDER, SiteContent } from './site';

const LATEST = [{ published_at: 'desc' as const }, { id: 'desc' as const }];
const HOME: [string, string] = ['الرئيسية', '/'];
const CARD = { id: true, title: true, slug: true, meta_description: true, published_at: true, cover_image: true, category: true, tags: true, is_free: true, price: true, price_currency: true, price_label: true } as const;
const ORDERS: Record<string, Prisma.resource_articlesOrderByWithRelationInput[]> = { oldest: [{ published_at: 'asc' }, { id: 'asc' }], title_asc: [{ title: 'asc' }, ...LATEST], price_asc: [{ price: 'asc' }, ...LATEST], price_desc: [{ price: 'desc' }, ...LATEST] };

const picture = (path: string | null) => (path ? fileUrl(path) : null);
const priceOf = ({ is_free: free, price, price_currency: currency }: Pick<Article, 'is_free' | 'price' | 'price_currency'>) => (free ? 'مجاني' : price && `${Number(price.toFixed(0)).toLocaleString('en')} ${currency || 'EGP'}`);
const card = <T extends Pick<Article, keyof typeof CARD>>(article: T) => ({ ...article, price: article.price && article.price.toFixed(2), cover_image_url: picture(article.cover_image), formatted_price: priceOf(article) });
const shownService = ({ id, title, slug, description, icon, category }: Service) => ({ id, title, slug, description, icon, category });
const escape = (value: string) => value.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]!);
/** A filter as the page gets it back: nothing when it was not in the address, null when it was left empty. */
const given = (name: string) => (name in web().req.query ? asked(name) || null : '');

const CLOSED = [
  '/login', '/forgot-password', '/dashboard', '/api', '/admin', '/user', '/hr', '/finance', '/work', '/projects', '/clients', '/roles', '/permissions', '/notifications', '/calendar', '/reports', '/tickets', '/qr', '/inventory', '/kpis', '/branches', '/custodies',
  '/transport', '/observability', '/autonomous-system', '/ai-erp-brain', '/account', '/errors', '/unauthorized', '/landing', '/site',
];

/** The website as visitors see it, whether or not they are signed in. */
@Controller()
@Screen('public')
export class PublicController {
  constructor(private readonly web: WebService, private readonly site: SiteContent, private readonly seo: SeoService, @Inject(ENV) private readonly env: Env) {}
  private get db() { return this.site.prisma.db; }

  /** Browsers may keep a page this long, unless its reader is signed in. */
  private page(component: string, props: Record<string, unknown> & { seo: Seo }, seconds = 120, stale = 300) {
    web().keepFor = this.env.debug ? 'max-age=0, must-revalidate, no-cache, no-store' : `public, max-age=${seconds}, stale-while-revalidate=${stale}`;
    return this.web.page(component, props);
  }
  private published = (): Prisma.resource_articlesWhereInput => ({ status: 'published', published_at: { lte: this.site.now() } });
  private services = () => this.db.site_services.findMany({ where: { is_active: true }, orderBy: IN_ORDER });
  private async service(slug: string) {
    const service = await this.db.site_services.findFirst({ where: { is_active: true, slug } });
    if (!service) throw new NotFound(NOT_FOUND_MESSAGE);
    return service;
  }

  @Get()
  async home(@Res() _res: Response) {
    const { db, site } = this;
    const active = { where: { is_active: true }, orderBy: IN_ORDER };
    const [seo, siteContactInfos, siteServices, trust, partners, articles, blog, numbers, stats, anyStats, footer, about, features, steps] = await Promise.all([
      this.seo.open(), db.site_contact_infos.findMany(active), this.services(), db.landing_trust_settings.findFirst({ orderBy: { id: 'asc' } }), db.landing_trusted_partners.findMany(active),
      db.resource_articles.findMany({ where: this.published(), orderBy: LATEST, take: 3, select: CARD }), db.blog_section_settings.findFirst({ orderBy: { id: 'asc' } }), site.numbers(), db.landing_stats.findMany(active), db.landing_stats.count(),
      db.landing_footer_settings.findFirst({ where: { id: 1n } }), site.about(), db.landing_feature_items.findMany(active), db.landing_process_steps.findMany(active),
    ]);
    const { is_visible, eyebrow, heading, subheading, trust_bar_items: bar } = numbers;
    return this.page('pages/front-pages/landing-page/index', {
      siteContactInfos, siteServices, seo: seo.home(), jsonLdGraph: graph(seo.organization, seo.website(), ...seo.businesses()), landingTrustHeading: trust?.heading ?? TRUST,
      landingTrustedPartners: partners.map(({ id, name, show_name, icon, logo_path }) => ({ id, name, show_name, icon: icon || 'tabler-building', logo_url: picture(logo_path) })),
      landingResourceArticles: articles.map(card), landingArticlesSectionLabel: blog?.section_label || 'المقالات', landingArticlesSectionDescription: blog?.section_description ?? null,
      landingStatsSection: { is_visible, eyebrow, heading, subheading, trust_bar_items: bar !== null && typeof bar === 'object' ? bar : [] },
      landingStatsItems: stats.map((stat) => ({
        icon: stat.icon || 'tabler-chart-bar', value_prefix: stat.value_prefix ?? '', value_number: stat.value_number && stat.value_number.toNumber(), value_suffix: stat.value_suffix ?? '', value_static: stat.value_static, title: stat.title, description: stat.description,
      })),
      landingStatsFromCms: true, landingStatsTableHasRows: anyStats > 0,
      landingFooter: { map_enabled: footer?.map_enabled ?? true, map_height_px: Math.max(200, Math.min(900, footer?.map_height_px ?? 360)), ...Object.fromEntries(FOOTER_TEXTS.map((name) => [name, footer?.[name] ?? null])), show_vendor_credit: footer?.show_vendor_credit ?? true },
      landingAboutSection: aboutSection(about), landingFeatureItems: features.map(({ icon, title, description }) => ({ icon: icon || 'tabler-award', title, desc: description })),
      landingProcessSteps: steps.map(({ icon, title, description }, at) => ({ step: at + 1, icon: icon || 'tabler-circle-check', title, desc: description })),
    });
  }

  @Get('services')
  async servicesPage(@Res() _res: Response) {
    const [seo, services] = await Promise.all([this.seo.open(), this.services()]);
    // Services older than their addresses get one the first time they are listed.
    for (const service of services.filter(({ slug }) => !slug?.trim())) {
      service.slug = await this.site.serviceSlug(service.title.trim(), '', service.id);
      await this.db.site_services.updateMany({ where: { id: service.id }, data: { slug: service.slug, updated_at: this.site.now() } });
    }
    return this.page('Public/SiteServicesIndex', {
      services: services.map((service) => ({ ...shownService(service), sort_order: service.sort_order })),
      seo: { title: `الخدمات | ${seo.name}`, description: limit(seo.ownDescription || `اكتشف خدمات ${seo.name} وحلول إدارة الأعمال.`, 160), keywords: seo.keywords, canonicalPath: '/services' },
      jsonLdGraph: graph(seo.organization, seo.crumbs(HOME, ['الخدمات', '/services'])),
    });
  }

  @Get('services/:slug')
  async servicePage(@Param('slug') slug: string, @Res() _res: Response) {
    const service = await this.service(slug);
    const [seo, relatedArticles] = await Promise.all([
      this.seo.open(), this.db.resource_articles.findMany({ where: { ...this.published(), primary_site_service_id: service.id }, orderBy: LATEST, take: 8, select: { id: true, title: true, slug: true, published_at: true } }),
    ]);
    const path = `/services/${slug}`;
    const description = service.meta_description || limit(wordsOf(service.description), 158);
    return this.page('Public/SiteServiceShow', {
      service: shownService(service), relatedArticles,
      seo: { title: limit(service.meta_title || `${service.title} | ${seo.name}`, 255), description: limit(description, 160), keywords: `${seo.keywords}، ${service.title}`, canonicalPath: path },
      jsonLdGraph: graph(seo.organization, { '@context': 'https://schema.org', ...seo.service(service, path, description, seo.organization.areaServed as Record<string, unknown>) }, seo.crumbs(HOME, ['الخدمات', '/services'], [service.title, path])),
    });
  }

  private servicesInShort = async () => (await this.services()).filter(({ slug }) => slug).map((service) => ({ ...shownService(service), description: limit(stripTags(service.description ?? ''), 140, '…') }));

  @Get('locations')
  async locations(@Res() _res: Response) {
    const [seo, services] = await Promise.all([this.seo.open(), this.servicesInShort()]);
    return this.page('Public/LocationsIndex', { branches: seo.branches, services, seo: seo.locations(), jsonLdGraph: graph(seo.organization, seo.crumbs(HOME, ['الفروع', '/locations']), ...seo.businesses()) });
  }

  @Get('locations/:slug')
  async location(@Param('slug') slug: string, @Res() _res: Response) {
    const seo = await this.seo.open();
    const branch = seo.branch(slug);
    if (!branch) throw new NotFound(NOT_FOUND_MESSAGE);
    return this.page('Public/LocationShow', {
      branch, services: await this.servicesInShort(), seo: seo.location(branch),
      jsonLdGraph: graph(seo.organization, seo.business(branch), seo.crumbs(HOME, ['الفروع', '/locations'], [branch.label, `/locations/${slug}`]), seo.branchQuestions(branch)),
    });
  }

  @Get('locations/:slug/:service')
  async locationService(@Param('slug') slug: string, @Param('service') wanted: string, @Res() _res: Response) {
    const seo = await this.seo.open();
    const branch = seo.branch(slug);
    if (!branch) throw new NotFound(NOT_FOUND_MESSAGE);
    const service = await this.service(wanted);
    const path = `/locations/${slug}/${wanted}`;
    const place = { '@type': 'Place', name: [branch.locality, branch.governorate].filter(Boolean).join('، ') };
    return this.page('Public/LocationServiceShow', {
      branch, service: shownService(service), seo: seo.locationService(branch, service),
      jsonLdGraph: graph(seo.organization, seo.business(branch), seo.service(service, path, limit(wordsOf(service.description), 300), place), seo.crumbs(HOME, ['الفروع', '/locations'], [branch.label, `/locations/${slug}`], [service.title, path])),
    });
  }

  @Get('resources')
  async articles(@Res() _res: Response) {
    const { resource_articles: all } = this.db;
    const published = this.published();
    const [category, q, tag, price] = [asked('category'), asked('q'), asked('tag'), asked('price')];
    const sort = given('sort') === '' ? 'newest' : asked('sort');
    const like = (words: string) => ({ contains: words, mode: 'insensitive' as const });
    const where: Prisma.resource_articlesWhereInput = { AND: [published, {
      ...(category && { category }), ...(q && { OR: [{ title: like(q) }, { meta_description: like(q) }] }), ...(tag && { tags: like(tag) }), ...(price === 'free' && { is_free: true }),
      ...(price === 'paid' && { is_free: false, price: { ...(asked('price_min') && { gte: float(asked('price_min')) }), ...(asked('price_max') && { lte: float(asked('price_max')) }) } }),
    }] };
    const [seo, setting, articles, labels, prices, total, free] = await Promise.all([
      this.seo.open(), this.site.blog(), all.findMany({ where, orderBy: ORDERS[sort] ?? LATEST, select: CARD }), all.findMany({ where: published, select: { category: true, tags: true } }),
      all.aggregate({ where: { ...published, is_free: false, price: { not: null } }, _min: { price: true }, _max: { price: true }, _count: true }), all.count({ where: published }), all.count({ where: { ...published, is_free: true } }),
    ]);
    // Free ones come before those with a price.
    if (sort === 'price_asc' || sort === 'price_desc') articles.sort((a, b) => Number(b.is_free) - Number(a.is_free));
    const inOrder = (words: (string | null)[]) => [...new Set(words.filter((word) => word !== null))].sort();
    const { is_visible, section_label, section_description } = setting;
    return this.page('Public/ResourceArticlesIndex', {
      articles: articles.map(card), allCategories: inOrder(labels.map((article) => article.category)), allTags: inOrder(labels.flatMap(({ tags }) => (tags ?? '').split(',').map((word) => word.trim())).filter(Boolean)),
      priceStats: { min: Math.floor(prices._min.price?.toNumber() ?? 0), max: Math.ceil(prices._max.price?.toNumber() ?? 0), count: prices._count }, totalStats: { total, free, paid: total - free },
      activeFilters: { ...Object.fromEntries(['category', 'price', 'price_min', 'price_max', 'q', 'tag'].map((name) => [name, given(name)])), sort }, setting: { is_visible, section_label, section_description },
      seo: { title: `${section_label || 'المقالات'} | ${seo.name}`, description: 'مقالات وإرشادات عملية للشركات والفرق المهنية.', keywords: `${seo.keywords}، مقالات، إرشادات`, canonicalPath: '/resources' },
    }, 60, 120);
  }

  @Get('resources/:slug')
  async article(@Param('slug') slug: string, @Res() _res: Response) {
    const article = await this.db.resource_articles.findFirst({ where: { ...this.published(), slug }, include: { site_services: { select: { id: true, title: true, slug: true } } } });
    if (!article) throw new NotFound(NOT_FOUND_MESSAGE);
    const [seo, blog] = await Promise.all([this.seo.open(), this.site.blog(), this.db.resource_articles.updateMany({ where: { id: article.id }, data: { views_count: { increment: 1 }, updated_at: this.site.now() } })]);
    const path = `/resources/${slug}`;
    const url = seo.base + path;
    const cover = picture(article.cover_image);
    const title = article.meta_title || `${article.title} | ${seo.name}`;
    const description = article.meta_description || limit(wordsOf(limit(article.content, 400)), 158);
    const time = (value: Date | null) => value && iso8601(this.env.timezone, value);
    const company = { '@type': 'Organization', name: seo.name };
    return this.page('Public/ResourceArticleShow', {
      article: {
        id: article.id, title: article.title, slug, content: article.content, keywords: article.keywords, published_at: time(article.published_at), cover_image_url: cover, show_cta_button: article.show_cta_button, cta_button_text: article.cta_button_text || 'سجل معانا',
        category: article.category, is_free: article.is_free, price: article.price && article.price.toFixed(2), price_currency: article.price_currency, price_label: article.price_label, formatted_price: priceOf(article), primary_site_service: article.site_services, faq_json: article.faq_json,
      },
      seo: { title: limit(title, 255), description: limit(description, 160), keywords: article.keywords || seo.keywords, canonicalPath: path, coverImageUrl: cover },
      jsonLdGraph: graph(seo.organization, {
        '@type': 'Article', headline: title, name: article.title, description, inLanguage: 'ar-EG', mainEntityOfPage: url, url, datePublished: time(article.published_at), dateModified: time(article.updated_at), author: company,
        publisher: { ...company, logo: { '@type': 'ImageObject', url: seo.organization.logo } }, ...(cover && { image: cover }), ...(article.keywords && { keywords: article.keywords }),
      }, seo.crumbs(HOME, [blog.section_label || 'المقالات', '/resources'], [article.title, path]), faqNode(article.faq_json)),
    });
  }

  @Get('sitemap.xml')
  async sitemap(@Res() _res: Response) {
    const [{ base, branches }, services, articles] = await Promise.all([this.seo.open(), this.services(), this.db.resource_articles.findMany({ where: this.published(), orderBy: LATEST, select: { slug: true, updated_at: true, published_at: true } })]);
    const now = this.site.now();
    const pages: [path: string, often: string, weight: string, changed?: Date | null][] = [
      ['/', 'weekly', '1.0'], ['/locations', 'weekly', '0.95'], ['/services', 'weekly', '0.95'], ['/resources', 'weekly', '0.9'], ...branches.map(({ slug }): [string, string, string] => [`/locations/${slug}`, 'monthly', '0.9']),
      ...services.filter(({ slug }) => slug).flatMap(({ slug, updated_at: changed }): [string, string, string, Date | null][] => [[`/services/${slug}`, 'monthly', '0.75', changed], ...branches.map((branch): [string, string, string, Date | null] => [`/locations/${branch.slug}/${slug}`, 'monthly', '0.7', changed])]),
      ...articles.map((article): [string, string, string, Date | null] => [`/resources/${article.slug}`, 'weekly', '0.7', article.updated_at ?? article.published_at]),
    ];
    const first = pages.filter(([path], at) => pages.findIndex((page) => page[0] === path) === at);
    const urls = first.map(([path, often, weight, changed]) => `  <url>\n    <loc>${escape(base + path)}</loc>\n    <lastmod>${iso8601(this.env.timezone, changed ?? now)}</lastmod>\n    <changefreq>${often}</changefreq>\n    <priority>${weight}</priority>\n  </url>\n`);
    return this.file('application/xml', `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${urls.join('')}</urlset>`);
  }

  @Get('robots.txt')
  async robots(@Res() _res: Response) {
    const { base } = await this.seo.open();
    return this.file('text/plain; charset=UTF-8', ['User-agent: *', ...['/', '/locations', '/services', '/resources'].map((path) => `Allow: ${path}`), ...CLOSED.map((path) => `Disallow: ${path}`), '', `Sitemap: ${base}/sitemap.xml`].join('\n'));
  }
  private file(type: string, body: string) { web().keepFor = 'public, max-age=3600'; return this.web.file(type, body); }
}
