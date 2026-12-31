import { Controller, Get, Res } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText, timeAgo } from '../../common/dates';
import { RedirectTo } from '../../web/web-errors';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { all, ClientScope, Sql } from '../clients/client-scope';
import { addDays, Day } from '../finance/days';
import { asked, OPEN_ORDERS } from '../inventory/lookups';
import { StockService } from '../inventory/stock.service';
import { SHORT, Studies } from '../technical-office/studies.service';
import { Boards } from './boards.service';

const { sql, join } = Prisma;
const VIEW = 'dashboard.view';
const ROLES: Record<string, string> = {
  superadmin: 'مدير عام', admin: 'مدير النظام', staff: 'موظف إداري', employee: 'موظف', client: 'عميل', partner: 'شريك', sales: 'مبيعات', moderator: 'مشرف تسويق', technical_office: 'مكتب فني', site_engineer: 'مهندس موقع', owner_secretary: 'سكرتيرة المالك',
  designer_2d: 'مصمم 2D', designer_3d: 'مصمم 3D', accountant: 'محاسب',
};
const NEWS_DAYS = 29;
const NEWS = 8;
const read = <T>(query: Sql) => context().db.$queryRaw<T[]>(query);
interface News { type: string; title: string | null; description: string | null; at: Date }

/** The first page after signing in: App\Services\DashboardService. The figures it also sent that no screen reads are left out, and nothing is kept from an earlier visit. */
@Controller('dashboard')
@Screen('signed-in')
export class DashboardController {
  constructor(private readonly web: WebService, private readonly boards: Boards, private readonly scope: ClientScope, private readonly studies: Studies, private readonly stock: StockService) {}

  @Get() @RequirePermission(VIEW)
  async index(@Res() _res: Response) {
    const user = currentUser();
    if (user.homePath !== '/dashboard') throw new RedirectTo(user.homePath);
    const date = this.pastDay();
    const [finance, contracts] = [this.boards.seesFinance(), this.boards.seesContracts()];
    return this.web.page('pages/dashboards/crm', {
      ...(date && { asOf: date }), userRole: user.role, roleLabel: ROLES[user.role] ?? 'مستخدم', canViewContracts: contracts, canViewFinance: finance, contractsStats: await this.boards.contracts(date) ?? (date ? null : { active_contracts: 0, total_revenue: 0 }),
      activityTimeline: finance ? await this.news(date ?? this.boards.today()) : [], boards: await this.boards.build(date), ...(await this.live(date)),
      ...(!date && { employeeStats: await this.own(), enabledModules: await this.modules(), dashboardCacheVersion: await this.version(), dashboardBroadcastTenantKey: String(user.tenantId ?? 0) }),
    });
  }

  @Get('updates') @RequirePermission(VIEW)
  async updates(@Res() _res: Response) {
    return this.web.json({ version: await this.version(), live: await this.live(null) }, 200, { 'Cache-Control': 'no-store, private' });
  }

  /** Counts up with every change of the figures, and the open page reads them again. */
  private async version() { return (await web().cache.get('dashboard_cache_version')) ?? 0; }
  /** An earlier day of the address. Today, a day to come or anything else is the page as it stands. */
  private pastDay(): Day | null {
    const date = asked('date'); const time = /^\d{4}-\d{2}-\d{2}$/.test(date) ? new Date(`${date}T00:00:00Z`) : null;
    if (!time || Number.isNaN(time.getTime())) return null;
    const day = dayText(time);
    return day >= '2000-01-01' && day < this.boards.today() ? day : null;
  }

  /** The user's own day at work, and everyone's for those who may see it. */
  private async live(date: Day | null) {
    const user = currentUser(); const { db } = context();
    const records = user.can('hr.attendance.create') || user.can('hr.attendance.checkin'); const everyone = user.can('hr.attendance.view_all');
    const day = date ?? this.boards.today(); const mine = { user_id: user.id, date: new Date(day) };
    const record = await db.attendances.findFirst({ where: { ...mine, deleted_at: null } });
    // One left open on an earlier day is not open now.
    const open = date ? null : await db.attendance_logs.findFirst({ where: { ...mine, check_out_at: null }, orderBy: { check_in_at: 'desc' } });
    const at = (time: Date | null) => time && this.scope.iso(new Date(`${this.boards.today()}T${time.toISOString().slice(11)}`));
    const [all] = everyone ? await read<{ present: bigint; incomplete: bigint; minutes: bigint }>(sql`select count(*) filter (where check_in is not null) as present, count(*) filter (where status = 'incomplete') as incomplete,
      coalesce(sum(total_hours) filter (where check_in is not null), 0) as minutes from attendances a where ${this.scope.own('a')} and a.deleted_at is null and a.date = ${day}::date`) : [];
    return {
      canRecordAttendance: records, canViewAttendanceSummary: everyone, attendanceToday: record && records ? { check_in: at(record.check_in), check_out: at(record.check_out), status: record.status } : null,
      hasOpenSessionToday: open !== null, todayWorkSeconds: (record?.total_hours ?? 0) * 60, openSessionStart: open && this.scope.iso(open.check_in_at),
      attendanceSummaryToday: all ? { date: day, present_count: all.present, incomplete_count: all.incomplete, total_worked_minutes: all.minutes } : null,
    };
  }

