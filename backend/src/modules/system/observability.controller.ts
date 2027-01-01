import { Controller, Get, HttpCode, Inject, Param, Post, Res } from '@nestjs/common';
import { Brain } from '../../jobs/brain.service';
import { SystemAlerts } from '../../common/system-alerts';
import { ai_brain_alerts, observability_error_logs, observability_system_alerts, Prisma } from '@prisma/client';
import { isEmail } from 'class-validator';
import type { Response } from 'express';
import { createHash } from 'node:crypto';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { RateLimiter } from '../../auth/rate-limiter';
import { context, currentUser, web } from '../../common/context';
import { iso8601, wallClockNow } from '../../common/dates';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { between, both, Check, eachOf, integer, list, nullable, parseTime, required, string, text, validForm } from '../../common/fields';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { rowId } from '../../common/validation';
import { ENV, Env } from '../../config/env';
import { randomText } from '../../laravel/crypt';
import { Screen } from '../../web/screen';
import { NotFound, TooManyRequests } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all, Sql } from '../clients/client-scope';
import { asked, flagged, Lookups } from '../inventory/lookups';
import { own } from './logs.controller';

const { sql } = Prisma;
const DAY = 86_400_000;
type Stats = Partial<Record<'count' | 'total_ms' | 'max_ms', number>>;
type Table = 'observability_error_logs' | 'observability_system_alerts' | 'ai_brain_alerts';
const tenth = (value: number) => Math.round(value * 10) / 10;
const cut = (value: string, most: number) => (value.length > most ? `${value.slice(0, most).trimEnd()}...` : value);
/** Messages of browsers and lost connections that say nothing about the system. */
const NOISE = ['offline_queued', 'timeout exceeded', 'resizeobserver', 'script error', 'loading chunk', 'dynamically imported module', 'importing a module script failed'];
const EMPTY = ['', 'undefined', 'null', '[object object]', 'unhandledrejection: undefined'];

/** Errors and warnings of the system itself, and what browsers report. */
@Controller()
@Screen('signed-in')
@RequirePermission('audit_logs.view')
export class ObservabilityController {
  constructor(private readonly web: WebService, private readonly lookups: Lookups, private readonly limiter: RateLimiter, private readonly systemAlerts: SystemAlerts, private readonly brain: Brain, @Inject(ENV) private readonly env: Env) {}
  private now = () => wallClockNow(this.env.timezone);
  private iso = (at: Date | null) => at && iso8601(this.env.timezone, at);
  private people = (ids: (bigint | null)[]) => context().db.users.findMany({ where: { deleted_at: null, id: { in: ids.filter((id) => id !== null) } }, select: { id: true, name: true, email: true } });

  /** The last five minutes, counted by Laravel for the pages it still answers. */
  private async requests() {
    const { rss } = process.memoryUsage();
    const kept = (await web().cache.load('observability:metrics_snapshot')) as { buckets?: Record<string, Record<string, Stats>> } | null;
    const since = new Date(this.now().getTime() - 300_000).toISOString().slice(0, 16).replace(/[T:]/g, '-');
    const totals = new Map<string, Required<Stats>>();
    for (const [minute, routes] of Object.entries(kept?.buckets ?? {})) {
      if (minute <= since) continue;
      for (const [route, stats] of Object.entries(routes)) {
        const sum = totals.get(route) ?? { count: 0, total_ms: 0, max_ms: 0 };
        totals.set(route, { count: sum.count + (stats.count ?? 0), total_ms: sum.total_ms + (stats.total_ms ?? 0), max_ms: Math.max(sum.max_ms, stats.max_ms ?? 0) });
      }
    }
    const requests = [...totals].sort(([, a], [, b]) => b.count - a.count).map(([route, sum]) => [route, { count: sum.count, max_ms: tenth(sum.max_ms), avg_ms: sum.count ? tenth(sum.total_ms / sum.count) : 0 }]);
    return { requests: requests.length ? Object.fromEntries(requests) as object : [], memory: rss, memory_peak: process.resourceUsage().maxRSS * 1024, window_minutes: 5 };
  }

