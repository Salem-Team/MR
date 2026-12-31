# Migration progress

Statuses: NOT STARTED, IN PROGRESS, IMPLEMENTED, TESTED, VERIFIED, BLOCKED.
VERIFIED here means: the same requests gave the same answers from Laravel and NestJS. It does not mean production data or production load.

| Item | Status | Evidence |
|---|---|---|
| Audit | IMPLEMENTED | `MIGRATION_AUDIT.md` |
| Schema on PostgreSQL 16 | TESTED | 387 migrations, 208 tables |
| Production data on PostgreSQL | BLOCKED | Needs a copy of production data |
| Prisma schema | IMPLEMENTED | Read from the database. CHECK constraints stay in the database only |
| Gateway to Laravel | TESTED | Pages, assets, sign-in and four signed-in screens through NestJS |
| Company by host | VERIFIED | `test/parity/companies.mjs`, 8 checks, screens included |
| API token check | VERIFIED | Valid, expired, wrong, malformed and missing tokens |
| Permission check | VERIFIED | 10 kinds of user on the branches routes |
| Website sign-in, sign-out, remember me, sessions | VERIFIED | `test/parity/web.mjs`. Sessions, cookies and the account lock are shared with Laravel both ways, in files and on a small Redis stand-in. No real Redis server was tried |
| Website two-step sign-in | TESTED | Code, reuse, recovery code, five tries a minute. Not comparable: Laravel skips the step (see below) |
| Roles, permissions and user-access screens | VERIFIED | `test/parity/web.mjs`: 4 kinds of user, 3 kinds of request, then every row both systems wrote |
| API sign-in and refresh tokens (`/api/auth/*`) | NOT STARTED | Laravel still does this |
| Forgot and reset password, confirm password, two-step setup, invites | NOT STARTED | Laravel still does this |
| Branches API: list, create, update, delete | VERIFIED | `test/parity/branches.mjs`, 83 checks |
| Branches API: show one | BLOCKED | Returns custody totals. Moves with custody |
| Branches screens | VERIFIED | `test/parity/hr.mjs`: 9 kinds of user, then every row both systems wrote |
| Departments screens | VERIFIED | Same test, saving from the HR settings screen included |
| Employees screens: list, file, create, edit, delete, end and resume service | VERIFIED | Same test. Job titles, roles, shifts, work sites and notifications are compared row by row |
| Pay preview and employee statement | VERIFIED | Same test, for monthly, daily, hourly and custom pay, and once more with absence deduction, holidays and other insurance rates on. December 2026 only: other months were not run |
| Employee documents (upload, open, delete), Excel import, exports | NOT STARTED | Laravel still does this |
| Inertia responses and shared page data | VERIFIED | Pages, partial reloads, redirects, error screens, old-version reload. `test/parity/web.mjs` |
| Sales screens: deals, client overview, lists of choices, sales teams, handing out new clients, follow-up statuses, client form, journey stages | VERIFIED | `test/parity/crm.mjs`: up to 18 kinds of user, then every row both systems wrote |
| Client screens: list, file, create, edit, assign, qualify, follow-up, notes, journey steps, inspection card, portal password | VERIFIED | Same test |
| Client's bill of quantities and its columns | VERIFIED | Same test. Totals and column rights also in the unit tests |
| Clients: delete, restore, import, export, file upload, change and delete, the steps that take a file or finish a stage (`workflow/complete`, `workflow/fields`, `price3d-paid`, `offer-sent`), saving the inspection card, PDF and Excel files, the accounts guide | NOT STARTED | Laravel still does this |
| Inventory screens: overview, items, warehouses, movements, transfers, damage, yearly counts, returns, shortages, supply orders, suppliers and their payments, and the nine reports | VERIFIED | `test/parity/inventory.mjs`: up to 9 kinds of user, then every row both systems wrote, stock and ledger included. Two checks for NestJS alone: another company sees nothing, and five people taking the same stock at once never take more than there is |
| Ledger entries made by the stock and by supplier payments, with their reversal and the opening of a new year's periods | VERIFIED | Same test. Entries by hand are compared with the finance screens below |
| Inventory: adding or editing an item from its own screen (sent as files), Excel import, export and templates, receiving a supply order, adding a shortage, assets | NOT STARTED | Laravel still does this |
| Finance overview and reports: trial balance, general ledger, balance sheet, income statement, cash flow, receivables, payables, client statement, expenses, project profitability, revenue, cost centers, analyses, branches, custom | VERIFIED | `test/parity/finance.mjs`: up to 9 kinds of user, ten spans of days, each branch, a user kept to one branch, one who may not see money, and another company |
| Chart of accounts with its analyses and log, entries by hand (write, approve, post, reverse), periods and closing a year, cost centers, budgets | VERIFIED | Same test: every form with good and bad input, then every row both systems wrote, balances and audit log included |
| Invoices (tax invoices too), payments, expenses, banks and treasuries, transfers between them, with their ledger entries, currency differences and the dashboard figures they feed | VERIFIED | Same test: up to 9 kinds of user, good and bad forms, foreign currency, advances, custodies, suppliers and closed periods, then every row both systems wrote. For NestJS alone: six payments at once never take more than the invoice has left, one form sent four times is one payment, and the money of each day on the dashboard follows the payments |
| Invoices, payments and expenses sent with a file, invoice attachments, printed invoices | NOT STARTED | Laravel still does this |
| Other finance papers: credit notes, price quotes, vouchers, cheques, bank instruments, reconciliations, liabilities, progress claims, petty cash, government invoices, supplier invoices, AI CFO | NOT STARTED | Laravel still does this, their entries in the ledger too |
| Finance: Excel and PDF in and out, templates, an entry made from a paper (`journal-entries/from-transaction`), accounts and analyses made from the bill of quantities | NOT STARTED | Laravel still does this |
| The rest of HR, Work, Site, other modules | NOT STARTED | |
| Jobs, schedule, real time, exports | NOT STARTED | |
| Swagger and `API_DOCUMENTATION.md` | NOT STARTED | `API_INVENTORY.md` lists the current routes |
| Security review, load test, Docker, restore test | NOT STARTED | |

