import { Injectable } from '@nestjs/common';
import type { clients, client_boq_items, client_boqs, tasks } from '@prisma/client';
import { dayText } from '../../common/dates';
import { context, currentUser } from '../../common/context';
import { text } from '../../common/fields';
import { Html, html, raw } from '../../common/html';
import { float, round, short, sum, truthy } from '../../common/numbers';
import { PrintParts } from '../../common/print';
import { setting } from '../../common/settings';
import type { Sheet } from '../../common/sheets';
import { escape } from '../../web/shell';
import { TenantPrisma } from '../../prisma/databases';
import { CONTRACT_STATUSES, PROJECT_STATUSES, TASK_STATUSES } from '../work/labels';
import { hidesBudget, progressOf, Projects } from '../work/projects.service';
import { Tasks } from '../work/tasks.service';
import { boqTotals, Column, columnsOf, Scope } from './boq';
import { guideLines, guideTrades } from './boq-guide';
import { CLIENT_STATUSES, INVOICE, TICKET } from './client-file.service';
import { boqStyle, fileStyle, guideStyle } from './client-paper.styles';
import { fileSize } from './documents';
import { JourneyService } from './journey.service';
import { LOG_LABELS } from './log-labels';
import { ClientRecords, filled } from './records.service';

type Boq = client_boqs & { client_boq_items: client_boq_items[] };
type Cells = (string | number | null)[];
interface Part { title: string; columns: string[]; rows: Cells[] }
/** The parts of the printed bill that may be left out. */
const SECTIONS = ['company', 'project', 'items', 'group_totals', 'taxes', 'discount'];
const FOOTER = ['footer_address', 'footer_email', 'footer_phone', 'footer_website'];
const TEXTS = ['company_name', 'company_tagline', 'title', 'subtitle', 'intro', 'notes', ...FOOTER];
const WIDE = ['description', 'sub_statement', 'notes', 'account'];
const MOST = 500;
const fixed = (value: unknown, digits = 2) => float(value).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
const pounds = (value: number) => `${fixed(value)} ج.م`;
const linesOf = (words: unknown) => text(words).split(/\r\n|\r|\n/).map((line) => line.trim()).filter(truthy);
const day = (value: Date | null) => value && dayText(value);
const minute = (value: Date | null) => value && value.toISOString().slice(0, 16).replace('T', ' ');

/** What is printed or exported about one client: the bill of quantities, the guide to its accounts, and the client's whole file. */
@Injectable()
export class ClientPapers {
  constructor(private readonly prisma: TenantPrisma, private readonly parts: PrintParts, private readonly records: ClientRecords, private readonly journeys: JourneyService, private readonly projects: Projects, private readonly tasks: Tasks) {}

  private boqOf = (client: clients) => this.prisma.db.client_boqs.findFirst({ where: { client_id: client.id }, include: { client_boq_items: { orderBy: [{ group_no: 'asc' }, { sort: 'asc' }] } } });
  private async columns(scope: Scope) { return columnsOf(scope, await setting(`${scope}.columns`)).filter((column) => column.visible); }
  private groups = (boq: Boq | null) => [...Map.groupBy(boq?.client_boq_items ?? [], (item) => item.group_no)];

