import { createHash, timingSafeEqual } from 'node:crypto';
import { CanActivate, ExecutionContext, Inject, Injectable, SetMetadata } from '@nestjs/common';
import { Reflector } from '@nestjs/core';
import type { Request, Response } from 'express';
import { ActivityService } from '../common/activity.service';
import { context, runInContext, web } from '../common/context';
import { wallClockNow } from '../common/dates';
import { ApiError, NOT_FOUND_MESSAGE } from '../common/errors';
import { shown } from '../common/log';
import { ENV, Env } from '../config/env';
import { PUBLIC } from '../health/health.controller';
import { modulePathClosed } from '../tenancy/tenancy';
import type { CurrentUser } from './current-user';
import { changeAsked } from '../web/changes';
import { Denied, NotFound, NotSignedIn, RedirectTo, Refused, TooManyRequests } from '../web/web-errors';
import { Access, NO_CSRF, SCREEN, WebService } from '../web/web.service';
import { RateLimiter } from './rate-limiter';
import { SignInService } from './sign-in.service';
import { UsersService } from './users.service';
import { visitor } from './visitor';

const PERMISSION = 'permission';
/** Every group must be met, by any one permission of the group. */
export type Needs = string[][];
export const meets = (user: Pick<CurrentUser, 'can'>, needs: Needs) => needs.every((group) => group.some((slug) => user.can(slug)));
/** All of these permissions. */
export const RequirePermission = (...slugs: string[]) => SetMetadata(PERMISSION, slugs.filter(Boolean).map((slug) => [slug]) satisfies Needs);
/** Any one of these permissions. */
export const RequireAnyPermission = (...slugs: string[]) => SetMetadata(PERMISSION, [slugs] satisfies Needs);
/** For a screen that decides by itself, because no single permission describes who may open it. */
export const OWN_RULE = '';
/** Someone kept from money may not open these, whatever else they may do. */
const MONEY = /^\/(work\/contracts|finance\/(invoices|payments|treasury|client-claims|subcontractor-claims|progress-claims|suppliers|supplier-invoices|liabilities|cheques|facilities|guarantees|letters-of-credit|bank-instruments|bank-instrument-movements|client-files|government-invoices|estimates))(\/|$)/;
/** All that a client's own account may open: RestrictPortalClient. Any other page is closed to them until it is added here. */
const PORTAL: [string[], RegExp][] = [
  [['GET'], /^\/leads\/\d+(\/(boq(\/export)?|export))?$/], [['GET'], /^\/projects(\/\d+)?$/], [['GET'], /^\/work\/contracts(\/\d+(\/print)?)?$/], [['GET'], /^\/finance\/(invoices(\/\d+)?|reports\/client-statement)$/],
  [['GET', 'POST'], /^\/tickets$/], [['GET'], /^\/tickets\/(create|\d+)$/], [['POST'], /^\/tickets\/\d+\/reply$/], [['GET'], /^\/account\/(settings|security)$/], [['POST'], /^\/logout$/],
  [['GET'], /^\/notifications(\/history)?$/], [['POST'], /^\/notifications\/(read-all|[\w-]+\/read)$/], [['DELETE'], /^\/notifications\/[\w-]+$/],
  [['GET', 'POST'], /^\/(forgot-password|two-factor-challenge|user\/confirm-password)$/], [['GET'], /^\/reset-password\/[^/]+$/], [['POST'], /^\/reset-password$/], [['PUT'], /^\/user\/password$/],
  [['GET', 'POST', 'DELETE'], /^\/user\/(confirmed-password-status|(confirmed-)?two-factor-[\w-]+)$/],
];
const OPENED = 'opened';
/** The HR settings screen opens these pages, so managing the settings gives these permissions on them, and only on them. */
export const OpenedByHrSettings = (...slugs: string[]) => SetMetadata(OPENED, slugs);
/** On the settings of the HR module: to see and save them, and for the links they show. */
export const HR_SETTINGS = ['settings.system.view', 'settings.system.edit', 'hr.departments.view', 'hr.designations.view', 'hr.shifts.view', 'hr.appreciations.view', 'hr.employees.edit', 'hr.salaries.view_all'];

