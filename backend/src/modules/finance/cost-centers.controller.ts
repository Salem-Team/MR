import { Controller, Delete, Get, Param, Post, Put, Patch, Res } from '@nestjs/common';
import { cost_centers, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { Check, eachOf, flag, formBody, list, nullable, plainForm, required, string, text } from '../../common/fields';
import { filtersOf, paginate } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { all } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { asked, contains, flagged } from '../inventory/lookups';
import { FinanceLists } from './lists';

const { sql, raw } = Prisma;
const [DASHBOARD, VIEW] = ['finance.dashboard.view', 'finance.cost_centers.view'];
const HOME = '/finance/cost-centers';
const LISTS = ['sub_statements', 'expense_types', 'spend_parties'] as const;
const USED_IN = ['journal_entry_lines', 'expenses', 'custodies', 'custody_expenses', 'payments', 'invoices', 'client_file_invoice_payments', 'supplier_payments', 'liabilities', 'stock_movements'];

@Controller('finance/cost-centers')
@Screen('signed-in')
@RequirePermission(DASHBOARD, VIEW)
export class CostCentersController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords) {}
  private get scope() { return this.lists.scope; }

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const { rows, total } = await this.lists.page<cost_centers>('cost_centers', all(this.scope.rows('cost_centers', 't'), asked('search') ? contains(asked('search'), 't.name', 't.code') : sql`true`), sql`t.code, t.id`, 15);
    const branches = new Map((await this.lists.names('branches')).map((row) => [row.id, row]));
    return this.web.page('Finance/CostCenters/Index', {
      centers: paginate(req, rows.map((row) => ({ ...row, branch: (row.branch_id && branches.get(row.branch_id)) || null })), total, 15), filters: filtersOf(req, ['search']), can: this.lists.can('cost_centers'),
    });
  }

  @Get('create') @RequirePermission(DASHBOARD, VIEW, 'finance.cost_centers.create')
  async create(@Res() _res: Response) { return this.web.page('Finance/CostCenters/Form', { center: null, branches: await this.lists.names('branches') }); }

  @Get(':id/edit') @RequirePermission(DASHBOARD, VIEW, 'finance.cost_centers.edit')
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const { id: key, code, name, project_id, branch_id, is_active, sub_statements, expense_types, spend_parties } = await this.scope.find<cost_centers>('cost_centers', id);
    return this.web.page('Finance/CostCenters/Form', { center: { id: key, code, name, project_id, branch_id, is_active, sub_statements, expense_types, spend_parties }, branches: await this.lists.names('branches') });
  }

  @Post() @RequirePermission(DASHBOARD, VIEW, 'finance.cost_centers.create')
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const now = this.records.now();
    await context().db.cost_centers.create({ data: { ...(await this.form(null)), tenant_id: currentUser().tenantId, created_at: now, updated_at: now } as Prisma.cost_centersUncheckedCreateInput });
    return this.web.redirect(HOME, { success: 'تم إنشاء مركز التكلفة بنجاح' });
  }

  @Put(':id') @RequirePermission(DASHBOARD, VIEW, 'finance.cost_centers.edit')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.scope.find<cost_centers>('cost_centers', id);
    await this.scope.mayWrite(row);
    const data = await this.form(row);
    await this.records.transaction(async ({ tx }) => {
      const saved = await tx.cost_centers.update({ where: { id: row.id }, data: { ...data, updated_at: this.records.now() } });
      // A center given its first branch brings its earlier lines along. Lines that have a branch keep it.
      if (saved.branch_id && saved.branch_id !== row.branch_id) await tx.journal_entry_lines.updateMany({ where: { cost_center_id: row.id, branch_id: null }, data: { branch_id: saved.branch_id } });
    });
    return this.web.redirect(HOME, { success: 'تم تحديث مركز التكلفة بنجاح' });
  }
  @Patch(':id') @RequirePermission(DASHBOARD, VIEW, 'finance.cost_centers.edit')
  patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }

  @Delete(':id') @RequirePermission(DASHBOARD, VIEW, 'finance.cost_centers.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.scope.find<cost_centers>('cost_centers', id);
    await this.scope.mayWrite(row);
    if (row.project_id || (await this.used(row.id))) throw new ValidationError({ error: ['لا يمكن حذف مركز مرتبط بمشروع أو مستخدم في حركات. يمكنك إيقافه بدلاً من ذلك.'] });
    const now = this.records.now();
    await context().db.cost_centers.update({ where: { id: row.id }, data: { deleted_at: now, updated_at: now } });
    return this.web.redirect(HOME, { success: 'تم حذف مركز التكلفة بنجاح' });
  }
  private async used(id: bigint) {
    const [row] = await context().db.$queryRaw<{ used: boolean }[]>`select ${Prisma.join([...USED_IN.map((table) => sql`exists (select 1 from ${raw(table)} where cost_center_id = ${id})`), sql`exists (select 1 from users where default_cost_center_id = ${id})`], ' or ')} as used`;
    return row!.used;
  }

  /** The code, name and branch of a project's center are the project's. */
  private async form(row: cost_centers | null): Promise<Prisma.cost_centersUncheckedUpdateInput> {
    const ofProject = Boolean(row?.project_id);
    const tenant = row?.tenant_id ?? currentUser().tenantId;
    const free: Check = async (value) => ((await context().db.cost_centers.count({ where: { code: text(value), deleted_at: null, tenant_id: tenant, ...(row && { id: { not: row.id } }) } })) ? 'الكود مستخدم في مركز آخر' : null);
    const body = await plainForm((sent) => ({
      ...Object.fromEntries(LISTS.map((name) => [name, nullable(list)])), ...LISTS.reduce((rules, name) => ({ ...rules, ...eachOf(sent, name, { '': () => nullable(string(255)) }) }), {}),
      code: ofProject ? nullable() : required(string(50), free), name: ofProject ? nullable() : required(string(255)), branch_id: nullable(this.scope.among('branches')), is_active: required(flag),
    }), { code: 'كود المركز مطلوب', name: 'اسم المركز مطلوب' });
    const lists = LISTS.filter((name) => name in body).map((name) => [name, Object.values(body[name] ?? {}).map((entry) => text(entry).trim()).filter(Boolean)]);
    return { ...(Object.fromEntries(lists) as Record<string, string[]>), is_active: flagged(body.is_active), ...(!ofProject && { code: text(body.code), name: text(body.name), ...('branch_id' in formBody() && { branch_id: idOf(body.branch_id) }) }) };
  }
}
