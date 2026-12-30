import { Body, Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { currentUser, web } from '../../common/context';
import { filtersOf, perPageOf } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { Denied, NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { BranchesService } from './branches.service';
import { CreateBranchDto } from './dto/branch.dto';

@Controller('branches')
@Screen('signed-in')
@RequirePermission('branches.view')
export class BranchScreensController {
  constructor(private readonly web: WebService, private readonly branches: BranchesService, private readonly prisma: TenantPrisma) {}

  @Get()
  index(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    const all = user.branchScope === null;
    const filters = filtersOf(req, ['search', 'is_active']);
    return this.web.page('Branches/Index', {
      branches: () => this.branches.list(req, { ...filters, per_page: String(perPageOf(req)) }),
      filters,
      can: { create: all && user.can('branches.create'), edit: user.can('branches.edit'), delete: all && user.can('branches.delete') },
    });
  }

  @Get('create') @RequirePermission('branches.create')
  create(@Res() _res: Response) {
    this.requireAllBranches();
    return this.web.page('Branches/Create', { managers: () => this.managers() });
  }

  @Post() @RequirePermission('branches.create')
  async store(@Res() _res: Response, @Body() form: CreateBranchDto) {
    this.requireAllBranches();
    await this.branches.create(form);
    return this.web.redirect('/branches', { success: 'تم إنشاء الفرع بنجاح' });
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const branch = await this.find(id);
    const user = currentUser();
    const { db } = this.prisma;
    const mine = { branch_id: branch.id };
    return this.web.page('Branches/Show', {
      // Laravel also sends every column of the branch's people and custodies, which the screen never reads.
      branch: async () => ({ ...branch, ...(await this.branches.linked(branch.id)), manager: await this.branches.manager(branch.manager_id) }),
      employees: () => db.users.findMany({ where: { ...mine, role: { notIn: ['client', 'partner'] } }, select: { id: true, name: true, email: true, status: true, role: true }, orderBy: { name: 'asc' } }),
      clients: () => db.clients.findMany({ where: mine, select: { id: true, name: true, company: true, email: true, status: true }, orderBy: { name: 'asc' } }),
      can: { edit: user.can('branches.edit'), delete: user.branchScope === null && user.can('branches.delete') },
    });
  }

  @Get(':id/edit') @RequirePermission('branches.edit')
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const branch = await this.find(id);
    return this.web.page('Branches/Edit', { branch, managers: () => this.managers() });
  }

  @Put(':id') @RequirePermission('branches.edit')
  update(@Res() _res: Response, @Param('id') id: string, @Body() form: CreateBranchDto) {
    return this.save(id, form);
  }

  @Patch(':id') @RequirePermission('branches.edit')
  patch(@Res() _res: Response, @Param('id') id: string, @Body() form: CreateBranchDto) {
    return this.save(id, form);
  }

  private async save(id: string, form: CreateBranchDto) {
    const branch = await this.find(id);
    await this.branches.update(branch.id, form);
    return this.web.redirect(`/branches/${id}`, { success: 'تم تحديث الفرع بنجاح' });
  }

  @Delete(':id') @RequirePermission('branches.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const branch = await this.find(id);
    this.requireAllBranches();
    if (Object.values(await this.branches.linked(branch.id)).some((count) => count > 0)) return this.web.back({ error: 'لا يمكن حذف الفرع لأنه مرتبط ببيانات أخرى' });
    await this.branches.remove(branch.id);
    return this.web.redirect('/branches', { success: 'تم حذف الفرع بنجاح' });
  }

  /** A branch manager runs one branch and cannot add or remove any. */
  private requireAllBranches() {
    if (currentUser().branchScope !== null) throw new Denied();
  }

  private async find(id: string) {
    const branch = await this.prisma.db.branches.findFirst({ where: { id: BigInt(id) } });
    if (!branch) throw new NotFound();
    const scope = currentUser().branchScope;
    if (scope !== null && scope !== branch.id) throw new Denied();
    return branch;
  }

  private managers = () => this.prisma.db.users.findMany({ where: { status: 'active', role: { notIn: ['client', 'partner'] } }, select: { id: true, name: true, email: true }, orderBy: { name: 'asc' } });
}
