import { Controller, Delete, Get, HttpCode, Param, Post, Put, Res } from '@nestjs/common';
import { Prisma, vouchers } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { every, required, text, validForm } from '../../common/fields';
import { PrivateFiles } from '../../common/public-files';
import { paginate } from '../../common/paginate';
import { file, kinds, maxKilobytes, namedByKind, Upload } from '../../common/uploads';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { asked } from '../inventory/lookups';
import { inList } from './finance-scope';
import { FinanceLists } from './lists';
import { sendFile } from './paper-files';
import { upTo } from './paper-form';
import { PrintedPapers } from './printed-papers.service';
import { SALARY_SOURCES, VOUCHER_TYPES, VoucherService } from './voucher.service';

const { sql } = Prisma;

/** Receipt and payment vouchers. */
@Controller('finance/vouchers')
@Screen('signed-in')
export class VouchersController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly vouchers: VoucherService, private readonly prints: PrintedPapers, private readonly files: PrivateFiles) {}
  /** Those of the user's branch, and without salaries for who may not see them. */
  private visible() {
    const { scope } = this.lists;
    return all(scope.rows('vouchers', 't'), scope.limit('vouchers', scope.locked(), 't'), currentUser().can('hr.salaries.view_all') ? sql`true` : sql`not ${inList(sql`t.source_type`, SALARY_SOURCES)}`);
  }

  private async find(id: string) {
    const [row] = await context().db.$queryRaw<vouchers[]>`select t.* from vouchers t where ${this.visible()} and t.id = ${BigInt(id)}`;
    if (!row) throw new NotFound(NOT_FOUND_MESSAGE);
    return row;
  }
  private async attached(id: string, one: string) {
    const row = await context().db.voucher_attachments.findFirst({ where: { id: BigInt(one), voucher_id: (await this.find(id)).id } });
    if (!row) throw new NotFound(NOT_FOUND_MESSAGE);
    return row;
  }

  @Get() @RequirePermission('finance.vouchers.view')
  async index(@Res() _res: Response) {
    const [type, search] = [asked('type') in VOUCHER_TYPES ? asked('type') : null, asked('search')];
    const { rows, total } = await this.lists.page<vouchers>('vouchers', all(this.visible(), type ? sql`t.type = ${type}` : sql`true`, search ? this.vouchers.matching(search) : sql`true`), sql`t.id desc`, 15);
    const files = Map.groupBy(await context().db.voucher_attachments.findMany({ where: { voucher_id: { in: rows.map((row) => row.id) } }, orderBy: { id: 'asc' }, select: { id: true, original_filename: true, file_size: true, voucher_id: true } }), (file) => file.voucher_id);
    return this.web.page('Finance/Vouchers/Index', {
      vouchers: paginate(web().req, (await this.vouchers.describe(rows)).map((row) => ({ ...row, attachments: (files.get(row.id) ?? []).map(({ voucher_id: _v, ...file }) => file) })), total, 15), filters: { type, search }, can: { edit: currentUser().can('finance.vouchers.edit') },
    });
  }
  @Put(':id') @RequirePermission('finance.vouchers.edit')
  async update(@Res() _res: Response, @Param('id') id: string) {
    await this.lists.scope.mayWrite();
    const { book_number: number } = await validForm({ book_number: upTo(50) });
    const row = await this.find(id);
    if (number !== undefined && number !== row.book_number) await context().db.vouchers.update({ where: { id: row.id }, data: { book_number: number === null ? null : text(number), updated_at: this.records.now() } });
    return this.web.back({ success: 'تم حفظ رقم الدفتر' });
  }

  @Get(':id/print') @RequirePermission('finance.vouchers.view')
  async print(@Res() _res: Response, @Param('id') id: string) { return this.prints.voucher((await this.vouchers.describe([await this.find(id)]))[0]!); }

  @Post(':id/attachments') @RequirePermission('finance.vouchers.edit') @HttpCode(302)
  async attach(@Res() _res: Response, @Param('id') id: string) {
    await this.lists.scope.mayWrite();
    const row = await this.find(id);
    const sent = (await validForm({ file: required(every(file, kinds('pdf', 'jpg', 'jpeg', 'png', 'webp'), maxKilobytes(10_240))) })).file as Upload;
    const now = this.records.now();
    await this.records.transaction(async (work) => {
      const path = await this.files.keep(sent, `voucher-attachments/${row.id}`, namedByKind(sent));
      (work.undo ??= []).push(() => this.files.remove(path));
      await work.tx.voucher_attachments.create({ data: { voucher_id: row.id, original_filename: [...sent.name].slice(0, 200).join(''), file_path: path, file_size: sent.size, uploaded_by: currentUser().id, created_at: now, updated_at: now } });
    });
    return this.web.back({ success: 'تم رفع المرفق' });
  }
  @Get(':id/attachments/:file') @RequirePermission('finance.vouchers.view')
  async download(@Res() _res: Response, @Param('id') id: string, @Param('file') one: string) { return sendFile(this.web, this.files, await this.attached(id, one)); }
  @Delete(':id/attachments/:file') @RequirePermission('finance.vouchers.edit')
  async detach(@Res() _res: Response, @Param('id') id: string, @Param('file') one: string) {
    await this.lists.scope.mayWrite();
    const row = await this.attached(id, one);
    await context().db.voucher_attachments.delete({ where: { id: row.id } });
    await this.files.remove(row.file_path);
    return this.web.back({ success: 'تم حذف المرفق' });
  }
}
