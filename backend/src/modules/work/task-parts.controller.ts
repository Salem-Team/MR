import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { Prisma, task_comments, tasks } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { every, exists, nullable, oneOf, required, string, text, validForm } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { PublicFiles } from '../../common/public-files';
import { file, kinds, maxKilobytes, servedAs, storedAs, Upload } from '../../common/uploads';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { ClientRecords } from '../clients/records.service';
import { Projects } from './projects.service';
import { Tasks } from './tasks.service';

const { sql } = Prisma;
const [VIEW, EDIT, DELETE] = ['work.tasks.view', 'work.tasks.edit', 'work.tasks.delete'] as const;
const UPLOAD = [file, maxKilobytes(10_240), kinds('pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'gif', 'zip')];
const NO_CHAT = 'غير مصرح لك بعرض شات هذه المهمة.';
/** The task itself, or a part of it that hangs on another row. */
const own = <T extends { task_id: bigint }>(task: tasks, row: T | null): T => { if (row?.task_id !== task.id) throw new NotFound(row ? NOT_FOUND_MESSAGE : ''); return row; };

/** The files, messages, tags and order of a task, each changed from its page. */
@Controller('api/tasks/:id')
@Screen('signed-in')
export class TaskPartsController {
  constructor(
    private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly projects: Projects, private readonly tasks: Tasks, private readonly records: ClientRecords, private readonly notifications: NotificationsService, private readonly files: PublicFiles,
  ) {}

  private part = async (task: tasks, id: string) => own(task, await context().db.task_subtasks.findUnique({ where: { id: BigInt(id) } }));
  private send = async (row: { original_filename: string; file_path: string }, inline: boolean) => {
    if (!(await this.files.has(row.file_path))) throw new NotFound(NOT_FOUND_MESSAGE);
    const bytes = await this.files.read(row.file_path);
    return this.web.download(row.original_filename, servedAs(bytes), bytes, { inline });
  };

  // Files of the task

  @Post('attachments') @RequirePermission(EDIT)
  async upload(@Param('id') id: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    const sent = (await validForm({ file: required(...UPLOAD) })).file as Upload;
    const row = await this.records.transaction(async (work) => {
      const now = this.projects.now();
      const filename = storedAs(sent);
      const folder = `task-attachments/${task.id}`;
      work.undo!.push(() => this.files.remove(`${folder}/${filename}`));
      const added = await work.tx.task_attachments.create({ data: { task_id: task.id, filename, original_filename: sent.name, file_path: await this.files.keep(sent, folder, filename), file_size: BigInt(sent.size), mime_type: sent.mime, uploaded_by: currentUser().id, created_at: now, updated_at: now } });
      await this.tasks.log(work, task.id, 'attachment_added', sent.name);
      await this.tasks.logForClient(work, task, 'task_attachment_added', `تم إضافة مرفق: ${sent.name} للمهمة: ${task.name}`, ['TaskAttachment', added.id], sent.name);
      return added;
    });
    if (!web().wantsJson && !web().req.xhr) return this.web.back({ success: 'تم رفع الملف بنجاح' });
    const link = `${web().origin}/api/tasks/${task.id}/attachments/${row.id}`;
    return this.web.json({ message: 'تم التحميل بنجاح', attachment: {
      id: row.id, filename: row.filename, original_filename: row.original_filename, file_size: row.file_size, mime_type: row.mime_type, download_url: `${link}/download`, view_url: `${link}/view`, view_count: 0, is_completed: false,
    } }, 201);
  }
  private attachment = async (task: tasks, id: string) => own(task, await context().db.task_attachments.findUnique({ where: { id: BigInt(id) } }));
  @Delete('attachments/:attachment') @RequirePermission(EDIT)
  async remove(@Param('id') id: string, @Param('attachment') attachment: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    const row = await this.attachment(task, attachment);
    await this.records.transaction(async (work) => {
      await work.tx.task_attachments.deleteMany({ where: { id: row.id } });
      await this.tasks.log(work, task.id, 'attachment_deleted', row.original_filename);
      await this.tasks.logForClient(work, task, 'task_attachment_deleted', `تم حذف مرفق: ${row.original_filename} من المهمة: ${task.name}`, ['TaskAttachment', row.id], row.original_filename);
      work.after.push(() => this.files.remove(row.file_path));
    });
    return this.web.back({ success: 'تم حذف الملف بنجاح' });
  }
  /** Each look counts. */
  private async open(id: string, attachment: string, inline: boolean) {
    const row = await this.attachment(await this.tasks.open(id), attachment);
    if (await this.files.has(row.file_path)) await context().db.task_attachments.update({ where: { id: row.id }, data: { view_count: { increment: 1 }, updated_at: this.projects.now() } });
    return this.send(row, inline);
  }
  @Get('attachments/:attachment/download') @RequirePermission(VIEW)
  download(@Param('id') id: string, @Param('attachment') attachment: string, @Res() _res: Response) { return this.open(id, attachment, false); }
  @Get('attachments/:attachment/view') @RequirePermission(VIEW)
  view(@Param('id') id: string, @Param('attachment') attachment: string, @Res() _res: Response) { return this.open(id, attachment, true); }

  // Parts of the task, and their files

  @Put('subtasks/:subtask') @RequirePermission(EDIT)
  async changeSubtask(@Param('id') id: string, @Param('subtask') subtask: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    const row = await this.part(task, subtask);
    const project = await this.tasks.projectOf(task.project_id);
    const people = project ? this.projects.assignable(project).map((person) => String(person.id)) : [];
    const form = await validForm({ title: required(string(255)), assigned_to: nullable(every(exists('users', {}), oneOf(...people))), government_entity: nullable(string(255)), city: nullable(string(255)) });
    const title = text(form.title);
    const assignee = form.assigned_to === undefined ? row.assigned_to : idOf(form.assigned_to);
    await this.records.transaction(async (work) => {
      const words = Object.fromEntries(['government_entity', 'city'].filter((name) => form[name] !== undefined).map((name) => [name, text(form[name]) || null]));
      await work.tx.task_subtasks.update({ where: { id: row.id }, data: { title, assigned_to: assignee, ...words, updated_at: this.projects.now() } });
      await this.tasks.log(work, task.id, 'subtask_updated', title);
      await this.tasks.logForClient(work, task, 'task_subtask_updated', `تم تحديث مهمة فرعية: ${title} للمهمة: ${task.name}`, ['TaskSubtask', row.id], title);
    });
    if (assignee && assignee !== currentUser().id && assignee !== row.assigned_to) await this.notifications.send([assignee], { type: 'activity', title: 'تم تعيينك لمهمة فرعية', message: `${task.name} — ${title}`, path: `/work/tasks/${task.id}`, label: 'عرض المهمة' });
    return this.web.back({ success: 'تم تحديث المهمة الفرعية بنجاح' });
  }
  /** Laravel asks for both permissions here: one on the address and one inside. */
  @Delete('subtasks/:subtask') @RequirePermission(DELETE, EDIT)
  async removeSubtask(@Param('id') id: string, @Param('subtask') subtask: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    const row = await this.part(task, subtask);
    await this.records.transaction(async (work) => {
      const files = await work.tx.task_subtask_attachments.findMany({ where: { task_subtask_id: row.id }, select: { file_path: true } });
      await work.tx.task_subtasks.deleteMany({ where: { id: row.id } });
      await this.tasks.partsChanged(work, task, false);
      await this.tasks.log(work, task.id, 'subtask_deleted', row.title);
      await this.tasks.logForClient(work, task, 'task_subtask_deleted', `تم حذف مهمة فرعية: ${row.title} من المهمة: ${task.name}`, ['TaskSubtask', row.id], row.title);
      work.after.push(() => this.files.remove(...files.map((one) => one.file_path)));
    });
    return this.web.back({ success: 'تم حذف المهمة الفرعية بنجاح' });
  }
  @Post('subtasks/:subtask/attachments') @RequirePermission(EDIT)
  async uploadToSubtask(@Param('id') id: string, @Param('subtask') subtask: string, @Res() _res: Response) {
    const row = await this.part(await this.tasks.open(id), subtask);
    const sent = (await validForm({ file: required(...UPLOAD) })).file as Upload;
    await this.records.transaction(async (work) => {
      const now = this.projects.now();
      const filename = storedAs(sent);
      const folder = `task-subtask-attachments/${row.id}`;
      work.undo!.push(() => this.files.remove(`${folder}/${filename}`));
      await work.tx.task_subtask_attachments.create({ data: { task_subtask_id: row.id, filename, original_filename: sent.name, file_path: await this.files.keep(sent, folder, filename), file_size: BigInt(sent.size), mime_type: sent.mime, uploaded_by: currentUser().id, created_at: now, updated_at: now } });
    });
    return this.web.back({ success: 'تم رفع الملف بنجاح' });
  }
  private async subtaskFile(id: string, subtask: string, attachment: string) {
    const part = await this.part(await this.tasks.open(id), subtask);
    const row = await context().db.task_subtask_attachments.findUnique({ where: { id: BigInt(attachment) } });
    if (row?.task_subtask_id !== part.id) throw new NotFound(row ? NOT_FOUND_MESSAGE : '');
    return row;
  }
  @Delete('subtasks/:subtask/attachments/:attachment') @RequirePermission(EDIT)
  async removeFromSubtask(@Param('id') id: string, @Param('subtask') subtask: string, @Param('attachment') attachment: string, @Res() _res: Response) {
    const row = await this.subtaskFile(id, subtask, attachment);
    await context().db.task_subtask_attachments.deleteMany({ where: { id: row.id } });
    await this.files.remove(row.file_path);
    return this.web.back({ success: 'تم حذف الملف بنجاح' });
  }
  private async openSubtaskFile(id: string, subtask: string, attachment: string, inline: boolean) {
    const row = await this.subtaskFile(id, subtask, attachment);
    if (await this.files.has(row.file_path)) await context().db.task_subtask_attachments.update({ where: { id: row.id }, data: { view_count: { increment: 1 }, updated_at: this.projects.now() } });
    return this.send(row, inline);
  }
  @Get('subtasks/:subtask/attachments/:attachment/download') @RequirePermission(VIEW)
  downloadFromSubtask(@Param('id') id: string, @Param('subtask') subtask: string, @Param('attachment') attachment: string, @Res() _res: Response) { return this.openSubtaskFile(id, subtask, attachment, false); }
  @Get('subtasks/:subtask/attachments/:attachment/view') @RequirePermission(VIEW)
  viewOfSubtask(@Param('id') id: string, @Param('subtask') subtask: string, @Param('attachment') attachment: string, @Res() _res: Response) { return this.openSubtaskFile(id, subtask, attachment, true); }

  // Messages: writing one is in TaskActionsController

  private async message(id: string, comment: string, refusal: string): Promise<[tasks, task_comments]> {
    const task = await this.tasks.open(id);
    if (!(await this.tasks.seesChat(task))) throw new Refused(refusal);
    return [task, own(task, await context().db.task_comments.findUnique({ where: { id: BigInt(comment) } }))];
  }
  /** Whoever wrote it, or an administrator. */
  private async written(id: string, comment: string) {
    const found = await this.message(id, comment, 'غير مصرح لك بعرض أو المشاركة في شات هذه المهمة.');
    if (found[1].user_id !== currentUser().id && !currentUser().isAdmin) throw new Refused();
    return found;
  }
  @Put('comments/:comment') @RequirePermission(VIEW)
  async changeComment(@Param('id') id: string, @Param('comment') comment: string, @Res() _res: Response) {
    const [task, row] = await this.written(id, comment);
    const form = await validForm({ content: required(string()) });
    await this.records.transaction(async (work) => {
      await work.tx.task_comments.update({ where: { id: row.id }, data: { content: text(form.content), is_edited: true, updated_at: this.projects.now() } });
      await this.tasks.log(work, task.id, 'comment_updated', null, 'تم تعديل تعليق');
      await this.tasks.logForClient(work, task, 'task_comment_updated', `تم تعديل تعليق على المهمة: ${task.name}`, ['TaskComment', row.id], null);
    });
    return this.web.back({ success: 'تم تحديث التعليق بنجاح' });
  }
  @Delete('comments/:comment') @RequirePermission(VIEW)
  async removeComment(@Param('id') id: string, @Param('comment') comment: string, @Res() _res: Response) {
    const [task, row] = await this.written(id, comment);
    await this.records.transaction(async (work) => {
      const files = await work.tx.task_comment_attachments.findMany({ where: { task_comment_id: row.id }, select: { file_path: true } });
      await work.tx.task_comments.deleteMany({ where: { id: row.id } });
      await this.tasks.log(work, task.id, 'comment_deleted', null, 'تم حذف تعليق');
      await this.tasks.logForClient(work, task, 'task_comment_deleted', `تم حذف تعليق على المهمة: ${task.name}`, ['TaskComment', row.id], null);
      work.after.push(() => this.files.remove(...files.map((one) => one.file_path)));
    });
    return this.web.back({ success: 'تم حذف التعليق بنجاح' });
  }
  private async commentFile(id: string, comment: string, attachment: string, inline: boolean) {
    const [, message] = await this.message(id, comment, NO_CHAT);
    const row = await context().db.task_comment_attachments.findUnique({ where: { id: BigInt(attachment) } });
    if (row?.task_comment_id !== message.id) throw new NotFound(row ? NOT_FOUND_MESSAGE : '');
    return this.send(row, inline);
  }
  @Get('comments/:comment/attachments/:attachment/download') @RequirePermission(VIEW)
  downloadFromComment(@Param('id') id: string, @Param('comment') comment: string, @Param('attachment') attachment: string, @Res() _res: Response) { return this.commentFile(id, comment, attachment, false); }
  @Get('comments/:comment/attachments/:attachment/view') @RequirePermission(VIEW)
  viewOfComment(@Param('id') id: string, @Param('comment') comment: string, @Param('attachment') attachment: string, @Res() _res: Response) { return this.commentFile(id, comment, attachment, true); }

  // Tags, and what must be finished first

  @Post('tags') @RequirePermission(EDIT)
  async tag(@Param('id') id: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    const form = await validForm({ tag_id: required(exists('tags', this.owned())) });
    const now = this.projects.now();
    await context().db.task_tag.createMany({ data: [{ task_id: task.id, tag_id: idOf(form.tag_id)!, created_at: now, updated_at: now }], skipDuplicates: true });
    return this.web.back({ success: 'تم إضافة العلامة بنجاح' });
  }
  private owned = () => { const { tenantId } = currentUser(); return tenantId === null ? {} : { tenant_id: tenantId }; };
  @Delete('tags/:tag') @RequirePermission(EDIT)
  async untag(@Param('id') id: string, @Param('tag') tag: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    const row = await this.prisma.db.tags.findFirst({ where: { id: BigInt(tag) } });
    if (!row) throw new NotFound();
    await this.records.transaction(async (work) => {
      await work.tx.task_tag.deleteMany({ where: { task_id: task.id, tag_id: row.id } });
      await this.tasks.log(work, task.id, 'tag_detached', row.name);
    });
    return this.web.back({ success: 'تم إزالة العلامة بنجاح' });
  }
  @Post('dependencies') @RequirePermission(EDIT)
  async depend(@Param('id') id: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    const form = await validForm({ depends_on_task_id: required(exists('tasks', { ...this.owned(), deleted_at: null })) });
    const first = await this.tasks.open(text(form.depends_on_task_id));
    if (first.id === task.id) return this.web.backWithErrors({ error: ['لا يمكن أن تعتمد المهمة على نفسها.'] });
    const now = this.projects.now();
    const refusal = await this.records.transaction(async (work) => {
      // One at a time, or two links made together could close a circle.
      await work.tx.$executeRaw`select pg_advisory_xact_lock(hashtext('task_dependencies'))`;
      const [circle] = await work.tx.$queryRaw<unknown[]>(sql`with recursive before as (select ${first.id}::bigint as id union select d.depends_on_task_id from task_dependencies d join before b on d.task_id = b.id) select 1 from before where id = ${task.id}`);
      if (circle) return 'هذه التبعية تجعل المهام تعتمد على بعضها في دائرة.';
      const { count } = await work.tx.task_dependencies.createMany({ data: [{ task_id: task.id, depends_on_task_id: first.id, created_by: currentUser().id, tenant_id: task.tenant_id, created_at: now, updated_at: now }], skipDuplicates: true });
      if (!count) return 'هذه التبعية مضافة بالفعل.';
      await this.tasks.log(work, task.id, 'dependency_added', null, 'تم إضافة تبعية');
      return null;
    });
    return refusal ? this.web.backWithErrors({ error: [refusal] }) : this.web.back({ success: 'تم إضافة التبعية بنجاح' });
  }
  @Delete('dependencies/:dependency') @RequirePermission(EDIT)
  async release(@Param('id') id: string, @Param('dependency') dependency: string, @Res() _res: Response) {
    const task = await this.tasks.open(id);
    const row = own(task, await context().db.task_dependencies.findUnique({ where: { id: BigInt(dependency) } }));
    await this.records.transaction(async (work) => {
      await work.tx.task_dependencies.deleteMany({ where: { id: row.id } });
      await this.tasks.log(work, task.id, 'dependency_removed', null, 'تم إزالة التبعية');
    });
    return this.web.back({ success: 'تم إزالة التبعية بنجاح' });
  }
}
