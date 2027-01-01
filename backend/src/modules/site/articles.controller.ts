import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { Prisma, resource_articles as Article } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { web } from '../../common/context';
import { amount, date, eachOf, exists, flag, integer, list, nullable, oneOf, parseTime, plainForm, required, say, string, text } from '../../common/fields';
import { sum, truthy } from '../../common/numbers';
import { filtersOf, pageOf, paginate } from '../../common/paginate';
import { PublicFiles } from '../../common/public-files';
import { file, kinds, maxKilobytes, namedByKind, Upload } from '../../common/uploads';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { fileUrl } from '../clients/documents';
import { asked, askedId, DAY } from '../inventory/lookups';
import { slugOf } from '../roles/job-titles';
import { articleHtml } from './article-html';
import { crud, freeSlug, IN_ORDER, shown, SiteContent, slugShape, words } from './site';

const AREA = 'site.resource_articles';
const CATEGORIES = ['محاسبة', 'ضرائب', 'قوائم مالية', 'رواتب', 'مراجعة', 'استثمار', 'نصائح مالية', 'قانون الشركات', 'أخرى'];
const LEADS_A_PAGE = 25;
const shownArticle = (article: Article) => ({ ...article, price: article.price && article.price.toFixed(2), cover_image_url: article.cover_image ? fileUrl(article.cover_image) : null });

/** Articles of the website, the title above them, and who asked to be called from one. */
@Controller('site')
@Screen('signed-in')
export class ArticlesController {
  constructor(private readonly web: WebService, private readonly site: SiteContent, private readonly files: PublicFiles) {}
  private get db() { return this.site.prisma.db; }

  @Get('resource-articles') @RequirePermission(`${AREA}.view`)
  async index(@Res() _res: Response) {
    const [articles, leads, services] = await Promise.all([
      this.db.resource_articles.findMany({ orderBy: [{ published_at: { sort: 'desc', nulls: 'last' } }, { id: 'desc' }] }), this.db.article_leads.groupBy({ by: ['resource_article_id'], _count: true }), this.db.site_services.findMany({ select: { id: true, title: true } }),
    ]);
    const having = (status: string) => articles.filter((article) => article.status === status).length;
    return this.web.page('SiteResourceArticles/Index', {
      items: articles.map((article) => ({
        ...shownArticle(article), primary_site_service: services.find(({ id }) => id === article.primary_site_service_id) ?? null, leads_count: leads.find((one) => one.resource_article_id === article.id)?._count ?? 0,
      })),
      can: crud(AREA), stats: { total: articles.length, published: having('published'), draft: having('draft'), archived: having('archived'), views: sum(articles.map((article) => article.views_count)) },
    });
  }

  private choices = async () => ({
    services: await this.db.site_services.findMany({ where: { is_active: true, slug: { not: null }, NOT: { slug: '' } }, orderBy: IN_ORDER, select: { id: true, title: true, slug: true } }), categories: CATEGORIES,
  });
  @Get('resource-articles/create') @RequirePermission(`${AREA}.create`)
  async create(@Res() _res: Response) { return this.web.page('SiteResourceArticles/Create', await this.choices()); }
  @Get('resource-articles/:id/edit') @RequirePermission(`${AREA}.edit`)
  async edit(@Param('id') id: string, @Res() _res: Response) {
    const article = await this.site.one('resource_articles', id);
    const service = article.primary_site_service_id && (await this.db.site_services.findFirst({ where: { id: article.primary_site_service_id }, select: { id: true, title: true, slug: true } }));
    return this.web.page('SiteResourceArticles/Edit', { item: { ...shownArticle(article), primary_site_service: service }, ...(await this.choices()) });
  }

