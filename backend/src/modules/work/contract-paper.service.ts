import { Injectable } from '@nestjs/common';
import { contract_payment_schedules, contracts } from '@prisma/client';
import { amountInWords } from '../../common/arabic-words';
import { context } from '../../common/context';
import { dayText } from '../../common/dates';
import { Exports } from '../../common/exports.service';
import { text } from '../../common/fields';
import { Html, html, raw } from '../../common/html';
import { Mailer } from '../../common/mailer';
import { float, round } from '../../common/numbers';
import { PdfPrinter } from '../../common/pdf';
import { PrintParts } from '../../common/print';
import { setting } from '../../common/settings';
import { escape } from '../../web/shell';
import { ClientRecords } from '../clients/records.service';
import { DOCUMENT_STYLE, EDITOR_STYLE, MAIL_STYLE, paperStyle } from './contract-paper.styles';
import templates from './contract-templates.json';
import { Contracts, isDocumented } from './contracts.service';
import { CONTRACT_STATUSES } from './labels';
import { SCHEDULE_STATUSES } from './project-file.service';
import { day } from './projects.service';

/** The setting that holds the company's own text, the words of each kind of contract, and the names of its files. */
export const KINDS = {
  boq: { setting: 'boq_document.template', title: 'عقد المقايسة', subject: 'عقد مقاولات وتنفيذ', file: 'boq-contract', print: 'boq_contract' }, cost_plus: { setting: 'cost_plus_document.template', title: 'عقد Cost Plus', subject: 'عقد مقاولة اشراف هندسي', file: 'cost-plus-contract', print: 'cost_plus_contract' },
};
/** What the company says of itself and its terms is kept for the next contracts. The client, the unit and the amounts belong to one contract. */
export const SHARED = [
  'company_name', 'company_register', 'company_tax_card', 'company_address', 'company_rep_name', 'company_rep_nationality', 'company_rep_religion', 'company_rep_national_id', 'company_rep_title', 'company_rep_phone', 'pct1', 'pct2', 'duration', 'company_penalty',
  'client_penalty', 'snag_days', 'warranty_years', 'notice_days', 'finishing_pct', 'furniture_pct', 'design3d_cost', 'duration_months', 'work_days', 'work_from', 'work_to', 'delivery_months', 'delay_penalty',
];
export const FIELDS = [
  ...SHARED, 'client_name', 'client_nationality', 'client_id_number', 'client_address', 'client_phone', 'client_email', 'unit_number', 'floor', 'unit_address', 'date', 'total', 'amount_words', 'stage_item', 'unit_type', 'unit_composition', 'fee_pct', 'installments', 'advance',
];
export type Fields = Record<string, string>;
export interface Doc { [key: string]: unknown; kind?: string; fields: Fields }
export type Documented = contracts & { execution_type: keyof typeof KINDS };

