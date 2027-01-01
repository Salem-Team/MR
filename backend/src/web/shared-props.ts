import { Inject, Injectable } from '@nestjs/common';
import { notifications as StoredNotice, Prisma } from '@prisma/client';
import type { Account } from '../auth/users.service';
import { UsersService } from '../auth/users.service';
import { context, web } from '../common/context';
import { iso8601, systemDateTime, timeAgo, wallClockNow } from '../common/dates';
import { ENV, Env } from '../config/env';
import { FinanceScope } from '../modules/finance/finance-scope';
import { Databases } from '../prisma/databases';
import adaptive from './adaptive-ux.json';
import { ShellService } from './shell';

const day = 86_400_000;
const FLASH = ['success', 'error', 'warning', 'export_feedback', 'export_dialog_title', 'portal_credentials', 'import_result', 'attendance_checkout_celebration'];
/** Depend on the host only, so they come with the page layout. */
const HOST_PROPS = ['appName', 'branding', 'locale', 'seo', 'footer_contact_infos', 'blog_section', 'tenant_modules'];

const inFinance = () => /^\/finance(\/|$)/.test(web().req.path);

type Lazy = () => unknown;

export const plain = (value: unknown, max: number) => {
  const text = typeof value === 'string' ? value : typeof value === 'number' ? String(value) : '';
  const clean = text.replace(/<\/?[a-z!?][^>]*>/gi, '').replace(/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/g, '').replace(/\s+/g, ' ').trim();
  return [...clean].slice(0, max).join('');
};
const oneOf = (value: unknown, allowed: string[], fallback: string) => (typeof value === 'string' && allowed.includes(value) ? value : fallback);
const LOCAL = ['localhost', '127.0.0.1', '[::1]'];

