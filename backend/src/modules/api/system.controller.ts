import { timingSafeEqual } from 'node:crypto';
import { access, constants, readFile, statfs } from 'node:fs/promises';
import { join } from 'node:path';
import { Controller, Get, Inject, Logger, Post, Res, SetMetadata } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { RateLimiter } from '../../auth/rate-limiter';
import { Broadcasts } from '../../common/broadcasts';
import { context, currentUser, web } from '../../common/context';
import { iso8601, secondText, wallClockNow } from '../../common/dates';
import { ApiError } from '../../common/errors';
import { formBody, text } from '../../common/fields';
import { ENV, Env } from '../../config/env';
import { PUBLIC } from '../../health/health.controller';
import { Backup } from '../../jobs/backup.service';
import { Refused, TooManyRequests } from '../../web/web-errors';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { Projects } from '../work/projects.service';

const { sql } = Prisma;
const Open = () => SetMetadata(PUBLIC, true);
const same = (a: string, b: string) => Buffer.byteLength(a) === Buffer.byteLength(b) && timingSafeEqual(Buffer.from(a), Buffer.from(b));

/** Lets a page listen for what concerns its user: routes/channels.php. */
@Controller('broadcasting/auth')
@Screen('signed-in')
export class BroadcastingController {
  constructor(private readonly web: WebService, private readonly broadcasts: Broadcasts, private readonly projects: Projects) {}

  @Get() @RequirePermission(OWN_RULE)
  read(@Res() _res: Response) { const { query } = web().req; return this.join(text(query.socket_id), text(query.channel_name)); }
  @Post() @RequirePermission(OWN_RULE)
  ask(@Res() _res: Response) { const body = formBody(); return this.join(text(body.socket_id), text(body.channel_name)); }

  private async join(socket: string, channel: string) {
    const [, kind, id] = /^private-(App\.Models\.User|dashboard\.tenant|calendar\.tenant|project-chat)\.(\d{1,18})$/.exec(channel) ?? [];
    if (!kind || !/^\d+\.\d+$/.test(socket) || !(await this.allowed(kind, id!))) throw new Refused();
    return this.broadcasts.on ? this.web.json(this.broadcasts.pass(socket, channel)) : this.web.file('text/html; charset=utf-8', '');
  }
  private async allowed(kind: string, id: string) {
    const user = currentUser();
    if (kind === 'App.Models.User') return BigInt(id) === user.id;
    if (kind === 'project-chat') return this.projects.talksIn(BigInt(id));
    return (kind !== 'calendar.tenant' || user.can('calendar.view')) && (user.isSuperAdmin || id === String(user.tenantId ?? 0));
  }
}

/** Fixed example figures, as in Laravel, which never filled them: App\Http\Controllers\Api\CrmDashboardController. */
@Controller(['api/crm', 'api/v1/crm'])
@RequirePermission('finance.dashboard.view')
export class ApiCrmController {
  constructor(@Inject(ENV) private readonly env: Env, private readonly web: WebService) {}
  private give = (data: unknown) => this.web.json({ success: true, data });

  @Get('dashboard') dashboard(@Res() _res: Response) { return this.give({ message: 'CRM Dashboard API is working', timestamp: iso8601(this.env.timezone, wallClockNow(this.env.timezone)) }); }
  @Get('statistics') statistics(@Res() _res: Response) {
    return this.give({ total_profit: { value: '1.28k', change: '-12.2%' }, total_sales: { value: '$4,673', change: '+25.2%' }, revenue_growth: { value: '$48,2k', change: '+22.5%' } });
  }
  @Get('recent-transactions') transactions(@Res() _res: Response) {
    return this.give([
      { id: 1, transaction: 'Wallet', type: 'Starbucks', amount: '+$74', payment_method: 'Visa', status: 'completed' }, { id: 2, transaction: 'Bank Transfer', type: 'Add Money', amount: '+$480', payment_method: 'Paypal', status: 'completed' },
    ]);
  }
  @Get('activity-timeline') timeline(@Res() _res: Response) {
    const subtitle = 'Invoices have been paid to the company';
    return this.give([{ id: 1, title: '8 Invoices have been paid', subtitle, time: '12 min ago' }, { id: 2, title: 'Create a new project for client', subtitle, time: '45 min ago' }]);
  }
}

