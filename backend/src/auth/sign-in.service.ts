import { createHash } from 'node:crypto';
import { Inject, Injectable } from '@nestjs/common';
import { compare } from 'bcrypt';
import { ActivityService } from '../common/activity.service';
import { context, web } from '../common/context';
import { ValidationError } from '../common/errors';
import { ENV, Env } from '../config/env';
import { randomText } from '../laravel/crypt';
import { AccountDisabled, RedirectTo } from '../web/web-errors';
import { SIGNED_IN, WebService } from '../web/web.service';
import { matchTotp } from './totp';
import { Account, UsersService } from './users.service';

/** Compared against when the email is unknown, so the answer takes the same time. */
export const NOBODY = '$2b$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
const DAY = 86_400;

/** Clients without an email sign in by phone, stored in one form: ClientsImport::phone(). */
export function normalizeLogin(login: string): string {
  const text = login.trim().toLowerCase();
  if (text.includes('@')) return text;
  const latin = text.replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x660));
  const digits = latin.replace(/\D/g, '').replace(/^00/, '');
  if (digits.length < 7 || digits.length > 15) return text;
  if (/^201\d{9}$/.test(digits)) return `0${digits.slice(2)}`;
  if (/^(\+|00)/.test(latin)) return `+${digits}`;
  if (digits.startsWith('0')) return digits;
  return digits.length >= 11 ? `+${digits}` : `0${digits}`;
}

const lockKeys = (email: string) => ({
  attempts: `login.lockout.attempts:${email}`, locked: `login.lockout.locked:${email}`, until: `login.lockout.until:${email}`, count: `login.lockout.count:${email}`,
});
export const newRecoveryCode = () => `${randomText(10)}-${randomText(10)}`;
const loginError = (message: string) => new ValidationError({ email: [message] });

@Injectable()
export class SignInService {
  constructor(
    @Inject(ENV) private readonly env: Env, private readonly users: UsersService, private readonly web: WebService, private readonly activity: ActivityService,
  ) {}

  /** The account behind an email and password. Every refusal reads the same, except a lock and a closed account. */
  async check(login: string, password: string, honeypot: string): Promise<Account> {
    const { db } = context();
    const email = normalizeLogin(login);
    if (honeypot.trim() || !email) return this.refuse(login);
    await this.assertNotLocked(email);

    const row = await db.users.findFirst({ where: { email, deleted_at: null }, select: { id: true, password: true } });
    const right = await compare(password, (row?.password ?? NOBODY).replace(/^\$2y\$/, '$2b$'));
    if (!row || !right) {
      await this.recordFailure(email);
      return this.refuse(login);
    }
    const account = await this.users.find(row.id);
    if (!account?.active) throw loginError('تعذّر تسجيل الدخول. يرجى الاتصال بالدعم.');
    await this.unlock(email);
    return account;
  }

  async unlock(email: string) { await web().cache.forget(...Object.values(lockKeys(email))); }

  private async refuse(login: string): Promise<never> {
    const email = login.toLowerCase();
    const user = await context().db.users.findFirst({ where: { email, deleted_at: null }, select: { id: true } });
    await this.activity.audit({ type: 'auth', id: 0, action: 'login_failed', after: { email }, description: 'فشل تسجيل الدخول', userId: null });
    await this.activity.security('login_failed', user?.id ?? null, null, { email });
    throw loginError('بيانات الدخول أو كلمة المرور غير صحيحة.');
  }

  async assertNotLocked(email: string) {
    if (!this.env.web!.lockout.enabled) return;
    const keys = lockKeys(email);
    if ((await web().cache.get(keys.locked)) === null) return;
    const until = (await web().cache.get(keys.until)) ?? 0;
    throw loginError(`تم تجاوز عدد محاولات تسجيل الدخول. يرجى المحاولة بعد ${Math.max(1, until - Math.floor(Date.now() / 1000))} ثانية.`);
  }

  async recordFailure(email: string) {
    const { enabled, maxAttempts, windowSeconds, lockSeconds } = this.env.web!.lockout;
    if (!enabled) return;
    const { cache } = web();
    const keys = lockKeys(email);
    const attempts = ((await cache.get(keys.attempts)) ?? 0) + 1;
    await cache.put(keys.attempts, attempts, windowSeconds);
    if (attempts < maxAttempts) return;

    const count = (await cache.get(keys.count)) ?? 0;
    const seconds = Math.max(30, lockSeconds[Math.min(count, lockSeconds.length - 1)] ?? 60);
    await cache.put(keys.locked, true, seconds);
    await cache.put(keys.until, Math.floor(Date.now() / 1000) + seconds, seconds);
    await cache.put(keys.count, count + 1, DAY);
    await cache.forget(keys.attempts);
    await this.activity.lockout({ email, lock_seconds: seconds, lockout_count: count + 1 });
  }

