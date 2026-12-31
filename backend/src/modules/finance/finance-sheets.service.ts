import { Injectable } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import { context } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { Cell, Imports, words, wrong } from '../../common/imports.service';
import { all, Sql } from '../clients/client-scope';
import { FinanceLists } from './lists';

const { sql, raw } = Prisma;

/** Finance papers read from a sheet, under the rules and the branch limits of their forms: App\Http\Controllers\Concerns\ImportsFinanceSheet. */
@Injectable()
export class FinanceSheets {
  constructor(readonly file: Imports, private readonly lists: FinanceLists) {}

  /** Runs a form on a row of the sheet. A user kept to one branch brings nothing in for another. */
  row = <T>(data: Record<string, unknown>, save: () => Promise<T>) => this.file.asForm(data, async () => {
    try { await this.lists.scope.keepsToBranch(); } catch (error) { if (error instanceof ValidationError) wrong('الصف تابع لفرع آخر، وصلاحيتك على فرعك فقط'); throw error; }
    return save();
  });

  /** The one row with exactly this value, looked for in one column after the other: a code before a name. */
  async idOf(table: string, columns: string[], cell: Cell | undefined, label: string, where: Sql = sql`true`): Promise<string | null> {
    if (cell === null || cell === undefined) return null;
    const value = words(cell);
    for (const column of columns) {
      const found = await context().db.$queryRaw<{ id: bigint }[]>`select t.id from ${raw(table)} t where ${all(this.lists.scope.rows(table, 't'), where, sql`t.${raw(column)} = ${value}`)} limit 2`;
      if (found.length === 1) return String(found[0]!.id);
      if (found.length) wrong(`${label} «${value}» مكرر، استخدم الكود`);
    }
    return wrong(`${label} «${value}» غير موجود`);
  }
  accountOf = (code: Cell | undefined) => this.idOf('chart_of_accounts', ['account_code'], code, 'الحساب', this.lists.taking);
  centerOf = (cell: Cell | undefined) => this.idOf('cost_centers', ['code', 'name'], cell, 'مركز التكلفة', sql`t.is_active`);
}
