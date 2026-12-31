import { randomUUID } from 'node:crypto';
import { Inject, Injectable, Logger } from '@nestjs/common';
import type { Prisma } from '@prisma/client';
import { ENV, Env } from '../config/env';
import { plain, safeLink } from '../web/shared-props';
import { context, currentUser, web } from './context';
import { wallClockNow } from './dates';

/** `literal` keeps the path as it is, without the address of the site. `kind`: Laravel's own class for this message, where it has one. */
export interface Message { type: 'info' | 'activity' | 'warning' | 'success' | 'error'; title: string; message: string; path: string | null; label: string | null; priority?: 'normal' | 'high'; icon?: string; literal?: boolean; kind?: string; meta?: Record<string, unknown> }
const PANEL_SIZES = [10, 15, 20, 25, 30, 50, 100];

/**
 * In-app notifications, stored as Laravel stores them. As there, a failed one never undoes the work it reports.
 * shortcut: no browser push from here, Laravel's push keys and sender move with the notifications module.
 */
@Injectable()
export class NotificationsService {
  private readonly log = new Logger('Notifications');

  constructor(@Inject(ENV) private readonly env: Env) {}

  async send(userIds: bigint[], { type, title, message, path, label, priority = 'normal', icon, literal = false, kind = 'SystemNotification', meta }: Message) {
    if (!userIds.length) return;
    const { origin } = web();
    // A company's own address is trusted there; on the main install only the configured one is.
    const host = context().company ? new URL(origin).hostname : this.env.web!.appHost;
    const now = wallClockNow(this.env.timezone);
    const data = { type, title: plain(title, 500), message: plain(message, 2000), action_url: path === null ? null : safeLink(literal ? path : origin + path, host), action_label: label && plain(label, 160), meta: (meta ?? []) as Prisma.InputJsonObject, priority, icon: icon ?? null };
    try {
      await context().db.notifications.createMany({ data: userIds.map((id) => ({
        id: randomUUID(), type: `App\\Notifications\\${kind}`, notifiable_type: 'App\\Models\\User', notifiable_id: id, data, created_at: now, updated_at: now,
      })) });
      await this.changed(...userIds);
    } catch (error) {
      this.log.error(error instanceof Error ? error.stack : String(error));
    }
  }

  /** Laravel keeps each person's list for some seconds. */
  changed = (...userIds: bigint[]) => web().cache.forget(...userIds.flatMap((id) => [`notifications_payload_${id}`, ...PANEL_SIZES.map((size) => `notifications_panel_json_${id}_${size}`)]));

  /** Everyone in the company whose role gives the permission, and its super admins, leaving out one person: whoever acted, unless told otherwise. */
  sendToHolders = async (permission: string, message: Message, except: bigint | null = currentUser().id) => this.send(await this.holders(permission, except), message);
  async holders(permission: string, except: bigint | null = currentUser().id): Promise<bigint[]> {
    const { tenantId } = currentUser();
    const rows = await context().db.$queryRaw<{ id: bigint }[]>`
      select u.id from users u where u.deleted_at is null and u.id is distinct from ${except}::bigint and (${tenantId}::bigint is null or u.tenant_id = ${tenantId}::bigint) and (lower(u.role) = 'superadmin' or exists (
        select 1 from user_role ur join roles r on r.id = ur.role_id and r.deleted_at is null where ur.user_id = u.id and (r.slug = 'superadmin' or exists (
          select 1 from role_permission rp join permissions p on p.id = rp.permission_id and p.deleted_at is null where rp.role_id = r.id and p.slug = ${permission}))))`;
    return rows.map((row) => row.id);
  }

  /** For people who review the audit log. */
  important = (title: string, message: string, path: string, label: string, { self = false, literal = false } = {}) => this.sendToHolders('audit_logs.view', { type: 'warning', title, message, path, label, priority: 'high', icon: 'tabler-alert-triangle', literal }, self ? null : currentUser().id);
}