  /** The bill with its rows, as its visible columns show them. */
  private async bill(client: clients, sent: unknown) {
    const sections = sent === undefined ? SECTIONS : SECTIONS.filter((name) => (Array.isArray(sent) ? sent : [sent]).includes(name));
    const [boq, columns, texts] = await Promise.all([this.boqOf(client), this.columns('boq'), Promise.all(TEXTS.map(async (key) => [key, text(await setting(`boq.${key}`))] as const))]);
    const rates = boq ?? { admin_pct: await setting('boq.default_admin_pct'), vat_pct: await setting('boq.default_vat_pct'), discount: 0 };
    const at = (key: string) => columns.findIndex((column) => column.key === key);
    const cost = (item: client_boq_items) => float(item.qty) * float(item.unit_price);
    const rows = this.groups(boq).flatMap(([no, items]) => {
      const name = items[0]!.group_name;
      const own = items.map((item, n) => ({ total: false, cells: columns.map((column): string | number | null => {
        const shown: Record<string, string | number | null> = {
          seq: `${no}.${n + 1}`, account: n ? '' : name, sub_statement: item.sub_statement, description: item.description, unit: item.unit, qty: float(item.qty), rate: float(item.unit_price), notes: item.notes, total: round(cost(item)),
        };
        return column.key in shown ? shown[column.key]! : ((item.extra ?? {}) as Record<string, string | null>)[column.key] ?? column.default;
      }) }));
      if (!sections.includes('group_totals')) return own;
      const cells: Cells = columns.map(() => '');
      cells[Math.max(0, at('description'))] = `إجمالي ${name}`;
      if (at('total') >= 0) cells[at('total')] = round(sum(items.map(cost)));
      return [...own, { total: true, cells }];
    });
    return {
      columns, rows, boq, has: (name: string) => sections.includes(name), words: Object.fromEntries(texts), totals: boqTotals(rates, boq?.client_boq_items ?? []), admin: float(rates.admin_pct), vat: float(rates.vat_pct), number: boq?.number ?? null, issued: day(boq?.issued_at ?? null),
      about: { code: client.id, name: client.name, work: client.activity_type, site: client.unit_location || client.address, area: client.unit_area, project: ((client.project_names ?? []) as string[]).find(truthy) ?? null },
    };
  }

  async boqSheet(client: clients, sections: unknown): Promise<Sheet> {
    const { columns, rows, boq, has, words, totals, admin, vat, number, issued, about } = await this.bill(client, sections);
    const last = (label: string, value: number) => [...Array<string>(Math.max(0, columns.length - 2)).fill(''), label, value];
    const foot = FOOTER.map((key) => words[key]!.trim()).filter(truthy);
    return { title: 'مقايسة', columns: columns.map((column) => column.label), rows: [
      [`${words.company_name} - ${words.company_tagline}`], [`${words.title} ${words.subtitle}`], ...(truthy(words.intro!.trim()) ? [[words.intro!.trim()]] : []),
      ...(has('project') ? [['كود العميل', about.code], ['اسم العميل', about.name], ['نوع العمل', about.work], ['اسم الموقع', about.site], ['المساحة', about.area], ['رقم المقايسة', number], ['التاريخ', issued]] : []),
      ...(has('items') ? rows.map((row) => row.cells) : []), last('إجمالي الأعمال', totals.subtotal),
      ...(has('taxes') ? [last(`المصاريف الإدارية (${admin}%)`, totals.admin), last(`ضريبة القيمة المضافة (${vat}%)`, totals.vat)] : []), ...(has('discount') ? [last('الخصم', totals.discount)] : []), last('الإجمالي النهائي', totals.total),
      ...text(words.notes).split(/\r\n|\r|\n/).filter((line) => line.trim() !== '').map((line) => [`- ${line.trim()}`]), ...(filled(boq?.notes) ? [[`ملاحظات إضافية: ${boq!.notes}`]] : []), ...(foot.length ? [[foot.join(' | ')]] : []),
    ] };
  }

  private page = async (title: string, style: string, body: Html) => html`<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>${title}</title><style>
${await this.parts.fonts()}${raw(style)}
</style></head>
<body>
${body}
</body>
</html>`;

