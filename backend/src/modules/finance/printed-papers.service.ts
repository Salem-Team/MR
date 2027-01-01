import { Injectable } from '@nestjs/common';
import { credit_notes, invoices, price_quotes } from '@prisma/client';
import { create } from 'qrcode';
import { amountInWords } from '../../common/arabic-words';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { Exports, PDF_FAILED } from '../../common/exports.service';
import { text } from '../../common/fields';
import { Html, html, raw } from '../../common/html';
import { float, round, sum } from '../../common/numbers';
import { PdfPrinter } from '../../common/pdf';
import { PrintParts } from '../../common/print';
import { PublicFiles } from '../../common/public-files';
import { setting } from '../../common/settings';
import { typeOf } from '../../common/uploads';
import { escape } from '../../web/shell';
import { WebService } from '../../web/web.service';
import { ClientRecords } from '../clients/records.service';
import { draw } from '../qr/qr-images.service';
import { DOCUMENT_STYLE } from '../work/contract-paper.styles';
import { creditNoteStyle, invoiceStyle, OFFER_EDITOR_STYLE, OFFER_STYLE, QUOTE_STYLE, TAX_INVOICE_STYLE, VOUCHER_STYLE } from './paper.styles';
import type { VoucherService } from './voucher.service';

type Voucher = Awaited<ReturnType<VoucherService['describe']>>[number];
type Offer = Record<string, string | Record<string, string> | undefined>;
type Section = { key: string; title: string; default_lines?: string };
const MONTHS = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
const VOUCHER_METHODS: Record<string, string> = { cash: 'نقدي', bank_transfer: 'تحويل بنكي', instapay: 'إنستاباي', credit_card: 'بطاقة ائتمانية', cheque: 'شيك', online: 'دفع إلكتروني', custody: 'على العهدة', other: 'أخرى' };
const QUOTE_TEXTS = ['title', 'project_label', 'owner_label', 'area_label', 'description_title', 'works_3d_title', 'works_interior_title', 'scope_title', 'financial_title', 'cost_label', 'duration_prefix', 'duration_suffix', 'payment_title', 'notes_title', 'thanks', 'sign_left', 'sign_right', 'greeting', 'intro', 'components_title', 'drawing_line'] as const;
const RIYAL = `data:image/svg+xml;base64,${Buffer.from('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1124.14 1256.39"><path d="M699.62,1113.02h0c-20.06,44.48-33.32,92.75-38.4,143.37l424.51-90.24c20.06-44.47,33.31-92.75,38.4-143.37l-424.51,90.24Z"/><path d="M1085.73,895.8c20.06-44.47,33.32-92.75,38.4-143.37l-330.68,70.33v-135.2l292.27-62.11c20.06-44.47,33.32-92.75,38.4-143.37l-330.68,70.27V66.13c-50.67,28.45-95.67,66.32-132.25,110.99v403.35l-132.25,28.11V0c-50.67,28.44-95.67,66.32-132.25,110.99v525.69l-295.91,62.88c-20.06,44.47-33.33,92.75-38.42,143.37l334.33-71.05v170.26l-358.3,76.14c-20.06,44.47-33.32,92.75-38.4,143.37l375.04-79.7c30.53-6.35,56.77-24.4,73.83-49.24l68.78-101.97v-.02c7.14-10.55,11.3-23.27,11.3-36.97v-149.98l132.25-28.11v270.4l424.53-90.28Z"/></svg>').toString('base64')}`;

const money = (value: unknown, digits = 2) => round(float(value), digits).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
const short = (value: unknown) => money(value, Number.isInteger(float(value)) ? 0 : 2);
const linesOf = (words: unknown) => text(words).split(/\r\n|\r|\n/).map((line) => line.trim()).filter(Boolean);
const broken = (words: unknown) => raw(escape(text(words)).replace(/\r\n|\n|\r/g, (end) => `<br />${end}`));
const ltr = (words: unknown) => html`<span style="direction:ltr;unicode-bidi:embed;">${words}</span>`;

