import { randomBytes } from 'node:crypto';
import { mkdir, readFile, rm, writeFile } from 'node:fs/promises';
import { dirname, resolve, sep } from 'node:path';
import { Inject, Injectable, Logger } from '@nestjs/common';
import { ENV, Env } from '../config/env';
import { WebService } from '../web/web.service';
import { context, currentUser, web } from './context';
import { formatDates, systemDateTime, wallClockNow } from './dates';
import { ValidationError } from './errors';
import { inPlainWords, nullable, oneOf, wrongFields } from './fields';
import { Html, html, raw } from './html';
import { NotificationsService } from './notifications.service';
import { PdfPrinter } from './pdf';
import { PrintParts } from './print';
import { Sheet, writeCsv, writeSheets } from './sheets';

export interface Table {
  title: string; columns: string[]; rows: unknown[][]; filters?: Record<string, unknown>;
  /** The start of the file's name. */
  name: string; widths?: string[]; classes?: string[];
}
const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
export const EMPTY = 'لا توجد بيانات مطابقة للمرشحات الحالية. غيّر المرشحات أو أضف سجلات ثم أعد المحاولة.';
export const PDF_FAILED = 'تعذر تنفيذ التصدير حالياً. تم تسجيل الخطأ وسيتم معالجته.';
/** Longer lists are printed after the answer, and a notification brings the file. */
const AT_ONCE = Number(process.env.EXPORT_SYNC_PDF_MAX_ROWS) || 2000;
export const MOST_ROWS = Math.max(100, Number(process.env.EXPORT_STRUCTURED_LIST_MAX_ROWS) || 5000);
const HOUR = 3600;
const NUMBER = /^\s*[-+]?\d[\d.,\s%EGPج.م/:-]*\s*$/u;

/** Lists as files: Excel, CSV, PDF and a page to print. App\Support\Exports and App\Http\Traits\ExportsTable. */
@Injectable()
export class Exports {
  private readonly log = new Logger('Exports');
  constructor(@Inject(ENV) private readonly env: Env, private readonly web: WebService, private readonly parts: PrintParts, private readonly printer: PdfPrinter, private readonly notifications: NotificationsService) {}

  private now = () => wallClockNow(this.env.timezone);
  /** A file's name, under the company's own. */
  async named(base: string, extension: string) {
    const prefix = String((await this.parts.branding()).exportPrefix ?? 'EXPORT').replace(/[^\p{L}\p{N}\-_]+/gu, '_') || 'EXPORT';
    return `${`${prefix}_${base.replace(/[^\p{L}\p{N}\-_.\s]+/gu, '_')}`.replace(/^_+|_+$/g, '')}.${extension}`;
  }
  private async color() { return String(((await this.parts.branding()).colors as unknown as Record<string, string> | undefined)?.primary_color ?? '#1180ee'); }

  /** A list in the form asked for. `title` names it in the notification that brings a long one. */
  async list(title: string, make: () => Promise<Table>, otherwise = 'csv') {
    const { query } = web().req;
    const format = (typeof query.format === 'string' ? query.format : otherwise).toLowerCase();
    if (!['pdf', 'csv', 'excel', 'xlsx', 'print'].includes(format)) return this.web.back({ error: 'صيغة التصدير غير صالحة. استخدم PDF أو CSV أو Excel أو طباعة.' });
    const later = (table: () => Promise<Table>) => { this.afterwards(title, table); return this.web.back({ success: 'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.' }); };
    if (format === 'pdf' && ['1', 'true', 'on', 'yes'].includes(query.queue as string)) return later(make);
    let table: Table;
    try { table = await make(); } catch (error) { this.failed(error); return this.web.back({ error: PDF_FAILED }); }
    if (!table.rows.length) return this.refuse(EMPTY, 'لا يمكن إكمال التصدير');
    table = this.shown(table);
    const name = `${table.name}_${this.now().toISOString().slice(0, 19).replace('T', '_').replaceAll(':', '-')}`;
    if (format === 'print') return this.web.printed(String(await this.page(table)));
    if (format === 'csv') return this.web.download(await this.named(name, 'csv'), 'text/csv; charset=UTF-8', Buffer.from(writeCsv(table.columns, table.rows)));
    if (format !== 'pdf') return this.web.download(await this.named(name, 'xlsx'), XLSX, writeSheets([{ ...table, header: { color: await this.color() } }]));
    if (table.rows.length > AT_ONCE) return later(() => Promise.resolve(table));
    const bytes = await this.printer.print(await this.page({ ...table, filters: Object.fromEntries(Object.entries(table.filters ?? {}).filter(([, value]) => value && value !== '0')) }), { landscape: true });
    return bytes ? this.web.download(await this.named(name, 'pdf'), 'application/pdf', bytes) : this.web.back({ error: PDF_FAILED });
  }

