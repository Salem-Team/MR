import { access, constants } from 'node:fs/promises';
import { join } from 'node:path';
import { Inject, Injectable } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import { context, currentUser, web } from '../common/context';
import { iso8601, wallClockNow } from '../common/dates';
import { NotificationsService } from '../common/notifications.service';
import { round } from '../common/numbers';
import { ENV, Env } from '../config/env';
import { FinanceLists } from '../modules/finance/lists';
import { FinanceScope } from '../modules/finance/finance-scope';

const { sql } = Prisma;
const HOUR = 3_600_000;
const SUMMARY = 'ai_erp_brain_last_summary';
type Severity = 'info' | 'warning' | 'error' | 'critical';
interface Finding { type: string; message: string; entry_id?: number; tenant?: bigint | null }
interface Entry { id: bigint; tenant_id: bigint | null; entry_number: string; status: string; debit: Prisma.Decimal; credit: Prisma.Decimal; lines: bigint; lines_debit: Prisma.Decimal; lines_credit: Prisma.Decimal }

/** The checks that the system makes on itself, for its two pages. They read what the one who asks may read; the timed runs read everything. */
@Injectable()
export class Brain {
  constructor(@Inject(ENV) private readonly env: Env, private readonly scope: FinanceScope, private readonly lists: FinanceLists, private readonly notices: NotificationsService) {}

  private now = () => wallClockNow(this.env.timezone);
  private stamp = () => iso8601(this.env.timezone, this.now());
  private ago = (hours: number) => new Date(this.now().getTime() - hours * HOUR);
  private count = async (table: string, where: Prisma.Sql) => Number((await context().db.$queryRaw<{ n: bigint }[]>`select count(*) as n from ${Prisma.raw(table)} t where ${where}`)[0]!.n);
  private entries = () => context().db.$queryRaw<Entry[]>`
    select e.id, e.tenant_id, e.entry_number, e.status, e.total_debit as debit, e.total_credit as credit, count(l.id) as lines, coalesce(sum(l.debit_amount), 0) as lines_debit, coalesce(sum(l.credit_amount), 0) as lines_credit
    from journal_entries e left join journal_entry_lines l on l.journal_entry_id = e.id where ${this.scope.rows('journal_entries', 'e')} and e.status in ('posted', 'draft') group by e.id order by e.id`;

  // The brain: what its page shows, and its round of checks.

  private async health() {
    const { db } = context();
    const { cache } = web();
    const fault = (error: unknown) => (error instanceof Error ? error.message : String(error));
    const started = Date.now();
    const database = await db.$queryRaw`select 1`.then(() => { const latency = Date.now() - started; return { ok: latency <= 500, latency_ms: latency, error: null, ...(latency > 500 && { warning: 'Database response slow' }) }; }, (error: unknown) => ({ ok: false, latency_ms: null, error: fault(error) }));
    const driver = this.env.web!.cacheStore;
    const kept = await (async () => { await cache.put('ai_brain_health_check', 1, 10); return (await cache.get('ai_brain_health_check')) === 1 ? null : 'Cache read/write failed'; })().catch(fault);
    const closed = await access(join(this.env.web!.storagePath, 'app'), constants.W_OK).then(() => null, () => 'Storage app directory not writable');
    return { database, cache: { ok: kept === null, driver, error: kept }, storage: { ok: closed === null, writable: closed === null, error: closed } };
  }

