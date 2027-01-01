import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { Prisma, qr_codes } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { Exports, PDF_FAILED } from '../../common/exports.service';
import { both, Check, every, integer, matches, nullable, oneOf, parseTime, required, Rule, say, string, text, validForm } from '../../common/fields';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { html } from '../../common/html';
import { PublicFiles } from '../../common/public-files';
import { file, kinds, maxKilobytes, plainDrawing, randomName, Upload } from '../../common/uploads';
import { secondText } from '../../common/dates';
import { Screen } from '../../web/screen';
import { escape } from '../../web/shell';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { CalendarService } from '../calendar/calendar.service';
import { EventForms } from '../calendar/event-forms.service';
import { all, ClientScope, Sql } from '../clients/client-scope';
import { fileUrl } from '../clients/documents';
import { asked, contains, DAY, day, minutes, onDays } from '../inventory/lookups';
import { contentOf } from './content';
import { QrImages, scanUrl } from './qr-images.service';

const { sql, raw } = Prisma;
const HOME = '/qr';
const [VIEW, CREATE, EDIT, DELETE] = ['qr.view', 'qr.create', 'qr.edit', 'qr.delete'] as const;
const TYPES: Record<string, string> = { text: 'نص', url: 'رابط', wifi: 'واي فاي', phone: 'هاتف', sms: 'رسالة نصية', whatsapp: 'واتساب', skype: 'سكايب', upi: 'UPI', email: 'بريد إلكتروني', vcard: 'بطاقة اتصال', location: 'موقع جغرافي' };
/** The table refuses the type "location", which Laravel's form offers and then fails on. */
const SAVED = Object.keys(TYPES).filter((type) => type !== 'location');
const STATUSES: Record<string, [label: string, color: string]> = { active: ['نشط', 'green'], inactive: ['غير نشط', 'gray'], expired: ['منتهي', 'red'] };
const AWAY = ['url', 'phone', 'whatsapp', 'email', 'sms'];
const NEEDED = { title: 'عنوان رمز QR مطلوب', content: 'محتوى رمز QR مطلوب', type: 'نوع رمز QR مطلوب' };
const color = (which: string, example: string) => nullable(every(string(), say(`لون ${which} يجب أن يكون بتنسيق HEX صحيح (مثال: ${example})`, matches(/^#[A-Fa-f0-9]{6}$/))));
/** Laravel measures the length of what is not a number. */
const measure = (value: unknown) => (Number.isNaN(Number(text(value))) ? text(value).length : Number(text(value)));
const number = (what: string, min: number, max: number, few: string, many: string) => nullable(every(say(`${what} يجب أن يكون رقم`, integer), (value) => (measure(value) < min ? few : measure(value) > max ? many : null)));
const words = (what: string, most: number) => required(both(string(), say(`${what} يجب أن لا يتجاوز ${most} حرف`, string(most))));
const FORM = {
  title: words('عنوان رمز QR', 255), content: words('محتوى رمز QR', 2000), type: required(say('نوع رمز QR غير صالح', oneOf(...SAVED))), status: nullable(say('حالة رمز QR غير صالحة', oneOf(...Object.keys(STATUSES)))),
  size: number('حجم رمز QR', 100, 1000, 'حجم رمز QR يجب أن يكون على الأقل 100 بكسل', 'حجم رمز QR يجب أن لا يتجاوز 1000 بكسل'), margin: number('الهامش', 0, 100, 'الهامش يجب أن يكون أكبر من أو يساوي صفر', 'الهامش يجب أن لا يتجاوز 100'),
  background_color: color('الخلفية', '#FFFFFF'), foreground_color: color('المقدمة', '#000000'), notes: nullable(string(1000)),
};
const COLUMNS: [title: string, width: number][] = [['العنوان', 16], ['النوع', 10], ['الحالة', 10], ['المسح', 8], ['تاريخ الإنشاء', 12], ['المحتوى', 24], ['رابط المسح', 20]];
const PAPER = 'table { table-layout: fixed } td { overflow-wrap: break-word }';
const DRAWN = ['content', 'type', 'size', 'margin', 'background_color', 'foreground_color', 'logo_size'] as const;
const date: Check = say('تاريخ انتهاء الصلاحية غير صالح', (value) => (parseTime(value) ? null : 'x'));

/** The codes of the user's company, known by whoever made each. */
@Controller('qr')
@Screen('signed-in')
@RequirePermission(VIEW)
export class QrController {
  constructor(private readonly web: WebService, private readonly scope: ClientScope, private readonly images: QrImages, private readonly files: PublicFiles, private readonly forms: EventForms, private readonly calendar: CalendarService, private readonly exports: Exports) {}
  private now = () => this.calendar.now();
  private own = (): Sql => all(sql`q.deleted_at is null`, sql`exists (select 1 from users u where u.id = q.user_id and ${this.scope.own('u')})`);

  private expired = ({ status, expires_at }: qr_codes) => status === 'expired' || Boolean(expires_at && expires_at < this.now());
  private shown(code: qr_codes) {
    return {
      id: code.id, title: code.title, content: code.content, type: code.type, typeLabel: TYPES[code.type] ?? code.type, status: code.status, statusLabel: STATUSES[code.status]?.[0] ?? code.status, statusColor: STATUSES[code.status]?.[1] ?? 'gray', scans: code.scans_count,
      createdAt: day(code.created_at), lastScanned: day(code.last_scanned_at), daysAgo: code.last_scanned_at && Math.trunc((this.now().getTime() - code.last_scanned_at.getTime()) / DAY),
      qrImagePath: code.qr_image_path, qrImageUrl: code.qr_image_path && fileUrl(code.qr_image_path), scanUrl: scanUrl(code.id), isExpired: this.expired(code),
    };
  }
  private look = (code: qr_codes) => ({ logoPath: code.logo_path, logoSize: code.logo_size, size: code.size, margin: code.margin, backgroundColor: code.background_color, foregroundColor: code.foreground_color, expiresAt: day(code.expires_at), notes: code.notes });

  private chosen(): Sql {
    const search = asked('search');
    return all(this.own(), ...['type', 'status'].filter((name) => asked(name) && asked(name) !== 'all').map((name) => sql`q.${raw(name)} = ${asked(name)}`), ...(search ? [contains(search, 'q.title', 'q.content', 'q.notes')] : []));
  }
  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const own = this.own();
    const where = all(this.chosen(), ...onDays('q.created_at', asked('date_from'), asked('date_to')));
    const perPage = perPageOf(req);
    const [codes, [count], [stats]] = await Promise.all([
      context().db.$queryRaw<qr_codes[]>`select q.* from qr_codes q where ${where} order by q.created_at desc, q.id desc limit ${perPage} offset ${(pageOf(req) - 1) * perPage}`,
      context().db.$queryRaw<{ n: bigint }[]>`select count(*) n from qr_codes q where ${where}`,
      context().db.$queryRaw<object[]>`select count(*) as total, count(*) filter (where status = 'active') as active, count(*) filter (where status = 'inactive') as inactive, coalesce(sum(scans_count), 0)::bigint as "totalScans", count(distinct type) as "uniqueTypes" from qr_codes q where ${own}`,
    ]);
    return this.web.page('QR/Index', { qrCodes: paginate(req, (await Promise.all(codes.map(this.images.whole))).map((code) => this.shown(code)), Number(count!.n), perPage), stats, filters: filtersOf(req, ['search', 'type', 'status', 'date_from', 'date_to']) });
  }

  @Get('create') @RequirePermission(VIEW, CREATE)
  create(@Res() _res: Response) { return this.web.page('QR/Create', {}); }

  @Get('statistics')
  async statistics(@Res() _res: Response) {
    const own = this.own();
    const { db } = context();
    const [[all], types] = await Promise.all([
      db.$queryRaw<object[]>`select count(*) as total, count(*) filter (where status = 'active') as active, count(*) filter (where status = 'inactive') as inactive, count(*) filter (where status = 'expired' or expires_at < ${this.now()}) as expired, coalesce(sum(scans_count), 0)::bigint as "totalScans" from qr_codes q where ${own}`,
      db.$queryRaw<{ type: string; count: bigint; scans: bigint }[]>`select type, count(*) as count, sum(scans_count)::bigint as scans from qr_codes q where ${own} group by type order by type`,
    ]);
    return this.web.page('QR/Statistics', { statistics: { ...all, byType: types.length ? Object.fromEntries(types.map(({ type, count, scans }) => [type, { count, scans }])) : [] } });
  }

  /** Nulls keep what a column that must have a value holds. */
  private async form(more: Record<string, Rule>) {
    const body = await validForm({ ...FORM, ...more }, NEEDED);
    const kept = Object.fromEntries(['title', 'content', 'type', 'status', 'background_color', 'foreground_color'].filter((name) => text(body[name])).map((name) => [name, text(body[name])]));
    const numbers = Object.fromEntries(['size', 'margin', 'logo_size'].filter((name) => text(body[name])).map((name) => [name, Number(text(body[name]))]));
    return { ...kept, ...numbers, ...(body.notes !== undefined && { notes: text(body.notes) || null }), ...(body.expires_at !== undefined && { expires_at: parseTime(body.expires_at) }), ...(body.logo instanceof Upload && { logo: body.logo }), updated_at: this.now() } as Partial<qr_codes> & { logo?: Upload };
  }
  @Post() @RequirePermission(VIEW, CREATE)
  async store(@Res() _res: Response) {
    const today = this.now().setUTCHours(0, 0, 0, 0);
    const later: Check = say('تاريخ انتهاء الصلاحية يجب أن يكون بعد اليوم', (value) => ((parseTime(value)?.getTime() ?? 0) > today ? null : 'x'));
    const { logo, ...data } = await this.form({ expires_at: nullable(every(date, later)), logo_size: number('حجم الشعار', 10, 100, 'حجم الشعار يجب أن يكون على الأقل 10%', 'حجم الشعار يجب أن لا يتجاوز 100%'), logo: nullable(every(say('الشعار يجب أن يكون ملف', file), say('الشعار يجب أن يكون من نوع: PNG, JPG, JPEG, SVG', kinds('png', 'jpg', 'jpeg', 'svg')), say('حجم الشعار يجب أن لا يتجاوز 1 ميجابايت', maxKilobytes(1024)), plainDrawing)) });
    const path = logo && (await this.files.keep(logo, 'qr-logos', `${randomName(40)}.${logo.kind}`));
    let code: qr_codes;
    try { code = await context().db.qr_codes.create({ data: { ...(data as qr_codes), ...(path && { logo_path: path }), user_id: currentUser().id, created_at: data.updated_at } }); } catch (error) { await this.files.remove(path); throw error; }
    await this.images.refresh(code);
    return this.web.redirect(HOME, { success: 'تم إنشاء رمز QR بنجاح' });
  }

  private async find(id: string): Promise<qr_codes> {
    const [code] = await context().db.$queryRaw<qr_codes[]>`select q.* from qr_codes q where q.id = ${BigInt(id)} and ${this.own()}`;
    if (!code) throw new NotFound();
    return code;
  }
  @Get('export') @RequirePermission(VIEW, 'qr.export')
  async export(@Res() _res: Response) {
    const codes = (await context().db.$queryRaw<qr_codes[]>`select q.* from qr_codes q where ${this.chosen()} order by q.created_at desc, q.id desc`).map((code) => this.shown(code));
    const at = secondText(this.now());
    const bytes = await this.exports.print('تقرير رموز QR', html`<h1>تقرير رموز QR</h1><p>عدد السجلات: ${codes.length} - وقت التصدير: ${at.slice(0, 16)}</p>
<table><thead><tr>${COLUMNS.map(([title, width]) => html`<th style="width: ${width}%">${title}</th>`)}</tr></thead><tbody>${codes.length
      ? codes.map((code) => html`<tr><td>${code.title}</td><td>${code.typeLabel}</td><td>${code.statusLabel}</td><td class="num">${code.scans ?? 0}</td><td class="num">${code.createdAt ?? '-'}</td><td>${code.content}</td><td>${code.scanUrl}</td></tr>`)
      : html`<tr><td colspan="7">لا توجد بيانات للتصدير</td></tr>`}</tbody></table>`, PAPER, true);
    return bytes ? this.exports.send(`qr-codes-report-${at.replace(/[-:]/g, '').replace(' ', '-')}`, 'pdf', bytes) : this.web.back({ error: PDF_FAILED });
  }
  @Get(':id/download')
  async download(@Param('id') id: string, @Res() _res: Response) {
    const code = await this.find(id);
    const picture = code.qr_image_path && (await this.files.read(code.qr_image_path));
    return picture ? this.web.download(await this.exports.named(`qr-code-${code.id}`, 'png'), 'image/png', picture) : this.web.backWithErrors({ qr: ['صورة رمز QR غير متوفرة'] });
  }
  @Get(':id')
  async show(@Param('id') id: string, @Res() _res: Response) {
    const code = await this.images.whole(await this.find(id));
    const { db } = context();
    const [user, users, clients] = await Promise.all([
      db.users.findUnique({ where: { id: code.user_id }, select: { id: true, name: true } }),
      db.$queryRaw`select u.id, u.name, u.email, u.role from users u where u.deleted_at is null and ${this.scope.own('u')} and u.status = 'active' and u.role in ('superadmin', 'admin', 'staff', 'employee') order by u.name, u.id`,
      db.$queryRaw`select clients.id, clients.name, clients.email, clients.company, clients.sort_order from clients where ${await this.scope.base()} and clients.status = 'active' order by clients.sort_order, clients.id`,
    ]);
    return this.web.page('QR/Show', { qrCode: { ...this.shown(code), ...this.look(code), lastScanned: minutes(code.last_scanned_at), updatedAt: minutes(code.updated_at), user }, users, clients });
  }
  @Get(':id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Param('id') id: string, @Res() _res: Response) {
    const code = await this.images.whole(await this.find(id));
    const { typeLabel: _t, statusLabel: _s, statusColor: _c, daysAgo: _d, isExpired: _e, ...shown } = this.shown(code);
    return this.web.page('QR/Edit', { qrCode: { ...shown, ...this.look(code) } });
  }
  @Put(':id') @RequirePermission(VIEW, EDIT)
  async update(@Param('id') id: string, @Res() _res: Response) {
    const code = await this.find(id);
    const data = await this.form({ expires_at: nullable(date) });
    const saved = await context().db.qr_codes.update({ where: { id: code.id }, data });
    if (DRAWN.some((name) => saved[name] !== code[name])) await this.images.refresh(saved);
    return this.web.redirect(`${HOME}/${code.id}/edit`, { success: 'تم تحديث رمز QR بنجاح' });
  }

  private async drop(code: qr_codes) {
    await context().db.qr_codes.update({ where: { id: code.id }, data: { deleted_at: this.now(), updated_at: this.now() } });
    await this.files.remove(code.logo_path, code.qr_image_path);
  }
  @Delete(':id') @RequirePermission(VIEW, DELETE)
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    await this.drop(await this.find(id));
    return this.web.redirect(HOME, { success: 'تم حذف رمز QR بنجاح' });
  }
  @Post('cleanup') @RequirePermission(VIEW, DELETE)
  async cleanup(@Res() _res: Response) {
    const codes = await context().db.$queryRaw<qr_codes[]>`select q.* from qr_codes q where ${this.own()} order by q.id`;
    let dropped = 0;
    for (const code of codes) if (!code.qr_image_path || !(await this.files.has(code.qr_image_path))) { await this.drop(code); dropped++; }
    return this.web.redirect(HOME, { success: dropped ? `تم حذف ${dropped} رمز QR بدون صور بنجاح` : 'جميع رموز QR لديها صور صالحة' });
  }
  @Post(':id/toggle-status') @RequirePermission(VIEW, EDIT)
  async toggle(@Param('id') id: string, @Res() _res: Response) {
    const { status, id: found } = await this.find(id);
    const next = status === 'active' ? 'inactive' : 'active';
    await context().db.qr_codes.update({ where: { id: found }, data: { status: next, updated_at: this.now() } });
    return this.web.back({ success: next === 'active' ? 'تم تفعيل رمز QR بنجاح' : 'تم تعطيل رمز QR بنجاح' });
  }
  @Post(':id/meeting') @RequirePermission(VIEW, EDIT)
  async meeting(@Param('id') id: string, @Res() _res: Response) {
    const code = await this.find(id);
    await this.forms.add(({ color }) => ({ type: 'meeting', color: color ?? '#997B1B' }));
    return this.web.redirect(`${HOME}/${code.id}`, { success: 'تم إنشاء الاجتماع بنجاح وتم إرسال الإشعارات للمشاركين.' });
  }
}

/** resources/views/qr/scan-landing.blade.php */
const landing = (title: string, body: string, hint = '') => `<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>${escape(title)}</title>
    <style>
        :root { color-scheme: light dark; }
        body {
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            margin: 0;
            padding: 1rem;
            background: #f3f4f6;
            color: #111827;
        }
        @media (prefers-color-scheme: dark) {
            body { background: #111827; color: #f9fafb; }
            .card { background: #1f2937; box-shadow: 0 4px 24px rgba(0,0,0,.35); }
            pre { background: #374151; color: #e5e7eb; }
            .hint { color: #9ca3af; }
        }
        .card {
            background: #fff;
            border-radius: 14px;
            padding: 1.25rem 1rem;
            max-width: 36rem;
            margin: 1.5rem auto;
            box-shadow: 0 6px 28px rgba(0,0,0,.08);
        }
        h1 {
            font-size: 1.15rem;
            font-weight: 600;
            margin: 0 0 0.75rem;
            line-height: 1.4;
        }
        .hint {
            font-size: 0.875rem;
            color: #6b7280;
            margin-bottom: 0.75rem;
            line-height: 1.5;
        }
        pre {
            white-space: pre-wrap;
            word-break: break-word;
            background: #f0f2f5;
            padding: 1rem;
            border-radius: 10px;
            font-size: 0.875rem;
            line-height: 1.55;
            margin: 0;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
    </style>
</head>
<body>
    <div class="card">
        ${hint && `            <div class="hint">${escape(hint)}</div>\n        `}        <h1>${escape(title)}</h1>
        <pre>${escape(body)}</pre>
    </div>
</body>
</html>
`;

/** Where a phone lands after scanning. Anyone may open it. */
@Controller('qr')
@Screen('public')
export class QrScanController {
  constructor(private readonly web: WebService, private readonly calendar: CalendarService) {}
  private answer(message: string, status: number, title: string, body: string) { return web().expectsJson ? this.web.json({ success: false, message }, status) : this.web.file('text/html; charset=utf-8', landing(title, body), status); }

  @Get(':id/scan')
  async scan(@Param('id') id: string, @Res() _res: Response) {
    const { db } = context();
    const now = this.calendar.now();
    const code = await db.qr_codes.findFirst({ where: { id: BigInt(id), deleted_at: null } });
    if (!code) throw new NotFound();
    if (code.status !== 'active' || (code.expires_at && code.expires_at < now)) return this.answer('رمز QR غير نشط أو منتهي الصلاحية', 404, 'غير متاح', 'رمز QR غير نشط أو منتهي الصلاحية.');
    await db.qr_codes.update({ where: { id: code.id }, data: { scans_count: { increment: 1 }, last_scanned_at: now, updated_at: now } });
    let content: string;
    try { content = contentOf(code.type, code.content); } catch { return this.answer('محتوى الرمز غير صالح', 422, 'تعذر الفتح', 'تعذر قراءة محتوى هذا الرمز. يُرجى مراجعة الإعدادات من لوحة التحكم.'); }
    if (AWAY.includes(code.type)) return this.web.redirect(content);
    if (web().expectsJson) return this.web.json({ success: true, type: code.type, content, message: 'تم مسح رمز QR بنجاح' });
    const [title, hint] = code.type === 'wifi' ? ['شبكة Wi‑Fi', 'انسخ السلسلة أدناه أو استخدم جهازًا يدعم رموز شبكة Wi‑Fi.'] : code.type === 'vcard' ? ['بطاقة اتصال', 'يمكن نسخ بيانات بطاقة الاتصال أو حفظها لدى جهات الاتصال.'] : [code.title, ''];
    return this.web.file('text/html; charset=utf-8', landing(title, content, hint));
  }
}
