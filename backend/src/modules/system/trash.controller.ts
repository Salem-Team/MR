import { Controller, Get, Param, Post, Res } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { ActivityService } from '../../common/activity.service';
import { context, currentUser, web } from '../../common/context';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { ClientScope, Sql } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { FinanceScope } from '../finance/finance-scope';
import { BUDGET_TYPES } from '../finance/overview';
import { money } from '../finance/papers.service';
import { transferType } from '../finance/paper-postings.service';
import { asked, Lookups, minutes, onField } from '../inventory/lookups';
import { StockService } from '../inventory/stock.service';
import { Restore } from './restore.service';

const { sql, raw } = Prisma;
/** What can be brought back: [kind, its name, table, column with the name, permission to delete it, Laravel's class]. Assets are not here, since deleting one gives its unit back to the stock. */
const TYPES = ([
  ['clients', 'العملاء', 'clients', 'name', 'clients.delete', 'Client'], ['projects', 'المشاريع', 'projects', 'name', 'work.projects.delete', 'Project'], ['contracts', 'العقود', 'contracts', 'subject', 'work.contracts.delete', 'Contract'], ['tasks', 'المهام', 'tasks', 'name', 'work.tasks.delete', 'Task'],
  ['employees', 'الموظفون', 'users', 'name', 'hr.employees.delete', 'User'], ['employee-documents', 'مستندات الموظفين', 'employee_documents', 'name', 'hr.employees.edit', 'EmployeeDocument'], ['departments', 'الأقسام', 'departments', 'name', 'hr.departments.delete', 'Department'], ['designations', 'المسميات الوظيفية', 'designations', 'name', 'hr.designations.delete', 'Designation'],
  ['work-sites', 'مواقع العمل', 'work_sites', 'name', 'hr.employees.edit', 'WorkSite'], ['training', 'الدورات التدريبية', 'training_courses', 'title', 'hr.training.manage', 'TrainingCourse'], ['penalties', 'العقوبات', 'penalties', 'reason', 'hr.penalties.manage', 'Penalty'], ['kpis', 'مؤشرات الأداء', 'kpis', 'name', 'kpis.delete', 'KPI'],
  ['branches', 'الفروع', 'branches', 'name', 'branches.delete', 'Branch'], ['warehouses', 'المخازن', 'warehouses', 'name', 'warehouses.main.delete', 'Warehouse'], ['items', 'الأصناف', 'inventory_items', 'name', 'warehouses.items.delete', 'InventoryItem'], ['suppliers', 'الموردون', 'suppliers', 'name', 'warehouses.suppliers.delete', 'Supplier'],
  ['supplier-invoices', 'فواتير الموردين', 'supplier_invoices', 'invoice_number', 'finance.supplier_invoices.delete', 'Finance\\SupplierInvoice'], ['progress-claims', 'المستخلصات', 'progress_claims', 'number', 'finance.progress_claims.delete', 'Finance\\ProgressClaim'], ['liabilities', 'الالتزامات', 'liabilities', 'description', 'finance.liabilities.delete', 'Finance\\Liability'],
  ['invoices', 'الفواتير', 'invoices', 'invoice_number', 'finance.invoices.delete', 'Finance\\Invoice'], ['payments', 'المقبوضات', 'payments', 'payment_number', 'finance.payments.delete', 'Finance\\Payment'], ['expenses', 'المصروفات', 'expenses', 'expense_number', 'finance.expenses.delete', 'Finance\\Expense'], ['petty-cash', 'النثريات', 'petty_cashes', 'expense_number', 'finance.petty_cash.delete', 'Finance\\PettyCash'],
  ['custodies', 'العهد', 'custodies', 'code', 'finance.custodies.delete', 'Custody'], ['budgets', 'الموازنات', 'budgets', '', 'finance.budgets.delete', 'Finance\\Budget'], ['cost-centers', 'مراكز التكلفة', 'cost_centers', 'name', 'finance.cost_centers.delete', 'Finance\\CostCenter'], ['cash-transfers', 'تحويلات الخزينة', 'cash_transfers', '', 'finance.treasury.delete', 'Finance\\CashTransfer'],
  ['cheques', 'الشيكات', 'cheques', 'number', 'finance.cheques.delete', 'Finance\\Cheque'], ['accounts', 'دليل الحسابات', 'chart_of_accounts', 'account_name', 'finance.chart_of_accounts.delete', 'Finance\\ChartOfAccount'], ['bank-instruments', 'التسهيلات والضمانات والاعتمادات', 'bank_instruments', 'number', 'finance.bank_instruments.delete', 'Finance\\BankInstrument'],
] as const).map(([value, title, table, column, permission, model]) => ({ value, title, table, column, permission, model, finance: permission.startsWith('finance.') }));
type Kind = (typeof TYPES)[number];

/** Deleted records, and bringing one back. */
@Controller('system/trash')
@Screen('signed-in')
@RequirePermission('settings.trash.restore')
export class TrashController {
  constructor(
    private readonly web: WebService, private readonly clients: ClientScope, private readonly finance: FinanceScope, private readonly stock: StockService, private readonly lookups: Lookups,
    private readonly records: ClientRecords, private readonly restores: Restore, private readonly activity: ActivityService,
  ) {}