  /** Laravel's own audit of the books repeats these and adds one check, so it fails whenever one of them does. */
  private async accounting(): Promise<Finding[]> {
    const entries = await this.entries();
    const off = (a: Prisma.Decimal, b: Prisma.Decimal) => Math.abs(Number(a) - Number(b)) >= 0.01;
    const of = ({ id, tenant_id }: Entry) => ({ entry_id: Number(id), tenant: tenant_id });
    const posted = entries.filter((entry) => entry.status === 'posted');
    const found: Finding[] = [
      ...posted.filter((entry) => off(entry.debit, entry.credit)).map((entry) => ({ type: 'unbalanced_entry', message: `Posted entry #${entry.id} (${entry.entry_number}) debit=${Number(entry.debit)}, credit=${Number(entry.credit)}`, ...of(entry) })),
      ...posted.filter((entry) => off(entry.lines_debit, entry.debit) || off(entry.lines_credit, entry.credit)).map((entry) => ({ type: 'lines_mismatch', message: `Entry #${entry.id} line totals do not match entry totals`, ...of(entry) })),
    ];
    const books = await this.lists.books(null);
    const period = await books.currentPeriod();
    if (period) {
      const { is_balanced: balanced, total_debit: debit, total_credit: credit } = await books.trialBalance(period, null);
      if (!balanced && Math.abs(debit - credit) >= 0.01) found.push({ type: 'trial_balance_unbalanced', message: `Trial balance not balanced: debit=${debit}, credit=${credit}`, tenant: period.tenant_id });
    }
    found.push(...entries.filter((entry) => entry.status === 'draft' && entry.lines < 2n).map((entry) => ({ type: 'draft_insufficient_lines', message: `Draft entry #${entry.id} has fewer than 2 lines`, ...of(entry) })));
    const [sums] = await context().db.$queryRaw<{ below: boolean }[]>`select least(
      (select coalesce(sum(t.total * t.exchange_rate), 0) from invoices t where ${this.scope.rows('invoices', 't')} and t.status = 'paid'), (select coalesce(sum(t.amount * t.exchange_rate), 0) from payments t where ${this.scope.rows('payments', 't')} and t.status = 'completed'),
      (select coalesce(sum(t.amount * t.exchange_rate), 0) from expenses t where ${this.scope.rows('expenses', 't')} and t.status in ('paid', 'approved'))) < 0 as below`;
    if (found.length || sums!.below) found.push({ type: 'finance_audit_failed', message: 'Artisan finance:audit exited with code 1' });
    return found;
  }

  /** The database refuses these by its own rules; old data from before the rules may still hold some. */
  private async integrity(): Promise<Finding[]> {
    const lost = (child: string, parent: string, key: string) => this.count(child, sql`t.${Prisma.raw(key)} is not null and not exists (select 1 from ${Prisma.raw(parent)} p where p.id = t.${Prisma.raw(key)})`);
    const [accounts, entries, periods] = await Promise.all([lost('journal_entry_lines', 'chart_of_accounts', 'account_id'), lost('journal_entry_lines', 'journal_entries', 'journal_entry_id'), lost('journal_entries', 'fiscal_periods', 'fiscal_period_id')]);
    return [
      ...(accounts ? [{ type: 'orphaned_journal_lines', message: `${accounts} journal entry line(s) reference non-existent chart of account` }] : []), ...(entries ? [{ type: 'orphaned_lines', message: `${entries} journal line(s) reference non-existent journal entry` }] : []),
      ...(periods ? [{ type: 'orphaned_entries_period', message: `${periods} journal entry(ies) reference non-existent fiscal period` }] : []),
    ];
  }

  private async modules() {
    const { db } = context();
    const issues: { module: string; message: string }[] = [];
    const period = await (await this.lists.books(null)).currentPeriod();
    if (period && (await this.count('journal_entries', sql`${this.scope.rows('journal_entries', 't')} and t.status = 'posted' and t.fiscal_period_id = ${period.id} and abs(t.total_debit - t.total_credit) >= 0.01`))) issues.push({ module: 'finance', message: 'Some posted journal entries are not balanced (debit != credit)' });
    if ((await db.users.count({ where: { deleted_at: null } })) && !(await this.count('users', sql`t.deleted_at is null and exists (select 1 from user_role r where r.user_id = t.id)`))) issues.push({ module: 'users', message: 'No users have roles assigned (role_permission may not work)' });
    return issues;
  }

  private async record(category: string, severity: Severity, title: string, message: string | null, meta: Prisma.InputJsonObject | null, source: string, tenant: bigint | null = currentUser().tenantId) {
    const now = this.now();
    await context().db.ai_brain_alerts.create({ data: { category, severity, title, message, ...(meta && { meta }), source, created_at: now, updated_at: now } });
    if (severity !== 'error' && severity !== 'critical') return;
    const people = [...(await this.notices.holders('settings.ai_brain.view', null, tenant)), ...(await context().db.users.findMany({ where: { role: 'admin', ...(tenant !== null && { tenant_id: tenant }) }, select: { id: true } })).map((user) => user.id)];
    const active = await context().db.users.findMany({ where: { id: { in: people }, status: 'active', deleted_at: null }, select: { id: true }, orderBy: { id: 'asc' } });
    await this.notices.send(active.map((user) => user.id), { type: 'warning', title: `[AI ERP Brain] ${title}`, message: message ?? title, path: '/ai-erp-brain', label: 'عرض لوحة AI' });
  }

