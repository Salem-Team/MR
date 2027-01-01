import { Inject, Injectable } from '@nestjs/common';
import { project_attachments } from '@prisma/client';
import { Check } from '../../common/fields';
import { context, currentUser } from '../../common/context';
import { PrivateFiles, PublicFiles } from '../../common/public-files';
import { file, kinds, maxKilobytes, storedAs, Upload } from '../../common/uploads';
import { ENV, Env } from '../../config/env';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { NotFound } from '../../web/web-errors';
import type { Work } from '../clients/records.service';

const KINDS = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'doc', 'docx', 'xls', 'xlsx'];
/** What may be added to a project. */
export const PROJECT_UPLOAD: Check[] = [file, maxKilobytes(10_240), kinds(...KINDS)];

/** The files of projects. Old ones may lie in the public folder; each row says where. */
@Injectable()
export class ProjectAttachments {
  constructor(private readonly open: PublicFiles, private readonly closed: PrivateFiles, @Inject(ENV) private readonly env: Env) {}

  private on = (disk: string | null) => ((disk || 'public') === 'public' ? this.open : this.closed);

  /** Stores them with their rows. When the work fails, none stays. */
  async keep(work: Work, projectId: bigint, files: Upload[], now: Date, designType: string | null = null) {
    const { attachmentsDisk: disk } = this.env;
    for (const sent of files) {
      const filename = storedAs(sent);
      const path = `project-attachments/${projectId}/${filename}`;
      (work.undo ??= []).push(() => this.on(disk).remove(path));
      await this.on(disk).keep(sent, `project-attachments/${projectId}`, filename);
      await work.tx.project_attachments.create({ data: {
        project_id: projectId, design_type: designType, filename, original_filename: sent.name, file_path: path, disk, file_size: BigInt(sent.size), mime_type: sent.mime, uploaded_by: currentUser().id, created_at: now, updated_at: now,
      } });
    }
  }
  async find(projectId: bigint, id: string): Promise<project_attachments> {
    const row = await context().db.project_attachments.findFirst({ where: { id: BigInt(id) } });
    if (!row) throw new NotFound();
    if (row.project_id !== projectId) throw new NotFound(NOT_FOUND_MESSAGE);
    return row;
  }
  async read(row: project_attachments): Promise<Buffer> {
    if (!(await this.on(row.disk).has(row.file_path))) throw new NotFound(NOT_FOUND_MESSAGE);
    return this.on(row.disk).read(row.file_path);
  }
  async remove(row: project_attachments) {
    await context().db.project_attachments.delete({ where: { id: row.id } });
    await this.on(row.disk).remove(row.file_path);
  }
}
