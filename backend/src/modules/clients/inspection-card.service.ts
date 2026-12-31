import { Injectable, Logger } from '@nestjs/common';
import type { clients } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { Html, html, raw } from '../../common/html';
import { float } from '../../common/numbers';
import { PdfPrinter } from '../../common/pdf';
import { PrintParts } from '../../common/print';
import { PublicFiles } from '../../common/public-files';
import { setting } from '../../common/settings';
import { randomName } from '../../common/uploads';
import { Refused } from '../../web/web-errors';
import { INSPECTION_CARD } from './documents';
import { Journey, JourneyService } from './journey.service';
import { ClientRecords } from './records.service';
import { metaOf } from './stages';

const text = (value: unknown) => String((value as string | null) ?? '');
const linesOf = (value: string) => value.split(/\r\n|\r|\n/).map((line) => line.trim()).filter(Boolean);
const lines = (value: string) => linesOf(value).join('\n');
const written = async (key: string) => text(await setting(`inspection_card.${key}`));
/** The visit does not end without these. */
const REQUIRED = { client_name: 'اسم العميل', client_phone: 'رقم العميل', address: 'العنوان', area: 'مساحة الموقع', location: 'مكان المعاينة', visit_at: 'موعد المعاينة', engineer_name: 'المهندس لمناقشة العميل', engineer_phone: 'موبايل المهندس' };
const PREFIX = 'inspection-card-';
const DAYS = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
type Values = Record<keyof typeof REQUIRED | 'visit_to' | 'delivery_text' | 'delivery_note' | 'bullets', string>;
const clock = (time: string) => { const [hour, minute] = time.split(':'); return `${Number(hour) % 12 || 12}:${minute} ${Number(hour) < 12 ? 'ص' : 'م'}`; };

/** The visit's card: taken from the client's data, with what the engineer changed on top. App\Services\InspectionCardService. */
@Injectable()
export class InspectionCard {
  private readonly failures = new Logger('InspectionCard');
  constructor(private readonly journeys: JourneyService, private readonly records: ClientRecords, private readonly printer: PdfPrinter, private readonly parts: PrintParts, private readonly files: PublicFiles) {}

  /** The visit that carries the card, else the last one. */
  private row = (journey: Journey) => journey.rows.findLast((row) => row.stage === 'visit' && (metaOf(row).card ?? null) !== null) ?? journey.last('visit');
  private mayView = (journey: Journey) => journey.can(currentUser(), 'visit', 'view') && journey.seesFee(currentUser());
  /** Whoever does the visit fills the card even without seeing the fee: their stage needs it. */
  private mayEdit = (journey: Journey) => { const user = currentUser(); return journey.can(user, 'visit', 'view') && journey.can(user, 'visit', 'act') && this.journeys.mayReview(journey, user); };

  private async auto({ client, last }: Journey): Promise<Values> {
    const area = text(client.unit_area).trim();
    return {
      client_name: client.name, client_phone: text(client.phone), address: text(client.address || client.unit_location), area: area && !Number.isNaN(Number(area)) ? `${area} م²` : area, location: text(client.visit_location),
      visit_at: text(metaOf(last('booking')).visit_at), visit_to: '', engineer_name: await written('engineer_name'), engineer_phone: await written('engineer_phone'), delivery_text: await written('delivery_text'), delivery_note: await written('delivery_note'),
      bullets: lines(await written('bullets')),
    };
  }
  private values = async (journey: Journey): Promise<Values> => ({ ...(await this.auto(journey)), ...(metaOf(this.row(journey)).card as object | undefined) });
  private fee(journey: Journey) {
    const { fee_free: free, fee_amount: amount } = metaOf(journey.visitFee);
    const digits = Number.isInteger(float(amount)) ? 0 : 2;
    return free ? 'مجانية' : amount === undefined || amount === null ? '' : `${float(amount).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits })} ج.م`;
  }

