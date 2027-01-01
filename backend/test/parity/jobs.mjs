// The timed work: each job runs once on Laravel and once on NestJS, from two copies of one database, and what they wrote is compared.
// Needs LARAVEL_DB, NEST_DB (both with seed-jobs.sql), LARAVEL_STORE and NEST_STORE, with the settings of both systems around it.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { existsSync, readdirSync, readFileSync, rmSync } from 'node:fs';
import { test } from 'node:test';

const { LARAVEL_DB, NEST_DB, LARAVEL_STORE, NEST_STORE, DIST = 'dist' } = process.env;
const sql = (db, text) => execFileSync('psql', [db, '-At', '-v', 'ON_ERROR_STOP=1', '-c', text], { encoding: 'utf8' }).trim();
const laravel = (...command) => execFileSync('php', ['-d', 'variables_order=EGPCS', '../artisan', ...command], { env: { ...process.env, DB_DATABASE: new URL(LARAVEL_DB).pathname.slice(1), LARAVEL_STORAGE_PATH: LARAVEL_STORE }, encoding: 'utf8' });
const nest = (...command) => execFileSync('node', [`${DIST}/src/job.js`, ...command], { env: { ...process.env, DATABASE_URL: NEST_DB, LARAVEL_STORAGE_PATH: NEST_STORE }, encoding: 'utf8' });
const both = (text) => assert.deepEqual(sql(NEST_DB, text).split('\n'), sql(LARAVEL_DB, text).split('\n'));
/** What people were told, oldest first. Ids and times are each system's own. */
const told = (where = 'true') => `select notifiable_id, type, (data::jsonb)::text, read_at from notifications where created_at > now() at time zone 'Africa/Cairo' - interval '10 minutes' and notifiable_id <> 10 and ${where} order by notifiable_id, data::text`;
const clear = () => { for (const db of [LARAVEL_DB, NEST_DB]) sql(db, 'delete from notifications'); };

for (const [name, command, ...checks] of [
  ['task-deadlines', 'notifications:task-deadlines'],
  ['project-renewals', 'projects:notify-renewals', 'select id, renewal_reminded_at is null from projects order by id'],
  ['document-renewals', 'notifications:client-document-renewals', 'select id, renewal_week_before_notified_at is null, renewal_due_notified_at is null from client_documents order by id'],
  ['file-renewals', 'notifications:client-file-renewals', 'select id, renewal_week_before_notified_at is null, renewal_due_notified_at is null from client_files order by id'],
  ['overdue-invoices', 'notifications:overdue-invoices'],
  ['events', 'calendar:send-reminders'],
  ['ended-events', 'calendar:notify-missed'],
]) test(name, () => {
  clear();
  // The other company's work is counted for everyone in Laravel, and only for its own people here.
  const own = (db, work) => { if (['task-deadlines', 'overdue-invoices'].includes(name)) for (const table of ['tasks', 'invoices']) sql(db, `update ${table} set deleted_at = now() where tenant_id = 2`); work(); };
  own(LARAVEL_DB, () => laravel(command)); own(NEST_DB, () => nest(name));
  assert.ok(Number(sql(NEST_DB, 'select count(*) from notifications')) > 0, 'nobody was told');
  both(told());
  for (const check of checks) both(check);
  // A second run tells nobody again.
  if (name === 'overdue-invoices') return;
  clear(); nest(name);
  assert.equal(sql(NEST_DB, 'select count(*) from notifications'), '0');
});

test('each company hears of its own', () => {
  clear();
  for (const db of [LARAVEL_DB, NEST_DB]) sql(db, 'update users set deleted_at = null where id = 10');
  sql(NEST_DB, "update invoices set deleted_at = null, due_date = current_date - 5, status = 'sent' where tenant_id = 2");
  nest('overdue-invoices');
  const count = (tenant) => sql(NEST_DB, `select count(*) from invoices where deleted_at is null and due_date < (now() at time zone 'Africa/Cairo')::date and status not in ('paid', 'cancelled') and tenant_id = ${tenant}`);
  for (const [person, tenant] of [[10, 2], [1, 1]]) assert.equal(sql(NEST_DB, `select data::jsonb ->> 'message' from notifications where notifiable_id = ${person}`), `يوجد ${count(tenant)} فاتورة متأخرة السداد.`);
  sql(NEST_DB, 'update invoices set deleted_at = now() where tenant_id = 2');
});

