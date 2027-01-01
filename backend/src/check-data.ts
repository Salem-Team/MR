import { Prisma, PrismaClient } from '@prisma/client';

/**
 * Looks for figures and links that cannot be right, and changes nothing: npm run check:data -- [postgresql://...]
 * Meant for a copy of production after it was moved, after a restore, and now and then on the live database.
 */
const LIVE_LINE = 'from journal_entry_lines l join journal_entries e on e.id = l.journal_entry_id where e.status = \'posted\'';
export const CHECKS: [name: string, query: string][] = [
  ['posted entries whose lines do not balance', `select e.id, e.entry_number, sum(l.debit_amount) debit, sum(l.credit_amount) credit from journal_entry_lines l join journal_entries e on e.id = l.journal_entry_id where e.status = 'posted' group by e.id having sum(l.debit_amount) <> sum(l.credit_amount)`],
  ['posted entries whose totals differ from their lines', `select e.id, e.entry_number, e.total_debit, sum(l.debit_amount) lines from journal_entry_lines l join journal_entries e on e.id = l.journal_entry_id where e.status = 'posted' group by e.id having sum(l.debit_amount) <> e.total_debit or sum(l.credit_amount) <> e.total_credit`],
  ['posted entries without lines', `select id, entry_number from journal_entries e where status = 'posted' and not exists (select 1 from journal_entry_lines l where l.journal_entry_id = e.id)`],
  ['posted entries outside any period', `select id, entry_number from journal_entries where status = 'posted' and fiscal_period_id is null`],
  ['entry lines below zero, or with both sides', `select id, journal_entry_id from journal_entry_lines where debit_amount < 0 or credit_amount < 0 or (debit_amount > 0 and credit_amount > 0)`],
  ['entries undone more than once', `select reference_id as id, count(*) from journal_entries where reference_type = 'journal_entry_reversal' and status = 'posted' group by reference_id having count(*) > 1`],
  ['kept balances that differ from the entries', `select coalesce(b.account_id, x.account_id) as id, coalesce(b.fiscal_period_id, x.period) as period, b.debit_balance, x.debit, b.credit_balance, x.credit from account_balances b
    full join (select l.account_id, e.fiscal_period_id as period, sum(l.debit_amount) debit, sum(l.credit_amount) credit ${LIVE_LINE} group by 1, 2) x on x.account_id = b.account_id and x.period = b.fiscal_period_id
    where coalesce(b.debit_balance, 0) <> coalesce(x.debit, 0) or coalesce(b.credit_balance, 0) <> coalesce(x.credit, 0)`],
  ['invoices paid beyond their total', `select i.id, i.invoice_number, i.total, sum(p.amount) paid from invoices i join payments p on p.invoice_id = i.id and p.status = 'completed' and p.deleted_at is null and p.currency = i.currency where i.deleted_at is null group by i.id having sum(p.amount) > i.total + 0.01`],
  ['payments sent twice within a minute', `select a.id, b.id as twin, a.amount from payments a join payments b on b.id > a.id and b.invoice_id = a.invoice_id and b.amount = a.amount and b.payment_date = a.payment_date and b.created_at - a.created_at < interval '1 minute' where a.deleted_at is null and b.deleted_at is null and a.status = 'completed' and b.status = 'completed'`],
  ['items below zero', `select id, name, quantity from inventory_items where quantity < 0 and deleted_at is null`],
  ['items with more reserved than there is', `select id, name, quantity, reserved_quantity from inventory_items where coalesce(reserved_quantity, 0) > greatest(quantity, 0) and deleted_at is null`],
  ['items whose last movement tells another quantity', `select i.id, i.name, i.quantity, m.new_quantity from inventory_items i join lateral (select new_quantity from stock_movements where item_id = i.id order by id desc limit 1) m on true where m.new_quantity <> i.quantity and i.deleted_at is null`],
  ['stock movements that do not add up', `select id, number from stock_movements where previous_quantity + quantity <> new_quantity`],
  ['salaries paid twice', `select user_id as id, year, month from salaries group by user_id, year, month having count(*) > 1`],
  ['active people of no company', `select id, name from users where tenant_id is null and deleted_at is null and status = 'active'`],
];
/** Columns that name a row of another table without a foreign key that holds them to it. */
const NAMED: Record<string, string> = {
  cost_center_id: 'cost_centers', bank_account_id: 'bank_accounts', from_bank_account_id: 'bank_accounts', to_bank_account_id: 'bank_accounts', project_id: 'projects', supplier_id: 'suppliers', client_id: 'clients', invoice_id: 'invoices',
  payment_id: 'payments', journal_entry_id: 'journal_entries', custody_id: 'custodies', account_id: 'chart_of_accounts', offset_account_id: 'chart_of_accounts', counter_account_id: 'chart_of_accounts', contract_id: 'contracts', warehouse_id: 'warehouses', branch_id: 'branches', user_id: 'users',
};

