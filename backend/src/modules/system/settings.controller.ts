import { Controller, Get, Param, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { amount, called, Check, distinct, eachOf, every, flag, formBody, inPlainWords, integer, list, matches, maxItems, nullable, oneOf, plainForm, present, required, Rule, string, text, between, wrongFields } from '../../common/fields';
import { truthy } from '../../common/numbers';
import { PublicFiles } from '../../common/public-files';
import { MODULES, setting, SettingField, SettingModule } from '../../common/settings';
import { image, kinds, maxKilobytes, randomName, Upload } from '../../common/uploads';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { fileUrl } from '../clients/documents';
import { ClientRecords } from '../clients/records.service';
import { StagesService } from '../clients/stages.service';
import { saveSetting, settingsChanged } from '../crm/forms';
import { ClientFilesService } from '../finance/client-files.service';
import { flagged } from '../inventory/lookups';
import { Contracts } from '../work/contracts.service';
import { ProjectSettings, PROJECT_STAGES } from '../work/project-settings.service';

type Field = Omit<SettingField, 'options'> & { name: string; options: Record<string, string> };
const kindOf = (key: string) => (/^(0|[1-9]\d*)$/.test(key) ? Number(key) : key);

/** The settings of the system: one page for each module, how files are numbered, and the stages of projects. */
@Controller('system/settings')
@Screen('signed-in')
@RequirePermission('settings.system.edit')
export class SystemSettingsController {
  constructor(
    private readonly web: WebService, private readonly stages: StagesService, private readonly files: PublicFiles, private readonly records: ClientRecords, private readonly clientFiles: ClientFilesService,
    private readonly contracts: Contracts, private readonly projects: ProjectSettings,
  ) {}

  private canEdit = () => currentUser().can('settings.system.edit');

  @Get() @RequirePermission('settings.system.view')
  hub(@Res() _res: Response) {
    return this.web.page('SystemSettings/Index', { modules: Object.entries(MODULES).filter(([, module]) => !module.parent).map(([slug, { title, subtitle, icon, group }]) => ({ slug, title, subtitle, icon, group })) });
  }

  private async module(slug: string): Promise<{ module: SettingModule; fields: Field[] }> {
    const module = Object.hasOwn(MODULES, slug) ? MODULES[slug]! : null;
    if (!module) throw new NotFound(NOT_FOUND_MESSAGE);
    const stages = module.fields.some(({ options }) => options === 'workflow_stages') ? await this.stages.all(currentUser().tenantId) : {};
    return { module, fields: module.fields.map((field) => ({
      ...field, name: field.key.split('.').at(-1)!,
      // The default stage stays a choice even when it was taken out of the journey.
      options: field.options === 'workflow_stages' ? Object.fromEntries(Object.entries(stages).filter(([key, stage]) => (stage.active && stage.client_id === null) || key === field.default).map(([key, { name }]) => [key, name])) : field.options ?? {},
    })) };
  }

  @Get('modules/:module') @RequirePermission('settings.system.view')
  async show(@Res() _res: Response, @Param('module') slug: string) {
    const { module, fields } = await this.module(slug);
    const user = currentUser();
    return this.web.page('SystemSettings/Module', {
      module: { slug, title: module.title, subtitle: module.subtitle }, parent: module.parent ? { slug: module.parent, title: MODULES[module.parent]!.title } : null,
      fields: await Promise.all(fields.map(async ({ key, name, label, section, help, type, options, min, max }) => {
        const value = await setting(key);
        return { name, label, section: section ?? null, help, type, options: Object.entries(options).map(([option, title]) => ({ value: kindOf(option), title })), min: min ?? null, max: max ?? null, value: type === 'image' ? (value ? fileUrl(text(value)) : null) : value };
      })),
      canEdit: this.canEdit(),
      links: [
        ...(module.links ?? []).filter(({ can }) => can.every((permission) => user.can(permission))).map(({ can: _can, ...link }) => link),
        ...Object.entries(MODULES).filter(([, child]) => child.parent === slug).map(([child, { group, title, subtitle, icon }]) => ({ group: slug === 'crm' ? 'عروض الأسعار والمقايسة' : group, title, description: subtitle, icon, href: `/system/settings/modules/${child}` })),
      ],
    });
  }

  @Put('modules/:module')
  async update(@Res() _res: Response, @Param('module') slug: string) {
    const all = (await this.module(slug)).fields;
    const body = formBody();
    // A tab sends its own fields only. What was not sent stays as it is.
    const fields = flagged(body._partial) ? all.filter(({ name }) => name in body) : all;
    const sent = Object.fromEntries(fields.map(({ name, type }) => [name, type === 'image' ? (body[name] instanceof Upload ? body[name] : null) : type === 'bool' ? flagged(body[name]) : body[name] ?? null]));
    const rules = Object.assign({}, ...fields.map((field) => this.rules(field, sent))) as Record<string, Rule>;
    const errors = await wrongFields(sent, rules, Object.fromEntries(fields.map(({ name, label }) => [name, `${label} مطلوب.`])));
    if (Object.keys(errors).length) throw new ValidationError(inPlainWords(errors));

    // Papers already issued point to the old picture, so it stays.
    const stored: [string, unknown][] = [];
    for (const field of fields) {
      const value = sent[field.name];
      if (field.type !== 'image') stored.push([field.key, this.stored(field, value)]);
      else if (value instanceof Upload) stored.push([field.key, await this.files.keep(value, 'settings', `${randomName(40)}.${value.kind}`)]);
    }
    await this.records.transaction(async ({ tx }) => { for (const [key, value] of stored) await saveSetting(tx, key, value, this.records.now()); });
    await settingsChanged();
    return this.web.back({ success: 'تم حفظ الإعدادات بنجاح.' });
  }

  private rules({ name, label, type, nullable: optional, min = -Infinity, max = Infinity, pattern, rules = [], options }: Field, sent: Record<string, unknown>): Record<string, Rule> {
    const given = optional ? nullable : required;
    const more = [pattern, ...rules.map((rule) => /^regex:(.*)$/s.exec(rule)?.[1])].flatMap((shape) => { const parts = /^\/(.*)\/$/s.exec(shape ?? ''); return parts ? [matches(new RegExp(parts[1]!))] : []; });
    const allowed = oneOf(...Object.keys(options));
    const rule = (): Rule => {
      switch (type) {
        case 'bool': return required(flag);
        case 'int': return given(integer, between(min, max));
        case 'decimal': return given(amount(min, max));
        case 'string': return required(every(string(20), ...more));
        case 'text': return given(every(string(255), ...more));
        case 'textarea': return given(every(string(20_000), ...more));
        case 'select': return required(allowed);
        case 'multiselect': return present(list);
        case 'image': return nullable(every(image, kinds('png', 'jpg', 'jpeg', 'webp'), maxKilobytes(2048)));
      }
    };
    return { [name]: called(label, rule()), ...(type === 'multiselect' && eachOf(sent, name, { '': () => ({ presence: 'sometimes', checks: [allowed] }) })) };
  }
  private stored({ type }: Field, value: unknown): unknown {
    if (value === null) return null;
    if (type === 'int' || type === 'decimal') return Number(value);
    if (type === 'select') return kindOf(text(value));
    return type === 'multiselect' ? [...new Set(Object.values(value as object).map(text))] : value;
  }

  /** The one row, made when it is missing. */
  private general = async () => { const { db } = context(); const now = this.records.now(); return db.system_settings.upsert({ where: { id: 1n }, update: {}, create: { id: 1n, reset_file_numbering_per_branch: false, created_at: now, updated_at: now } }); };

  @Get('general') @RequirePermission('settings.system.view')
  async edit(@Res() _res: Response) {
    const { db } = context();
    const { reset_file_numbering_per_branch: perBranch, auto_create_project_from_contract: opensProjects } = await this.general();
    const year = this.records.now().getUTCFullYear();
    const { tenantId } = currentUser();
    const branches = perBranch ? await db.branches.findMany({ where: { is_active: true, deleted_at: null, ...(tenantId !== null && { tenant_id: tenantId }) }, orderBy: { name: 'asc' }, select: { id: true, name: true, code: true } }) : [{ id: null, name: 'كل الفروع (تسلسل موحّد)', code: null }];
    const preview = [];
    for (const { id, name, code } of branches) preview.push({ branch_id: id, branch_name: name, branch_code: code, next_settlement: await this.clientFiles.nextFileNumber(db, id), next_project: await this.contracts.nextCode(db, year, id) });
    return this.web.page('SystemSettings/General', { setting: { reset_file_numbering_per_branch: perBranch, auto_create_project_from_contract: opensProjects }, canEdit: this.canEdit(), tablesReady: true, numberingPreview: preview, numberingYear: year });
  }

  @Put()
  async updateGeneral(@Res() _res: Response) {
    const body = formBody();
    await this.general();
    await context().db.system_settings.update({ where: { id: 1n }, data: {
      reset_file_numbering_per_branch: flagged(body.reset_file_numbering_per_branch), ...('auto_create_project_from_contract' in body && { auto_create_project_from_contract: flagged(body.auto_create_project_from_contract) }), updated_at: this.records.now(),
    } });
    await web().cache.forget('system_settings.singleton');
    return this.web.back({ success: 'تم حفظ إعدادات النظام بنجاح.' });
  }

  @Get('project-stages') @RequirePermission('settings.system.view')
  async projectStages(@Res() _res: Response) {
    return this.web.page('SystemSettings/ProjectStages', { stages: await this.projects.stages(currentUser().tenantId), defaults: this.projects.completed([]), canEdit: this.canEdit() });
  }

  @Put('project-stages')
  async updateProjectStages(@Res() _res: Response) {
    const shown: Check = (value) => (Object.values(value as Record<string, { visible?: unknown } | null>).some((stage) => truthy(stage?.visible)) ? null : 'أظهر مرحلة واحدة على الأقل');
    const key: Check = (value) => (Object.hasOwn(PROJECT_STAGES, text(value)) || /^c_[a-z0-9]{1,30}$/.test(text(value)) ? null : 'مفتاح المرحلة غير صحيح');
    const most: Check = async (value, label) => ((await maxItems(20)(value, label)) ? 'أقصى عدد للمراحل 20' : null);
    const body = await plainForm((sent) => ({
      stages: required(every(list, most, shown)), ...eachOf(sent, 'stages', { key: (all) => required(string(), distinct(all), key), title: () => required(string(50)), visible: () => required(flag) }),
    }), { 'stages.*.title': 'اسم المرحلة مطلوب' });
    const stages = Object.values(body.stages as Record<string, { key: string; title: string; visible: unknown }>);
    await saveSetting(context().db, `projects.stages.${currentUser().tenantId ?? 0}`, this.projects.completed(stages), this.records.now());
    await settingsChanged();
    return this.web.back({ success: 'تم حفظ مراحل المشروع' });
  }
}