  private async overview() {
    const { db } = context();
    const open = sql`not observability_error_logs.resolved and ${own('observability_error_logs')}`;
    const [[errors], alertCount, recent, alerts, changes, metrics] = await Promise.all([
      db.$queryRaw<{ count: bigint }[]>`select count(*) from observability_error_logs where ${open} and created_at >= ${new Date(this.now().getTime() - 7 * DAY)}`,
      db.observability_system_alerts.count({ where: { acknowledged: false } }),
      db.$queryRaw<observability_error_logs[]>`select * from observability_error_logs where ${open} order by created_at desc, id desc limit 20`,
      db.observability_system_alerts.findMany({ where: { acknowledged: false }, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], take: 10 }),
      db.$queryRaw<{ id: bigint; action: string; model_type: string; description: string | null; user_id: bigint | null; user_name: string | null; created_at: Date | null }[]>`select id, action, model_type, description, user_id, user_name, created_at from audit_logs where ${own('audit_logs')} order by created_at desc, id desc limit 10`,
      this.requests(),
    ]);
    const people = await this.people([...recent, ...changes].map((row) => row.user_id));
    const name = (id: bigint | null) => people.find((person) => person.id === id)?.name ?? null;
    return {
      unresolved_errors_count: errors!.count, unacknowledged_alerts_count: alertCount,
      recent_errors: recent.map(({ id, error_type, severity, message, route, user_id, created_at }) => ({ id, error_type, severity, message: cut(message, 120), route, user_id, user_name: name(user_id), created_at: this.iso(created_at) })),
      recent_alerts: alerts.map(({ id, type, severity, title, message, created_at }) => ({ id, type, severity, title, message, created_at: this.iso(created_at) })),
      recent_activity: changes.map(({ user_id, user_name, created_at, ...row }) => ({ ...row, user_name: name(user_id) ?? user_name, created_at: this.iso(created_at) })),
      request_metrics: metrics, metrics: { memory_bytes: metrics.memory, memory_peak_bytes: metrics.memory_peak },
    };
  }

  @Get('observability')
  async dashboard(@Res() _res: Response) { return this.web.page('pages/apps/observability/Dashboard', await this.overview()); }
  @Get('observability/api/dashboard')
  async data(@Res() _res: Response) { return this.web.json(await this.overview()); }

  private rows = <T>(table: Table, where: Sql, perPage = 20) => this.lookups.page<T>(table, where, sql`created_at desc, id desc`, perPage);

  @Get('observability/errors')
  async errors(@Res() _res: Response) {
    const { req } = web();
    const [severity, resolved, from, to] = ['severity', 'resolved', 'from', 'to'].map(asked) as [string, string, string, string];
    // Words that are not a day limit nothing.
    const [first, last] = [parseTime(from), parseTime(`${to} 23:59:59`)];
    const { rows, total } = await this.rows<observability_error_logs>('observability_error_logs', all(
      own('observability_error_logs'), severity ? sql`severity = ${severity}` : sql`true`, resolved ? sql`resolved = ${flagged(resolved)}` : sql`true`,
      first ? sql`created_at >= ${first}` : sql`true`, last ? sql`created_at <= ${last}` : sql`true`,
    ));
    const people = await this.people(rows.map((row) => row.user_id));
    return this.web.page('pages/apps/observability/Errors', {
      errors: paginate(req, rows.map((row) => ({ ...row, user: people.find(({ id }) => id === row.user_id) ?? null })), total, 20), filters: filtersOf(req, ['severity', 'resolved', 'from', 'to']),
    });
  }
  private async error(id: string) {
    const [row] = await context().db.$queryRaw<observability_error_logs[]>`select * from observability_error_logs where id = ${rowId(id)} and ${own('observability_error_logs')}`;
    if (!row) throw new NotFound();
    return row;
  }
  @Get('observability/errors/:id')
  async one(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.error(id);
    const people = await this.people([row.user_id, row.resolved_by]);
    const person = (who: bigint | null) => people.find((one) => one.id === who) ?? null;
    return this.web.page('pages/apps/observability/ErrorShow', { error: { ...row, user: person(row.user_id), resolved_by_user: person(row.resolved_by) } });
  }
  @Post('observability/errors/:id/resolve')
  async resolve(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.error(id);
    if (row.resolved) return this.web.redirect('/observability/errors', { info: 'الخطأ مسجّل كمحلول مسبقاً.' });
    await context().db.observability_error_logs.update({ where: { id: row.id }, data: { resolved: true, resolved_at: this.now(), resolved_by: currentUser().id, updated_at: this.now() } });
    return this.web.redirect('/observability/errors', { success: 'تم حل الخطأ.' });
  }

  @Get('observability/alerts')
  async alerts(@Res() _res: Response) {
    const { req } = web();
    const seen = asked('acknowledged');
    const { rows, total } = await this.rows<observability_system_alerts>('observability_system_alerts', seen ? sql`acknowledged = ${flagged(seen)}` : sql`true`);
    return this.web.page('pages/apps/observability/Alerts', { alerts: paginate(req, rows, total, 20), filters: filtersOf(req, ['acknowledged']) });
  }
  @Post('observability/alerts/:id/acknowledge')
  async acknowledge(@Res() _res: Response, @Param('id') id: string) {
    const { db } = context();
    const row = await db.observability_system_alerts.findUnique({ where: { id: rowId(id) ?? 0n } });
    if (!row) throw new NotFound();
    if (row.acknowledged) return this.web.back({ info: 'التنبيه مقرّ مسبقاً.' });
    await db.observability_system_alerts.update({ where: { id: row.id }, data: { acknowledged: true, acknowledged_at: this.now(), acknowledged_by: currentUser().id, updated_at: this.now() } });
    return this.web.back({ success: 'تم إقرار التنبيه.' });
  }

  @Get('ai-erp-brain') @RequirePermission('settings.ai_brain.view')
  async brainPage(@Res() _res: Response) { return this.web.page('pages/apps/ai-erp-brain/Index', await this.brain.thoughts()); }
  @Post('ai-erp-brain/run') @RequirePermission('settings.ai_brain.view')
  async think(@Res() _res: Response) { return this.web.redirect('/ai-erp-brain', { success: `تم تشغيل الفحص. عدد التنبيهات الجديدة: ${await this.brain.think(15)}` }); }
  @Get('autonomous-system') @RequirePermission('settings.ai_brain.view')
  async systemPage(@Res() _res: Response) { return this.web.page('pages/apps/autonomous-system/Index', await this.brain.condition()); }
  @Post('autonomous-system/run') @RequirePermission('settings.ai_brain.view')
  async round(@Res() _res: Response) {
    await this.brain.round();
    return this.web.redirect('/autonomous-system', { success: 'تم تشغيل الوكيل. المراقبة والكشف والإصلاح والتوصيات تم تنفيذها.' });
  }

  @Get('ai-erp-brain/alerts') @RequirePermission('settings.ai_brain.view')
  async brainAlerts(@Res() _res: Response) {
    const { req } = web();
    const [category, severity, perPage] = [asked('category'), asked('severity'), perPageOf(req, 25)];
    const { rows, total } = await this.rows<ai_brain_alerts>('ai_brain_alerts', all(
      category ? sql`category = ${category}` : sql`true`, severity ? sql`severity = ${severity}` : sql`true`, flagged(asked('unresolved_only')) ? sql`resolved_at is null` : sql`true`,
    ), perPage);
    const people = await this.people(rows.map((row) => row.resolved_by));
    return this.web.page('pages/apps/ai-erp-brain/Alerts', {
      alerts: paginate(req, rows.map((row) => { const by = people.find(({ id }) => id === row.resolved_by); return { ...row, resolver: by ? { id: by.id, name: by.name } : null }; }), total, perPage), filters: filtersOf(req, ['category', 'severity', 'unresolved_only']),
    });
  }
  @Post('ai-erp-brain/alerts/:id/resolve') @RequirePermission('settings.ai_brain.view')
  async resolveBrain(@Res() _res: Response, @Param('id') id: string) {
    const { count } = await context().db.ai_brain_alerts.updateMany({ where: { id: rowId(id) ?? 0n }, data: { resolved_at: this.now(), resolved_by: currentUser().id, updated_at: this.now() } });
    if (!count) throw new NotFound();
    return this.web.back({ success: 'تم حل التنبيه.' });
  }
  @Post('autonomous-system/alerts/:id/resolve') @RequirePermission('settings.ai_brain.view')
  async resolveSystem(@Res() _res: Response, @Param('id') id: string) {
    const { count } = await context().db.autonomous_system_alerts.updateMany({ where: { id: rowId(id) ?? 0n }, data: { status: 'resolved', resolved_at: this.now(), resolved_by: currentUser().id, updated_at: this.now() } });
    if (!count) throw new NotFound(NOT_FOUND_MESSAGE);
    return this.web.back({ success: 'تم حل التنبيه.' });
  }

  private limit(name: string, most: number) { if (this.limiter.hit(`${name}:${context().company?.slug ?? ''}:${currentUser().id}`, most) < 0) throw new TooManyRequests(most); }
  private get url() { const { origin, req } = web(); return origin + req.originalUrl; }
  private measured = (category: string, name: string, meta: Prisma.InputJsonObject) => {
    const now = this.now();
    return context().db.autonomous_system_metrics.create({ data: { category, name, value: 1, meta: { ...meta, url: this.url, user_id: Number(currentUser().id) }, measured_at: now, created_at: now, updated_at: now } });
  };

  @Post('autonomous-system/report-frontend-error') @RequirePermission(OWN_RULE) @HttpCode(201)
  async report(@Res() _res: Response) {
    this.limit('report-error', 30);
    const body = await validForm({ message: required(string(1000)), source: nullable(string(500)), line: nullable(integer), col: nullable(integer), stack: nullable(string(2000)) });
    const [message, stack] = [text(body.message), text(body.stack)];
    const whole = `${message} ${stack}`.toLowerCase();
    const ignored = () => this.web.json({ ok: true, ignored: true }, 202);
    if (EMPTY.includes(message.trim().toLowerCase()) || NOISE.some((word) => whole.includes(word)) || /timeout of \d+ms/.test(whole)) return ignored();
    const { db } = context();
    const now = this.now();
    // A report that failed to arrive is not an error of the page. Those already kept are closed.
    if (whole.includes('network error') && whole.includes('axios')) {
      if (this.env.web!.observability.enabled) await db.$executeRaw`update observability_error_logs set resolved = true, resolved_at = ${now}, resolved_by = ${currentUser().id}, updated_at = ${now}
        where error_type = 'FrontendError' and not resolved and ${own('observability_error_logs')} and (message like '%UnhandledRejection: Network Error%' or route = 'autonomous-system/report-frontend-error')`;
      return ignored();
    }
    const place = { source: text(body.source) || null, line: (body.line as number | string | null | undefined) ?? null, col: (body.col as number | string | null | undefined) ?? null };
    await this.measured('frontend_errors', 'console_error', { message, ...place, stack: stack || null });
    if (this.env.web!.observability.enabled) await this.keep(message, stack, { ...place, url: this.url });
    return this.web.json({ ok: true }, 201);
  }
  private async keep(message: string, stack: string, details: Prisma.InputJsonObject) {
    const { req, ip, agent, cache } = web();
    const now = this.now();
    await context().db.observability_error_logs.create({ data: {
      error_type: 'FrontendError', severity: 'error', message, stack_trace: stack || null, user_id: currentUser().id, route: req.path.slice(1), method: req.method, request_data: details, ip_address: ip, user_agent: agent, created_at: now, updated_at: now,
    } });
    // Counted together with Laravel's own errors. At the limit, and at each multiple of it, someone is told.
    const { alerts, errorsPerMinute } = this.env.web!.observability;
    const minute = now.toISOString().slice(0, 16).replace(/[T:]/g, '-');
    const held = ((await cache.load('observability:error_counts')) as { buckets?: Record<string, number> } | null)?.buckets ?? {};
    const count = (held[minute] ?? 0) + 1;
    await cache.put('observability:error_counts', { buckets: Object.fromEntries(Object.entries({ ...held, [minute]: count }).sort(([a], [b]) => (a < b ? -1 : 1)).slice(-60)) }, 3600);
    if (alerts && errorsPerMinute > 0 && count % errorsPerMinute === 0) {
      await this.systemAlerts.raise('high_error_rate', 'warning', 'معدل أخطاء مرتفع', `عدد الأخطاء في الدقيقة الحالية: ${count} (الحد: ${errorsPerMinute})`, { bucket: minute, count, threshold: errorsPerMinute });
    }
  }

  @Post('autonomous-system/sync-client-logs') @RequirePermission(OWN_RULE) @HttpCode(201)
  async sync(@Res() _res: Response) {
    this.limit('sync-logs', 10);
    const number: Check = (value, label) => (text(value).trim() !== '' && Number.isFinite(Number(text(value))) ? null : `${label} يجب أن يكون رقمًا.`);
    const { logs } = await validForm((form) => ({ logs: required(list), ...eachOf(form, 'logs', {
      type: () => required(string(100)), message: () => required(string(2000)), timestamp: () => nullable(number), userActionContext: () => nullable(string(500)), networkState: () => nullable(string(50)),
    }) }));
    const entries = Object.values(logs as Record<string, { type: string; message: string; timestamp?: number | string; userActionContext?: string; networkState?: string }>);
    for (const { type, message, timestamp = null, userActionContext = null, networkState = null } of entries) await this.measured('client_logs', type, { message, timestamp, userActionContext, networkState });
    return this.web.json({ ok: true, count: entries.length }, 201);
  }

  /** A link to join, good for a limited time. Only its fingerprint is kept. */
  @Post('user-invites') @RequirePermission('settings.roles.edit') @HttpCode(201)
  async invite(@Res() _res: Response) {
    const address: Check = (value, label) => (typeof value === 'string' && isEmail(value, { require_tld: false }) ? null : `صيغة ${label} غير صحيحة.`);
    const body = await validForm({ email: nullable(address, string(255)), expires_in_hours: nullable(both(integer, between(1, 720))) });
    const token = randomText(64);
    const now = this.now();
    const expires = new Date(now.getTime() + (body.expires_in_hours === undefined || body.expires_in_hours === null ? Math.max(1, this.env.web!.inviteHours) : Number(body.expires_in_hours)) * 3_600_000);
    const email = text(body.email).toLowerCase() || null;
    await context().db.user_invites.create({ data: { email, token_hash: createHash('sha256').update(token).digest('hex'), expires_at: expires, created_by: currentUser().id, tenant_id: currentUser().tenantId, created_at: now, updated_at: now } });
    return this.web.json({ invite_token: token, expires_at: this.iso(expires), email }, 201);
  }
}

const word = (name: string) => { const value = web().req.query[name]; return (typeof value === 'string' && value.trim()) || null; };

/** The pages that explain a refusal or a lost connection. */
@Controller()
export class ErrorPagesController {
  constructor(private readonly web: WebService) {}

  @Get('unauthorized') @Screen('signed-in') @RequirePermission(OWN_RULE)
  refused(@Res() _res: Response) { return this.web.page('errors/UnifiedErrorPage', { type: 'permission_denied', intended: word('intended') ?? '/dashboard' }); }

  @Get('errors/unified') @Screen('any')
  unified(@Res() _res: Response) {
    return this.web.page('errors/UnifiedErrorPage', {
      type: word('type') ?? 'unexpected_system_error', message: word('message'), operation: word('operation'), networkStatus: word('networkStatus'),
      timestamp: parseInt(word('timestamp') ?? '', 10) || Math.floor(Date.now() / 1000) * 1000,
    });
  }
  @Get('errors/offline') @Screen('any')
  offline(@Res() _res: Response) { return this.web.page('errors/OfflinePage', {}); }
}