  async boqPage(client: clients, sections: unknown): Promise<Html> {
    const [{ columns, rows, boq, has, words, totals, admin, vat, number, issued, about }, { logo, colors }] = [await this.bill(client, sections), await this.parts.look()];
    const shown = ({ type }: Column, value: string | number | null) => (type === 'money' ? (value === '' ? '' : fixed(value)) : type === 'number' ? (value === '' ? '' : fixed(value, 3).replace(/0+$/, '').replace(/\.$/, '')) : value);
    const pair = (...cells: [label: string, value: unknown][]) => html`<tr>${cells.map(([label, value]) => html`<th>${label}</th><td>${value}</td>`)}</tr>\n`;
    const line = (label: string, value: number) => html`<tr><td>${label}</td><td>${pounds(value)}</td></tr>\n`;
    return this.page(`مقايسة ${number ?? ''}`, boqStyle(colors[1]), html`${has('company') ? html`<table class="hdr"><tr>
<td style="text-align:right"><div class="co"><div class="name">${words.company_name}</div><div class="tag">${words.company_tagline}</div></div></td>
<td class="logo">${logo ? html`<img src="${logo}" alt="">` : null}</td>
</tr></table>` : null}
<div class="title"><h1>${words.title}</h1><div class="bar"></div><div class="sub">${words.subtitle}</div>${words.intro!.trim() ? html`<p>${words.intro}</p>` : null}</div>
${has('project') ? html`<table class="info card">
${pair(['كود العميل', about.code], ['رقم المقايسة', number])}${pair(['اسم العميل', about.name], ['التاريخ', issued])}${pair(['نوع العمل', about.work], ['اسم المشروع', about.project])}${pair(['اسم الموقع', about.site], ['المساحة', text(about.area)])}</table>` : null}
${has('items') ? html`<div class="sec">بنود الأعمال</div>
<table class="items"><thead><tr>${columns.map((column) => html`<th>${column.label}</th>`)}</tr></thead>
<tbody>${rows.map((row, i) => html`<tr class="${row.total ? 'gtot' : i % 2 ? 'alt' : ''}">${columns.map((column, x) => html`<td class="${WIDE.includes(column.key) ? 'desc' : ''}">${shown(column, row.cells[x]!)}</td>`)}</tr>\n`)}</tbody></table>` : null}
<table class="sum"><tr>
<td style="width:55%"><div class="notes"><h3>ملاحظات</h3>${linesOf(words.notes).map((words) => html`<div class="li"><span>✓</span> ${words}</div>`)}
${filled(boq?.notes) ? html`<h3 style="margin-top:8px">ملاحظات إضافية</h3><div>${raw(escape(boq!.notes!).replace(/\r\n|\n|\r/g, '<br />$&'))}</div>` : null}</div></td>
<td style="width:3%"></td>
<td><table class="tot">
${line('إجمالي الأعمال', totals.subtotal)}${has('taxes') ? [line(`المصاريف الإدارية (${short(admin)}%)`, totals.admin), line(`ضريبة القيمة المضافة (${short(vat)}%)`, totals.vat)] : null}${has('discount') ? line('الخصم', totals.discount) : null}<tr class="final"><td>الإجمالي النهائي</td><td>${pounds(totals.total)}</td></tr>
</table></td></tr></table>
${has('company') ? html`<div class="foot">${FOOTER.map((key) => words[key]!).filter((words) => words.trim()).join(' | ')}</div>` : null}`);
  }

