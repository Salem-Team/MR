import { Controller, Injectable, Logger, Param, Post, Res } from '@nestjs/common';
import type { Response } from 'express';
import { RateLimiter } from '../../auth/rate-limiter';
import { visitor } from '../../auth/visitor';
import { context, currentUser, runInContext, web } from '../../common/context';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { nullable, plainForm, required, say, string, text, validForm } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { Screen } from '../../web/screen';
import { NotFound, TooManyRequests } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { ClientScope } from '../clients/client-scope';
import { JourneyService } from '../clients/journey.service';
import { ClientRecords, phoneLogin } from '../clients/records.service';
import { email } from '../finance/paper-form';
import { SiteContent } from './site';

const FORMS_A_MINUTE = 10;
interface Lead { name: string; phone: string; note: string; email?: string | null }

/** Turns what a visitor sent into a client to follow up: App\Services\WebsiteLeadService. */
@Injectable()
export class WebsiteLeads {
  private readonly log = new Logger('WebsiteLeads');
  constructor(private readonly records: ClientRecords, private readonly scope: ClientScope, private readonly journeys: JourneyService, private readonly notifications: NotificationsService) {}

  /** Never fails: the form is already stored in its own table, so the visitor sees no error because of this. */
  async capture(lead: Lead) {
    try {
      const { user } = context();
      const company = user && user.tenantId !== null ? user : await visitor(user?.id);
      await runInContext({ ...context(), user: company }, () => this.store(lead));
    } catch (error) {
      this.log.error(error instanceof Error ? error.stack : String(error));
    }
  }

  private async store({ name, phone, note, email: address }: Lead) {
    const { tenantId } = currentUser();
    const number = phoneLogin(phone);
    const { client, isNew } = await this.records.transaction(async (work) => {
      const { tx } = work;
      const found = await this.existing(number, address);
      if (found) {
        // A stranger does not change what is written about a client.
        const known = await this.records.lock(work, found);
        const client = await this.records.addNote(work, known, name === known.name ? note : `${note} (الاسم في الفورم: ${name})`);
        await this.records.log(work, client.id, { action: 'client_updated', description: 'أرسل العميل طلبًا جديدًا من الموقع' });
        return { client, isNew: false };
      }
      const [branch, status] = await Promise.all([
        tx.branches.findFirst({ where: { tenant_id: tenantId, deleted_at: null }, orderBy: { name: 'asc' }, select: { id: true } }), tx.lead_statuses.findFirst({ where: { tenant_id: tenantId, is_default: true }, select: { id: true } }),
      ]);
      const { client, chosen, lost } = await this.records.create(work, {
        name, phone: number ?? phone, email: address && !(await tx.clients.count({ where: { email: address } })) ? address : null, source: 'الموقع الإلكتروني', notes: note, status: 'active', branch_id: branch?.id ?? null, lead_status_id: status?.id ?? null,
      });
      if (!lost) await this.records.attempt(work, `Client ${client.id} has no journey`, () => this.journeys.start(work, client, chosen));
      await this.records.created(work, await tx.clients.findUniqueOrThrow({ where: { id: client.id } }));
      await this.records.log(work, client.id, { action: 'client_created', description: 'عميل جديد من فورم الموقع' });
      return { client, isNew: true };
    });
    await this.notifications.sendToHolders('leads.view', { type: 'activity', title: isNew ? 'عميل جديد من الموقع' : 'طلب جديد من عميل مسجل', message: client.name, path: `/leads/${client.id}`, label: 'عرض العميل' }, null);
    await Promise.all([this.records.countsChanged(), web().cache.forget('clients_dropdown')]);
  }

  /** shortcut: reads every number, since they are stored in several forms; add an indexed column of plain numbers when there are many clients. */
  private async existing(number: string | null, address?: string | null): Promise<bigint | null> {
    if (!number && !address) return null;
    const rows = await context().db.$queryRaw<{ id: bigint; phone: string | null; email: string | null }[]>`select clients.id, clients.phone, clients.email from clients where ${await this.scope.base()} order by clients.id`;
    return (number && rows.find(({ phone }) => phoneLogin(phone) === number)?.id) || (address && rows.find((row) => row.email === address)?.id) || null;
  }
}

/** The two forms visitors send. They share one limit, as in Laravel. */
@Controller()
@Screen('any')
export class PublicFormsController {
  constructor(private readonly web: WebService, private readonly site: SiteContent, private readonly leads: WebsiteLeads, private readonly limiter: RateLimiter) {}

  private limit() {
    const { account, ip } = web();
    if (this.limiter.hit(`form:${context().company?.slug ?? ''}:${account?.user.id ?? ip}`, FORMS_A_MINUTE) < 0) throw new TooManyRequests(FORMS_A_MINUTE);
  }

  @Post('landing/contact')
  async contact(@Res() _res: Response) {
    this.limit();
    const body = await validForm({ name: required(string(255)), phone: required(string(30)), message: required(string(2000)) }, { name: 'الاسم مطلوب.', phone: 'رقم الموبايل مطلوب.', message: 'الرسالة مطلوبة.' });
    const [name, phone, message, now] = [text(body.name), text(body.phone), text(body.message), this.site.now()];
    await context().db.landing_contacts.create({ data: { name, phone, message, created_at: now, updated_at: now } });
    await this.leads.capture({ name, phone, note: message });
    const thanks = 'تم استلام رسالتك بنجاح. سنتواصل معك في أقرب وقت.';
    return web().wantsJson ? this.web.json({ success: true, message: thanks }) : this.web.back({ success: thanks });
  }

  @Post('resources/:slug/register')
  async register(@Param('slug') slug: string, @Res() _res: Response) {
    this.limit();
    const { db } = context();
    const now = this.site.now();
    const article = await db.resource_articles.findFirst({ where: { slug, status: 'published', published_at: { lte: now }, show_cta_button: true }, select: { id: true, title: true } });
    if (!article) throw new NotFound(NOT_FOUND_MESSAGE);
    const body = await plainForm({
      name: required(string(180)), email: nullable(say('البريد الإلكتروني غير صالح.', email), string(255)), phone: required(string(), say('رقم الهاتف يجب أن يكون على الأقل 7 أرقام.', (value, label) => ([...text(value)].length < 7 ? label : null)), string(30)), message: nullable(string(1000)),
    }, { name: 'الاسم مطلوب.', phone: 'رقم الهاتف مطلوب.' });
    const [name, phone, address, message] = [text(body.name), text(body.phone), text(body.email) || null, text(body.message) || null];
    const { req, origin } = web();
    await db.article_leads.create({ data: { resource_article_id: article.id, name, phone, email: address, message, source_url: (req.get('referer') ?? origin + req.path).slice(0, 500), created_at: now, updated_at: now } });
    await this.leads.capture({ name, phone, note: message ?? `طلب من مقال: ${article.title}`, email: address });
    return this.web.json({ success: true, message: 'تم تسجيل طلبك بنجاح! سنتواصل معك قريباً.' });
  }
}