/** Reads the tokens Laravel issues (Sanctum), so one login works on both. Every route needs a permission: a route without one is refused. */
@Injectable()
export class AuthGuard implements CanActivate {
  constructor(
    private readonly reflector: Reflector, private readonly limiter: RateLimiter, private readonly users: UsersService,
    private readonly web: WebService, private readonly signIn: SignInService, private readonly activity: ActivityService, @Inject(ENV) private readonly env: Env,
  ) {}

  async canActivate(execution: ExecutionContext): Promise<boolean> {
    if (this.reflector.getAllAndOverride<boolean | undefined>(PUBLIC, [execution.getHandler(), execution.getClass()])) return true;
    if (context().web && !context().web!.api) return this.screen(execution);
    const req = execution.switchToHttp().getRequest<Request>();
    const res = execution.switchToHttp().getResponse<Response>();
    const store = context();
    if (modulePathClosed(req.path)) throw new ApiError(403, 'هذه الخدمة غير مفعّلة في اشتراككم.');

    const user = await this.authenticate(req);
    if (!user) throw new ApiError(401, 'Unauthenticated.');
    store.user = user;
    const needs = this.reflector.getAllAndOverride<Needs | undefined>(PERMISSION, [execution.getHandler(), execution.getClass()]);
    const own = needs?.length === 0;
    if (user.isPortalClient && !(own && /\/auth\/(user|logout)$/.test(req.path))) throw new ApiError(403, '');
    // Laravel leaves queries unscoped for a user without a tenant; here only a super admin may be in that state.
    if (user.tenantId === null && !user.isSuperAdmin) throw new ApiError(403, 'Unauthorized');

    const left = this.limiter.hit(`${store.company?.slug ?? ''}:${user.id}`);
    res.set({ 'X-RateLimit-Limit': String(this.env.rateLimit), 'X-RateLimit-Remaining': String(Math.max(0, left)) });
    if (left < 0) throw new ApiError(429, 'Too Many Attempts.');

    if (own && store.web) return true;
    if (!needs?.length || !meets(user, needs)) throw /\/crm\//.test(req.path) ? new Denied() : new ApiError(403, 'عذراً، ليس لديك الصلاحية لهذا الإجراء.', { success: false, code: 'UNAUTHORIZED' });
    return true;
  }

