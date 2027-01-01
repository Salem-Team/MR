import { Injectable } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import { context, currentUser, web } from '../../common/context';
import { amount, Check, list, oneOf, parseDay, Rule, say, string } from '../../common/fields';
import { truthy } from '../../common/numbers';
import { setting } from '../../common/settings';
import { TenantPrisma } from '../../prisma/databases';
import { optionNames } from './people';

export interface BaseField { label: string; types: string[]; step: string; required?: boolean; half?: boolean; locked?: string[]; options?: string[]; edit_only?: boolean }
export interface FormField { key: string; label: string; type: string; types: string[]; step: string; required: boolean; visible: boolean; half: boolean; options: string[]; custom: boolean; locked: string[]; edit_only: boolean }
export interface FormStep { key: string; title: string }
export interface FormDefinition { steps: FormStep[]; review: boolean; fields: FormField[] }

const STEPS: FormStep[] = [{ key: 'contact', title: 'التواصل' }, { key: 'source', title: 'المصدر والإسناد' }, { key: 'details', title: 'تفاصيل العميل' }];
const CHOICE = ['combobox', 'select', 'text'];
/** The first type is the default. locked: what the settings cannot change. */
export const CLIENT_FIELDS: Record<string, BaseField> = {
  name: { label: 'اسم العميل', types: ['text'], step: 'contact', required: true, locked: ['visible', 'required'] },
  phone: { label: 'الهاتف', types: ['phone'], step: 'contact', required: true },
  email: { label: 'البريد الإلكتروني', types: ['email'], step: 'contact' },
  unit_type: { label: 'نوع الوحدة', types: CHOICE, step: 'contact', required: true, half: true },
  unit_location: { label: 'مكان الوحدة', types: CHOICE, step: 'contact', required: true, half: true },
  unit_finishing: { label: 'حالة الوحدة', types: CHOICE, step: 'contact', required: true, half: true },
  unit_area: { label: 'مساحة الوحدة', types: ['text', 'number'], step: 'contact', required: true, half: true },
  lead_status_id: { label: 'مرحلة المتابعة', types: ['stage'], step: 'contact' },
  source: { label: 'المصدر', types: ['select'], step: 'source', half: true },
  priority: { label: 'الأولوية', types: ['select'], step: 'source', half: true },
  branch_id: { label: 'الفرع التابع له العميل', types: ['branch'], step: 'source', half: true },
  assigned_to: { label: 'مسؤول المبيعات', types: ['assignee'], step: 'source', half: true },
  status: { label: 'الحالة', types: ['select'], step: 'source', required: true, locked: ['required'] },
  follow_up_at: { label: 'موعد المتابعة (التقويم)', types: ['datetime'], step: 'details', locked: ['required'], edit_only: true },
  notes: { label: 'الملاحظات', types: ['textarea', 'text'], step: 'details' },
  // The owner asked that this one is never taken away.
  portal: { label: 'تفعيل حساب دخول للعميل', types: ['portal'], step: 'details', locked: ['visible', 'required'] },
};
export const CUSTOM_TYPES = ['text', 'textarea', 'number', 'date', 'select', 'switch'];
export const FORM_LISTS: Record<string, string> = { unit_type: 'unit_type', unit_location: 'area', unit_finishing: 'unit_finishing', source: 'lead_source', priority: 'priority' };
export type FormKind = 'client' | 'lead';

export type Saved = { steps?: FormStep[]; review?: unknown; fields?: Record<string, unknown>[] };

/** Fills in what a saved form lacks and puts back what may not change, so that an old saved form never breaks the screen. */
export function normalizeForm(form: Saved, kind: { steps: FormStep[]; fields: Record<string, BaseField>; review: boolean } = { steps: STEPS, fields: CLIENT_FIELDS, review: true }): FormDefinition {
  const steps = form.steps?.length ? Object.values(form.steps) : kind.steps;
  const saved = form.fields ?? [];
  const missing = Object.keys(kind.fields).filter((key) => !saved.some((field) => field.key === key)).map((key) => ({ key }));
  const fields = [...saved, ...missing].map((given) => {
    const key = String(given.key);
    const base = kind.fields[key];
    const field = { label: base?.label ?? key, type: base?.types[0] ?? 'text', step: base?.step ?? null, required: base?.required ?? false, visible: true, half: base?.half ?? false, options: base?.options ?? [], ...given } as unknown as FormField;
    const locked = base?.locked ?? [];
    const types = base?.types ?? CUSTOM_TYPES;
    return {
      key, label: field.label, type: types.includes(field.type) ? field.type : types[0]!, types,
      step: steps.some((step) => step.key === field.step) ? field.step : steps.at(-1)!.key,
      required: locked.includes('required') ? base?.required ?? false : field.type !== 'switch' && truthy(field.required),
      visible: locked.includes('visible') || truthy(field.visible), half: truthy(field.half),
      options: (!base || base.options) && field.type === 'select' ? (Object.values(field.options).length ? Object.values(field.options) : base?.options ?? []) : [],
      custom: !base, locked, edit_only: base?.edit_only ?? false,
    };
  });
  return { steps: steps.map((step) => step), review: form.review === undefined || form.review === null ? kind.review : truthy(form.review), fields };
}

const pathOf = (field: FormField) => `${field.custom ? 'custom_fields.' : ''}${field.key}`;

/** The client form and the lead form, as the settings screen left them. */
@Injectable()
export class ClientForms {
  constructor(private readonly prisma: TenantPrisma) {}

  private key = (kind: FormKind, tenantId: bigint | null) => `crm.${kind}_form.${tenantId ?? 0}`;

