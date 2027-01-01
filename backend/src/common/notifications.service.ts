import { randomUUID } from 'node:crypto';
import { Inject, Injectable, Logger } from '@nestjs/common';
import type { Prisma } from '@prisma/client';
import { ENV, Env } from '../config/env';
import { plain, safeLink } from '../web/shared-props';
import { Broadcasts } from './broadcasts';
import { context, currentUser, web } from './context';
import { wallClockNow } from './dates';
import { Push } from './push';

/** `literal` keeps the path as it is, without the address of the site. `kind`: Laravel's own class for this message, where it has one. */
export interface Message { type: 'info' | 'activity' | 'warning' | 'success' | 'error'; title: string; message: string; path: string | null; label: string | null; priority?: 'normal' | 'high' | 'critical'; icon?: string; literal?: boolean; kind?: string; meta?: Record<string, unknown> }
const PANEL_SIZES = [10, 15, 20, 25, 30, 50, 100];

const words = (value: unknown) => (Array.isArray(value) ? value : []).filter((word): word is string => typeof word === 'string' && word !== '');

/** In-app notifications, stored as Laravel stores them, and told to open pages and browsers. As there, a failed one never undoes the work it reports. */
@Injectable()
export class NotificationsService {
  private readonly log = new Logger('Notifications');

  constructor(@Inject(ENV) private readonly env: Env, private readonly broadcasts: Broadcasts, private readonly push: Push) {}

  /** Leaves out who asked not to be told of this kind. */
  private async willing(userIds: bigint[], meta: Record<string, unknown> = {}) {
    const kinds = words([meta.preference_key, meta.event, meta.category]);
    if (!kinds.length) return userIds;
    const rows = await context().db.users.findMany({ where: { id: { in: userIds } }, select: { id: true, notification_preferences: true } });
    const muted = new Set(rows.filter(({ notification_preferences: held }) => { const wishes = (held ?? {}) as Record<string, unknown>; return words(wishes.mute ?? wishes.mute_in_app).some((kind) => kinds.includes(kind)); }).map((row) => row.id));
    return userIds.filter((id) => !muted.has(id));
  }

  async send(people: bigint[], { type, title, message, path, label, priority = 'normal', icon, literal = false, kind = 'SystemNotification', meta }: Message) {
    if (!people.length) return;
    const { origin } = web();
    // A company's own address is trusted there; on the main install only the configured one is.
    const host = context().company ? new URL(origin).hostname : this.env.web!.appHost;
    const now = wallClockNow(this.env.timezone);
    const data = { type, title: plain(title, 500), message: plain(message, 2000), action_url: path === null ? null : safeLink(literal ? path : origin + path, host), action_label: label && plain(label, 160), meta: (meta ?? []) as Prisma.InputJsonObject, priority, icon: icon ?? null };
    try {
      const userIds = await this.willing(people, meta);
      const ids = new Map(userIds.map((id) => [id, randomUUID() as string]));
      if (!ids.size) return;
      await context().db.notifications.createMany({ data: userIds.map((id) => ({
        id: ids.get(id)!, type: `App\\Notifications\\${kind}`, notifiable_type: 'App\\Models\\User', notifiable_id: id, data, created_at: now, updated_at: now,
      })) });
      await this.changed(...userIds);
      // Nobody waits for these two.
      void this.push.send({ title: data.title, message: data.message, url: data.action_url, ids }).catch((error: unknown) => this.log.warn(String(error)));
      for (const [id, own] of ids) void this.broadcasts.send(`App.Models.User.${id}`, 'notification.new', { ...data, id: own });
    } catch (error) {
      this.log.error(error instanceof Error ? error.stack : String(error));
    }
  }

  /** Laravel keeps each person's list for some seconds. */
  changed = (...userIds: bigint[]) => web().cache.forget(...userIds.flatMap((id) => [`notifications_payload_${id}`, ...PANEL_SIZES.map((size) => `notifications_panel_json_${id}_${size}`)]));

  /** Everyone in the company whose role gives the permission, and its super admins, leaving out one person: whoever acted, unless told otherwise. */
  sendToHolders = async (permission: string, message: Message, except: bigint | null = currentUser().id) => this.send(await this.holders(permission, except), message);
  async holders(permission: string, except: bigint | null = currentUser().id, tenantId = currentUser().tenantId): Promise<bigint[]> {
    const rows = await context().db.$queryRaw<{ id: bigint }[]>`
      select u.id from users u where u.deleted_at is null and u.id is distinct from ${except}::bigint and (${tenantId}::bigint is null or u.tenant_id = ${tenantId}::bigint) and (lower(u.role) = 'superadmin' or exists (
        select 1 from user_role ur join roles r on r.id = ur.role_id and r.deleted_at is null where ur.user_id = u.id and (r.slug = 'superadmin' or exists (
          select 1 from role_permission rp join permissions p on p.id = rp.permission_id and p.deleted_at is null where rp.role_id = r.id and p.slug = ${permission}))))`;
    return rows.map((row) => row.id);
  }

  /** For people who review the audit log. */
  important = (title: string, message: string, path: string, label: string, { self = false, literal = false } = {}) => this.sendToHolders('audit_logs.view', { type: 'warning', title, message, path, label, priority: 'high', icon: 'tabler-alert-triangle', literal }, self ? null : currentUser().id);
}
