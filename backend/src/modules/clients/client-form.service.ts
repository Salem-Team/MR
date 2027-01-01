import { Injectable } from '@nestjs/common';
import type { clients, Prisma } from '@prisma/client';
import { hash } from 'bcrypt';
import { isEmail } from 'class-validator';
import { context, currentUser } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { Check, date, eachOf, every, exists, flag, formBody, inPlainWords, integer, list, matches, maxItems, nullable, oneOf, parseTime, required, Rule, say, sometimes, string, text, wrongFields } from '../../common/fields';
import { truthy } from '../../common/numbers';
import { setting } from '../../common/settings';
import { TenantPrisma } from '../../prisma/databases';
import { WebService } from '../../web/web.service';
import { ClientForms, FormKind } from '../crm/forms';
import { activeStatus, colleague, idOf, idsOf, option, subStatusOf } from './checks';
import { ClientData, ClientRecords, Work } from './records.service';
import { COST_TYPES, ENTRIES } from './stages';
import { StagesService } from './stages.service';

type Body = Record<string, unknown>;
const TEXTS = ['name', 'company', 'activity_type', 'email', 'phone', 'address', 'website', 'whatsapp', 'facebook', 'instagram', 'unit_type', 'unit_location', 'unit_finishing', 'unit_area', 'tax_number', 'status', 'notes', 'loss_reason', 'source', 'priority'];
const IDS = ['branch_id', 'lead_status_id', 'lead_sub_status_id', 'assigned_to'];
const LINKS = ['website', 'facebook', 'instagram'];
/** Laravel's `url` rule, for the web addresses the form keeps. */
const URL_SHAPE = /^https?:\/\/((%[0-9a-f]{2}|[\p{L}\p{N}\-._~!$&'()*+,;=:])+@)?((xn--[a-z0-9-]+\.)*xn--[a-z0-9-]+|[\p{L}\p{N}\p{S}\-_.]+(\.?([\p{L}\p{N}]|xn--[\p{L}\p{N}-]+)+\.?)|\d{1,3}(\.\d{1,3}){3}|localhost)(:\d+)?([/?#]\S*)?$/iu;
export const url = (message: string): Check => (value) => (URL_SHAPE.test(text(value)) ? null : message);
export const FACEBOOK = /^https?:\/\/([a-z0-9-]+\.)?(facebook\.com|fb\.com|fb\.me)\//i;
export const INSTAGRAM = /^https?:\/\/(www\.)?instagram\.com\//i;

/** All that is wrong with it at once, so that nobody has to guess what is next. */
export const strongPassword = (repeated: unknown, symbols = false): Check => (value, label) => {
  if (typeof value !== 'string') return [`${label} يجب أن يكون نصاً.`, ...(symbols ? [`يجب ألا يقل طول ${label} عن 8 حروف.`] : [])];
  const wrong = [
    [...value].length < 8 && `يجب ألا يقل طول ${label} عن 8 حروف.`, !(/\p{Ll}/u.test(value) && /\p{Lu}/u.test(value)) && `يجب أن تحتوي ${label} على حرف كبير وحرف صغير على الأقل (أحرف إنجليزية)، مع رقم. مثال: SecureP1ss`,
    symbols && !/[\p{Z}\p{S}\p{P}]/u.test(value) && `يجب أن تحتوي ${label} على رمز خاص واحد على الأقل.`, !/\p{N}/u.test(value) && `يجب أن تحتوي ${label} على رقم واحد على الأقل.`, value !== repeated && `تأكيد ${label} غير مطابق.`,
  ].filter((message) => message !== false);
  return wrong.length ? wrong : null;
};
const unlessTaken = (count: (value: string) => Promise<number>, message: string): Check => async (value) => ((await count(text(value))) ? message : null);

/** The form as sent, with the addresses completed and the project names tidied. */
function sentForm(): Body {
  const body = { ...formBody() };
  for (const field of LINKS) {
    const link = body[field];
    if (typeof link === 'string' && !/^https?:\/\//i.test(link)) body[field] = `https://${link.replace(/^\/+/, '')}`;
  }
  const names = body.project_names;
  if (names !== null && typeof names === 'object') body.project_names = [...new Set(Object.values(names).map((name: unknown) => (typeof name === 'string' ? name.trim() : name)))].filter((name) => name !== '' && name !== null);
  return body;
}

export interface SentClient { data: ClientData & { name: string }; body: Body; helperIds: bigint[] | null; password: string | null }

/** Reads the form of a new client or a changed one: StoreClientRequest and UpdateClientRequest, with the settings of the form on top. */
@Injectable()
export class ClientFormReader {
  constructor(private readonly prisma: TenantPrisma, private readonly forms: ClientForms, private readonly records: ClientRecords, private readonly stages: StagesService) {}

  async read(kind: FormKind, client: clients | null): Promise<SentClient> {
    const { tenantId } = currentUser();
    const { db } = context();
    const body = sentForm();
    const form = await this.forms.get(kind);
    const others = client ? { id: { not: client.id } } : {};
    const portal = !client && truthy(body.create_portal_account);
    const id = (field: string) => (/^[1-9]\d{0,17}$/.test(text(body[field])) ? BigInt(text(body[field])) : null);
    const statusId = client && body.lead_status_id === undefined ? client.lead_status_id : id('lead_status_id');
    const asksWhyLost = (!client || form.fields.some((field) => field.key === 'lead_status_id' && field.visible)) && (await this.records.needsLossReason(statusId));
    const taken = client ? 'هذا البريد الإلكتروني مستخدم بالفعل' : 'هذا البريد مستخدم بالفعل (عميل أو مستخدم)';

    const rules: Record<string, Rule> = {
      branch_id: nullable(exists('branches', tenantId === null ? {} : { tenant_id: tenantId })), project_names: nullable(list, maxItems(50)), ...eachOf(body, 'project_names', { '': () => sometimes(string(150)) }),
      name: required(string(255)), company: nullable(string(255)), activity_type: nullable(string(255)),
      email: nullable(
        (value) => (isEmail(value, { require_tld: false }) ? null : 'البريد الإلكتروني غير صحيح'), string(255), unlessTaken((email) => db.clients.count({ where: { email, ...others } }), taken),
        ...(portal ? [unlessTaken((email) => db.users.count({ where: { email, deleted_at: null } }), taken)] : []),
      ),
      phone: required(string(20), ...((await setting('crm.unique_phone')) ? [unlessTaken((phone) => db.clients.count({ where: { phone, deleted_at: null, ...others } }), 'رقم الهاتف مسجل بالفعل لعميل آخر')] : [])),
      address: nullable(string(1000)), website: nullable(url('الموقع الإلكتروني غير صحيح'), string(255)),
      whatsapp: nullable(string(20), say('رقم الواتساب غير صحيح', matches(/^\+?[0-9 ()-]{6,20}$/))),
      facebook: nullable(url('رابط فيسبوك غير صحيح'), string(255), say('أدخل رابط صفحة فيسبوك (facebook.com/...)', matches(FACEBOOK))),
      instagram: nullable(every(url('رابط إنستغرام غير صحيح'), string(255), say('أدخل رابط حساب إنستغرام (instagram.com/...)', matches(INSTAGRAM)))),
      unit_type: nullable(string(255)), unit_location: nullable(string(255)), unit_finishing: nullable(string(255)), unit_area: nullable(string(1000)), tax_number: nullable(string(50)),
      status: required(say('حالة العميل غير صحيحة', oneOf('active', 'inactive', 'pending', 'prospect'))), notes: nullable(string(5000)), follow_up_at: nullable(date),
      lead_status_id: nullable(integer, activeStatus(this.prisma, client?.lead_status_id)), lead_sub_status_id: nullable(integer, subStatusOf(statusId)), loss_reason: (asksWhyLost ? required : nullable)(string(2000)),
      source: nullable(every(string(), option(this.prisma, 'lead_source', client?.source))), priority: nullable(every(string(), option(this.prisma, 'priority', client?.priority))),
      assigned_to: nullable(colleague), helper_ids: sometimes(list), ...eachOf(body, 'helper_ids', { '': () => sometimes(integer, colleague) }),
      ...(client ? {} : {
        pipeline: sometimes(flag), journey_entry: nullable(oneOf(...Object.keys(ENTRIES)), async (value) => ((await this.stages.all(tenantId))[ENTRIES[text(value)]!.stage]?.active ? null : 'مرحلة البداية لهذا الاختيار محذوفة من الرحلة')),
        journey_cost_type: (body.journey_entry === '2d3d' ? required : nullable)(oneOf(...Object.keys(COST_TYPES))), create_portal_account: sometimes(flag),
      }),
      portal_force_password_change: sometimes(flag), portal_password: (portal ? required : nullable)(strongPassword(body.portal_password_confirmation)),
    };
    const stored = (client?.custom_fields ?? {}) as Body;
    const current = (path: string) => (path.startsWith('custom_fields.') ? stored[path.slice(14)] : client?.[path as keyof clients]);
    const checked = await this.forms.rules(rules, form, client ? current : undefined);
    const errors = await wrongFields(body, checked, { loss_reason: 'سبب الخسارة مطلوب عند تحويل العميل المحتمل إلى خسارة', journey_cost_type: 'اختر طريقة التسعير', ...this.forms.messages(form) });
    if (Object.keys(errors).length) throw new ValidationError(inPlainWords(errors));

    const sent = (body.custom_fields ?? {}) as Body;
    const custom = Object.keys(sent).filter((key) => `custom_fields.${key}` in checked);
    const data = {
      ...Object.fromEntries(TEXTS.filter((field) => body[field] !== undefined).map((field) => [field, body[field]])), ...Object.fromEntries(IDS.filter((field) => body[field] !== undefined).map((field) => [field, idOf(body[field])])),
      follow_up_at: parseTime(body.follow_up_at), ...(body.project_names === undefined ? {} : { project_names: body.project_names }),
      // Answers to questions the form no longer asks stay with the client.
      ...(body.custom_fields === undefined || !('custom_fields' in checked) ? {} : { custom_fields: notEmpty({ ...stored, ...Object.fromEntries(custom.map((key) => [key, sent[key]])) }) }),
    } as SentClient['data'];
    return { data, body, helperIds: idsOf(body.helper_ids), password: typeof body.portal_password === 'string' ? body.portal_password : null };
  }
}
/** PHP writes an empty set as a list. */
const notEmpty = (values: Body) => (Object.keys(values).length ? values : []);

/** Sign-in accounts for clients: App\Services\ClientPortalAccountService. */
@Injectable()
export class PortalAccounts {
  constructor(private readonly web: WebService, private readonly records: ClientRecords) {}

  private secret = async (plain: string) => ({ password: (await hash(plain, 12)).replace(/^\$2b\$/, '$2y$'), portal_password_recoverable: this.web.encrypter.encrypt(plain) });

  async open(work: Work, client: clients, plain: string, mustChange: boolean) {
    const { tx } = work;
    const login = await this.records.portalLogin(client, tx);
    const [role] = await tx.roles.findMany({ where: { slug: 'client', deleted_at: null }, orderBy: [{ is_active: 'desc' }, { id: 'asc' }], take: 1, select: { id: true } });
    if (!role) throw new ValidationError({ create_portal_account: ['دور «عميل» غير مُعرّف في النظام. شغّل السيدر أو permissions:sync.'] });
    const seesHome = await tx.role_permission.count({ where: { role_id: role.id, permissions: { slug: 'dashboard.view', is_active: true, deleted_at: null } } });
    const now = this.records.now();
    const user = await tx.users.create({ data: {
      name: client.name, first_name: client.name, last_name: client.company || null, email: login, portal_client_id: client.id, ...(await this.secret(plain)), must_change_password: mustChange, role: 'client', tenant_id: client.tenant_id,
      phone: client.phone, status: 'active', created_at: now, updated_at: now, ...(seesHome ? {} : { permissions: ['dashboard.view'] }),
    } });
    await tx.user_role.create({ data: { user_id: user.id, role_id: role.id, assigned_at: now, assigned_by: currentUser().id } });
    return login;
  }

  /** A new password has to be changed at the next sign-in unless the form says otherwise. */
  async change(work: Work, id: bigint, plain: string | null, mustChange: boolean | null) {
    const data: Prisma.usersUncheckedUpdateInput = { ...(plain ? await this.secret(plain) : {}), ...(plain || mustChange !== null ? { must_change_password: mustChange ?? true } : {}) };
    if (!Object.keys(data).length) return false;
    await work.tx.users.update({ where: { id }, data: { ...data, updated_at: this.records.now() } });
    return true;
  }
}
