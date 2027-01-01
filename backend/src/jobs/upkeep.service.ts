import { Inject, Injectable } from '@nestjs/common';
import registry from '../auth/registry.json';
import { context } from '../common/context';
import { wallClockNow } from '../common/dates';
import { SystemAlerts } from '../common/system-alerts';
import { ENV, Env } from '../config/env';
import { accessChanged, permissionListChanged } from '../modules/roles/access-cache';

const DAY = 86_400_000;

/** Work that keeps what is stored right, whoever wrote it. Each runs for one company's database at a time. */
@Injectable()
export class Upkeep {
  constructor(@Inject(ENV) private readonly env: Env, private readonly alerts: SystemAlerts) {}

  private now = () => wallClockNow(this.env.timezone);
  private from = (days: number) => new Date(`${new Date(this.now().getTime() - days * DAY).toISOString().slice(0, 10)}T00:00:00Z`);

  /** Invoices and payments of each day, and the tasks that were finished in it. */
  async figures() {
    const { db } = context();
    const { figureDays, metricDays } = this.env.schedule;
    const now = this.now();
    await db.$executeRaw`
      insert into dashboard_daily_rollups (tenant_id, client_id, stat_date, invoices_created_count, invoices_created_total, payments_completed_sum, computed_at)
      select tenant, 0, day, sum(made), sum(total), sum(paid), ${now}::timestamp from (
        select coalesce(tenant_id, 0) as tenant, created_at::date as day, 1 as made, total * exchange_rate as total, 0 as paid from invoices where deleted_at is null and created_at >= ${this.from(figureDays)}::timestamp
        union all select coalesce(tenant_id, 0), payment_date::date, 0, 0, amount * exchange_rate from payments where deleted_at is null and status = 'completed' and payment_date >= ${this.from(figureDays)}::timestamp
      ) as moves group by tenant, day
      on conflict (tenant_id, client_id, stat_date) do update set invoices_created_count = excluded.invoices_created_count, invoices_created_total = excluded.invoices_created_total, payments_completed_sum = excluded.payments_completed_sum, computed_at = excluded.computed_at`;
    const since = this.from(metricDays);
    await db.$executeRaw`
      insert into dashboard_daily_metrics (tenant_id, stat_date, tasks_completed_count, invoices_created_count, invoices_total, payments_total, revenue_sum, created_at, updated_at)
      select tenant, day, sum(finished), sum(made), sum(total), sum(paid), sum(paid), ${now}::timestamp, ${now}::timestamp from (
        select coalesce(tenant_id, 0) as tenant, created_at::date as day, 0 as finished, 1 as made, total * exchange_rate as total, 0 as paid from invoices where deleted_at is null and created_at >= ${since}::timestamp
        union all select coalesce(tenant_id, 0), payment_date::date, 0, 0, 0, amount * exchange_rate from payments where deleted_at is null and status = 'completed' and payment_date >= ${since}::timestamp
        union all select coalesce(tenant_id, 0), updated_at::date, 1, 0, 0, 0 from tasks where deleted_at is null and status = 'completed' and updated_at >= ${since}::timestamp
      ) as moves group by tenant, day
      on conflict (tenant_id, stat_date) do update set tasks_completed_count = excluded.tasks_completed_count, invoices_created_count = excluded.invoices_created_count, invoices_total = excluded.invoices_total,
        payments_total = excluded.payments_total, revenue_sum = excluded.revenue_sum, updated_at = excluded.updated_at`;
  }

  /** Counts projects, tasks and contracts afresh: a count kept by adding and taking away drifts in time. */
  async counters() {
    const { db } = context();
    const now = this.now();
    const tenants = await db.tenants.findMany({ select: { id: true }, orderBy: { id: 'asc' } });
    for (const { id } of tenants) {
      const count = async (table: 'projects' | 'tasks' | 'contracts', statuses: string[]) => {
        const where = { tenant_id: id, deleted_at: null };
        // One at a time: `groupBy` of three tables has three types.
        const rows = table === 'projects' ? await db.projects.groupBy({ by: 'status', where, _count: true }) : table === 'tasks' ? await db.tasks.groupBy({ by: 'status', where, _count: true }) : await db.contracts.groupBy({ by: 'status', where, _count: true });
        const of = (status: string) => rows.find((row) => row.status === status)?._count ?? 0;
        return { [`${table}_total`]: rows.reduce((sum, row) => sum + row._count, 0), ...Object.fromEntries(statuses.map((status) => [`${table}_${status}`, of(status)])) };
      };
      const worth = await db.contracts.aggregate({ where: { tenant_id: id, deleted_at: null, status: 'active' }, _sum: { value: true } });
      const data = {
        ...(await count('projects', ['planning', 'in_progress', 'on_hold', 'completed', 'cancelled'])), ...(await count('tasks', ['todo', 'in_progress', 'review', 'completed', 'cancelled'])),
        ...(await count('contracts', ['draft', 'active', 'completed', 'cancelled', 'expired'])), contracts_active_value_sum: worth._sum.value ?? 0, reconciled_at: now, updated_at: now,
      };
      await db.tenant_work_counters.upsert({ where: { tenant_id: id }, create: { ...data, tenant_id: id, reconcile_version: 1, created_at: now }, update: { ...data, reconcile_version: { increment: 1 } } });
    }
  }

