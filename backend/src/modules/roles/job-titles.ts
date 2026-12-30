import type { Prisma } from '@prisma/client';
import { designationListChanged } from './access-cache';

type Tx = Prisma.TransactionClient;
interface RoleName { id: bigint; name: string; name_ar: string | null; slug: string; is_system: boolean }

const RESERVED = ['superadmin', 'admin', 'client', 'employee', 'branchmanager', 'owner', 'superuser', 'root'];
/** A role that is also somebody's job title, unlike the roles the system itself depends on. */
const isJobRole = (role: { slug: string; is_system: boolean }) => !role.is_system && !RESERVED.includes(role.slug.toLowerCase().replace(/[\s_-]+/g, ''));

/** Keeps job titles and roles in step, as JobTitleSync and RoleObserver do. Titles are matched across tenants, like the roles themselves. */
export async function roleCreated(tx: Tx, role: RoleName, now: Date) {
  if (!isJobRole(role)) return;
  const free = await tx.designations.findMany({ where: { role_id: null, deleted_at: null }, orderBy: { id: 'asc' } });
  const same = (a: string | null, b: string | null) => Boolean(a) && a!.trim().toLowerCase() === (b ?? '').trim().toLowerCase();
  const match = free.find((d) => same(d.name, role.name)) ?? free.find((d) => same(d.name_ar, role.name_ar));
  if (match) await tx.designations.update({ where: { id: match.id }, data: { role_id: role.id, updated_at: now } });
  else await tx.designations.create({ data: { name: role.name, name_ar: role.name_ar, level: 'junior', is_active: true, role_id: role.id, created_at: now, updated_at: now } });
  await designationListChanged(match?.tenant_id ?? null);
}

export async function roleRenamed(tx: Tx, role: RoleName, now: Date) {
  if (!isJobRole(role)) return;
  const title = await tx.designations.findFirst({ where: { role_id: role.id, deleted_at: null } });
  if (!title) return;
  await tx.designations.update({ where: { id: title.id }, data: { name: role.name, name_ar: role.name_ar, updated_at: now } });
  await designationListChanged(title.tenant_id);
}

export async function roleDeleted(tx: Tx, roleId: bigint, now: Date) {
  const title = await tx.designations.findFirst({ where: { role_id: roleId, deleted_at: null } });
  if (!title) return;
  await tx.designations.update({ where: { id: title.id }, data: { role_id: null, deleted_at: now, updated_at: now } });
  await designationListChanged(title.tenant_id);
}

/** Employees or titles below it still use this role's job title. */
export async function titleInUse(tx: Tx, roleId: bigint) {
  const title = await tx.designations.findFirst({ where: { role_id: roleId, deleted_at: null }, select: { id: true } });
  if (!title) return false;
  const [employees, children] = await Promise.all([
    tx.users.count({ where: { designation_id: title.id, deleted_at: null } }),
    tx.designations.count({ where: { parent_id: title.id, deleted_at: null } }),
  ]);
  return employees + children > 0;
}

/** The employee's job title follows the roles given to or taken from them. */
export async function followRoles(tx: Tx, userId: bigint, given: bigint[], taken: bigint[], now: Date) {
  if (!given.length && !taken.length) return;
  const titleFor = async (roleIds: bigint[]) => {
    const rows = await tx.designations.findMany({ where: { role_id: { in: roleIds }, deleted_at: null }, orderBy: { id: 'asc' } });
    const roles = await tx.roles.findMany({ where: { id: { in: rows.map((r) => r.role_id!) }, deleted_at: null } });
    return rows.find((row) => roles.some((role) => role.id === row.role_id && isJobRole(role)));
  };
  const { designation_id: current } = await tx.users.findUniqueOrThrow({ where: { id: userId }, select: { designation_id: true } });
  let title = await titleFor(given);
  if (!title) {
    const held = current && (await tx.designations.findFirst({ where: { id: current, deleted_at: null }, select: { role_id: true } }));
    if (!held || held.role_id === null || !taken.includes(held.role_id)) return;
    title = await titleFor((await tx.user_role.findMany({ where: { user_id: userId }, select: { role_id: true } })).map((r) => r.role_id));
  }
  const next = title?.id ?? null;
  if (next === current) return;
  await tx.users.update({ where: { id: userId }, data: { designation_id: next, updated_at: now } });
  for (const id of [current, next]) {
    if (id === null) continue;
    await tx.designations.updateMany({ where: { id, deleted_at: null }, data: { employee_count: await tx.users.count({ where: { designation_id: id, deleted_at: null } }), updated_at: now } });
  }
}
