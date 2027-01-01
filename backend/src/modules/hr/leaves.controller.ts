import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import type { leaves as Leave, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { date, exists, integer, nullable, parseDay, required, sometimes, string, text, validForm } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { collected, filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { fromOn, mustBeAllowed } from '../finance/paper-form';
import { asked, askedId } from '../inventory/lookups';
import { attachment, Attachments } from './attachments.service';
import { HrService, managerMayAct, OWN_REQUEST, PENDING, refuse } from './hr.service';
import { Asked, daysBetween, LeavesService } from './leaves.service';

const PROOF = 'يجب إرفاق إثبات مرضي (روشتة أو تقرير طبي) مع هذا النوع من الإجازات';
const CHANGE_WAITS = 'يوجد طلب تعديل لهذه الإجازة بانتظار الاعتماد';
const byName: Prisma.leave_typesOrderByWithRelationInput[] = [{ name_ar: 'asc' }, { name: 'asc' }];
/** Laravel keeps everyone's own requests and those of the people who report to them under one name. */
export const ownOrTeam = (userId: bigint) => ({ OR: [{ user_id: userId }, { users_leaves_user_idTousers: { manager_id: userId, deleted_at: null } }] });

const FOLDER = 'leave-attachments';
const proof = attachment(5120, 'pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png');

@Controller('hr/leaves')
@Screen('signed-in')
@RequirePermission('hr.leaves.view')
export class LeavesController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly leaves: LeavesService, private readonly notifications: NotificationsService, private readonly attachments: Attachments) {}

  private seesAll = () => currentUser().can('hr.leaves.view_all');
  private path = (id: bigint) => `/hr/leaves/${id}`;

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    const all = this.seesAll();
    const [from, to, since, until] = ['start_date', 'end_date', 'date_from', 'date_to'].map((name) => parseDay(asked(name)));
    const mine: Prisma.leavesWhereInput = all ? {} : ownOrTeam(user.id);
    const [person, type] = [askedId('user_id'), askedId('leave_type_id')];
    const where: Prisma.leavesWhereInput = { AND: [
      mine, asked('status') ? { status: asked('status') } : {}, type === null ? {} : { leave_type_id: type }, person !== null && (all || user.hasRole('hr_manager')) ? { user_id: person } : {},
      from ? { start_date: { gte: from } } : {}, to ? { end_date: { lte: to } } : {}, since && until ? { start_date: { lte: until }, end_date: { gte: since } } : {},
    ] };
    const { leaves, leave_types: types } = this.prisma.db;
    const total = await leaves.count({ where });
    const perPage = asked('per_page') === '-1' ? Math.min(total || 1, 100) : perPageOf(req);
    const [rows, counts, leaveTypes, employees] = await Promise.all([
      leaves.findMany({ where, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], skip: (pageOf(req) - 1) * perPage, take: perPage }), leaves.groupBy({ by: ['status'], where: mine, _count: true }),
      types.findMany({ where: { is_active: true }, orderBy: byName, select: { id: true, name: true, name_ar: true } }), all ? this.hr.choices('active') : [],
    ]);
    const count = (status: string) => counts.find((c) => c.status === status)?._count ?? 0;
    return this.web.page('HR/Leaves/Index', {
      leaves: collected(paginate(req, await this.leaves.rows(rows), total, perPage)), leaveTypes, employees, filters: filtersOf(req, ['status', 'leave_type_id', 'user_id', 'start_date', 'end_date', 'date_from', 'date_to']),
      stats: { total: counts.reduce((sum, c) => sum + c._count, 0), approved: count('approved'), pending: count(PENDING), rejected: count('rejected') },
      canManageAll: all, can: { create: user.can('hr.leaves.create'), edit: user.can('hr.leaves.edit'), delete: user.can('hr.leaves.delete') },
    });
  }

  /** Whose leave it is: the caller's own, or anyone's for those who see all leaves. */
  private async requester(id: bigint | null) {
    const user = currentUser();
    const other = id !== null && id !== user.id;
    if (other && !this.seesAll()) throw new Refused();
    const person = await this.hr.owner(other ? id : user.id);
    if (!person) throw new NotFound(NOT_FOUND_MESSAGE);
    return person;
  }

  private types = () => this.prisma.db.leave_types.findMany({ where: { is_active: true }, orderBy: byName, select: { id: true, name: true, name_ar: true, is_paid: true, color: true, requires_attachment: true } });

  @Get('create')
  async create(@Res() _res: Response) {
    mustBeAllowed('hr.leaves.create');
    // Opened from a missed day: the person and the day come from the attendance row itself.
    const id = askedId('attendance');
    const absence = id === null ? null : await this.prisma.db.attendances.findFirst({ where: { id } });
    if (id !== null && !absence) throw new NotFound(NOT_FOUND_MESSAGE);
    const person = await this.requester(absence?.user_id ?? null);
    const [leaveTypes, balances] = await Promise.all([
      this.types(), context().db.leave_balances.findMany({ where: { user_id: person.id, year: this.hr.now().getUTCFullYear() }, orderBy: { leave_type_id: 'asc' }, include: { leave_types: { select: { id: true, name: true, name_ar: true } } } }),
    ]);
    return this.web.page('HR/Leaves/Create', {
      employee: person.id === currentUser().id ? null : { id: person.id, name: person.name }, date: absence && dayText(absence.date), leaveTypes, leaveBalance: balances.map(({ leave_types: type, ...row }) => ({ ...row, leave_type: type })),
    });
  }

  @Post()
  async store(@Res() _res: Response) {
    mustBeAllowed('hr.leaves.create');
    const body = await validForm((sent) => ({ leave_type_id: required(exists('leave_types', this.hr.company())), start_date: required(date), end_date: required(date, fromOn(sent, 'end_date', 'start_date')), user_id: nullable(integer), reason: nullable(string(1000)), attachment: proof }));
    const { id: userId } = await this.requester(idOf(body.user_id) || null);
    const type = await this.leaves.type(idOf(body.leave_type_id)!);
    if (type.requires_attachment && !body.attachment) throw new ValidationError({ attachment: [PROOF] });
    const [start, end] = [parseDay(body.start_date)!, parseDay(body.end_date)!];
    const leave: Asked = { user_id: userId, leave_type_id: type.id, start_date: start, end_date: end, total_days: daysBetween(start, end), replaces_leave_id: null };
    const stop = (field: string, problems: string[]) => { if (problems.length) throw new ValidationError({ [field]: problems }); };
    stop('dates', await this.leaves.dateProblems(leave));
    stop('leave_type', this.leaves.typeProblems(type, leave.total_days));
    stop('balance', (await this.leaves.hasBalance(leave)) ? [] : [LeavesService.NO_BALANCE]);
    const now = this.hr.now();
    const saved = await this.attachments.with(body.attachment, FOLDER, (path) => this.prisma.db.leaves.create({ data: { ...leave, reason: text(body.reason) || null, attachment: path ?? null, status: PENDING, is_paid: type.is_paid, created_at: now, updated_at: now } }));
    await this.tellNext(saved);
    return this.web.redirect('/hr/leaves', { success: 'Leave request submitted successfully' });
  }

  private tellNext = (leave: Leave) => this.hr.tellNext(leave, 'hr.leaves.approve', 'طلب إجازة جديد', (name) => `طلب إجازة من ${name} بانتظار اعتمادك`, this.path(leave.id));

  @Post('bulk-approve')
  approveMany(@Res() _res: Response) {
    return this.hr.approveEach((id) => this.prisma.db.leaves.findFirst({ where: { id } }), async (leave) => {
      if (managerMayAct(leave, await this.hr.owner(leave.user_id))) return this.passOn(leave.id);
      mustBeAllowed('hr.leaves.approve');
      return this.approve(leave.id);
    });
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const leave = await this.leaves.find(id);
    const user = currentUser();
    const all = this.seesAll();
    if (!all && leave.user_id !== user.id && (await this.hr.owner(leave.user_id))?.manager_id !== user.id) throw new Refused();
    const [row] = await this.leaves.rows([leave]);
    return this.web.page('HR/Leaves/Show', {
      leave: row, canManage: all, canModify: this.leaves.mayChange(leave) && row!.pending_change_id === null && (all || leave.user_id === user.id), canManagerApprove: row!.can_manager_approve, canHrApprove: row!.can_hr_approve,
    });
  }

  private mustBeOwn(leave: Leave) { if (!this.hr.managesPeople() && leave.user_id !== currentUser().id) throw new Refused(); }

  @Get(':id/edit')
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const leave = await this.leaves.find(id);
    this.mustBeOwn(leave);
    if (!this.leaves.mayChange(leave)) return this.web.redirect(this.path(leave.id), { error: 'This leave request cannot be modified' });
    const change = await this.leaves.pendingChange(leave);
    if (change) return this.web.redirect(this.path(change.id), { error: CHANGE_WAITS });
    const { deleted_at: _, cancelled_at: __, ...row } = leave;
    return this.web.page('HR/Leaves/Edit', { leave: { ...row, start_date: dayText(leave.start_date), end_date: dayText(leave.end_date) }, leaveTypes: await this.types() });
  }

  @Put(':id')
  update(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }

  @Patch(':id')
  patch(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }

  private async save(id: string) {
    const leave = await this.leaves.find(id);
    mustBeAllowed('hr.leaves.edit');
    this.mustBeOwn(leave);
    if (!this.leaves.mayChange(leave)) refuse('This leave request cannot be modified');
    const body = await validForm((sent) => ({
      leave_type_id: sometimes(exists('leave_types', this.hr.company())), start_date: sometimes(date), end_date: sometimes(date, fromOn(sent, 'end_date', 'start_date')), ...(sent.reason === undefined ? {} : { reason: nullable(string(1000)) }), attachment: proof,
    }));
    const type = await this.leaves.type(idOf(body.leave_type_id) ?? leave.leave_type_id);
    if (type.requires_attachment && !leave.attachment && !body.attachment) throw new ValidationError({ attachment: [PROOF] });
    const [start, end] = [parseDay(body.start_date) ?? leave.start_date, parseDay(body.end_date) ?? leave.end_date];
    const values = { leave_type_id: type.id, start_date: start, end_date: end, total_days: daysBetween(start, end), ...(body.reason === undefined ? {} : { reason: text(body.reason) || null }) };
    const moved = type.id !== leave.leave_type_id || dayText(start) !== dayText(leave.start_date) || dayText(end) !== dayText(leave.end_date);
    // Another period or type for an approved leave is a new request. The approved one stands until that is approved.
    if (moved && leave.status === 'approved') return this.attachments.with(body.attachment, FOLDER, (path) => this.askChange(leave, { ...values, ...(path && { attachment: path }) }, type));
    if (moved) { const problems = await this.leaves.changeProblems({ ...leave, ...values }, type); if (problems.length) refuse(problems.join('، ')); }
    // The other side of a change may still show the old file.
    const shared = leave.attachment && (await context().db.leaves.count({ where: { attachment: leave.attachment } })) > 1;
    await this.attachments.with(body.attachment, FOLDER, (path) => this.prisma.db.leaves.update({ where: { id: leave.id }, data: {
      ...values, ...(path && { attachment: path }), ...(type.id === leave.leave_type_id ? {} : { is_paid: type.is_paid }), updated_at: this.hr.now(),
      // A waiting request that changed goes back to the direct manager.
      ...(leave.status === PENDING ? { manager_approved_by: null, manager_approved_at: null } : {}),
    } }), shared ? null : leave.attachment);
    return this.web.redirect(this.path(leave.id), { success: 'Leave request updated successfully' });
  }

  private async askChange(leave: Leave, values: Pick<Leave, 'leave_type_id' | 'start_date' | 'end_date' | 'total_days'> & { reason?: string | null; attachment?: string }, type: Awaited<ReturnType<LeavesService['type']>>) {
    const now = this.hr.now();
    const answer = await this.hr.transaction(async (tx) => {
      await this.hr.hold(tx, 'leaves', leave.id);
      if (await this.leaves.pendingChange(leave, tx)) return CHANGE_WAITS;
      const data = { tenant_id: leave.tenant_id, user_id: leave.user_id, reason: leave.reason, attachment: leave.attachment, ...values, is_paid: type.is_paid, replaces_leave_id: leave.id };
      const problems = await this.leaves.changeProblems(data, type, tx);
      return problems.length ? problems.join('، ') : tx.leaves.create({ data: { ...data, status: PENDING, created_at: now, updated_at: now } });
    });
    if (typeof answer === 'string') return refuse(answer);
    await this.tellNext(answer);
    return this.web.redirect(this.path(answer.id), { success: 'أُرسل التعديل للاعتماد، والإجازة الأصلية سارية حتى الموافقة' });
  }

  @Delete(':id')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const leave = await this.leaves.find(id);
    const user = currentUser();
    if (leave.user_id !== user.id && !user.isSuperAdmin) mustBeAllowed('hr.leaves.delete');
    const now = this.hr.now();
    const gone = await this.hr.transaction(async (tx) => {
      await this.hr.hold(tx, 'leaves', leave.id);
      const held = await this.leaves.find(leave.id, tx);
      if (held.status === 'approved' && !this.leaves.isAhead(held)) return false;
      if (held.status === 'approved') await this.leaves.giveBack(tx, held);
      await this.leaves.dropChange(tx, held);
      await tx.leaves.update({ where: { id: held.id }, data: { deleted_at: now, updated_at: now } });
      return true;
    });
    return gone ? this.web.redirect('/hr/leaves', { success: 'Leave request deleted successfully' }) : this.web.back({ error: 'لا يمكن حذف طلب إجازة موافق عليه ومنتهٍ' });
  }

  @Post(':id/cancel') @RequirePermission('hr.leaves.edit')
  async cancel(@Res() _res: Response, @Param('id') id: string) {
    const { id: leaveId } = await this.leaves.find(id);
    await this.hr.transaction(async (tx) => {
      await this.hr.hold(tx, 'leaves', leaveId);
      const leave = await this.leaves.find(leaveId, tx);
      if (!this.leaves.mayChange(leave)) refuse('This leave request cannot be cancelled');
      await this.leaves.cancel(tx, leave);
    });
    return this.web.back({ success: 'Leave request cancelled successfully' });
  }

  // ---- The direct manager's answer ----

  private async mustBeManager(id: bigint) {
    const leave = await this.leaves.find(id);
    if (!managerMayAct(leave, await this.hr.owner(leave.user_id))) throw new Refused();
    return leave;
  }

  private async passOn(id: bigint) {
    await this.mustBeManager(id);
    const now = this.hr.now();
    await this.tellNext(await this.prisma.db.leaves.update({ where: { id }, data: { manager_approved_by: currentUser().id, manager_approved_at: now, updated_at: now } }));
  }

  @Post(':id/manager-approve')
  async managerApprove(@Res() _res: Response, @Param('id') id: string) {
    await this.passOn(BigInt(id));
    return this.web.back({ success: 'تمت موافقة المدير وأُرسل الطلب للموارد البشرية' });
  }

  @Post(':id/manager-reject')
  async managerReject(@Res() _res: Response, @Param('id') id: string) {
    await this.leaves.find(id);
    const { rejection_reason: reason } = await validForm({ rejection_reason: nullable(string(500)) });
    const leave = await this.mustBeManager(BigInt(id));
    const now = this.hr.now();
    await this.prisma.db.leaves.update({ where: { id: leave.id }, data: { status: 'rejected', approved_by: currentUser().id, approved_at: now, rejection_reason: text(reason) || null, updated_at: now } });
    if (await this.hr.owner(leave.user_id)) await this.notifications.send([leave.user_id], { type: 'warning', title: 'تم رفض طلب الإجازة', message: 'رفض مديرك المباشر طلب الإجازة', path: this.path(leave.id), label: 'عرض' });
    return this.web.back({ success: 'تم رفض الطلب' });
  }

  // ---- HR's answer ----

  private async tell(leave: Leave, type: 'success' | 'warning', [own, ownText]: [string, string], [title, words]: [string, string]) {
    const person = await this.hr.owner(leave.user_id);
    const link = { type, path: this.path(leave.id), label: 'عرض الطلب' };
    if (person) await this.notifications.send([person.id], { ...link, title: own, message: ownText });
    // Only those who approve leaves: a colleague's reasons are not everyone's to read.
    await this.notifications.sendToHolders('hr.leaves.approve', { ...link, title, message: `${person?.name ?? 'موظف'}${words}` }, null);
  }

  private async approve(id: bigint) {
    if ((await this.leaves.find(id)).user_id === currentUser().id) throw new Refused(OWN_REQUEST);
    const { admin_notes: notes } = await validForm({ admin_notes: nullable(string(1000)) });
    const leave = await this.leaves.approve(id, text(notes) || null);
    const period = `من ${dayText(leave.start_date)} إلى ${dayText(leave.end_date)}`;
    await this.tell(leave, 'success', ['تمت الموافقة على طلب الإجازة', `تمت الموافقة على طلب إجازتك ${period}`], ['تمت الموافقة على طلب إجازة', ` – ${period}`]);
  }

  @Post(':id/approve') @RequirePermission('hr.leaves.approve')
  async approveOne(@Res() _res: Response, @Param('id') id: string) {
    await this.approve(BigInt(id));
    return this.web.back({ success: 'Leave request approved successfully' });
  }

  @Post(':id/reject') @RequirePermission('hr.leaves.approve')
  async reject(@Res() _res: Response, @Param('id') id: string) {
    const { id: leaveId, user_id: owner } = await this.leaves.find(id);
    if (owner === currentUser().id) throw new Refused(OWN_REQUEST);
    const body = await validForm({ rejection_reason: nullable(string(1000)), admin_notes: nullable(string(1000)) });
    const reason = text(body.rejection_reason) || null;
    const now = this.hr.now();
    const leave = await this.hr.transaction(async (tx) => {
      await this.leaves.held(tx, leaveId, 'Only pending leaves can be rejected');
      return tx.leaves.update({ where: { id: leaveId }, data: { status: 'rejected', approved_by: currentUser().id, approved_at: now, rejection_reason: reason, admin_notes: text(body.admin_notes) || null, updated_at: now } });
    });
    await this.tell(leave, 'warning', ['تم رفض طلب الإجازة', `تم رفض طلب إجازتك. ${reason ?? ''}`], ['تم رفض طلب إجازة', reason ? ` – ${reason}` : '']);
    return this.web.back({ success: 'Leave request rejected' });
  }
}