/** What the QR code of a tax invoice says, for the tax authority: each value after its number and its length in bytes. App\Support\TaxInvoice::qrPayload. */
export function taxCode({ seller, invoice_date, created_at, total, tax_amount }: Pick<invoices, 'seller' | 'invoice_date' | 'created_at' | 'total' | 'tax_amount'>): string {
  const own = (seller ?? {}) as Record<string, string | undefined>;
  // A length is one byte, and a letter is not cut in two.
  let name = own.name ?? '';
  while (Buffer.byteLength(name) > 255) name = [...name].slice(0, -1).join('');
  const values = [name, own.vat_number ?? '', `${dayText(invoice_date)}T${created_at!.toISOString().slice(11, 19)}Z`, total.toFixed(2), tax_amount.toFixed(2)];
  return Buffer.concat(values.map((value, i) => Buffer.concat([Buffer.from([i + 1, Buffer.byteLength(value)]), Buffer.from(value)]))).toString('base64');
}

/** The papers of the accounts as they are printed: a page for the browser's printer, or the same page as a PDF. */
@Injectable()
export class PrintedPapers {
  constructor(
    private readonly web: WebService, private readonly exports: Exports, private readonly printer: PdfPrinter, private readonly parts: PrintParts, private readonly records: ClientRecords, private readonly files: PublicFiles,
  ) {}

  /** `?format=print`: the page itself. Otherwise a PDF under the company's name. */
  async send(name: string, make: (context: string) => Promise<Html>) {
    if (text(web().req.query.format).toLowerCase() === 'print') return this.web.printed(String(await make('وثيقة للطباعة')));
    const bytes = await this.printer.print(await make('وثيقة PDF'));
    return bytes ? this.web.download(await this.exports.named(name, 'pdf'), 'application/pdf', bytes) : this.web.back({ error: PDF_FAILED });
  }
  private async look() {
    const branding = await this.parts.branding();
    const colors = (branding.colors ?? {}) as unknown as Record<string, string | undefined>;
    return { office: await this.parts.office(), logo: await this.parts.logo(), colors: [colors.primary_color ?? '#1180ee', colors.secondary_color ?? '#0B2A6F', colors.accent_color ?? '#4AA3DF'] as const };
  }
  private page = (title: string, style: string, body: unknown) => html`<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${title}</title>
<style>${raw(style)}</style>
</head>
<body>
${body}
</body>
</html>`;
  private foot = (kind: string, office: string) => html`<div class="footer">${kind} — ${ltr(this.records.now().toISOString().slice(0, 16).replace('T', ' '))}<br>${office}</div>`;

  /** What was taken off an invoice and paid on it, and what is still due. */
  async settlement(invoice: invoices) {
    const { db } = context();
    const notes = (await db.credit_notes.findMany({ where: { invoice_id: invoice.id, status: 'applied', deleted_at: null }, orderBy: { id: 'asc' } })).map((note) => ({ number: note.credit_note_number, amount: Number(note.amount) }));
    const paid = round(Number((await db.payments.aggregate({ where: { invoice_id: invoice.id, status: 'completed', deleted_at: null }, _sum: { amount: true } }))._sum.amount ?? 0));
    return { credit_notes: notes, paid, amount_due: round(Math.max(0, Number(invoice.total) - sum(notes.map((note) => note.amount)) - paid)) };
  }

