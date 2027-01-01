import { createHash, createHmac, randomBytes, timingSafeEqual } from 'node:crypto';
import { HttpException, Inject, Injectable, Logger } from '@nestjs/common';
import type { Plain } from '../laravel/php';
import type { Request, Response } from 'express';
import { Account, UsersService } from '../auth/users.service';
import { context, PanelAdmin, RequestContext, runInContext, web } from '../common/context';
import { formatDates, plainRows } from '../common/dates';
import { ApiError, NOT_FOUND_MESSAGE, ValidationError } from '../common/errors';
import { ENV, Env, WebEnv } from '../config/env';
import { Crypt } from '../laravel/crypt';
import { UnsupportedPhp } from '../laravel/php';
import { Stores } from '../laravel/stores';
import { Databases } from '../prisma/databases';
import { SharedProps } from './shared-props';
import { Session } from './session';
import { PageObject, ShellService } from './shell';
import { AccountDisabled, Denied, NotFound, NotSignedIn, PageExpired, RedirectTo, Refused, TooManyRequests } from './web-errors';

const GUARD = createHash('sha1').update('Illuminate\\Auth\\SessionGuard').digest('hex');
export const SIGNED_IN = `login_web_${GUARD}`;
const REMEMBER = `remember_web_${GUARD}`;
/** The operator's panel keeps its own sign-in, beside that of a company's account. */
const PANEL_SIGNED_IN = `login_platform_${GUARD}`;
const PANEL_REMEMBER = `remember_platform_${GUARD}`;
/** Laravel's encrypter puts this name on the cookie although axios knows it as XSRF. */
const CSRF_COOKIE = 'MR-XSRF-TOKEN';
const REMEMBER_MINUTES = 576_000;
const NEVER_STORE = 'max-age=0, must-revalidate, no-cache, no-store, private';

type Props = Record<string, unknown>;
const same = (a: string, b: string) => a.length === b.length && timingSafeEqual(Buffer.from(a), Buffer.from(b));
const readCookies = (header: string | undefined) => new Map((header ?? '').split(';').flatMap((part): [string, string][] => {
  const at = part.indexOf('=');
  if (at < 0) return [];
  const value = part.slice(at + 1).trim();
  try { return [[part.slice(0, at).trim(), decodeURIComponent(value)]]; } catch { return []; }
}));

export const NO_CSRF = 'no-csrf';
export const SCREEN = 'screen';
/** Marks a controller that answers screens. "guest" sends signed-in visitors home, "signed-in" needs an account, "any" takes both, "public" too, except for a closed account. "panel" and "panel-guest" are the operator's own. */
export type Access = 'guest' | 'signed-in' | 'any' | 'public' | 'panel' | 'panel-guest';

/** Opens Laravel's session for a screen and answers the way its web routes do: pages, redirects and errors. */
@Injectable()
export class WebService {
  private readonly log = new Logger('Web');
  private readonly crypt: Crypt | null;

  constructor(
    @Inject(ENV) private readonly env: Env, private readonly stores: Stores, private readonly users: UsersService,
    private readonly shell: ShellService, private readonly shared: SharedProps, private readonly databases: Databases,
  ) {
    this.crypt = env.web && new Crypt(env.web.keys);
    if (!env.web) this.log.warn('APP_KEY is not set: every screen is left to Laravel');
  }

  private get settings(): WebEnv { return this.env.web!; }
  get encrypter(): Crypt { return this.crypt!; }

  /** Reads the session without changing anything. null means Laravel must answer this request. */
  async open(base: RequestContext, req: Request, res: Response): Promise<RequestContext | null> {
    if (!this.crypt) return null;
    const cookies = readCookies(req.headers.cookie);
    const cookie = (name: string) => (cookies.has(name) ? this.crypt!.decryptCookie(name, cookies.get(name)!) : null);

    let session: Session;
    try {
      session = await Session.open(this.stores.sessions(base.company), cookie(this.settings.cookie.name));
    } catch (error) {
      if (error instanceof UnsupportedPhp) return null;
      throw error;
    }
    const found = base.panel ? null : await runInContext(base, () => this.signedIn(session, cookie(REMEMBER)));
    if (base.panel) base = { ...base, panel: await this.operator(session, cookie(PANEL_REMEMBER)) };

    const accept = (req.get('accept') ?? '').toLowerCase();
    const first = accept.split(',')[0]!;
    const wantsJson = first.includes('/json') || first.includes('+json');
    const ajax = req.get('x-requested-with') === 'XMLHttpRequest';
    return {
      ...base,
      user: found?.account.user,
      web: {
        req, res, session, wantsJson, cache: this.stores.cache(base.company),
        account: found?.account ?? null, remembered: found?.remembered ?? false,
        origin: `${req.protocol}://${req.get('host') ?? ''}`, ip: req.ip ?? '', agent: req.get('user-agent') ?? '',
        inertia: Boolean(req.get('x-inertia')),
        expectsJson: wantsJson || (ajax && (accept === '' || first.trim() === '*/*' || first.trim() === '*')),
        cookies: new Map(),
      },
    };
  }