  async shown(client: clients) {
    const journey = await this.journeys.load(client);
    if (!this.mayView(journey) && !this.mayEdit(journey)) throw new Refused('لا تملك صلاحية عرض بطاقة المعاينة');
    return { values: await this.values(journey), default_bullets: (await this.auto(journey)).bullets, fee: journey.seesFee(currentUser()) ? this.fee(journey) : 'مخفية', can_edit: this.row(journey) !== null && this.mayEdit(journey) };
  }

  /** Why the visit cannot end yet because of its card, or null. */
  async blocker(journey: Journey): Promise<string | null> {
    if ((metaOf(this.row(journey)).card ?? null) === null) return 'املأ «بطاقة المعاينة» واحفظها أولاً';
    const values = await this.values(journey);
    const missing = Object.entries(REQUIRED).filter(([key]) => !text(values[key as keyof Values]).trim()).map(([, label]) => label);
    return missing.length ? `أكمل «بطاقة المعاينة»: ${missing.join('، ')}` : null;
  }

  /** Why it cannot be saved yet, or null. */
  async mayBeSaved(client: clients): Promise<string | null> {
    const journey = await this.journeys.load(client);
    if (!this.mayEdit(journey)) throw new Refused('هذه المرحلة ليست مسؤوليتك');
    return this.row(journey) ? null : 'العميل لم يصل لمرحلة المعاينة';
  }
  /** Only what differs from the client's data is kept, so that the rest keeps following it. */
  save = (client: clients, given: Record<string, unknown>) => this.journeys.change(client, async (journey, work) => {
    const row = this.row(journey)!;
    const auto = await this.auto(journey);
    const card = Object.fromEntries((Object.keys(auto) as (keyof Values)[]).map((key) => [key, key === 'bullets' ? lines(text(given[key])) : text(given[key]).trim()] as const).filter(([key, value]) => value !== '' && value !== auto[key]));
    // An empty card is saved as Laravel saves it, a list.
    await this.journeys.setRow(work, row.id, { meta: { ...metaOf(row), card: Object.keys(card).length ? card : [] } });
  });

  async pdf(client: clients) {
    const journey = await this.journeys.load(client);
    if (!this.mayView(journey)) throw new Refused();
    return this.printer.print(await this.page(journey));
  }

  /** Makes the PDF and puts it in the client's files, in place of the one made before. False when it could not be made. */
  async generate(client: clients): Promise<boolean> {
    const bytes = await this.printer.print(await this.page(await this.journeys.load(client)));
    if (!bytes) return false;
    const filename = `${PREFIX}${client.id}-${randomName(16)}.pdf`;
    const path = `clients/documents/${filename}`;
    await this.files.put(path, bytes);
    const name = `بطاقة معاينة - ${client.name}.pdf`;
    await this.records.transaction(async (work) => {
      const { tx } = work;
      const old = await tx.client_documents.findMany({ where: { client_id: client.id, file_type: INSPECTION_CARD, filename: { startsWith: PREFIX } }, select: { id: true, file_path: true } });
      const now = this.records.now();
      await tx.client_documents.create({ data: {
        tenant_id: client.tenant_id, client_id: client.id, name, filename, original_filename: name, file_path: path, file_size: bytes.length, mime_type: 'application/pdf', file_type: INSPECTION_CARD, uploaded_by: currentUser().id, created_at: now, updated_at: now,
      } });
      await tx.client_documents.deleteMany({ where: { id: { in: old.map(({ id }) => id) } } });
      await this.records.log(work, client.id, { action: 'document_uploaded', description: 'تم إنشاء بطاقة المعاينة' });
      work.after.push(() => this.files.remove(...old.map((file) => file.file_path)));
    });
    return true;
  }
  /** When the visit ends. The engineer does not wait for it, and it never undoes the end of the visit. */
  generateLater(client: clients) {
    void context().db.clients.findUnique({ where: { id: client.id } }).then((fresh) => this.generate(fresh ?? client)).catch((error: unknown) => this.failures.error(error));
  }