  invoice = (row: invoices, status: string) => this.send(`${row.is_tax_invoice ? 'tax_invoice' : 'invoice'}_${row.invoice_number}`, (kind) => (row.is_tax_invoice ? this.taxInvoice(row) : this.plainInvoice(row, status, kind)));
  private async plainInvoice(row: invoices, status: string, kind: string) {
    const { office, logo, colors } = await this.look();
    const { credit_notes: notes, paid, amount_due: due } = await this.settlement(row);
    const { currency, client_address: address, client_email: email, client_phone: phone } = row;
    const tax = Number(row.tax_amount);
    const [made, until] = [dayText(row.invoice_date), row.due_date ? dayText(row.due_date) : '—'];
    const kpi = (tone: string, label: string, value: unknown) => html`<div class="kpi kpi-${tone}"><div class="kpi-label">${label}</div><div class="kpi-value">${value}</div></div>\n`;
    const grand = (label: string, value: number) => html`<tr class="totals-grand"><td class="totals-label" style="color:${colors[0]};">${label}</td><td>${money(value)} ${currency}</td></tr>\n`;
    const line = (label: unknown, value: unknown) => html`<tr><td class="totals-label">${label}</td><td>${value} ${currency}</td></tr>\n`;
    return this.page(`فاتورة رقم ${row.invoice_number}`, invoiceStyle(...colors), html`<div class="sheet">
<div class="doc-header glass-card">
<div class="brand-block">${logo ? html`<img src="${logo}" alt="" class="brand-logo" />` : null}<div class="office-name">${office}</div></div>
<div class="doc-title-block"><h1 class="doc-title">فاتورة</h1><div class="doc-sub">${row.invoice_number}</div><div class="doc-sub">تاريخ التصدير: ${ltr(dayText(this.records.now()))}</div></div>
</div>
<div class="kpi-grid">
${kpi('primary', 'إجمالي الفاتورة', `${money(row.total)} ${currency}`)}${kpi('info', 'الضريبة', tax > 0 ? `${money(tax)} ${currency}` : '—')}${kpi('success', 'تاريخ الفاتورة', made)}${kpi('error', 'تاريخ الاستحقاق', until)}</div>
<div class="meta-grid">
<div class="meta-card"><div class="section-label">العميل</div><div class="meta-line"><strong>${row.client_name}</strong></div>${[address, email, phone].filter((words) => words && words !== '0').map((words) => html`<div class="meta-line">${words}</div>\n`)}</div>
<div class="meta-card"><div class="section-label">بيانات الفاتورة</div>
<div class="meta-line">تاريخ الفاتورة: ${made}</div>
<div class="meta-line">تاريخ الاستحقاق: ${until}</div>
<div class="meta-line">العملة: ${currency}</div>
<span class="status-pill">${status}</span></div>
</div>
<div class="table-scroll"><table class="items-table">
<thead><tr><th>الوصف</th><th style="width: 90px;">الكمية</th><th style="width: 130px;">السعر</th><th style="width: 140px;">الإجمالي</th></tr></thead>
<tbody>${(Object.values(row.items ?? []) as Record<string, unknown>[]).filter((item) => item && typeof item === 'object').map((item) => html`<tr><td>${item.description}</td><td>${ltr(item.quantity ?? 1)}</td><td>${ltr(money(item.rate ?? 0))}</td><td>${ltr(money(item.amount ?? float(item.quantity ?? 1) * float(item.rate)))}</td></tr>\n`)}</tbody>
</table></div>
<table class="totals-table">
${line('المجموع الفرعي', money(row.subtotal))}${tax > 0 ? line(`الضريبة ${Number(row.tax_rate) > 0 ? `(${money(row.tax_rate)}%)` : ''}`, money(tax)) : null}${grand('الإجمالي', Number(row.total))}
${notes.length || paid > 0 ? html`${notes.map((note) => line(`إشعار ائتمان ${note.number}`, `- ${money(note.amount)}`))}${paid > 0 ? line('المدفوع', `- ${money(paid)}`) : null}${grand('المبلغ المطلوب سداده', due)}` : null}
</table>
${row.notes ? html`<div class="notes-block"><div class="section-label">ملاحظات</div><div>${row.notes}</div></div>` : null}
${this.foot(kind, office)}
</div>`);
  }

