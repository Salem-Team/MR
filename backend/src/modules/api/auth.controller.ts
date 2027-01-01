import { createHash } from 'node:crypto';
import { isEmail } from 'class-validator';
import { Controller, Delete, Get, Inject, Param, Post, Res, SetMetadata } from '@nestjs/common';
import { compare, hash } from 'bcrypt';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { RateLimiter } from '../../auth/rate-limiter';
import { NOBODY, SignInService } from '../../auth/sign-in.service';
import { Account, UsersService } from '../../auth/users.service';
import { context, currentUser, web } from '../../common/context';
import { iso8601, wallClockNow } from '../../common/dates';
import { ApiError, ValidationError } from '../../common/errors';
import { Check, every, formBody, nullable, required, string, text, wrongFields } from '../../common/fields';
import { ENV, Env } from '../../config/env';
import { PUBLIC } from '../../health/health.controller';
import { randomText } from '../../laravel/crypt';
import { WebService } from '../../web/web.service';
import { strongPassword } from '../clients/client-form.service';
import { Tokens } from './tokens.service';

const emailShape: Check = (value, label) => (isEmail(text(value), { require_tld: false }) ? null : `صيغة ${label} غير صحيحة.`);
const Open = () => SetMetadata(PUBLIC, true);
const LATER = (seconds: number) => `تم تجاوز عدد المحاولات المسموح بها. يرجى المحاولة مرة أخرى بعد ${seconds} ثانية.`;
const seconds = () => Math.floor(Date.now() / 1000);

/** Signing in with a token: App\Http\Controllers\Auth\AuthController. */
@Controller(['api/auth', 'api/v1/auth'])
export class ApiAuthController {
  constructor(
    @Inject(ENV) private readonly env: Env, private readonly web: WebService, private readonly signIn: SignInService, private readonly users: UsersService, private readonly tokens: Tokens, private readonly limiter: RateLimiter,
  ) {}

  private now = () => wallClockNow(this.env.timezone);
  private slow(name: string, most: number) {
    if (this.limiter.hit(`api-${name}:${context().company?.slug ?? ''}:${web().ip}`, most) < 0) throw new ApiError(429, 'Too Many Attempts.');
  }
  // Laravel's own counters, so that tries on either side add up.
  private async waiting(key: string, most: number): Promise<number | null> {
    const { cache } = web();
    const [tries, until] = [await cache.get(key), await cache.get(`${key}:timer`)];
    return until !== null && (tries ?? 0) >= most ? Math.max(0, until - seconds()) : null;
  }
  private async tried(key: string, window: number) {
    const { cache } = web();
    const until = await cache.get(`${key}:timer`);
    if (until === null) await cache.put(`${key}:timer`, seconds() + window, window);
    await cache.put(key, (until === null ? 0 : (await cache.get(key)) ?? 0) + 1, until === null ? window : Math.max(1, until - seconds()));
  }
  private async clear(...keys: string[]) { await web().cache.forget(...keys.flatMap((key) => [key, `${key}:timer`])); }
  private wrong = (errors: Record<string, string[]>, status = 422) => this.web.json({ errors }, status);
  private async answer(account: Account, status: number) {
    const { api } = this.env;
    const { secret, renewal, minutes } = await this.tokens.give(account);
    const told = !api.httpOnly || api.inJson || (api.machines && web().req.get('x-api-client')?.toLowerCase() === 'machine');
    if (api.httpOnly) this.web.tokenCookie(secret, minutes);
    return this.web.json({ ...(await this.tokens.profile(account)), ...(told && { accessToken: secret, ...(renewal && { refreshToken: renewal, expires_in: minutes * 60, token_type: 'Bearer' }) }) }, status);
  }
  private seen = (id: bigint) => context().db.users.updateMany({ where: { id }, data: { last_activity_at: this.now(), updated_at: this.now() } });