  private async page(journey: Journey): Promise<Html> {
    const v = await this.values(journey);
    const fee = this.fee(journey);
    const [title, company, numbers, benefits, payment, footer, scheduled] = await Promise.all(['title', 'company_name', 'company_numbers', 'benefits_title', 'payment_note', 'footer_title', 'footer_scheduled'].map(written));
    // The picture at the top has the original company's logo in it.
    const header = context().company ? null : await this.parts.picture('images/inspection/header.jpg');
    const logo = header ? null : await this.parts.logo();
    const isUrl = /^https?:\/\//i.test(v.location);
    const at = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2})/.exec(v.visit_at);
    const day = at ? `يوم ${DAYS[new Date(`${at[1]}-${at[2]}-${at[3]}`).getUTCDay()]} ${Number(at[3])}/${Number(at[2])}/${at[1]}` : '';
    const hours = at ? `من الساعة ${clock(at[4]!)}${/^\d{2}:\d{2}$/.test(v.visit_to) ? ` إلى ${clock(v.visit_to)}` : ''}` : '';
    const or = (value: string) => value || '—';
    return html`<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>${title}</title>
    <style>
        ${await this.parts.fonts()}
        ${STYLE}
    </style>
</head>
<body>
${raw('<style>@page { size: A4; margin: 0; }</style>')}
<div class="page">
    <div class="hero">
        ${header ? html`<img src="${header}" alt="">` : logo && html`<img class="logo" src="${logo}" alt="">`}
        <div class="co">${company}</div>
    </div>
    <h1>${title}</h1>
    <div class="sheet">
        <div class="top">
            <div class="rows">
                <div class="row"><b>اسم العميل</b><span>${or(v.client_name)}</span></div>
                <div class="row"><b>رقم العميل</b><span dir="ltr">${or(v.client_phone)}</span></div>
                <div class="row"><b>العنوان</b><span>${or(v.address)}</span></div>
                <div class="row"><b>مساحة الموقع</b><span>${or(v.area)}</span></div>
            </div>
        </div>
        <div class="boxes">
            <div class="box">
                <h3>مكان المعاينة</h3>
                <div>${or(isUrl ? v.address : v.location)}</div>
                ${isUrl && html`<a href="${v.location}">الموقع على الخريطة</a>`}
            </div>
            <div class="box">
                <h3>تكلفة المعاينة</h3>
                <div class="big">${or(fee)}</div>
                ${fee !== 'مجانية' && html`<small>${payment}</small>`}
            </div>
            <div class="box">
                <h3>موعد المعاينة</h3>
                <div>${or(day)}</div>
                <div>${hours}</div>
            </div>
        </div>
        <div class="benefits">
            <div class="side">${benefits}</div>
            <ul>${linesOf(v.bullets).map((line) => html`<li>${line}</li>`)}</ul>
        </div>
        <div class="boxes">
            <div class="box">
                <h3>أرقام الشركة</h3>
                ${linesOf(numbers!).map((number) => html`<div class="big" dir="ltr">${number}</div>`)}
            </div>
            <div class="box">
                <h3>اسم المهندس لمناقشة العميل</h3>
                <div class="big">${or(v.engineer_name)}</div>
                ${v.engineer_phone && html`<div dir="ltr">${v.engineer_phone}</div>`}
            </div>
            <div class="box">
                <h3>موعد تسليم الباكج 2D</h3>
                <div class="big">${or(v.delivery_text)}</div>
                <small>${v.delivery_note}</small>
            </div>
        </div>
        <div class="footer">
            <div class="txt">
                <strong>${footer}</strong>
                <div>${scheduled} ${day ? `${day} ${hours}`.trim() : '................'}</div>
            </div>
        </div>
    </div>
</div>
</body>
</html>`;
  }
}

