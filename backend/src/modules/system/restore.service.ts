import { Injectable } from '@nestjs/common';
import { bank_instruments, budgets, cash_transfers, clients, contracts, cost_centers, expenses, invoices, liabilities, payments, Prisma, progress_claims, projects, supplier_invoices, tasks, users } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { countStatus } from '../../common/dashboard';
import { ClientRemoval } from '../clients/client-removal.service';
import { Work } from '../clients/records.service';
import { wrong } from '../finance/bank-papers.service';
import { ClaimsService } from '../finance/claims.service';
import { PaperPostings } from '../finance/paper-postings.service';
import { PapersService } from '../finance/papers.service';
import { SupplierPapers } from '../finance/supplier-papers.service';
import { countTitle } from '../roles/job-titles';
import { Contracts } from '../work/contracts.service';
import { Projects } from '../work/projects.service';
import { Tasks } from '../work/tasks.service';
import { signInChanged } from '../roles/access-cache';

const { sql, raw } = Prisma;
type Row = Record<string, unknown> & { id: bigint };
/** What must be there before a record comes back: [its table, the column here that points to it, the column with its name]. */
export const PARENTS: Record<string, [table: string, column: string, name: string]> = {
  projects: ['clients', 'client_id', 'name'], contracts: ['clients', 'client_id', 'name'], tasks: ['projects', 'project_id', 'name'], employee_documents: ['users', 'user_id', 'name'], penalties: ['users', 'user_id', 'name'], inventory_items: ['warehouses', 'warehouse_id', 'name'],
  supplier_invoices: ['suppliers', 'supplier_id', 'name'], progress_claims: ['projects', 'project_id', 'name'], liabilities: ['projects', 'project_id', 'name'], invoices: ['clients', 'client_id', 'name'], payments: ['invoices', 'invoice_id', 'invoice_number'], expenses: ['projects', 'project_id', 'name'],
  custodies: ['users', 'employee_id', 'name'], budgets: ['projects', 'project_id', 'name'], chart_of_accounts: ['chart_of_accounts', 'parent_account_id', 'account_name'], bank_instruments: ['projects', 'project_id', 'name'],
};

/** Brings a deleted record back with what its deletion took away: entries, balances, reservations and counters. FinanceDocumentService::restore and the models' own `restored`. */
@Injectable()
export class Restore {
  constructor(
    private readonly clients: ClientRemoval, private readonly projects: Projects, private readonly tasks: Tasks, private readonly contracts: Contracts, private readonly papers: PapersService, private readonly postings: PaperPostings,
    private readonly suppliers: SupplierPapers, private readonly claims: ClaimsService,
  ) {}

  /** The name of the deleted record this one belongs to, if it does. */
  async missing(table: string, row: Row): Promise<string | null> {
    const [parent, column, name] = PARENTS[table] ?? [];
    if (!parent || !row[column!]) return null;
    const [found] = await context().db.$queryRaw<{ name: string | null }[]>`select ${raw(name!)} as name from ${raw(parent)} where id = ${row[column!] as bigint} and deleted_at is not null`;
    return found ? found.name ?? '' : null;
  }

  async restore(work: Work, table: string, row: Row) {
    const { tx } = work;
    const now = this.projects.now();
    const taken = await this.taken(work, table, row);
    if (taken) throw wrong('error', `لا يمكن الاستعادة: ${taken}`);
    if (table === 'clients') return this.clients.restore(work, row as unknown as clients);
    await tx.$executeRaw`update ${raw(table)} set deleted_at = null, updated_at = ${now.toISOString().slice(0, 19)}::timestamp where id = ${row.id}`;
    const back = { ...row, deleted_at: null, updated_at: now };
    const as = <T>() => back as unknown as T;
    switch (table) {
      case 'projects': { const { tenant_id: tenant, status } = as<projects>(); return countStatus(work, tenant, 'projects', null, status, now); }
      case 'contracts': return this.contracts.restored(work, as<contracts>(), now);
      case 'custodies': return void (await tx.$executeRaw`update custodies set remaining_amount = amount + collected_amount - total_expenses where id = ${row.id}`);
      case 'tasks': return this.tasks.restored(work, as<tasks>(), now);
      case 'users': {
        const { designation_id: title, email } = as<users>();
        await countTitle(tx, title, currentUser().tenantId, now);
        work.after.push(() => signInChanged(email));
        return;
      }
      case 'invoices': return this.papers.invoiceBack(work, as<invoices>());
      case 'payments': return this.papers.paymentBack(work, as<payments>());
      case 'expenses': return this.papers.expenseBack(work, as<expenses>());
      case 'supplier_invoices': return this.suppliers.postInvoice(work, as<supplier_invoices>());
      case 'liabilities': return this.suppliers.postLiability(work, as<liabilities>());
      case 'cash_transfers': return this.postings.transfer(work, as<cash_transfers>());
      default: // A waiting cheque, a bank paper without movements and a draft claim have no entry.
    }
  }