  /** Screens sign in with the session cookie, and every refusal is a page or a redirect. */
  private async screen(execution: ExecutionContext): Promise<boolean> {
    const targets = [execution.getHandler(), execution.getClass()];
    const access = this.reflector.getAllAndOverride<Access | undefined>(SCREEN, targets);
    const { req, account, remembered, ip } = web();
    if (!access) throw new Error(`${req.method} ${req.path} is not marked with Screen()`);

    if (account) this.logChange();
    if (!['GET', 'HEAD'].includes(req.method) && !this.reflector.get<boolean>(NO_CSRF, execution.getHandler())) this.web.checkCsrf();
    if (context().panel || access.startsWith('panel')) return this.panel(access);
    if (account && remembered) await this.signIn.enter(account);
    if (access === 'signed-in' && !account) throw new NotSignedIn();
    const { company } = context();
    if (company && req.path === '/' && !company.modules.includes('website')) throw new RedirectTo('/dashboard');
    if (modulePathClosed(req.path)) throw new Refused('هذه الخدمة غير مفعّلة في اشتراككم.', true);
    if ((access === 'signed-in' || access === 'public') && account && !account.active) return this.signIn.expel(account);
    if (!account?.user.isSuperAdmin) {
      const { limits } = this.env.web!;
      const [key, limit] = account ? [`user:${account.user.id}`, limits.user] : req.path === '/login' ? [`login:${ip}`, limits.guestLogin] : [`ip:${ip}`, limits.guest];
      if (this.limiter.hit(`web:${context().company?.slug ?? ''}:${key}`, limit) < 0) throw new TooManyRequests(limit);
    }
    if (account?.user.isPortalClient) this.keepInPortal(account.user);
    if (access === 'public') context().user ??= await visitor();
    if (access === 'guest' && account) throw new RedirectTo(account.user.homePath);

    const needs = this.reflector.getAllAndOverride<Needs | undefined>(PERMISSION, targets);
    if (access === 'signed-in' && !needs) throw new Error(`${req.method} ${req.path} names no permission`);
    const opened = this.reflector.get<string[] | undefined>(OPENED, execution.getHandler());
    // Of the modules' settings, only those of HR.
    if (opened && (req.params.module ?? 'hr') === 'hr' && account?.user.can('hr.settings.manage')) account.user.open(opened);
    if (account?.user.hidesProfiles) this.keepOutOfProfiles(req);
    if (account?.user.isMoneyBlind && MONEY.test(req.path)) throw new Refused('', true);
    // Laravel answers these two rules differently: the second sends a form back with a message.
    if (needs?.length && !(account && meets(account.user, needs))) throw needs.some((group) => group.length > 1) ? new Refused() : new Denied();
    return true;
  }
  /** The system log lists every change asked for through the website, refused ones too, once it is answered. */
  private logChange() {
    const { req, res } = web();
    const asked = changeAsked(req.method, req.path, (req.route as { path: string }).path);
    if (!asked) return;
    const store = context();
    res.once('close', () => {
      const status = res.writableFinished ? res.statusCode : 499;
      // A failure is in the log of errors.
      if (status >= 500) return;
      void runInContext(store, () => this.activity.audit({
        type: 'web_request', id: 0, action: `http_${req.method.toLowerCase()}`, after: { http_method: req.method, path: shown(req.path), route: asked.route, status }, description: asked.description,
      }));
    });
  }
  /** The operator's panel. Its addresses open nowhere else, and nothing of a company opens there. */
  private async panel(access: Access): Promise<boolean> {
    const { panel } = context(); const { req } = web();
    if (!panel || !access.startsWith('panel')) throw new NotFound(NOT_FOUND_MESSAGE);
    if (panel.admin && panel.remembered) await this.web.enterPanel(panel.admin);
    if (access === 'panel-guest') return true;
    if (!panel.admin) throw new RedirectTo('/login');
    if (panel.admin.must_change_password && !/\/(password|logout)$/.test(req.path)) throw new RedirectTo('/password');
    return true;
  }
  private keepInPortal({ clientId }: CurrentUser) {
    const { req, expectsJson } = web();
    if (PORTAL.some(([methods, path]) => methods.includes(req.method) && path.test(req.path))) return;
    if (clientId !== null && req.method === 'GET' && !expectsJson) throw new RedirectTo(`/leads/${clientId}`);
    throw new Refused();
  }
  /** Someone who may not open a client's file works from the technical office's page instead. The BOQ and their own stage stay open to them. */
  private keepOutOfProfiles({ method, path }: Request) {
    if (!/^\/leads(\/|$)/.test(path) || /^\/leads\/\d+\/(boq(\/.*)?|documents|workflow\/(start|complete|note|fields|reassign))$/.test(path)) return;
    const page = /^\/leads(?:\/(\d+))?$/.exec(path); const id = page?.[1];
    if (method !== 'GET' || !page) throw new Refused();
    throw new RedirectTo(id ? `/technical-office/${id}` : '/technical-office');
  }

  private async authenticate(req: Request): Promise<CurrentUser | null> {
    const { db } = context();
    const api = context().web?.api;
    if (api && !api.token) return web().account?.active ? web().account!.user : null;
    const [, id, secret] = /^(\d{1,18})\|(\S+)$/.exec(api ? api.token ?? '' : /^Bearer (\S+)$/i.exec(req.get('authorization') ?? '')?.[1] ?? '') ?? [];
    if (!id || !secret) return null;

    const token = await db.personal_access_tokens.findUnique({ where: { id: BigInt(id) } });
    if (!token || token.tokenable_type !== 'App\\Models\\User') return null;
    const given = Buffer.from(createHash('sha256').update(secret).digest('hex'));
    const stored = Buffer.from(token.token);
    if (given.length !== stored.length || !timingSafeEqual(given, stored)) return null;

    const now = wallClockNow(this.env.timezone);
    if (token.expires_at && token.expires_at <= now) return null;
    if (token.created_at && now.getTime() - token.created_at.getTime() >= this.env.tokenMaxAgeMinutes * 60_000) return null;

    const account = await this.users.find(token.tokenable_id);
    // Laravel's API skips this check, so a token outlives the employee's account there.
    if (!account?.active) return null;

    await db.$transaction([
      db.personal_access_tokens.updateMany({ where: { id: token.id }, data: { last_used_at: now, updated_at: now } }),
      db.user_sessions.updateMany({ where: { personal_access_token_id: token.id }, data: { last_seen_at: now, updated_at: now } }),
    ]);

    if (api) { api.tokenId = token.id; web().account = account; }
    return account.user;
  }
}
