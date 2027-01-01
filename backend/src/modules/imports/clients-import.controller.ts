import { Controller, Get, Logger, Post, Res } from '@nestjs/common';
import { clients, Prisma } from '@prisma/client';
import { isEmail } from 'class-validator';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { Exports } from '../../common/exports.service';
import { Check, every, matches, nullable, oneOf, Rule, say, string, validForm, wrongFields } from '../../common/fields';
import { Cell, Imports, wrong } from '../../common/imports.service';
import { MOST_ROWS } from '../../common/sheets';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { Denied } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { FACEBOOK, INSTAGRAM, url } from '../clients/client-form.service';
import { ClientScope } from '../clients/client-scope';
import { JourneyService } from '../clients/journey.service';
import { ClientData, ClientRecords, filled, phoneLogin } from '../clients/records.service';
import { CLIENTS_HELP } from './help';

type Row = Record<string, string | null>;
/** Each column with the headers it goes by, after `plain()`. The first names it in the messages. */
const HEADERS: Record<string, string[]> = {
  name: ['اسم العميل', 'الاسم', 'name'], phone: ['رقم التليفون', 'رقم الهاتف', 'الهاتف', 'phone'], unit_type: ['نوع الوحده'], unit_location: ['مكان الوحده'], unit_finishing: ['حاله الوحده'], unit_area: ['مساحه الوحده'],
  source: ['اسم المنصه', 'المصدر'], notes: ['الملاحظات', 'ملاحظات', 'نتيجه المكالمه', 'notes'], email: ['البريد الالكتروني', 'email'], company: ['اسم الشركه', 'company', 'company_name'], address: ['العنوان', 'address'],
  tax_number: ['الرقم الضريبي', 'tax_number'], status: ['الحاله', 'الحاله (active/inactive)', 'status'], whatsapp: ['whatsapp'], facebook: ['facebook'], instagram: ['instagram'],
};
/** How people write the names of these sources. */
const SOURCES: Record<string, string> = { انستجرام: 'انستغرام', انستقرام: 'انستغرام' };
const COLUMNS = ['اسم العميل', 'رقم التليفون', 'نوع الوحدة', 'مكان الوحدة', 'حالة الوحدة', 'مساحة الوحدة', 'المصدر', 'الملاحظات', 'البريد الإلكتروني', 'اسم الشركة', 'العنوان', 'الرقم الضريبي', 'الحالة (active/inactive)', 'whatsapp', 'facebook', 'instagram'];
const SAMPLE = ['عميل تجريبي', '01000000000', 'شقة', 'مدينة نصر', 'نصف تشطيب', '120 صافي', 'واتساب', 'يطلب معاينة'];

const email: Check = (value, label) => (isEmail(value, { require_tld: false }) ? null : `صيغة ${label} غير صحيحة.`);
const RULES: Record<string, Rule> = {
  whatsapp: nullable(every(string(20), say('رقم الواتساب غير صحيح', matches(/^\+?[0-9 ()-]{6,20}$/)))), facebook: nullable(every(url('رابط فيسبوك غير صحيح'), string(255), say('أدخل رابط صفحة فيسبوك (facebook.com/...)', matches(FACEBOOK)))),
  instagram: nullable(every(url('رابط إنستغرام غير صحيح'), string(255), say('أدخل رابط حساب إنستغرام (instagram.com/...)', matches(INSTAGRAM)))),
  unit_type: nullable(string(255)), unit_location: nullable(string(255)), unit_finishing: nullable(string(255)), unit_area: nullable(string(1000)), name: nullable(string(255)), email: nullable(every(email, string(255))), company: nullable(string(255)),
  address: nullable(string(1000)), tax_number: nullable(string(50)), notes: nullable(string(5000)), source: nullable(string(50)), status: nullable(oneOf('active', 'inactive')),
};

/** What a cell says. Empty ones and rows of dots say nothing. */
function said(cell: Cell): string | null {
  // A long number is not written with an exponent.
  const words = (typeof cell === 'number' && Number.isInteger(cell) ? BigInt(cell).toString() : cell === null || cell === false ? '' : cell === true ? '1' : String(cell)).replace(/\p{Cf}+/gu, '').trim();
  return /^[.…\s]*$/.test(words) ? null : words;
}
const LETTERS: Record<string, string> = { ة: 'ه', أ: 'ا', إ: 'ا', آ: 'ا', ى: 'ي' };
const plain = (words: string | null) => (words ?? '').replace(/[\s*]+/g, ' ').trim().toLowerCase().replace(/[ةأإآى]/g, (letter) => LETTERS[letter]!);
/** Where each column stands, when this row is the row of headers. */
function columnsOf(cells: (string | null)[]): [string, number][] | null {
  const headers = cells.map(plain);
  const found = Object.entries(HEADERS).flatMap(([field, labels]): [string, number][] => { const at = labels.map((label) => headers.indexOf(label)).find((i) => i >= 0); return at === undefined ? [] : [[field, at]]; });
  return ['name', 'phone'].every((field) => found.some(([name]) => name === field)) ? found : null;
}
/** The day in a line such as «اليوم 5/12/2026», at noon. */
function dayOf(cells: (string | null)[]): Date | null {
  for (const cell of cells) {
    if (!cell?.includes('يوم')) continue;
    const [, day, month, year] = (/(\d{1,2})\s*\/\s*(\d{1,2})\s*\/\s*(\d{4})/.exec(cell.replace(/[٠-٩]/g, (digit) => String(digit.charCodeAt(0) - 0x660))) ?? []).map(Number);
    const date = year ? new Date(Date.UTC(year, month! - 1, day, 12)) : null;
    if (date?.getUTCMonth() === month! - 1 && date.getUTCDate() === day) return date;
  }
  return null;
}