/** For whatever watches the server: App\Http\Controllers\Api\HealthController. */
@Controller('api')
export class ApiHealthController {
  constructor(@Inject(ENV) private readonly env: Env, private readonly web: WebService) {}

  private at = () => iso8601(this.env.timezone, wallClockNow(this.env.timezone));
  private database = () => context().db.$queryRaw`select 1`.then(() => ({ status: 'ok' }), () => ({ status: 'error' }));
  private async cache() {
    const { cache } = web();
    const key = `health_check_${process.hrtime.bigint()}`;
    try { await cache.put(key, 1, 10); const well = (await cache.get(key)) === 1; await cache.forget(key); return { status: well ? 'ok' : 'error' }; } catch { return { status: 'error' }; }
  }
  private redis = () => this.env.web!.cacheStore === 'redis' || this.env.web!.sessionDriver === 'redis';
  private ready = (checks: { status: string }[]) => checks.every(({ status }) => status === 'ok');
  /** What a stranger would learn from the details is for those allowed to see it. */
  private guarded() {
    const user = currentUser();
    if (this.env.api.guardedHealth && !user.isSuperAdmin && !user.can('api.health.sensitive')) throw new ApiError(403, 'عذراً، ليس لديك الصلاحية لهذا الإجراء.');
  }

  @Get('health') @Open()
  async index(@Res() _res: Response) {
    const { api } = this.env;
    const fresh = { 'Cache-Control': 'must-revalidate, no-cache, no-store, private', Pragma: 'no-cache' };
    if (api.live && !api.wideHealth) return this.web.json({ status: 'ok' }, 200, fresh);
    if (!api.deepHealth) return this.web.json({ status: 'ok', timestamp: this.at() }, 200, fresh);
    const started = performance.now();
    const [database, cache, space] = [await this.database(), await this.cache(), await statfs(this.env.web!.storagePath).catch(() => null)];
    const free = space ? (space.bavail / space.blocks) * 100 : 100;
    const [low, lowest] = [Number(process.env.HEALTH_DISK_WARN_FREE_PERCENT ?? 10), Number(process.env.HEALTH_DISK_CRITICAL_FREE_PERCENT ?? 5)];
    const disk = free < lowest ? 'critical' : free < low ? 'warning' : 'healthy';
    const well = this.ready([database, cache]);
    const up = Math.floor(process.uptime() / 60);
    return this.web.json({
      status: well && disk === 'healthy' ? 'ok' : 'degraded', database: database.status === 'ok' ? 'connected' : 'error', redis: this.redis() ? (cache.status === 'ok' ? 'connected' : 'error') : 'not_used', queue: 'inline', disk,
      uptime: up >= 60 ? `${Math.floor(up / 60)}h ${up % 60}m` : `${Math.max(1, up)}m`, latency_ms: Math.round((performance.now() - started) * 100) / 100, timestamp: this.at(), cache: cache.status === 'ok' ? 'connected' : 'error', queue_driver: 'sync',
    }, database.status === 'ok' && disk !== 'critical' ? 200 : 503, fresh);
  }
  private async details(checks: Record<string, { status: string }>) {
    const well = this.ready(Object.values(checks).filter(({ status }) => status !== 'skipped'));
    return this.web.json({ status: well ? 'ok' : 'degraded', timestamp: this.at(), checks }, well ? 200 : 503);
  }
  @Get('health/detailed') @RequirePermission(OWN_RULE)
  async detailed(@Res() _res: Response) { this.guarded(); return this.details({ database: await this.database(), cache: await this.cache() }); }
  @Get('health/metrics') @RequirePermission(OWN_RULE)
  async metrics(@Res() _res: Response) {
    this.guarded();
    return this.web.json({ timestamp: this.at(), memory_bytes: process.memoryUsage().rss, memory_peak_bytes: process.resourceUsage().maxRSS * 1024, database: (await this.database()).status, cache: (await this.cache()).status });
  }
  @Get('health/system-status') @RequirePermission(OWN_RULE)
  async status(@Res() _res: Response) {
    this.guarded();
    const open = await access(join(this.env.web!.storagePath, 'app'), constants.W_OK).then(() => 'ok', () => 'error');
    const cache = await this.cache();
    return this.details({ database: await this.database(), cache, storage_writable: { status: open }, redis: { status: this.redis() ? cache.status : 'skipped' } });
  }
  @Get('health/api-health') @RequirePermission(OWN_RULE)
  async short(@Res() _res: Response) {
    this.guarded();
    const [database, cache] = [await this.database(), await this.cache()];
    return this.web.json({ status: this.ready([database, cache]) ? 'ok' : 'degraded', timestamp: this.at(), database: database.status, cache: cache.status });
  }

