import { All, Body, Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { ActivityService } from '../../common/activity.service';
import { context, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { Bool, Nullable, Required, rowId, Sometimes, Text, Unique } from '../../common/validation';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { accessChanged, permissionListChanged } from './access-cache';
import { RolesService } from './roles.service';

class PermissionForm {
  @Required() @Text(255) name!: string;
  @Nullable() @Text(255) name_ar?: string | null;
  @Required() @Text(255) @Unique('permissions') slug!: string;
  @Required() @Text(255) module!: string;
  @Nullable() @Text() description?: string | null;
  @Nullable() @Text() description_ar?: string | null;
}
class PermissionEditForm extends PermissionForm {
  @Sometimes() @Bool() is_active?: boolean | number | string;
}
const YES = [true, 1, '1'] as unknown[];
const NO = [false, 0, '0'] as unknown[];

@Controller('permissions')
@Screen('signed-in')
@RequirePermission('settings.permissions.view')
export class PermissionsController {
  constructor(private readonly web: WebService, private readonly roles: RolesService, private readonly activity: ActivityService) {}

  /** The old permission screens now live inside the roles screen. */
  @All(['dashboard', 'matrix'])
  index(@Res() _res: Response) {
    return this.web.redirect('/roles');
  }
  @Get() first(@Res() res: Response) { return this.index(res); }
  @Put() put(@Res() res: Response) { return this.index(res); }
  @Patch() patch(@Res() res: Response) { return this.index(res); }
  @Delete() remove(@Res() res: Response) { return this.index(res); }

  private async find(id: string) {
    const permission = await context().db.permissions.findFirst({ where: { id: BigInt(id), deleted_at: null } });
    if (!permission) throw new NotFound();
    return permission;
  }

  @Post() @RequirePermission('settings.permissions.manage')
  async store(@Res() _res: Response, @Body() form: PermissionForm) {
    this.roles.requireSuperAdmin();
    const now = this.roles.now();
    const made = await context().db.$transaction(async (tx) => {
      const permission = await tx.permissions.create({ data: { ...form, is_active: true, created_at: now, updated_at: now } });
      const role = await tx.roles.findFirst({ where: { slug: 'superadmin', deleted_at: null }, select: { id: true } });
      if (role) await tx.role_permission.create({ data: { role_id: role.id, permission_id: permission.id, created_at: now, updated_at: now } });
      return permission;
    });
    await permissionListChanged();
    await accessChanged();
    await this.activity.audit({ type: 'permission', id: made.id, action: 'created', after: { name: made.name, slug: made.slug, module: made.module }, description: 'إنشاء صلاحية جديدة' });
    return this.web.redirect('/permissions', { success: 'تم إنشاء الصلاحية بنجاح' });
  }

  @Put(':id') @RequirePermission('settings.permissions.manage')
  async update(@Res() _res: Response, @Param('id') id: string, @Body() form: PermissionEditForm) {
    const old = await this.find(id);
    this.roles.requireSuperAdmin();
    const { is_active: active, ...fields } = form;
    const now = this.roles.now();
    const saved = await context().db.$transaction(async (tx) => {
      const row = await tx.permissions.update({ where: { id: old.id }, data: { ...fields, ...(active === undefined ? {} : { is_active: YES.includes(active) }), updated_at: now } });
      if (row.is_active !== old.is_active) await this.roles.refreshSuperAdmin(tx);
      return row;
    });
    await permissionListChanged();
    await accessChanged();
    const facts = (p: typeof old) => ({ name: p.name, slug: p.slug, module: p.module });
    await this.activity.audit({ type: 'permission', id: old.id, action: 'updated', before: facts(old), after: facts(saved), description: 'تحديث الصلاحية' });
    return this.web.redirect('/permissions', { success: 'تم تحديث الصلاحية بنجاح' });
  }

  @Delete(':id') @RequirePermission('settings.permissions.manage')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const permission = await this.find(id);
    this.roles.requireSuperAdmin();
    const now = this.roles.now();
    await context().db.$transaction(async (tx) => {
      await tx.role_permission.deleteMany({ where: { permission_id: permission.id } });
      await tx.permissions.update({ where: { id: permission.id }, data: { deleted_at: now, updated_at: now } });
      await this.roles.refreshSuperAdmin(tx);
    });
    await permissionListChanged();
    await accessChanged();
    await this.activity.audit({ type: 'permission', id: permission.id, action: 'deleted', before: { slug: permission.slug }, description: 'حذف الصلاحية' });
    return this.web.redirect('/permissions', { success: 'تم حذف الصلاحية بنجاح' });
  }

  @Post('matrix/toggle') @RequirePermission('settings.permissions.manage')
  async toggle(@Res() _res: Response) {
    this.roles.requireSuperAdmin();
    const { db } = context();
    const body = (web().req.body ?? {}) as Record<string, unknown>;
    const errors: Record<string, string[]> = {};
    const [roleId, permissionId] = [rowId(body.role_id), rowId(body.permission_id)];
    const role = roleId === null ? null : await db.roles.findUnique({ where: { id: roleId } });
    const permission = permissionId === null ? null : await db.permissions.findUnique({ where: { id: permissionId } });
    for (const [field, row] of [['role_id', role], ['permission_id', permission]] as const) {
      const label = field.replace('_', ' ');
      if ((body[field] ?? '') === '') errors[field] = [`${label} مطلوب.`];
      else if (!row) errors[field] = [`القيمة المختارة في ${label} غير موجودة.`];
    }
    if ((body.granted ?? '') === '') errors.granted = ['granted مطلوب.'];
    else if (![...YES, ...NO].includes(body.granted)) errors.granted = ['قيمة granted غير صحيحة.'];
    if (Object.keys(errors).length) throw new ValidationError(errors);
    if (!role || !permission || role.deleted_at || permission.deleted_at) throw new NotFound();
    if (role.is_system && role.slug === 'superadmin') return this.web.json({ message: 'لا يمكن تعديل صلاحيات دور المدير العام.' }, 422);

    const granted = YES.includes(body.granted);
    const link = { role_id: role.id, permission_id: permission.id };
    if (!granted) await db.role_permission.deleteMany({ where: link });
    else if (!(await db.role_permission.count({ where: link }))) await db.role_permission.create({ data: { ...link, created_at: this.roles.now(), updated_at: this.roles.now() } });
    await accessChanged();
    const name = role.name_ar || role.name;
    await this.activity.audit({
      type: 'role_permission', id: role.id, action: granted ? 'permission_granted' : 'permission_revoked',
      before: { permission_id: Number(permission.id), slug: permission.slug }, after: { granted, role_name: name },
      description: granted ? `منح صلاحية «${permission.slug}» للدور «${name}»` : `إزالة صلاحية «${permission.slug}» من الدور «${name}»`,
    });
    return this.web.json({ ok: true, role_id: Number(role.id), permission_id: Number(permission.id), granted });
  }
}
