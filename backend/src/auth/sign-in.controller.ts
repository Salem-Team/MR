import { Body, Controller, Get, Inject, Post, Res } from '@nestjs/common';
import type { Response } from 'express';
import { ActivityService } from '../common/activity.service';
import { context, web } from '../common/context';
import { Required, Text } from '../common/validation';
import { ENV, Env } from '../config/env';
import { NoCsrf, Screen } from '../web/screen';
import { NotFound, RedirectTo, TooManyRequests } from '../web/web-errors';
import { WebService } from '../web/web.service';
import { RateLimiter } from './rate-limiter';
import { SignInService } from './sign-in.service';

class LoginForm {
  @Required() @Text() email!: string;
  @Required() @Text() password!: string;
}
const TRUE = [true, 1, '1', 'true', 'on', 'yes'];
const text = (value: unknown) => (typeof value === 'string' ? value : '');

/** Nest leaves the answer to us when a handler asks for the response object: WebService writes it after saving the session. */
@Controller()
export class SignInController {
  constructor(
    private readonly web: WebService, private readonly signIn: SignInService, private readonly limiter: RateLimiter, private readonly activity: ActivityService,
    @Inject(ENV) private readonly env: Env,
  ) {}

  /** shortcut: counted per process and apart from Laravel's counter, move to Redis with RateLimiter. The account lock is shared. */
  private limit(key: string, perMinute: number) {
    if (this.limiter.hit(`${key}:${context().company?.slug ?? ''}`, perMinute) < 0) throw new TooManyRequests(perMinute);
  }

  @Get('login') @Screen('guest')
  loginPage(@Res() _res: Response) {
    return this.web.page('Auth/Login', { canResetPassword: true, status: web().session.get('status') });
  }

  @Post('login') @Screen('guest')
  async login(@Res() _res: Response, @Body() form: LoginForm) {
    const { limits } = this.env.web!;
    const { req, ip, wantsJson } = web();
    if (limits.loginPerIp > 0) this.limit(`login-ip:${ip}`, limits.loginPerIp);
    this.limit(`login:${form.email.toLowerCase()}|${ip}`, limits.login);

    const raw = req.body as Record<string, unknown>;
    // The form filter trims every field, and a password may begin or end with a space.
    const account = await this.signIn.check(form.email, text(raw.password), text(raw.website));
    const step = await this.signIn.start(account, TRUE.includes(raw.remember as never));
    if (step === 'signed-in') await this.requestLogged('/login', null, wantsJson ? 200 : 302);
    if (wantsJson) return this.web.json({ two_factor: step === 'two-factor' });
    return step === 'two-factor' ? this.web.redirect('/two-factor-challenge') : this.goHome(account.user.homePath);
  }

  @Get('two-factor-challenge') @Screen('guest')
  async challengePage(@Res() _res: Response) {
    if (!(await this.signIn.challenged())) throw new RedirectTo('/login');
    return this.web.page('Auth/TwoFactorChallenge', {});
  }

  @Post('two-factor-challenge') @Screen('guest')
  async challenge(@Res() _res: Response) {
    const { req, session, wantsJson } = web();
    const account = await this.signIn.challenged();
    if (!account) throw new RedirectTo('/login');
    this.limit(`two-factor:${session.number('login.id')}`, 5);

    const body = (req.body ?? {}) as Record<string, unknown>;
    await this.signIn.verify(account, text(body.code).trim(), text(body.recovery_code).trim());
    await this.requestLogged('/two-factor-challenge', 'two-factor.login.store', wantsJson ? 204 : 302);
    return wantsJson ? this.web.json(null, 204) : this.goHome(account.user.homePath);
  }

  /** The system log lists every change made through the website. Role screens write their own, clearer rows. */
  private requestLogged(path: string, route: string | null, status: number) {
    return this.activity.audit({
      type: 'web_request', id: 0, action: 'http_post', after: { http_method: 'POST', path, route, status }, description: `طلب ويب: ${route ? `${route} (POST)` : `POST ${path}`}`,
    });
  }

  /** To the page that asked for the sign-in, when there was one. */
  private goHome(home: string) {
    const intended = web().session.pull('url.intended');
    return this.web.redirect(typeof intended === 'string' ? intended : home);
  }

  /** An expired session must not block leaving, so no token is asked for. */
  @Post('logout') @Screen('any') @NoCsrf()
  async logout(@Res() _res: Response) {
    const { account } = web();
    if (account) await this.signIn.leave(account);
    return this.web.redirect('/login');
  }

  @Get('logout') @Screen('any')
  logoutPage(@Res() _res: Response) {
    return this.web.redirect('/login');
  }

  @Get('register') @Screen('guest')
  registerPage(@Res() _res: Response) {
    return this.web.redirect('/login');
  }

  @Post('register') @Screen('guest')
  register(@Res() _res: Response): never {
    throw new NotFound('إنشاء الحساب غير متاح.');
  }
}