  /** The lead form follows the client form until it is saved for the first time. */
  async get(kind: FormKind, tenantId = currentUser().tenantId): Promise<FormDefinition> {
    const saved = (kind === 'lead' ? await setting(this.key('lead', tenantId)) : null) ?? (await setting(this.key('client', tenantId)));
    return normalizeForm((saved ?? {}));
  }

  async save(db: Pick<ReturnType<typeof context>['db'], 'module_settings'>, kind: FormKind, form: Saved, now: Date) {
    await saveSetting(db, this.key(kind, currentUser().tenantId), normalizeForm(form), now);
  }

  /** The areas in the settings, and those the visiting engineers cover. */
  async areas() {
    const { tenantId } = currentUser();
    const rows = await context().db.$queryRaw<{ areas: unknown }[]>`select u.areas from users u where u.id in (${holders('clients.stage.visit.act')}) and u.deleted_at is null and u.tenant_id is not distinct from ${tenantId}::bigint and u.status = 'active'`;
    const engineers = rows.flatMap(({ areas }) => (Array.isArray(areas) ? areas.map((area) => String(area).trim()) : []));
    return [...new Set([...(await optionNames(this.prisma, 'area')), ...engineers].filter(Boolean))];
  }

  /** The request's own rules with the form's settings applied. A value that did not change is always accepted. */
  async rules(rules: Record<string, Rule>, form: FormDefinition, current: (path: string) => unknown = () => undefined): Promise<Record<string, Rule>> {
    const out = { ...rules };
    if (form.fields.some((field) => field.custom && field.visible)) out.custom_fields ??= { presence: 'nullable', checks: [list] };
    for (const field of form.fields) {
      const path = pathOf(field);
      if (field.type === 'portal' || (field.custom && !field.visible)) continue;
      const base = out[path] ?? { presence: 'nullable', checks: [] };
      const presence = field.locked.includes('required') ? base.presence : field.required && field.visible ? 'required' : 'nullable';
      out[path] = { presence, checks: [...base.checks, ...(field.visible ? await this.typeChecks(field, current(path)) : [])] };
    }
    return out;
  }
  messages = (form: FormDefinition) => Object.fromEntries(form.fields.map((field) => [pathOf(field), `حقل ${field.label} مطلوب`]));

  private async typeChecks({ key, label: name, type, custom, options }: FormField, current: unknown): Promise<Check[]> {
    const label = `حقل ${name}`;
    const check = (message: string, inner: Check): Check[] => [(value, own) => (value === current ? null : say(message, inner)(value, own))];
    const inList = (names: string[]) => check(`${label}: اختر قيمة من القائمة`, oneOf(...names));
    const isNumber = () => check(`${label} يجب أن يكون رقماً`, amount(-Infinity, Infinity));
    if (!custom) {
      if (type === 'number') return isNumber();
      if (type !== 'select') return [];
      if (options.length) return inList(options);
      if (key === 'unit_location') return inList(await this.areas());
      return ['unit_type', 'unit_finishing'].includes(key) ? inList(await optionNames(this.prisma, key)) : [];
    }
    switch (type) {
      case 'number': return isNumber();
      case 'date': return check(`${label} يجب أن يكون تاريخاً صحيحاً`, (value) => (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) && parseDay(value) ? null : 'x'));
      case 'select': return inList(options);
      case 'switch': return check(`${label}: قيمة غير صحيحة`, (value) => ([true, false, 0, 1, '0', '1'].includes(value as never) ? null : 'x'));
      default: return check(`${label} أطول من المسموح`, string(type === 'textarea' ? 5000 : 255));
    }
  }

  /** The extra fields that have a value, for the client's file. */
  customValues(form: FormDefinition, values: unknown) {
    const held = (values ?? {}) as Record<string, unknown>;
    return form.fields.filter((field) => field.custom && field.visible && (held[field.key] ?? '') !== '')
      .map(({ key, label, type }) => ({ key, label, value: type === 'switch' ? (truthy(held[key]) ? 'نعم' : 'لا') : String(held[key]) }));
  }
}

/** Laravel keeps every module setting in its cache for a minute. Call after the change is stored. */
export const settingsChanged = () => web().cache.forget('module_settings.all');
export async function saveSetting(db: Pick<ReturnType<typeof context>['db'], 'module_settings'>, key: string, value: unknown, now: Date) {
  const data = { value: value === null ? Prisma.DbNull : (value as Prisma.InputJsonValue), updated_at: now };
  await db.module_settings.upsert({ where: { key }, update: data, create: { key, ...data, created_at: now } });
}

/** Users who hold a permission by role or override. Admins hold every permission but take no part in handing out work. */
export const holders = (slug: string) => Prisma.sql`
  select hu.id from users hu where hu.role is distinct from 'superadmin' and hu.role is distinct from 'admin'
  and (exists (select 1 from user_role ur join role_permission rp on rp.role_id = ur.role_id join permissions pm on pm.id = rp.permission_id and pm.is_active and pm.deleted_at is null where ur.user_id = hu.id and pm.slug = ${slug})
    or exists (select 1 from user_permission_overrides o join permissions pp on pp.id = o.permission_id where o.user_id = hu.id and pp.slug = ${slug} and o.granted))
  and not exists (select 1 from user_permission_overrides o join permissions pp on pp.id = o.permission_id where o.user_id = hu.id and pp.slug = ${slug} and not o.granted)
  and not exists (select 1 from user_role ur join roles r on r.id = ur.role_id and r.deleted_at is null where ur.user_id = hu.id and r.slug in ('superadmin', 'admin'))`;
