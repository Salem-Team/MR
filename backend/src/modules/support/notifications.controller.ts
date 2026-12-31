import { Controller, Delete, Get, HttpCode, Inject, Param, Post, Res } from '@nestjs/common';
import type { Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { RateLimiter } from '../../auth/rate-limiter';
import { context, currentUser, web } from '../../common/context';
import { iso8601, wallClockNow } from '../../common/dates';
import { parseDay } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { pageOf } from '../../common/paginate';
import { ENV, Env } from '../../config/env';
import { Screen } from '../../web/screen';
import { SharedProps } from '../../web/shared-props';
import { TooManyRequests } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { asked } from '../inventory/lookups';

const VIEW = 'notifications.view';
const DAY = 86_400_000;
const UUID = /^[\da-f]{8}-[\da-f]{4}-[\da-f]{4}-[\da-f]{4}-[\da-f]{12}$/i;
const [READS, CHANGES] = [90, 120];
const nothing = (perPage: number) => ({ rows: [], unread: 0, pagination: { current_page: 1, last_page: 1, per_page: perPage, total: 0 } });

/** The bell and the list of someone's own notifications. */
@Controller('notifications')
@Screen('any')
export class NotificationsController {
  constructor(private readonly web: WebService, private readonly shared: SharedProps, private readonly notifications: NotificationsService, private readonly limiter: RateLimiter, @Inject(ENV) private readonly env: Env) {}

  private limit(name: string, most: number) {
    const { account, ip } = web();
    if (this.limiter.hit(`${name}:${context().company?.slug ?? ''}:${account?.user.id ?? ip}`, most) < 0) throw new TooManyRequests(most);
  }
  private own = (): Prisma.notificationsWhereInput => ({ notifiable_type: 'App\\Models\\User', notifiable_id: currentUser().id });
  private unread = () => context().db.notifications.count({ where: { ...this.own(), read_at: null } });

  /** Whoever may not see any gets an empty list, never an error: every page asks for it. */
  private async list(where: Prisma.notificationsWhereInput = {}, whole = false) {
    const iso = (at: Date | null) => at && iso8601(this.env.timezone, at);
    const { req, account } = web();
    const size = parseInt(asked('per_page') || '20', 10) || 0;
    const perPage = Math.max(1, Math.min(100, size));
    if (!account?.user.can(VIEW)) return nothing(perPage);
    const [page, { db }] = [pageOf(req), context()];
    const all = { AND: [this.own(), where] };
    const [rows, total, unread] = await Promise.all([db.notifications.findMany({ where: all, orderBy: { created_at: 'desc' }, take: perPage, skip: (page - 1) * perPage }), db.notifications.count({ where: all }), this.unread()]);
    return { rows: rows.map((row) => ({ ...this.shared.notice(row), ...(whole && { read_at: iso(row.read_at), created_at: iso(row.created_at) }) })), unread, pagination: { current_page: page, last_page: Math.max(1, Math.ceil(total / perPage)), per_page: perPage, total } };
  }

  /** Asked for in the background, so a message waiting for the next page stays. */
  @Get()
  async index(@Res() _res: Response) {
    this.limit('bell', READS);
    web().session.reflash();
    const { rows, unread, pagination } = await this.list();
    return this.web.json({ notifications: rows, unread_count: unread, pagination });
  }

  @Get('history')
  async history(@Res() _res: Response) {
    this.limit('bell', READS);
    if (!web().account) return this.web.redirect('/login');
    const [type, from, to] = [asked('type'), asked('date_from'), asked('date_to')];
    const days = [from, to].map(parseDay);
    // A date that is none finds nothing.
    const wrong = !currentUser().can(VIEW) || (from && !days[0]) || (to && !days[1]);
    const { rows, unread, pagination } = wrong ? nothing(20) : await this.list({ ...(type && { data: { path: ['type'], equals: type } }), created_at: { ...(days[0] && { gte: days[0] }), ...(days[1] && { lt: new Date(days[1].getTime() + DAY) }) } }, true);
    return this.web.page('Notifications/Index', { items: rows, unreadCount: unread, pagination });
  }

  private done = async () => this.web.json({ ok: true, unread_count: await this.unread() });
  private wrong = (id: string) => (UUID.test(id) ? null : this.web.json({ ok: false, message: 'Invalid notification id' }, 422));

  @Post('read-all') @HttpCode(200) @Screen('signed-in') @RequirePermission(VIEW)
  async readAll(@Res() _res: Response) {
    this.limit('bell-changes', CHANGES);
    const now = wallClockNow(this.env.timezone);
    await context().db.notifications.updateMany({ where: { ...this.own(), read_at: null }, data: { read_at: now, updated_at: now } });
    await this.notifications.changed(currentUser().id);
    return this.web.json({ ok: true, unread_count: 0 });
  }
  @Post(':id/read') @HttpCode(200) @Screen('signed-in') @RequirePermission(VIEW)
  async read(@Param('id') id: string, @Res() _res: Response) {
    this.limit('bell-changes', CHANGES);
    const refused = this.wrong(id);
    if (refused) return refused;
    const now = wallClockNow(this.env.timezone);
    const { count } = await context().db.notifications.updateMany({ where: { ...this.own(), id, read_at: null }, data: { read_at: now, updated_at: now } });
    if (count) await this.notifications.changed(currentUser().id);
    return this.done();
  }
  @Delete(':id') @Screen('signed-in') @RequirePermission(VIEW)
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    this.limit('bell-changes', CHANGES);
    const refused = this.wrong(id);
    if (refused) return refused;
    if ((await context().db.notifications.deleteMany({ where: { ...this.own(), id } })).count) await this.notifications.changed(currentUser().id);
    const { expectsJson, inertia } = web();
    return expectsJson || inertia ? this.done() : this.web.redirect('/notifications/history', { success: 'تم حذف الإشعار.' });
  }
}
