import { createHash } from 'node:crypto';
import { Controller, Get, Param, Put, Res } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { UsersService } from '../../auth/users.service';
import { ActivityService } from '../../common/activity.service';
import { context, currentUser, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { missingIds } from '../../common/validation';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { accessChanged, profileChanged } from './access-cache';
import { followRoles } from './job-titles';
import { brief, byModule, inSubscription, RolesService } from './roles.service';

type Override = { permission_id: string | number; granted?: boolean | number | string };
interface AccessForm { roles?: (string | number)[]; permissions?: string[]; permission_overrides?: Override[]; reset_permissions?: boolean; status?: 'active' | 'inactive' }
const FLAGS = [true, false, 0, 1, '0', '1'] as unknown[];
const on = (value: unknown) => value === true || value === 1 || value === '1';

@Controller('user-access')
@Screen('signed-in')
@RequirePermission('settings.roles.view')
export class UserAccessController {
  constructor(private readonly web: WebService, private readonly roles: RolesService, private readonly users: UsersService, private readonly activity: ActivityService) {}

  private async find(id: string) {
    const user = await context().db.users.findFirst({ where: { id: BigInt(id), deleted_at: null }, select: { id: true, name: true, email: true, role: true, status: true, permissions: true } });
    if (!user) throw new NotFound();
    return user;
  }

  private overridesOf = (userId: bigint) => context().db.user_permission_overrides.findMany({ where: { user_id: userId }, select: { permission_id: true, granted: true }, orderBy: { id: 'asc' } });
  private effective = async (userId: bigint) => this.users.permissionSlugs((await this.users.find(userId))!.user);

  @Get(':id/edit')
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const user = await this.find(id);
    const { db } = context();
    const roles = await db.roles.findMany({ where: { deleted_at: null }, orderBy: { name: 'asc' } });
    const [permissions, all, held, overrides, effective] = await Promise.all([
      this.roles.permissionsOf(roles.map((r) => r.id)), this.roles.permissions('name', {}),
      db.user_role.findMany({ where: { user_id: user.id }, orderBy: { id: 'asc' } }), this.overridesOf(user.id), this.effective(user.id),
    ]);
    const assigned = held.map((h) => h.role_id).filter((roleId) => roles.some((r) => r.id === roleId));
    const legacy = roles.find((r) => r.slug === user.role);
    if (legacy && !assigned.includes(legacy.id)) assigned.push(legacy.id);
    const shown = overrides.filter((o) => all.some((p) => p.id === o.permission_id));
    return this.web.json({
      user: {
        id: user.id, name: user.name, email: user.email, role: user.role, status: user.status, roles: assigned,
        direct_permissions: Array.isArray(user.permissions) ? user.permissions.filter((p) => typeof p === 'string') : [], permission_overrides: shown,
      },
      inherited_permissions: [...new Set(assigned.flatMap((roleId) => permissions.get(roleId)!.map((p) => p.slug)))],
      effective_permissions: effective,
      permission_overrides: shown,
      available_roles: roles.map((r) => ({ id: r.id, name: r.name, name_ar: r.name_ar, slug: r.slug, permissions: permissions.get(r.id)!.map((p) => p.slug) })),
      all_permissions: byModule(all.map(brief)),
    });
  }

  private async form(): Promise<AccessForm> {
    const body = (web().req.body ?? {}) as Record<string, unknown>;
    const errors: Record<string, string[]> = {};
    // Laravel names the wrong fields first, then the wrong items inside them.
    const items: Record<string, string[]> = {};
    for (const field of ['roles', 'permissions', 'permission_overrides']) {
      if (body[field] !== undefined && !Array.isArray(body[field])) errors[field] = [`تنسيق ${field.replace('_', ' ')} غير صحيح.`];
    }
    if (Array.isArray(body.roles)) Object.assign(items, await missingIds('roles', 'roles', body.roles));
    if (Array.isArray(body.permissions)) {
      body.permissions.forEach((p, i) => { if (typeof p !== 'string' || !p.trim()) items[`permissions.${i}`] = [`permissions.${i} يجب أن يكون نصاً.`]; });
    }
    if (Array.isArray(body.permission_overrides)) {
      const rows = body.permission_overrides.map((o) => (o !== null && typeof o === 'object' ? (o as Partial<Override>) : {}));
      Object.assign(items, await missingIds('permissions', 'permission_overrides', rows.map((o) => o.permission_id), '.permission_id'));
      rows.forEach((o, i) => { if (o.granted !== undefined && !FLAGS.includes(o.granted)) items[`permission_overrides.${i}.granted`] = [`قيمة permission_overrides.${i}.granted غير صحيحة.`]; });
    }
    if (body.reset_permissions !== undefined && !FLAGS.includes(body.reset_permissions)) errors.reset_permissions = ['قيمة reset permissions غير صحيحة.'];
    const status = body.status === '' ? null : body.status;
    if (status !== undefined && status !== null && status !== 'active' && status !== 'inactive') errors.status = ['قيمة الحالة غير مدعومة.'];
    Object.assign(errors, items);
    if (Object.keys(errors).length) throw new ValidationError(errors);
    return {
      roles: body.roles as AccessForm['roles'],
      permissions: (body.permissions as string[] | undefined)?.map((p) => p.trim()),
      permission_overrides: (body.permission_overrides as Override[] | undefined)?.map((o) => ({ permission_id: o.permission_id, ...(o.granted === undefined ? {} : { granted: o.granted }) })),
      reset_permissions: on(body.reset_permissions), status: (status ?? undefined) as AccessForm['status'],
    };
  }

  @Put(':id') @RequirePermission('settings.roles.edit')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const user = await this.find(id);
    const form = await this.form();
    const actor = currentUser();
    const { db } = context();
    const roleIds = form.roles && [...new Set(form.roles.map((r) => BigInt(r)))];
    const chosen = roleIds ? await db.roles.findMany({ where: { id: { in: roleIds }, deleted_at: null } }) : [];
    for (const role of chosen) this.roles.assertMayAssign(actor, role);
    await this.roles.assertMayGrant(actor, form.permissions?.filter((p) => !p.startsWith('!')) ?? []);
    // The last answer for a permission wins.
    const overrides = form.permission_overrides && new Map(form.permission_overrides.map((o) => [BigInt(o.permission_id), o.granted === undefined || on(o.granted)]));
    const granting = [...(overrides ?? [])].filter(([, granted]) => granted).map(([permissionId]) => permissionId);
    await this.roles.assertMayGrant(actor, (await db.permissions.findMany({ where: { id: { in: granting }, deleted_at: null }, select: { slug: true } })).map((p) => p.slug));

    const now = this.roles.now();
    const before = await this.overridesOf(user.id);
    await db.$transaction(async (tx) => {
      const save = (data: Prisma.usersUpdateInput) => tx.users.update({ where: { id: user.id }, data: { ...data, updated_at: now } });
      if (form.reset_permissions) {
        await save({ permissions: [] });
        await tx.user_permission_overrides.deleteMany({ where: { user_id: user.id } });
      }
      if (roleIds) {
        const held = (await tx.user_role.findMany({ where: { user_id: user.id } })).map((r) => r.role_id);
        const [given, taken] = [roleIds.filter((r) => !held.includes(r)), held.filter((r) => !roleIds.includes(r))];
        const pivot = { assigned_at: now, assigned_by: actor.id, updated_at: now };
        await tx.user_role.deleteMany({ where: { user_id: user.id, role_id: { in: taken } } });
        await tx.user_role.updateMany({ where: { user_id: user.id }, data: pivot });
        await tx.user_role.createMany({ data: given.map((roleId) => ({ user_id: user.id, role_id: roleId, ...pivot, created_at: now })) });
        await followRoles(tx, user.id, given, taken, now);
        await save({ role: chosen.find((r) => r.id === roleIds[0])?.slug ?? 'employee' });
      }
      if (form.permissions) await save({ permissions: form.permissions });
      if (overrides) {
        const hidden = (await tx.permissions.findMany({ where: { deleted_at: null }, select: { id: true, slug: true } })).filter((p) => !inSubscription(p)).map((p) => p.id);
        await tx.user_permission_overrides.deleteMany({ where: { user_id: user.id, permission_id: { notIn: [...overrides.keys(), ...hidden] } } });
        for (const [permissionId, granted] of overrides) {
          const { count } = await tx.user_permission_overrides.updateMany({ where: { user_id: user.id, permission_id: permissionId }, data: { granted, updated_at: now } });
          if (!count) await tx.user_permission_overrides.create({ data: { user_id: user.id, permission_id: permissionId, granted, created_at: now, updated_at: now } });
        }
      }
      if (form.status) await save({ status: form.status });
    });
    await accessChanged([user.id]);
    await profileChanged(user.id);
    await web().cache.forget(`auth:login-user:${createHash('sha1').update(user.email.toLowerCase()).digest('hex')}`);
    if (form.permission_overrides) {
      await this.activity.audit({
        type: 'user', id: user.id, action: 'permission_overrides_updated',
        before: { overrides: (form.reset_permissions ? [] : before).map((o) => ({ permission_id: Number(o.permission_id), granted: o.granted })) }, after: { overrides: form.permission_overrides },
        description: `تحديث صلاحيات المستخدم «${user.name}» (صلاحيات مخصصة)`,
      });
    }

    const [saved, links, effective] = await Promise.all([this.find(id), db.user_role.findMany({ where: { user_id: user.id }, orderBy: { id: 'asc' } }), this.effective(user.id)]);
    const rows = new Map((await db.roles.findMany({ where: { id: { in: links.map((l) => l.role_id) }, deleted_at: null } })).map((r) => [r.id, r]));
    return this.web.json({
      success: true, message: 'تم تحديث صلاحيات المستخدم بنجاح',
      user: {
        id: user.id, permissions: saved.permissions, effective_permissions: effective,
        roles: links.filter((l) => rows.has(l.role_id)).map((link) => ({ ...rows.get(link.role_id), pivot: { user_id: link.user_id, role_id: link.role_id, assigned_at: link.assigned_at, assigned_by: link.assigned_by, created_at: link.created_at, updated_at: link.updated_at } })),
      },
    });
  }
}
