import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser } from '../../common/context';
import { distinct, eachOf, exists, flag, integer, list, nullable, present, required, string, plainForm } from '../../common/fields';
import { truthy } from '../../common/numbers';
import { rowId } from '../../common/validation';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { ClientScope } from '../clients/client-scope';
import { NAMED, ownUser, staff } from './people';

@Controller('system/settings')
@Screen('signed-in')
@RequirePermission('settings.system.edit')
export class CrmTeamsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly scope: ClientScope) {}

  @Get('crm-teams') @RequirePermission('settings.system.view')
  async index(@Res() _res: Response) {
    const mine = this.prisma.owned();
    const teams = await this.prisma.db.crm_teams.findMany({ orderBy: { name: 'asc' }, include: { users: { select: { ...NAMED, tenant_id: true, deleted_at: true } }, crm_team_user: { where: { users: mine }, include: { users: { select: NAMED } } } } });
    const { tenantId } = currentUser();
    return this.web.page('SystemSettings/CrmTeams', {
      teams: teams.map(({ users: leader, crm_team_user: members, ...team }) => ({
        ...team, leader: leader && !leader.deleted_at && (tenantId === null || leader.tenant_id === tenantId) ? { id: leader.id, name: leader.name } : null,
        members: members.map(({ users, crm_team_id, user_id }) => ({ ...users, pivot: { crm_team_id, user_id } })),
      })),
      users: await staff(), canEdit: currentUser().can('settings.system.edit'),
    });
  }

  @Post('crm-teams')
  async store(@Res() _res: Response) {
    await this.save(null);
    return this.web.back({ success: 'تمت إضافة الفريق' });
  }

  @Put('crm-teams/:id')
  async update(@Res() _res: Response, @Param('id') id: string) {
    await this.save(await this.find(id));
    return this.web.back({ success: 'تم تحديث الفريق' });
  }

  @Delete('crm-teams/:id')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    await context().db.crm_teams.delete({ where: { id: await this.find(id) } });
    return this.web.back({ success: 'تم حذف الفريق' });
  }

  private async find(id: string) {
    const team = await this.prisma.db.crm_teams.findFirst({ where: { id: BigInt(id) }, select: { id: true } });
    if (!team) throw new NotFound();
    return team.id;
  }

  private async save(id: bigint | null) {
    const user = exists('users', ownUser());
    const body = await plainForm((form) => ({
      name: required(string(100)), leader_id: nullable(integer, user), is_active: required(flag), member_ids: present(list), ...eachOf(form, 'member_ids', { '': (all) => ({ presence: 'sometimes', checks: [integer, distinct(all), user] }) }),
    }), { name: 'اسم الفريق مطلوب' });
    const now = this.scope.now();
    const members = Object.values(body.member_ids ?? {}).map((member) => BigInt(member as string));
    await context().db.$transaction(async (tx) => {
      const data = { name: body.name as string, is_active: truthy(body.is_active), updated_at: now, ...('leader_id' in body ? { leader_id: rowId(body.leader_id) } : {}) };
      const team = id === null ? await tx.crm_teams.create({ data: { ...data, tenant_id: currentUser().tenantId, created_at: now } }) : await tx.crm_teams.update({ where: { id }, data });
      await tx.crm_team_user.deleteMany({ where: { crm_team_id: team.id, user_id: { notIn: members } } });
      await tx.crm_team_user.createMany({ data: members.map((userId) => ({ crm_team_id: team.id, user_id: userId })), skipDuplicates: true });
    });
  }

  @Get('crm-assignment') @RequirePermission('settings.system.view')
  async assignment(@Res() _res: Response) {
    const row = await context().db.crm_auto_assignments.findFirst({ where: { tenant_id: currentUser().tenantId } });
    const teams = await this.prisma.db.crm_teams.findMany({ orderBy: { name: 'asc' }, select: { ...NAMED, is_active: true } });
    const known = new Set(teams.map((team) => Number(team.id)));
    return this.web.page('SystemSettings/CrmAssignment', {
      // A deleted team stays in the saved list and would make the next save fail.
      settings: { enabled: row?.enabled ?? false, team_ids: ((row?.team_ids ?? []) as number[]).filter((id) => known.has(id)), user_ids: row?.user_ids ?? [] },
      teams, users: await staff(), canEdit: currentUser().can('settings.system.edit'),
    });
  }

  @Put('crm-assignment')
  async saveAssignment(@Res() _res: Response) {
    const { tenantId } = currentUser();
    const each = (table: 'users' | 'crm_teams', where: object) => ({ '': () => ({ presence: 'sometimes' as const, checks: [integer, exists(table, where)] }) });
    const body = await plainForm((form) => ({
      enabled: required(flag), team_ids: present(list), ...eachOf(form, 'team_ids', each('crm_teams', { tenant_id: tenantId })), user_ids: present(list), ...eachOf(form, 'user_ids', each('users', ownUser())),
    }));
    const { db } = context();
    const now = this.scope.now();
    const numbers = (value: unknown) => Object.values(value ?? {}).map(Number);
    const data = { enabled: truthy(body.enabled), team_ids: numbers(body.team_ids), user_ids: numbers(body.user_ids), updated_at: now };
    const row = await db.crm_auto_assignments.findFirst({ where: { tenant_id: tenantId }, select: { id: true } });
    await (row ? db.crm_auto_assignments.update({ where: { id: row.id }, data }) : db.crm_auto_assignments.create({ data: { ...data, tenant_id: tenantId, created_at: now } }));
    return this.web.back({ success: 'تم حفظ إعدادات التوزيع التلقائي' });
  }
}
