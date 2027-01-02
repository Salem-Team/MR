import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { formBody, text } from '../../common/fields';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all, ClientScope } from './client-scope';
import { JourneyService } from './journey.service';
import { stageAbilities, StageEditor } from './stage-editor.service';
import { choices, CONDITIONS, DEPARTMENTS, FIELD_STATES, FIELD_TYPES, flowOf, isBaseStage, SENSITIVE } from './stages';
import { StagesService } from './stages.service';

export const departmentChoices = () => Object.entries(DEPARTMENTS).map(([value, { label }]) => ({ value, title: label }));
export const fieldChoices = () => ({ types: choices(FIELD_TYPES), states: choices(FIELD_STATES) });

/** The stages of the journey: for everyone from the settings, and for one client from their file. */
@Controller()
@Screen('signed-in')
@RequirePermission(OWN_RULE)
export class WorkflowStagesController {
  constructor(private readonly web: WebService, private readonly scope: ClientScope, private readonly editor: StageEditor, private readonly journeys: JourneyService, private readonly stages: StagesService) {}

  @Get('system/settings/stage-fields')
  async fields(@Res() _res: Response) {
    const tenantId = this.editor.tenant();
    const visible = all(Prisma.sql`clients.tenant_id = ${tenantId}`, await this.scope.base());
    const chosen = text(web().req.query.client).trim();
    const [id] = chosen ? await this.scope.ids(all(visible, Prisma.sql`clients.id = ${BigInt(/^\d{1,18}/.exec(chosen)?.[0] ?? 0)}`)) : [];
    if (chosen && !id) throw new NotFound(NOT_FOUND_MESSAGE);
    const { db } = context();
    const client = id ? await db.clients.findUniqueOrThrow({ where: { id } }) : null;
    const journey = client ? await this.journeys.load(client) : null;
    const stages = journey ? Object.fromEntries(Object.entries(journey.stages).filter(([, stage]) => stage.active)) : flowOf(await this.stages.all(tenantId));
    return this.web.page('SystemSettings/StageFields', {
      client: client && { id: client.id, name: client.name },
      clients: () => db.$queryRaw`select id, name from clients where ${visible} order by name`,
      can: stageAbilities(currentUser()),
      // The data stage is always first.
      frozen: journey ? Math.max(1, this.editor.frozen(journey)) : 1,
      roles: () => this.stages.roleChoices(),
      stages: Object.entries(stages).map(([key, stage]) => ({
        key, label: stage.name, shared: client !== null && stage.client_id === null, custom: !isBaseStage(key), role: stage.role, department: stage.department, fields: stage.fields,
        conditions: Object.entries(CONDITIONS[key] ?? {}).map(([name, label]) => ({ key: name, default: label, label: stage.conditions[name]?.label ?? label, on: !stage.conditions[name]?.off, sensitive: SENSITIVE.includes(name) })),
      })),
      departments: departmentChoices(), ...fieldChoices(),
    });
  }

  private owner = (id: bigint) => this.scope.find(id).catch(() => { throw new NotFound(NOT_FOUND_MESSAGE); }).then(() => this.scope.open(id));
  private changed = () => this.web.back({ success: 'تم تحديث مراحل الرحلة' });

  @Post('system/settings/stage-fields')
  async addShared(@Res() _res: Response) {
    const tenantId = this.editor.tenant('add');
    const ids = [formBody().client_ids ?? []].flat().map(String);
    if (!ids.length) {
      await this.editor.addShared(tenantId);
      return this.changed();
    }
    if (ids.length > 100 || ids.some((id) => !/^\d{1,18}$/.test(id))) throw new ValidationError({ client_ids: ['اختر حتى 100 عميل'] });
    const chosen = [];
    for (const id of new Set(ids)) {
      const client = await this.owner(BigInt(id));
      if (client.tenant_id !== tenantId) throw new NotFound(NOT_FOUND_MESSAGE);
      chosen.push(client);
    }
    await this.editor.addToEach(chosen);
    return this.web.back({ success: `تمت إضافة المرحلة إلى ${chosen.length} عميل` });
  }

  @Put('system/settings/stage-fields/:key')
  async saveFields(@Res() _res: Response, @Param('key') key: string) {
    await this.editor.saveFields(this.editor.tenant(), key, this.owner);
    return this.web.back({ success: 'تم حفظ حقول المرحلة' });
  }

  @Put('system/settings/stage-fields/:key/name')
  async rename(@Res() _res: Response, @Param('key') key: string) { await this.editor.rename(this.editor.tenant(), key, this.owner); return this.changed(); }

  @Delete('system/settings/stage-fields/:key')
  async removeShared(@Res() _res: Response, @Param('key') key: string) { await this.editor.removeShared(this.editor.tenant('delete'), key); return this.changed(); }

  @Post('system/settings/stage-fields-order')
  async reorderShared(@Res() _res: Response) { await this.editor.reorderShared(this.editor.tenant()); return this.changed(); }

  @Post('leads/:id/workflow/stages')
  async add(@Res() _res: Response, @Param('id') id: string) { await this.editor.add(await this.scope.open(id)); return this.changed(); }

  @Post('leads/:id/workflow/stages/order')
  async reorder(@Res() _res: Response, @Param('id') id: string) { await this.editor.reorder(await this.scope.open(id)); return this.changed(); }

  @Put('leads/:id/workflow/stages/:key')
  async change(@Res() _res: Response, @Param('id') id: string, @Param('key') key: string) { await this.editor.change(await this.scope.open(id), key); return this.changed(); }

  @Delete('leads/:id/workflow/stages/:key')
  async remove(@Res() _res: Response, @Param('id') id: string, @Param('key') key: string) { await this.editor.remove(await this.scope.open(id), key); return this.changed(); }
}
