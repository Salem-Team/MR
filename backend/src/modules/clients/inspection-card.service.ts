import { Injectable } from '@nestjs/common';
import type { clients } from '@prisma/client';
import { currentUser } from '../../common/context';
import { float } from '../../common/numbers';
import { setting } from '../../common/settings';
import { Refused } from '../../web/web-errors';
import { JourneyService } from './journey.service';
import { metaOf } from './stages';

const text = (value: unknown) => String((value as string | null) ?? '');
const lines = (value: string) => value.split(/\r\n|\r|\n/).map((line) => line.trim()).filter(Boolean).join('\n');
const written = async (key: string) => text(await setting(`inspection_card.${key}`));

/** The visit's card: taken from the client's data, with what the engineer changed on top. Saving it makes a PDF, so that stays in Laravel. */
@Injectable()
export class InspectionCard {
  constructor(private readonly journeys: JourneyService) {}

  async shown(client: clients) {
    const user = currentUser();
    const journey = await this.journeys.load(client);
    const seesFee = journey.seesFee(user);
    const mayEdit = journey.can(user, 'visit', 'view') && journey.can(user, 'visit', 'act') && this.journeys.mayReview(journey, user);
    if (!(journey.can(user, 'visit', 'view') && seesFee) && !mayEdit) throw new Refused('لا تملك صلاحية عرض بطاقة المعاينة');
    const row = journey.rows.findLast(({ stage, meta }) => stage === 'visit' && metaOf({ meta }).card !== undefined && metaOf({ meta }).card !== null) ?? journey.last('visit');
    const area = text(client.unit_area).trim();
    const auto = {
      client_name: client.name, client_phone: text(client.phone), address: text(client.address || client.unit_location), area: area && !Number.isNaN(Number(area)) ? `${area} م²` : area, location: text(client.visit_location),
      visit_at: text(metaOf(journey.last('booking')).visit_at), visit_to: '', engineer_name: await written('engineer_name'), engineer_phone: await written('engineer_phone'), delivery_text: await written('delivery_text'), delivery_note: await written('delivery_note'),
      bullets: lines(await written('bullets')),
    };
    const { fee_free: free, fee_amount: amount } = metaOf(journey.visitFee);
    const digits = Number.isInteger(float(amount)) ? 0 : 2;
    const fee = free ? 'مجانية' : amount === undefined || amount === null ? '' : `${float(amount).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits })} ج.م`;
    return { values: { ...auto, ...(metaOf(row).card as object | undefined) }, default_bullets: auto.bullets, fee: seesFee ? fee : 'مخفية', can_edit: row !== null && mayEdit };
  }
}