test('figures', () => {
  for (const db of [LARAVEL_DB, NEST_DB]) sql(db, 'delete from dashboard_daily_rollups; delete from dashboard_daily_metrics where stat_date > current_date - 400');
  laravel('dashboard:rebuild-rollups'); laravel('tinker', '--execute=app(App\\Services\\Dashboard\\DashboardDailyMetricsService::class)->rebuild();'); nest('figures');
  const rows = 'select tenant_id, client_id, stat_date, invoices_created_count, invoices_created_total, payments_completed_sum from dashboard_daily_rollups order by 1, 3';
  assert.ok(sql(NEST_DB, rows)); both(rows);
  both('select tenant_id, stat_date, tasks_completed_count, invoices_created_count, invoices_total, payments_total, revenue_sum from dashboard_daily_metrics order by 1, 2');
});
test('counters', () => { laravel('dashboard:reconcile-work-counters'); nest('counters'); both("select (to_jsonb(c) - 'id' - 'updated_at' - 'created_at' - 'reconciled_at')::text from tenant_work_counters c order by tenant_id"); });
test('permissions', () => {
  laravel('permissions:sync'); nest('permissions');
  both('select slug, name, name_ar, module, description, description_ar, is_active, deleted_at is null from permissions order by slug');
  both('select r.slug, p.slug from role_permission rp join roles r on r.id = rp.role_id join permissions p on p.id = rp.permission_id order by 1, 2');
});
test('wrong passwords', () => { laravel('observability:security-scan'); nest('sign-ins'); both('select type, severity, title, message, context::jsonb, acknowledged from observability_system_alerts order by id'); });
test('brain', () => {
  clear();
  for (const db of [LARAVEL_DB, NEST_DB]) sql(db, "delete from ai_brain_alerts; update journal_entries set total_debit = total_debit + 5 where id = (select min(id) from journal_entries where status = 'posted'); update expenses set amount = 12345.5 where id = (select min(id) from expenses where deleted_at is null)");
  laravel('ai-erp-brain:run', '--dashboard'); nest('brain');
  const rows = 'select category, severity, title, message, meta::jsonb, source from ai_brain_alerts order by title, message';
  assert.match(sql(NEST_DB, rows), /unbalanced_entry/); both(rows); both(told());
});
test('round', () => {
  for (const db of [LARAVEL_DB, NEST_DB]) sql(db, "delete from autonomous_system_alerts; delete from autonomous_system_insights; insert into audit_logs (model_type, model_id, action, created_at, updated_at) select 'auth', 0, 'login_failed', now() at time zone 'Africa/Cairo', now() at time zone 'Africa/Cairo' from generate_series(1, 6)");
  // Laravel's round also caches its settings, with this test's database in them.
  laravel('autonomous-system:run'); rmSync('../bootstrap/cache/config.php', { force: true }); nest('round'); nest('monitor');
  const alerts = 'select severity, category, title, description, context::jsonb, status from autonomous_system_alerts order by title';
  assert.ok(sql(NEST_DB, alerts)); both(alerts); both('select type, module, title, summary, data::jsonb, priority from autonomous_system_insights order by title');
  assert.equal(sql(NEST_DB, "select count(*) from autonomous_system_config where key = 'last_run_at'"), '1');
});
test('backup', () => {
  nest('backup');
  const folder = `${NEST_STORE}/app/backups`;
  const [made] = readdirSync(folder);
  assert.match(made, /^\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}$/);
  assert.match(readFileSync(`${folder}/${made}/database.sql`, 'utf8'), /PostgreSQL database dump complete/);
  assert.ok(existsSync(`${folder}/${made}/config/app.php`)); assert.ok(!existsSync(`${folder}/${made}/storage_app/backups`));
});

test('salaries of a month, asked for by hand', () => {
  const rows = "select user_id, year, month, base_salary, bonuses, deductions, overtime, net_salary, status, notes, processed_by, tenant_id, breakdown::jsonb from salaries where user_id <> 10 order by 1, 2, 3";
  const before = sql(NEST_DB, rows);
  const seen = nest('salaries', '--year=2026', '--month=10', '--dry-run'); assert.match(seen, /معروض لإنشاء/); assert.equal(sql(NEST_DB, rows), before, 'a dry run writes nothing');
  for (const force of [[], ['--force']]) {
    // Laravel turns approved and paid salaries back to waiting with --force. Here they stay.
    if (force.length) for (const db of [LARAVEL_DB, NEST_DB]) sql(db, "delete from salaries where year = 2026 and month = 10 and status <> 'pending'; update salaries set bonuses = 77 where year = 2026 and month = 10");
    laravel('hr:generate-monthly-salaries', '--year=2026', '--month=10', ...force); nest('salaries', '--year=2026', '--month=10', ...force); both(rows);
  }
  sql(NEST_DB, "update salaries set status = 'paid' where year = 2026 and month = 10"); nest('salaries', '--year=2026', '--month=10', '--force');
  assert.equal(sql(NEST_DB, "select count(*) from salaries where year = 2026 and month = 10 and status <> 'paid'"), '0');
  assert.throws(() => nest('salaries', '--month=13')); assert.throws(() => nest('salaries', '--company=nobody'));
});
test('leave balances of a year, asked for by hand', () => {
  laravel('leave:initialize-balances', '--year=2029', '--user_id=111'); laravel('leave:initialize-balances', '--year=2029'); nest('leave-balances', '--year=2029', '--user=111'); nest('leave-balances', '--year=2029');
  // Laravel gives everyone the leave types of every company, and leaves what was allotted at nothing.
  both('select b.user_id, b.leave_type_id, b.remaining, b.used from leave_balances b join leave_types t on t.id = b.leave_type_id join users u on u.id = b.user_id where b.year = 2029 and (t.tenant_id is null or t.tenant_id = u.tenant_id) order by 1, 2');
  assert.equal(sql(NEST_DB, 'select count(*) from leave_balances b join leave_types t on t.id = b.leave_type_id join users u on u.id = b.user_id where b.year = 2029 and (t.tenant_id <> u.tenant_id or b.total_allocated <> b.remaining or b.tenant_id is distinct from u.tenant_id)'), '0');
});