  private async taxInvoice(row: invoices) {
    const seller = (row.seller ?? {}) as Record<string, string | undefined>;
    const { credit_notes: notes, paid, amount_due: due } = await this.settlement(row);
    const own = seller.logo && (await this.files.has(seller.logo)) ? await this.files.read(seller.logo) : null;
    const logo = own ? `data:${typeOf(own)};base64,${own.toString('base64')}` : await this.parts.logo();
    const code = taxCode(row);
    // Whole squares, so that a reader sees clean edges.
    const { size: count } = create(code, { errorCorrectionLevel: 'L' }).modules;
    const qr = await draw(code, { size: count * Math.ceil(400 / count), margin: 0, background_color: '#ffffff', foreground_color: '#000000' }, undefined, 'L');
    const rate = String(round(float(row.tax_rate)));
    const sign = (value: string) => html`<td class="value"><span class="ltr">${row.currency === 'SAR' ? html`<img class="riyal" src="${RIYAL}" alt="SAR">` : row.currency} ${value}</span></td>`;
    const total = (ar: string, en: string, value: string, strong = false) => html`<tr class="${strong ? 'strong' : ''}"><td class="label">${ar}${ar && en ? raw('<br>') : null}<span class="ltr">${en}</span></td>${sign(value)}</tr>\n`;
    const about = (label: string, words: string | null | undefined, left = false) => (words && words !== '0' ? html`<div>${label} ${left ? html`<span class="ltr">${words}</span>` : words}</div>\n` : null);
    const fact = (ar: string, en: string, value: string) => html`<tr><td class="nowrap" style="text-align:left"><strong>${ar}<br><span class="ltr">${en}</span></strong></td><td class="nowrap" style="width:50%; padding-right:6mm; vertical-align:middle">${value}</td></tr>\n`;
    return this.page(`فاتورة ضريبية ${row.invoice_number}`, `${String(await this.parts.fonts())}${TAX_INVOICE_STYLE}`, html`<table><tr>
<td style="width:32%; text-align:center">${logo ? html`<img class="logo" src="${logo}" alt="">` : null}</td>
<td style="width:43%"><div class="seller-name">${seller.name}</div><div>الرقم الضريبي : ${seller.vat_number}</div>
${about('سجل تجاري :', seller.commercial_register)}${about('هاتف :', seller.phone, true)}<div>${broken(seller.address)}</div></td>
<td class="doc-title" style="width:25%"><div>فاتورة ضريبية</div><div>TAX Invoice</div><img class="qr" src="data:image/png;base64,${qr.toString('base64')}" alt="QR"></td>
</tr></table>
<div class="rule"></div>
<table><tr>
<td style="width:9%"><strong>العميل<br>Client</strong></td>
<td style="width:65%"><div><strong>${row.client_name}</strong></div>${about('الرقم الضريبي:', row.client_tax_number)}${about('سجل تجاري/ رقم موحد:', row.client_commercial_register)}<div>${broken(row.client_address)}</div></td>
<td style="width:26%"><table>${fact('رقم الفاتورة', 'Invoice NO', row.invoice_number ?? '')}${fact('تاريخ الفاتورة', 'Invoice Date', dayText(row.invoice_date).split('-').reverse().join('/'))}</table></td>
</tr></table>
<table class="items"><thead><tr>
<th style="width:12%">البند<br>Item</th><th style="width:12%">الوصف<br>Description</th><th style="width:13%">السعر<br>Price</th><th style="width:10%">الكمية<br>Qty</th>
<th style="width:14%">المجموع قبل<br>الضريبة<br>Total Before Tax</th><th style="width:14%">نسبة الضريبة<br><span class="ltr">VAT ${rate}%</span></th><th style="width:14%">قيمة الضريبة<br>VAT Amount</th><th style="width:11%">المجموع<br>مع الضريبة<br>Total With VAT</th>
</tr></thead>
<tbody>${(Object.values(row.items ?? []) as Record<string, unknown>[]).map((item) => {
  const line = round(float(item.quantity) * float(item.rate));
  const vat = round((line * Number(row.tax_rate)) / 100);
  return html`<tr><td>${item.description}</td><td>${broken(item.details)}</td><td>${short(item.rate)}</td><td>${short(item.quantity)}</td><td>${money(line)}</td><td><span class="ltr">${rate}%</span></td><td>${money(vat)}</td><td>${money(line + vat)}</td></tr>\n`;
})}</tbody></table>
<table class="totals">
${total('الإجمالي قبل الضريبة', 'Total Before VAT', short(row.subtotal))}${total('', `VAT (${rate}%)`, money(row.tax_amount))}${Number(row.retention_amount) > 0 ? total('خصم ضمان أعمال', '', `-${money(row.retention_amount)}`) : null}${total('الإجمالي بعد الضريبة', 'Total After VAT', money(row.total), true)}
${notes.map((note) => total(`إشعار ائتمان ${note.number}`, '', `-${money(note.amount)}`))}${total('مدفوع', 'Paid', money(paid))}${total('الرصيد المستحق', 'Due Amount', money(due))}</table>
${row.notes ? html`<div class="notes">${broken(row.notes)}</div>` : null}`);
  }

