import { audit_logs, chart_of_accounts, Prisma } from '@prisma/client';
import { context } from '../../common/context';
import { minutes } from '../inventory/lookups';
import { LOGGED } from './chart.service';
import { FinanceScope, inList } from './finance-scope';

const { sql } = Prisma;
export const LOG_ACTIONS: Record<string, string> = { created: 'إضافة', updated: 'تعديل', deleted: 'حذف', restored: 'استعادة', analysis: 'التحليلات' };
const TYPES: Record<string, string> = { assets: 'الأصول', liabilities: 'الخصوم', equity: 'حقوق الملكية', revenue: 'الإيرادات', expenses: 'المصروفات' };
export const typeLabel = (type: string) => TYPES[type] ?? type;
export const LABELS: Record<string, Record<string, string>> = {
  account_type: TYPES, cost_center_policy: { optional: 'اختياري', required: 'إلزامي', not_accepted: 'غير مقبول' }, activity_type: { operating: 'تشغيلي', investing: 'استثماري', financing: 'تمويلي', other: 'أخرى' }, analysis_type: { general: 'عام', special: 'خاص' },
  statement_impact: { balance_sheet: 'الميزانية العمومية', income_statement: 'قائمة الدخل', cash_flow: 'قائمة التدفقات النقدية', equity_changes: 'قائمة حقوق الملكية' }, is_active: { 1: 'نشط', 0: 'غير نشط' }, accepts_costs: { 1: 'نعم', 0: 'لا' },
};
type Values = Record<string, string | number | boolean | null>;
const valuesOf = (json: Prisma.JsonValue | null) => (json ?? {}) as Values;

/** Rows of the log as the screens show them: each changed field by its label, before and after. */
export async function shownLogs(scope: FinanceScope, logs: audit_logs[]) {
  const { db } = context();
  const all = logs.flatMap((log) => [valuesOf(log.old_values), valuesOf(log.new_values)]);
  const ids = (field: string) => [...new Set(all.map((values) => values[field]).filter(Boolean).map((id) => BigInt(String(id))))];
  const accounts = await db.$queryRaw<Pick<chart_of_accounts, 'id' | 'account_code' | 'account_name'>[]>`select t.id, t.account_code, t.account_name from chart_of_accounts t where ${scope.rows('chart_of_accounts', 't', true)} and ${inList(sql`t.id`, [...ids('parent_account_id'), ...logs.map((log) => log.model_id)])}`;
  const branches = await db.$queryRaw<{ id: bigint; name: string }[]>`select t.id, t.name from branches t where ${scope.rows('branches', 't')} and ${inList(sql`t.id`, ids('branch_id'))}`;
  const names: Record<string, Map<string, string>> = { parent_account_id: new Map(accounts.map((row) => [String(row.id), `${row.account_code} ${row.account_name}`])), branch_id: new Map(branches.map((row) => [String(row.id), row.name])) };
  const worded = (field: string, value: Values[string] | undefined): string => {
    if (value === null || value === undefined || value === '') return '';
    if (names[field]) return names[field].get(String(value)) ?? `#${value}`;
    if (LABELS[field]) return LABELS[field][typeof value === 'boolean' ? Number(value) : value] ?? String(value);
    return field === 'opening_balance' ? Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : String(value);
  };
  return logs.map((log) => {
    const [before, after] = [valuesOf(log.old_values), valuesOf(log.new_values)];
    return {
      id: log.id, action: log.action, action_label: LOG_ACTIONS[log.action], user: log.user_name ?? 'النظام', at: minutes(log.created_at), account: names.parent_account_id!.get(String(log.model_id)) ?? '', note: log.description ?? '',
      changes: Object.entries(LOGGED).filter(([field]) => field in after).map(([field, label]) => ({ label, old: worded(field, before[field]), new: worded(field, after[field]) })).filter((change) => change.old !== change.new),
    };
  });
}