  @Get('deployment/manifest') @Open()
  async manifest(@Res() _res: Response) {
    const { deployToken } = this.env.api;
    if (!deployToken || !same(deployToken, web().req.get('x-deploy-info-token') ?? '')) return this.web.json({ message: '' }, 404);
    const written = await readFile(join(this.env.web!.storagePath, 'app/deployment_info.json'), 'utf8').catch(() => null);
    if (written === null) return this.web.json({ ok: false, message: 'deployment_info.json missing (deploy not finished or legacy path)' }, 404);
    let info: unknown = null;
    try { info = JSON.parse(written); } catch { /* said below */ }
    if (typeof info !== 'object' || info === null) return this.web.json({ ok: false, message: 'invalid deployment_info.json' }, 500);
    const { git_sha = null, deployed_at = null, vite_manifest_sha256 = '' } = info as Record<string, unknown>;
    return this.web.json({ ok: true, git_sha, deployed_at, vite_manifest_sha256 });
  }
}

type Row = Record<string, unknown>;
type Problem = Row & { table: string };
/** Rows of the shared lists sent from another server of the same owner: App\Http\Controllers\Api\InternalSyncController. Off unless a secret is set. */
@Controller('api/internal/sync')
export class ApiSyncController {
  private readonly log = new Logger('Sync');
  constructor(@Inject(ENV) private readonly env: Env, private readonly web: WebService, private readonly limiter: RateLimiter, private readonly backup: Backup) {}

  private refuse = (status: number, code: string, message: string) => new ApiError(status, message, { success: false, code });
  private admit(body: Row) {
    const { sync, live } = this.env.api;
    const { req, ip } = web();
    if (!sync.on) throw this.refuse(403, 'SYNC_DISABLED', 'Sync API is disabled.');
    if (!sync.secret) throw this.refuse(503, 'SYNC_MISCONFIGURED', 'Sync secret not configured.');
    if (live && sync.secret.length < sync.shortest) throw this.refuse(503, 'SYNC_SECRET_WEAK', 'Sync secret is too short for production. Set SYNC_SECRET to a long random value.');
    if (!same(sync.secret, req.get('x-internal-sync-token') ?? text(body._sync_token))) throw this.refuse(401, 'SYNC_UNAUTHORIZED', 'Invalid or missing sync token.');
    if (sync.needsIp && !sync.ips.length) throw this.refuse(403, 'SYNC_IP_REQUIRED', 'Sync IP whitelist is required but empty. Set SYNC_IP_WHITELIST or disable SYNC_REQUIRE_IP_WHITELIST in non-production.');
    if (sync.ips.length && !sync.ips.includes(ip)) throw this.refuse(403, 'SYNC_IP_FORBIDDEN', 'IP not allowed for sync.');
  }

