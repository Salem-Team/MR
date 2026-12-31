import { Controller, Get, Res } from '@nestjs/common';
import { audit_logs, auth_audit_logs, client_activities, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { all, ClientScope, Sql } from '../clients/client-scope';
import { asked, askedNumber, Lookups } from '../inventory/lookups';

const { sql } = Prisma;
const WEEK = 7 * 86_400_000;

/** Laravel shows these rows to every company. A row belongs to the company of the person in it; one with nobody in it can be told apart only where there is a single company. */
export function own(table: 'audit_logs' | 'auth_audit_logs' | 'observability_error_logs'): Sql {
  const { tenantId } = currentUser();
  if (tenantId === null) return sql`true`;
  const user = Prisma.raw(`${table}.user_id`);
  return sql`(${user} in (select id from users where tenant_id = ${tenantId}) or (${user} is null and (${table === 'audit_logs' ? sql`audit_logs.tenant_id = ${tenantId} or ` : Prisma.empty}not exists (select 1 from tenants where id <> ${tenantId}))))`;
}

/** What happened in the system: work on clients, changes to records, and sign-ins. */
@Controller()
@Screen('signed-in')
@RequirePermission('audit_logs.view')
export class LogsController {
  constructor(private readonly web: WebService, private readonly scope: ClientScope, private readonly lookups: Lookups) {}


  @Get('system-log')
  async index(@Res() _res: Response) {
    const { req } = web();
    const { db } = context();
    const perPage = perPageOf(req, 20);
    const [client, action, model, sign] = [askedNumber('client_id'), asked('audit_action'), asked('audit_model_type'), asked('auth_action')];
    const newest = (table: string) => sql`${Prisma.raw(table)}.created_at desc, ${Prisma.raw(table)}.id desc`;
    const word = (name: string) => { const value = req.query[name]; return (typeof value === 'string' && value.trim()) || null; };
    const signs = own('auth_audit_logs');
    const [activities, changes, entries, [week], clients] = await Promise.all([
      this.lookups.page<client_activities>('client_activities', all(sql`exists (select 1 from clients c where c.id = client_activities.client_id and ${this.scope.own('c')})`, client === null ? sql`true` : sql`client_activities.client_id = ${client}`), newest('client_activities'), perPage, 'activity_page'),
      this.lookups.page<audit_logs>('audit_logs', all(own('audit_logs'), action ? sql`audit_logs.action = ${action}` : sql`true`, model ? sql`audit_logs.model_type like ${`%${model}%`}` : sql`true`), newest('audit_logs'), perPage, 'audit_page'),
      this.lookups.page<auth_audit_logs>('auth_audit_logs', all(signs, sign ? sql`auth_audit_logs.action = ${sign}` : sql`true`), newest('auth_audit_logs'), perPage, 'auth_page'),
      db.$queryRaw<Record<'high' | 'medium' | 'replay' | 'mismatch', bigint>[]>`select count(*) filter (where risk_level = 'high') as high, count(*) filter (where risk_level = 'medium') as medium, count(*) filter (where action = 'refresh_token_replay') as replay, count(*) filter (where action = 'fingerprint_mismatch') as mismatch
        from auth_audit_logs where ${signs} and created_at >= ${new Date(this.scope.now().getTime() - WEEK)}`,
      db.$queryRaw<object[]>`select clients.id, clients.name, clients.company, clients.sort_order from clients where ${await this.scope.base()} order by clients.sort_order, clients.id`,
    ]);
    const known = (ids: (bigint | null)[]) => ids.filter((id) => id !== null);
    const [people, named] = await Promise.all([
      db.users.findMany({ where: { deleted_at: null, id: { in: known([...activities.rows, ...changes.rows, ...entries.rows].map((row) => row.user_id)) } }, select: { id: true, name: true, email: true } }),
      db.$queryRaw<{ id: bigint; name: string; company: string | null }[]>`select clients.id, clients.name, clients.company from clients where ${await this.scope.base()} and clients.id = any(${activities.rows.map((row) => row.client_id)})`,
    ]);
    const person = (id: bigint | null) => people.find((row) => row.id === id) ?? null;
    return this.web.page('pages/apps/system-log/Index', {
      activities: paginate(req, activities.rows.map(({ id, client_id, action: did, description, user_id, subject_type, subject_id, created_at }) => {
        const user = person(user_id);
        return { id, client_id, client: named.find((row) => row.id === client_id) ?? null, action: did, description, user: user && { id: user.id, name: user.name }, subject_type, subject_id, created_at: this.scope.iso(created_at) };
      }), activities.total, perPage, 'activity_page'),
      auditLogs: paginate(req, changes.rows.map((row) => ({ ...row, user: person(row.user_id) })), changes.total, perPage, 'audit_page'),
      authAuditLogs: paginate(req, entries.rows.map((row) => ({ ...row, user: person(row.user_id) })), entries.total, perPage, 'auth_page'),
      securityDashboard: { adaptive_high_7d: week!.high, adaptive_medium_7d: week!.medium, replay_7d: week!.replay, fingerprint_mismatch_7d: week!.mismatch }, clients,
      filters: { client_id: word('client_id') === null ? null : Number(client ?? 0), tab: word('tab') ?? 'activity', audit_action: word('audit_action'), audit_model_type: word('audit_model_type'), auth_action: word('auth_action') },
    });
  }

  @Get('audit-logs')
  old(@Res() _res: Response) { const { originalUrl } = web().req; return this.web.redirect(`/system-log${originalUrl.includes('?') ? originalUrl.slice(originalUrl.indexOf('?')) : ''}`); }
}