  creditNote = (row: credit_notes, status: string, email: string | null | undefined, invoice: { total: unknown; currency: string } | null | undefined) => this.send(`credit-note-${row.credit_note_number}`, async (kind) => {
    const { office, logo, colors } = await this.look();
    const made = row.issue_date ? dayText(row.issue_date) : '—';
    const kpi = (n: number, label: string, value: unknown) => html`<div class="kpi k${n}"><div class="kpi-label">${label}</div><div class="kpi-value">${value}</div></div>\n`;
    return this.page(`إشعار ائتمان ${row.credit_note_number}`, creditNoteStyle(...colors), html`<div class="sheet">
<div class="header"><div>${logo ? html`<img src="${logo}" alt="" class="logo">` : null}<div class="office">${office}</div></div>
<div class="title"><h1>إشعار ائتمان</h1><div class="sub">${row.credit_note_number}</div><div class="sub">تاريخ التصدير: ${ltr(dayText(this.records.now()))}</div></div></div>
<div class="kpis">${kpi(1, 'مبلغ الإشعار', `${money(row.amount)} ${row.currency}`)}${kpi(2, 'الحالة', status)}${kpi(3, 'تاريخ الإصدار', made)}${kpi(4, 'الفاتورة المرتبطة', row.invoice_number ?? '—')}</div>
<div class="grid">
<div class="card"><div class="label">بيانات العميل</div><div class="line"><strong>${row.client_name}</strong></div>${email ? html`<div class="line">${email}</div>` : null}</div>
<div class="card"><div class="label">بيانات إضافية</div><div class="line">إجمالي الفاتورة: ${money(invoice?.total ?? 0)} ${invoice?.currency ?? row.currency}</div><div class="line">التاريخ: ${made}</div></div>
</div>
${row.reason ? html`<div class="card"><div class="label">سبب الإشعار</div><div>${row.reason}</div></div>` : null}
${row.description ? html`<div class="card" style="margin-top:12px;"><div class="label">الوصف</div><div>${row.description}</div></div>` : null}
${this.foot(kind, office)}
</div>`);
  });

  /** Two copies on one sheet: the client's and the company's. */
  async voucher(row: Voucher) {
    const { office, logo } = await this.look();
    const received = row.type === 'receipt';
    const more = row as Partial<Record<'account_code' | 'account_name' | 'bank_account' | 'cost_center' | 'analysis', string | null>>;
    const fields = {
      [received ? 'استلمنا من' : 'يُصرف إلى']: row.party, 'مبلغ وقدره': `${money(row.amount)} ${row.currency}`, 'فقط (كتابةً)': amountInWords(row.amount, row.currency), 'وذلك عن': row.reason, 'طريقة الدفع': VOUCHER_METHODS[row.method ?? ''] ?? row.method,
      'رقم الحساب / اسمه': `${more.account_code ?? ''} ${more.account_name ?? ''}`.trim(), 'الحساب البنكي': more.bank_account, 'مركز التكلفة': more.cost_center, التحليل: more.analysis,
    };
    const copy = (label: string) => html`<div class="copy">
<div class="head"><div>${logo ? html`<img src="${logo}" alt="" class="logo"><br>` : null}<strong>${office}</strong></div>
<div><h1>${row.type_label}</h1><div style="text-align:center">${label}</div></div>
<div><div>رقم السند: <strong dir="ltr">${row.code}</strong></div><div>رقم الدفتر: <strong>${row.book_number || '..........'}</strong></div><div>التاريخ: <strong dir="ltr">${row.date}</strong></div></div></div>
${row.cancelled ? html`<div class="void">سند ملغى</div>` : null}
<table>${Object.entries(fields).map(([name, value]) => html`<tr><td>${name}</td><td>${value}</td></tr>\n`)}</table>
<div class="signs"><div>${received ? 'المسلِّم' : 'المستلم'}</div><div>المحاسب</div><div>المدير</div></div>
</div>\n`;
    return this.web.printed(String(this.page(`${row.type_label} ${row.code}`, VOUCHER_STYLE, html`${copy('نسخة العميل')}<div class="cut"></div>${copy('نسخة الشركة')}`)));
  }

  // Price quotes

  async sections(): Promise<Section[]> {
    const saved = await setting('quote3d.custom_sections');
    return (Array.isArray(saved) ? (saved as Partial<Section>[]) : []).filter((one): one is Section => one !== null && typeof one === 'object' && one.key !== undefined && one.title !== undefined);
  }
  /** How an offer ends when nothing else was written. */
  async closing(): Promise<string> {
    return `${text(await setting('quote3d.thanks'))}\n${await this.parts.office()}`.trim();
  }