/** Clients read from an Excel or CSV file: App\Imports\ClientsImport. Each page is searched for its row of headers, and lines with a day date the clients below them. */
@Controller('leads/import')
@Screen('signed-in')
@RequirePermission('clients.create')
export class ClientsImportController {
  private readonly failures = new Logger('ClientsImport');
  constructor(
    private readonly web: WebService, private readonly exports: Exports, private readonly imports: Imports, private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly records: ClientRecords, private readonly journeys: JourneyService,
  ) {}

  @Get('template') @RequirePermission(OWN_RULE)
  template(@Res() _res: Response) {
    if (!currentUser().canOpenClients) throw new Denied();
    return this.exports.template('clients_import_template', [['نموذج استيراد العملاء', COLUMNS]], 'تعليمات استيراد العملاء', CLIENTS_HELP, { phones: [1], sample: [SAMPLE] });
  }

  @Post()
  async import(@Res() _res: Response) {
    const pages = await this.imports.read(validForm, {}, ['xlsx', 'xls', 'csv'], true);
    // More would be left out without a word.
    if ([...pages.values()].some((rows) => rows.length >= MOST_ROWS)) wrong(`الحد الأقصى ${MOST_ROWS - 1} صف في الورقة الواحدة`);
    const reader = new ClientsReader(this.prisma, this.scope, this.records, this.journeys, await this.visible(), this.failures);
    await reader.prepare();
    for (const [title, rows] of pages) await reader.page(title, rows);
    await this.records.countsChanged();
    await web().cache.forget('clients_dropdown');
    const { created, merged, sheets, errors } = reader;
    return this.web.back({ import_result: { created, merged, sheets: Object.keys(sheets).length ? sheets : [], errors }, success: `تم استيراد ${created} عميل، ودمج ${merged} مكرر${errors.length ? `، وتعذر ${errors.length} صف` : ''}` });
  }
  private visible = () => this.scope.base();
}

/** One file as it is read. */
class ClientsReader {
  created = 0;
  merged = 0;
  readonly errors: string[] = [];
  readonly sheets: Record<string, number> = {};
  private readonly phones = new Map<string, bigint>();
  private readonly own = new Set<bigint>();
  private defaults: ClientData = {};

  constructor(private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly records: ClientRecords, private readonly journeys: JourneyService, private readonly seen: Prisma.Sql, private readonly failures: Logger) {}

  async prepare() {
    const { db } = this.prisma;
    const { branchScope } = currentUser();
    this.defaults = {
      branch_id: branchScope ?? (await db.branches.findFirst({ orderBy: { name: 'asc' }, select: { id: true } }))?.id ?? null, lead_status_id: (await db.lead_statuses.findFirst({ where: { is_default: true }, select: { id: true } }))?.id ?? null, status: 'active',
    };
    for (const { id, phone } of await context().db.$queryRaw<{ id: bigint; phone: string }[]>`select clients.id, clients.phone from clients where ${this.seen} and clients.phone is not null order by clients.id`) {
      const number = phoneLogin(phone);
      if (number && !this.phones.has(number)) this.phones.set(number, id);
    }
  }

  async page(title: string, rows: Cell[][]) {
    let columns: [string, number][] | null = null;
    let day: Date | null = null;
    let written = false;
    for (const [i, line] of rows.entries()) {
      const cells = line.map(said);
      written ||= cells.some((cell) => cell !== null && cell !== '0');
      if (!columns) {
        day = dayOf(cells) ?? day;
        columns = columnsOf(cells);
        continue;
      }
      const row: Row = Object.fromEntries(columns.map(([field, at]) => [field, cells[at] ?? null]));
      // The day may stand in any column, the name's and the phone's among them.
      const next = dayOf(cells);
      if (next && [row.name!, row.phone!].every((value) => value === null || dayOf([value]))) { day = next; continue; }
      if (Object.values(row).every((value) => value === null || value === '0') || columnsOf(cells)) continue;
      this.sheets[title] = (this.sheets[title] ?? 0) + 1;
      await this.row(row, day, `ورقة «${title}» صف ${i + 1}: `);
    }
    // The template's page of help has no headers of its own.
    if (!columns && written && !title.startsWith('تعليمات')) this.errors.push(`ورقة «${title}»: لم يتم العثور على صف العناوين (اسم العميل، رقم التليفون)`);
  }