  /** A table as Excel, or as PDF when asked. `heading`: the title on the PDF, when it is not the sheet's. */
  async table(title: string, name: string, columns: string[], rows: unknown[][], filters: Record<string, unknown> = {}, { as, heading = title, landscape = true }: { as?: 'pdf'; heading?: string; landscape?: boolean } = {}) {
    if ((as ?? (await this.format())) !== 'pdf') return this.sheets(name, [{ title, columns, rows, header: { color: await this.color() } }]);
    const plain = rows.map((row) => row.map((value) => (typeof value === 'number' && !Number.isInteger(value) ? value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : value)));
    return this.pdf(name, await this.printer.print(await this.page({ title: heading, name, columns, rows: plain, filters }), { landscape }));
  }
  /** The form asked for in the address: Excel when none is, unless one is needed. */
  async format(rule = nullable, ...allowed: string[]): Promise<string> {
    const format = web().req.query.format as string | undefined;
    const errors = await wrongFields({ format: format || null }, { format: rule(oneOf(...(allowed.length ? allowed : ['xlsx', 'pdf']))) });
    if (Object.keys(errors).length) throw new ValidationError(inPlainWords(errors));
    return format || 'xlsx';
  }
  sheets = async (name: string, sheets: Sheet[]) => this.web.download(`${name}.xlsx`, XLSX, await this.workbook(sheets));
  /** An empty sheet to fill in, with a page of help. `phones`: the column whose zeros must stay, `sample`: a first row. */
  template(name: string, pages: [title: string, columns: string[]][], helpTitle: string, [head, ...help]: string[][], { phones = [], sample = [] }: { phones?: number[]; sample?: unknown[][] } = {}) {
    return this.sheets(name, [...pages.map(([title, columns]): Sheet => ({ title, columns, rows: sample, asText: phones, header: { color: '4472C4', framed: true } })), { title: helpTitle, columns: head!, rows: help, written: true, header: { color: '70AD47' } }]);
  }
  /** Every page in the company's colour. */
  workbook = async (sheets: Sheet[]) => { const color = await this.color(); return writeSheets(sheets.map((sheet) => ({ ...sheet, header: { color, ...sheet.header } }))); };
  private pdf = (name: string, bytes: Buffer | null) => (bytes ? this.web.download(`${name}.pdf`, 'application/pdf', bytes) : this.web.back({ error: PDF_FAILED }));
  /** A paper of its own, under the company's name and logo. */
  print = async (title: string, body: Html, style: string, landscape = false) => this.printer.print(await this.paper(title, body, style), { landscape });
  /** A file named for the company. */
  async send(base: string, format: string, bytes: Buffer) { return this.web.download(await this.named(base, format), format === 'pdf' ? 'application/pdf' : XLSX, bytes); }
  /** A file made once the answer is out; a notification brings it. */
  later(title: string, make: () => Promise<{ base: string; format: string; bytes: Buffer | null }>) {
    this.behind(async () => { const { base, format, bytes } = await make(); return this.ready(title, base, format, bytes); });
  }

  /** Nothing to export: said on the page and in the notifications. */
  async refuse(message: string, title: string) {
    await this.tellFailure(title, message);
    return this.web.back({ error: message, export_feedback: true, export_dialog_title: title });
  }
  private tellFailure = (title: string, message: string) => this.notifications.send([currentUser().id], { type: 'error', title, message, path: null, label: null, priority: 'high', meta: { category: 'export', event: 'export_failed', preference_key: 'export_failed' } });
  private failed = (error: unknown) => this.log.error(error instanceof Error ? error.stack : String(error));