  /** What the page of a quote shows. Who may not see 3D offers gets it as a plain quote. */
  private async quoteView(row: Pick<price_quotes, 'offer' | 'client_name' | 'quote_date' | 'total' | 'currency' | 'notes'>, seesOffer: boolean) {
    const offer = ((seesOffer ? row.offer : null) ?? {}) as Offer;
    const own = (key: string) => text(offer[key]).trim();
    const total = Number(row.total);
    const sections = (await this.sections()).map(({ key, title }) => ({ title, lines: linesOf((offer.sections as Record<string, string> | undefined)?.[key]) })).filter(({ lines }) => lines.length);
    const date = row.quote_date as Date | null;
    return {
      isOffer: Object.keys(offer).length > 0, subtitle: own('subtitle'), city: own('city'), date: date ? `${date.getUTCDate()} ${MONTHS[date.getUTCMonth()]!} ${date.getUTCFullYear()}` : '', project: own('project'), owner: own('owner') || text(row.client_name), area: own('area'), duration: own('duration'),
      works_3d: linesOf(offer.works_3d), works_interior: linesOf(offer.works_interior), sections, scope: linesOf(offer.scope), payment: linesOf(offer.payment), closing: linesOf(offer.closing), notes: linesOf(row.notes), total: `${short(total)} ${row.currency === 'EGP' ? 'ج.م' : row.currency}`,
    };
  }
  private async quoteTexts() { return Object.fromEntries(await Promise.all(QUOTE_TEXTS.map(async (key) => [key, text(await setting(`quote3d.${key}`))] as const))) as Record<(typeof QUOTE_TEXTS)[number], string>; }

  quoteName(row: price_quotes) {
    const name = (row.client_name ?? '').replace(/[^\p{L}\p{N}\s\-_.]+/gu, '').replace(/\s+/gu, '_').trim();
    return `عرض_سعر_${name || `client_${row.client_id}`}_${dayText(this.records.now())}`;
  }
  quote = (row: price_quotes) => this.send(this.quoteName(row), () => this.quotePage(row, currentUser().can('finance.price_quotes.offer3d')));
  /** null when it could not be printed. */
  quotePdf = async (row: price_quotes) => this.printer.print(await this.quotePage(row, currentUser().can('finance.price_quotes.offer3d')));
  /** An empty offer with its blanks open, which the screen fills and reads. */
  blankOffer = async (number = 'يُحدد عند الحفظ') => String(await this.quotePage({ quote_number: number, client_name: null, offer: null, quote_date: null, total: 0, currency: 'EGP', notes: null, description: null } as unknown as price_quotes, true, true));

