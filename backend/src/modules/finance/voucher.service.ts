import { Injectable } from '@nestjs/common';
import { Prisma, vouchers } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { all, any, ClientScope, Sql } from '../clients/client-scope';
import type { Work } from '../clients/records.service';

const { sql, raw } = Prisma;
export const VOUCHER_TYPES: Record<string, string> = { receipt: 'سند قبض', payment: 'سند صرف' };
/** These show what employees are paid. */
export const SALARY_SOURCES = ['salary', 'salary_advance_request'];
const MOVEMENT_LABELS = JSON.stringify({
  facility: { drawdown: 'سحب', repayment: 'قسط / سداد', fee: 'عمولة / فائدة / مصروف' }, guarantee: { cover_hold: 'حجز غطاء', cover_release: 'تحرير غطاء', payment: 'تسييل لصالح المستفيد', fee: 'عمولة / مصروف', forfeit: 'مصادرة الغطاء' },
  lc: { cover_hold: 'حجز غطاء', cover_release: 'تحرير غطاء', payment: 'سداد للمستفيد', fee: 'عمولة / مصروف' },
});
const userName = (id: string) => `(select u.name from users u where u.id = ${id})`;
const bySupplier = '(select s.name from suppliers s where s.id = m.supplier_id)';
const filled = (column: string, otherwise: string) => `coalesce(nullif(${column}, ''), ${otherwise})`;
const custodyOf = (column: string) => `(select c.${column} from custodies c where c.id = m.custody_id)`;
const instrument = (what: string) => `(select ${what} from bank_instruments d where d.id = m.bank_instrument_id)`;
const people = (column: string) => `${column} in (select u.id from users u where u.name ilike $)`;