  /** Dates as the system shows them. */
  private shown = (table: Table): Table => ({ ...table, rows: formatDates(this.env.timezone, table.rows.map((row) => row.map((value) => (typeof value === 'bigint' ? Number(value) : value))), false) as unknown[][], filters: formatDates(this.env.timezone, table.filters ?? {}, false) as Record<string, unknown> });

  /** Makes the PDF once the answer is out. */
  private afterwards(title: string, make: () => Promise<Table>) {
    this.behind(async () => {
      const table = this.shown(await make());
      if (!table.rows.length) return this.tellFailure('لا توجد بيانات للتقرير', 'لا توجد سجلات مطابقة للمرشحات. عدّل المرشحات ثم أعد تصدير PDF.');
      return this.ready(title, `${table.name}_${this.now().toISOString().slice(0, 19).replace('T', '_').replaceAll(':', '-')}`, 'pdf', await this.printer.print(await this.page(table), { landscape: true }));
    });
  }
  private async ready(title: string, base: string, format: string, bytes: Buffer | null) {
    if (!bytes) return this.tellFailure('فشل التصدير', 'لم يتم إنشاء الملف. يرجى المحاولة مرة أخرى.');
    const token = await this.keep(await this.named(base, format), bytes);
    return this.notifications.send([currentUser().id], { type: 'success', title: 'التقرير جاهز', message: `تم إعداد التقرير: ${title}. انقر لتحميله.`, path: `/exports/download/${token}`, label: 'تحميل', meta: { category: 'export', event: 'export_complete', export_token: token } });
  }
  /** The request's company and user stay with the work. */
  private behind(work: () => Promise<unknown>) {
    void work().catch(async (error) => { this.failed(error); await this.tellFailure('فشل التصدير', 'حدث خطأ أثناء إعداد التقرير. يرجى المحاولة لاحقاً.'); });
  }

  // Files that wait for whoever has their secret address, once and for one hour

  private folder() { const { company } = context(); return resolve(this.env.web!.storagePath, 'app', ...(company ? ['tenants', company.slug] : []), 'private/exports'); }
  private key = (token: string) => `export_dl_${token}`;
  async keep(filename: string, bytes: Buffer): Promise<string> {
    const token = randomBytes(32).toString('hex'); const path = resolve(this.folder(), randomBytes(16).toString('hex'));
    await mkdir(dirname(path), { recursive: true });
    await writeFile(path, bytes);
    await web().cache.put(this.key(token), { path, filename }, HOUR);
    return token;
  }
  /** The file, which is gone after it. Laravel keeps its own under the same key. */
  async take(token: string): Promise<{ filename: string; bytes: Buffer } | null> {
    const kept = (await web().cache.load(this.key(token))) as { path?: unknown; filename?: unknown } | null;
    if (typeof kept?.path !== 'string') return null;
    const path = resolve(kept.path);
    if (!path.startsWith(resolve(this.env.web!.storagePath, 'app') + sep)) return null;
    const bytes = await readFile(path).catch(() => null);
    await web().cache.forget(this.key(token));
    await rm(path, { force: true });
    return bytes && { filename: typeof kept.filename === 'string' ? kept.filename : 'export.xlsx', bytes };
  }

