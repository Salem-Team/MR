import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import type { permission_requests as Request, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { clockTime, date, laterThan, nullable, oneOf, parseDay, required, string, text, timeOfDay, validForm } from '../../common/fields';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { fromOn } from '../finance/paper-form';
import { asked, askedId } from '../inventory/lookups';
import { attachment, Attachments, endingOf } from './attachments.service';
import { timeText } from './employees.service';
import { fromToday, HrService, PENDING, Person, refuse } from './hr.service';

export const TYPES: Record<string, string> = {
  early_leave: 'إذن انصراف مبكر', late_arrival: 'إذن تأخير', work_from_home: 'العمل من المنزل', overtime: 'ساعات إضافية', meeting_permission: 'إذن اجتماع', training: 'تدريب', personal: 'شخصي', medical: 'طبي', other: 'أخرى',
};
const isImage = (file: string | null) => /\.(jpe?g|png|gif|webp|svg)$/i.test(file ?? '');

const FOLDER = 'hr/permission-requests';

/** Laravel keeps no company on these rows, so the person's own is asked. */
@Controller('hr/permission-requests')
@Screen('signed-in')
@RequirePermission('hr.permission_requests.view')
export class PermissionRequestsController {
  constructor(private readonly web: WebService, private readonly hr: HrService, private readonly attachments: Attachments) {}

  private seesAll = () => currentUser().can('hr.permission_requests.view_all') || currentUser().can('hr.permission_requests.approve');
  private own = (): Prisma.permission_requestsWhereInput => ({ deleted_at: null, users_permission_requests_user_idTousers: this.hr.company() });
  private row = ({ deleted_at: _, tenant_id: __, start_time: from, end_time: to, ...row }: Request, person: (id: bigint | null) => Person | null) =>
    ({ ...row, start_time: timeText(from), end_time: timeText(to), user: person(row.user_id), approver: this.named(person(row.approved_by)) });
  private named = (person: Person | null) => person && { id: person.id, name: person.name };

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const all = this.seesAll();
    const mine: Prisma.permission_requestsWhereInput = { ...this.own(), ...(all ? {} : { user_id: currentUser().id }) };
    const [person, from, to] = [askedId('user_id'), parseDay(asked('start_date')), parseDay(asked('end_date'))];
    const where: Prisma.permission_requestsWhereInput = {
      ...mine, ...(all && person !== null ? { user_id: person } : {}), ...(asked('status') ? { status: asked('status') } : {}), ...(asked('type') ? { type: asked('type') } : {}), ...(from ? { start_date: { gte: from } } : {}), ...(to ? { end_date: { lte: to } } : {}),
    };
    const { permission_requests: requests } = context().db;
    const total = await requests.count({ where });
    const perPage = asked('per_page') === '-1' ? Math.min(total || 1, 100) : perPageOf(req);
    const [rows, counts, employees] = await Promise.all([
      requests.findMany({ where, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], skip: (pageOf(req) - 1) * perPage, take: perPage }), requests.groupBy({ by: ['status'], where: mine, _count: true }), all ? this.hr.choices('active') : [],
    ]);
    const people = await this.hr.people(rows.flatMap((row) => [row.user_id, row.approved_by]));
    const count = (status: string) => counts.find((c) => c.status === status)?._count ?? 0;
    return this.web.page('HR/PermissionRequests/Index', {
      requests: paginate(req, rows.map((row) => this.row(row, people)), total, perPage), stats: { total: counts.reduce((sum, c) => sum + c._count, 0), pending: count(PENDING), approved: count('approved'), rejected: count('rejected') },
      requestTypes: TYPES, employees, filters: filtersOf(req, ['user_id', 'status', 'type', 'start_date', 'end_date']), canManageAll: all,
    });
  }

  @Get('create')
  create(@Res() _res: Response) { return this.web.page('HR/PermissionRequests/Create', { requestTypes: TYPES }); }

  private form = () => validForm((sent) => ({
      type: required(oneOf(...Object.keys(TYPES))), title: required(string(255)), description: required(string(1000)), start_date: nullable(date, fromToday(this.hr.today())), end_date: nullable(date, fromOn(sent, 'end_date', 'start_date')),
      start_time: nullable(clockTime()), end_time: nullable(clockTime(), laterThan(sent.start_time)), attachment: attachment(5120, 'pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'),
  }));
  private values = (body: Record<string, unknown>) => ({
    type: text(body.type), title: text(body.title), description: text(body.description), ...Object.fromEntries(['start_date', 'end_date'].filter((name) => body[name] !== undefined).map((name) => [name, parseDay(body[name])])),
    ...Object.fromEntries(['start_time', 'end_time'].filter((name) => body[name] !== undefined).map((name) => [name, timeOfDay(body[name])])), updated_at: this.hr.now(),
  });

  @Post()
  async store(@Res() _res: Response) {
    const body = await this.form();
    const values = this.values(body);
    await this.attachments.with(body.attachment, FOLDER, (path) => context().db.permission_requests.create({ data: { ...values, attachment: path ?? null, user_id: currentUser().id, tenant_id: currentUser().tenantId, status: PENDING, created_at: values.updated_at } }));
    return this.web.redirect('/hr/permission-requests', { success: 'تم تقديم طلب الإذن بنجاح' });
  }

  private async find(id: bigint): Promise<Request> {
    const row = await context().db.permission_requests.findFirst({ where: { ...this.own(), id } });
    if (!row) throw new NotFound();
    return row;
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(BigInt(id));
    if (!this.seesAll() && row.user_id !== currentUser().id) throw new Refused();
    const people = await this.hr.people([row.user_id, row.approved_by]);
    return this.web.page('HR/PermissionRequests/Show', { request: { ...this.row(row, people), type_label: TYPES[row.type] ?? row.type, attachment_url: row.attachment && `/storage/${row.attachment}`, is_image: isImage(row.attachment) }, canManage: this.seesAll() });
  }

  private isOpen = (row: Request) => row.user_id === currentUser().id && row.status === PENDING;

  @Get(':id/edit')
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(BigInt(id));
    if (!this.isOpen(row)) throw new Refused();
    const { user: _, approver: __, ...request } = this.row(row, () => null);
    return this.web.page('HR/PermissionRequests/Edit', { request, requestTypes: TYPES });
  }

  @Put(':id')
  update(@Res() _res: Response, @Param('id') id: string) { return this.save(BigInt(id)); }
  @Patch(':id')
  patch(@Res() _res: Response, @Param('id') id: string) { return this.save(BigInt(id)); }

  private async save(id: bigint) {
    const row = await this.find(id);
    const late = () => this.web.back({ error: 'لا يمكن تعديل هذا الطلب' });
    if (!this.isOpen(row)) return late();
    const body = await this.form();
    // Only while it waits: it may have been answered since the form was opened.
    const saved = await this.attachments.with(body.attachment, FOLDER, async (path) => {
      const { count } = await context().db.permission_requests.updateMany({ where: { id, status: PENDING }, data: { ...this.values(body), ...(path && { attachment: path }) } });
      return count;
    }, row.attachment);
    return saved ? this.web.redirect(`/hr/permission-requests/${id}`, { success: 'تم تحديث الطلب بنجاح' }) : late();
  }

  @Delete(':id')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(BigInt(id));
    if (!this.seesAll() && !this.isOpen(row)) return this.web.back({ error: 'لا يمكن حذف هذا الطلب' });
    await context().db.permission_requests.update({ where: { id: row.id }, data: { deleted_at: this.hr.now(), updated_at: this.hr.now() } });
    await this.attachments.remove(row.attachment);
    return this.web.redirect('/hr/permission-requests', { success: 'تم حذف الطلب بنجاح' });
  }

  @Post(':id/cancel')
  async cancel(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(BigInt(id));
    if (row.user_id !== currentUser().id) return this.web.back({ error: 'لا يمكنك إلغاء هذا الطلب' });
    const { count } = await context().db.permission_requests.updateMany({ where: { id: row.id, status: { in: [PENDING, 'approved'] } }, data: { status: 'cancelled', updated_at: this.hr.now() } });
    return this.web.back(count ? { success: 'تم إلغاء الطلب بنجاح' } : { error: 'لا يمكن إلغاء هذا الطلب' });
  }

  @Get(':id/download-attachment')
  async download(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(BigInt(id));
    if (!this.seesAll() && row.user_id !== currentUser().id) throw new Refused();
    return this.attachments.download(row.attachment, `permission_request_${row.id}_attachment.${endingOf(row.attachment)}`);
  }

  private async answer(id: bigint, status: 'approved' | 'rejected', refusal: string) {
    await this.find(id);
    const body = await validForm({ ...(status === 'rejected' ? { rejection_reason: nullable(string(500)) } : {}), admin_notes: nullable(string(500)) });
    const now = this.hr.now();
    // Only while it waits, so the second of two answers finds nothing to change.
    const { count } = await context().db.permission_requests.updateMany({ where: { id, status: PENDING }, data: {
      status, approved_by: currentUser().id, approved_at: now, admin_notes: text(body.admin_notes) || null, ...(status === 'rejected' ? { rejection_reason: text(body.rejection_reason) || null } : {}), updated_at: now,
    } });
    if (!count) refuse(refusal);
  }
  private approve = (id: bigint) => this.answer(id, 'approved', 'لا يمكن الموافقة على هذا الطلب');

  @Post('bulk-approve') @RequirePermission('hr.permission_requests.approve')
  async approveMany(@Res() _res: Response) {
    await validForm({ admin_notes: nullable(string(500)) });
    return this.hr.approveEach((id) => context().db.permission_requests.findFirst({ where: { ...this.own(), id } }), (row) => this.approve(row.id), { key: 'request_ids' });
  }

  @Post(':id/approve') @RequirePermission('hr.permission_requests.approve')
  approveOne(@Res() _res: Response, @Param('id') id: string) {
    return this.hr.told(async () => { await this.approve(BigInt(id)); return 'تمت الموافقة على الطلب بنجاح'; });
  }

  @Post(':id/reject') @RequirePermission('hr.permission_requests.approve')
  reject(@Res() _res: Response, @Param('id') id: string) {
    return this.hr.told(async () => { await this.answer(BigInt(id), 'rejected', 'لا يمكن رفض هذا الطلب'); return 'تم رفض الطلب بنجاح'; });
  }
}