  /** Asks for the second step when the account has one. */
  async start(account: Account, remember: boolean): Promise<'signed-in' | 'two-factor'> {
    const secured = await context().db.users.count({ where: { id: account.user.id, two_factor_secret: { not: null }, two_factor_confirmed_at: { not: null } } });
    if (secured) {
      web().session.put('login', { id: Number(account.user.id), remember });
      return 'two-factor';
    }
    await this.enter(account, remember);
    return 'signed-in';
  }

  async enter(account: Account, remember = false) {
    const request = web();
    const { db } = context();
    request.session.put(SIGNED_IN, Number(account.user.id));
    await request.session.regenerate();
    if (remember) {
      const token = account.rememberToken ?? randomText(60);
      if (!account.rememberToken) await db.users.update({ where: { id: account.user.id }, data: { remember_token: token } });
      this.web.rememberCookie(account, token);
    }
    const { id, facts } = account.user;
    await this.activity.audit({ type: 'auth', id: 0, action: 'login', after: { email: facts.email, user_id: Number(id) }, description: 'تسجيل دخول ناجح', userId: id });
    await this.activity.security('login', id, request.session.id);
    await this.activity.sessionStarted(id, request.session.id, this.env.web!.lifetimeMinutes);
    request.account = account;
    context().user = account.user;
  }

  /** The account that passed the password step, or null when there is none waiting. */
  async challenged(): Promise<Account | null> {
    const id = web().session.number('login.id');
    return id === null ? null : this.users.find(BigInt(id));
  }

  /** The code of the phone's app. One code opens the door once. */
  async rightCode(stored: string, code: string) {
    const { cache } = web();
    const secret = this.web.encrypter.decryptValue(stored);
    const key = `fortify.2fa_codes.${createHash('md5').update(code).digest('hex')}`;
    const step = typeof secret === 'string' ? matchTotp(secret, code, await cache.get(key)) : null;
    // A code from the next step stays valid for 90 seconds.
    if (step !== null) await cache.put(key, step, 90);
    return step !== null;
  }

  async secondStep({ user }: Account, code: string, recoveryCode: string): Promise<boolean> {
    const { db } = context();
    const row = await db.users.findUniqueOrThrow({ where: { id: user.id }, select: { two_factor_secret: true, two_factor_recovery_codes: true } });
    let passed = false;
    if (recoveryCode) {
      const stored = row.two_factor_recovery_codes;
      const list = stored && this.web.encrypter.decryptValue(stored);
      const codes = typeof list === 'string' ? (JSON.parse(list) as string[]) : [];
      if (stored && codes.includes(recoveryCode)) {
        const next = codes.map((c) => (c === recoveryCode ? newRecoveryCode() : c));
        // Matching the old value lets only one of two simultaneous tries use the code.
        const { count } = await db.users.updateMany({ where: { id: user.id, two_factor_recovery_codes: stored }, data: { two_factor_recovery_codes: this.web.encrypter.encryptValue(JSON.stringify(next)) } });
        passed = count === 1;
      }
    } else if (code && row.two_factor_secret) {
      passed = await this.rightCode(row.two_factor_secret, code);
    }
    return passed;
  }
  async verify(account: Account, code: string, recoveryCode: string): Promise<void> {
    const { session } = web();
    if (!(await this.secondStep(account, code, recoveryCode))) {
      throw recoveryCode
        ? new ValidationError({ recovery_code: ['The provided two factor recovery code was invalid.'] })
        : new ValidationError({ code: ['The provided two factor authentication code was invalid.'] });
    }
    const remember = session.get('login.remember') === true;
    session.forget('login');
    await this.enter(account, remember);
  }

  async leave(account: Account, meta: Record<string, unknown> | null = null) {
    const { session } = web();
    const { user, rememberToken } = account;
    await this.activity.sessionEnded(session.id);
    if (!meta) await this.activity.audit({ type: 'auth', id: 0, action: 'logout', after: { user_id: Number(user.id) }, description: 'تسجيل خروج', userId: user.id });
    await this.activity.security('logout', user.id, session.id, meta);
    // Other devices that chose "remember me" must sign in again, as in Laravel.
    if (rememberToken) await context().db.users.update({ where: { id: user.id }, data: { remember_token: randomText(60) } });
    this.web.forgetRememberCookie();
    await session.invalidate();
    web().account = null;
    context().user = undefined;
  }

  /** An account closed while its owner was signed in. */
  async expel(account: Account): Promise<never> {
    const { res, origin, inertia, expectsJson } = web();
    await this.leave(account, { reason: 'account_disabled' });
    if (!inertia && !expectsJson) throw new RedirectTo('/login', { error: 'تم تعطيل حسابك. يرجى التواصل مع المسؤول.' });
    res.set('X-Inertia-Location', `${origin}/login?disabled=1`);
    throw new AccountDisabled();
  }
}