/** Every movement of money that has a voucher. `m` is its row; `moved` says whether the money really moved, and `$` is what is searched for. All of it is fixed text, never anything a user sent. */
interface Source { table: string; type: string; moved: string; date: string; party: string; amount: string; reason: string; method?: string; found: string }
const payment = "'payment'";
const SOURCES: Record<string, Source> = {
  payment: { table: 'payments', type: "'receipt'", moved: "m.status = 'completed'", date: 'm.payment_date', party: 'm.client_name', amount: 'm.amount', reason: filled('m.description', `trim('دفعة ' || coalesce('على فاتورة ' || nullif(m.invoice_number, ''), ''))`), found: 'm.client_name ilike $ or m.payment_number ilike $ or m.description ilike $' },
  client_file_invoice_payment: {
    table: 'client_file_invoice_payments', type: "'receipt'", moved: 'true', date: 'm.payment_date', party: '(select c.name from client_files f join clients c on c.id = f.client_id where f.id = m.client_file_id)', amount: 'm.amount',
    reason: filled('m.notes', `'دفعة على فاتورة ' || coalesce((select i.invoice_number from client_file_invoices i where i.id = m.client_file_invoice_id), '')`), found: 'm.payment_number ilike $ or m.client_file_id in (select f.id from client_files f join clients c on c.id = f.client_id where c.name ilike $)',
  },
  // A supplier's approved expense is only a debt until it is paid.
  expense: { table: 'expenses', type: payment, moved: "(m.status = 'paid' or (m.status = 'approved' and m.supplier_id is null))", date: 'm.expense_date', party: 'null', amount: 'm.amount', reason: 'm.description', found: 'm.description ilike $ or m.expense_number ilike $' },
  supplier_payment: { table: 'supplier_payments', type: payment, moved: 'true', date: 'm.payment_date', party: bySupplier, amount: 'm.amount', reason: filled('m.notes', "'سداد مورد'"), found: 'm.supplier_id in (select s.id from suppliers s where s.name ilike $)' },
  liability_payment: {
    table: 'liability_payments', type: payment, moved: 'true', date: 'm.payment_date', party: '(select l.party from liabilities l where l.id = m.liability_id)', amount: 'm.amount', reason: '(select l.description from liabilities l where l.id = m.liability_id)',
    found: 'm.liability_id in (select l.id from liabilities l where l.party ilike $ or l.description ilike $)',
  },
  custody: {
    table: 'custodies', type: payment, moved: "m.status in ('approved', 'closed', 'settled')", date: 'coalesce(m.given_at, m.admin_approved_at, m.created_at)', party: userName('m.employee_id'), amount: 'm.amount - coalesce((select sum(r.amount_added) from custody_renewals r where r.custody_id = m.id), 0)',
    reason: "'تسليم عهدة ' || m.code", found: `${people('m.employee_id')} or m.code ilike $`,
  },
  custody_renewal: { table: 'custody_renewals', type: payment, moved: 'm.amount_added > 0', date: 'm.renewed_at', party: userName(custodyOf('employee_id')), amount: 'm.amount_added', reason: `'تجديد عهدة ' || ${custodyOf('code')}`, method: 'null', found: `m.custody_id in (select c.id from custodies c where ${people('c.employee_id')})` },
  salary: { table: 'salaries', type: payment, moved: "m.status = 'paid'", date: 'm.payment_date', party: userName('m.user_id'), amount: 'm.net_salary', reason: "'راتب' || case when m.month <> 0 then ' شهر ' || m.month || '/' || m.year else '' end", found: people('m.user_id') },
  salary_advance_request: { table: 'salary_advance_requests', type: payment, moved: "m.status in ('disbursed', 'repaid')", date: 'm.disbursement_date', party: userName('m.user_id'), amount: 'm.amount', reason: "'سلفة راتب'", found: people('m.user_id') },
  petty_cash: { table: 'petty_cashes', type: payment, moved: "m.status = 'reimbursed'", date: 'm.reimbursed_at', party: 'm.employee_name', amount: 'm.amount', reason: 'm.description', found: 'm.employee_name ilike $ or m.description ilike $' },
  // A client's or a supplier's cheque has the voucher of its payment.
  cheque: {
    table: 'cheques', type: "case m.direction when 'incoming' then 'receipt' else 'payment' end", moved: "(m.status in ('collected', 'cleared') and m.client_id is null and m.supplier_id is null)", date: 'm.settled_at', party: 'm.party_name', amount: 'm.amount',
    reason: "'شيك ' || case m.direction when 'incoming' then 'وارد' else 'صادر' end || ' رقم ' || m.number || coalesce(' - ' || nullif(m.notes, ''), '')", method: "'cheque'", found: 'm.party_name ilike $ or m.number ilike $',
  },
  // Cover that is forfeited was held before, and an amendment is only a note.
  bank_instrument: {
    table: 'bank_instrument_movements', type: "case when m.type in ('drawdown', 'cover_release') then 'receipt' else 'payment' end", moved: "(m.posted_on is not null and m.type not in ('forfeit', 'amendment'))", date: 'm.posted_on', party: instrument("coalesce(nullif(d.beneficiary, ''), d.bank_name)"),
    amount: 'round(m.amount * m.exchange_rate, 2)', reason: instrument(`('${MOVEMENT_LABELS}'::jsonb -> d.kind ->> m.type) || ' - ' || d.number`), method: "'bank_transfer'", found: 'm.bank_instrument_id in (select d.id from bank_instruments d where d.number ilike $ or d.bank_name ilike $ or d.beneficiary ilike $)',
  },
};
interface Movement {
  id: bigint; date: string | null; party: string | null; amount: Prisma.Decimal; reason: string | null; method: string | null; currency: string | null; cancelled: boolean; bank_account: string | null;
  account_code: string | null; account_name: string | null; analysis: string | null; cost_center: string | null;
}

/** Receipt and payment vouchers: a number over a movement of money that is already kept elsewhere. App\Services\Finance\VoucherService. */
@Injectable()
export class VoucherService {
  constructor(private readonly scope: ClientScope) {}

  /** Gives a movement its voucher once the money has moved. A voucher is never deleted, so its number is never used again. */
  async issue({ tx }: Work, key: string, id: bigint) {
    const { table, type, moved } = SOURCES[key]!;
    const due = async () => (await tx.$queryRaw<{ type: string; tenant_id: bigint | null }[]>`select ${raw(type)} as type, ${raw(key === 'custody_renewal' ? `coalesce(m.tenant_id, ${custodyOf('tenant_id')})` : 'm.tenant_id')} as tenant_id from ${raw(table)} m
      where m.id = ${id} and ${raw(moved)} and not exists (select 1 from vouchers v where v.source_type = ${key} and v.source_id = m.id)`)[0];
    const found = await due();
    if (!found) return;
    // The counter waits for whoever numbers another voucher now, who may have been given this same movement.
    await tx.$queryRaw`select last from voucher_counters where type = ${found.type} for update`;
    if (!(await due())) return;
    const { last } = await tx.voucher_counters.update({ where: { type: found.type }, data: { last: { increment: 1 } } });
    const now = this.scope.now();
    await tx.vouchers.create({ data: { tenant_id: found.tenant_id ?? currentUser().tenantId, type: found.type, number: last, source_type: key, source_id: id, created_at: now, updated_at: now } });
  }