/** What a screen reader says of each blank that can be written in. */
const LABELS: Fields = {
  company_name: 'اسم الشركة', company_register: 'السجل التجاري', company_tax_card: 'البطاقة الضريبية', company_address: 'مقر الشركة', company_rep_name: 'ممثل الشركة', company_rep_nationality: 'جنسية الممثل',
  company_rep_religion: 'ديانة الممثل', company_rep_national_id: 'الرقم القومي للممثل', company_rep_title: 'صفة الممثل', company_rep_phone: 'هاتف الممثل', client_name: 'اسم العميل', client_nationality: 'جنسية العميل',
  client_id_number: 'الرقم القومي / جواز السفر', client_address: 'عنوان العميل', client_phone: 'هاتف العميل', client_email: 'بريد العميل', unit_number: 'رقم الوحدة', floor: 'الدور', unit_address: 'عنوان العقار',
  date: 'تاريخ العقد', total: 'إجمالي المقايسة', amount_words: 'المبلغ كتابةً', pct1: 'نسبة الدفعة المقدمة', pct2: 'نسبة الدفعة الثانية', stage_item: 'الدفعة الثانية عند بند رقم', duration: 'مدة التنفيذ',
  company_penalty: 'غرامة تأخير الشركة', client_penalty: 'غرامة تأخير العميل', snag_days: 'مهلة تدارك الملاحظات', warranty_years: 'سنوات الضمان', notice_days: 'مهلة تصحيح الإخلال', unit_type: 'نوع الوحدة',
  unit_composition: 'مكونات الوحدة', fee_pct: 'نسبة الطرف الثاني', installments: 'عدد الدفعات', finishing_pct: 'نسبة التشطيب', furniture_pct: 'نسبة الفرش والأجهزة', advance: 'الدفعة المقدمة (بالألف)',
  design3d_cost: 'تكلفة التصميم ثلاثي الأبعاد', duration_months: 'مدة التنفيذ بالأشهر', work_days: 'أيام العمل الفعلية', work_from: 'بداية ساعات العمل', work_to: 'نهاية ساعات العمل', delivery_months: 'مدة التسليم بالأشهر',
  delay_penalty: 'غرامة التأخير الأسبوعية',
};
/** Worked out from the others, never written. */
const DERIVED = ['day_name', 'amount1', 'amount2', 'amount3'];
const DAYS = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
const TYPES: Record<string, string> = { service: 'خدمة', maintenance: 'صيانة', consulting: 'استشارة', support: 'دعم', other: 'أخرى' };
const TONES: Record<string, [string, string]> = { draft: ['#eef2ff', '#3730a3'], active: ['#dcfce7', '#15803d'], completed: ['#e0e7ff', '#4338ca'], cancelled: ['#fee2e2', '#b91c1c'], expired: ['#fef3c7', '#b45309'] };
export const PLACES: Record<string, string> = { branch: 'أحد فروعنا', site: 'أحد مواقعنا المعلنة', manual: 'موقع مُدخل يدوياً' };
export const PARTIES: Record<string, string> = { template: 'قالب عقد (بدون طرف محدد)', employee: 'عقد مع موظف', other: 'عقد مع طرف خارجي', client: 'عقد مع عميل' };
const money = (n: number, digits = 2) => n.toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
const long = (line: string) => [...line].length;

type Line = { at: number } & ({ type: 'item'; n: number; words: string } | { type: 'sub' | 'p'; words: string } | { type: 'row'; cells: [string, string][] });

