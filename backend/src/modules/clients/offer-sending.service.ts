import { Injectable, Logger } from '@nestjs/common';
import type { clients, contracts, price_quotes } from '@prisma/client';
import { currentUser } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { Html, html } from '../../common/html';
import { Mailer } from '../../common/mailer';
import { float } from '../../common/numbers';
import { PrintParts } from '../../common/print';
import { Exports } from '../../common/exports.service';
import { ActivityService } from '../../common/activity.service';
import { Refused } from '../../web/web-errors';
import { PrintedPapers } from '../finance/printed-papers.service';
import { ContractPapers, Documented } from '../work/contract-paper.service';
import { has, Journey, JourneyService } from './journey.service';
import { ClientRecords, filled, Work } from './records.service';
import { metaOf } from './stages';

const NOT_YOURS = 'هذه المرحلة ليست مسؤوليتك';
const FAILED = 'تعذّر إرسال البريد للعميل، لم يتم تأكيد الإرسال. حاول مرة أخرى';
const refuse = (message: string): never => { throw new ValidationError({ stage: [message] }); };
type Paper = { contract: contracts } | { quote: price_quotes };

/** The end of the journey: the contract or the quote goes to the client, and the stage notes that it did. */
@Injectable()
export class OfferSending {
  private readonly log = new Logger('Mail');
  constructor(
    private readonly journeys: JourneyService, private readonly records: ClientRecords, private readonly mailer: Mailer, private readonly parts: PrintParts, private readonly exports: Exports, private readonly contracts: ContractPapers, private readonly quotes: PrintedPapers,
    private readonly activity: ActivityService,
  ) {}

  /** What is to be sent and where; null when it was sent before. */
  private async ready(journey: Journey, channel: string, work?: Work): Promise<{ paper: Paper; to: string } | null> {
    const { open, client } = journey; const user = currentUser();
    if (open?.stage !== 'offer') return refuse('العميل ليس في مرحلة العرض');
    if (!user.isAdmin && !journey.holds(user)) throw new Refused(NOT_YOURS);
    if (has(metaOf(open).sent_to_client)) return null;
    const paper = (await this.journeys.offerDocument(journey, work?.tx)) ?? refuse(journey.isBoq ? 'أنشئ عقد المقايسة أولاً' : 'أضف عرض سعر بإجمالي أكبر من صفر أولاً');
    const to = channel === 'whatsapp' ? client.phone : client.email;
    return { paper, to: filled(to) ? to! : refuse(channel === 'whatsapp' ? 'لا يوجد رقم هاتف للعميل' : 'لا يوجد بريد إلكتروني للعميل') };
  }

  async sent(client: clients, channel: 'email' | 'whatsapp') {
    // The file is made before the client is held: it takes seconds.
    const first = await this.ready(await this.journeys.load(client), channel);
    if (!first) return;
    const letter = channel === 'email' ? await this.attempt(() => this.letter(client, first.paper)) : null;
    await this.journeys.change(client, async (journey, work) => {
      const now = await this.ready(journey, channel, work);
      if (!now) return;
      const { paper, to } = now; const row = journey.open!;
      // Somebody changed it meanwhile: what goes out must be what stands.
      if (letter && version(paper) !== version(first.paper)) refuse(FAILED);
      const user = currentUser(); const at = this.records.now();
      if ('quote' in paper && paper.quote.status === 'draft') {
        await work.tx.price_quotes.update({ where: { id: paper.quote.id }, data: { status: 'sent', updated_at: at } });
        work.after.push(() => this.activity.audit({ type: 'App\\Models\\Finance\\PriceQuote', id: paper.quote.id, action: 'updated', before: { status: 'draft' }, after: { status: 'sent' }, description: null }));
      }
      await this.journeys.setRow(work, row.id, { meta: { ...metaOf(row), sent_to_client: true, quote_sent_at: this.records.iso(at), sent_by: Number(user.id), sent_via: channel } });
      await this.journeys.log(work, client, `${'contract' in paper ? 'أرسل عقد المقايسة' : 'أرسل عرض السعر'}${channel === 'whatsapp' ? ' على واتساب إلى ' : ' بالبريد إلى '}${to}`);
      // Last, so that nothing is left to fail once it is out.
      if (letter) await this.attempt(() => this.mailer.send({ to, ...letter }));
    });
  }
  private async attempt<T>(work: () => Promise<T>): Promise<T> {
    try { return await work(); } catch (error) {
      this.log.error(error instanceof Error ? error.stack : String(error));
      return refuse(FAILED);
    }
  }

  private async letter(client: clients, paper: Paper) {
    const office = await this.parts.office();
    const page = (title: string, name: string | null, lines: string[]): Html => html`<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head><meta charset="UTF-8"><title>${title}</title></head>
<body style="font-family: Tahoma, sans-serif; direction: rtl; text-align: right; line-height: 1.8;">
<p>مرحباً ${name}،</p>
${[...lines, office].map((line) => html`<p>${line}</p>\n`)}</body>
</html>`;
    const made = (bytes: Buffer | null) => { if (!bytes) throw new Error('The PDF could not be made'); return bytes; };
    if ('contract' in paper) {
      const { contract } = paper; const bytes = made(await this.contracts.documentPdf(contract as Documented));
      return { subject: `[${office}] العقد`, files: [{ name: await this.exports.named(`boq_contract_${contract.contract_number ?? ''}`, 'pdf'), bytes }], body: page('العقد', client.name, [`مرفق مع هذه الرسالة العقد رقم ${contract.contract_number ?? ''} بصيغة PDF.`]) };
    }
    const { quote } = paper; const bytes = made(await this.quotes.quotePdf(quote));
    return {
      subject: `[${office}] عرض السعر`, files: [{ name: await this.exports.named(`price_quote_${quote.quote_number ?? ''}`, 'pdf'), bytes }],
      body: page('عرض السعر', quote.client_name, [`مرفق مع هذه الرسالة عرض السعر رقم ${quote.quote_number ?? ''} بصيغة PDF.`, `إجمالي العرض: ${float(quote.total).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${quote.currency}`]),
    };
  }
}
const version = (paper: Paper) => { const row = 'contract' in paper ? paper.contract : paper.quote; return `${row.id} ${row.updated_at?.getTime()}`; };