  /** A call of the API. The browser may hold its token in a cookie that scripts cannot read, or be signed in on our own pages: another site's page does not get to use that. */
  async openApi(base: RequestContext, req: Request, res: Response): Promise<RequestContext | null> {
    if (!this.crypt) return null;
    const from = req.get('origin') ?? req.get('referer') ?? '';
    const { cookie } = this.env.api;
    const kept = readCookies(req.headers.cookie).get(cookie.name);
    const token = /^Bearer (\S+)$/i.exec(req.get('authorization') ?? '')?.[1] ?? (kept ? this.crypt.decryptCookie(cookie.name, kept) : null);
    if (!token && URL.canParse(from) && new URL(from).host === req.get('host')) {
      const opened = await this.open(base, req, res);
      return opened && { ...base, web: { ...opened.web!, inertia: false, wantsJson: true, expectsJson: true, api: { token: null, tokenId: null } } };
    }
    return { ...base, web: {
      req, res, session: await Session.open({ read: () => Promise.resolve(null), write: () => Promise.resolve(), destroy: () => Promise.resolve() }, null), cache: this.stores.cache(base.company), account: null, remembered: false,
      origin: `${req.protocol}://${req.get('host') ?? ''}`, ip: req.ip ?? '', agent: req.get('user-agent') ?? '', inertia: false, wantsJson: true, expectsJson: true, cookies: new Map(), api: { token, tokenId: null },
    } };
  }
  /** Gives the browser its token, or takes it back. */
  tokenCookie(token: string | null, minutes = 0) {
    const { res, req } = web();
    const { name, path, sameSite } = this.env.api.cookie;
    const options = { path, httpOnly: true, secure: req.secure, sameSite };
    if (token === null) res.cookie(name, '', { ...options, maxAge: 0 });
    else res.cookie(name, this.encrypter.encryptCookie(name, token), { ...options, maxAge: minutes * 60_000 });
  }

  private async signedIn(session: Session, remember: string | null): Promise<{ account: Account; remembered: boolean } | null> {
    const id = session.number(SIGNED_IN);
    if (id !== null) {
      const account = await this.users.find(BigInt(id));
      if (account) return { account, remembered: false };
    }
    const [userId, token] = remember?.split('|') ?? [];
    if (!userId || !token || !/^\d{1,18}$/.test(userId)) return null;
    const account = await this.users.find(BigInt(userId));
    return account?.rememberToken && same(account.rememberToken, token) ? { account, remembered: true } : null;
  }

  private rememberedAs = (id: bigint, password: string, token: string) => `${id}|${token}|${createHmac('sha256', this.settings.appKey).update(password).digest('hex')}`;
  rememberCookie({ user, password }: Account, token: string) { web().cookies.set(REMEMBER, this.rememberedAs(user.id, password, token)); }

  private async operator(session: Session, remember: string | null): Promise<NonNullable<RequestContext['panel']>> {
    const [userId, token] = remember?.split('|') ?? []; const kept = session.number(PANEL_SIGNED_IN);
    const find = async (id: bigint) => (await this.databases.registry().$queryRaw<PanelAdmin[]>`select id, name, email, password, must_change_password, remember_token from platform_admins where id = ${id}`)[0] ?? null;
    const admin = kept === null ? null : await find(BigInt(kept));
    if (admin || !token || !/^\d{1,18}$/.test(userId!)) return { admin, remembered: false };
    const known = await find(BigInt(userId!));
    return known?.remember_token && same(known.remember_token, token) ? { admin: known, remembered: true } : { admin: null, remembered: false };
  }
  /** Signs an operator in, or out with null. A new id and token each time. */
  async enterPanel(admin: PanelAdmin | null, remember?: string) {
    const { session, cookies, req } = web();
    if (admin) { session.put(PANEL_SIGNED_IN, Number(admin.id)); await session.regenerate(); } else await session.invalidate();
    if (admin && remember) cookies.set(PANEL_REMEMBER, this.rememberedAs(admin.id, admin.password, remember));
    if (!admin && readCookies(req.headers.cookie).has(PANEL_REMEMBER)) cookies.set(PANEL_REMEMBER, null);
  }

