import { Injectable } from '@nestjs/common';
import { calendar_events, Prisma } from '@prisma/client';
import { context, currentUser, web } from '../../common/context';
import { both, Check, every, exists, flag, list, nullable, oneOf, parseDay, parseTime, required, say, sometimes, string, text, validForm } from '../../common/fields';
import { truthy } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import { option } from '../clients/checks';
import { CalendarService } from './calendar.service';

const NEEDED = { title: 'عنوان الحدث مطلوب.', type: 'نوع الحدث مطلوب.', start_date: 'تاريخ البداية مطلوب.', end_date: 'تاريخ النهاية مطلوب.' };
const written = (message: string): Check => (value) => (typeof value === 'string' ? null : message);

/** The form of an event, on the calendar and on the page of a QR code. */
@Injectable()
export class EventForms {
  constructor(private readonly prisma: TenantPrisma, private readonly calendar: CalendarService) {}

  /** `event`: the one being changed. Only a new one may invite clients. */
  async read(event: calendar_events | null) {
    const sent = web().req.body as Record<string, unknown>;
    if ('type' in sent && sent.type !== 'meeting') sent.meeting_type = null;
    const later = (message: string): Check => (value) => { const [end, start] = [parseTime(value), parseTime(sent.start_date)]; return end && !(start && end <= start) ? null : message; };
    const day = (message: string): Check => (value) => (parseTime(value) ? null : message);
    const colleague = say('أحد المشاركين المحددين غير موجود.', exists('users', { deleted_at: null, tenant_id: currentUser().tenantId }));
    const guest: Check = (value) => (/^[+-]?\d+(\.\d+)?$/.test(text(value)) || (typeof value === 'string' && value.startsWith('client_')) ? null : 'المشارك المحدد غير صالح.');
    const truth = (message: string) => sometimes(say(message, flag));
    const body = await validForm({
      title: required(both(written('عنوان الحدث يجب أن يكون نصاً.'), say('عنوان الحدث لا يمكن أن يتجاوز 255 حرفاً.', string(255)))), description: nullable(written('وصف الحدث يجب أن يكون نصاً.')), type: required(both(string(), say('نوع الحدث المحدد غير صالح.', oneOf('meeting', 'project', 'task', 'reminder', 'holiday', 'other')))),
      start_date: required(day('تاريخ البداية يجب أن يكون تاريخاً صالحاً.')), meeting_type: nullable(every(string(), option(this.prisma, 'meeting_type', event?.meeting_type ?? null))), end_date: required(every(day('تاريخ النهاية يجب أن يكون تاريخاً صالحاً.'), later('تاريخ النهاية يجب أن يكون بعد تاريخ البداية.'))), color: nullable(both(string(), say('لون الحدث غير صالح.', string(7)))),
      all_day: truth('حقل اليوم الكامل يجب أن يكون true أو false.'), location: nullable(both(written('الموقع يجب أن يكون نصاً.'), say('الموقع لا يمكن أن يتجاوز 255 حرفاً.', string(255)))), attendees: nullable(say('المشاركون يجب أن يكونوا مصفوفة.', list)),
      ...Object.fromEntries((Array.isArray(sent.attendees) ? sent.attendees : []).map((_, i) => [`attendees.${i}`, (event ? sometimes : nullable)(event ? colleague : guest)])), notes: nullable(written('الملاحظات يجب أن تكون نصاً.')), is_recurring: truth('حقل التكرار يجب أن يكون true أو false.'),
      recurrence_pattern: nullable(both(string(), say('نمط التكرار المحدد غير صالح.', oneOf('daily', 'weekly', 'monthly', 'yearly')))), recurrence_end_date: nullable(every(day('تاريخ انتهاء التكرار يجب أن يكون تاريخاً صالحاً.'), later('تاريخ انتهاء التكرار يجب أن يكون بعد تاريخ البداية.'))), is_public: truth('حقل الحدث العام يجب أن يكون true أو false.'),
    }, NEEDED);
    const given = <T>(name: string, read: (value: unknown) => T) => (body[name] === undefined ? {} : { [name]: body[name] === null ? null : read(body[name]) });
    const data = {
      title: text(body.title), type: text(body.type), start_date: parseTime(body.start_date)!, end_date: parseTime(body.end_date)!, ...given('description', text), ...given('meeting_type', text), ...given('all_day', truthy), ...given('location', text), ...given('notes', text), ...given('is_recurring', truthy), ...given('recurrence_pattern', text),
      ...given('recurrence_end_date', parseDay), ...given('is_public', truthy), updated_at: this.calendar.now(),
    };
    return { body, data, color: body.color === undefined ? {} : { color: text(body.color) || undefined } };
  }

  /** `fixed`: what the page decides for itself, whatever was sent. */
  async add(fixed: (sent: { color?: string }) => Partial<Prisma.calendar_eventsUncheckedCreateInput> = () => ({})) {
    const { id, tenantId } = currentUser();
    const { body, data, color } = await this.read(null);
    const guests = (Array.isArray(body.attendees) ? body.attendees : []).filter((value) => /^\d{1,15}$/.test(text(value))).map((value) => Number(text(value)));
    const known = new Set((await context().db.users.findMany({ where: { id: { in: guests.map(BigInt) }, deleted_at: null, tenant_id: tenantId }, select: { id: true } })).map((person) => Number(person.id)));
    return context().db.calendar_events.create({ data: { ...data, ...color, ...fixed(color), tenant_id: tenantId, user_id: id, attendees: guests.filter((guest) => known.has(guest)), created_at: data.updated_at } });
  }
}
