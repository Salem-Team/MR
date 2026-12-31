import { Injectable } from '@nestjs/common';
import { currentUser, web } from '../../common/context';
import { between, flag, integer, matches, nullable, say, string } from '../../common/fields';
import { TenantPrisma } from '../../prisma/databases';
import { NotFound } from '../../web/web-errors';
import { ShellService } from '../../web/shell';
import { ClientScope } from '../clients/client-scope';
import { slugOf } from '../roles/job-titles';
import { ABOUT, BLOG, NUMBERS } from './landing-defaults';

type Table = 'site_contact_infos' | 'site_services' | 'resource_articles' | 'article_leads' | 'landing_contacts' | 'landing_trusted_partners' | 'landing_stats' | 'landing_feature_items' | 'landing_process_steps';
type Settings = 'blog_section_settings' | 'landing_about_settings' | 'landing_stat_section_settings' | 'landing_footer_settings';
export const IN_ORDER = [{ sort_order: 'asc' as const }, { id: 'asc' as const }];
/** What fits the column. Laravel lets larger numbers through and the database refuses them. */
export const place = nullable(integer, between(0, 32_767));
export const words = (max: number) => nullable(string(max));
export const shown = nullable(flag);
/** Small Latin letters, digits and dashes between them. */
export const slugShape = (message: string) => say(message, matches(/^[a-z0-9]+(?:-[a-z0-9]+)*$/));
export const crud = (area: string) => { const user = currentUser(); return { create: user.can(`${area}.create`), edit: user.can(`${area}.edit`), delete: user.can(`${area}.delete`) }; };

/** Titles whose public address is fixed. */
const KNOWN = new Map(Object.entries({
  'إدارة العمليات': 'operations', الاستشارات: 'consulting', 'التقارير والتحليل': 'reporting', 'دعم العملاء': 'customer-support', 'إعداد القوائم المالية': 'financial-statements', 'مراجعة الحسابات': 'audit',
  'الإقرارات الضريبية': 'tax-returns', 'الاستشارات المالية': 'financial-advisory', 'تأسيس الشركات': 'company-incorporation', 'إدارة الحسابات': 'accounting-management',
}));

/** The first free one of base, base-2, base-3... */
export async function freeSlug(base: string, max: number, isTaken: (slug: string) => Promise<boolean>) {
  let slug = base;
  for (let i = 2; await isTaken(slug); i++) slug = `${base.slice(0, max - `-${i}`.length)}-${i}`;
  return slug;
}

/**
 * The content of the public website. Its tables name no company: each company has a website only where it has a database of its own,
 * and companies that share one share the website too, as in Laravel.
 */
@Injectable()
export class SiteContent {
  constructor(readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly shell: ShellService) {}
  now = () => this.scope.now();

  serviceSlug(title: string, given = '', id?: bigint) {
    const base = (given || KNOWN.get(title) || slugOf(title, '-') || (id ? `service-${id}` : 'service')).slice(0, 100);
    return freeSlug(base, 120, async (slug) => (await this.prisma.db.site_services.count({ where: { slug, ...(id && { id: { not: id } }) } })) > 0);
  }

  /** The row in the address, or "not found". */
  async one<T extends Table>(table: T, id: string) {
    const model = this.prisma.db[table] as unknown as { findFirst(args: object): Promise<object | null> };
    const row = await model.findFirst({ where: { id: BigInt(id) } });
    if (!row) throw new NotFound();
    return row as NonNullable<Awaited<ReturnType<TenantPrisma['db'][T]['findFirst']>>>;
  }

  /** The one row of settings, number 1. The first look at it makes it, however many look at once. */
  async settings<T extends Settings>(table: T, defaults: object, data: object = {}) {
    const model = this.prisma.db[table] as unknown as { createMany(args: object): Promise<unknown>; updateMany(args: object): Promise<unknown>; findFirst(args: object): Promise<unknown> };
    type Row = NonNullable<Awaited<ReturnType<TenantPrisma['db'][T]['findFirst']>>>;
    const changes = Object.keys(data).length > 0;
    const known = changes ? null : ((await model.findFirst({ where: { id: 1n } })) as Row | null);
    if (known) return known;
    const now = this.now();
    await model.createMany({ data: [{ id: 1n, ...defaults, created_at: now, updated_at: now }], skipDuplicates: true });
    if (changes) await model.updateMany({ where: { id: 1n }, data: { ...data, updated_at: now } });
    return (await model.findFirst({ where: { id: 1n } })) as Row;
  }

  about = (data: object = {}) => this.settings('landing_about_settings', ABOUT, data);
  numbers = (data: object = {}) => this.settings('landing_stat_section_settings', NUMBERS, data);
  async blog(data: object = {}) {
    const isNew = !(await this.prisma.db.blog_section_settings.count({ where: { id: 1n } }));
    const row = await this.settings('blog_section_settings', BLOG, data);
    if (isNew || Object.keys(data).length) await this.everyPageChanged();
    return row;
  }

  /** Every page carries the contact details and the name of the articles. Laravel keeps the first for ten minutes. */
  async everyPageChanged() {
    await web().cache.forget('footer_contact_infos_payload');
    this.shell.forget();
  }
}