export async function checkData(db: PrismaClient, say: (line: string) => void): Promise<number> {
  return db.$transaction(async (tx) => {
    await tx.$executeRaw`set transaction read only`;
    let wrong = 0;
    const look = async (name: string, query: string) => {
      const [{ n }] = await tx.$queryRaw<[{ n: number }]>`select count(*)::int n from (${Prisma.raw(query)}) q`;
      if (!n) return;
      wrong++;
      const [{ rows }] = await tx.$queryRaw<[{ rows: unknown[] }]>`select json_agg(q) rows from (select * from (${Prisma.raw(query)}) q limit 5) q`;
      say(`${n} ${name}: ${rows.map((row) => JSON.stringify(row)).join(' ')}`);
    };
    for (const [name, query] of CHECKS) await look(name, query);

    const columns = await tx.$queryRaw<{ table: string; name: string; target: string | null; company: boolean }[]>`
      select c.table_name as "table", c.column_name as name, (select k.confrelid::regclass::text from pg_constraint k join pg_attribute a on a.attrelid = k.conrelid and a.attnum = k.conkey[1]
        where k.contype = 'f' and k.conrelid = format('public.%I', c.table_name)::regclass and a.attname = c.column_name limit 1) as target,
        exists (select 1 from information_schema.columns t where t.table_schema = 'public' and t.table_name = c.table_name and t.column_name = 'tenant_id') as company
      from information_schema.columns c join information_schema.tables t using (table_schema, table_name) where c.table_schema = 'public' and t.table_type = 'BASE TABLE' and c.data_type = 'bigint' and c.column_name not in ('id', 'tenant_id') order by 1, 2`;
    const owned = new Set(columns.filter((c) => c.company).map((c) => c.table));
    for (const { table, name, target, company } of columns) {
      const other = target ?? NAMED[name];
      if (!other) continue;
      if (!target) await look(`${table}.${name} naming a row that is not there`, `select t.id, t.${name} from ${table} t where t.${name} is not null and not exists (select 1 from ${other} o where o.id = t.${name})`);
      if (company && owned.has(other)) await look(`${table}.${name} naming a row of another company`, `select t.id, t.${name} from ${table} t join ${other} o on o.id = t.${name} where t.tenant_id <> o.tenant_id`);
    }
    return wrong;
  }, { timeout: 600_000, maxWait: 10_000, isolationLevel: 'RepeatableRead' });
}

async function main() {
  const address = process.argv[2] ?? process.env.DATABASE_URL;
  if (!address) throw new Error('Name a database, or set DATABASE_URL');
  const db = new PrismaClient({ datasourceUrl: address });
  const wrong = await checkData(db, (line) => { console.log(line); });
  await db.$disconnect();
  console.log(wrong ? `${wrong} kinds of trouble` : 'Nothing wrong found');
  process.exit(wrong ? 1 : 0);
}
if (require.main === module) main().catch((error: unknown) => { console.error(error instanceof Error ? error.message : error); process.exit(2); });