  /** Each line of each account in the bill, to be charged to this project. */
  async guide(client: clients) {
    const [boq, columns, trades, journey, types, sources] = await Promise.all([this.boqOf(client), this.columns('boq_guide'), guideTrades(), this.journeys.load(client), guideLines('expense_types'), guideLines('sources')]);
    let seq = 1;
    const rows = this.groups(boq).flatMap(([no, items]) => {
      const name = items[0]!.group_name;
      // An account the guide does not know has the lines typed in the bill.
      const typed = [...new Set(items.map((item) => item.sub_statement).filter(truthy))];
      return (trades.get(name.trim().replace(/\s+/gu, ' ')) ?? (typed.length ? typed : [''])).map((line) => {
        const shown: Record<string, string | number | null> = {
          seq: seq++, account: name, cost_center: `موقع ${client.name}`, sub_statement: line, expense_type: '', source: '', project_type: journey.meeting.cost_type === 'cost_plus' ? 'كوست بلس' : 'مقايسة', supervision_pct: boq!.supervision_pct === null ? '' : float(boq!.supervision_pct), boq_no: no, boq_name: name,
        };
        return columns.map((column) => shown[column.key] ?? column.default);
      });
    });
    const at = (key: string, list: string[]) => columns.flatMap((column, x) => (column.key === key ? [[x, list] as const] : []));
    return { columns: columns.map((column) => column.label), rows, choices: Object.fromEntries([...at('expense_type', types), ...at('source', sources)]) };
  }
  async guidePage(client: clients): Promise<Html> {
    const [{ columns, rows }, { office, logo, colors }] = [await this.guide(client), await this.parts.look()];
    return this.page('دليل الحسابات للمشروع', guideStyle(colors[0], colors[1]), html`<table class="hdr"><tr>
<td><div style="font-size:15px;font-weight:bold">${office}</div><div>دليل الحسابات للمشروع - ${client.name}</div></td>
<td class="logo">${logo ? html`<img src="${logo}" alt="">` : null}</td>
</tr></table>
<table><thead><tr>${columns.map((name) => html`<th>${name}</th>`)}</tr></thead>
<tbody>${rows.map((row) => html`<tr>${row.map((value) => html`<td>${value}</td>`)}</tr>\n`)}</tbody></table>`);
  }

  // The whole file