/** One A4 page exactly. */
const STYLE = raw(`* { box-sizing: border-box; margin: 0; padding: 0; }
        html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: 'CairoPdf', 'CairoPdfLatin', 'Segoe UI', Tahoma, sans-serif; color: #1f2023; direction: rtl; font-size: 12.5px; line-height: 1.6; }
        /* صفحة A4 واحدة بالضبط */
        .page { width: 210mm; height: 296.6mm; overflow: hidden; background: linear-gradient(#22252b, #6b6d72 40%, #d9d9da); display: flex; flex-direction: column; }
        .hero { position: relative; height: 31mm; flex: none; }
        .hero img { width: 100%; height: 100%; object-fit: cover; object-position: left; }
        .hero img.logo { position: absolute; left: 8mm; top: 6mm; width: auto; max-width: 60mm; height: 20mm; padding: 1.5mm; border-radius: 2mm; background: #fff; object-fit: contain; }
        .hero .co { position: absolute; right: 8mm; bottom: 8mm; color: #fff; font-size: 15px; font-weight: 700; border-right: 3px solid #c9a061; padding-right: 3mm; }
        h1 { color: #fff; text-align: center; font-size: 25px; line-height: 1.5; padding-top: 1mm; }
        h1::after { content: ''; display: block; width: 24mm; height: 1mm; margin: 1mm auto 3mm; background: #c9a061; border-radius: 1mm; }
        .sheet { flex: 1; margin: 0 6mm 6mm; padding: 5mm; background: #fbfaf8; border-radius: 4mm; display: flex; flex-direction: column; justify-content: space-between; gap: 3.5mm; min-height: 0; }
        .top { display: flex; gap: 4mm; height: 44mm; }
        .top > img { width: 68mm; height: 100%; object-fit: cover; border-radius: 2.5mm; }
        .rows { flex: 1; min-width: 0; border: 1px solid #e8e2d8; border-radius: 2.5mm; overflow: hidden; }
        .row { display: flex; align-items: center; height: 25%; border-bottom: 1px solid #e8e2d8; }
        .row:last-child { border-bottom: 0; }
        .row b { width: 34mm; padding: 0 3mm; align-self: stretch; display: flex; align-items: center; background: #f6f0e5; }
        .row span { flex: 1; min-width: 0; text-align: center; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; padding: 0 2mm; }
        .boxes { display: flex; gap: 3.5mm; }
        .box { flex: 1; min-width: 0; height: 33mm; overflow: hidden; border: 1px solid #e8e2d8; border-radius: 2.5mm; background: #fff; text-align: center; padding: 2.5mm; overflow-wrap: anywhere; }
        .box h3 { font-size: 13px; border-bottom: 1px solid #eee7db; padding-bottom: 1mm; margin-bottom: 1.5mm; color: #1f2023; }
        .box h3::before { content: ''; display: inline-block; width: 2.2mm; height: 2.2mm; border-radius: 50%; background: #c9a061; margin-left: 2mm; }
        .box .big { font-size: 15px; font-weight: 700; }
        .box small { display: block; font-size: 11px; line-height: 1.5; }
        .box a { color: #8a6a32; font-size: 11px; }
        .benefits { display: flex; height: 55mm; border: 1px solid #e8e2d8; border-radius: 2.5mm; overflow: hidden; background: #fff; }
        .benefits .side { width: 33mm; flex: none; background: #f6f0e5; display: flex; align-items: center; justify-content: center; text-align: center; font-weight: 700; font-size: 14px; padding: 2mm; }
        .benefits ul { flex: 1; min-width: 0; list-style: none; padding: 2mm 3mm; display: flex; flex-direction: column; justify-content: center; font-size: 11.5px; overflow: hidden; }
        .benefits li { display: flex; gap: 2mm; margin-bottom: 1mm; }
        .benefits li::before { content: '✓'; flex: none; width: 4.2mm; height: 4.2mm; margin-top: .6mm; border-radius: 50%; background: #b58a45; color: #fff; font-size: 9px; line-height: 4.2mm; text-align: center; }
        .benefits img { width: 58mm; flex: none; object-fit: contain; padding: 2.5mm; }
        .footer { display: flex; height: 38mm; border-radius: 2.5mm; overflow: hidden; background: #f3ecdf; }
        .footer .txt { flex: 1; min-width: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 2mm; }
        .footer .txt strong { font-size: 17px; }
        .footer img { width: 84mm; flex: none; height: 100%; object-fit: cover; }`);
