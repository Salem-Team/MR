import { readFile } from 'node:fs/promises';
import { isEmail } from 'class-validator';
import { Controller, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { job_applicants as Applicant, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { RateLimiter } from '../../auth/rate-limiter';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { between, dayBefore, every, exists, integer, nullable, oneOf, parseDay, plainForm, required, string, text, validForm } from '../../common/fields';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { PrivateFiles } from '../../common/public-files';
import { file, kinds, maxKilobytes, named, namedByKind, servedAs, Upload } from '../../common/uploads';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, TooManyRequests } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { asked, askedId } from '../inventory/lookups';
import { cvText, readCv, UnreadableCv } from './cv-parser';
import { endingOf } from './attachments.service';
import { HrLists } from './hr-lists.service';
import { HrService } from './hr.service';

const [VIEW, MANAGE] = ['hr.recruitment.view', 'hr.recruitment.manage'];
export const STAGES = ['new', 'screening', 'interview', 'offer', 'hired', 'rejected'];

const cv = (...endings: string[]) => every(file, kinds(...endings), named(...endings), maxKilobytes(5120));

/** Openings and the people who apply. */
@Controller('hr/recruitment')
@Screen('signed-in')
@RequirePermission(VIEW)
export class RecruitmentController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly lists: HrLists, private readonly files: PrivateFiles, private readonly limiter: RateLimiter) {}

  @Get('openings')
  async openings(@Res() _res: Response) { return this.web.page('HR/Recruitment/Openings', await this.lists.openings()); }

  private async form() {
    const own = { ...this.hr.company(), deleted_at: null };
    const body = await validForm({
      title: required(string(255)), department_id: nullable(integer, exists('departments', own)), designation_id: nullable(integer, exists('designations', own)), description: nullable(string(5000)), status: required(oneOf('open', 'closed')),
    });
    return {
      title: text(body.title), ...(body.department_id !== undefined && { department_id: idOf(body.department_id) }), ...(body.designation_id !== undefined && { designation_id: idOf(body.designation_id) }),
      ...(body.description !== undefined && { description: text(body.description) || null }), status: text(body.status), updated_at: this.hr.now(),
    };
  }

  @Post('openings') @RequirePermission(VIEW, MANAGE)
  async store(@Res() _res: Response) {
    const data = await this.form();
    await this.prisma.db.job_openings.create({ data: { ...data, created_at: data.updated_at } });
    return this.web.back({ success: 'تم إضافة الوظيفة المطلوبة' });
  }

  @Put('openings/:id') @RequirePermission(VIEW, MANAGE)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const opening = await this.prisma.db.job_openings.findFirst({ where: { id: BigInt(id) } });
    if (!opening) throw new NotFound();
    await this.prisma.db.job_openings.update({ where: { id: opening.id }, data: await this.form() });
    return this.web.back({ success: 'تم تحديث الوظيفة' });
  }

  /** The page learns that there is a CV, never where it is kept. */
  private async rows(rows: Applicant[]) {
    const openings = await this.prisma.db.job_openings.findMany({ where: { id: { in: rows.map((row) => row.job_opening_id) } }, select: { id: true, title: true } });
    return rows.map(({ cv_path: cv, ...row }) => ({ ...row, date_of_birth: row.date_of_birth && dayText(row.date_of_birth), has_cv: Boolean(cv), opening: openings.find((one) => one.id === row.job_opening_id) ?? null }));
  }

  @Get('applicants')
  async applicants(@Res() _res: Response) {
    const { req } = web();
    const perPage = perPageOf(req);
    const like = { contains: asked('search'), mode: 'insensitive' as const };
    const opening = askedId('job_opening_id');
    const where: Prisma.job_applicantsWhereInput = { ...(asked('search') && { OR: [{ name: like }, { phone: like }] }), ...(opening && { job_opening_id: opening }), ...(asked('status') && { status: asked('status') }) };
    const { job_applicants: applicants, job_openings: openings } = this.prisma.db;
    const [total, rows, choices] = await Promise.all([
      applicants.count({ where }), applicants.findMany({ where, orderBy: { id: 'desc' }, skip: (pageOf(req) - 1) * perPage, take: perPage }), openings.findMany({ orderBy: { id: 'desc' }, select: { id: true, title: true, status: true } }),
    ]);
    return this.web.page('HR/Recruitment/Applicants', { applicants: paginate(req, await this.rows(rows), total, perPage), openings: choices, filters: filtersOf(req, ['search', 'job_opening_id', 'status']), can: { manage: currentUser().can(MANAGE) } });
  }

  @Post('applicants') @RequirePermission(VIEW, MANAGE)
  async add(@Res() _res: Response) {
    const body = await validForm({
      phone: required(string(20)), date_of_birth: required(dayBefore(this.hr.now())), experience_years: required(integer, between(0, 60)), marital_status: required(oneOf('single', 'married', 'divorced', 'widowed')), gender: required(oneOf('male', 'female')),
      job_opening_id: required(integer, exists('job_openings', { ...this.hr.company(), status: 'open' })), name: required(string(255)), email: nullable((value, label) => (isEmail(value, { require_tld: false }) ? null : `صيغة ${label} غير صحيحة.`), string(255)),
      notes: nullable(string(2000)), cv: nullable(cv('pdf', 'doc', 'docx')),
    });
    const now = this.hr.now();
    const path = body.cv instanceof Upload ? await this.files.keep(body.cv, 'recruitment/cv', namedByKind(body.cv)) : null;
    try {
      await this.prisma.db.job_applicants.create({ data: {
        job_opening_id: BigInt(text(body.job_opening_id)), name: text(body.name), phone: text(body.phone), email: text(body.email) || null, date_of_birth: parseDay(body.date_of_birth), experience_years: Number(body.experience_years), marital_status: text(body.marital_status), gender: text(body.gender),
        notes: text(body.notes) || null, cv_path: path, created_at: now, updated_at: now,
      } });
    } catch (error) { await this.files.remove(path); throw error; }
    return this.web.back({ success: 'تم إضافة المتقدم' });
  }

  /** Reads a CV to fill the form in. It is neither kept nor written to any log. */
  @Post('applicants/parse-cv') @RequirePermission(VIEW, MANAGE)
  async read(@Res() _res: Response) {
    if (this.limiter.hit(`parse-cv:${context().company?.slug ?? ''}:${currentUser().id}`, 30) < 0) throw new TooManyRequests(30);
    const body = await plainForm({ cv: required(cv('pdf', 'docx')) });
    const sent = body.cv as Upload;
    try { return await this.web.json({ fields: readCv(await cvText(await readFile(sent.path), sent.extension), this.hr.now()) }); } catch (error) {
      if (error instanceof UnreadableCv) return this.web.json({ message: error.message }, 422);
      throw error;
    }
  }

  @Get('applicants/:id/cv')
  async cv(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    if (!row.cv_path || !(await this.files.has(row.cv_path))) throw new NotFound(NOT_FOUND_MESSAGE);
    const bytes = await this.files.read(row.cv_path);
    return this.web.download(`cv-${row.id}.${endingOf(row.cv_path)}`, servedAs(bytes), bytes);
  }

  private async find(id: string): Promise<Applicant> {
    const row = await this.prisma.db.job_applicants.findFirst({ where: { id: BigInt(id) } });
    if (!row) throw new NotFound();
    return row;
  }

  @Get('applicants/:id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    const logs = await this.prisma.db.job_applicant_status_logs.findMany({ where: { applicant_id: row.id }, orderBy: { id: 'desc' } });
    const person = await this.hr.people(logs.map((log) => log.user_id));
    return this.web.page('HR/Recruitment/ApplicantShow', {
      applicant: { ...(await this.rows([row]))[0], status_logs: logs.map((log) => { const user = person(log.user_id); return { ...log, user: user && { id: user.id, name: user.name } }; }) },
      can: { manage: currentUser().can(MANAGE), hire: currentUser().can('hr.employees.create') },
    });
  }

  @Put('applicants/:id/status') @RequirePermission(VIEW, MANAGE)
  async move(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    const body = await validForm({ status: required(oneOf(...STAGES)), note: nullable(string(2000)) });
    const now = this.hr.now();
    const status = text(body.status);
    if (status !== row.status) await this.hr.transaction(async (tx) => {
      await this.prisma.within(tx).job_applicant_status_logs.create({ data: { applicant_id: row.id, from: row.status, to: status, note: text(body.note) || null, user_id: currentUser().id, created_at: now } });
      await tx.job_applicants.update({ where: { id: row.id }, data: { status, updated_at: now } });
    });
    return this.web.back({ success: 'تم تحديث حالة المتقدم' });
  }
}
