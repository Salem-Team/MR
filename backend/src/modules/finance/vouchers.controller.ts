import { Controller, Get, Param, Put, Res } from '@nestjs/common';
import { Prisma, vouchers } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { text, validForm } from '../../common/fields';
import { paginate } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { asked } from '../inventory/lookups';
import { inList } from './finance-scope';
import { FinanceLists } from './lists';
import { upTo } from './paper-form';
import { SALARY_SOURCES, VOUCHER_TYPES, VoucherService } from './voucher.service';

const { sql } = Prisma;

/** Receipt and payment vouchers. Printing one and its attached files stay in Laravel. */
@Controller('finance/vouchers')
@Screen('signed-in')
export class VouchersController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly vouchers: VoucherService) {}
  /** Those of the user's branch, and without salaries for who may not see them. */
  private visible() {
    const { scope } = this.lists;
    return all(scope.rows('vouchers', 't'), scope.limit('vouchers', scope.locked(), 't'), currentUser().can('hr.salaries.view_all') ? sql`true` : sql`not ${inList(sql`t.source_type`, SALARY_SOURCES)}`);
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
    const { db } = context();
    const [row] = await db.$queryRaw<vouchers[]>`select t.* from vouchers t where ${this.visible()} and t.id = ${BigInt(id)}`;
    if (!row) throw new NotFound(NOT_FOUND_MESSAGE);
    if (number !== undefined && number !== row.book_number) await db.vouchers.update({ where: { id: row.id }, data: { book_number: number === null ? null : text(number), updated_at: this.records.now() } });
    return this.web.back({ success: 'تم حفظ رقم الدفتر' });
  }
}