  private async form(creating: boolean) {
    const body = await plainForm((sent) => ({
      title: required(string(255)), slug: nullable(string(160), slugShape('يجب أن يكون الرابط بالإنجليزية (مثل vat-guide-egypt).')), content: required(string(500_000)), cover_image: nullable(file, kinds('png', 'jpg', 'jpeg', 'webp'), say('حجم الصورة يجب ألا يتجاوز 4 ميجابايت.', maxKilobytes(4096))), remove_cover_image: shown,
      category: words(80), tags: words(400), is_free: shown, price: nullable(creating ? say('السعر يجب أن يكون رقماً.', amount(-Infinity, Infinity)) : amount(-Infinity, Infinity), amount(0, 999_999)), price_currency: words(10), price_label: words(120), meta_title: words(255), meta_description: words(320), keywords: words(500),
      status: required(oneOf('draft', 'published', 'archived')), published_at: nullable(date), primary_site_service_id: nullable(integer, exists('site_services', {})), faq_json: nullable(list), ...eachOf(sent, 'faq_json', { question: () => required(string(500)), answer: () => required(string(2000)) }), show_cta_button: shown, cta_button_text: words(120),
    }), creating ? { title: 'عنوان المقال مطلوب.' } : {});
    const isFree = body.is_free === undefined || body.is_free === null || truthy(body.is_free);
    const questions = Object.values((body.faq_json ?? {}) as Record<string, { question: string; answer: string }>).map(({ question, answer }) => ({ question, answer }));
    const given = Object.fromEntries(['category', 'tags', 'price_label', 'meta_title', 'meta_description', 'keywords'].filter((name) => body[name] !== undefined).map((name) => [name, text(body[name]) || null]));
    const data = {
      ...given, title: text(body.title), content: articleHtml(text(body.content)), is_free: isFree, ...(isFree ? { price: null } : body.price === undefined ? {} : { price: body.price === null ? null : text(body.price) }), price_currency: text(body.price_currency) || 'EGP', status: text(body.status),
      ...(body.primary_site_service_id !== undefined && { primary_site_service_id: idOf(body.primary_site_service_id) }), faq_json: questions.length ? questions : Prisma.DbNull, show_cta_button: truthy(body.show_cta_button), cta_button_text: text(body.cta_button_text) || 'سجل معانا',
    };
    return { data, slug: text(body.slug), published: data.status === 'published' ? { on: body.published_at ? parseTime(body.published_at) : null } : null, cover: body.cover_image instanceof Upload ? body.cover_image : null, uncover: truthy(body.remove_cover_image) };
  }
  private slugFor = (given: string, title: string, id?: bigint) => freeSlug((given || slugOf(title, '-') || 'article').slice(0, 100), 160, async (slug) => (await this.db.resource_articles.count({ where: { slug, ...(id && { id: { not: id } }) } })) > 0);
  /** The picture is kept first, and taken back if the article could not be saved. */
  private async withCover(cover: Upload | null, save: (path: string | null) => Promise<unknown>) {
    const path = cover && (await this.files.keep(cover, 'articles/covers', namedByKind(cover)));
    try { await save(path); } catch (error) { await this.files.remove(path); throw error; }
  }
  @Post('resource-articles') @RequirePermission(`${AREA}.create`)
  async store(@Res() _res: Response) {
    const { data, slug, published, cover } = await this.form(true);
    const now = this.site.now();
    await this.withCover(cover, async (path) => this.db.resource_articles.create({ data: { ...data, slug: await this.slugFor(slug, data.title), published_at: published && (published.on ?? now), ...(path && { cover_image: path }), created_at: now, updated_at: now } }));
    return this.web.redirect('/site/resource-articles', { success: 'تم إنشاء المقال.' });
  }
  @Put('resource-articles/:id') @RequirePermission(`${AREA}.edit`)
  async update(@Param('id') id: string, @Res() _res: Response) {
    const article = await this.site.one('resource_articles', id);
    const { data, slug, published, cover, uncover } = await this.form(false);
    const now = this.site.now();
    await this.withCover(cover, async (path) => this.db.resource_articles.updateMany({ where: { id: article.id }, data: {
      ...data, ...(slug !== article.slug && { slug: await this.slugFor(slug, data.title, article.id) }), published_at: published && (published.on ?? article.published_at ?? now), ...(path ? { cover_image: path } : uncover && { cover_image: null }), updated_at: now,
    } }));
    if (cover || uncover) await this.files.remove(article.cover_image);
    return this.web.redirect('/site/resource-articles', { success: 'تم تحديث المقال.' });
  }
  @Delete('resource-articles/:id') @RequirePermission(`${AREA}.delete`)
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const article = await this.site.one('resource_articles', id);
    await this.db.resource_articles.deleteMany({ where: { id: article.id } });
    await this.files.remove(article.cover_image);
    return this.web.redirect('/site/resource-articles', { success: 'تم حذف المقال.' });
  }

  @Get('blog-settings') @RequirePermission('site.blog_settings.edit')
  async blog(@Res() _res: Response) {
    return this.web.page('BlogSettings/Index', { setting: await this.site.blog() });
  }
  @Put('blog-settings') @RequirePermission('site.blog_settings.edit')
  async saveBlog(@Res() _res: Response) {
    const body = await plainForm({ is_visible: required(flag), section_label: required(string(), say('عنوان القسم يجب ألا يتجاوز 120 حرفاً.', string(120))), section_description: words(500) }, { section_label: 'عنوان القسم مطلوب.' });
    const label = text(body.section_label);
    await this.site.blog({ is_visible: truthy(body.is_visible), section_label: label, ...(body.section_description !== undefined && { section_description: text(body.section_description) || null }) });
    return this.web.back({ success: `تم حفظ إعدادات قسم «${label}».` });
  }

  @Get('article-leads') @RequirePermission('site.article_leads.view')
  async leads(@Res() _res: Response) {
    const { req } = web();
    const { article_leads: all, resource_articles: articles } = this.db;
    const like = { contains: asked('search'), mode: 'insensitive' as const };
    const article = askedId('article_id');
    const where: Prisma.article_leadsWhereInput = { ...(article !== null && { resource_article_id: article }), ...(asked('search') && { OR: [{ name: like }, { phone: like }, { email: like }] }) };
    const now = this.site.now();
    const today = new Date(now.toISOString().slice(0, 10));
    const [rows, found, titles, total, ofToday, week] = await Promise.all([
      all.findMany({ where, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], take: LEADS_A_PAGE, skip: (pageOf(req) - 1) * LEADS_A_PAGE, include: { resource_articles: { select: { id: true, title: true, slug: true } } } }), all.count({ where }),
      articles.findMany({ orderBy: { id: 'desc' }, select: { id: true, title: true } }), all.count(), all.count({ where: { created_at: { gte: today, lt: new Date(today.getTime() + DAY) } } }), all.count({ where: { created_at: { gte: new Date(now.getTime() - 7 * DAY) } } }),
    ]);
    return this.web.page('ArticleLeads/Index', {
      leads: paginate(req, rows.map(({ resource_articles: from, ...lead }) => ({ ...lead, article: from })), found, LEADS_A_PAGE), articles: titles, stats: { total, today: ofToday, week }, filters: filtersOf(req, ['search', 'article_id']),
    });
  }
  @Delete('article-leads/:id') @RequirePermission('site.article_leads.delete')
  async forget(@Param('id') id: string, @Res() _res: Response) {
    const { id: found } = await this.site.one('article_leads', id);
    await this.db.article_leads.deleteMany({ where: { id: found } });
    return this.web.back({ success: 'تم حذف السجل.' });
  }
}
