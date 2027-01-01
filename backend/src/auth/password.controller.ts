import { randomBytes } from 'node:crypto';
import { Controller, Get, Inject, Param, Post, Res } from '@nestjs/common';
import { compare, hash } from 'bcrypt';
import { isEmail } from 'class-validator';
import type { Response } from 'express';
import { ActivityService } from '../common/activity.service';
import { ValidationError } from '../common/errors';
import { context, web } from '../common/context';
import { wallClockNow } from '../common/dates';
import { Check, every, nullable, oneOf, plainForm, required, string, text, wrongFields } from '../common/fields';
import { NotificationsService } from '../common/notifications.service';
import { ENV, Env } from '../config/env';
import { strongPassword } from '../modules/clients/client-form.service';
import { signInChanged } from '../modules/roles/access-cache';
import { Screen } from '../web/screen';
import { TooManyRequests } from '../web/web-errors';
import { WebService } from '../web/web.service';
import { RateLimiter } from './rate-limiter';
import { visitor } from './visitor';

const email: Check = (value, label) => (isEmail(value, { require_tld: false }) ? null : `يرجى إدخال بريد إلكتروني صحيح في ${label}.`);
const NEEDED = { email: 'يرجى إدخال البريد الإلكتروني.' };
const LINK_MINUTES = 60;
/** One answer whether the account or the link is the wrong one, so that nobody can look for accounts here. Laravel shows its own code words instead. */
const badLink = () => new ValidationError({ email: ['رابط إعادة التعيين غير صالح أو انتهت مدته.'] });

/** Asking the office for a new password, and setting one from a link they gave. */
@Controller()
@Screen('guest')
export class PasswordController {
  constructor(private readonly web: WebService, private readonly limiter: RateLimiter, private readonly activity: ActivityService, private readonly notifications: NotificationsService, @Inject(ENV) private readonly env: Env) {}

  @Get('forgot-password')
  askPage(@Res() _res: Response) { return this.web.page('Auth/ForgotPasswordRequest', {}); }

  @Post('forgot-password')
  async ask(@Res() _res: Response) {
    const { ip, agent } = web();
    const { db } = context();
    if (this.limiter.hit(`forgot-password:${context().company?.slug ?? ''}:${ip}`, 10) < 0) throw new TooManyRequests(10);
    const upTo = (most: number, message: string) => every(string(), (value) => ([...text(value)].length > most ? message : null));
    const form = await plainForm({
      email: required(every(upTo(190, 'البريد الإلكتروني طويل جداً.'), (value, label) => (email(value, label) ? 'صيغة البريد الإلكتروني غير صحيحة.' : null))), full_name: nullable(upTo(190, 'الاسم طويل جداً.')), phone: nullable(upTo(40, 'رقم الهاتف طويل جداً.')),
      preferred_contact_method: nullable((value, label) => (oneOf('either', 'phone', 'email')(value, label) ? 'طريقة التواصل المختارة غير صالحة.' : null)), notes: nullable(upTo(1000, 'ملاحظاتك يجب ألا تتجاوز 1000 حرف.')),
    }, NEEDED);
    const asked = text(form.email).toLowerCase();
    const now = wallClockNow(this.env.timezone);
    const waiting = await db.forgot_password_requests.count({ where: { email: asked, status: 'pending', created_at: { gte: new Date(now.getTime() - 15 * 60_000) } } });
    if (!waiting) {
      await db.forgot_password_requests.create({ data: {
        email: asked, full_name: text(form.full_name) || null, phone: text(form.phone) || null, preferred_contact_method: text(form.preferred_contact_method) || 'either', notes: text(form.notes) || null, status: 'pending', ip_address: ip, user_agent: (agent ?? '').slice(0, 1024), created_at: now, updated_at: now,
      } });
      // Only the office this person belongs to hears of it, where Laravel tells every company.
      const account = await db.users.findFirst({ where: { email: { equals: asked, mode: 'insensitive' }, deleted_at: null }, select: { tenant_id: true } });
      const guest = await visitor();
      context().user = account?.tenant_id ? guest.of(account.tenant_id) : guest;
      await this.notifications.sendToHolders('users.view', {
        type: 'warning', title: 'طلب استعادة كلمة المرور', message: `تم إنشاء طلب استعادة كلمة المرور للحساب: ${asked}`, path: '/notifications/history', literal: true, label: 'عرض الإشعارات', priority: 'high', icon: 'tabler-key', meta: { category: 'security', source: 'forgot_password_request' },
      }, null);
    }
    return this.web.back({ success: 'تم استلام طلبك بنجاح. سيقوم فريق الإدارة بمراجعة الطلب والتواصل معك قريباً.' });
  }

  @Get('reset-password/:token')
  page(@Res() _res: Response, @Param('token') token: string) {
    const { email: sent } = web().req.query;
    return this.web.page('pages/pages/authentication/reset-password-v2', { token, email: sent || null });
  }

  @Post('reset-password')
  async reset(@Res() _res: Response) {
    const raw = (web().req.body ?? {}) as Record<string, unknown>;
    const { email: asked, token } = await plainForm({ token: required(), email: required(email), password: required() });
    const { db } = context();
    const user = await db.users.findFirst({ where: { email: text(asked), deleted_at: null } });
    if (!user) throw badLink();
    const link = await db.password_reset_tokens.findUnique({ where: { email: user.email } });
    const now = wallClockNow(this.env.timezone);
    const fresh = link?.created_at && now.getTime() - link.created_at.getTime() <= LINK_MINUTES * 60_000;
    if (!fresh || !(await compare(text(token), link.token.replace(/^\$2y\$/, '$2b$')))) throw badLink();
    const errors = await wrongFields({ password: raw.password }, { password: required(strongPassword(raw.password_confirmation, true)) });
    if (Object.keys(errors).length) throw new ValidationError(errors);
    const password = text(raw.password);
    await db.$transaction(async (tx) => {
      // The link works once, even when it is sent twice at the same moment.
      if (!(await tx.password_reset_tokens.deleteMany({ where: { email: user.email, token: link.token } })).count) throw badLink();
      await tx.users.update({ where: { id: user.id }, data: {
        password: (await hash(password, 12)).replace(/^\$2b\$/, '$2y$'), remember_token: randomBytes(45).toString('base64url'), updated_at: now, ...(user.role.toLowerCase() === 'client' && { portal_password_recoverable: this.web.encrypter.encrypt(password) }),
      } });
      // Whoever knew the old password loses the phone app too.
      await tx.api_refresh_tokens.updateMany({ where: { user_id: user.id, revoked_at: null }, data: { revoked_at: now } });
      await tx.personal_access_tokens.deleteMany({ where: { tokenable_type: 'App\\Models\\User', tokenable_id: user.id } });
    });
    await signInChanged(user.email);
    await this.activity.security('password_reset', user.id, null, { via: 'forgot_password_flow' });
    const status = 'تم تغيير كلمة المرور. سجّل الدخول بالكلمة الجديدة.';
    return web().wantsJson ? this.web.json({ message: status }) : this.web.redirect('/login', { status });
  }
}