  forgetRememberCookie() {
    if (readCookies(web().req.headers.cookie).has(REMEMBER)) web().cookies.set(REMEMBER, null);
  }

  /** A form sent from another site has the visitor's cookies but cannot know the token. */
  checkCsrf() {
    const { req, session } = web();
    const body = (req.body ?? {}) as Record<string, unknown>;
    let token = typeof body._token === 'string' ? body._token : req.get('x-csrf-token');
    const encrypted = req.get('x-xsrf-token');
    if (!token && encrypted) token = this.encrypter.decryptCookie(CSRF_COOKIE, encrypted) ?? undefined;
    if (!token || !same(token, session.token)) throw new PageExpired();
  }

  async page(component: string, props: Props, status = 200, bare = false): Promise<void> {
    const { req, res, inertia, session } = web();
    const shell = await this.shell.current();
    const url = `/${req.originalUrl.replace(/^\/+/, '')}`;
    if (!bare && this.outdated(shell.page.version)) return this.reload();

    const all: Props = { ...(bare ? {} : await this.shared.build()), ...props };
    const names = this.wanted(component, Object.keys(all));
    const values = await Promise.all(names.map(async (name) => {
      const value = all[name];
      return [name, typeof value === 'function' ? await (value as () => unknown)() : value] as const;
    }));
    const page: PageObject & Props = { component, props: plainRows(this.env.timezone, Object.fromEntries(values)) as Props, url, version: shell.page.version, clearHistory: false, encryptHistory: false };
    if (inertia) {
      const { errors } = page.props;
      if (errors && Object.keys(errors).length === 0) page.props.errors = [];
      res.set('X-Inertia', 'true');
      return this.finish(status, 'application/json', JSON.stringify(formatDates(this.env.timezone, page, true)));
    }
    const nonce = randomBytes(16).toString('base64');
    const { html, csp } = this.shell.render(shell, page, nonce, session.token);
    return this.finish(status, 'text/html; charset=utf-8', html, csp);
  }

  /** A partial reload names the props it wants; validation errors always go with them. */
  private wanted(component: string, names: string[]) {
    const { req } = web();
    if (req.get('x-inertia-partial-component') !== component) return names;
    const list = (header: string) => (req.get(header) ?? '').split(',').map((name) => name.trim().split('.')[0]!).filter(Boolean);
    const [only, except] = [list('x-inertia-partial-data'), list('x-inertia-partial-except')];
    return names.filter((name) => name === 'errors' || ((!only.length || only.includes(name)) && !except.includes(name)));
  }

  private outdated(version: string) {
    const { req, inertia } = web();
    return inertia && req.method === 'GET' && (req.get('x-inertia-version') ?? '') !== version;
  }

  /** The browser holds scripts from before the last release: make it load the page afresh. */
  private async reload() {
    const { res, origin, req, session } = web();
    session.reflash();
    res.set('X-Inertia-Location', origin + req.originalUrl);
    return this.finish(409, 'text/html; charset=utf-8', '');
  }

  async redirect(path: string, flash: Record<string, Plain> = {}, status = 302): Promise<void> {
    const { req, res, session, inertia, origin } = web();
    for (const [name, text] of Object.entries(flash)) session.flash(name, text);
    if (inertia && this.outdated((await this.shell.current()).page.version)) return this.reload();
    res.set('Location', path.startsWith('/') ? origin + path : path);
    // After PUT or DELETE the browser would repeat the method on the new page.
    return this.finish(inertia && ['PUT', 'PATCH', 'DELETE'].includes(req.method) ? 303 : status, 'text/html; charset=utf-8', '');
  }

  /** To the page the visitor came from, but never to another site. */
  back(flash: Record<string, Plain> = {}, status = 302): Promise<void> {
    return this.redirect(this.previous() ?? '/', flash, status);
  }
  previous() {
    const { req, session, origin } = web();
    return [req.get('referer'), session.string('_previous.url')].find((url) => url && URL.canParse(url) && new URL(url).origin === origin);
  }

  backWithErrors(errors: Record<string, string[]>, bag?: string): Promise<void> {
    web().session.flashErrors(errors, bag);
    return this.back();
  }

