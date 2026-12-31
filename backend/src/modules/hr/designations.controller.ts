import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { designations as Title, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { OpenedByHrSettings, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { amount, Check, every, exists, flag, list, nullable, oneOf, required, sometimes, string, text, validForm } from '../../common/fields';
import { float } from '../../common/numbers';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { labelOf } from '../../common/validation';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { asked, flagged } from '../inventory/lookups';
import { accessChanged, designationListChanged } from '../roles/access-cache';
import { titleCreated, titleDeleted, titleRenamed } from '../roles/job-titles';
import { RolesService } from '../roles/roles.service';
import { HrService } from './hr.service';
import { stay } from './stay';

const HOME = '/hr/designations';
const [VIEW, CREATE, EDIT, DELETE] = ['view', 'create', 'edit', 'delete'].map((action) => `hr.designations.${action}`) as [string, string, string, string];
const OPENED = [VIEW, CREATE, EDIT];
const LEVELS = ['junior', 'mid', 'senior', 'lead', 'manager', 'director', 'executive'];
const NAMED = { id: true, name: true, name_ar: true };

export const titleRow = (title: Title) => ({ ...title, min_salary: title.min_salary && title.min_salary.toFixed(2), max_salary: title.max_salary && title.max_salary.toFixed(2) });

/** Job titles. Each has a role of its own, which carries what its holders may do. */
@Controller('hr/designations')
@Screen('signed-in')
@RequirePermission(VIEW)
export class DesignationsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly roles: RolesService) {}

  /** How many employees hold each of these. */
  private async holders(ids: bigint[]) {
    const counts = await context().db.users.groupBy({ by: ['designation_id'], where: { designation_id: { in: ids }, deleted_at: null }, _count: true });
    return (id: bigint) => counts.find((one) => one.designation_id === id)?._count ?? 0;
  }

  @Get() @OpenedByHrSettings(...OPENED)
  async index(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    const perPage = perPageOf(req);
    const { designations } = this.prisma.db;
    const like = { contains: asked('search'), mode: 'insensitive' as const };
    const where: Prisma.designationsWhereInput = { ...(asked('search') && { OR: [{ name: like }, { name_ar: like }] }), ...(asked('level') && { level: asked('level') }), ...(['0', '1'].includes(asked('is_active')) && { is_active: asked('is_active') === '1' }) };
    const [total, rows, everyone] = await Promise.all([
      designations.count({ where }), designations.findMany({ where, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], skip: (pageOf(req) - 1) * perPage, take: perPage }), designations.findMany({ select: { level: true, is_active: true } }),
    ]);
    const [parents, held] = await Promise.all([designations.findMany({ where: { id: { in: rows.flatMap((row) => row.parent_id ?? []) } } }), this.holders(rows.map((row) => row.id))]);
    return this.web.page('HR/Designations/Index', {
      designations: paginate(req, rows.map((row) => { const parent = parents.find((one) => one.id === row.parent_id); return { ...titleRow(row), employees_count: held(row.id), parent: parent ? titleRow(parent) : null }; }), total, perPage),
      stats: { total: everyone.length, active: everyone.filter((one) => one.is_active).length, by_level: Object.fromEntries(LEVELS.map((level) => [level, everyone.filter((one) => one.level === level).length])) },
      filters: filtersOf(req, ['search', 'level', 'is_active']), can: { create: user.can(CREATE), edit: user.can(EDIT), delete: user.can(DELETE) },
    });
  }

  private others = (id?: bigint) => this.prisma.db.designations.findMany({ where: id ? { id: { not: id } } : {}, select: NAMED, orderBy: { id: 'asc' } });

  @Get('create') @RequirePermission(VIEW, CREATE) @OpenedByHrSettings(...OPENED)
  async create(@Res() _res: Response) { return this.web.page('HR/Designations/Create', { designations: await this.others() }); }

  @Get(':id') @OpenedByHrSettings(...OPENED)
  async show(@Res() _res: Response, @Param('id') id: string) {
    const title = await this.find(id);
    const { designations } = this.prisma.db;
    const [parent, children] = await Promise.all([title.parent_id === null ? null : designations.findFirst({ where: { id: title.parent_id }, select: { ...NAMED, level: true } }), designations.findMany({ where: { parent_id: title.id }, orderBy: { id: 'asc' }, select: { ...NAMED, level: true, is_active: true } })]);
    const held = await this.holders([title.id, ...children.map((child) => child.id)]);
    const { name, name_ar, description, level, min_salary, max_salary, is_active, created_at } = titleRow(title);
    return this.web.page('HR/Designations/Show', {
      designation: { id: title.id, name, name_ar, description, level, parent, children: children.map((child) => ({ ...child, employees_count: held(child.id) })), min_salary, max_salary, is_active, employees_count: held(title.id), created_at }, levelOrder: LEVELS,
    });
  }

  @Get(':id/edit') @RequirePermission(VIEW, EDIT) @OpenedByHrSettings(...OPENED)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const title = await this.find(id);
    return this.web.page('HR/Designations/Edit', { designation: titleRow(title), designations: await this.others(title.id) });
  }

  private async form() {
    const atLeastMin = (min: unknown): Check => (value, label) => (text(min) && float(value) >= float(min) ? null : `يجب أن تكون قيمة ${label} أكبر من أو تساوي ${text(min) || labelOf('min_salary')}.`);
    const body = await validForm((sent) => ({
      name: required(string(255)), name_ar: nullable(string(255)), description: nullable(string()), level: required(oneOf(...LEVELS)), parent_id: nullable(exists('designations', { ...this.hr.company(), deleted_at: null })),
      responsibilities: nullable(list), requirements: nullable(list), min_salary: nullable(amount()), max_salary: nullable(every(amount(), atLeastMin(sent.min_salary))), is_active: sometimes(flag),
    }));
    const sent = <T>(key: string, value: T) => (body[key] === undefined ? {} : { [key]: value });
    const words = (key: string) => sent(key, text(body[key]) || null);
    const parts = (key: string) => sent(key, body[key] === null ? Prisma.DbNull : (body[key] as Prisma.InputJsonValue));
    return {
      name: text(body.name), ...words('name_ar'), ...words('description'), level: text(body.level), ...sent('parent_id', idOf(body.parent_id)), ...parts('responsibilities'), ...parts('requirements'), ...words('min_salary'), ...words('max_salary'),
      ...sent('is_active', flagged(body.is_active)), updated_at: this.hr.now(),
    } as { name: string; level: string; updated_at: Date; parent_id?: bigint | null } & Omit<Prisma.designationsUncheckedCreateInput, 'parent_id'>;
  }

  @Post() @RequirePermission(VIEW, CREATE) @OpenedByHrSettings(...OPENED)
  async store(@Res() _res: Response) {
    const data = await this.form();
    await this.hr.transaction(async (tx) => titleCreated(tx, this.roles, await this.prisma.within(tx).designations.create({ data: { ...data, created_at: data.updated_at } }), data.updated_at));
    await designationListChanged(currentUser().tenantId);
    return this.web.redirect(stay(HOME), { success: 'تم إنشاء المسمى الوظيفي بنجاح' });
  }

  @Put(':id') @RequirePermission(VIEW, EDIT) @OpenedByHrSettings(...OPENED)
  update(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }
  @Patch(':id') @RequirePermission(VIEW, EDIT) @OpenedByHrSettings(...OPENED)
  patch(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }

  private async save(id: string) {
    const title = await this.find(id);
    const data = await this.form();
    if (data.parent_id && data.parent_id !== title.parent_id && (await this.isUnder(data.parent_id, title.id))) return this.web.backWithErrors({ parent_id: ['Cannot create circular reference in designation hierarchy'] });
    await this.hr.transaction(async (tx) => {
      const saved = await tx.designations.update({ where: { id: title.id }, data });
      if (saved.name !== title.name || saved.name_ar !== title.name_ar) await titleRenamed(tx, saved, data.updated_at);
    });
    await designationListChanged(title.tenant_id);
    return this.web.redirect(stay(`${HOME}/${id}`), { success: 'تم تحديث المسمى الوظيفي بنجاح' });
  }

  /** Whether a title is this one or stands somewhere below it. */
  private async isUnder(id: bigint, top: bigint) {
    const parents = new Map((await this.prisma.db.designations.findMany({ select: { id: true, parent_id: true } })).map((row) => [row.id, row.parent_id]));
    const seen = new Set<bigint>();
    for (let at: bigint | null = id; at !== null && !seen.has(at); at = parents.get(at) ?? null) { if (at === top) return true; seen.add(at); }
    return false;
  }

  @Delete(':id') @RequirePermission(VIEW, DELETE)
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const title = await this.find(id);
    const { db } = context();
    const [holders, below, given] = await Promise.all([
      db.users.count({ where: { designation_id: title.id, deleted_at: null } }), this.prisma.db.designations.count({ where: { parent_id: title.id } }),
      title.role_id === null ? 0 : db.user_role.count({ where: { role_id: title.role_id, users_user_role_user_idTousers: { deleted_at: null } } }),
    ]);
    if (holders + below + given) return this.web.back({ error: 'لا يمكن حذف مسمى وظيفي مرتبط بموظفين أو مسميات فرعية' });
    const roleGone = await this.hr.transaction(async (tx) => {
      const now = this.hr.now();
      await tx.designations.update({ where: { id: title.id }, data: { deleted_at: now, updated_at: now } });
      return titleDeleted(tx, title, now);
    });
    if (roleGone) await accessChanged([]);
    await designationListChanged(title.tenant_id);
    return this.web.redirect(stay(HOME), { success: 'تم حذف المسمى الوظيفي بنجاح' });
  }

  private async find(id: string): Promise<Title> {
    const title = await this.prisma.db.designations.findFirst({ where: { id: BigInt(id) } });
    if (!title) throw new NotFound();
    return title;
  }
}