  /** What the vouchers say, from the movements themselves. One whose movement is gone or was taken back keeps its number, and is shown as cancelled. */
  async describe(rows: vouchers[]) {
    const { db } = context();
    const found = new Map<string, Movement>();
    for (const [key, own] of Map.groupBy(rows, (row) => row.source_type)) {
      const { table, type, moved, date, party, amount, reason, method } = SOURCES[key]!;
      const columns = new Set(Prisma.dmmf.datamodel.models.find((model) => model.name === table)!.fields.map((field) => field.name));
      const column = (name: string) => (columns.has(name) ? `m.${name}` : 'null::bigint');
      const movements = await db.$queryRaw<Movement[]>`
        select m.id, to_char(${raw(date)}, 'YYYY-MM-DD') as date, ${raw(party)} as party, ${raw(amount)} as amount, ${raw(reason)} as reason, ${raw(method ?? (columns.has('payment_method') ? 'm.payment_method' : 'null'))} as method, ${raw(columns.has('currency') ? "nullif(m.currency, '')" : 'null')} as currency,
          not (${raw(moved)}) or ${raw(columns.has('deleted_at') ? 'm.deleted_at is not null' : 'false')} as cancelled, (select trim(both ' -' from b.account_name || ' - ' || coalesce(b.account_number, '')) from bank_accounts b where b.id = ${raw(column('bank_account_id'))}) as bank_account,
          a.account_code, a.account_name, (select case when p.id is null then n.name else p.name || ' › ' || n.name end from account_analyses n left join account_analyses p on p.id = n.parent_id where n.id = l.analysis_id) as analysis,
          (select c.code || ' - ' || c.name from cost_centers c where c.id = coalesce(l.cost_center_id, ${raw(column('cost_center_id'))}, (select x.id from cost_centers x where x.project_id = ${raw(column('project_id'))} and x.deleted_at is null order by x.id limit 1))) as cost_center
        from ${raw(table)} m left join lateral (
          select l.* from journal_entry_lines l where l.journal_entry_id = (select max(e.id) from journal_entries e where e.reference_type = ${key} and e.reference_id = m.id)
            and case ${raw(type)} when 'payment' then l.debit_amount else l.credit_amount end > 0 order by l.line_order limit 1
        ) l on true left join chart_of_accounts a on a.id = l.account_id where m.id in (${Prisma.join(own.map((row) => row.source_id))})`;
      for (const movement of movements) found.set(`${key}:${movement.id}`, movement);
    }
    return rows.map((row) => {
      const movement = found.get(`${row.source_type}:${row.source_id}`);
      const { id: _id, cancelled = true, amount = 0, currency, ...more } = movement ?? { id: null, date: null, party: null, reason: null, method: null };
      return {
        id: row.id, code: `${row.type === 'receipt' ? 'RV-' : 'PV-'}${String(row.number).padStart(5, '0')}`, type: row.type, type_label: VOUCHER_TYPES[row.type], book_number: row.book_number, cancelled, amount: Number(amount), currency: currency ?? 'EGP', ...more,
      };
    });
  }

  /** By number, number in the paper book, or a name or words of the movement itself. */
  matching(words: string): Sql {
    const like = `%${words}%`;
    const [, number] = /^(?:[RP]V-)?0*(\d{1,18})$/i.exec(words) ?? [];
    return any(sql`t.book_number ilike ${like}`, ...(number ? [sql`t.number = ${BigInt(number)}`] : []), ...Object.entries(SOURCES).map(([key, { table, found }]) => {
      const parts = found.split('$') as unknown as TemplateStringsArray;
      return all(sql`t.source_type = ${key}`, sql`t.source_id in (select m.id from ${raw(table)} m where ${sql(parts, ...parts.slice(1).map(() => like))})`);
    }));
  }
}
