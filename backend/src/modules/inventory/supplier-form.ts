import { Prisma } from '@prisma/client';
import { nullable, oneOf, required, sometimes, string, text, validForm } from '../../common/fields';

const FIELDS = ['name', 'phone', 'email', 'contact_person', 'category', 'address', 'notes', 'status', 'kind', 'tax_number', 'commercial_register'];

/** The supplier form, which the stock and the accounts both have. */
export async function supplierForm(): Promise<Prisma.suppliersUncheckedUpdateInput> {
  const [short, long] = [nullable(string(50)), nullable(string(255))];
  const body = await validForm({
    name: required(string(255)), phone: short, email: nullable((value, label) => (/^[^\s@]+@[^\s@]+$/.test(text(value)) ? null : `صيغة ${label} غير صحيحة.`), string(255)), contact_person: long, category: long, address: long, notes: nullable(string()),
    status: required(oneOf('active', 'inactive')), kind: sometimes(oneOf('supplier', 'subcontractor')), tax_number: short, commercial_register: short,
  });
  return Object.fromEntries(FIELDS.filter((key) => key in body).map((key) => [key, body[key]]));
}
