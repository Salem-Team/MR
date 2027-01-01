import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import type { Prisma, short_leave_requests as Request } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { between, clockTime, date, every, formBody, integer, laterThan, nullable, oneOf, parseDay, required, string, text, timeOfDay, validForm } from '../../common/fields';
import { filtersOf, pageOf, paginate } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { asked, askedId } from '../inventory/lookups';
import { attachment, Attachments } from './attachments.service';
import { fromToday, HrService, Person, refusalIn, refuse, REJECTED } from './hr.service';

const HOME = '/hr/short-leave-requests';
const WAITS_HR = 'pending_hr_review';
const WAITS_ADMIN = 'pending_admin_review';
const FOLDER = 'short-leave-attachments';
const MODEL = 'App\\Models\\ShortLeaveRequest';
const clock = (time: Date | null) => time && time.toISOString().slice(11, 16);
type Level = 'hr' | 'admin';

/** HR answers first, then the management. Laravel keeps no company on these rows, so the person's own is asked. */
@Controller('hr/short-leave-requests')
@Screen('signed-in')
@RequirePermission('hr.short_leave.view')
export class ShortLeavesController {
  constructor(private readonly web: WebService, private readonly hr: HrService, private readonly attachments: Attachments) {}

  private approves = () => currentUser().can('hr.short_leave.approve');
  private seesAll = () => this.approves() || currentUser().can('hr.short_leave.view_all');
  private own = (): Prisma.short_leave_requestsWhereInput => ({ deleted_at: null, users_short_leave_requests_user_idTousers: this.hr.company() });
  private row = ({ deleted_at: _, tenant_id: __, start_time: from, end_time: to, ...row }: Request, person: (id: bigint | null) => Person | null) => {
    const named = (id: bigint | null) => { const found = person(id); return found && { id: found.id, name: found.name }; };
    return { ...row, start_time: clock(from), end_time: clock(to), user: person(row.user_id), hr_reviewer: named(row.hr_reviewed_by), admin_reviewer: named(row.admin_reviewed_by) };
  };
  private people = (rows: Request[]) => this.hr.people(rows.flatMap((row) => [row.user_id, row.hr_reviewed_by, row.admin_reviewed_by]));

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const all = this.seesAll();
    const [person, from, to] = [askedId('user_id'), parseDay(asked('date_from')), parseDay(asked('date_to'))];
    const like = { contains: asked('search'), mode: 'insensitive' as const };
    const where: Prisma.short_leave_requestsWhereInput = {
      ...this.own(), ...(asked('status') ? { status: asked('status') } : {}), ...(!all ? { user_id: currentUser().id } : person !== null ? { user_id: person } : {}), ...(from || to ? { date: { ...(from && { gte: from }), ...(to && { lte: to }) } } : {}),
      ...(asked('search') ? { OR: [{ reason: like }, { users_short_leave_requests_user_idTousers: { name: like, deleted_at: null } }] } : {}),
    };
    const { short_leave_requests: requests } = context().db;
    const [total, rows, employees] = await Promise.all([requests.count({ where }), requests.findMany({ where, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], skip: (pageOf(req) - 1) * 15, take: 15 }), all ? this.hr.choices('active') : []]);
    const people = await this.people(rows);
    return this.web.page('HR/ShortLeaveRequests/Index', {
      requests: paginate(req, rows.map((row) => this.row(row, people)), total, 15), filters: filtersOf(req, ['status', 'user_id', 'date_from', 'date_to', 'search']), canApprove: this.approves(), canViewAll: all, employees,
    });
  }

  private async waiting(status: string) {
    const rows = await context().db.short_leave_requests.findMany({ where: { ...this.own(), status }, orderBy: [{ created_at: 'asc' }, { id: 'asc' }] });
    const people = await this.people(rows);
    return this.web.json(rows.map((row) => this.row(row, people)));
  }
  @Get('pending/hr-review') @RequirePermission('hr.short_leave.approve')
  waitingForHr(@Res() _res: Response) { return this.waiting(WAITS_HR); }
  @Get('pending/admin-review') @RequirePermission('hr.short_leave.approve')
  waitingForAdmin(@Res() _res: Response) { return this.waiting(WAITS_ADMIN); }

  @Get('create')
  create(@Res() _res: Response) { return this.web.page('HR/ShortLeaveRequests/Create', {}); }

  private async form() {
    // The list on the form may send the whole choice in place of its value.
    const chosen = (value: unknown) => text(value !== null && typeof value === 'object' ? (value as { value?: unknown }).value : value).trim();
    const type = chosen(formBody().type);
    const body = await validForm((sent) => ({
      date: required(date, fromToday(this.hr.today(), (label) => `قيمة ${label} ليست تاريخًا صحيحًا.`)), type: required((_, label) => oneOf('half_day', 'early_leave', 'late_arrival', 'other')(type, label)), start_time: nullable(clockTime()), end_time: nullable(every(clockTime(), laterThan(sent.start_time))),
      duration_minutes: nullable(every(integer, between(1, 480))), reason: required(string(1000)), attachment: attachment(2048, 'pdf', 'jpg', 'jpeg', 'png'),
    }));
    return { file: body.attachment, values: {
      date: parseDay(body.date)!, type, reason: text(body.reason), ...Object.fromEntries(['start_time', 'end_time'].filter((name) => body[name] !== undefined).map((name) => [name, timeOfDay(body[name])])),
      ...(body.duration_minutes !== undefined && { duration_minutes: Number(text(body.duration_minutes)) || null }), updated_at: this.hr.now(),
    } };
  }

  @Post()
  async store(@Res() _res: Response) {
    const { file, values } = await this.form();
    await this.attachments.with(file, FOLDER, (path) => context().db.short_leave_requests.create({ data: { ...values, attachment: path ?? null, user_id: currentUser().id, tenant_id: currentUser().tenantId, created_at: values.updated_at } }));
    return this.web.redirect(HOME, { success: 'Short leave request submitted successfully. It will be reviewed by HR.' });
  }

  private async find(id: bigint): Promise<Request> {
    const row = await context().db.short_leave_requests.findFirst({ where: { ...this.own(), id } });
    if (!row) throw new NotFound();
    return row;
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(BigInt(id));
    if (!this.seesAll() && row.user_id !== currentUser().id) throw new Refused();
    return this.web.page('HR/ShortLeaveRequests/Show', { request: this.row(row, await this.people([row])), canApprove: this.approves() });
  }

  /** The caller's own, while nobody has answered it. */
  private async open(id: string): Promise<Request> {
    const row = await this.find(BigInt(id));
    if (row.user_id !== currentUser().id || row.status !== WAITS_HR) throw new Refused();
    return row;
  }

  @Get(':id/edit')
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const { user: _, hr_reviewer: __, admin_reviewer: ___, ...request } = this.row(await this.open(id), () => null);
    return this.web.page('HR/ShortLeaveRequests/Edit', { request });
  }

  @Put(':id')
  update(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }
  @Patch(':id')
  patch(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }

  private async save(id: string) {
    const row = await this.open(id);
    const { file, values } = await this.form();
    await this.attachments.with(file, FOLDER, async (path) => {
      const { count } = await context().db.short_leave_requests.updateMany({ where: { id: row.id, status: WAITS_HR }, data: { ...values, ...(path && { attachment: path }) } });
      if (!count) throw new Refused();
    }, row.attachment);
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'Short leave request updated successfully.' });
  }

  @Delete(':id')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.open(id);
    const { count } = await context().db.short_leave_requests.updateMany({ where: { id: row.id, status: WAITS_HR }, data: { deleted_at: this.hr.now(), updated_at: this.hr.now() } });
    if (!count) throw new Refused();
    await this.attachments.remove(row.attachment);
    return this.web.redirect(HOME, { success: 'Short leave request deleted successfully.' });
  }

  /** The status after the answer. Each answer is also kept as a row of its own. */
  private async answer(id: bigint, level: Level, action: 'approved' | 'rejected'): Promise<string> {
    const row = await this.find(id);
    const late = `Request cannot be ${action} at this stage.`;
    const waiting = level === 'hr' ? WAITS_HR : WAITS_ADMIN;
    if (row.status !== waiting) return refuse(late);
    const body = await validForm({ ...(action === 'rejected' ? { reason: required(string(1000)) } : {}), notes: nullable(string(1000)) });
    const [notes, reason, now, by] = [text(body.notes) || null, action === 'rejected' ? text(body.reason) : null, this.hr.now(), currentUser().id];
    const status = action === 'rejected' ? action : level === 'hr' ? WAITS_ADMIN : 'approved';
    await this.hr.transaction(async (tx) => {
      const { count } = await tx.short_leave_requests.updateMany({ where: { id, status: waiting }, data: {
        status, ...(level === 'hr' ? { hr_reviewed_by: by, hr_reviewed_at: now, hr_notes: notes } : { admin_reviewed_by: by, admin_reviewed_at: now, admin_notes: notes }), ...(reason === null ? {} : { rejection_reason: reason }), updated_at: now,
      } });
      if (!count) refuse(late);
      await tx.request_approvals.create({ data: { approvable_type: MODEL, approvable_id: id, approval_level: level, action, approved_by: by, notes, rejection_reason: reason, approved_at: now, created_at: now, updated_at: now } });
    });
    return status;
  }

  @Post('bulk-approve') @RequirePermission('hr.short_leave.approve')
  approveMany(@Res() _res: Response) {
    return this.hr.answerEach((id) => context().db.short_leave_requests.findFirst({ where: { ...this.own(), id } }), (row) => this.answer(row.id, row.status === WAITS_HR ? 'hr' : 'admin', 'approved'));
  }

  @Post('bulk-reject') @RequirePermission('hr.short_leave.approve')
  rejectMany(@Res() _res: Response) {
    // The list names the reason as the other lists do.
    const { req } = web();
    req.body = { ...(req.body as object), reason: formBody().rejection_reason };
    return this.hr.answerEach((id) => context().db.short_leave_requests.findFirst({ where: { ...this.own(), id } }), (row) => this.answer(row.id, row.status === WAITS_HR ? 'hr' : 'admin', 'rejected'), REJECTED);
  }

  private async told(id: string, level: Level, action: 'approved' | 'rejected', message: string) {
    try { return await this.web.json({ message, status: await this.answer(BigInt(id), level, action) }); } catch (error) {
      const refusal = refusalIn(error);
      if (refusal === null) throw error;
      return this.web.json({ error: refusal }, 400);
    }
  }

  @Post(':id/approve-hr') @RequirePermission('hr.short_leave.approve')
  approveHr(@Res() _res: Response, @Param('id') id: string) { return this.told(id, 'hr', 'approved', 'Request approved by HR. Forwarded to Admin for final approval.'); }

  @Post(':id/reject-hr') @RequirePermission('hr.short_leave.approve')
  rejectHr(@Res() _res: Response, @Param('id') id: string) { return this.told(id, 'hr', 'rejected', 'Request rejected by HR.'); }

  @Post(':id/approve-admin') @RequirePermission('hr.short_leave.approve')
  approveAdmin(@Res() _res: Response, @Param('id') id: string) { return this.told(id, 'admin', 'approved', 'Request approved by Admin. Employee will be notified.'); }

  @Post(':id/reject-admin') @RequirePermission('hr.short_leave.approve')
  rejectAdmin(@Res() _res: Response, @Param('id') id: string) { return this.told(id, 'admin', 'rejected', 'Request rejected by Admin.'); }
}
