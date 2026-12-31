import type { Prisma } from '@prisma/client';
import { designationListChanged } from './access-cache';
import type { RolesService } from './roles.service';

type Tx = Prisma.TransactionClient;
interface RoleName { id: bigint; name: string; name_ar: string | null; slug: string; is_system: boolean }

const RESERVED = ['superadmin', 'admin', 'client', 'employee', 'branchmanager', 'owner', 'superuser', 'root'];
/** A role that is also somebody's job title, unlike the roles the system itself depends on. */
export const isJobRole = (role: { slug: string; is_system: boolean }) => !role.is_system && !RESERVED.includes(role.slug.toLowerCase().replace(/[\s_-]+/g, ''));

/** Keeps job titles and roles in step, as JobTitleSync and RoleObserver do. Titles are matched across tenants, like the roles themselves. */
export async function roleCreated(tx: Tx, role: RoleName, now: Date) {
  if (!isJobRole(role)) return;
  const free = await tx.designations.findMany({ where: { role_id: null, deleted_at: null }, orderBy: { id: 'asc' } });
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

const same = (a: string | null, b: string | null) => Boolean(a) && a!.trim().toLowerCase() === (b ?? '').trim().toLowerCase();
const ARABIC: Record<string, string> = {
  ء: 'aa', آ: 'a', أ: 'a', ؤ: 'o', إ: 'a', ئ: 'y', ا: 'a', ب: 'b', ت: 't', ث: 'th', ج: 'g', ح: 'h', خ: 'kh', د: 'd', ذ: 'th', ر: 'r', ز: 'z', س: 's', ش: 'sh', ص: 's', ض: 'd', ط: 't', ظ: 'th', ع: 'aa', غ: 'gh', ف: 'f', ق: 'k', ك: 'k', ل: 'l', م: 'm', ن: 'n', ه: 'h', و: 'o', ي: 'y',
  پ: 'p', چ: 'ch', ژ: 'zh', ک: 'k', گ: 'g', ی: 'y', ß: 'ss', æ: 'ae', ø: 'o', '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4', '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9',
};
/** A name in Latin letters, as Laravel's Str::slug writes it. shortcut: Arabic and Latin only, letters of other scripts are left out; add them when a company uses one. */
export const slugOf = (name: string, between: '_' | '-' = '_') => [...name.normalize('NFC').toLowerCase()].map((letter) => ARABIC[letter] ?? letter.normalize('NFD').replace(/[^ -~]/g, '')).join('')
  .replace(/[-_]+/g, '_').replaceAll('@', '_at_').replace(/[^\w\s]+/g, '').replace(/[_\s]+/g, '_').replace(/^_|_$/g, '').replaceAll('_', between);

/** A new title takes the free job role of the same name, or brings a role of its own that starts with what every employee may do. */
export async function titleCreated(tx: Tx, roles: RolesService, title: { id: bigint; name: string; name_ar: string | null }, now: Date) {
  const taken = await tx.designations.findMany({ where: { role_id: { not: null }, deleted_at: null }, select: { role_id: true } });
  const free = (await tx.roles.findMany({ where: { deleted_at: null, id: { notIn: taken.map((row) => row.role_id!) } }, orderBy: { id: 'asc' } })).filter(isJobRole);
  let role = free.find((r) => same(r.name, title.name)) ?? free.find((r) => same(r.name_ar, title.name_ar));
  if (!role) {
    const base = slugOf(title.name) || 'job';
    let slug = base;
    for (let i = 2; !isJobRole({ slug, is_system: false }) || (await tx.roles.count({ where: { slug } })); i++) slug = `${base}_${i}`;
    role = await tx.roles.create({ data: { name: title.name, name_ar: title.name_ar, slug, is_system: false, is_active: true, created_at: now, updated_at: now } });
    const employee = await tx.roles.findFirst({ where: { slug: 'employee', deleted_at: null }, select: { id: true } });
    if (employee) await roles.assign(tx, role.id, (await tx.role_permission.findMany({ where: { role_id: employee.id, permissions: { deleted_at: null } }, select: { permission_id: true } })).map((link) => link.permission_id));
  }
  await tx.designations.update({ where: { id: title.id }, data: { role_id: role.id, updated_at: now } });
}

export async function titleRenamed(tx: Tx, title: { role_id: bigint | null; name: string; name_ar: string | null }, now: Date) {
  const role = title.role_id && (await tx.roles.findFirst({ where: { id: title.role_id, deleted_at: null } }));
  if (role && isJobRole(role)) await tx.roles.update({ where: { id: role.id }, data: { name: title.name, name_ar: title.name_ar, updated_at: now } });
}

/** The title's own role goes with it. A role the system depends on stays. */
export async function titleDeleted(tx: Tx, title: { id: bigint; role_id: bigint | null }, now: Date) {
  const role = title.role_id && (await tx.roles.findFirst({ where: { id: title.role_id, deleted_at: null } }));
  if (!role || !isJobRole(role)) return false;
  await tx.designations.update({ where: { id: title.id }, data: { role_id: null, updated_at: now } });
  await tx.role_permission.deleteMany({ where: { role_id: role.id } });
  await tx.roles.update({ where: { id: role.id }, data: { deleted_at: now, updated_at: now } });
  return true;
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

/** The role behind a job title, whichever company the title belongs to. */
export async function titleRole(tx: Tx, titleId: bigint | null) {
  const title = titleId && (await tx.designations.findFirst({ where: { id: titleId, deleted_at: null }, select: { role_id: true } }));
  const role = title && title.role_id && (await tx.roles.findFirst({ where: { id: title.role_id, deleted_at: null } }));
  return role && isJobRole(role) ? role : null;
}

/** Replaces a user's roles; their job title follows. */
export async function syncRoles(tx: Tx, userId: bigint, roleIds: bigint[], actorId: bigint, now: Date) {
  const held = (await tx.user_role.findMany({ where: { user_id: userId } })).map((r) => r.role_id);
  const [given, taken] = [roleIds.filter((r) => !held.includes(r)), held.filter((r) => !roleIds.includes(r))];
  const pivot = { assigned_at: now, assigned_by: actorId, updated_at: now };
  await tx.user_role.deleteMany({ where: { user_id: userId, role_id: { in: taken } } });
  await tx.user_role.updateMany({ where: { user_id: userId }, data: pivot });
  await tx.user_role.createMany({ data: given.map((roleId) => ({ user_id: userId, role_id: roleId, ...pivot, created_at: now })) });
  await followRoles(tx, userId, given, taken, now);
}

/** A new title brings its role and drops every other job role; clearing the title drops only the old title's role. */
export async function titleChanged(tx: Tx, userId: bigint, previous: bigint | null, next: bigint | null, actorId: bigint, now: Date) {
  const [role, old] = [await titleRole(tx, next), await titleRole(tx, previous)];
  const links = (await tx.user_role.findMany({ where: { user_id: userId }, select: { role_id: true } })).map((r) => r.role_id);
  const held = (await tx.roles.findMany({ where: { id: { in: links }, deleted_at: null } })).filter(isJobRole).map((r) => r.id);
  const drop = held.filter((id) => (next ? id !== role?.id : id === old?.id));
  await tx.user_role.deleteMany({ where: { user_id: userId, role_id: { in: drop } } });
  if (role && !held.includes(role.id)) await tx.user_role.create({ data: { user_id: userId, role_id: role.id, assigned_at: now, assigned_by: actorId, created_at: now, updated_at: now } });
}

/** Each title shows how many employees hold it. */
export async function countTitle(tx: Tx, titleId: bigint | null, tenantId: bigint | null, now: Date) {
  if (!titleId) return;
  const count = await tx.users.count({ where: { designation_id: titleId, deleted_at: null } });
  await tx.designations.updateMany({ where: { id: titleId, deleted_at: null, ...(tenantId === null ? {} : { tenant_id: tenantId }), employee_count: { not: count } }, data: { employee_count: count, updated_at: now } });
}