  @Post('login') @Open()
  async login(@Res() _res: Response) {
    const { slowLogin } = this.env.api;
    this.slow('login', slowLogin ? 10 : 2000);
    const body = formBody();
    const email = text(body.email).trim().toLowerCase();
    const errors = await wrongFields({ email: email || null, password: body.password }, { email: required(emailShape, string(255)), password: required(string(255)) });
    if (Object.keys(errors).length) return this.wrong(errors);
    const [byIp, byEmail] = [`login.ip.${web().ip}`, `login.email.${email}`];
    const locked = await this.signIn.assertNotLocked(email).then(() => null, (error: unknown) => { if (error instanceof ValidationError) return ['email', (error.getResponse() as { errors: Record<string, string[]> }).errors] as const; throw error; });
    if (locked) return this.wrong(locked[1], 429);
    if (slowLogin) for (const [key, most] of [[byIp, 5], [byEmail, 10]] as const) { const wait = await this.waiting(key, most); if (wait !== null) return this.wrong({ email: [LATER(wait)] }, 429); }
    const { db } = context();
    const row = await db.users.findFirst({ where: { email: { equals: email.replace(/[\\%_]/g, '\\$&'), mode: 'insensitive' }, deleted_at: null }, select: { id: true, password: true, two_factor_secret: true, two_factor_confirmed_at: true } });
    const right = await compare(String(body.password), (row?.password ?? NOBODY).replace(/^\$2y\$/, '$2b$'));
    if (!row || !right) {
      await this.tried(byIp, 900); await this.tried(byEmail, 600); await this.signIn.recordFailure(email);
      return this.wrong({ email: ['البريد الإلكتروني أو كلمة المرور غير صحيحة'] }, 400);
    }
    const account = await this.users.find(row.id);
    if (!account?.active) { await this.tried(byIp, 900); return this.wrong({ email: ['تعذّر تسجيل الدخول. يرجى الاتصال بالدعم.'] }, 400); }
    await this.signIn.unlock(email);
    if (row.two_factor_secret && row.two_factor_confirmed_at) {
      const challenge = randomText(64);
      await web().cache.put(`api_login_2fa:${challenge}`, { user_id: Number(row.id) }, 300);
      return this.web.json({ two_factor_required: true, login_challenge: challenge });
    }
    await this.clear(byIp, byEmail); await this.seen(row.id);
    return this.answer(account, 201);
  }

  @Post('two-factor-challenge') @Open()
  async challenge(@Res() _res: Response) {
    this.slow('two-factor', 30);
    const body = formBody();
    const whole: Check = (value, label) => ([...text(value)].length === 64 ? null : `يجب أن يكون طول ${label} 64 حروف.`);
    const errors = await wrongFields(body, { login_challenge: required(string(), whole), code: nullable(string(32)), recovery_code: nullable(string(64)) });
    if (Object.keys(errors).length) return this.wrong(errors);
    if (!text(body.code) && !text(body.recovery_code)) return this.wrong({ code: ['رمز التحقق أو رمز الاسترداد مطلوب.'] });
    const { cache, ip } = web();
    const tries = `2fa.otp.ip.${ip}`;
    const wait = this.env.api.slowLogin ? await this.waiting(tries, 25) : null;
    if (wait !== null) return this.web.json({ message: `تم تجاوز عدد محاولات التحقق. يرجى المحاولة بعد ${wait} ثانية.` }, 429);
    const key = `api_login_2fa:${text(body.login_challenge)}`;
    const id = (await cache.load(key) as { user_id?: unknown } | null)?.user_id;
    if (typeof id !== 'number' || id <= 0) return this.web.json({ message: 'انتهت صلاحية خطوة التحقق. أعد تسجيل الدخول.' }, 422);
    const secured = await context().db.users.count({ where: { id: BigInt(id), deleted_at: null, two_factor_secret: { not: null }, two_factor_confirmed_at: { not: null } } });
    const account = secured ? await this.users.find(BigInt(id)) : null;
    // Laravel lets in an account closed between the two steps.
    if (!account?.active) return this.web.json({ message: 'طلب غير صالح.' }, 422);
    if (!(await this.signIn.secondStep(account, text(body.code), text(body.code) ? '' : text(body.recovery_code)))) {
      if (this.env.api.slowLogin) await this.tried(tries, 900);
      return this.web.json({ message: 'رمز التحقق غير صحيح.' }, 422);
    }
    await this.clear(tries); await cache.forget(key); await this.seen(account.user.id);
    return this.answer(account, 201);
  }

  @Post('refresh') @Open()
  async refresh(@Res() _res: Response) {
    this.slow('refresh', 30);
    const body = formBody();
    const long: Check = (value, label) => ([...text(value)].length >= 20 ? null : `يجب ألا يقل طول ${label} عن 20 حروف.`);
    const errors = await wrongFields(body, { refresh_token: required(every(string(512), long)) });
    if (Object.keys(errors).length) return this.wrong(errors);
    const { refresh } = this.env.api;
    if (!refresh.on) return this.web.json({ message: 'Refresh tokens are not enabled on this server.' }, 503);
    const row = await this.tokens.renewal(text(body.refresh_token));
    if (row?.revoked_at && refresh.replayRevokes) {
      // Someone else holds a copy of it: every device signs in again.
      await this.tokens.record('refresh_token_replay', row.user_id, null, row.id, { suspicious: true });
      await this.tokens.endAll(row.user_id);
      return this.web.json({ message: 'Refresh token reuse detected. All sessions have been revoked for security.', code: 'refresh_token_replay' }, 401);
    }
    const account = row && (await this.users.find(row.user_id));
    if (!account?.active || !(await this.tokens.spend(row!))) return this.web.json({ message: 'Invalid or expired refresh token.' }, 401);
    return this.answer(account, 200);
  }