  /** What took its place while it was gone. */
  private async taken({ tx }: Work, table: string, row: Row): Promise<string | null> {
    const own = { ...this.papers.own(), deleted_at: null };
    switch (table) {
      case 'supplier_invoices': {
        const { supplier_id, invoice_number, supply_order_id } = row as unknown as supplier_invoices;
        if (await tx.supplier_invoices.count({ where: { ...own, supplier_id, invoice_number } })) return 'سُجلت فاتورة بنفس الرقم لنفس المورد بعد حذف هذه';
        return supply_order_id && (await tx.supplier_invoices.count({ where: { ...own, supply_order_id } })) ? 'أمر التوريد له فاتورة أخرى الآن' : null;
      }
      case 'bank_instruments': {
        const { kind, bank_name, number } = row as unknown as bank_instruments;
        return (await tx.bank_instruments.count({ where: { ...own, kind, bank_name, number } })) ? 'سُجل مستند بنفس الرقم لنفس البنك بعد حذف هذا' : null;
      }
      // The quantities of the next claim were built on those before it.
      case 'progress_claims': {
        const { id, direction, project_id, supplier_id } = row as unknown as progress_claims;
        return (await this.claims.latest(tx, this.claims.series(direction, project_id, supplier_id, sql`(t.id > ${id} or t.status in ('draft', 'submitted'))`))) ? 'يوجد مستخلص أحدث أو غير معتمد لنفس المشروع' : null;
      }
      case 'payments': {
        const { idempotency_key: key, custody_id, invoice_id, payment_method, reference_number } = row as unknown as payments;
        if (/^(visit-fee|price-3d|stage-amount)-\d+/.test(key ?? '')) return 'دفعة من رحلة العميل؛ سجّل الاستلام من الرحلة';
        if (custody_id && !(await tx.custodies.count({ where: { ...own, id: custody_id, status: 'approved' } }))) return 'العهدة المحصَّل عليها لم تعد مفتوحة';
        if (invoice_id && (await tx.invoices.count({ where: { ...own, id: invoice_id, status: 'cancelled' } }))) return 'الفاتورة ملغاة';
        // Deleting the payment put the cheque back in the bank: both would count the amount twice.
        return payment_method === 'cheque' && reference_number && (await tx.cheques.count({ where: { ...own, direction: 'incoming', number: reference_number } })) ? 'تحصيل شيك؛ حصّله من صفحة الشيكات' : null;
      }
      case 'expenses': return (row as unknown as expenses).category === 'تدريب' && !(await tx.training_nominations.count({ where: { expense_id: row.id } })) ? 'ترشيح التدريب الخاص به أُلغي' : null;
      case 'budgets': {
        const { type, year, quarter, project_id, account_id } = row as unknown as budgets;
        return (await tx.budgets.count({ where: { ...own, type, year, quarter, project_id, account_id } })) ? 'توجد موازنة لنفس البند والفترة' : null;
      }
      case 'cost_centers': return (await tx.cost_centers.count({ where: { ...own, code: (row as unknown as cost_centers).code } })) ? 'الكود مستخدم في مركز آخر' : null;
      default: return null;
    }
  }
}