  private async own() {
    const user = currentUser(); const { db } = context();
    if (user.isAdmin || !['employee', 'staff'].includes(user.role)) return null;
    const [tasks] = await read<{ all: bigint; done: bigint; open: bigint }>(sql`select count(*) as all, count(*) filter (where t.status = 'completed') as done, count(*) filter (where t.status in ('todo', 'in_progress')) as open ${this.boards.tasksOf()}`);
    const balance = await db.leave_balances.aggregate({ where: { user_id: user.id, year: Number(this.boards.today().slice(0, 4)) }, _sum: { remaining: true } });
    return {
      my_tasks_count: tasks!.all, my_tasks_completed: tasks!.done, my_tasks_pending: tasks!.open, leaves_balance: balance._sum.remaining ?? 0,
      leaves_pending: await db.leaves.count({ where: { user_id: user.id, status: { in: ['pending', 'under_review'] }, deleted_at: null } }),
    };
  }

  /** Modules that have no card or list of their own on the page. */
  private async modules() {
    const user = currentUser();
    const count = async (from: Sql) => Number((await read<{ n: bigint }>(sql`select count(*) as n ${from}`))[0]!.n);
    const live = (alias: string) => all(this.scope.own(alias), sql`${Prisma.raw(alias)}.deleted_at is null`);
    const known: [key: string, label: string, route: string, icon: string, color: string, permissions: string[], stats: () => Promise<[string, number][]>][] = [
      ['technical_office', 'المكتب الفني', 'technical-office.overview', 'tabler-building-factory-2', 'primary', ['workflow.materials.view', 'workflow.materials.manage'], async () => {
        const { db } = context(); const own = { ...this.stock.own(), ...(await this.studies.own()) };
        return [['طلبات دراسة', (await this.studies.openClients()).length], ['نواقص', await db.client_materials.count({ where: { ...own, ...SHORT } })], ['أوامر توريد مفتوحة', await db.supply_orders.count({ where: { ...own, status: { in: OPEN_ORDERS } } })]];
      }],
      ['hr', 'الموارد البشرية', 'hr.index', 'tabler-users-group', 'info', ['hr.dashboard.view', 'hr.employees.view'], async () => [
        ['موظفون نشطون', await count(sql`from users u where ${live('u')} and u.status = 'active'`)], ['حضور اليوم', await count(sql`from attendances a where ${live('a')} and a.date = ${this.boards.today()}::date and a.check_in is not null`)],
      ]],
      ['assets', 'الأصول', 'assets.index', 'tabler-device-desktop', 'info', ['assets.main.view'], async () => [['إجمالي الأصول', await count(sql`from assets join inventory_items on inventory_items.id = assets.inventory_item_id where assets.deleted_at is null and ${this.stock.itemsSql(true)}`)]]],
      ['custodies', 'العهد', 'custodies.index', 'tabler-briefcase', 'info', ['finance.custodies.view'], async () => [
        ['مفتوحة', await count(sql`from custodies c where ${live('c')} and c.status in ('pending_accountant_approval', 'pending_admin_approval', 'approved')`)], ['إجمالي', await count(sql`from custodies c where ${live('c')}`)],
      ]],
    ];
    const shown = known.filter(([, , , , , permissions]) => permissions.some((slug) => user.can(slug)));
    return Promise.all(shown.map(async ([key, label_ar, route, icon, color, , stats]) => ({ key, label_ar, route, icon, color, stats: (await stats()).map(([label, value]) => ({ label, value })) })));
  }

  /** What happened in the thirty days up to this one, the latest first. A company with none written down gets its newest papers. */
  private async news(day: Day) {
    const { tenantId } = currentUser(); const [from, to] = [sql`${addDays(day, -NEWS_DAYS)}::date`, sql`${addDays(day, 1)}::date`];
    const projects = currentUser().can('work.projects.view');
    const types = ['invoice', 'payment', 'task', ...(projects ? ['project'] : []), ...(this.boards.seesContracts() ? ['contract'] : [])];
    let rows = tenantId === null ? [] : await read<News>(sql`select type, payload->>'title' as title, payload->>'description' as description, created_at as at from dashboard_event_feed
      where tenant_id = ${tenantId} and created_at >= ${from} and created_at < ${to} and type in (${join(types)}) order by created_at desc, id desc limit ${NEWS}`);
    if (!rows.length) {
      const visible = await this.scope.base();
      const client = (alias: string) => sql`coalesce((select clients.name from clients where clients.id = ${Prisma.raw(alias)}.client_id and ${visible}), 'غير محدد')`;
      const live = (alias: string) => all(this.scope.own(alias), sql`${Prisma.raw(alias)}.deleted_at is null`);
      rows = await read<News>(sql`select * from (
        (select 'invoice' as type, 'فاتورة جديدة: ' || coalesce(i.invoice_number, 'N/A') as title, 'فاتورة للعميل: ' || ${client('i')} as description, i.created_at as at from invoices i where ${live('i')} and i.created_at >= ${from} and i.created_at < ${to} order by i.created_at desc limit 5)
        union all (select 'payment', 'دفعة: ' || coalesce((select i.invoice_number from invoices i where i.id = p.invoice_id and ${live('i')}), 'N/A'), 'دفعة من العميل: ' || ${client('p')}, p.payment_date::timestamp from payments p
          where ${live('p')} and p.payment_date >= ${from} and p.payment_date < ${to} and p.status = 'completed' order by p.payment_date desc limit 5)
        ${projects ? sql`union all (select 'project', 'مشروع جديد: ' || j.name, 'العميل: ' || ${client('j')}, j.created_at from projects j where ${live('j')} and j.created_at >= ${from} and j.created_at < ${to} order by j.created_at desc limit 3)` : Prisma.empty}
      ) news order by at desc limit ${NEWS}`);
    }
    return rows.map(({ type, title, description, at }) => ({ type, title: title ?? '', description: description ?? '', date: timeAgo(at, this.scope.now()) }));
  }
}