  /** Papers with money in them only for who may see it, and only of the user's branch when kept to one. */
  private async deleted({ table, finance }: Kind): Promise<Sql> {
    const user = currentUser();
    const visible = table === 'clients' ? await this.clients.visibleTo(user) : sql`true`;
    const own = table === 'inventory_items' ? this.stock.itemsSql(true) : finance ? this.finance.rows(table, table, true) : this.clients.own(table);
    return sql`${raw(table)}.deleted_at is not null and ${own} and ${visible} and ${finance ? this.finance.limit(table, this.finance.locked()) : sql`true`}`;
  }
  private async names({ table, column }: Kind, rows: Record<string, unknown>[]): Promise<(row: Record<string, unknown>) => string | null> {
    const { db } = context();
    if (column) return (row) => (row[column] as string | null) || null;
    const ids = (key: string) => rows.map((row) => row[key]).filter((id): id is bigint => typeof id === 'bigint');
    if (table === 'budgets') {
      const [projects, accounts] = [await db.projects.findMany({ where: { id: { in: ids('project_id') } } }), await db.chart_of_accounts.findMany({ where: { id: { in: ids('account_id') }, deleted_at: null } })];
      return ({ type, project_id, account_id, year, quarter }) => [BUDGET_TYPES[type as string] ?? type, projects.find(({ id }) => id === project_id)?.name, accounts.find(({ id }) => id === account_id)?.account_name, `${year as number}${quarter ? ` ربع ${quarter as number}` : ''}`].filter(Boolean).join(' — ');
    }
    const banks = await db.bank_accounts.findMany({ where: { id: { in: [...ids('from_bank_account_id'), ...ids('to_bank_account_id')] }, deleted_at: null } });
    const kind = (id: unknown) => banks.find((row) => row.id === id)?.kind;
    return (row) => `${transferType(kind(row.from_bank_account_id), kind(row.to_bank_account_id))} ${money(Number(row.amount))} بتاريخ ${(row.transfer_date as Date).toISOString().slice(0, 10)}`;
  }

  private allows = (kind: Kind) => currentUser().can(kind.permission) && !(kind.finance && currentUser().isMoneyBlind);

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const allowed = await Promise.all(TYPES.filter((kind) => this.allows(kind)).map(async (kind) => {
      const where = await this.deleted(kind);
      const [{ n } = { n: 0n }] = await context().db.$queryRaw<{ n: bigint }[]>`select count(*) as n from ${raw(kind.table)} where ${where}`;
      return { kind, where, count: Number(n) };
    }));
    const chosen = allowed.find(({ kind }) => kind.value === asked('type')) ?? allowed.find(({ count }) => count) ?? allowed[0];
    const perPage = perPageOf(req, 20);
    const page = async ({ kind, where, count }: (typeof allowed)[number]) => {
      const { rows } = await this.lookups.page<Record<string, unknown> & { id: bigint; deleted_at: Date }>(kind.table, where, sql`deleted_at desc, id desc`, perPage);
      const name = await this.names(kind, rows);
      return paginate(req, rows.map((row) => ({ id: row.id, name: name(row) ?? `#${row.id}`, deleted_at: minutes(row.deleted_at) })), count, perPage);
    };
    return this.web.page('System/Trash', { types: allowed.map(({ kind, count }) => ({ value: kind.value, title: kind.title, count })), type: chosen?.kind.value ?? null, rows: chosen ? await page(chosen) : null });
  }

  @Post(':type/:id/restore')
  async restore(@Res() _res: Response, @Param('type') type: string, @Param('id') id: string) {
    const kind = TYPES.find(({ value }) => value === type);
    if (!kind) throw new NotFound(NOT_FOUND_MESSAGE);
    if (!this.allows(kind)) throw new Refused();
    const [row] = await context().db.$queryRaw<(Record<string, unknown> & { id: bigint })[]>`select * from ${raw(kind.table)} where ${await this.deleted(kind)} and ${raw(kind.table)}.id = ${BigInt(id)}`;
    if (!row) throw new NotFound(NOT_FOUND_MESSAGE);
    const name = (await this.names(kind, [row]))(row);
    const parent = await this.restores.missing(kind.table, row);
    if (parent !== null) return this.web.back({ error: `السجل المرتبط به «${parent}» محذوف، استعده أولاً` });
    await onField('error', () => this.records.transaction(async (work) => {
      // A second press waits here, then finds nothing deleted.
      if (!(await work.tx.$queryRaw<unknown[]>`select 1 from ${raw(kind.table)} where id = ${row.id} and deleted_at is not null for update`).length) throw new NotFound(NOT_FOUND_MESSAGE);
      await this.restores.restore(work, kind.table, row);
    }));
    await this.activity.audit({ type: `App\\Models\\${kind.model}`, id: row.id, action: 'restored', description: `استعادة من سلة المحذوفات (${kind.title}): ${name ?? ''}` });
    return this.web.back({ success: 'تمت الاستعادة' });
  }
}