/** Legal text as it is laid out: headings, points, numbered points, rules and paragraphs. App\Support\Pdf\PdfExportHelper::legalTextBlocks. */
function legal(words: string | null): Html[] {
  const heading = (line: string) => long(line) <= 90 && (/^[«"'([{\s]*(اولا|أولا|ثانيا|ثالثا|رابعا|خامسا|سادسا|سابعا|ثامنا|تاسعا|عاشرا|البند|المادة|الفصل|الباب|مقدمة|تمهيد|ملحق|تعريفات|التعريفات)/.test(line.replace(/[\u0610-\u061A\u064B-\u065F\u0670]/g, '')) || /[:：]\s*$/.test(line));
  return (words ?? '').split(/\r\n|\r|\n/).map((line) => line.trim()).filter(Boolean).map((line) => {
    if (/^[-–—_=*·.]{3,}$/.test(line)) return html`<div class="legal-divider"></div>`;
    const point = /^[•◦●○o*+\-–—]\s+(.+)$/.exec(line);
    if (point) return html`<div class="legal-item">${point[1]!.trim()}</div>`;
    const numbered = /^([0-9\u0660-\u0669]{1,3})\s*[.)\-–]\s+(.+)$/.exec(line);
    if (numbered) return html`<div class="legal-num"><span class="marker">${numbered[1]}.</span>${numbered[2]!.trim()}</div>`;
    return html`<div class="${heading(line) ? 'legal-heading' : 'legal-p'}">${line}</div>`;
  });
}

/** How long it lasts, in years, months and days. */
function lasts(start: Date | null, end: Date | null): string {
  if (!start || !end || end < start) return '—';
  const days = Math.round((end.getTime() - start.getTime()) / 86_400_000) + 1;
  let [years, months, rest] = [end.getUTCFullYear() - start.getUTCFullYear(), end.getUTCMonth() - start.getUTCMonth(), end.getUTCDate() - start.getUTCDate()];
  // As PHP does: a month too short to lend enough days is passed over.
  for (let back = 0; rest < 0; back++) { months--; rest += new Date(Date.UTC(end.getUTCFullYear(), end.getUTCMonth() - back, 0)).getUTCDate(); }
  if (months < 0) { years--; months += 12; }
  const inDays = `${days} ${days === 1 ? 'يوم' : 'يوماً'}`;
  if (!years && !months) return inDays;
  const count = (n: number, one: string, two: string, many: string) => (n === 1 ? one : n === 2 ? two : `${n} ${many}`);
  const parts = [...(years ? [count(years, 'سنة', 'سنتان', 'سنوات')] : []), ...(months ? [count(months, 'شهر', 'شهران', 'أشهر')] : []), ...(rest && !years ? [count(rest, 'يوم', 'يومان', 'يوماً')] : [])];
  return `${parts.join(' و')} (${inDays})`;
}

/** A contract on paper: its own text when it has one, else a page made of what it says. */
@Injectable()
export class ContractPapers {
  constructor(
    private readonly contracts: Contracts, private readonly records: ClientRecords, private readonly parts: PrintParts, private readonly printer: PdfPrinter, private readonly exports: Exports, private readonly mailer: Mailer,
  ) {}

  /** What the client, the estimate and the contract already say. */
  async known(contract: contracts): Promise<Fields> {
    const client = await this.contracts.clientOf(contract);
    // In whole pounds, so that it reads as it is spelled out.
    const total = round(float((client && (await this.contracts.estimated(client.id)))?.toNumber() || contract.value), 0);
    const fee = contract.fee_percent === null ? '' : String(float(contract.fee_percent));
    return {
      client_name: client?.name ?? '', client_phone: client?.phone ?? '', client_email: client?.email ?? '', client_address: client?.address ?? '', unit_address: client?.unit_location || client?.visit_location || '', total: total > 0 ? String(total) : '',
      date: dayText(contract.start_date ?? this.records.now()), unit_type: client?.unit_type ?? '', fee_pct: fee, finishing_pct: fee,
    };
  }
  /** As saved on the contract, else the company's text filled in. One saved for another kind of contract is not this one's. */
  async document(contract: Documented, auto?: Fields): Promise<Doc> {
    const { execution_type: kind } = contract;
    const saved = contract.boq_document as Doc | null;
    const blank = Object.fromEntries(FIELDS.map((field) => [field, '']));
    if (saved && (saved.kind ?? 'boq') === kind) return { ...saved, fields: { ...blank, ...saved.fields } };
    const standard: Doc = templates[kind];
    const company = context().company && { company_name: context().company!.name, company_address: '' };
    const own = ((await setting(KINDS[kind].setting)) ?? {}) as Partial<Doc>;
    return { ...standard, ...own, fields: { ...blank, ...standard.fields, ...company, ...own.fields, ...Object.fromEntries(Object.entries(auto ?? (await this.known(contract))).filter(([, value]) => value !== '')) } };
  }


  /** The values as they are printed. */
  values(fields: Fields): Fields {
    const date = fields.date ? new Date(`${fields.date.slice(0, 10)}T00:00:00Z`) : null;
    const known = date && !Number.isNaN(date.getTime());
    const values: Fields = { ...fields, date: known ? dayText(date).split('-').reverse().join(' / ') : '', day_name: known ? DAYS[date.getUTCDay()]! : '' };
    if (!fields.total || Number.isNaN(Number(fields.total))) return values;
    const total = Number(fields.total);
    const shown = (n: number) => money(n, Number.isInteger(n) ? 0 : 2);
    const [first, second] = [round((total * float(fields.pct1)) / 100), round((total * float(fields.pct2)) / 100)];
    return {
      ...values, total: shown(total), amount1: shown(first), amount2: shown(second), amount3: shown(Math.max(0, round(total - first - second))),
      // The text itself says «فقط … جنيه مصري لا غير» around it.
      amount_words: values.amount_words || amountInWords(round(total, 0), 'EGP').replace(/^فقط | جنيهاً مصرياً.*$/g, ''),
    };
  }

  /** Plain text laid out: «- » a numbered point, «name : value» a row (two spaces between several), an ordinal or a short line that ends with a colon a heading, the rest paragraphs. While editing, each line knows its place and the signs it lost. */
  private lines(body: string, fill: (line: string) => string, edit: boolean): Line[] {
    const sign = (words: string) => (edit && words ? `<i data-g="${escape(words)}"></i>` : '');
    const given = body.split('\n').map((line, at) => ({ at, line: line.trim() })).filter(({ line }) => line);
    let n = 0;
    // An empty section needs a line to write in.
    return (given.length || !edit ? given : [{ at: 0, line: '' }]).map(({ at, line }): Line => {
      if (line.startsWith('- ') || (edit && line === '-')) return { at, type: 'item', n: ++n, words: sign('- ') + fill(line.slice(2)) };
      if (/^(اولاً|أولاً|ثانياً|ثالثاً)/.test(line) || (long(line) <= 60 && /:-?$/.test(line))) {
        n = 0;
        const end = /\s*:-?$/.exec(line)?.[0] ?? '';
        return { at, type: 'sub', words: fill(line.slice(0, line.length - end.length)) + sign(end) };
      }
      const cells: [string, string][] = [];
      // A line with a comma is a sentence.
      for (const part of line.includes('،') ? [''] : line.split(/\t|\s{2,}/)) {
        const pair = /^([^:،{}]{2,30}?)\s*:\s*(.+)$/.exec(part);
        if (!pair) return { at, type: 'p', words: fill(line) };
        cells.push([sign(cells.length ? '    ' : '') + fill(pair[1]!), sign(' : ') + fill(pair[2]!)]);
      }
      return { at, type: 'row', cells };
    });
  }
  private filled = (values: Fields) => (line: string) => escape(line).replace(/\{([a-z0-9_]+)\}/g, (_, key: string) => (values[key] ? `<b>${escape(values[key])}</b>` : '....................'));
  /** Words that can be written over, with the blanks tied to their values. */
  private editable = (values: Fields, fields: Fields) => (line: string) => {
    const words = (part: string) => `<span data-t contenteditable="plaintext-only">${escape(part)}</span>`;
    let [made, plain] = ['', ''];
    for (const part of line.split(/(\{[a-z0-9_]+\})/)) {
      const key = /^\{([a-z0-9_]+)\}$/.exec(part)?.[1] ?? '';
      const derived = DERIVED.includes(key);
      const label = LABELS[key];
      if (!derived && !label) { plain += part; continue; }
      if (plain) { made += words(plain); plain = ''; }
      made += derived ? `<span class="f" data-v="${key}">${escape(values[key] ?? '')}</span>`
        : key === 'date' ? `<input type="date" class="f" data-key="date" aria-label="${label!}" value="${escape(fields.date ?? '')}">`
          : `<span class="f" data-key="${key}" role="textbox" aria-label="${label!}" title="${label!}" contenteditable="plaintext-only" spellcheck="false">${escape(values[key] ?? '')}</span>`;
    }
    return made + (plain || !made ? words(plain) : '');
  };

  /** The text of the contract as a page. `fonts`: left out while editing, when the page already has them. */
  async documentPage(contract: Documented, { edit = false, fonts = true, doc }: { edit?: boolean; fonts?: boolean; doc?: Doc } = {}): Promise<Html> {
    const own = doc ?? (await this.document(contract));
    const values = this.values(own.fields);
    const fill = edit ? this.editable(values, own.fields) : this.filled(values);
    const field = (key: string) => (edit ? html`<span data-doc="${key}" contenteditable="plaintext-only">${text(own[key])}</span>` : text(own[key]));
    // The cover carries the first company's logo.
    const cover = context().company ? null : await this.parts.picture('images/inspection/header.jpg');
    const logo = cover ? null : await this.parts.logo();
    const sections = Object.values((own.sections ?? {}) as Record<string, { heading?: string; body?: string }>);
    const last = sections.length - 1;
    return html`<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>${text(own.title)}</title>
<style>
${fonts ? await this.parts.fonts() : null}
${raw(DOCUMENT_STYLE)}
${edit ? raw(EDITOR_STYLE) : null}
</style>
</head>
<body>
<table class="page">
<tbody><tr><td>
<div class="hero">
${cover ? html`<img class="cover" src="${cover}" alt="">` : logo ? html`<img class="logo" src="${logo}" alt="">` : null}
<div class="basmala">${field('basmala')}</div>
<h1>${field('title')}</h1>
<div class="bar"></div>
</div>
${sections.map(({ heading, body }, s) => html`<div class="card">
${edit ? html`<h2 data-s="${s}"><span data-h contenteditable="plaintext-only">${heading ?? ''}</span></h2>` : heading ? html`<h2>${heading}</h2>` : null}
<div class="body">
${this.lines(body ?? '', fill, edit).map((line) => {
  const at = edit ? raw(` data-s="${s}" data-i="${line.at}"`) : null;
  if (line.type === 'row') return html`<table class="row"${at}><tr>${line.cells.map(([label, value]) => html`<td class="k">${raw(label)}</td><td>${raw(value)}</td>`)}</tr></table>\n`;
  if (line.type === 'sub') return html`<h3${at}>${raw(line.words)}</h3>\n`;
  if (line.type === 'item') return html`<p class="item"${at}><span class="n">${line.n}</span>${raw(line.words)}</p>\n`;
  return html`<p${at}>${raw(line.words)}</p>\n`;
})}
</div>
${edit ? html`<div class="tools">
<button type="button" data-act="line" data-s="${s}">إضافة سطر</button>
<button type="button" data-act="up" data-s="${s}" ${s ? null : 'disabled'}>نقل لأعلى</button>
<button type="button" data-act="down" data-s="${s}" ${s < last ? null : 'disabled'}>نقل لأسفل</button>
<button type="button" data-act="del" data-s="${s}">حذف البند</button>
</div>` : null}
</div>
`)}
${edit ? html`<button type="button" class="add" data-act="add">إضافة بند</button>` : null}
<table class="end" width="100%"><tr><td>${edit ? raw(fill('{company_name}')) : own.fields.company_name}</td></tr></table>
<table class="sign"><tr><td><span>${field('sign_first')}</span></td><td><span>${field('sign_second')}</span></td></tr></table>
</td></tr></tbody>
</table>
</body>
</html>`;
  }

  /** The page of a contract without a text of its own. */
  private async page(contract: contracts): Promise<Html> {
    const { db } = context();
    const { party_type: type, subject, contract_number: number, currency, value } = contract;
    const person = (id: bigint | null) => (id === null ? null : db.users.findFirst({ where: { id, deleted_at: null }, select: { name: true, email: true } }));
    const [branding, logo, client, employee, creator, schedules, attachments] = await Promise.all([
      this.parts.branding(), this.parts.logo(), this.contracts.clientOf(contract), type === 'employee' ? person(contract.party_id) : null, person(contract.created_by), this.contracts.schedules(contract),
      db.contract_attachments.findMany({ where: { contract_id: contract.id }, orderBy: { id: 'asc' }, select: { original_filename: true } }),
    ]);
    const office = branding.displayNameAr || (branding.displayName ?? '');
    const colors = (branding.colors ?? {}) as unknown as Record<string, string | undefined>;
    const made = this.records.now().toISOString().slice(0, 16).replace('T', ' ');
    const given = (rows: Record<string, unknown>) => Object.entries(rows).filter(([, words]) => text(words).trim()).map(([label, words]) => html`<div class="party-line"><span class="k">${label}:</span> <span class="v" dir="auto">${text(words)}</span></div>\n`);
    const about = (process.env.SEO_ORGANIZATION_DESCRIPTION ?? process.env.BRAND_WEBSITE_DESCRIPTION ?? 'Business management platform.').trim();
    const title = type === 'template' ? 'قالب عقد' : 'وثيقة تعاقدية';
    const other = type === 'template' ? { name: '— يُحدَّد عند ربط القالب بطرف تعاقدي —', role: 'الطرف الثاني — يُستكمل لاحقاً', sign: 'الطرف الثاني (يُحدد لاحقاً)', rows: {} }
      : type === 'employee' ? { name: employee?.name ?? '—', role: 'الطرف الثاني — الموظف', sign: 'توقيع الموظف — الطرف الثاني', rows: { البريد: employee?.email } }
        : type === 'other' ? { name: contract.party_name || '—', role: 'الطرف الثاني — طرف خارجي', sign: 'توقيع الطرف الخارجي', rows: {} }
          : { name: client?.company || client?.name || '—', role: 'الطرف الثاني — العميل', sign: 'توقيع العميل — الطرف الثاني', rows: { المسؤول: client?.company ? client.name : '', هاتف: client?.phone, بريد: client?.email, العنوان: client?.address, 'رقم ضريبي': client?.tax_number } };
    const status = CONTRACT_STATUSES[contract.status] ?? contract.status;
    const head = (n: number | string, name: string) => html`<div class="section-head"><div class="section-index">${n}</div><div class="section-title">${name}</div><div class="section-line"></div></div>`;
    const fact = (label: string, words: unknown) => html`<div class="fact"><div class="fact-label">${label}</div><div class="fact-value">${words}</div></div>\n`;
    const placed = Boolean(contract.title || contract.location_link);
    const terms = legal(contract.terms); const description = legal(contract.description);
    const inWords = value === null ? '' : amountInWords(value, currency);
    const names = attachments.map((one) => one.original_filename).filter(Boolean);
    const box = (role: string, stamp: string) => html`<div class="sign-box"><div class="sign-role">${role}</div>
${['الاسم', 'الصفة', 'التاريخ'].map((label) => html`<div class="sign-field">${label}: <span class="dots"></span></div>\n`)}<div class="sign-space"></div><div class="sign-caption">التوقيع</div><div class="stamp-hint">${stamp}</div></div>`;
    return html`<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>${office} — ${number}</title>
<style>
${await this.parts.fonts()}
${raw(paperStyle(colors.primary_color ?? '#1180ee', colors.secondary_color ?? '#0B2A6F', colors.accent_color ?? '#4AA3DF', TONES[contract.status] ?? ['#f1f5f9', '#334155']))}
</style>
</head>
<body>
<style>@page { size: A4 portrait; margin: 16mm 14mm 15mm; }</style>
<div class="watermark">${office}</div>
<table class="doc-shell">
<thead><tr><td class="run-head"><div class="run-head-grid">
<div class="run-head-brand">${logo ? html`<img src="${logo}" alt="" class="run-head-logo">` : null}<div class="run-head-name">${office}</div></div>
<div class="run-head-ref">${title} — <strong>${number}</strong></div>
</div></td></tr></thead>
<tbody><tr><td class="doc-body">
<div class="hero">
<div class="hero-eyebrow">${title}</div>
<div class="hero-title">${subject}</div>
<div class="hero-rule"></div>
<div class="hero-meta">
<span class="chip"><span class="chip-label">رقم المرجع</span> ${number}</span>
<span class="chip chip-status">${status}</span>
<span class="chip"><span class="chip-label">تاريخ الإصدار</span> ${made}</span>
</div>
</div>
<div class="section">${head(1, 'أطراف التعاقد')}
<div class="parties">
<div class="party"><div class="party-role">الطرف الأول — المكتب</div><div class="party-name">${office}</div>
${about ? html`<div class="party-line" dir="auto">${long(about) > 160 ? `${[...about].slice(0, 160).join('').trimEnd()}...` : about}</div>` : null}
${given({ هاتف: process.env.SEO_ORGANIZATION_TELEPHONE, بريد: process.env.SEO_ORGANIZATION_EMAIL, الموقع: branding.domain })}</div>
<div class="party"><div class="party-role">${other.role}</div><div class="party-name">${other.name}</div>
${given(other.rows)}</div>
</div></div>
<div class="section">${head(2, 'البيانات التعاقدية')}
<div class="facts">
${fact('نوع التعاقد', TYPES[contract.type] ?? contract.type)}${fact('سياق الوثيقة', PARTIES[type ?? ''] ?? (contract.client_id ? 'عقد مع عميل' : 'عقد'))}${fact('الحالة', status)}
${fact('تاريخ البدء', html`<span class="num">${day(contract.start_date) ?? '—'}</span>`)}${fact('تاريخ الانتهاء', html`<span class="num">${day(contract.end_date) ?? '—'}</span>`)}${fact('مدة التعاقد', lasts(contract.start_date, contract.end_date))}
</div>
<div class="value-strip"><div><div class="vs-label">القيمة التعاقدية</div><div class="vs-amount">${value === null ? 'غير محددة' : html`<span class="num">${money(float(value))}</span> ${currency}`}</div></div>
${inWords ? html`<div class="vs-words">${inWords}</div>` : null}</div>
</div>
${schedules.length ? html`<div class="section">${head(3, 'جدول الدفعات')}${this.payments(schedules, currency)}</div>` : null}
${placed ? html`<div class="section">${head(3, 'المقر والموقع')}
<div class="info-card"><div class="ic-title">${contract.title || '—'}</div>
${PLACES[contract.location_type ?? ''] ? html`<div class="ic-sub">${PLACES[contract.location_type!]}</div>` : null}
${contract.location_link ? html`<div class="ic-sub">الموقع على الخريطة: <span class="ic-link">${contract.location_link}</span></div>` : null}</div></div>` : null}
<div class="section">${head(placed ? 4 : 3, 'نطاق العمل والوصف')}
<div class="legal">${description.length ? description : html`<div class="legal-empty">لم يُدرج وصف تفصيلي لنطاق العمل في هذه النسخة.</div>`}</div></div>
${terms.length ? html`<div class="section">${head(placed ? 5 : 4, 'الشروط والأحكام')}<div class="legal legal-terms">${terms}</div></div>` : null}
${names.length ? html`<div class="section">${head((placed ? 5 : 4) + (terms.length ? 1 : 0), 'المستندات المرفقة')}<div class="attach-list">${names.map((name) => html`<div class="attach-item">${name}</div>\n`)}</div></div>` : null}
<div class="section section-sign">${head('✓', 'الإقرار والتوقيع')}
<div class="legal-p" style="margin-bottom:12px;">أقرّ الطرفان بقراءة كامل بنود هذه الوثيقة وفهم مضمونها وقبولها، ووقّعا عليها بما يفيد النفاذ اعتباراً من تاريخ السريان المبيّن أعلاه.</div>
<div class="signatures">
${box(`الطرف الأول — ${office}`, 'موضع الختم الرسمي')}
${box(other.sign, 'موضع الختم / بصمة الاعتماد')}
</div></div>
<div class="doc-foot"><div>أعدّ النسخة: ${creator?.name ?? 'النظام'} — ${office}</div>
<div>مرجع: <span class="num">${number}</span> · صدرت في <span class="num">${made}</span></div></div>
</td></tr></tbody></table>
</body>
</html>`;
  }
  private payments(rows: contract_payment_schedules[], currency: string) {
    const [head, cell] = ['text-align:right; padding:6px; border-bottom:1px solid #ccc;', 'padding:6px; border-bottom:1px solid #eee;'];
    return html`<table class="facts" style="width:100%; border-collapse:collapse;"><thead><tr>${['العنوان', 'النسبة', 'المبلغ', 'الاستحقاق / المعلم', 'الحالة'].map((name) => html`<th style="${head}">${name}</th>`)}</tr></thead>
<tbody>${rows.map((row) => html`<tr>${[
  row.title, row.percentage === null ? '—' : `${money(float(row.percentage))}%`, row.amount === null ? '—' : `${money(float(row.amount))} ${currency}`, [day(row.due_date), row.milestone].filter(Boolean).join(' — ') || '—', SCHEDULE_STATUSES[row.status] ?? row.status,
].map((words) => html`<td style="${cell}">${words}</td>`)}</tr>\n`)}</tbody></table>`;
  }

  /** null when it could not be printed. */
  async pdf(contract: contracts): Promise<Buffer | null> {
    const written = isDocumented(contract.execution_type) && contract.boq_document !== null;
    return this.printer.print(written ? await this.documentPage(contract as Documented) : await this.page(contract));
  }
  documentPdf = async (contract: Documented) => this.printer.print(await this.documentPage(contract));
  /** The name of a file, under the company's own. */
  named = (base: string) => this.exports.named(base, 'pdf');

  /** Sends it by mail. Throws when the mail server does not take it. */
  async send(contract: contracts, to: string, message: string, bytes: Buffer) {
    const branding = await this.parts.branding();
    const office = branding.displayNameAr || (branding.displayName ?? '');
    const client = await this.contracts.clientOf(contract);
    const { contract_number: number, subject } = contract;
    const row = (label: string, value: string | null) => html`<div class="info-row"><span class="label">${label}:</span> <span class="value">${value}</span></div>\n`;
    await this.mailer.send({
      to, subject: `[${office}] عقد: ${number ?? ''} - ${subject}`, files: [{ name: await this.named(`contract_${number ?? ''}`), bytes }],
      body: html`<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>عقد - ${number}</title><style>${raw(MAIL_STYLE)}</style></head>
<body><div class="container">
<div class="header"><h1>📄 نسخة من العقد</h1><p>${subject}</p></div>
<div class="content">
${message ? html`<div class="message-box"><p>${message}</p></div>` : null}
<div class="contract-info"><h3>📋 تفاصيل العقد</h3>
${row('رقم العقد', number)}${row('الموضوع', subject)}${row('العميل', client?.name ?? client?.company ?? 'غير محدد')}${row('قيمة العقد', `${money(float(contract.value))} ${contract.currency}`)}${row('تاريخ البدء', day(contract.start_date) ?? '-')}${row('تاريخ الانتهاء', day(contract.end_date) ?? '-')}</div>
<div class="attachment-note"><strong>📎 مرفق مع الإيميل</strong>نسخة PDF من العقد مرفقة مع هذا الإيميل.</div>
</div>
<div class="footer"><p>تم إرسال هذا الإيميل من نظام ${office}</p><p>${this.records.now().toISOString().slice(0, 16).replace('T', ' ')}</p></div>
</div></body></html>`,
    });
  }
}
