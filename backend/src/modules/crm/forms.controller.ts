import { Controller, Get, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { Check, distinct, eachOf, flag, list, matches, maxItems, oneOf, present, required, Rule, say, string, plainForm } from '../../common/fields';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { ClientScope } from '../clients/client-scope';
import { ProjectSettings, PROJECT_FIELDS } from '../work/project-settings.service';
import { BaseField, CLIENT_FIELDS, ClientForms, CUSTOM_TYPES, FORM_LISTS, FormKind, normalizeForm, Saved, settingsChanged } from './forms';
import { optionNames } from './people';

interface Form { kind: FormKind | null; title: string; back: { module: string; title: string }; fields: Record<string, BaseField>; lists: Record<string, string> }
const CRM = { back: { module: 'crm', title: 'إعدادات CRM' }, fields: CLIENT_FIELDS, lists: FORM_LISTS };
/** A form without a kind is that of projects. */
const FORMS: Record<string, Form> = {
  'crm-client-form': { kind: 'client', title: 'فورم العميل', ...CRM }, 'crm-lead-form': { kind: 'lead', title: 'فورم العميل المحتمل', ...CRM },
  'project-form': { kind: null, title: 'فورم المشروع', back: { module: 'projects', title: 'إعدادات المشاريع' }, fields: PROJECT_FIELDS, lists: { unit_type: 'unit_type' } },
};
type Entry = Record<string, unknown>;

@Controller('system/settings')
@Screen('signed-in')
@RequirePermission('settings.system.edit')
export class CrmFormsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly forms: ClientForms, private readonly projects: ProjectSettings) {}

  /** The unit lists have a permission of their own. */
  private editableLists = ({ lists }: Form) => Object.entries(lists).filter(([, type]) => !['unit_type', 'unit_finishing'].includes(type) || currentUser().can('clients.manage_unit_options'));

  private asked() {
    const slug = web().req.path.split('/').at(-1)!;
    return { slug, form: FORMS[slug]! };
  }

  @Get(Object.keys(FORMS)) @RequirePermission('settings.system.view')
  async edit(@Res() _res: Response) {
    const { slug, form } = this.asked();
    const lists = await Promise.all(this.editableLists(form).map(async ([field, type]) => [field, await optionNames(this.prisma, type)] as const));
    return this.web.page('SystemSettings/CrmClientForm', {
      slug: slug.replace(/-form$/, ''), title: form.title, back: form.back, form: await (form.kind ? this.forms.get(form.kind) : this.projects.form()), lists: Object.fromEntries(lists),
      defaults: form.kind ? normalizeForm({}) : this.projects.defaults(), canEdit: currentUser().can('settings.system.edit'),
    });
  }

  @Put(Object.keys(FORMS))
  async update(@Res() _res: Response) {
    const { form } = this.asked();
    const body = await plainForm((sent) => this.rules(sent, form), {
      steps: 'يجب أن يحتوي الفورم على خطوة واحدة على الأقل', 'steps.*.title': 'اسم الخطوة مطلوب', 'fields.*.label': 'اسم الحقل مطلوب',
    });
    const now = this.scope.now();
    const pick = (rows: unknown, keys: string[]) => Object.values(rows as object).map((row: Entry) => Object.fromEntries(keys.map((key) => [key, row[key]])));
    await context().db.$transaction(async (tx) => {
      const given: Saved = {
        steps: pick(body.steps, ['key', 'title']) as never, review: body.review, fields: pick(body.fields, ['key', 'label', 'type', 'step', 'required', 'visible', 'half', 'options']),
      };
      await (form.kind ? this.forms.save(tx, form.kind, given, now) : this.projects.saveForm(tx, given, now));
      for (const [field, given] of Object.entries((body.lists ?? {}) as Record<string, unknown[]>)) {
        const names = Object.values(given) as string[];
        const mine = { tenant_id: currentUser().tenantId, type: form.lists[field]! };
        // Clients may still use a name taken off the list, so it is only turned off.
        await tx.crm_options.updateMany({ where: { ...mine, name: { notIn: names } }, data: { is_active: false, updated_at: now } });
        for (const [i, name] of names.entries()) {
          const data = { sort_order: i + 1, is_active: true, updated_at: now };
          const { count } = await tx.crm_options.updateMany({ where: { ...mine, name }, data });
          if (!count) await tx.crm_options.create({ data: { ...mine, ...data, name, created_at: now } });
        }
      }
    });
    await settingsChanged();
    return this.web.back({ success: `تم حفظ ${form.title}` });
  }

  private rules(sent: Entry, form: Form): Record<string, Rule> {
    const entries = (value: unknown) => Object.values((value ?? {})).filter((row): row is Entry => row !== null && typeof row === 'object');
    const steps = entries(sent.steps).map((step) => String(step.key));
    const lists = this.editableLists(form).map(([field]) => field);
    const fieldRules = Object.fromEntries(Object.entries((sent.fields ?? {})).flatMap(([i, field]: [string, Entry]) => {
      const base = Object.hasOwn(form.fields, String(field?.key)) ? form.fields[String(field?.key)] : undefined;
      const type: Check = (value) => ((base?.types ?? CUSTOM_TYPES).includes(value as string) ? null : 'نوع الحقل غير مسموح');
      const options: Check = (value) => ((!base || base.options) && field.type === 'select' && !Object.keys(value as object).length ? 'أضف اختياراً واحداً على الأقل للقائمة' : null);
      return [[`fields.${i}.type`, required(string(), type)], [`fields.${i}.options`, present(list, maxItems(100), options)]] as const;
    }));
    const key: Check = (value) => (Object.hasOwn(form.fields, String(value)) || /^c_[a-z0-9]{1,30}$/.test(String(value)) ? null : 'مفتاح الحقل غير صحيح');
    const each = (field: string, name: string, build: (all: unknown[]) => Rule) => eachOf(sent, field, { [name]: build });
    const typed = (name: string) => Object.fromEntries(Object.entries(fieldRules).filter(([path]) => path.endsWith(`.${name}`)));
    const repeated: Check = (value) => { const names = Object.values(value as object); return new Set(names).size < names.length ? 'يوجد اختيار مكرر في القائمة' : null; };
    const some: Check = (value) => (Object.keys(value as object).length ? null : 'أضف اختياراً واحداً على الأقل للقائمة');
    const optionRules = Object.assign({}, ...Object.keys((sent.fields ?? {})).map((i) => eachOf(sent, `fields.${i}.options`, { '': () => required(string(255)) }))) as Record<string, Rule>;
    const listRules = Object.assign({}, ...Object.keys((sent.lists ?? {})).map((name) => eachOf(sent, `lists.${name}`, { '': () => required(string(), say('الاختيار يجب ألا يزيد عن 50 حرفاً', string(50))) }))) as Record<string, Rule>;
    return {
      steps: required(list, maxItems(10)), ...each('steps', 'key', (all) => required(string(), distinct(all), matches(/^[a-z0-9_]{1,40}$/))), ...each('steps', 'title', () => required(string(50))),
      review: required(flag), fields: required(list, maxItems(100)), ...each('fields', 'key', (all) => required(string(), distinct(all), key)), ...each('fields', 'label', () => required(string(100))), ...typed('type'),
      ...each('fields', 'step', () => required(string(), say('خطوة الحقل غير موجودة', oneOf(...steps)))),
      ...Object.assign({}, ...['required', 'visible', 'half'].map((name) => each('fields', name, () => required(flag)))) as Record<string, Rule>, ...typed('options'), ...optionRules,
      lists: { presence: 'sometimes', checks: [list, (value, label) => (Object.keys(value as object).every((name) => lists.includes(name)) ? null : `تنسيق ${label} غير صحيح.`)] },
      ...each('lists', '', () => ({ presence: 'sometimes', checks: [list, some, maxItems(200), repeated] })), ...listRules,
    };
  }
}
