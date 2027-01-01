# How the NestJS system is built

## Parts and what they lean on

Counted from the imports in `backend/src/modules`, the most used first. `clients`, `finance`, `inventory` and `work` lean on each other, because a payment, a movement of stock and a stage of a client's journey are written in one transaction. They cannot be cut into separate services without giving that up.

| Part | Lines | Uses |
|---|---|---|
| account | 399 | clients, inventory, roles |
| api | 1,098 | work, clients, hr, roles, finance, inventory |
| assets | 351 | clients, inventory, finance |
| branches | 275 | none |
| calendar | 374 | clients, finance, inventory, work, crm |
| clients | 4,162 | crm, work, finance, inventory |
| crm | 1,058 | clients, work |
| dashboard | 338 | finance, inventory, clients, technical-office, crm |
| exports | 396 | clients, work, finance, hr, inventory |
| finance | 10,659 | clients, inventory, work, roles, crm, qr |
| hr | 6,333 | finance, inventory, clients, roles, work |
| imports | 555 | clients, roles, work, hr, finance, inventory |
| inventory | 2,428 | clients, finance |
| kpis | 413 | clients, work, inventory |
| platform | 339 | hr |
| qr | 397 | calendar, clients, inventory |
| reports | 429 | finance, inventory, clients, work |
| roles | 821 | none |
| site | 1,195 | clients, inventory, roles, finance |
| support | 323 | clients, inventory, work |
| system | 773 | finance, clients, inventory, work, roles, crm |
| technical-office | 529 | clients, inventory |
| work | 4,395 | clients, inventory, finance, crm |

Shared by all: `common` (dates, numbers, log, request context), `prisma` (databases, tenant filter, turns), `tenancy` (which company a host is), `auth`, `web` (the page around the screens), `legacy` (what goes to Laravel), `jobs`.

## Keeping companies apart

1. The host names the company, and each company has a database of its own. Nothing a browser sends can choose another.
2. Inside a database that several companies share, `TenantPrisma` adds the company and "not deleted" to every query. Raw SQL goes through the scopes of each part.
3. `test/guard/isolation.mjs` proves it: it gives one company numbers that the other asks for, on every address. The answer has to be the same, letter for letter, as for a number that does not exist, and nothing of theirs may change.

**Row level security in PostgreSQL: not turned on.** With a database per company it guards nothing more. In a shared database it would need the company set on every connection of Prisma's pool, inside a transaction for each request, and Laravel would need the same or it would see no rows at all. Decide on it only if companies are to share a database after Laravel is gone. Until then sharing one is not advised: roles and permissions are common to all companies in it, and two cannot have the same fiscal year (see below).

## Work that happens at once

- Numbers of papers, posting to the books and moving stock take turns (`prisma/queue.ts`): PostgreSQL holds the next one until the first has finished. Payments of different invoices wait for each other only while the books are written.
- A payment carries a key, unique per company. Sent twice, it is one payment.
- A posted entry that does not balance is refused by the database itself when its transaction ends, whoever writes it, Laravel included.
- `test/guard/races.mjs` does all of this with many requests in the same instant, and then checks the books.

## Money

- Columns are `numeric`; no column of the database is a float. Sums over ledgers are made by PostgreSQL, in exact decimals.
- Single amounts are worked out in JavaScript numbers and rounded as PHP's `round()` does, so that both systems give the same figure. Percentages of up to 1,000,000,000 came out exact in 4,000,000 tries. An amount times an exchange rate differs from exact decimals by one cent about 2 times in a million below 1,000,000, and 35 times in a million below 10,000,000. PHP 8.3 gave the same figure as NestJS in all 400 such cases tried.
- To change that, decide it first, then change both systems at once, or the comparison with Laravel stops meaning anything.

## Workflows

For most papers the database refuses any other state; for salaries, claims, leaves and stock counts only the code does. A move from the wrong state is refused wherever Laravel refuses it, and the suites in `test/parity` compare each move with Laravel's, for people with and without the permission.

| Paper | States | Moves and permission |
|---|---|---|
| Ledger entry | draft → posted; undone by a reversing entry, never deleted once posted | `finance.journal_entries.edit` |
| Fiscal period | Open → Closed → Open | close: `finance.fiscal_periods.close`; reopen: `finance.fiscal_periods.post_closed` |
| Invoice | draft, sent, partially_paid, paid, overdue, cancelled | follows its payments |
| Expense | draft, pending → approved or rejected → paid | `finance.expenses.*` |
| Petty cash | pending → approved or rejected → reimbursed | `finance.petty_cash.approve` |
| Custody | pending_accountant_approval → pending_admin_approval → approved → closed or settled; rejected at either | the accountant, then the administrator |
| Progress claim | draft → submitted → approved; cancelled | `finance.progress_claims.edit`, `.approve` |
| Leave, overtime, permission | pending → approved or rejected; cancelled | `hr.*.approve` |
| Salary advance | pending_hr_review → pending_admin_review → approved → disbursed → repaid; rejected at either | `hr.salary_advance.approve` |
| Salary | pending → approved → paid; cancelled | `hr.salaries.approve`, `.delete` |
| Supply order | requested → ordered → received; cancelled | see below |
| Stock count, damage | written → approved, which moves the stock | `warehouses.count.approve`, `warehouses.damage.approve` |
| Contract | draft → active → completed, cancelled, expired | `work.contracts.edit` |
| Project | planning, in_progress, on_hold, completed, cancelled | `work.projects.edit` |

**Odd, kept as in Laravel:** ordering and receiving a supply order from the accountant's queue needs only `finance.price_quotes.view`, although receiving adds stock and a debt to the supplier. The owner should say which permission it needs.

## Who did what

Changes are kept in `audit_logs` with who, what, when, the company, the network address, and the values before and after. The suites compare every row of it with Laravel's. It is written after the change is saved, as in Laravel: if writing it fails, the change stays and the fault goes to the log.

## Waiting for the owner's approval

None of these was done. Each could refuse or remove rows that exist, so each needs a look at production data first.

| What | Why |
|---|---|
| Foreign keys for 144 columns that name a row without one | `npm run check:data` lists the rows that would break them |
| Deleting a company or a user deletes its invoices, payments and entries with it (`on delete cascade`) | Should be refused instead |
| `fiscal_periods` allows one period per year and number in a database, whatever the company; 54 unique rules ignore the company | Only matters if companies share a database |
| A rule that no ledger line is below zero or has both sides | Old entries may break it |
| Times are kept as Cairo's clock without a zone | In October one hour happens twice. Changing it touches every table and both systems |
