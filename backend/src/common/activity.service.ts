import { Inject, Injectable, Logger } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import { ENV, Env } from '../config/env';
import { context, web } from './context';
import { wallClockNow } from './dates';

type Json = Record<string, unknown> | null;
const json = (value: Json) => (value === null ? Prisma.DbNull : (value as Prisma.InputJsonValue));

/** Same names as UserSecurityActivityService: the security page lists rows from both servers together. */
export function deviceLabel(agent: string): string {
  if (!agent) return 'جهاز غير معروف';
  const browsers: [RegExp, string][] = [[/Edg\/[\d.]+/i, 'Microsoft Edge'], [/OPR\/|Opera\//i, 'Opera'], [/Chrome\/[\d.]+/i, 'Chrome'], [/Firefox\/[\d.]+/i, 'Firefox'], [/Safari\/[\d.]+/i, 'Safari']];
  const browser = browsers.find(([pattern]) => pattern.test(agent))?.[1] ?? 'متصفح غير معروف';
  const android = /Android\s*([\d.]+)?/i.exec(agent);
  const systems: [boolean, string][] = [
    [/Windows NT 1[01]\./i.test(agent), 'Windows 10/11'], [/Windows NT 6\.3/i.test(agent), 'Windows 8.1'], [/Windows NT 6\.1/i.test(agent), 'Windows 7'],
    [android !== null, `Android${android?.[1] ? ` ${android[1]}` : ''}`], [/iPad/i.test(agent), 'iPadOS / iOS'], [/iPhone|iPod/i.test(agent), 'iOS'],
    [/Mac OS X/i.test(agent), 'macOS'], [/Linux/i.test(agent), 'Linux'],
  ];
  return `${browser} — ${systems.find(([match]) => match)?.[1] ?? 'نظام غير معروف'}`;
}

/** The audit trail. A failed write is logged but never undoes the action it describes, as in Laravel. */
@Injectable()
export class ActivityService {
  private readonly log = new Logger('Activity');

  constructor(@Inject(ENV) private readonly env: Env) {}

  private async attempt(work: () => Promise<unknown>) {
    try { await work(); } catch (error) { this.log.error(error instanceof Error ? error.stack : String(error)); }
  }

  audit(row: { type: string; id: number | bigint; action: string; before?: Json; after?: Json; description: string | null; userId?: bigint | null }) {
    const { db, user } = context();
    const { ip, agent } = web();
    const now = wallClockNow(this.env.timezone);
    const userId = row.userId === undefined ? user?.id || null : row.userId;
    return this.attempt(async () => {
      // Empty for the sign-in itself, as in Laravel: nobody is signed in yet at that moment.
      const actor = user ? await db.users.findFirst({ where: { id: user.id, deleted_at: null }, select: { name: true } }) : null;
      await db.audit_logs.create({ data: {
        model_type: row.type, model_id: BigInt(row.id), action: row.action, user_id: userId, user_name: actor?.name ?? null,
        old_values: json(row.before ?? null), new_values: json(row.after ?? null), description: row.description,
        ip_address: ip, user_agent: agent, created_at: now, updated_at: now,
      } });
    });
  }

  /** What decides what someone may do. */
  async access(userId: bigint) {
    const { db } = context();
    const [user, roles] = await Promise.all([db.users.findUniqueOrThrow({ where: { id: userId }, select: { role: true, status: true, permissions: true } }), db.user_role.findMany({ where: { user_id: userId }, select: { role_id: true }, orderBy: { role_id: 'asc' } })]);
    return { ...user, role_ids: roles.map((r) => Number(r.role_id)) };
  }
  /** A row for a changed role, state or permission of someone's own, with what it was. None when nothing changed. */
  async accessChanged(user: { id: bigint; name: string }, before: Awaited<ReturnType<ActivityService['access']>>) {
    const after = await this.access(user.id);
    if (JSON.stringify(before) !== JSON.stringify(after)) await this.audit({ type: 'user', id: user.id, action: 'access_updated', before, after, description: `تغيير دور أو حالة أو صلاحيات المستخدم «${user.name}»` });
  }

  security(type: 'login' | 'logout' | 'login_failed' | 'password_changed' | 'password_reset', userId: bigint | null, sessionId: string | null, meta: Json = null) {
    const { ip, agent } = web();
    const now = wallClockNow(this.env.timezone);
    return this.attempt(() => context().db.user_security_events.create({ data: {
      user_id: userId, session_id: sessionId, event_type: type, ip_address: ip, user_agent: agent, device_label: deviceLabel(agent),
      meta: json(meta), created_at: now, updated_at: now,
    } }));
  }

  lockout(metadata: Record<string, unknown>) {
    return this.attempt(() => context().db.auth_audit_logs.create({ data: {
      action: 'login_lockout', ip_address: web().ip, metadata: metadata as Prisma.InputJsonValue, created_at: wallClockNow(this.env.timezone),
    } }));
  }

  /** The device list on the account page. */
  sessionStarted(userId: bigint, sessionId: string, lifetimeMinutes: number) {
    const { ip, agent } = web();
    const now = wallClockNow(this.env.timezone);
    const data = { user_id: userId, device_info: deviceLabel(agent), ip_address: ip, user_agent: agent, expires_at: new Date(now.getTime() + lifetimeMinutes * 60_000), last_seen_at: now, updated_at: now };
    return this.attempt(() => context().db.user_sessions.upsert({
      where: { laravel_session_id: sessionId }, update: data, create: { ...data, laravel_session_id: sessionId, created_at: now },
    }));
  }

  sessionEnded = (sessionId: string) => this.attempt(() => context().db.user_sessions.deleteMany({ where: { laravel_session_id: sessionId } }));
}