  @Post() @Open()
  async sync(@Res() _res: Response) {
    const body = (web().req.body ?? {}) as Row;
    const { sync } = this.env.api;
    if (this.limiter.hit(`sync:${web().ip}`, Math.max(sync.aMinute, 1)) < 0) throw new TooManyRequests(sync.aMinute);
    this.admit(body);
    const dry = [true, 1, '1', 'true', 'on', 'yes'].includes(body.dry_run as never);
    const payload = body.payload ?? [];
    if (typeof payload !== 'object') throw this.refuse(422, 'SYNC_PAYLOAD_INVALID', 'Payload must be an object of tables.');
    if (!sync.tables.length) throw this.refuse(403, 'SYNC_NO_TABLES', 'No tables allowed for sync. Configure SYNC_ALLOWED_TABLES.');
    const report = { dry_run: dry, tables: {} as Record<string, unknown>, errors: [] as string[], conflicts: [] as Problem[], backup_done: false };
    for (const [table, rows] of Object.entries(payload)) {
      if (!sync.tables.includes(table)) { report.errors.push(`Table not allowed: ${table}`); continue; }
      const columns = (await context().db.$queryRaw<{ name: string }[]>`select column_name as name from information_schema.columns where table_schema = current_schema() and table_name = ${table} order by ordinal_position`).map(({ name }) => name);
      if (!columns.length) { report.errors.push(`Table does not exist: ${table}`); continue; }
      if (typeof rows !== 'object' || rows === null) { report.errors.push(`Payload for ${table} must be an array of rows.`); continue; }
      const result = await this.apply(table, columns, Object.values(rows as object).filter((row): row is Row => typeof row === 'object' && row !== null), dry);
      report.tables[table] = result;
      report.conflicts.push(...result.conflicts);
    }
    // Laravel, too, keeps its copy after the rows are in.
    if (!dry && !report.errors.length && sync.backup) report.backup_done = await this.backup.run().then(() => true, (error: unknown) => { this.log.error(String(error)); return false; });
    return this.web.json({ message: dry ? 'Dry run completed. No changes applied.' : 'Sync applied.', report });
  }

  private async apply(table: string, columns: string[], rows: Row[], dry: boolean) {
    const { db } = context();
    const result = { inserted: 0, updated: 0, skipped: 0, conflicts: [] as Problem[] };
    const key = columns.includes('id') ? 'id' : columns[0]!;
    const stamped = columns.includes('updated_at');
    const name = (column: string) => Prisma.raw(`"${column.replaceAll('"', '""')}"`);
    const names = (row: Row) => Object.keys(row).filter((column) => columns.includes(column));
    const from = (row: Row) => sql`json_populate_record(null::${name(table)}, ${JSON.stringify(row)}::json)`;
    const attempt = async (count: 'inserted' | 'updated', place: Row, work: () => Promise<unknown>) => {
      if (!dry) {
        try { await work(); } catch (error) {
          this.log.warn(`${table}: ${String(error)}`);
          result.conflicts.push({ table, ...place, error: 'The database refused this row.' });
          return;
        }
      }
      result[count]++;
    };
    const insert = (row: Row) => { const list = Prisma.join(names(row).map(name)); return db.$executeRaw`insert into ${name(table)} (${list}) select ${list} from ${from(row)}`; };
    for (const sent of rows) {
      const now = secondText(wallClockNow(this.env.timezone));
      const row = { ...sent };
      const id = text(row[key]);
      if (!id) {
        delete row[key];
        if (stamped && row.created_at == null) Object.assign(row, { created_at: now, updated_at: now });
        await attempt('inserted', { action: 'insert' }, () => insert(row));
        continue;
      }
      const [old] = await db.$queryRaw<{ updated_at: string | null }[]>`select ${stamped ? sql`updated_at::text` : sql`null`} as updated_at from ${name(table)} where ${name(key)}::text = ${id}`;
      if (!old) {
        if (stamped && row.created_at == null) row.created_at = row.updated_at ?? now;
        await attempt('inserted', { id: row[key], action: 'insert' }, () => insert(row));
        continue;
      }
      if (this.env.api.sync.strategy === 'skip' && old.updated_at && row.updated_at != null && new Date(text(row.updated_at)) < new Date(old.updated_at)) {
        result.skipped++;
        result.conflicts.push({ table, id: row[key], reason: 'production_newer' });
        continue;
      }
      delete row[key];
      if (stamped) row.updated_at = now;
      const changes = Prisma.join(names(row).map((column) => sql`${name(column)} = sent.${name(column)}`));
      await attempt('updated', { id: sent[key], action: 'update' }, () => db.$executeRaw`update ${name(table)} set ${changes} from ${from(row)} sent where ${name(table)}.${name(key)}::text = ${id}`);
    }
    return result;
  }
}