  json(body: unknown, status = 200, headers: Record<string, string> = {}): Promise<void> {
    if (status === 204) return this.finish(204, null, '');
    return this.finish(status, 'application/json', JSON.stringify(formatDates(this.env.timezone, plainRows(this.env.timezone, body), web().inertia)), undefined, headers);
  }

  /** A page made to be printed. `?autoprint=1` opens the printer at once; buttons marked data-print and data-close do as they say. */
  async printed(body: string): Promise<void> {
    const shell = await this.shell.current(); const nonce = randomBytes(16).toString('base64');
    const script = `<script nonce="${nonce}">addEventListener('load', () => { if (new URLSearchParams(location.search).get('autoprint') === '1') print(); });
document.addEventListener('click', ({ target }) => { if (target.closest('[data-print]')) print(); else if (target.closest('[data-close]')) close(); });</script>`;
    const end = body.lastIndexOf('</body>');
    return this.finish(200, 'text/html; charset=utf-8', body.slice(0, end) + script + body.slice(end), (shell.headers['content-security-policy'] ?? '').replaceAll(shell.nonce, nonce));
  }
  /** A file for search engines, or a page without the layout. */
  file = (type: string, body: string, status = 200) => this.finish(status, type, body);
  /** A file to open in the browser, or to save under the given name. */
  download(name: string, type: string, body: Buffer, { inline = false, headers = {} }: { inline?: boolean; headers?: Record<string, string> } = {}) {
    const plain = name.replace(/[^\w.-]+/g, '_').replace(/^_+|_+$/g, '') || 'file';
    const encoded = encodeURIComponent(name).replace(/['()*!]/g, (c) => `%${c.charCodeAt(0).toString(16).toUpperCase()}`);
    return this.finish(200, type, body, undefined, { 'Content-Disposition': `${inline ? 'inline' : 'attachment'}; filename=${plain}${plain === name ? '' : `; filename*=utf-8''${encoded}`}`, 'Content-Length': String(body.length), ...headers });
  }

  private async finish(status: number, type: string | null, body: string | Buffer, csp?: string, own: Record<string, string> = {}): Promise<void> {
    const { req, res, session, account, origin, cookies, keepFor, api } = web();
    // Apps, and whoever watches the system, are answered also while the page's layout cannot be read.
    const shell: { headers: Record<string, string> } = await this.shell.current().catch((error: unknown) => { if (api) return { headers: {} }; throw error; });
    for (const [name, value] of Object.entries(shell.headers)) res.set(name, value);
    if (csp) res.set('Content-Security-Policy', csp);
    // Redirects and data carry no script, so the layout's old nonce must not look valid for them.
    else res.set('Content-Security-Policy', (shell.headers['content-security-policy'] ?? '').replace(/'nonce-[^']*' ?/g, ''));
    if (api) {
      res.status(status).set({ 'Cache-Control': 'no-cache, private', ...own });
      if (type) res.setHeader('Content-Type', type);
      res.end(body);
      return;
    }
    res.set('Vary', 'X-Inertia');
    res.set('Cache-Control', account && (status === 204 || type?.startsWith('text/html')) ? NEVER_STORE : (status === 200 && !(account && type === 'application/json') && keepFor) || 'no-cache, private');

    if (req.method === 'GET' && req.get('x-requested-with') !== 'XMLHttpRequest' && !/prefetch/i.test(`${req.get('purpose')} ${req.get('sec-purpose')}`)) {
      session.put('_previous.url', origin + req.originalUrl);
    }
    await session.save();

    const { domain, secure } = this.settings.cookie;
    const options = { path: '/', domain: context().company ? undefined : domain, secure, sameSite: 'lax' as const };
    const maxAge = this.settings.lifetimeMinutes * 60_000;
    res.cookie(CSRF_COOKIE, this.encrypter.encryptCookie(CSRF_COOKIE, session.token), { ...options, maxAge });
    res.cookie(this.settings.cookie.name, this.encrypter.encryptCookie(this.settings.cookie.name, session.id), { ...options, maxAge, httpOnly: true });
    for (const [name, value] of cookies) {
      if (value === null) res.clearCookie(name, { ...options, httpOnly: true });
      else res.cookie(name, this.encrypter.encryptCookie(name, value), { ...options, maxAge: REMEMBER_MINUTES * 60_000, httpOnly: true });
    }
    res.status(status);
    res.set(own);
    if (type) res.setHeader('Content-Type', type);
    res.end(body);
  }

  /** Same answers as the exception handler in bootstrap/app.php. */
  async fail(error: unknown): Promise<void> {
    const { req, res, inertia, wantsJson, expectsJson, account, session, origin } = web();
    const screen = (props: Props, status: number, bare = false) => this.page('errors/UnifiedErrorPage', { ...props, statusCode: status }, status, bare);

    if (web().api && error instanceof ApiError && error.getStatus() !== 404) return this.json(error.getResponse(), error.getStatus());
    if (error instanceof RedirectTo) return this.redirect(error.path, error.flash);
    if (error instanceof AccountDisabled) return this.json({ message: 'تم تعطيل حسابك. يرجى التواصل مع المسؤول.', logout: true }, 403);
    if (error instanceof ValidationError) {
      const body = error.getResponse() as { errors: Record<string, string[]> };
      return expectsJson ? this.json(body, 422) : this.backWithErrors(body.errors, error.bag);
    }
    if (error instanceof PageExpired) {
      return expectsJson
        ? this.json({ message: 'انتهت صلاحية الطلب. يرجى تحديث الصفحة والمحاولة مرة أخرى.' }, 419)
        : this.back({ error: 'انتهت صلاحية الصفحة. يرجى تحديث الصفحة والمحاولة مرة أخرى.' }, 303);
    }
    if (error instanceof NotSignedIn) {
      if (!expectsJson && req.method === 'GET') session.put('url.intended', origin + req.originalUrl);
      if (inertia) return screen({ type: 'unauthorized', message: 'انتهت جلستك أو تحتاج لتسجيل الدخول.' }, 401, true);
      return expectsJson ? this.json({ message: 'Unauthenticated.' }, 401) : this.redirect('/login');
    }
    if (error instanceof Refused) {
      if (expectsJson) return this.json({ message: error.message }, 403);
      // Only a reason in the visitor's language is shown.
      const reason = /\p{Script=Arabic}/u.test(error.message) ? error.message : '';
      if (inertia && req.method !== 'GET') return this.back({ error: reason || 'ليس لديك صلاحية تنفيذ هذا الإجراء.' }, 303);
      return screen({ type: 'permission_denied', ...(reason && { message: reason }) }, 403, error.early);
    }
    if (error instanceof Denied) {
      if (inertia) return screen({ type: 'permission_denied' }, 403);
      return expectsJson ? this.json({ message: 'عذراً، ليس لديك الصلاحية للوصول.' }, 403) : this.redirect(`/unauthorized?intended=${encodeURIComponent(req.originalUrl)}`);
    }
    if (error instanceof NotFound || (error instanceof HttpException && error.getStatus() === 404)) {
      const message = error instanceof NotFound && error.message ? error.message : NOT_FOUND_MESSAGE;
      if (expectsJson && !inertia) return this.json({ message }, 404);
      return screen({ type: 'resource_not_found', message }, 404, !(error instanceof NotFound && error.message));
    }
    if (error instanceof TooManyRequests) {
      res.set({ 'Retry-After': '60', 'X-RateLimit-Limit': String(error.limit), 'X-RateLimit-Remaining': '0' });
      if (wantsJson || (inertia && error.reason)) return this.json({ message: error.message }, 429);
      return this.finish(429, 'text/html; charset=utf-8', '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>عدد الطلبات كبير</title></head>'
        + '<body style="font-family:system-ui,sans-serif;max-width:560px;margin:2rem auto;padding:1rem"><h1>عدد الطلبات كبير</h1><p>يرجى الانتظار دقيقة ثم <a href="/">إعادة المحاولة</a>.</p></body></html>');
    }

    this.log.error(error instanceof Error ? error.stack : String(error));
    if (req.method === 'POST' && req.path === '/login') return this.redirect('/login');
    if (inertia) return screen({ type: 'server_unavailable', message: 'حدث خطأ في الخادم. يرجى المحاولة لاحقاً.' }, 500);
    if (expectsJson) return this.json({ message: 'Server Error' }, 500);
    if (account && req.method === 'GET') return this.redirect('/dashboard', { error: 'تعذر تنفيذ الطلب حالياً. تم إعادتك إلى لوحة التحكم.' });
    return this.finish(500, 'text/html; charset=utf-8', '<!DOCTYPE html><html dir="rtl" lang="ar"><meta charset="utf-8"><title>خطأ في الخادم</title><h1>حدث خطأ في الخادم</h1><p>عذراً، حدث خطأ غير متوقع. تم تسجيل الخطأ.</p></html>');
  }
}