  private async quotePage(row: price_quotes, seesOffer: boolean, edit = false): Promise<Html> {
    const [view, words, { office, logo }] = [await this.quoteView(row, seesOffer), await this.quoteTexts(), await this.look()];
    const total = Number(row.total);
    const spelled = amountInWords(total, row.currency);
    const area = float(view.area);
    const cost = html`${spelled ? ` (${spelled}) ` : ' '}${area > 0 ? `، وتم تقديرها طبقاً لسعر المتر ${money(total / area)} ${row.currency === 'EGP' ? 'ج.م' : row.currency}` : ''}.`;
    const items = (lines: string[]) => lines.map((line) => html`<li>${line}</li>`);
    const shared = { row, view, words, office, logo, cost, items, intro: row.description || (view.isOffer || edit ? words.intro : ''), hasWorks: view.works_3d.length > 0 || view.works_interior.length > 0 || view.sections.length > 0 };
    return view.isOffer || edit ? this.offerPage(shared, edit) : this.plainQuote(shared);
  }
  private async plainQuote({ row, view, words, office, logo, cost, items, intro, hasWorks }: Shared) {
    const heading = (title: string) => html`<h2>${title}:</h2>`;
    return this.page(`عرض سعر ${row.quote_number}`, `${String(await this.parts.fonts())}${QUOTE_STYLE}`, html`<style>@page { size: A4; margin: 10mm 14mm 14mm; @bottom-left { content: "Page " counter(page) " of " counter(pages); font-size: 9px; } }</style>
<div class="page">${logo ? html`<img class="wm" src="${logo}" alt="">` : null}
<table class="doc">
<thead><tr><td><table class="head">
<tr><td rowspan="2" style="width:24%">${logo ? html`<img src="${logo}" alt="${office}">` : null}</td><td class="t" colspan="3">${view.subtitle || words.title}</td><td style="width:20%">Project No.<br>${row.quote_number}</td></tr>
<tr><td>NO OF DRAWING<br>ARCH&amp;CIVIL -</td><td>MEB -</td><td>DRAWING REGISTER<br>-</td><td>Date<br>${row.quote_date && dayText(row.quote_date)}</td></tr>
</table></td></tr></thead>
<tfoot><tr><td><div class="foot">${office}</div></td></tr></tfoot>
<tbody><tr><td>
<h1>${words.title}</h1>
${view.subtitle ? html`<h1>(( ${view.subtitle} ))</h1>` : null}
<p class="date">${view.city ? `${view.city}: ` : null}${view.date}</p>
${view.project ? html`<p>${words.project_label} / ${view.project}</p>` : null}
<p>${words.owner_label} / ${view.owner}</p>
${words.greeting ? html`<p class="c">${words.greeting}</p>` : null}
${intro ? html`<p>${broken(intro)}</p>` : null}
${hasWorks || view.area ? html`${heading(words.description_title)}${view.area ? html`<p>${words.area_label} : ${view.area} م²</p>` : null}` : null}
${hasWorks ? html`<p>${words.components_title}</p><ul>${words.drawing_line ? html`<li>${words.drawing_line}</li>` : null}${view.works_3d.length ? html`<li>${words.works_3d_title} وتشمل:<ul>${items(view.works_3d)}</ul></li>` : null}${view.works_interior.length ? html`<li>${words.works_interior_title} ويشمل:<ul>${items(view.works_interior)}</ul></li>` : null}${view.sections.map(({ title, lines }) => html`<li>${title}<ul>${items(lines)}</ul></li>`)}</ul>` : null}
${view.scope.length ? html`${heading(words.scope_title)}<ol>${items(view.scope)}</ol>` : null}
${heading(words.financial_title)}
<p>${words.cost_label} <strong>${view.total}</strong>${cost}</p>
${view.duration ? html`<p>${words.duration_prefix} ${view.duration} ${words.duration_suffix}</p>` : null}
${view.payment.length ? html`${heading(words.payment_title)}<ul>${items(view.payment)}</ul>` : null}
${view.notes.length ? html`${heading(words.notes_title)}<ul>${items(view.notes)}</ul>` : null}
<p class="c"><strong>${words.thanks}</strong></p>
<div class="sign"><div>${words.sign_left}</div><div>${words.sign_right}</div></div>
</td></tr></tbody>
</table></div>`);
  }
  private async offerPage({ row, view, words, logo, cost, items, intro, hasWorks }: Shared, edit: boolean) {
    // The cover carries the first company's logo.
    const cover = context().company ? null : await this.parts.picture('images/inspection/header.jpg');
    const field = (name: string, hint: string, kind = '') => (edit ? raw(`data-f="${name}" data-ph="${escape(hint)}" data-kind="${kind}" role="textbox" aria-label="${escape(hint)}" contenteditable="${kind === 'list' ? 'true' : 'plaintext-only'}"`) : null);
    const card = (title: string, body: unknown) => html`<div class="card"><h2>${title}</h2><div class="body">${body}</div></div>\n`;
    const fact = (label: string, attributes: Html | null, value: unknown) => html`<table class="row"><tr><td class="k">${label}</td><td ${attributes}>${value}</td></tr></table>\n`;
    const list = (key: 'works_3d' | 'works_interior', title: string, hint: string) => (edit || view[key].length ? html`<li>${title}<ul ${field(`offer.${key}`, hint, 'list')}>${items(view[key])}</ul></li>` : null);
    const closing = view.closing.length ? view.closing : linesOf(await this.closing());
    return this.page(`عرض سعر ${row.quote_number}`, `${String(await this.parts.fonts())}${DOCUMENT_STYLE}${OFFER_STYLE}${edit ? OFFER_EDITOR_STYLE : ''}`, html`<style>@page { size: A4; margin: 10mm 14mm 14mm; @bottom-left { content: counter(page) " / " counter(pages); font-size: 9px; } }</style>
<table class="page"><tbody><tr><td>
<div class="hero">${cover ? html`<img class="cover" src="${cover}" alt="">` : logo ? html`<img class="logo" src="${logo}" alt="">` : null}
<h1>${words.title}</h1>
${edit || view.subtitle ? html`<div class="basmala" ${field('offer.subtitle', 'العنوان الفرعي')}>${view.subtitle}</div>` : null}
<div class="bar"></div></div>
<div class="card"><div class="body">
<table class="row"><tr><td class="k">رقم العرض</td><td>${row.quote_number}</td><td class="k">التاريخ</td><td>${edit ? html`<span ${field('offer.city', 'المدينة')}></span>: <span data-slot="date"></span>` : html`${view.city ? `${view.city}: ` : null}${view.date}`}</td></tr></table>
${fact(words.owner_label, null, edit ? html`<span data-slot="client"></span> <b ${field('offer.owner', 'اسم المالك (الافتراضي: اسم العميل)')} style="display:inline-block;min-width:12em"></b>` : html`<b>${view.owner}</b>`)}
${edit || view.project ? fact(words.project_label, field('offer.project', 'اسم المشروع'), view.project) : null}
${edit || view.area ? fact(words.area_label, null, html`<span ${field('offer.area', 'المساحة')}>${view.area}</span> م²`) : null}
${words.greeting ? html`<p class="c">${words.greeting}</p>` : null}
${edit ? html`<p ${field('description', words.intro || 'وصف عام للعرض', 'multi')}></p>` : intro ? html`<p>${broken(intro)}</p>` : null}
</div></div>
${edit || hasWorks ? card(words.description_title, html`<p>${words.components_title}</p>
<ul ${edit ? raw('data-slot="sections"') : null}>${words.drawing_line ? html`<li>${words.drawing_line}</li>` : null}
${list('works_3d', `${words.works_3d_title} وتشمل:`, 'أعمال 3D — كل سطر بند')}${list('works_interior', `${words.works_interior_title} ويشمل:`, 'أعمال التصميم الداخلي — كل سطر بند')}
${view.sections.map(({ title, lines }) => html`<li>${title}<ul>${items(lines)}</ul></li>`)}</ul>`) : null}
${edit || view.scope.length ? card(words.scope_title, html`<ol ${field('offer.scope', 'نطاق الأعمال — كل سطر بند', 'list')}>${items(view.scope.map((line) => line.replace(/^\s*\d+\s*[.\-)]\s*/u, '')))}</ol>`) : null}
${card(words.financial_title, html`${edit ? html`<div data-slot="items"></div>` : null}<p>${words.cost_label} <b ${edit ? raw('data-total') : null}>${view.total}</b>${edit ? html` <span class="edit-only">(ويُكتب بالحروف عند الطباعة)</span><span data-permeter></span>` : null}${cost}</p>
${edit || view.duration ? html`<p>${words.duration_prefix} <span ${field('offer.duration', 'مدة التنفيذ')}>${view.duration}</span> ${words.duration_suffix}</p>` : null}`)}
${(['payment', 'notes'] as const).map((key) => (edit || view[key].length ? card(words[`${key}_title`], html`<ul ${field(key === 'notes' ? 'notes' : 'offer.payment', `${words[`${key}_title`]} — كل سطر بند`, 'list')}>${items(view[key])}</ul>`) : null))}
<table class="end" width="100%"><tr>${edit ? html`<td><div ${field('offer.closing', 'ختام العرض (فارغ = النص الافتراضي)', 'multi')}></div></td>` : html`<td>${closing.map((line) => html`${line}<br>`)}</td>`}</tr></table>
<table class="sign"><tr><td><span>${words.sign_left}</span></td><td><span>${words.sign_right}</span></td></tr></table>
</td></tr></tbody></table>`);
  }
}
interface Shared {
  row: price_quotes; view: Awaited<ReturnType<PrintedPapers['quoteView']>>; words: Record<(typeof QUOTE_TEXTS)[number], string>; office: string; logo: string | null; cost: Html; items: (lines: string[]) => Html[]; intro: string; hasWorks: boolean;
}