  /** Every check, each fault in the list of alerts, and the last answers kept for the page. Answers how many alerts it made. */
  async think(keptMinutes: number): Promise<number> {
    const of = (name: string) => `App\\Services\\AiErpBrain\\${name}`;
    const ran_at = this.stamp();
    const health = await this.health();
    const faults: [keyof typeof health, Severity, string][] = [['database', 'critical', 'Database health check failed'], ['cache', 'warning', 'Cache health check failed'], ['storage', 'warning', 'Storage not writable']];
    for (const [part, severity, title] of faults) if (health[part].error) await this.record('health', severity, title, health[part].error, health[part], of('SystemHealthService'));
    let made = 0;
    const issues = await this.modules();
    for (const issue of issues) { await this.record('module_audit', 'warning', `Module audit: ${issue.module}`, issue.message, issue, of('ModuleAuditService')); made += 1; }
    const tell = async (found: Finding[], category: string, title: string, source: string) => { for (const { tenant, ...finding } of found) { await this.record(category, 'error', `${title}: ${finding.type}`, finding.message, { ...finding }, of(source), tenant); made += 1; } };
    const accounting = await this.accounting();
    await tell(accounting, 'accounting', 'Accounting', 'AccountingIntelligenceService');
    // Laravel also means to list large expenses and custodies, by a column that neither table has: it never finds any.
    const integrity = await this.integrity();
    await tell(integrity, 'data_integrity', 'Data integrity', 'DataIntegrityService');
    const plain = (found: Finding[]) => ({ ok: !found.length, findings: found.map(({ tenant: _tenant, ...finding }) => finding) });
    await web().cache.put(SUMMARY, { health, module_audit: { ok: !issues.length, issues }, accounting: plain(accounting), data_integrity: plain(integrity), alerts_created: made, ran_at }, keptMinutes * 60);
    return made;
  }

