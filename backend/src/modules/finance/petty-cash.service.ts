import { Injectable } from '@nestjs/common';
import { petty_cashes, Prisma } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { round } from '../../common/numbers';
import { PublicFiles } from '../../common/public-files';
import { namedByKind, Upload } from '../../common/uploads';
import { ClientRecords } from '../clients/records.service';
import { LedgerService } from './ledger.service';
import { PapersService } from './papers.service';
import { VoucherService } from './voucher.service';

const PETTY_CASH = 'petty_cash';

/** App\Models\Finance\PettyCash and its entry. */
@Injectable()
export class PettyCashService {
  constructor(private readonly records: ClientRecords, private readonly papers: PapersService, private readonly ledger: LedgerService, private readonly vouchers: VoucherService, private readonly files: PublicFiles) {}

  /** A new one, or changes to one that waits, with its receipt. `drop`: the receipt is taken away. */
  save = (row: petty_cashes | null, given: Partial<Record<keyof petty_cashes, unknown>>, sent: Upload | null, drop = false) => this.records.transaction(async (work) => {
    const { tx } = work;
    const path = sent && (await this.files.keep(sent, 'petty-cash-receipts', namedByKind(sent)));
    if (path) (work.undo ??= []).push(() => this.files.remove(path));
    if (path || drop) { given = { ...given, receipt_file: path }; work.after.push(() => this.files.remove(row?.receipt_file)); }
    const next = this.papers.rounded({ exchange_rate: new Prisma.Decimal(1), ...row, ...given } as petty_cashes);
    if (row) return tx.petty_cashes.update({ where: { id: row.id }, data: { ...Object.fromEntries(Object.keys(given).map((key) => [key, next[key as keyof petty_cashes]])), exchange_rate: this.papers.rate(next), updated_at: this.records.now() } });
    return tx.petty_cashes.create({ data: this.papers.stamped({ ...next, exchange_rate: this.papers.rate(next), expense_number: await this.papers.nextNumber(tx, 'petty_cashes', 'expense_number', 'PC-') }) });
  });

  isPosted = async ({ id }: petty_cashes) => (await context().db.journal_entries.count({ where: { ...this.papers.own(), reference_type: PETTY_CASH, reference_id: id, status: 'posted' } })) > 0;
  /** From one state to the next, unless another request moved it first. */
  move = async ({ id }: petty_cashes, from: string, data: Prisma.petty_cashesUncheckedUpdateManyInput, tx: Pick<ReturnType<typeof context>['db'], 'petty_cashes'> = context().db) =>
    (await tx.petty_cashes.updateMany({ where: { id, status: from, deleted_at: null }, data: { ...data, updated_at: this.records.now() } })).count > 0;

  /** Gives the employee the money back, today, and books it. */
  reimburse = (petty: petty_cashes, bankId: bigint | null) => this.records.transaction(async (work) => {
    const { tx } = work;
    const now = this.records.now();
    await this.ledger.assertOpen(work, now, 'error');
    if (!(await this.move(petty, 'approved', { status: 'reimbursed', reimbursed_by: currentUser().id, reimbursed_at: now, bank_account_id: bankId }, tx))) return false;
    const row = { ...petty, bank_account_id: bankId };
    const { id, expense_number: number } = row;
    // One that Laravel wrote names no company: its entry goes to the books of who pays it.
    const tenantId = row.tenant_id ?? currentUser().tenantId;
    if (!(await tx.journal_entries.count({ where: { ...this.papers.own(), reference_type: PETTY_CASH, reference_id: id } }))) {
      await this.ledger.guarded(work, tenantId, async () => {
        const cost = await this.ledger.needAccount(tx, tenantId, 'expenses', '5200', 'مصروفات عامة');
        const amount = round(Number(row.amount) * Number(row.exchange_rate));
        await this.ledger.book(work, { tenantId, date: now, description: `مصروف نثريات ${number}`, narration: 'قيد تلقائي من سداد مصروف النثريات', reference: [PETTY_CASH, id], type: 'AutoExpense', source: row }, [
          { account: cost.id, description: `مصروف نثريات ${number} - ${row.description}`, debit: amount, credit: 0, center: (await this.ledger.centerOfProject(tx, row.project_id)) ?? row.cost_center_id },
          { account: await this.ledger.payFrom(tx, tenantId, row.payment_method, bankId, row), description: `صرف نثريات ${number}`, debit: 0, credit: amount },
        ]);
      });
    }
    await this.vouchers.issue(work, PETTY_CASH, id);
    return true;
  });
}
