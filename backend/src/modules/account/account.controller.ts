import { Controller, Delete, Get, HttpCode, Inject, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import { compare, hash } from 'bcrypt';
import type { Response } from 'express';
import { toString as drawQr } from 'qrcode';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { newRecoveryCode, SignInService } from '../../auth/sign-in.service';
import { newSecret } from '../../auth/totp';
import { ActivityService } from '../../common/activity.service';
import { context, currentUser, web } from '../../common/context';
import { iso8601, wallClockNow } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { Check, eachOf, every, flag, list, matches, maxItems, nullable, oneOf, plainForm, required, sometimes, string, validForm, wrongFields } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { Push } from '../../common/push';
import { ENV, Env } from '../../config/env';
import { Screen } from '../../web/screen';
import { SharedProps } from '../../web/shared-props';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { strongPassword } from '../clients/client-form.service';
import { flagged } from '../inventory/lookups';
import { accessChanged, profileChanged, signInChanged } from '../roles/access-cache';
import { ProfileTabs } from './profile.service';

const OWNER = 'App\\Models\\User';
const ROLES: Record<string, string> = { superadmin: 'مدير النظام', admin: 'مدير', staff: 'موظف إداري', hr: 'موارد بشرية', employee: 'موظف', client: 'عميل', partner: 'شريك' };
const EVENTS: Record<string, string> = { login: 'تسجيل دخول ناجح', logout: 'تسجيل خروج', password_changed: 'تغيير كلمة المرور', password_reset: 'إعادة تعيين كلمة المرور (نسيت كلمة المرور)', login_failed: 'محاولة دخول فاشلة' };
const CONFIRMED = 'auth.password_confirmed_at';
const text = (value: unknown) => (typeof value === 'string' ? value : '');
const seconds = () => Math.floor(Date.now() / 1000);

/** What everyone may do with their own account: see it, change its password, and add a second sign-in step. */
@Controller()
@Screen('signed-in')
@RequirePermission(OWN_RULE)
export class AccountController {
  constructor(
    private readonly web: WebService, private readonly tabs: ProfileTabs, private readonly shared: SharedProps,
    private readonly signIn: SignInService, private readonly activity: ActivityService, private readonly notices: NotificationsService, private readonly push: Push, @Inject(ENV) private readonly env: Env,
  ) {}
  private get settings() { return this.env.web!; }
  private now = () => wallClockNow(this.env.timezone);
  private me = <T extends Prisma.usersSelect>(select: T) => context().db.users.findUniqueOrThrow({ where: { id: currentUser().id }, select });
  private save = (data: Prisma.usersUncheckedUpdateInput) => context().db.users.update({ where: { id: currentUser().id }, data: { ...data, updated_at: this.now() } });
  private async changed() { await profileChanged(currentUser().id); await accessChanged([currentUser().id]); }

  private async events(take: number) {
    const { session } = web();
    const rows = await context().db.user_security_events.findMany({ where: { user_id: currentUser().id }, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], take });
    return rows.map(({ id, event_type, ip_address, device_label, location_summary, session_id, meta, created_at }) => ({
      id, event_type, event_label: event_type === 'logout' && (meta as { reason?: string } | null)?.reason === 'account_disabled' ? 'تسجيل خروج (تم تعطيل الحساب)' : EVENTS[event_type] ?? event_type,
      ip_address, device_label, location_summary, session_id, is_current_session: session_id === session.id && event_type !== 'logout', meta,
      created_at: created_at && iso8601(this.env.timezone, created_at), created_at_human: created_at && created_at.toISOString().slice(0, 16).replace('T', ' '),
    }));
  }
  /** Looking an address up on a map is off, and NestJS refuses to start with it on. */
  private async log(rows: number, tips: string[]) { return { events: await this.events(rows), currentSessionId: web().session.id, geoEnabled: false, tips }; }

  @Get('account/settings')
  async account(@Res() _res: Response) {
    return this.web.page('pages/account/Settings', {
      user: await this.me({ id: true, name: true, email: true }),
      securityPreview: await this.log(12, ['يتم تقدير الموقع من عنوان IP (تقريبي) وقد لا يظهر خلف VPN.', 'إذا لاحظت نشاطاً غير مألوف، غيّر كلمة المرور فوراً.']),
    });
  }
  @Get('account/security')
  async security(@Res() _res: Response) {
    return this.web.page('pages/account/Security', await this.log(this.settings.securityRows, ['يتم تقدير الموقع من عنوان IP (دقة مدينة تقريبية) وقد لا يظهر خلف جدار ناري أو VPN.', 'إذا رأيت نشاطاً غير مألوف، غيّر كلمة المرور فوراً وأبلغ المسؤول.']));
  }

  /** Read afresh each time, where Laravel may show what was true ten minutes ago. */
  @Get('pages/user-profile/:tab')
  async profile(@Res() _res: Response, @Param('tab') asked: string) {
    const { db } = context();
    const user = currentUser();
    const tab = asked === 'teams' || asked === 'projects' || asked === 'connections' ? asked : 'profile';
    const { department_id: departmentId } = await this.me({ department_id: true });
    const department = departmentId === null ? null : await db.departments.findFirst({ where: { id: departmentId, deleted_at: null, ...(user.tenantId === null ? {} : { tenant_id: user.tenantId }) }, select: { name: true } });
    const { permissions, has_assigned_custodies: _custodies, has_team: _team, show_roadmap_nav: _roadmap, ...shown } = await this.shared.profile(web().account!);
    const role = ROLES[user.role] ?? user.role;
    const about = (property: string, value: string | null, icon: string) => ({ property, value, icon });
    const data = tab === 'profile' ? null : await this.tabs.of(tab);
    return this.web.page('pages/pages/user-profile/[tab]', {
      tab, user: { ...shown, role_label: role, department_name: department?.name ?? null }, teamData: tab === 'teams' ? data : { projects: [] },
      profileData: tab !== 'profile' ? null : {
        about: [
          about('الاسم', shown.name, 'tabler-user'), about('البريد الإلكتروني', shown.email, 'tabler-mail'), about('الدور', role, 'tabler-badge'),
          about('الحالة', shown.status === 'active' ? 'نشط' : shown.status ?? '—', 'tabler-circle-check'), ...(department ? [about('القسم', department.name, 'tabler-building')] : []),
        ],
        contacts: [about('الهاتف', shown.phone ?? '—', 'tabler-phone')], teams: [], overview: [],
      },
      userPermissions: tab !== 'profile' ? [] : (await db.permissions.findMany({ where: { is_active: true, deleted_at: null, slug: { in: permissions } }, orderBy: { id: 'asc' }, select: { slug: true, name_ar: true, name: true } })).map(({ slug, name_ar, name }) => ({ slug, name_ar: name_ar || name })),
      projectsTabData: tab === 'projects' ? data : null, connectionsTabData: tab === 'connections' ? data : null,
    });
  }

  @Put('user-profile/basic')
  async basics(@Res() _res: Response) {
    const own = (most: number, message: string): Check => (value, label) => (typeof value !== 'string' ? `${label} يجب أن يكون نصاً.` : [...value].length > most ? message : null);
    const body = await validForm({ name: required(own(255, 'الاسم يجب ألا يتجاوز 255 حرفاً.')), phone: nullable(own(50, 'رقم الهاتف يجب ألا يتجاوز 50 حرفاً.')) }, { name: 'الاسم مطلوب.' });
    await this.save({ name: text(body.name), phone: (body.phone as string | undefined) ?? null });
    await this.changed();
    return this.web.back({ success: 'تم تحديث البيانات الأساسية بنجاح.' });
  }

  @Patch('user-profile/notification-preferences')
  async preferences(@Res() _res: Response) {
    const body = await validForm((form) => ({
      notify_project_chat: required(flag), notification_preferences: nullable(list), 'notification_preferences.mute': sometimes(list, maxItems(40)),
      ...eachOf(form, 'notification_preferences.mute', { '': () => sometimes(string(64), matches(/^[a-zA-Z0-9_.-]+$/)) }),
      'notification_preferences.sound': sometimes(flag), 'notification_preferences.sound_preset': sometimes(every(string(24), oneOf('soft', 'chime', 'pulse', 'bright', 'minimal'))),
    }), { notify_project_chat: 'حقل تفضيل الإشعارات مطلوب.' });
    const { notification_preferences: held } = await this.me({ notification_preferences: true });
    const sent = body.notification_preferences as { mute?: Record<string, string>; sound?: unknown; sound_preset?: string } | null | undefined;
    const kept: Record<string, Prisma.InputJsonValue | null> = { ...(held !== null && typeof held === 'object' && !Array.isArray(held) ? held as Record<string, Prisma.InputJsonValue> : {}) };
    if (sent?.mute) kept.mute = [...new Set(Object.values(sent.mute))];
    if (sent?.sound !== undefined) {
      kept.sound = flagged(sent.sound);
      if (kept.sound && Array.isArray(kept.mute)) kept.mute = kept.mute.filter((name) => name !== 'in_app_sounds');
    }
    if (sent?.sound_preset !== undefined) kept.sound_preset = sent.sound_preset;
    await this.save({ notify_project_chat: flagged(body.notify_project_chat), ...(sent && { notification_preferences: Object.keys(kept).length ? kept : [] }) });
    await this.changed();
    return this.web.back({ success: 'تم حفظ تفضيلات الإشعارات.' });
  }

  // Notifications outside the page.
  private mine = () => ({ subscribable_type: OWNER, subscribable_id: currentUser().id });

  @Get('user-profile/push/status')
  async pushStatus(@Res() _res: Response) {
    return this.web.json({ enabled: (await context().db.push_subscriptions.count({ where: this.mine() })) > 0, vapid_public_key: (await this.push.keys())?.publicKey ?? '' });
  }
  @Post('user-profile/push/subscribe') @HttpCode(200)
  async subscribe(@Res() _res: Response) {
    const body = await plainForm({ endpoint: required(string(1000)), 'keys.p256dh': required(string(500)), 'keys.auth': required(string(500)), contentEncoding: nullable(string(50)) });
    const keys = body.keys as { p256dh: string; auth: string };
    // One browser belongs to whoever signed in on it last.
    const data = { ...this.mine(), public_key: keys.p256dh, auth_token: keys.auth, content_encoding: text(body.contentEncoding) || 'aesgcm', updated_at: this.now() };
    const endpoint = text(body.endpoint);
    await context().db.push_subscriptions.upsert({ where: { endpoint }, update: data, create: { ...data, endpoint, created_at: this.now() } });
    return this.web.json({ ok: true, message: 'Push subscription saved' });
  }
  @Post('user-profile/push/unsubscribe') @HttpCode(200)
  async unsubscribe(@Res() _res: Response) {
    const { endpoint } = await plainForm({ endpoint: required(string(1000)) });
    await context().db.push_subscriptions.deleteMany({ where: { ...this.mine(), endpoint: text(endpoint) } });
    return this.web.json({ ok: true, message: 'Push subscription removed' });
  }

  @Post('user-profile/push/test') @HttpCode(200)
  async tryPush(@Res() _res: Response) {
    if (!(await context().db.push_subscriptions.count({ where: this.mine() }))) return this.web.json({ ok: false, message: 'Push is not enabled yet' }, 422);
    await this.notices.send([currentUser().id], { type: 'info', title: 'إشعار تجريبي', message: 'تم إرسال هذا الإشعار للتأكد من وصول إشعارات المتصفح خارج الموقع.', path: '/notifications/history', label: 'فتح سجل الإشعارات', literal: true, meta: { event: 'webpush_test', category: 'notifications' } });
    return this.web.json({ ok: true, message: 'Test notification sent' });
  }

  @Put('user/password')
  async password(@Res() _res: Response) {
    const user = currentUser();
    const raw = (web().req.body ?? {}) as Record<string, unknown>;
    // Passwords are never trimmed.
    const body = { current_password: raw.current_password || null, password: raw.password || null };
    const stored = web().account!.password;
    const right: Check = async (value) => ((await compare(text(value), stored.replace(/^\$2y\$/, '$2b$'))) ? null : 'كلمة المرور الحالية غير صحيحة.');
    const errors = await wrongFields(body, { current_password: required(every(string(), right)), password: required(strongPassword(raw.password_confirmation, true)) });
    if (Object.keys(errors).length) throw new ValidationError(errors, 'updatePassword');
    const { db } = context();
    const { email } = await this.save({ password: (await hash(text(body.password), 12)).replace(/^\$2b\$/, '$2y$'), must_change_password: false });
    // Whoever knew the old password loses the phone app and the reset link too.
    await db.api_refresh_tokens.updateMany({ where: { user_id: user.id, revoked_at: null }, data: { revoked_at: this.now() } });
    await db.personal_access_tokens.deleteMany({ where: { tokenable_type: OWNER, tokenable_id: user.id } });
    await db.password_reset_tokens.deleteMany({ where: { email } });
    await signInChanged(email);
    await this.activity.security('password_changed', user.id, web().session.id, { via: 'account_settings' });
    return this.done('password-updated');
  }

  /** The status is a word the page knows. */
  private done(status: string) { return web().wantsJson ? this.web.json('') : this.web.back({ status }); }

  @Get('user/confirm-password')
  confirmPage(@Res() _res: Response) { return this.web.page('Auth/ConfirmPassword', {}); }

  @Get('user/confirmed-password-status')
  confirmed(@Res() _res: Response) {
    const { session, req, res } = web();
    const age = seconds() - (session.number(CONFIRMED) ?? 0);
    const within = age < (parseInt(text(req.query.seconds), 10) || this.settings.passwordConfirmedSeconds);
    if (within && age) res.set('X-Retry-After', String(age));
    return this.web.json({ confirmed: within });
  }

  @Post('user/confirm-password')
  async confirm(@Res() _res: Response) {
    const { req, session, wantsJson, account } = web();
    if (!(await compare(text((req.body as Record<string, unknown> | undefined)?.password), account!.password.replace(/^\$2y\$/, '$2b$')))) throw new ValidationError({ password: ['The provided password was incorrect.'] });
    session.put(CONFIRMED, seconds());
    if (wantsJson) return this.web.json('', 201);
    const intended = session.pull('url.intended');
    return this.web.redirect(typeof intended === 'string' ? intended : '/dashboard');
  }

  /** The second step is changed only by someone who typed the password a short while ago. */
  private async sure(work: () => Promise<void>) {
    const { req, session, expectsJson, origin } = web();
    if (seconds() - (session.number(CONFIRMED) ?? 0) <= this.settings.passwordConfirmedSeconds) return work();
    if (expectsJson) return this.web.json({ message: 'Password confirmation required.' }, 423);
    session.put('url.intended', req.method === 'GET' ? origin + req.originalUrl : this.web.previous() ?? `${origin}/`);
    return this.web.redirect('/user/confirm-password');
  }
  private secret = () => this.me({ two_factor_secret: true, two_factor_recovery_codes: true });
  private lock = (value: string) => this.web.encrypter.encryptValue(value);
  private unlock = (value: string) => { const plain = this.web.encrypter.decryptValue(value); return typeof plain === 'string' ? plain : ''; };
  private codes = () => this.lock(JSON.stringify(Array.from({ length: 8 }, newRecoveryCode)));

  @Post('user/two-factor-authentication')
  enable(@Res() _res: Response) {
    return this.sure(async () => {
      const { two_factor_secret: held } = await this.secret();
      if (!held || flagged((web().req.body as Record<string, unknown> | undefined)?.force)) await this.save({ two_factor_secret: this.lock(newSecret()), two_factor_recovery_codes: this.codes() });
      return this.done('two-factor-authentication-enabled');
    });
  }
  @Post('user/confirmed-two-factor-authentication')
  confirmTwoFactor(@Res() _res: Response) {
    return this.sure(async () => {
      const { two_factor_secret: held } = await this.secret();
      const { code } = (web().req.body ?? {}) as Record<string, unknown>;
      const given = typeof code === 'number' ? String(code) : text(code).trim();
      if (!held || !given || !(await this.signIn.rightCode(held, given))) throw new ValidationError({ code: ['The provided two factor authentication code was invalid.'] }, 'confirmTwoFactorAuthentication');
      await this.save({ two_factor_confirmed_at: this.now() });
      return this.done('two-factor-authentication-confirmed');
    });
  }
  @Delete('user/two-factor-authentication')
  disable(@Res() _res: Response) {
    return this.sure(async () => {
      await this.save({ two_factor_secret: null, two_factor_recovery_codes: null, two_factor_confirmed_at: null });
      return this.done('two-factor-authentication-disabled');
    });
  }
  @Get('user/two-factor-qr-code')
  qr(@Res() _res: Response) {
    return this.sure(async () => {
      const { two_factor_secret: held } = await this.secret();
      if (!held) return this.web.json([]);
      const [name, email] = [encodeURIComponent(this.settings.appName), encodeURIComponent(currentUser().facts.email)];
      const url = `otpauth://totp/${name}:${email}?secret=${this.unlock(held)}&issuer=${name}&algorithm=SHA1&digits=6&period=30`;
      return this.web.json({ svg: (await drawQr(url, { type: 'svg', width: 192, margin: 0, color: { dark: '#2d3748', light: '#ffffff' } })).trim(), url });
    });
  }
  @Get('user/two-factor-secret-key')
  secretKey(@Res() _res: Response) {
    return this.sure(async () => {
      const { two_factor_secret: held } = await this.secret();
      if (!held) throw new NotFound('Two factor authentication has not been enabled.');
      return this.web.json({ secretKey: this.unlock(held) });
    });
  }
  @Get('user/two-factor-recovery-codes')
  recoveryCodes(@Res() _res: Response) {
    return this.sure(async () => {
      const { two_factor_secret: held, two_factor_recovery_codes: codes } = await this.secret();
      return this.web.json(held && codes ? JSON.parse(this.unlock(codes)) : []);
    });
  }
  @Post('user/two-factor-recovery-codes')
  renewCodes(@Res() _res: Response) {
    return this.sure(async () => {
      await this.save({ two_factor_recovery_codes: this.codes() });
      return this.done('recovery-codes-generated');
    });
  }
}