  private async row(row: Row, day: Date | null, line: string) {
    const given = row.phone;
    row.phone = phoneLogin(given ?? null);
    if (given !== null && row.phone === null) return void this.errors.push(`${line}رقم الهاتف غير صالح`);
    if (row.status) row.status = row.status.toLowerCase();
    for (const field of ['facebook', 'instagram']) if (row[field] && !/^https?:\/\//i.test(row[field])) row[field] = `https://${row[field].replace(/^\/+/, '')}`;
    const wrongs = Object.values(await wrongFields(row, RULES, {}, (field) => HEADERS[field]![0]!)).flat();
    if (wrongs.length) return void this.errors.push(line + wrongs.join('، '));

    const known = row.phone === null ? undefined : this.phones.get(row.phone);
    const existing = known !== undefined ? await this.find(Prisma.sql`clients.id = ${known}`) : row.email ? await this.find(Prisma.sql`clients.email = ${row.email}`) : null;
    if (existing && !this.own.has(existing.id) && !(await this.scope.may('update', existing))) return void this.errors.push(`${line}العميل مسجل بالفعل ولا تملك صلاحية تعديله`);
    if (!existing && row.name === null) return void this.errors.push(`${line}اسم العميل مطلوب`);
    try {
      if (existing) await this.merge(existing.id, row);
      else await this.create(row, day);
    } catch (error) {
      this.failures.error(error instanceof Error ? error.stack : String(error));
      this.errors.push(`${line}تعذر الحفظ`);
    }
  }
  private find = async (where: Prisma.Sql): Promise<clients | null> => {
    const [found] = await context().db.$queryRaw<{ id: bigint }[]>`select clients.id from clients where ${this.seen} and ${where} order by clients.id limit 1`;
    return found ? context().db.clients.findUniqueOrThrow({ where: { id: found.id } }) : null;
  };

  private async create(row: Row, day: Date | null) {
    const user = currentUser();
    const client = await this.records.transaction(async (work) => {
      const source = row.source ? await this.source(work.tx, row.source) : null;
      // The journey does not start here, so whoever would take its first stage is found now.
      const journey = await this.journeys.load({ id: -1n, tenant_id: user.tenantId } as clients, work.tx);
      const holder = user.isSalesOnly ? null : await this.journeys.assignee(work.tx, journey, 'data');
      const { client: added } = await this.records.create(work, {
        ...this.defaults, ...Object.fromEntries(Object.entries({ ...row, source }).filter(([, value]) => value !== null && value !== '0')), name: row.name!, ...(holder && { assigned_to: holder.id }), ...(day && { created_at: day }),
      });
      await this.records.created(work, added);
      await this.records.log(work, added.id, { action: 'client_created', description: 'تم استيراد العميل من ملف' });
      return added;
    });
    this.own.add(client.id);
    if (client.phone) this.phones.set(client.phone, client.id);
    this.created++;
  }

  /** Someone already there: only what is missing is filled in, and another note is added to the log. */
  private async merge(id: bigint, { notes, status: _, ...row }: Row) {
    await this.records.transaction(async (work) => {
      const client = await this.records.lock(work, id);
      if (row.source) row.source = await this.source(work.tx, row.source);
      const missing = Object.entries(row).filter(([field, value]) => value !== null && !filled(client[field as keyof clients]));
      const now = missing.length ? await this.records.update(work, client, Object.fromEntries(missing)) : client;
      // A note that is in the log, from the same file sent before, does not become the latest again.
      const noted = notes && notes !== now.notes && !(await work.tx.client_activities.count({ where: { client_id: id, action: 'note', description: notes } }));
      if (noted) await this.records.addNote(work, now, notes);
      if (missing.length || noted) await this.records.log(work, id, { action: 'client_updated', description: 'تم استكمال بيانات العميل من ملف' });
    });
    this.merged++;
  }

  /** The source as it is listed. A new one is added, so that the client can still be edited later. */
  private async source(tx: Prisma.TransactionClient, name: string): Promise<string> {
    const key = plain(name);
    const { crm_options: table } = this.prisma.within(tx);
    const options = await table.findMany({ where: { type: 'lead_source' }, orderBy: { id: 'asc' } });
    const now = this.records.now();
    return options.find((option) => plain(option.name) === (SOURCES[key] ?? key))?.name
      ?? (await table.create({ data: { type: 'lead_source', name, sort_order: Math.max(0, ...options.map((option) => option.sort_order)) + 1, is_active: true, created_at: now, updated_at: now } })).name;
  }
}
