// The first page after signing in, as it stands and as it stood on earlier days, and what an open page asks for. Needs seed-dashboard.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, part, visits } from './steps.mjs';

// Figures that Laravel sends though the page reads none of them.
const UNREAD = 'canViewClients|canViewProjects|canViewTasks|clientInvoicesCount|clientsStats|projectsStats|tasksStats|\\w+Change|activeProjects|weekly\\w+|revenueGrowth\\w*|recentTransactions|total(Revenue|Orders|Sales)|periodLabel|salesTrend\\w*|paymentsChartPeriodTotal|projectEarnings\\w*|projectStatusData|dashboardSnapshotSchemaVersion|todaySessions';
// Laravel stops putting the stages of an earlier day back at the first change of a client the user does not see on that day. `stages` compares without such clients.
const WRONG_STAGES = /\.boards\.clients\.(pipeline|late_follow_ups)/;
const { people, enter, view } = visits({ other: ['then', 'once'].includes(process.env.ONLY) ? [WRONG_STAGES] : [], hidden: [new RegExp(`\\.props\\.(${UNREAD})(\\.|$)`), /\.live\.todaySessions/, /\.contractsStats\.(total_contracts|expired_contracts)$/, /\.boards\.tasks\.completed$/, /\.activityTimeline\.\d+\.(date_raw|status|amount)$/, /employeeStats\.attendance_today$/] });
const CARDS = ['clients', 'work_projects', 'work_tasks', 'work_contracts', 'finance', 'warehouses', 'hr_attendance'];
/** The page leaves these modules out. */
const tidy = (body) => { const { props } = body ?? {}; if (props?.enabledModules) props.enabledModules = props.enabledModules.filter(({ key }) => !CARDS.includes(key)); };
const WHO = ['super', 'admin', 'director', 'blindpm', 'looker', 'tasker', 'lead1', 'finboss', 'finblind', 'finbranch', 'finview', 'crmboss', 'crmbranch', 'clientsonly', 'stockboss', 'stockbranch', 'hrboss', 'techboss', 'mathead', 'repall', 'repbranch', 'moda', 'worker', 'tech'];
test('sign in', async () => {
  // Who sees only the clients they work with counts those alone, and not deleted ones or those of another company.
  both(`update users set role = 'site_engineer', permissions = (coalesce(permissions::jsonb, '[]') || '["dashboard.view","clients.view"]')::json where name = 'tech';
    update clients set assigned_to = (select id from users where name = 'tech') where id % 3 = 0 or tenant_id is distinct from 1 or deleted_at is not null`);
  await enter(...WHO);
});
const look = async (t, who, paths) => { for (const path of paths) await view(t, who, path, 'inertia', tidy); };
const half = WHO.length / 2;

part('now', async (t) => { for (const who of WHO.slice(0, half)) await look(t, who, ['/dashboard']); });
part('more', async (t) => { for (const who of WHO.slice(half)) await look(t, who, ['/dashboard']); });
part('updates', async (t) => { for (const who of WHO) await view(t, who, '/dashboard/updates', 'json'); });
part('then', async (t) => { for (const who of WHO.slice(0, half)) await look(t, who, ['2026-12-20', '2026-11-25'].map((date) => `/dashboard?date=${date}`)); for (const date of ['2026-10-10', '2025-05-05', '1999-01-01', '2030-01-01', '2026-02-31', 'x', '']) await look(t, 'super', [`/dashboard?date=${date}`]); });
part('once', async (t) => { for (const who of WHO.slice(half)) await look(t, who, ['2026-12-31', '2026-12-05'].map((date) => `/dashboard?date=${date}`)); });
part('papers', async (t) => { both('delete from dashboard_event_feed'); for (const who of ['super', 'finboss', 'finbranch', 'finview', 'repall']) await look(t, who, ['/dashboard', '/dashboard?date=2026-12-20']); });

part('stages', async (t) => {
  both("delete from audit_logs where action = 'lead_status_changed' and model_id not in (select id from clients where created_at < '2026-10-11' and deleted_at is null)");
  for (const date of ['2026-10-10', '2026-11-01', '2026-11-25', '2026-12-20']) await look(t, 'super', [`/dashboard?date=${date}`]);
});

if (process.env.ONLY === 'better') part('better', async (t) => {
  await t.test('a change shows at once', async () => {
    const read = async () => (await people.super[1].send('GET', '/dashboard')).body.props.boards.tasks.open; const before = await read();
    both("insert into tasks (name, status, priority, project_id, tenant_id, created_at, updated_at) values ('مهمة جديدة', 'todo', 'low', 401, 1, now(), now())"); assert.equal(await read(), before + 1);
  });
});