  /** Every permission that the system knows is in the table, and the super admin's role has all that are in use. */
  async permissions() {
    const { db } = context();
    const now = this.now();
    const rows = Object.entries(registry as unknown as Record<string, [string, string, string]>).map(([slug, [module, name, arabic]]) => {
      const action = slug.slice(module.length + 1);
      return { slug, name, name_ar: arabic, module, description: `Permission to ${action} in ${module} module`, description_ar: `صلاحية ${arabic} في وحدة ${module}` };
    });
    const changed = await db.$executeRaw`
      insert into permissions (slug, name, name_ar, module, description, description_ar, is_active, created_at, updated_at)
      select slug, name, name_ar, module, description, description_ar, true, ${now}::timestamp, ${now}::timestamp from jsonb_to_recordset(${JSON.stringify(rows)}::jsonb) as known(slug text, name text, name_ar text, module text, description text, description_ar text)
      on conflict (slug) do update set name = excluded.name, name_ar = excluded.name_ar, module = excluded.module, description = excluded.description, description_ar = excluded.description_ar, is_active = true, updated_at = excluded.updated_at
      where permissions.deleted_at is null and (permissions.name, permissions.name_ar, permissions.module, permissions.description, permissions.description_ar, permissions.is_active) is distinct from (excluded.name, excluded.name_ar, excluded.module, excluded.description, excluded.description_ar, true)`;
    const given = await db.$executeRaw`
      insert into role_permission (role_id, permission_id, created_at, updated_at)
      select r.id, p.id, ${now}::timestamp, ${now}::timestamp from roles r cross join permissions p
      where r.slug = 'superadmin' and r.deleted_at is null and p.is_active and p.deleted_at is null and not exists (select 1 from role_permission held where held.role_id = r.id and held.permission_id = p.id)`;
    const taken = await db.$executeRaw`
      delete from role_permission held using roles r, permissions p where r.id = held.role_id and p.id = held.permission_id and r.slug = 'superadmin' and r.deleted_at is null and (not p.is_active or p.deleted_at is not null)`;
    if (!changed && !given && !taken) return;
    await permissionListChanged();
    await accessChanged();
  }

  /** Many wrong passwords in a short time. */
  async signIns() {
    const { failedLogins, failedLoginMinutes } = this.env.web!.observability;
    const since = new Date(this.now().getTime() - failedLoginMinutes * 60_000);
    const count = await context().db.audit_logs.count({ where: { model_type: 'auth', action: 'login_failed', created_at: { gte: since } } });
    if (count < failedLogins) return;
    await this.alerts.raise('security_failed_logins', 'warning', 'محاولات تسجيل دخول فاشلة متعددة', `عدد المحاولات الفاشلة خلال آخر ${failedLoginMinutes} دقيقة: ${count} (العتبة: ${failedLogins})`, { count, threshold: failedLogins, window_minutes: failedLoginMinutes });
  }

  /** Asks the system from outside whether it is well. */
  async health() {
    const url = this.env.web!.observability.healthUrl!;
    let fault: string | null;
    try {
      const answer = await fetch(url, { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(15_000) });
      const told = (await answer.json().catch(() => null)) as { status?: string; database?: string } | null;
      fault = answer.ok && told?.status === 'ok' && (told.database === undefined || told.database === 'connected') ? null : `Bad payload or non-OK status: ${JSON.stringify(told)}`;
    } catch (error) { fault = `HTTP error: ${error instanceof Error ? error.message : String(error)}`; }
    if (fault) await this.alerts.raise('health_watch', 'critical', 'فشل فحص الصحة الدوري', fault, { url });
  }
}
