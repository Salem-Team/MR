import { Controller, Delete, Get, Param, Put, Res } from '@nestjs/common';
import type { Prisma, resource_articles as Article } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { web } from '../../common/context';
import { flag, plainForm, required, say, string, text } from '../../common/fields';
import { sum, truthy } from '../../common/numbers';
import { filtersOf, pageOf, paginate } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { fileUrl } from '../clients/documents';
import { asked, askedId, DAY } from '../inventory/lookups';
import { crud, IN_ORDER, SiteContent, words } from './site';

const AREA = 'site.resource_articles';
const CATEGORIES = ['محاسبة', 'ضرائب', 'قوائم مالية', 'رواتب', 'مراجعة', 'استثمار', 'نصائح مالية', 'قانون الشركات', 'أخرى'];
const BLOG = { is_visible: true, section_label: 'المقالات', section_description: null };
const LEADS_A_PAGE = 25;
const shownArticle = (article: Article) => ({ ...article, price: article.price && article.price.toFixed(2), cover_image_url: article.cover_image ? fileUrl(article.cover_image) : null });

/** Articles of the website, the title above them, and who asked to be called from one. Saving and deleting an article touch its picture, so they stay in Laravel. */
@Controller('site')
@Screen('signed-in')
export class ArticlesController {
  constructor(private readonly web: WebService, private readonly site: SiteContent) {}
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

  @Get('blog-settings') @RequirePermission('site.blog_settings.edit')
  async blog(@Res() _res: Response) {
    const isNew = !(await this.db.blog_section_settings.count({ where: { id: 1n } }));
    const setting = await this.setting();
    if (isNew) await this.site.everyPageChanged();
    return this.web.page('BlogSettings/Index', { setting });
  }
  private setting = (data: object = {}) => this.site.settings('blog_section_settings', BLOG, data);
  @Put('blog-settings') @RequirePermission('site.blog_settings.edit')
  async saveBlog(@Res() _res: Response) {
    const body = await plainForm({ is_visible: required(flag), section_label: required(string(), say('عنوان القسم يجب ألا يتجاوز 120 حرفاً.', string(120))), section_description: words(500) }, { section_label: 'عنوان القسم مطلوب.' });
    const label = text(body.section_label);
    await this.setting({ is_visible: truthy(body.is_visible), section_label: label, ...(body.section_description !== undefined && { section_description: text(body.section_description) || null }) });
    await this.site.everyPageChanged();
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
