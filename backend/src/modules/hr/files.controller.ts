import { randomUUID } from 'node:crypto';
import { basename } from 'node:path';
import { Controller, Delete, Get, Param, Post, Res } from '@nestjs/common';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { between, every, integer, nullable, oneOf, required, string, text, validForm } from '../../common/fields';
import { round, sum } from '../../common/numbers';
import { PublicFiles } from '../../common/public-files';
import { file, typeOf, Upload } from '../../common/uploads';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { Attachments } from './attachments.service';

const PAPERS = ['pdf', 'jpg', 'jpeg', 'png'];
/** What each kind of file may be, the most it may weigh, and where it lies. */
const KINDS: Record<string, { endings: string[]; kilobytes: number; folder: string }> = {
  leave_attachments: { endings: [...PAPERS, 'doc', 'docx'], kilobytes: 5120, folder: 'hr/leaves' }, certificates: { endings: PAPERS, kilobytes: 10_240, folder: 'hr/certificates' },
  permission_attachments: { endings: [...PAPERS, 'doc', 'docx'], kilobytes: 5120, folder: 'hr/permission-requests' }, profile_documents: { endings: PAPERS, kilobytes: 2048, folder: 'hr/profiles' },
};
const kind = () => required(string(), oneOf(...Object.keys(KINDS)));
/** The folders of HR's own files. Laravel opens any file of the disk to whoever sees the employees. */
const OURS = /^(hr\/(leaves|certificates|permission-requests|profiles)|(short-)?leave-attachments|salary-advance-attachments)\/[^/\\\0]+$/;
const urlOf = (path: string) => `${web().origin}/storage/${path}`;

@Controller('hr/files')
@Screen('signed-in')
@RequirePermission(OWN_RULE)
export class HrFilesController {
  constructor(private readonly web: WebService, private readonly files: PublicFiles, private readonly attachments: Attachments) {}

  @Post('upload')
  async upload(@Res() _res: Response) {
    const body = await validForm({ file: required(file), context: kind(), custom_name: nullable(string(100)) });
    const sent = body.file as Upload;
    const { endings, kilobytes, folder } = KINDS[text(body.context)]!;
    if (body.context === 'certificates' && !currentUser().can('hr.employees.edit')) return this.web.json({ error: 'Insufficient permissions to upload files' }, 403);
    const ending = sent.extension.toLowerCase();
    const wrong = !endings.includes(ending) ? `File type '${ending}' not allowed for ${text(body.context)}. Allowed types: ${endings.join(', ')}`
      : sent.size > kilobytes * 1024 ? `File size exceeds maximum allowed size of ${kilobytes}KB` : sent.kind !== ending.replace('jpeg', 'jpg') ? 'File MIME type does not match extension' : null;
    if (wrong) return this.web.json({ error: wrong }, 422);
    const name = body.custom_name ? `${text(body.custom_name).replace(/[^a-zA-Z0-9_-]/g, '_')}_${Math.floor(Date.now() / 1000)}` : randomUUID();
    const path = await this.files.keep(sent, folder, `${name}.${ending}`);
    return this.web.json({ message: 'File uploaded successfully', file: { success: true, path, filename: basename(path), original_name: sent.name, size: sent.size, mime_type: sent.mime, url: urlOf(path) } });
  }

  @Get('statistics') @RequirePermission('hr.employees.view')
  async statistics(@Res() _res: Response) {
    const counted = await Promise.all(Object.entries(KINDS).map(async ([name, { folder }]) => {
      const facts = await Promise.all((await this.files.inside(folder)).map(this.files.facts));
      const size = sum(facts.map((one) => one.size));
      return [name, { file_count: facts.length, total_size: size, total_size_mb: round(size / 1024 / 1024) }] as const;
    }));
    return this.web.json({ success: true, statistics: Object.fromEntries(counted) });
  }

  /** Removes old files that no record shows any more. Laravel removes the others too, and the records are left without their papers. */
  @Post('cleanup') @RequirePermission('hr.employees.delete', 'hr.employees.view')
  async cleanUp(@Res() _res: Response) {
    const body = await validForm({ context: kind(), days_old: nullable(every(integer, between(1, 365))) });
    const before = Date.now() / 1000 - (Number(text(body.days_old)) || 30) * 86_400;
    const paths = await this.files.inside(KINDS[text(body.context)]!.folder);
    const used = new Set((await this.records(paths)).map((row) => row.path));
    let count = 0;
    for (const path of paths) if (!used.has(path) && (await this.files.facts(path)).changed < before) { await this.files.remove(path); count++; }
    return this.web.json({ message: `Cleanup completed. ${count} files deleted.`, deleted_count: count });
  }

  /** Every record that shows one of these files, deleted ones too, with the person and the company it belongs to. */
  private records = (paths: string[]) => context().db.$queryRaw<{ path: string; user_id: bigint; tenant_id: bigint | null }[]>`select r.path, r.user_id, u.tenant_id from (
      select attachment as path, user_id from leaves union all select attachment, user_id from permission_requests union all select certificate_path, user_id from appreciations
      union all select attachment, user_id from short_leave_requests union all select attachment, user_id from salary_advance_requests) r join users u on u.id = r.user_id where r.path = any(${paths})`;

  /** A file of HR that is there and is not another company's. */
  private async find(parts: string | string[], missing: string) {
    const path = [parts].flat().join('/');
    if (!OURS.test(path) || !(await this.files.has(path))) throw new NotFound(missing);
    const records = await this.records([path]);
    const { tenantId } = currentUser();
    if (tenantId !== null && records.some((row) => row.tenant_id !== tenantId)) throw new NotFound(missing);
    return { path, mine: records.some((row) => row.user_id === currentUser().id) };
  }

  @Get('download/*path')
  async download(@Res() _res: Response, @Param('path') parts: string[]) {
    const { path, mine } = await this.find(parts, 'File not found or access denied');
    if (!mine && !currentUser().can('hr.employees.view')) throw new Refused('Access denied');
    return this.attachments.download(path, basename(path));
  }

  @Get('info/*path')
  async info(@Res() _res: Response, @Param('path') parts: string[]) {
    const found = await this.find(parts, '').catch((error: unknown) => { if (error instanceof NotFound) return null; throw error; });
    if (!found?.mine && !currentUser().can('hr.employees.view')) return this.web.json({ error: 'Access denied' }, 403);
    if (!found) return this.web.json({ error: 'File not found' }, 404);
    const { size, changed } = await this.files.facts(found.path);
    return this.web.json({ success: true, file: { path: found.path, url: urlOf(found.path), size, last_modified: changed, mime_type: typeOf((await this.files.read(found.path)).subarray(0, 65_536)), exists: true } });
  }

  @Delete('*path') @RequirePermission('hr.employees.delete')
  async destroy(@Res() _res: Response, @Param('path') parts: string[]) {
    const found = await this.find(parts, '').catch((error: unknown) => { if (error instanceof NotFound) return null; throw error; });
    if (!found) return this.web.json({ error: 'Failed to delete file' }, 500);
    await this.files.remove(found.path);
    return this.web.json({ message: 'File deleted successfully' });
  }
}
