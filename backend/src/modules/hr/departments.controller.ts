import { Body, Controller, Delete, Get, Inject, Param, Patch, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { OpenedByHrSettings, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { wallClockNow } from '../../common/dates';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { Bool, Nullable, Required, Sometimes, Text } from '../../common/validation';
import { ENV, Env } from '../../config/env';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { stay } from './stay';

class DepartmentForm {
  @Required() @Text(255) name!: string;
  @Nullable() @Text() description?: string | null;
  @Nullable() @Text(7) color?: string | null;
  @Nullable() @Text(50) icon?: string | null;
  @Sometimes() @Bool() is_active?: boolean | number | string;
}
const OPENED = ['hr.departments.view', 'hr.departments.create', 'hr.departments.edit'];

@Controller('hr/departments')
@Screen('signed-in')
@RequirePermission('hr.departments.view')
export class DepartmentsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, @Inject(ENV) private readonly env: Env) {}

  @Get() @OpenedByHrSettings(...OPENED)
  index(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    const filters = filtersOf(req, ['search', 'is_active']);
    return this.web.page('HR/Departments/Index', {
      departments: () => this.list(filters),
      filters,
      can: { create: user.can('hr.departments.create'), edit: user.can('hr.departments.edit'), delete: user.can('hr.departments.delete') },
    });
  }

  private async list(filters: { search?: string | null; is_active?: string | null }) {
    const { req } = web();
    const perPage = perPageOf(req);
    const like = { contains: filters.search ?? '', mode: 'insensitive' as const };
    const where = {
      ...(filters.search ? { OR: [{ name: like }, { code: like }] } : {}),
      ...(filters.is_active == null ? {} : { is_active: filters.is_active === '1' }),
    };
    const { departments } = this.prisma.db;
    const [total, rows] = await Promise.all([
      departments.count({ where }),
      departments.findMany({ where, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], skip: (pageOf(req) - 1) * perPage, take: perPage }),
    ]);
    return paginate(req, rows, total, perPage);
  }

  @Get('create') @RequirePermission('hr.departments.create') @OpenedByHrSettings(...OPENED)
  create(@Res() _res: Response) {
    return this.web.page('HR/Departments/Create', {});
  }

  @Post() @RequirePermission('hr.departments.create') @OpenedByHrSettings(...OPENED)
  async store(@Res() _res: Response, @Body() form: DepartmentForm) {
    const now = wallClockNow(this.env.timezone);
    await this.prisma.db.departments.create({ data: { ...this.values(form), code: await this.freeCode(), created_at: now, updated_at: now } });
    await this.listChanged();
    return this.web.redirect(stay('/hr/departments'), { success: 'تم إنشاء القسم بنجاح' });
  }

  @Get(':id') @OpenedByHrSettings(...OPENED)
  async show(@Res() _res: Response, @Param('id') id: string) {
    const { id: key, name, code, description, color, icon, is_active, created_at, updated_at } = await this.find(id);
    const users = await context().db.users.count({ where: { department_id: key, deleted_at: null } });
    return this.web.page('HR/Departments/Show', { department: { id: key, name, code, description, color, icon, is_active, users_count: users, created_at, updated_at } });
  }

  @Get(':id/edit') @RequirePermission('hr.departments.edit') @OpenedByHrSettings(...OPENED)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    return this.web.page('HR/Departments/Edit', { department: await this.find(id) });
  }

  @Put(':id') @RequirePermission('hr.departments.edit') @OpenedByHrSettings(...OPENED)
  update(@Res() _res: Response, @Param('id') id: string, @Body() form: DepartmentForm) {
    return this.save(id, form);
  }

  @Patch(':id') @RequirePermission('hr.departments.edit') @OpenedByHrSettings(...OPENED)
  patch(@Res() _res: Response, @Param('id') id: string, @Body() form: DepartmentForm) {
    return this.save(id, form);
  }

  private async save(id: string, form: DepartmentForm) {
    const department = await this.find(id);
    await this.prisma.db.departments.update({ where: { id: department.id }, data: { ...this.values(form), updated_at: wallClockNow(this.env.timezone) } });
    await this.listChanged();
    return this.web.redirect(stay(`/hr/departments/${id}`), { success: 'تم تحديث القسم بنجاح' });
  }

  @Delete(':id') @RequirePermission('hr.departments.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const department = await this.find(id);
    const now = wallClockNow(this.env.timezone);
    await this.prisma.db.departments.update({ where: { id: department.id }, data: { deleted_at: now, updated_at: now } });
    await this.listChanged();
    return this.web.redirect(stay('/hr/departments'), { success: 'تم حذف القسم بنجاح' });
  }

  private async find(id: string) {
    const department = await this.prisma.db.departments.findFirst({ where: { id: BigInt(id) } });
    if (!department) throw new NotFound();
    return department;
  }

  /** The colour column takes no null: without one the department keeps its colour, or gets the default. */
  private values({ color, is_active: active, ...text }: DepartmentForm) {
    return { ...text, ...(color ? { color } : {}), ...(active === undefined ? {} : { is_active: [true, 1, '1'].includes(active) }) };
  }

  /** The column is unique across companies and deleted rows, so all of them count. */
  private async freeCode() {
    const { departments } = context().db;
    let number = Number((await departments.aggregate({ _max: { id: true } }))._max.id ?? 0n);
    for (;;) {
      const code = `DEP-${String(++number).padStart(3, '0')}`;
      if (!(await departments.count({ where: { code } }))) return code;
    }
  }

  /** Laravel caches the names shown in its drop-down lists. */
  private listChanged() {
    return web().cache.forget(`hr_departments_list_t${currentUser().tenantId ?? 0}`, 'hr_departments_list');
  }
}
