import { Injectable } from '@nestjs/common';
import { currentUser } from '../../common/context';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { text } from '../../common/fields';
import { MODULES, setting, SettingField, SettingModule } from '../../common/settings';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { fileUrl } from '../clients/documents';
import { StagesService } from '../clients/stages.service';

export type Field = Omit<SettingField, 'options'> & { name: string; options: Record<string, string> };
export const kindOf = (key: string) => (/^(0|[1-9]\d*)$/.test(key) ? Number(key) : key);

/** The settings of one module. HR and accounts also show theirs inside their own screens. */
@Injectable()
export class ModulePages {
  constructor(private readonly web: WebService, private readonly stages: StagesService) {}

  async module(slug: string): Promise<{ module: SettingModule; fields: Field[] }> {
    const module = Object.hasOwn(MODULES, slug) ? MODULES[slug]! : null;
    if (!module) throw new NotFound(NOT_FOUND_MESSAGE);
    const stages = module.fields.some(({ options }) => options === 'workflow_stages') ? await this.stages.all(currentUser().tenantId) : {};
    return { module, fields: module.fields.map((field) => ({
      ...field, name: field.key.split('.').at(-1)!,
      // The default stage stays a choice even when it was taken out of the journey.
      options: field.options === 'workflow_stages' ? Object.fromEntries(Object.entries(stages).filter(([key, stage]) => (stage.active && stage.client_id === null) || key === field.default).map(([key, { name }]) => [key, name])) : field.options ?? {},
    })) };
  }

  /** What the screen shows of a module: its fields with their values, and the other screens it leads to. */
  async parts(slug: string) {
    const { module, fields } = await this.module(slug);
    const user = currentUser();
    return {
      fields: await Promise.all(fields.map(async ({ key, name, label, section, help, type, options, min, max }) => {
        const value = await setting(key);
        return { name, label, section: section ?? null, help, type, options: Object.entries(options).map(([option, title]) => ({ value: kindOf(option), title })), min: min ?? null, max: max ?? null, value: type === 'image' ? (value ? fileUrl(text(value)) : null) : value };
      })),
      canEdit: user.can('settings.system.edit'),
      links: [
        ...(module.links ?? []).filter(({ can }) => can.every((permission) => user.can(permission))).map(({ can: _can, ...link }) => link),
        ...Object.entries(MODULES).filter(([, child]) => child.parent === slug).map(([child, { group, title, subtitle, icon }]) => ({ group: slug === 'crm' ? 'عروض الأسعار والمقايسة' : group, title, description: subtitle, icon, href: `/system/settings/modules/${child}` })),
      ],
    };
  }

  async page(slug: string) {
    const parts = await this.parts(slug);
    const { title, subtitle, parent } = MODULES[slug]!;
    return this.web.page('SystemSettings/Module', { module: { slug, title, subtitle }, parent: parent ? { slug: parent, title: MODULES[parent]!.title } : null, ...parts });
  }
}
