import { Prisma } from '@prisma/client';
import { nullable, oneOf, required, Rule, sometimes, string, text, validForm } from '../../common/fields';
import { only } from './stock-sheets.service';

const FIELDS = ['name', 'phone', 'email', 'contact_person', 'category', 'address', 'notes', 'status', 'kind', 'tax_number', 'commercial_register'];

/** The supplier form, which the stock and the accounts both have. `some`: a row of a sheet changes only the fields it fills in. */
export async function supplierForm(some = false): Promise<Prisma.suppliersUncheckedUpdateInput> {
  const [short, long] = [nullable(string(50)), nullable(string(255))];
  const rules: Record<string, Rule> = {
    name: required(string(255)), phone: short, email: nullable((value, label) => (/^[^\s@]+@[^\s@]+$/.test(text(value)) ? null : `صيغة ${label} غير صحيحة.`), string(255)), contact_person: long, category: long, address: long, notes: nullable(string()),
    status: required(oneOf('active', 'inactive')), kind: sometimes(oneOf('supplier', 'subcontractor')), tax_number: short, commercial_register: short,
  };
  const body = await validForm((sent) => (some ? only(rules, sent) : rules));
  return Object.fromEntries(FIELDS.filter((key) => key in body).map((key) => [key, body[key]]));
}