  /** The client and the newest of what belongs to them. `amounts`: the budgets of projects, which the printed page shows. */
  async file(client: clients) {
    const { db } = this.prisma; const own = { client_id: client.id }; const latest = { orderBy: [{ created_at: 'desc' as const }, { id: 'desc' as const }], take: MOST };
    const every = (await db.projects.findMany({ where: own, select: { id: true } })).map((row) => row.id);
    const [projects, tasks, contracts, invoices, tickets, documents, log, currency] = await Promise.all([
      db.projects.findMany({ where: own, ...latest }).then((rows) => this.projects.load(rows)), db.tasks.findMany({ where: { project_id: { in: every } }, ...latest }), db.contracts.findMany({ where: own, ...latest }),
      db.invoices.findMany({ where: own, orderBy: [{ invoice_date: 'desc' }, { id: 'desc' }], take: MOST }), db.tickets.findMany({ where: own, ...latest }), context().db.client_documents.findMany({ where: own, ...latest }),
      context().db.client_activities.findMany({ where: own, ...latest }), setting('crm.default_currency'),
    ]);
    const people = await this.projects.users([...tasks.map((row) => row.assigned_to), ...documents.map((row) => row.uploaded_by), ...log.map((row) => row.user_id)]);
    const names = new Map((await db.projects.findMany({ where: { id: { in: tasks.map((row) => row.project_id) } }, select: { id: true, name: true } })).map((row) => [row.id, row.name]));
    const person = (id: bigint | null) => (id === null ? null : people.get(id)?.name ?? null);
    const progress = new Map<bigint, number>();
    for (const row of tasks as tasks[]) progress.set(row.id, await this.tasks.progress(row.id, row.status));
    const worth = (value: { toFixed(digits: number): string } | null, unit: string | null) => `${value?.toFixed(2) ?? ''} ${unit ?? text(currency)}`;
    const status = (CLIENT_STATUSES[client.status] ?? ['غير محدد'])[0];
    const parts: Record<'projects' | 'tasks' | 'contracts' | 'invoices' | 'tickets' | 'documents' | 'log', Part> = {
      projects: { title: 'المشاريع', columns: ['الكود', 'الاسم', 'الحالة', 'التقدم', 'المدير', 'تاريخ البدء', 'تاريخ الانتهاء'], rows: projects.map((row) => [row.code, row.name, PROJECT_STATUSES[row.status] ?? row.status, progressOf(row, row.tasks), row.manager?.name ?? null, day(row.start_date), day(row.end_date)]) },
      tasks: { title: 'المهام', columns: ['الاسم', 'المشروع', 'المسؤول', 'الحالة', 'الأولوية', 'التقدم', 'تاريخ الاستحقاق'], rows: tasks.map((row) => [row.name, names.get(row.project_id) ?? null, person(row.assigned_to), TASK_STATUSES[row.status] ?? row.status, row.priority, progress.get(row.id)!, day(row.due_date)]) },
      contracts: { title: 'العقود', columns: ['رقم العقد', 'الموضوع', 'القيمة', 'الحالة', 'تاريخ البدء', 'تاريخ الانتهاء'], rows: contracts.map((row) => [row.contract_number, row.subject, worth(row.value, row.currency), CONTRACT_STATUSES[row.status] ?? row.status, day(row.start_date), day(row.end_date)]) },
      invoices: { title: 'الفواتير', columns: ['رقم الفاتورة', 'الإجمالي', 'الحالة', 'تاريخ الفاتورة', 'تاريخ الاستحقاق'], rows: invoices.map((row) => [row.invoice_number, worth(row.total, row.currency), INVOICE[row.status] ?? 'غير محدد', day(row.invoice_date), day(row.due_date)]) },
      tickets: { title: 'التذاكر', columns: ['رقم التذكرة', 'الموضوع', 'الحالة', 'الأولوية', 'تاريخ الإنشاء'], rows: tickets.map((row) => [row.ticket_number, row.subject, TICKET[row.status] ?? row.status, row.priority, minute(row.created_at)]) },
      documents: { title: 'المستندات', columns: ['الاسم', 'نوع الملف', 'الحجم', 'الرافع', 'تاريخ الرفع'], rows: documents.map((row) => [row.name, row.file_type, fileSize(row.file_size), person(row.uploaded_by), minute(row.created_at)]) },
      log: { title: 'سجل النشاط', columns: ['الإجراء', 'الوصف', 'المستخدم', 'التاريخ'], rows: log.map((row) => [LOG_LABELS[row.action] ?? row.action, row.description, person(row.user_id), minute(row.created_at)]) },
    };
    return { status, parts, budgets: projects.map((row) => `${hidesBudget(row) || currentUser().isMoneyBlind ? '' : float((row.budget as { total?: unknown } | null)?.total)} ${row.currency}`) };
  }
  async fileParts(client: clients): Promise<Part[]> {
    const { status, parts } = await this.file(client);
    const facts = [['الاسم', client.name], ['الشركة', client.company], ['البريد الإلكتروني', client.email], ['الهاتف', client.phone], ['العنوان', client.address], ['الموقع الإلكتروني', client.website], ['واتساب', client.whatsapp], ['فيسبوك', client.facebook], ['إنستغرام', client.instagram], ['الحالة', status], ['نوع النشاط', client.activity_type], ['الرقم الضريبي', client.tax_number]];
    return [{ title: 'بيانات المعلومات الأساسية', columns: ['الحقل', 'القيمة'], rows: facts }, ...Object.values(parts)];
  }

