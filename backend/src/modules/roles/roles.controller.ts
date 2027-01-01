import { All, Body, Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { roles as Role } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { ActivityService } from '../../common/activity.service';
import { context, currentUser, web } from '../../common/context';
import { iso8601 } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { Bool, missingIds, Nullable, Required, rowId, Sometimes, Text, Unique } from '../../common/validation';
import { randomText } from '../../laravel/crypt';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { accessChanged } from './access-cache';
import { followRoles, roleCreated, roleDeleted, roleRenamed, titleInUse } from './job-titles';
import { brief, byModule, RolesService, sameCompany } from './roles.service';

class RoleForm {
  @Required() @Text(255) name!: string;
  @Required() @Text(255) name_ar!: string;
  @Required() @Text(255) @Unique('roles') slug!: string;
  @Nullable() @Text() description?: string | null;
  @Nullable() @Text() description_ar?: string | null;
  @Sometimes() @Bool() is_active?: boolean | number | string;
}
const on = (value: unknown) => value === true || value === 1 || value === '1';
const action = (slug: string) => slug.slice(slug.lastIndexOf('.') + 1);

@Controller('roles')
@Screen('signed-in')
@RequirePermission('settings.roles.view')
export class RolesController {
  constructor(private readonly web: WebService, private readonly roles: RolesService, private readonly activity: ActivityService) {}

  @Get()
  index(@Res() _res: Response) {
    // Assigning a role reloads only part of the screen, so each part is read on its own.
    return this.web.page('pages/apps/roles/index', {
      roles: () => this.list(),
      users: () => this.people(),
      permissionsByModule: async () => byModule((await this.roles.permissions('slug', { is_active: true, module: { notIn: ['ai_brain', 'api'] }, slug: { not: { contains: 'ai_brain' } } })).map(brief)),
      activity: () => (currentUser().can('audit_logs.view') ? this.history() : null),
    });
  }

  private async list() {
    const { db } = context();
    const roles = await db.roles.findMany({ where: { deleted_at: null }, orderBy: [{ is_system: 'desc' }, { name: 'asc' }] });
    const [permissions, counts, active] = await Promise.all([
      this.roles.permissionsOf(roles.map((r) => r.id)),
      db.$queryRaw<{ role_id: bigint; count: number }[]>`select ur.role_id, count(*)::int as count from user_role ur join users u on u.id = ur.user_id and u.deleted_at is null group by ur.role_id`,
      this.roles.permissions('slug'),
    ]);
    return roles.map((role) => ({
      id: role.id, name: role.name, name_ar: role.name_ar, slug: role.slug, description: role.description, description_ar: role.description_ar,
      is_system: role.is_system, is_active: role.is_active,
      users_count: counts.find((c) => c.role_id === role.id)?.count ?? 0,
      permissions_count: role.slug === 'superadmin' ? active.length : permissions.get(role.id)!.length,
      permissions: permissions.get(role.id)!.map(brief),
    }));
  }

  private async people() {
    const { db } = context();
    const { tenantId } = currentUser();
    const [users, held, branches] = await Promise.all([
      db.users.findMany({ where: { deleted_at: null, ...sameCompany() }, orderBy: { name: 'asc' }, select: { id: true, name: true, email: true, profile_picture: true, status: true, role: true, permissions: true, branch_id: true } }),
      db.$queryRaw<{ user_id: bigint; id: bigint; name: string; name_ar: string | null; slug: string }[]>`
        select ur.user_id, r.id, r.name, r.name_ar, r.slug from user_role ur join roles r on r.id = ur.role_id and r.deleted_at is null order by ur.id`,
      db.branches.findMany({ where: { deleted_at: null, ...(tenantId === null ? {} : { tenant_id: tenantId }) }, select: { id: true, name: true } }),
    ]);
    const names = new Map(branches.map((b) => [b.id, b.name]));
    const roles = new Map<bigint, object[]>();
    for (const { user_id, ...role } of held) roles.set(user_id, [...(roles.get(user_id) ?? []), role]);
    return users.map(({ permissions, branch_id, ...user }) => ({
      ...user, branch_name: (branch_id && names.get(branch_id)) || null, roles: roles.get(user.id) ?? [],
      direct_permissions_count: permissions !== null && typeof permissions === 'object' ? Object.keys(permissions).length : 0,
    }));
  }

  private async history() {
    const rows = await context().db.audit_logs.findMany({
      where: { OR: [{ model_type: { in: ['role', 'role_permission'] } }, { action: { in: ['role_assigned', 'role_removed'] } }] }, orderBy: { id: 'desc' }, take: 200,
    });
    return rows.map((row) => ({
      id: row.id, role_id: row.model_type === 'user' ? Number((row.new_values as { role_id?: number } | null)?.role_id ?? 0) : row.model_id,
      description: row.description, user_name: row.user_name, created_at: row.created_at && iso8601(this.roles.timezone, row.created_at),
    }));
  }

  @All('dashboard')
  dashboard(@Res() _res: Response) {
    return this.web.redirect('/roles');
  }

  @Get('create')
  async create(@Res() _res: Response) {
    this.roles.requireSuperAdmin();
    const { db } = context();
    const from = rowId(web().req.query.clone_from);
    const source = from !== null ? await db.roles.findFirst({ where: { id: from, deleted_at: null }, select: { id: true, name: true, name_ar: true, slug: true } }) : null;
    const copied = source ? await db.$queryRaw<{ id: bigint }[]>`
      select p.id from role_permission rp join permissions p on p.id = rp.permission_id and p.deleted_at is null where rp.role_id = ${source.id} order by rp.id` : [];
    return this.dialog('pages/apps/roles/create', {
      permissions: byModule((await this.roles.permissions('slug')).map((p) => ({ ...brief(p), action: action(p.slug) }))),
      initial_permission_ids: copied.map((p) => p.id), clone_from_role: source,
    });
  }

  /** The roles screen opens these two inside a dialog and asks for plain data. */
  private dialog(component: string, props: Record<string, unknown>) {
    const { req, inertia, expectsJson } = web();
    return !inertia && (expectsJson || req.get('x-requested-with') === 'XMLHttpRequest') ? this.web.json(props) : this.web.page(component, props);
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const role = await this.roles.find(BigInt(id));
    const [held, all, users] = await Promise.all([
      this.roles.permissionsOf([role.id]), this.roles.permissions('name'),
      context().db.$queryRaw<object[]>`select u.id, u.name, u.email from user_role ur join users u on u.id = ur.user_id and u.deleted_at is null where ur.role_id = ${role.id} order by ur.id`,
    ]);
    const own = held.get(role.id)!;
    return this.web.page('pages/apps/roles/show', {
      role: { ...this.describe(role), users_count: users.length, permissions_count: own.length, users },
      permissions: byModule(all.map((p) => ({ ...brief(p), has_permission: role.slug === 'superadmin' || own.some((o) => o.id === p.id) }))),
    });
  }

  @Get(':id/edit')
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const role = await this.roles.find(BigInt(id));
    this.roles.requireSuperAdmin();
    const own = (await this.roles.permissionsOf([role.id])).get(role.id)!;
    return this.dialog('pages/apps/roles/edit', {
      role: this.describe(role),
      permissions: byModule((await this.roles.permissions('slug')).map((p) => ({ ...brief(p), action: action(p.slug), has_permission: role.slug === 'superadmin' || own.some((o) => o.id === p.id) }))),
    });
  }

  private describe = ({ id, name, name_ar, slug, description, description_ar, is_system, is_active }: Role) =>
    ({ id, name, name_ar, slug, description, description_ar, is_system, is_active });

  /** null when the form did not send a list. */
  private async chosenPermissions(): Promise<bigint[] | null> {
    const { permissions } = web().req.body as { permissions?: unknown };
    if (permissions === undefined || permissions === null || permissions === '') return null;
    if (!Array.isArray(permissions)) throw new ValidationError({ permissions: ['تنسيق permissions غير صحيح.'] });
    const errors = await missingIds('permissions', 'permissions', permissions);
    if (Object.keys(errors).length) throw new ValidationError(errors);
    return permissions.map((id) => BigInt(id as string | number));
  }

  @Post() @RequirePermission('settings.roles.manage')
  async store(@Res() _res: Response, @Body() form: RoleForm) {
    this.roles.requireSuperAdmin();
    const permissions = await this.chosenPermissions();
    const now = this.roles.now();
    const role = await context().db.$transaction(async (tx) => {
      const made = await tx.roles.create({ data: {
        name: form.name, name_ar: form.name_ar, slug: form.slug, description: form.description ?? null, description_ar: form.description_ar ?? null,
        is_system: false, is_active: form.is_active === undefined ? true : on(form.is_active), created_at: now, updated_at: now,
      } });
      await roleCreated(tx, made, now);
      if (permissions?.length) await this.roles.assign(tx, made.id, permissions);
      return made;
    });
    await accessChanged([]);
    await this.activity.audit({ type: 'role', id: role.id, action: 'created', after: { name: role.name, slug: role.slug }, description: 'إنشاء دور جديد' });
    return this.web.redirect('/roles', { success: 'تم إنشاء الدور بنجاح' });
  }

  @Put(':id') @RequirePermission('settings.roles.manage')
  async update(@Res() _res: Response, @Param('id') id: string, @Body() form: RoleForm) {
    const role = await this.roles.find(BigInt(id));
    this.roles.requireSuperAdmin();
    const permissions = await this.chosenPermissions();
    const now = this.roles.now();
    await context().db.$transaction(async (tx) => {
      const saved = await tx.roles.update({ where: { id: role.id }, data: {
        name: form.name, name_ar: form.name_ar, slug: form.slug, description: form.description ?? null, description_ar: form.description_ar ?? null,
        is_active: form.is_active === undefined ? role.is_active : on(form.is_active), updated_at: now,
      } });
      if (saved.name !== role.name || saved.name_ar !== role.name_ar) await roleRenamed(tx, saved, now);
      if (saved.slug === 'superadmin') await this.roles.refreshSuperAdmin(tx);
      else if (permissions) await this.roles.assign(tx, role.id, permissions);
    });
    await accessChanged();
    await this.activity.audit({ type: 'role', id: role.id, action: 'updated', before: { name: role.name, slug: role.slug }, after: { name: form.name, slug: form.slug }, description: 'تحديث الدور' });
    return this.web.redirect('/roles', { success: 'تم تحديث الدور بنجاح' });
  }

  @Delete(':id') @RequirePermission('settings.roles.manage')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const role = await this.roles.find(BigInt(id));
    this.roles.requireSuperAdmin();
    if (role.is_system) return this.web.back({ error: 'لا يمكن حذف الأدوار النظامية' });
    const { db } = context();
    const [{ count } = { count: 0 }] = await db.$queryRaw<{ count: number }[]>`select count(*)::int as count from user_role ur join users u on u.id = ur.user_id and u.deleted_at is null where ur.role_id = ${role.id}`;
    if (count > 0) return this.web.back({ error: 'لا يمكن حذف الدور لأنه مرتبط بمستخدمين' });
    if (await titleInUse(db, role.id)) return this.web.back({ error: 'لا يمكن حذف الدور لأن المسمى الوظيفي المرتبط به مرتبط بموظفين أو مسميات فرعية' });

    const now = this.roles.now();
    await db.$transaction(async (tx) => {
      await tx.role_permission.deleteMany({ where: { role_id: role.id } });
      await tx.roles.update({ where: { id: role.id }, data: { deleted_at: now, updated_at: now } });
      await roleDeleted(tx, role.id, now);
    });
    await accessChanged();
    await this.activity.audit({ type: 'role', id: role.id, action: 'deleted', before: { name: role.name }, description: 'حذف الدور' });
    return this.web.redirect('/roles', { success: 'تم حذف الدور بنجاح' });
  }

  @Post(':id/duplicate') @RequirePermission('settings.roles.manage')
  async duplicate(@Res() _res: Response, @Param('id') id: string) {
    const role = await this.roles.find(BigInt(id));
    this.roles.requireSuperAdmin();
    if (role.is_system) return this.web.backWithErrors({ error: ['لا يمكن نسخ الأدوار النظامية'] });
    const now = this.roles.now();
    const copy = await context().db.$transaction(async (tx) => {
      const made = await tx.roles.create({ data: {
        name: `${role.name} (نسخة)`, name_ar: `${role.name_ar || role.name} (نسخة)`, slug: `${role.slug}-copy-${randomText(5).toLowerCase()}`,
        description: role.description, description_ar: role.description_ar, is_system: false, is_active: true, created_at: now, updated_at: now,
      } });
      await roleCreated(tx, made, now);
      const held = await tx.$queryRaw<{ id: bigint }[]>`select p.id from role_permission rp join permissions p on p.id = rp.permission_id and p.deleted_at is null where rp.role_id = ${role.id}`;
      await this.roles.assign(tx, made.id, held.map((p) => p.id));
      return made;
    });
    await accessChanged([]);
    return this.web.redirect(`/roles/${copy.id}/edit`, { success: 'تم إنشاء نسخة من الدور بنجاح. يمكنك تعديل الاسم والمعرف.' });
  }

  private async target() {
    const { user_id: id } = web().req.body as { user_id?: unknown };
    if (id === undefined || id === null || id === '') throw new ValidationError({ user_id: ['المستخدم مطلوب.'] });
    const { db } = context();
    const target = rowId(id);
    const user = target === null ? null : await db.users.findFirst({ where: { id: target, ...sameCompany() }, select: { id: true, deleted_at: true } });
    if (!user) throw new ValidationError({ user_id: ['القيمة المختارة في المستخدم غير موجودة.'] });
    if (user.deleted_at) throw new NotFound();
    return user.id;
  }

  @Post(':id/assign-user') @RequirePermission('settings.roles.edit')
  async assign(@Res() _res: Response, @Param('id') id: string) {
    const role = await this.roles.find(BigInt(id));
    const userId = await this.target();
    this.roles.assertMayAssign(currentUser(), role);
    const { db } = context();
    if (await db.user_role.count({ where: { user_id: userId, role_id: role.id } })) return this.web.backWithErrors({ error: ['المستخدم لديه هذا الدور بالفعل'] });
    const now = this.roles.now();
    await db.$transaction(async (tx) => {
      await tx.user_role.create({ data: { user_id: userId, role_id: role.id, assigned_at: now, assigned_by: currentUser().id, created_at: now, updated_at: now } });
      await followRoles(tx, userId, [role.id], [], now);
    });
    await accessChanged([userId]);
    await this.activity.audit({ type: 'user', id: userId, action: 'role_assigned', after: { role_id: Number(role.id), role_name: role.name }, description: `تعيين الدور «${role.name}» للمستخدم #${userId}` });
    return this.web.back({ success: 'تم تعيين الدور للمستخدم بنجاح' });
  }

  @Post(':id/remove-user') @RequirePermission('settings.roles.edit')
  async remove(@Res() _res: Response, @Param('id') id: string) {
    const role = await this.roles.find(BigInt(id));
    const userId = await this.target();
    const { db } = context();
    if (role.is_system) {
      const [{ count } = { count: 0 }] = await db.$queryRaw<{ count: number }[]>`select count(*)::int as count from user_role ur join roles r on r.id = ur.role_id and r.deleted_at is null where ur.user_id = ${userId}`;
      if (count === 1) return this.web.backWithErrors({ error: ['لا يمكن إزالة الدور النظامي الوحيد للمستخدم'] });
    }
    const now = this.roles.now();
    await db.$transaction(async (tx) => {
      const { count } = await tx.user_role.deleteMany({ where: { user_id: userId, role_id: role.id } });
      await followRoles(tx, userId, [], count ? [role.id] : [], now);
    });
    await accessChanged([userId]);
    await this.activity.audit({ type: 'user', id: userId, action: 'role_removed', after: { role_id: Number(role.id), role_name: role.name }, description: `إزالة الدور «${role.name}» من المستخدم #${userId}` });
    return this.web.back({ success: 'تم إزالة الدور من المستخدم بنجاح' });
  }
}