  async thoughts() {
    const { db } = context();
    const [tables, unresolved, counted, last] = await Promise.all([
      db.$queryRaw<{ name: string }[]>`select table_name as name from information_schema.tables where table_schema = current_schema() and table_type = 'BASE TABLE' order by 1`,
      db.ai_brain_alerts.findMany({ where: { resolved_at: null }, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], take: 30 }), db.ai_brain_alerts.groupBy({ by: 'severity', where: { resolved_at: null }, _count: true }), web().cache.load(SUMMARY),
    ]);
    const summary = Object.fromEntries(counted.map((row) => [row.severity, row._count]));
    const routes = ((web().req.app as unknown as { router: { stack: { route?: { path: string } }[] } }).router.stack).flatMap((layer) => (layer.route ? [layer.route.path] : []));
    const recommendations = [
      ...(summary.error || summary.critical ? [{ type: 'urgent', text: 'عرض التنبيهات ذات الأولوية وإصلاحها من لوحة AI.' }] : []), ...(summary.warning ? [{ type: 'warning', text: 'مراجعة التحذيرات في قائمة التنبيهات.' }] : []),
      ...(!counted.length && !(last as { alerts_created?: number } | null)?.alerts_created ? [{ type: 'ok', text: 'لا توجد مشاكل مكتشفة. استمر في تشغيل الفحص الدوري.' }] : []),
    ];
    const projectIntelligence = {
      backend: { version: `Node ${process.versions.node}`, env: process.env.APP_ENV ?? 'production', debug: this.env.debug, timezone: this.env.timezone, locale: 'ar' }, routes: { total_named: routes.length },
      database: { driver: 'pgsql', tables: tables.map((table) => table.name), table_count: tables.length }, captured_at: this.stamp(),
    };
    return { projectIntelligence, alertSummary: summary, unresolvedAlerts: unresolved, lastRun: last, recommendations };
  }

  // The other page: figures measured every few minutes, and a round each night.

  private measured = async (rows: { category: string; name: string; value: number; meta: Prisma.InputJsonValue }[]) => { const now = this.now(); await context().db.autonomous_system_metrics.createMany({ data: rows.map((row) => ({ ...row, measured_at: now, created_at: now, updated_at: now })) }); };
  async measure() {
    const started = performance.now();
    await context().db.$queryRaw`select 1`;
    const latency = round(performance.now() - started);
    const { rss } = process.memoryUsage();
    const errors = await context().db.observability_error_logs.count({ where: { severity: { in: ['error', 'critical'] }, error_type: { not: 'FrontendError' }, created_at: { gte: this.ago(1) } } });
    await this.measured([
      { category: 'database', name: 'connection_ok', value: 1, meta: { connection: 'pgsql' } }, { category: 'database', name: 'ping_latency_ms', value: latency, meta: [] },
      { category: 'memory', name: 'memory_usage_bytes', value: rss, meta: [] }, { category: 'memory', name: 'peak_memory_bytes', value: process.resourceUsage().maxRSS * 1024, meta: [] },
      { category: 'backend_errors', name: 'recent_critical_error_count', value: Math.min(errors, 9999), meta: { source: 'observability_error_logs' } },
    ]);
  }

  /** One open alert of a name at a time. */
  private async warn(severity: Severity, category: string, title: string, description: string, details: Prisma.InputJsonObject) {
    const { db } = context();
    if (await db.autonomous_system_alerts.count({ where: { status: 'open', category, title } })) return;
    const now = this.now();
    await db.autonomous_system_alerts.create({ data: { severity, category, title, description, context: details, status: 'open', created_at: now, updated_at: now } });
  }

  async round() {
    const { db } = context();
    await this.measure();
    const entries = (await this.entries()).filter((entry) => entry.status === 'posted');
    for (const { id, entry_number: number } of entries.filter((entry) => round(Number(entry.debit) - Number(entry.credit)) !== 0)) {
      await this.warn('critical', 'accounting', 'قيد غير متوازن', `قيد رقم ${id} (مسلسل: ${number}) غير متوازن.`, { journal_entry_id: Number(id), entry_number: number });
      await this.warn('critical', 'accounting', 'قيد محاسبي غير متوازن', `القيد #${number} (ID: ${id}) غير متوازن (مدين ≠ دائن).`, { journal_entry_id: Number(id) });
    }
    const lost = await this.count('invoices', sql`t.client_id is not null and not exists (select 1 from clients c where c.id = t.client_id)`);
    if (lost) await this.warn('warning', 'error_detection', 'فواتير مرتبطة بعملاء محذوفين', `عدد الفواتير التي تشير لعملاء غير موجودين: ${lost}`, { count: lost });
    // Two companies may well use the same number.
    const twice = await db.$queryRaw<{ entry_number: string; n: bigint }[]>`select e.entry_number, count(*) as n from journal_entries e where ${this.scope.rows('journal_entries', 'e')} and e.entry_number <> '' group by e.tenant_id, e.entry_number having count(*) > 1 order by 1`;
    for (const { entry_number: number, n } of twice) await this.warn('warning', 'accounting', 'رقم قيد مكرر', `رقم القيد ${number} مكرر ${n} مرات.`, { entry_number: number });
    const wrong = await db.audit_logs.count({ where: { model_type: 'auth', action: 'login_failed', created_at: { gte: this.ago(1) } } });
    if (wrong >= 10) await this.warn('warning', 'security', 'محاولات تسجيل دخول فاشلة متعددة', `عدد محاولات تسجيل الدخول الفاشلة خلال الساعة الماضية: ${wrong}`, { count: wrong, threshold: 10 });
    const refused = await db.audit_logs.count({ where: { action: { contains: 'denied', mode: 'insensitive' }, created_at: { gte: this.ago(1) } } });
    if (refused >= 20) await this.warn('info', 'security', 'ارتفاع في طلبات الوصول المرفوض', `عدد أحداث الوصول المرفوض خلال الساعة الماضية: ${refused}`, { count: refused });
    await db.autonomous_system_metrics.deleteMany({ where: { measured_at: { lt: this.ago(24 * 7) } } });
    await this.insights();
    const now = this.now();
    const data = { value: this.stamp(), meta: { results_keys: ['monitoring', 'error_detection', 'accounting', 'security', 'performance', 'insights'] }, updated_at: now };
    await db.autonomous_system_config.upsert({ where: { key: 'last_run_at' }, create: { key: 'last_run_at', ...data, created_at: now }, update: data });
    await web().cache.forget('autonomous_system_config_last_run_at');
  }

  private async insights() {
    const { db } = context();
    const since = { created_at: { gte: this.ago(24) } };
    const [logins, people, events] = await Promise.all([db.audit_logs.count({ where: { model_type: 'auth', action: 'login', ...since } }), db.users.count({ where: { deleted_at: null } }), db.audit_logs.count({ where: since })]);
    const [invoices] = await db.$queryRaw<{ n: bigint; total: Prisma.Decimal; unpaid: Prisma.Decimal }[]>`select count(*) as n, coalesce(sum(t.total * t.exchange_rate), 0) as total, coalesce(sum(t.total * t.exchange_rate) filter (where t.status not in ('paid', 'cancelled')), 0) as unpaid from invoices t where ${this.scope.rows('invoices', 't')}`;
    const [count, total, unpaid] = [Number(invoices!.n), Number(invoices!.total), Number(invoices!.unpaid)];
    const money = (value: number) => value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ratio = people ? Math.round((logins / people) * 1000) / 10 : 0;
    const now = this.now();
    await db.autonomous_system_insights.createMany({ data: [
      { type: 'usage_pattern', module: 'auth', title: 'نشاط تسجيل الدخول (24 ساعة)', summary: `تسجيلات دخول: ${logins}، إجمالي المستخدمين: ${people}، نسبة النشاط تقريباً: ${ratio}%`, data: { logins_24h: logins, users_total: people, active_ratio: ratio }, priority: 'normal' },
      { type: 'trend', module: 'finance', title: 'ملخص الفواتير', summary: `عدد الفواتير: ${count}، إجمالي الإيرادات: ${money(total)}، مبلغ غير مسدد: ${money(unpaid)}`, data: { invoices_count: count, total_revenue: total, unpaid_total: unpaid }, priority: unpaid > total * 0.5 ? 'high' : 'normal' },
      { type: 'trend', module: 'audit', title: 'نشاط النظام (24 ساعة)', summary: `عدد الأحداث المسجلة: ${events}`, data: { audit_events_24h: events }, priority: 'low' },
    ].map((row) => ({ ...row, generated_at: now, created_at: now, updated_at: now })) });
  }

  async condition() {
    const { db } = context();
    const open = { status: 'open' };
    const hour = { measured_at: { gte: this.ago(1) } };
    const last = async (category: string, name: string) => Number((await db.autonomous_system_metrics.findFirst({ where: { category, name, ...hour }, orderBy: [{ measured_at: 'desc' }, { id: 'desc' }] }))?.value ?? 0);
    const [alerts, critical, pages, rows, insights, kept, repairs, recent] = await Promise.all([
      db.autonomous_system_alerts.count({ where: open }), db.autonomous_system_alerts.count({ where: { ...open, severity: 'critical' } }), db.autonomous_system_metrics.aggregate({ where: { category: 'frontend_errors', ...hour }, _sum: { value: true } }),
      db.$queryRaw<object[]>`select * from autonomous_system_alerts where status = 'open' order by case severity when 'critical' then 1 when 'warning' then 2 else 3 end, id limit 20`, db.autonomous_system_insights.findMany({ orderBy: [{ generated_at: 'desc' }, { id: 'desc' }], take: 10 }),
      db.autonomous_system_config.findUnique({ where: { key: 'last_run_at' } }), db.autonomous_system_repair_logs.findMany({ orderBy: [{ created_at: 'desc' }, { id: 'desc' }], take: 10 }), db.autonomous_system_metrics.findMany({ where: hour, orderBy: [{ measured_at: 'desc' }, { id: 'desc' }], take: 15 }),
    ]);
    return {
      health: {
        database_ok: (await last('database', 'connection_ok')) === 1, critical_errors_last_hour: await last('backend_errors', 'recent_critical_error_count'), frontend_errors_last_hour: Math.trunc(Number(pages._sum.value ?? 0)),
        open_alerts: alerts, critical_alerts: critical, status: critical ? 'critical' : alerts ? 'warning' : 'healthy',
      },
      alerts: rows, insights, lastRunAt: kept?.value ?? null, repairLogs: repairs, recentMetrics: recent.map((row) => ({ category: row.category, name: row.name, value: Number(row.value), measured_at: iso8601(this.env.timezone, row.measured_at) })),
    };
  }
}