  /** The table on a page of its own: opened to be printed, and printed to PDF. */
  private page({ title, columns, rows, filters = {}, widths = [], classes = [] }: Table): Promise<Html> {
    const words = (value: unknown) => (value === null || value === undefined ? '' : value === true ? '1' : value === false ? '' : typeof value === 'object' ? JSON.stringify(value) : `${value as string | number}`);
    return this.paper(title, html`<h1>${title}</h1>
${Object.keys(filters).length ? html`<div class="filters">${Object.entries(filters).map(([key, value]) => html`<span>${key}: ${value === false ? '' : words(value) || '—'}</span>`)}</div>` : null}
<div class="table"><table>${widths.length ? html`<colgroup>${widths.map((width) => html`<col style="width: ${width}">`)}</colgroup>` : null}
<thead><tr>${columns.map((column, i) => html`<th class="${classes[i] ?? ''}">${column}</th>`)}</tr></thead>
<tbody>${rows.length ? rows.map((row) => html`<tr>${row.map((value, i) => { const text = words(value); return html`<td class="${classes[i] || (NUMBER.test(text) ? 'num' : '')}">${text}</td>`; })}</tr>`) : html`<tr><td colspan="${Math.max(1, columns.length)}"><strong>لا توجد بيانات في هذا التقرير</strong> جرّب توسيع نطاق المرشحات أو التحقق من وجود سجلات في النظام.</td></tr>`}</tbody></table></div>`, `table { table-layout: ${widths.length ? 'fixed' : 'auto'}; } @media print { table { font-size: ${columns.length > 14 ? '.6rem' : '.74rem'}; } }`);
  }
  private async paper(title: string, body: Html, style: string): Promise<Html> {
    const branding = await this.parts.branding(); const [logo, color, fonts] = [await this.parts.logo(), await this.color(), await this.parts.fonts()];
    const company = branding.displayNameAr || (branding.displayName ?? ''); const tagline = process.env.EXPORT_COMPANY_TAGLINE; const note = process.env.EXPORT_FOOTER_NOTE;
    return html`<!doctype html>
<html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>${title}</title><style>
${fonts}
:root { --brand: ${raw(/^#[0-9a-f]{3,8}$/i.test(color) ? color : '#475569')}; --text: #0f172a; --muted: #64748b; --line: #e2e8f0; --soft: #f8fafc; }
* { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
body { font-family: 'CairoPdf', 'CairoPdfLatin', 'Segoe UI', Tahoma, Arial, sans-serif; margin: 0; padding: 22px; color: var(--text); background: #fff; line-height: 1.55; }
.wrap { max-width: 1200px; margin: 0 auto; }
.brand { display: flex; align-items: center; justify-content: space-between; gap: 18px; padding: 14px 16px 16px; margin-bottom: 20px; background: var(--soft); border: 1px solid var(--line); border-inline-start: 5px solid var(--brand); border-radius: 12px; }
.brand > div:first-child { display: flex; align-items: center; gap: 14px; min-width: 0; }
.brand img { max-height: 52px; max-width: 180px; object-fit: contain; }
.brand h2 { margin: 0; font-size: 1.1rem; color: var(--brand); } .brand p { margin: 5px 0 0; font-size: .82rem; color: var(--muted); }
.meta { font-size: .78rem; color: var(--muted); white-space: nowrap; padding-inline-start: 14px; border-inline-start: 1px solid var(--line); } .meta strong { display: block; margin-top: 4px; color: var(--text); direction: ltr; }
h1 { margin: 0 0 16px; font-size: 1.35rem; text-align: center; color: var(--brand); }
.filters { font-size: .78rem; color: var(--muted); margin-bottom: 14px; } .filters span { display: inline-block; margin: 0 0 6px 8px; padding: 5px 11px; background: #f1f5f9; border: 1px solid var(--line); border-radius: 8px; }
.table { overflow-x: auto; border: 1px solid var(--line); border-radius: 8px; }
table { width: 100%; border-collapse: collapse; font-size: .86rem; min-width: 960px; }
th, td { border: 1px solid var(--line); padding: 9px 10px; vertical-align: top; text-align: right; unicode-bidi: isolate; overflow-wrap: break-word; } th { background: #e8f0fe; border-bottom: 2px solid var(--brand); }
.num, .date, .datetime { direction: ltr; unicode-bidi: plaintext; text-align: center; white-space: nowrap; } .date, .datetime { font-size: .8rem; } .text-main { font-weight: 700; }
tbody tr:nth-child(even) td { background: var(--soft); }
.footer { margin-top: 26px; padding-top: 14px; font-size: .76rem; color: var(--muted); text-align: center; border-top: 1px solid var(--line); }
@media print { body { padding: 0; } .wrap { max-width: none; } .table { overflow: visible; } table { min-width: 0; } th, td { padding: 5px 6px; } tr { break-inside: avoid; } thead { display: table-header-group; } }
${raw(style)}
</style></head><body><div class="wrap">
<div class="brand"><div>${logo ? html`<img src="${logo}" alt="شعار ${company}">` : null}<div><h2>${company}</h2>${tagline ? html`<p>${tagline}</p>` : null}</div></div><div class="meta"><span>تاريخ التصدير</span><strong>${systemDateTime(this.now())}</strong></div></div>
${body}
<div class="footer">${company}${note ? ` — ${note}` : ''}</div>
</div></body></html>`;
  }
}