## Different from Laravel on purpose

- A terminated, suspended or inactive user's token stops working (401 instead of 200).
- A user without a tenant is refused unless super admin.
- A manager from another tenant is refused when saving a branch.
- Accounts with two-step verification are asked for the code on the website. Laravel signs them in with the password alone: `FortifyServiceProvider::authenticateUsing` does not load `two_factor_secret`, so Fortify thinks there is none.
- Someone without the permission gets "not allowed" for a missing role or user. Laravel answers "not found", which tells them what exists.
- Ids that are not numbers, and lists sent instead of text, get a message naming the field. Laravel answers 500.
- A notification link starting with `/\` is dropped, because browsers open it as another site.
- The device list stores the session's final id. Laravel stores the id from before it changes, so its rows never match a session.
- "Remember me" keeps one token per account. Laravel makes a new one at every such sign-in, which ends it on the other devices. Signing out still ends it everywhere.
- Every answer carries the protection headers. Laravel leaves them out when it refuses a request early.
- Laravel falls back to files when Redis is down. NestJS answers with an error.
- Employee lists, files and choices (manager, department, shift, site, cost centre, plan) show one company only. Laravel filters some of them and not others.
- The branch and employee screens get only the columns they show. Laravel also sends the browser every column of each person: address, insurance number and more.
- The employee edit form gets the joining date in a form it can send back. Laravel sends "2024/2/1 12:00 ص" and refuses that same text on saving.
- Ending or resuming an employee's service follows the branch rule. Laravel lets a branch manager do it to another branch's employee.
- An email that differs only in capital letters counts as used. Laravel compares it as written on PostgreSQL.
- A blank filter in the address shows everything. Laravel searches for an empty value.
- Refusing an employee's statement uses the usual "not allowed" screen. Laravel's refusal has no words.
- The client list, the client form and its choices show one company's staff only. Laravel also lists other companies' staff kept in the same database.
- The client form no longer sends the client's branch, status and people a second time with every column. No screen reads them.
- The numbers above the client list are counted on every visit. Laravel keeps them for two minutes.
- Dates are accepted as year-month-day, with or without a time. Laravel also takes English phrases such as "tomorrow".
- `/api/v1/branches/{not a number}` still goes to Laravel, which answers 500.
- Items of the stock, and all that is done with them, belong to one company. Laravel keeps no company on an item and does not look at it. NestJS saves it on new items. Older items without one are placed by their warehouse; those without a warehouse either are seen by every company in the same database.
- An item or warehouse that was deleted or belongs to another company gives a message on the field. Laravel accepts some and answers 500 for others.
- A new item and its first quantity are saved together or not at all. Laravel can leave the item without its quantity.
- An item without a warehouse cannot be shared out, and an approved count cannot be changed: both say so on the form. Laravel shows a bare error page.
- Approving damage of a deleted item says the stock is not enough. Laravel answers 500.
- An asset on an item's screen carries its user's name and email only. Laravel sends every column of the asset and the user.
- The audit log has one row for a new ledger entry and one for posting it. Laravel adds rows for totals still being added up.
- The report's groups put a group without prices last, as on MySQL. Laravel on PostgreSQL puts it first.
- Choices of warehouses are read on every visit. Laravel keeps them for five minutes.
- The chart of accounts, petty cash, reconciliations and government invoices in the finance screens and reports are one company's own, with the accounts shared by all. Laravel also shows those of other companies kept in the same database.
- A new account and its analyses carry the company's id. Laravel leaves it empty, so such an account is seen by every company in that database and is passed over when a period closes.
- The entry that closes a year has no branch of its own; its lines keep theirs. Laravel gives it the branch of whichever line the database returns first.
- A bad day in a report's address counts as not sent. Laravel answers 500 for some.
- A number of a period that another company already uses, and an analysis placed under a wrong one, are said on the form. Laravel answers 500 or a bare 422.
- The list of entries gets only the columns it shows. Laravel also sends the browser every column of the people who wrote and posted each entry. The list of periods sends the name of who closed one, and no more.
- Days past due count calendar days. Laravel loses a day when the clocks change in between.
- A reversal is written and posted in one step, so the audit log shows its final period from the start.
- The list of periods is read on every visit. Laravel keeps it for a while.
- Rows that Laravel returns in any order come by code or id.
- A payment that is changed or deleted moves the dashboard's money of that day. Laravel forgets most of these.
- A client, contract, project or department of another company is refused on an invoice or an expense. Laravel accepts some of them.
- Two banks on one account, one of them in another branch: a user kept to one branch sees the bank's own balance. Laravel shows that user the money of both as if it were one bank's.
- A bank saved with an empty balance keeps the balance it has, and an empty opening balance or tax rate counts as zero. Laravel answers 500.
- The invoice form gets five columns of each contract. Laravel also sends every column of its client. No screen reads them.
- The numbers above the invoices are counted on every visit. Laravel keeps them for two minutes.
- The next number of a paper skips one that another company in the same database already has. Laravel answers 500.
- Papers without the date they are sorted by come first going up and last going down, as on MySQL. Laravel on PostgreSQL does the opposite.

## Laravel faults kept as they are

Salaries are still made in Laravel, so the preview must show the same amount. Fix these there first, then here.

- An unpaid leave that runs past the end of the month deducts one day too many (`PayrollCalculationService`, leave days). Here: `PayrollService.unpaidLeave`.
- Saving an employee's form removes permissions that were blocked for that person (`!slug`), so they get them back. Here: `EmployeeFormReader`.

Stock:

- The transfers screen shows filters that do not filter.
- After a count is approved its screen keeps the approve button until it is opened again. That is in the page itself (`StockCounts/Show.vue`). A second approval is refused.

## Known limits

- Whoever may change a client's data but not the portal password gets "not allowed" for sending a password after the other changes are saved, as in Laravel.
- Browser push notices are not sent for what is done on the moved screens. The notice inside the system is.

- The rate limit counts per process and apart from Laravel's.
- API requests signed in by browser session go to Laravel even on finished routes.
- The page around each screen (scripts, colours, company name) is read from Laravel's sign-in page every 30 seconds, so screens stop if Laravel is down.
- Client portal users, file uploads and sessions holding PHP objects go to Laravel, even on moved screens.
- Without `APP_KEY`, NestJS leaves every screen to Laravel. With it, `APP_KEY`, the storage folder, session, cookie, cache, Redis and login limit settings must be the same as Laravel's (`backend/.env.example`), and both must run as the same system user to share the storage folder.
- Role names and permissions are shared by everyone in one company database, and the roles screen lists all its users, as in Laravel.
- NestJS refuses to start if adaptive security, sliding tokens or token fingerprinting is on, because it does not support them yet. Its environment must match Laravel's.
- Laravel must list `127.0.0.1` in its trusted proxies, or it logs NestJS as the visitor's address.
- `npm audit` reports 4 high findings, all inside the Prisma 6 command-line tool (`deepmerge-ts`, `effect`). The fix is Prisma 8, outside the requested version.
- A closed month and a missing ledger account stop a stock movement or a payment, as in Laravel.
- The stock comparison ran on December 2026 data, with trial rows only.
- Closing a year is compared on two trial years only, 2025 and 2026. No real year was closed.
- The finance comparison ran on 31 December 2026 with trial rows only.
- Saving an invoice or a payment in NestJS does not tell open calendars and dashboards at once, nor prepare the dashboard's snapshots. They show it when opened or refreshed.
- A payment form sent twice is not noted in Laravel's log file.

## Checks after each step

```bash
cd backend && npm run lint && npm test
```

The comparison needs both systems on one throwaway database filled by `test/parity/seed.php`:

```bash
cd backend && LARAVEL_URL=http://127.0.0.1:8000 NEST_URL=http://127.0.0.1:3001 PARITY_FILE=parity.json npm run test:parity
```

The screens need two fresh copies of that database, after `test/parity/seed-web.php`: one for a reference Laravel, one shared by NestJS and a second Laravel. Both Laravels need `RESILIENCE_FORTIFY_LOGIN_PER_MINUTE` and `RESILIENCE_LOGIN_POST_IP_PER_MINUTE` raised to 200 or more, and so does NestJS:

```bash
cd backend && LARAVEL_URL=http://127.0.0.1:8010 LARAVEL_DB=postgresql://.../reference NEST_URL=http://127.0.0.1:3001 LIVE_URL=http://127.0.0.1:8000 NEST_DB=postgresql://.../shared WEB_PASSWORD=... npm run test:parity:web
```

The branch, department and employee screens use the same variables on two more fresh copies, which also have `test/parity/seed-hr.sql` (`psql <database> -f test/parity/seed-hr.sql`):

```bash
cd backend && ... npm run test:parity:hr
```

The client and sales screens need two more fresh copies, which also have `test/parity/seed-crm.sql` after `seed-hr.sql`. `ONLY=form,boq` runs some parts, so that they can run side by side on their own copies. PostgreSQL needs `max_connections` above 100 for that:

```bash
cd backend && ... npm run test:parity:crm
```

The inventory screens need two more fresh copies, which also have `test/parity/seed-inventory.sql` after `seed-crm.sql`. `ONLY=items` and the like run some parts:

```bash
cd backend && ... npm run test:parity:inventory
```

The finance screens need two more fresh copies, which also have `test/parity/seed-finance.sql` after `seed-inventory.sql`. `ONLY=statements,branch` and the like run some parts:

```bash
cd backend && ... npm run test:parity:finance
```
