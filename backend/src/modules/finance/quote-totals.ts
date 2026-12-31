import { float, round, sum } from '../../common/numbers';

export interface QuoteColumn { key: string; label: string; kind: string; role: string }
export type QuoteLine = Record<string, unknown>;
export const DEFAULT_COLUMNS: QuoteColumn[] = [
  { key: 'description', label: 'البند / الوصف', kind: 'text', role: 'none' }, { key: 'unit', label: 'الوحدة', kind: 'text', role: 'none' }, { key: 'quantity', label: 'الكمية', kind: 'number', role: 'qty' },
  { key: 'rate', label: 'سعر الوحدة', kind: 'currency', role: 'unit_price' }, { key: 'amount', label: 'المبلغ', kind: 'currency', role: 'line_total' },
];

/** PriceQuoteCalculationService: a quote without columns of its own has those of the old form. */
export function quoteTotals(columns: QuoteColumn[] | null, items: QuoteLine[], taxMode: string, taxRate: number, places: number) {
  const of = (role: string) => columns?.find((column) => (column.role ?? 'none') === role)?.key;
  const keys = columns ? { quantity: of('qty'), price: of('unit_price'), total: of('line_total') ?? 'amount', tax: of('line_tax') } : { quantity: 'quantity', price: 'rate', total: 'amount', tax: 'line_tax_rate' };
  const value = (line: QuoteLine, key: string | undefined) => (key ? float(line[key]) : 0);
  const lines: QuoteLine[] = items.map((line) => ({ ...line, [keys.total]: round(value(line, keys.quantity) * value(line, keys.price), places) }));
  const subtotal = sum(lines.map((line) => line[keys.total]));
  const tax = taxMode === 'document' ? round(subtotal * (taxRate / 100), places)
    : taxMode === 'per_line' ? round(sum(lines.map((line) => round(float(line[keys.total]) * (value(line, keys.tax) / 100), places))), places) : 0;
  return { items: lines, subtotal, tax_amount: tax, total: round(subtotal + tax, places) };
}