/** Stored notifications may hold anything: only links inside this system are kept. */
export function safeLink(value: unknown, appHost: string | null): string | null {
  const text = typeof value === 'string' ? plain(value, 1e9) : '';
  // Browsers read a backslash as a slash, so "/\\host" leaves the system like "//host".
  if (!text || /^\/[/\\]/.test(text)) return null;
  if (text.startsWith('/')) return [...text].slice(0, 2048).join('');
  if (!/^https?:\/\//i.test(text) || !appHost || !URL.canParse(text)) return null;
  const { hostname } = new URL(text);
  return hostname === appHost || (LOCAL.includes(hostname) && LOCAL.includes(appHost)) ? [...text].slice(0, 2048).join('') : null;
}

/** What HandleInertiaRequests sends with every screen. Each value is built only when the screen asks for it. */
@Injectable()
export class SharedProps {
  constructor(private readonly users: UsersService, private readonly shell: ShellService, private readonly databases: Databases, private readonly finance: FinanceScope, @Inject(ENV) private readonly env: Env) {}

  async build(): Promise<Record<string, Lazy>> {
    const { session, account } = web();
    const { page } = await this.shell.current();
    return {
      errors: () => this.errors(),
      ...Object.fromEntries(HOST_PROPS.filter((name) => name in page.props).map((name) => [name, () => page.props[name]])),
      auth: async () => ({ user: account && (await this.profile(account)) }),
      notifications: () => this.notifications(account),
      csrf_token: () => session.token,
      flash: () => {
        const bags = session.errorBags();
        return { ...Object.fromEntries(FLASH.map((name) => [name, session.get(name)])), errors: this.orEmptyList({ ...bags.default, ...bags.updatePassword }) };
      },
      attendance_today_snapshot: () => this.attendance(account),
      adaptive_ux: () => this.shortcuts(account),
      subscription_notice: () => this.subscription(account),
      finance_branches: () => (account && inFinance() ? this.finance.picker() : null),
      bank_account_options: () => this.banks(account),
    };
  }

  private orEmptyList = (value: object) => (Object.keys(value).length ? value : []);

  private errors() {
    const { session, req } = web();
    const bags = Object.fromEntries(Object.entries(session.errorBags()).map(([name, bag]) => [name, Object.fromEntries(Object.entries(bag).map(([field, list]) => [field, list[0]]))]));
    const wanted = req.get('x-inertia-error-bag');
    if (!bags.default) return bags;
    return wanted ? { [wanted]: bags.default } : bags.default;
  }

  async profile({ user }: Account) {
    const { db } = context();
    const [row, permissions, custodies, team, roadmap] = await Promise.all([
      db.users.findUniqueOrThrow({ where: { id: user.id }, select: {
        id: true, name: true, first_name: true, last_name: true, email: true, phone: true, profile_picture: true, status: true,
        last_activity_at: true, notify_project_chat: true, notification_preferences: true,
      } }),
      this.users.permissionSlugs(user),
      db.custodies.findFirst({ where: { employee_id: user.id, deleted_at: null, status: { not: 'rejected' }, ...(user.tenantId === null ? {} : { tenant_id: user.tenantId }) }, select: { id: true } }),
      db.users.findFirst({ where: { manager_id: user.id, deleted_at: null }, select: { id: true } }),
      this.seesRoadmap(user),
    ]);
    const { last_activity_at: seen, notification_preferences: preferences, ...profile } = row;
    return {
      ...profile,
      role: user.isSuperAdmin ? 'superadmin' : user.role,
      is_superadmin: user.isSuperAdmin, isSuperAdmin: user.isSuperAdmin, full_ui_access: user.hasFullAccess,
      is_online: seen !== null && wallClockNow(this.env.timezone).getTime() - seen.getTime() <= 5 * 60_000,
      notification_preferences: preferences !== null && typeof preferences === 'object' ? preferences : [],
      default_home_path: user.homePath, ...(user.role === 'client' && { client_id: user.clientId }),
      permissions, has_assigned_custodies: custodies !== null, has_team: team !== null, show_roadmap_nav: roadmap,
    };
  }

  private async seesRoadmap(user: Account['user']) {
    if (user.isAdmin || !user.hasRole('employee', 'staff', 'partner', 'branch_manager')) return true;
    const [task] = await context().db.$queryRaw<unknown[]>`
      select 1 from roadmap_task_assignees a join roadmap_tasks t on t.id = a.roadmap_task_id and t.deleted_at is null
      where a.user_id = ${user.id} and t.roadmap_id is not null limit 1`;
    return task !== undefined;
  }

  private async notifications(account: Account | null) {
    if (!account?.user.can('notifications.view')) return { notifications: [], unread_count: 0 };
    const mine = { notifiable_type: 'App\\Models\\User', notifiable_id: account.user.id };
    const { db } = context();
    const [rows, unread] = await Promise.all([
      db.notifications.findMany({ where: mine, orderBy: { created_at: 'desc' }, take: 15 }),
      db.notifications.count({ where: { ...mine, read_at: null } }),
    ]);
    return { notifications: rows.map(this.notice), unread_count: unread };
  }

  /** A stored notification as the bell and the list show it. */
  readonly notice = (row: Pick<StoredNotice, 'id' | 'data' | 'read_at' | 'created_at'>) => {
    const data = (row.data !== null && typeof row.data === 'object' && !Array.isArray(row.data) ? row.data : {}) as Record<string, unknown>;
    const icon = typeof data.icon === 'string' ? data.icon.trim() : '';
    return {
      id: row.id,
      type: oneOf(data.type, ['success', 'info', 'warning', 'error', 'activity', 'system', 'security'], 'activity'),
      title: plain(data.title, 500), message: plain(data.message, 2000),
      action_url: safeLink(data.action_url, this.env.web!.appHost), action_label: plain(data.action_label, 160),
      meta: data.meta !== null && typeof data.meta === 'object' ? data.meta : [],
      priority: oneOf(data.priority, ['low', 'normal', 'high', 'critical'], 'normal'),
      icon: /^[\w\-:.]{1,120}$/.test(icon) ? icon : null,
      read: row.read_at !== null,
      read_at: row.read_at && systemDateTime(row.read_at),
      created_at: row.created_at && systemDateTime(row.created_at),
      time_ago: row.created_at ? timeAgo(row.created_at, wallClockNow(this.env.timezone)) : '',
    };
  };

  private async attendance(account: Account | null) {
    if (!account || !(account.user.can('hr.attendance.checkin') || account.user.can('hr.attendance.create'))) return null;
    const now = wallClockNow(this.env.timezone);
    const logs = await context().db.attendance_logs.findMany({
      where: { user_id: account.user.id, date: new Date(now.toISOString().slice(0, 10)) }, orderBy: { check_in_at: 'asc' }, select: { check_in_at: true, check_out_at: true },
    });
    const text = (time: Date | null) => time && iso8601(this.env.timezone, time);
    const segments = logs.map((log) => ({
      check_in_at: text(log.check_in_at), check_out_at: text(log.check_out_at),
      duration_seconds: Math.max(0, Math.floor(((log.check_out_at ?? now).getTime() - log.check_in_at.getTime()) / 1000)),
    }));
    const open = segments.filter((s) => s.check_out_at === null).at(-1)?.check_in_at ?? null;
    return {
      first_check_in_at: segments[0]?.check_in_at ?? null,
      last_check_out_at: segments.filter((s) => s.check_out_at !== null).at(-1)?.check_out_at ?? null,
      total_worked_seconds: segments.reduce((sum, s) => sum + s.duration_seconds, 0),
      has_open_session: open !== null, open_session_since: open, segments,
    };
  }

  private async shortcuts(account: Account | null) {
    if (!account) return { enabled: false, context: 'regular', shortcuts: [], recent_paths: [], suggestions: [], friction: [], ui_mode: 'standard', role: '' };
    const { user } = account;
    const { db } = context();
    const role = user.role.trim().toLowerCase() || 'default';
    const boosts = adaptive.role_path_boost as Record<string, { path: string; boost: number; permission?: string | null }[]>;
    const counts = new Map<string, number>();
    for (const row of [...(boosts.default ?? []), ...(role === 'default' ? boosts.default ?? [] : boosts[role] ?? [])]) {
      if (!row.permission || user.can(row.permission)) counts.set(row.path, (counts.get(row.path) ?? 0) + row.boost);
    }
    const labels: Record<string, string> = adaptive.path_labels;
    const [row, open] = await Promise.all([
      db.users.findUniqueOrThrow({ where: { id: user.id }, select: { created_at: true } }),
      db.tasks.count({ where: { assigned_to: user.id, status: { not: 'completed' }, deleted_at: null, ...(user.tenantId === null ? {} : { tenant_id: user.tenantId }) } }),
    ]);
    const isNew = row.created_at !== null && wallClockNow(this.env.timezone).getTime() - row.created_at.getTime() < 14 * day;
    return {
      enabled: true,
      context: isNew ? 'new' : 'regular',
      shortcuts: [...counts].sort(([, a], [, b]) => b - a).slice(0, 5).map(([path, visits]) => ({ path, title: labels[path] ?? (path.replace(/^\/+|\/+$/g, '') || '/'), visits })),
      recent_paths: [],
      suggestions: [
        ...(isNew ? [{ id: 'onboarding_nav', message: 'ابدأ من «المشاريع» أو «المهام» لعرض عملك اليومي.', href: '/projects', tone: 'info' }] : []),
        ...(open > 0 ? [{
          id: 'open_tasks', href: '/work/tasks', tone: 'info',
          message: open === 1 ? 'لديك مهمة واحدة غير مكتملة — يمكنك متابعتها من قائمة المهام.' : `لديك ${open} مهام غير مكتملة — راجع قائمة المهام.`,
        }] : []),
      ],
      friction: [], ui_mode: isNew ? 'guided' : 'standard', role,
    };
  }

  private async subscription(account: Account | null) {
    const { company } = context();
    if (!company || !account?.user.isAdmin) return null;
    const registry = this.databases.registry();
    const [[row], settings] = await Promise.all([
      registry.$queryRaw<{ ends_at: string | null }[]>`select to_char(ends_at, 'YYYY-MM-DD') as ends_at from platform_tenants where slug = ${company.slug}`,
      registry.$queryRaw<{ key: string; value: unknown }[]>`select key, value from platform_settings`,
    ]);
    if (!row?.ends_at) return null;
    const setting = (key: string, fallback: unknown) => settings.find((s) => s.key === key)?.value ?? fallback;
    const today = new Date(wallClockNow(this.env.timezone).toISOString().slice(0, 10));
    const left = Math.round((new Date(row.ends_at).getTime() - today.getTime()) / day) + 1;
    if (!setting('notify_tenants', true) || left > Number(setting('warn_days', 14))) return null;
    const contact = [setting('support_phone', ''), setting('support_email', '')].filter(Boolean).join(' أو ');
    return { ends_at: row.ends_at, days_left: left, grace_left: Math.max(0, left + Number(setting('grace_days', 0))), contact: contact ? `للتواصل: ${contact}` : null };
  }

  private async banks(account: Account | null) {
    if (!account) return [];
    const tenant = account.user.tenantId;
    const rows = await context().db.$queryRaw<{ value: number; account_name: string; bank_name: string }[]>`
      select b.id::int as value, b.account_name, b.bank_name from bank_accounts b join chart_of_accounts a on a.id = b.account_id and a.deleted_at is null
      where b.deleted_at is null and b.status = 'active' and b.kind = 'bank' and (${tenant}::bigint is null or b.tenant_id is null or b.tenant_id = ${tenant}::bigint) and ${inFinance() ? this.finance.limit('bank_accounts', this.finance.locked(account.user), 'b') : Prisma.sql`true`}
      order by b.account_name`;
    return rows.map((row) => ({ value: row.value, title: `${row.account_name} - ${row.bank_name}`.replace(/^[ -]+|[ -]+$/g, '') }));
  }
}
