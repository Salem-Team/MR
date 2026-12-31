import { context, currentUser } from '../../common/context';
import { Check, every, integer, nullable, oneOf, required, Rule, text } from '../../common/fields';
import { PAY_METHODS } from '../finance/paper-form';
import { LedgerService, NON_CASH } from '../finance/ledger.service';

export const method = nullable(oneOf(...PAY_METHODS, 'other'));
/** One of the company's active banks. On a form it is needed when the way of paying goes through a bank and there are several. */
export async function bankRule(ledger: LedgerService, paying?: string): Promise<Rule> {
  const banks = (await ledger.linked(context().db, currentUser().tenantId, 'bank')).map((bank) => String(bank.id));
  const known: Check = (value, label) => (banks.includes(text(value)) ? null : `قيمة ${label} غير مدعومة.`);
  return (paying !== undefined && NON_CASH.includes(paying) && banks.length > 1 ? required : nullable)(every(integer, known));
}