  async filePage(client: clients): Promise<Html> {
    const [{ status, parts, budgets }, { office, logo, colors: [brand] }, { exportPrefix: prefix }] = [await this.file(client), await this.parts.look(), await this.parts.branding()];
    const made = minute(this.records.now()); const tagline = process.env.EXPORT_COMPANY_TAGLINE;
    const row = (...cells: [label: string, value: unknown][]) => html`<tr>${cells.map(([label, value]) => html`<td class="label">${label}</td><td>${value}</td>`)}${cells.length < 2 ? html`<td></td><td></td>` : null}</tr>\n`;
    const count = (label: string, { rows }: Part) => html`<td><div class="stat-label">${label}</div><div class="stat-value">${rows.length}</div></td>`;
    const table = (title: string, columns: string[], rows: Cells[]) => html`<h2 class="section-title">${title}</h2>
<table class="data-table"><thead><tr>${columns.map((name) => html`<th>${name}</th>`)}</tr></thead>
<tbody>${rows.length ? rows.map((cells) => html`<tr>${cells.map((value) => html`<td>${value}</td>`)}</tr>\n`) : html`<tr><td colspan="${columns.length}">لا توجد بيانات</td></tr>`}</tbody></table>\n`;
    const as = (part: Part, change: Record<number, string> = {}) => table(part.title, part.columns.map((name, x) => change[x] ?? name), part.rows);
    return this.page(`تقرير العميل — ${client.name}`, fileStyle(brand), html`<div class="print-toolbar no-print"><span>معاينة الطباعة — ملف العميل</span><button type="button" data-print>طباعة</button><button type="button" class="secondary" data-close>إغلاق</button></div>
<div class="sheet">
<div class="export-branding" dir="rtl" style="display:flex;flex-direction:row;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:20px;padding:16px 18px 18px;background:linear-gradient(135deg,#f8fafc 0%,#ffffff 55%,#f1f5f9 100%);border-radius:12px;border:1px solid #e2e8f0;border-inline-start:5px solid ${brand};box-shadow:0 1px 3px rgba(15,23,42,0.06);">
<div style="display:flex;align-items:center;gap:14px;min-width:0;flex:1;">${logo ? html`<img src="${logo}" alt="" style="max-height:56px;max-width:200px;object-fit:contain;flex-shrink:0;" />` : null}
<div style="text-align:right;min-width:0;"><div style="font-size:17px;font-weight:700;color:#0f172a;letter-spacing:0;line-height:1.3;">${office}</div>${tagline ? html`<div style="font-size:11px;color:#64748b;margin-top:6px;line-height:1.45;">${tagline}</div>` : null}</div></div>
<div style="text-align:end;font-size:9px;color:#64748b;white-space:nowrap;flex-shrink:0;border-inline-start:1px solid #e2e8f0;padding-inline-start:16px;align-self:center;"><div style="color:#94a3b8;">تاريخ التصدير</div>
<div style="font-weight:600;color:#334155;margin-top:4px;direction:ltr;unicode-bidi:embed;text-align:end;">${made}</div></div></div>
<h1 class="doc-title">تقرير العميل — ${client.name}</h1>
<div class="doc-meta"><div>تاريخ التصدير: <span dir="ltr" style="unicode-bidi:embed;">${made}</span></div>${client.company ? html`<div>الشركة: ${client.company}</div>` : null}<div>الحالة: ${status}</div></div>
<h2 class="section-title">بيانات العميل</h2>
<table class="info-grid">
${row(['الاسم', client.name], ['الشركة', client.company])}${row(['البريد الإلكتروني', client.email], ['الهاتف', client.phone])}${row(['العنوان', client.address], ['الموقع الإلكتروني', client.website])}${row(['واتساب', client.whatsapp], ['فيسبوك', client.facebook])}${row(['إنستغرام', client.instagram])}${row(['الرقم الضريبي', client.tax_number], ['نوع النشاط', client.activity_type])}<tr><td class="label">الملاحظات</td><td colspan="3">${client.notes}</td></tr>
</table>
<h2 class="section-title">ملخص سريع</h2>
<table class="stats-row"><tr>${count('عدد المشاريع', parts.projects)}${count('عدد المهام', parts.tasks)}${count('عدد الفواتير', parts.invoices)}${count('عدد المستندات', parts.documents)}</tr>
<tr>${count('عدد العقود', parts.contracts)}${count('عدد التذاكر', parts.tickets)}<td colspan="2"></td></tr></table>
${table('المشاريع', [...parts.projects.columns.map((name) => ({ التقدم: 'نسبة التقدم', المدير: 'مدير المشروع' })[name] ?? name), 'الميزانية'], parts.projects.rows.map((cells, i) => [...cells, budgets[i]!]))}${as(parts.tasks)}${as(parts.contracts)}${as(parts.invoices)}${as(parts.tickets)}${as(parts.documents, { 3: 'تم الرفع بواسطة' })}${as(parts.log)}
<div class="footer-note">${office} <span dir="ltr">— ${prefix || office}</span></div>
</div>`);
  }
}