  @Post('register') @Open()
  async register(@Res() _res: Response) {
    this.slow('register', 5);
    const { openRegistration } = this.env.api;
    const body = formBody();
    if (!openRegistration && !text(body.invite_token).trim()) return this.web.json({ message: 'Public registration is disabled. A valid invite token is required.', code: 'REGISTRATION_DISABLED' }, 403);
    const email = text(body.email).trim().toLowerCase();
    const { db } = context();
    const free: Check = async (value, label) => ((await db.users.count({ where: { email: text(value) } })) ? `قيمة ${label} مستخدمة من قبل.` : null);
    const long: Check = (value, label) => ([...text(value)].length >= 32 ? null : `يجب ألا يقل طول ${label} عن 32 حروف.`);
    const errors = await wrongFields({ username: body.username, email: email || null, password: body.password, invite_token: body.invite_token }, {
      username: required(string(255)), email: required(emailShape, string(255), free), password: required(strongPassword(body.password, true), string(255)), invite_token: openRegistration ? nullable(string(128)) : required(string(128), long),
    });
    if (Object.keys(errors).length) return this.wrong(errors);
    const secret = (await hash(String(body.password), 12)).replace(/^\$2b\$/, '$2y$');
    const now = this.now();
    const id = await db.$transaction(async (tx) => {
      let tenant: bigint | null = null;
      if (!openRegistration) {
        const invite = await tx.user_invites.findFirst({ where: { token_hash: createHash('sha256').update(text(body.invite_token)).digest('hex'), expires_at: { gt: now }, used_at: null } });
        if (!invite) throw new ValidationError({ invite_token: ['دعوة غير صالحة أو منتهية.'] });
        if (invite.email && invite.email !== email) throw new ValidationError({ email: ['البريد الإلكتروني لا يطابق الدعوة.'] });
        // Of two people with the same link, one gets in.
        const { count } = await tx.user_invites.updateMany({ where: { id: invite.id, used_at: null }, data: { used_at: now, updated_at: now } });
        if (!count) throw new ValidationError({ invite_token: ['دعوة غير صالحة أو منتهية.'] });
        tenant = invite.tenant_id;
      }
      const user = await tx.users.create({ data: { name: text(body.username), email, password: secret, role: 'client', status: 'active', tenant_id: tenant, created_at: now, updated_at: now } });
      const role = await tx.roles.findFirst({ where: { slug: 'client' }, orderBy: { id: 'asc' } });
      if (role) await tx.user_role.create({ data: { user_id: user.id, role_id: role.id, created_at: now, updated_at: now } });
      return user.id;
    });
    return this.answer((await this.users.find(id))!, 201);
  }

  @Post('logout') @RequirePermission(OWN_RULE)
  async logout(@Res() _res: Response) {
    const id = web().api!.tokenId;
    // Signed in by session: there is no token to end. Laravel answers 500.
    if (id !== null) { await this.tokens.record('logout', currentUser().id, id, null, null); await this.tokens.end(id); }
    this.web.tokenCookie(null);
    return this.web.json({ success: true, message: 'تم تسجيل الخروج بنجاح' });
  }
  @Get('user') @RequirePermission(OWN_RULE)
  async user(@Res() _res: Response) { return this.web.json(await this.tokens.profile(web().account!)); }
}

/** The devices signed in with a token: App\Http\Controllers\Api\AuthSessionController. */
@Controller('api/v1/auth/sessions')
@RequirePermission(OWN_RULE)
export class ApiSessionsController {
  constructor(@Inject(ENV) private readonly env: Env, private readonly web: WebService, private readonly tokens: Tokens) {}

  @Get()
  async index(@Res() _res: Response) {
    const current = web().api!.tokenId;
    const rows = await context().db.user_sessions.findMany({ where: { user_id: currentUser().id, personal_access_token_id: { not: null } }, orderBy: [{ last_seen_at: { sort: 'desc', nulls: 'first' } }, { id: 'desc' }], take: 50 });
    const at = (time: Date | null) => time && iso8601(this.env.timezone, time);
    return this.web.json({
      sessions: rows.map((row) => ({
        id: row.id, personal_access_token_id: row.personal_access_token_id, device_info: row.device_info, ip_address: row.ip_address, user_agent: row.user_agent && row.user_agent.length > 180 ? `${row.user_agent.slice(0, 180)}…` : row.user_agent,
        last_seen_at: at(row.last_seen_at), expires_at: at(row.expires_at), created_at: at(row.created_at), is_current: row.personal_access_token_id === current,
      })),
      current_personal_access_token_id: current,
    });
  }
  @Delete(':id')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await context().db.user_sessions.findUnique({ where: { id: BigInt(id) } });
    if (!row) throw new ApiError(404, '');
    if (row.user_id !== currentUser().id) throw new ApiError(403, 'Forbidden.');
    if (row.personal_access_token_id === null) return this.web.json({ message: 'Session not found.' }, 404);
    await this.tokens.record('session_revoked_remote', row.user_id, row.personal_access_token_id, null, { user_session_id: Number(row.id) });
    await this.tokens.end(row.personal_access_token_id);
    return this.web.json({ success: true, message: 'تم إنهاء الجلسة.', revoked_current: row.personal_access_token_id === web().api!.tokenId });
  }
}
