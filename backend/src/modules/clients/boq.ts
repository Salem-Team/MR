import type { client_boq_items } from '@prisma/client';
import { float, round, sum } from '../../common/numbers';

export interface BoqLine { group_no: number; group_name: string; qty: unknown; unit_price: unknown }
export interface BoqRates { admin_pct: unknown; vat_pct: unknown; discount: unknown }

/** ClientBoq::totals(): the administration fee on the items, then VAT on both, then the discount. */
export function boqTotals({ admin_pct, vat_pct, discount: given }: BoqRates, lines: BoqLine[]) {
  const groups = [...new Set(lines.map((line) => line.group_no))].map((no) => {
    const own = lines.filter((line) => line.group_no === no);
    return { group_no: no, group_name: own[0]!.group_name, total: sum(own.map((line) => float(line.qty) * float(line.unit_price))) };
  });
  const subtotal = round(sum(groups.map((group) => group.total)));
  const admin = round((subtotal * float(admin_pct)) / 100);
  const vat = round(((subtotal + admin) * float(vat_pct)) / 100);
  const discount = round(float(given));
  return {
    subtotal, admin, vat, discount, total: round(subtotal + admin + vat - discount),
    groups: groups.map((group) => ({ ...group, total: round(group.total), pct: subtotal > 0 ? round((group.total / subtotal) * 100, 1) : 0 })),
  };
}

export type BoqItem = Pick<client_boq_items, 'group_no' | 'group_name' | 'code' | 'description' | 'unit' | 'sub_statement' | 'notes' | 'extra'> & { id: bigint | null; qty: unknown; unit_price: unknown };
export const shownItem = ({ id, group_no, group_name, code, sub_statement, notes, extra, description, unit, qty, unit_price }: BoqItem) => ({ id, group_no, group_name, code, sub_statement, notes, extra: extra ?? {}, description, unit, qty: float(qty), unit_price: float(unit_price) });

export type Scope = 'boq' | 'boq_guide';
export interface Column { key: string; label: string; type: string; visible: boolean; order: number; system: boolean; default: string }
const BUILT_IN: Record<Scope, [key: string, label: string, type: string][]> = {
  boq: [
    ['seq', 'م', 'text'], ['account', 'الحساب', 'text'], ['sub_statement', 'البيان الفرعي', 'text'], ['description', 'بيان مالي بالأعمال', 'text'], ['unit', 'الوحدة', 'text'],
    ['qty', 'الكمية', 'number'], ['rate', 'الفئة', 'money'], ['notes', 'الملاحظات', 'text'], ['total', 'الاجمالي', 'money'],
  ],
  boq_guide: [
    ['seq', 'التسلسل', 'text'], ['account', 'الحساب', 'text'], ['cost_center', 'مركز التكلفة', 'text'], ['sub_statement', 'البيان الفرعي', 'text'], ['expense_type', 'نوع الصرف', 'select'], ['source', 'جهة الصرف', 'select'],
    ['project_type', 'نوع المشروع', 'text'], ['supervision_pct', 'نسبة الإشراف', 'number'], ['boq_no', 'رقم البند في المقايسة', 'text'], ['boq_name', 'اسم البند في المقايسة', 'text'],
  ],
};
export const COLUMN_TYPES = ['text', 'number', 'money', 'date', 'select'];

/** The table's columns in order, the hidden ones too: the built-in ones as renamed or hidden, and the company's own. */
export function columnsOf(scope: Scope, saved: unknown): Column[] {
  const stored = new Map((Array.isArray(saved) ? (saved as Partial<Column>[]) : []).filter((column) => column?.key).map((column) => [column.key!, column]));
  const builtIn = BUILT_IN[scope].map(([key, label, type], i) => {
    const own = stored.get(key);
    stored.delete(key);
    return { key, label: own?.label ?? label, type, visible: own?.visible ?? true, order: own?.order ?? i, system: true, default: '' };
  });
  const added = [...stored.values()].map((own) => ({ key: own.key!, label: own.label ?? own.key!, type: COLUMN_TYPES.includes(own.type ?? '') ? own.type! : 'text', visible: own.visible ?? true, order: own.order ?? 99, system: false, default: own.default ?? '' }));
  return [...builtIn, ...added].sort((a, b) => a.order - b.order);
}

/** Which rights a new list of columns needs. A new order counts as an edit. */
export function columnActions(old: Column[], next: Column[]): ('add' | 'edit' | 'delete')[] {
  const [before, after] = [new Map(old.map((column) => [column.key, column])), new Map(next.map((column) => [column.key, column]))];
  const kept = next.filter((column) => before.has(column.key));
  const edited = kept.some((column) => (['label', 'visible', 'default', 'type'] as const).some((field) => column[field] !== before.get(column.key)![field]))
    || old.filter((column) => after.has(column.key)).some((column, i) => column.key !== kept[i]!.key);
  return [...(kept.length < next.length ? ['add' as const] : []), ...(old.some((column) => !after.has(column.key)) ? ['delete' as const] : []), ...(edited ? ['edit' as const] : [])];
}
