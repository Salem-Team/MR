import { Inject, Injectable } from '@nestjs/common';
import type { permissions as Permission, Prisma, roles as Role } from '@prisma/client';
import type { CurrentUser } from '../../auth/current-user';
import { UsersService } from '../../auth/users.service';
import { context, currentUser } from '../../common/context';
import { wallClockNow } from '../../common/dates';
import { ENV, Env } from '../../config/env';
import { deniesPermission } from '../../tenancy/tenancy';
import { Denied, NotFound, Refused } from '../../web/web-errors';

export type Tx = Prisma.TransactionClient;
/** Whose access someone may see and change: the people of their own company. Accounts of no company are for the super admin alone. */
export const sameCompany = (): Prisma.usersWhereInput => {
  const { tenantId, isSuperAdmin } = currentUser();
  return tenantId === null ? {} : isSuperAdmin ? { OR: [{ tenant_id: tenantId }, { tenant_id: null }] } : { tenant_id: tenantId };
};

/** config/security.php: nobody hands out a role above their own. */
const PRIORITY: Record<string, number> = { superadmin: 1000, admin: 900, manager: 700, branch_manager: 680, accountant: 600, staff: 500, employee: 400, partner: 350, client: 100 };
const priority = (slug: string) => PRIORITY[slug.toLowerCase()] ?? 200;
const SUPER_ONLY = ['settings.permissions.manage', 'settings.roles.manage'];

export const inSubscription = (permission: { slug: string }) => !deniesPermission(context().company, permission.slug);
export const byModule = <T extends { module: string }>(rows: T[]) => {
  const groups: Record<string, T[]> = {};
  for (const row of rows) (groups[row.module] ??= []).push(row);
  return groups;
};
export const brief = ({ id, name, name_ar, slug, module }: Permission) => ({ id, name, name_ar, slug, module });

/** What the roles, permissions and user-access screens share. */
@Injectable()
export class RolesService {
  constructor(@Inject(ENV) private readonly env: Env, private readonly users: UsersService) {}

  get timezone() { return this.env.timezone; }
  now = () => wallClockNow(this.env.timezone);

  requireSuperAdmin() {
    if (!currentUser().isSuperAdmin) throw new Refused('تعديل تعريفات الأدوار والصلاحيات متاح للمدير العام فقط.');
  }

  async find(id: bigint): Promise<Role> {
    const role = await context().db.roles.findFirst({ where: { id, deleted_at: null } });
    if (!role) throw new NotFound();
    return role;
  }

  async permissions(order: 'slug' | 'name', where: Prisma.permissionsWhereInput = { is_active: true }): Promise<Permission[]> {
    const rows = await context().db.permissions.findMany({ where: { ...where, deleted_at: null }, orderBy: [{ module: 'asc' }, { [order]: 'asc' }] });
    return rows.filter(inSubscription);
  }

  /** Role id to the permissions it gives, without those outside the subscription. */
  async permissionsOf(roleIds: bigint[]): Promise<Map<bigint, Permission[]>> {
    const { db } = context();
    const links = await db.role_permission.findMany({ where: { role_id: { in: roleIds } }, orderBy: { id: 'asc' } });
    const rows = await db.permissions.findMany({ where: { id: { in: [...new Set(links.map((l) => l.permission_id))] }, deleted_at: null } });
    const byId = new Map(rows.filter(inSubscription).map((p) => [p.id, p]));
    const result = new Map(roleIds.map((id): [bigint, Permission[]] => [id, []]));
    for (const link of links) {
      const permission = byId.get(link.permission_id);
      if (permission) result.get(link.role_id)!.push(permission);
    }
    return result;
  }

  /** Replaces a role's permissions. Those outside the subscription are not on the screen, so they are kept. */
  async assign(tx: Tx, roleId: bigint, ids: bigint[]) {
    const { company } = context();
    const current = company ? await tx.role_permission.findMany({ where: { role_id: roleId } }) : [];
    const held = await tx.permissions.findMany({ where: { id: { in: current.map((l) => l.permission_id) }, deleted_at: null }, select: { id: true, slug: true } });
    const all = [...new Set([...ids, ...held.filter((p) => !inSubscription(p)).map((p) => p.id)])].sort((a, b) => (a < b ? -1 : 1));
    const now = this.now();
    await tx.role_permission.deleteMany({ where: { role_id: roleId } });
    await tx.role_permission.createMany({ data: all.map((id) => ({ role_id: roleId, permission_id: id, created_at: now, updated_at: now })) });
  }

  /** The super admin role always holds every active permission. */
  async refreshSuperAdmin(tx: Tx) {
    const role = await tx.roles.findFirst({ where: { slug: 'superadmin', deleted_at: null }, select: { id: true } });
    const active = await tx.permissions.findMany({ where: { is_active: true, deleted_at: null }, select: { id: true } });
    if (role && active.length) await this.assign(tx, role.id, active.map((p) => p.id));
  }

  assertMayAssign(actor: CurrentUser, role: Role) {
    if (actor.isSuperAdmin) return;
    const own = Math.max(0, ...[actor.role, ...actor.facts.roles].filter(Boolean).map(priority));
    if (role.slug.toLowerCase() === 'superadmin' || priority(role.slug) > own) throw new Denied();
  }

  async assertMayGrant(actor: CurrentUser, slugs: string[]) {
    if (actor.isSuperAdmin || !slugs.length) return;
    const own = new Set(await this.users.permissionSlugs(actor));
    if (slugs.some((slug) => SUPER_ONLY.includes(slug) || !own.has(slug))) throw new Denied();
  }
}
