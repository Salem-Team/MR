# Migration progress

Statuses: NOT STARTED, IN PROGRESS, IMPLEMENTED, TESTED, VERIFIED, BLOCKED.
VERIFIED here means: the same requests gave the same answers from Laravel and NestJS. It does not mean production data or production load.

| Item | Status | Evidence |
|---|---|---|
| Audit | IMPLEMENTED | `MIGRATION_AUDIT.md` |
| Schema on PostgreSQL 16 | TESTED | 387 migrations, 208 tables |
| Production data on PostgreSQL | VERIFIED | Live since 2 January 2027. Every cell compared at the switch |
| Prisma schema | IMPLEMENTED | Read from the database. CHECK constraints stay in the database only |
| Gateway to Laravel | TESTED | Pages, assets, sign-in and four signed-in screens through NestJS |
| Company by host | VERIFIED | `test/parity/companies.mjs`, 8 checks, screens included |
| API token check | VERIFIED | Valid, expired, wrong, malformed and missing tokens |
| Permission check | VERIFIED | 10 kinds of user on the branches routes |
| Website sign-in, sign-out, remember me, sessions | VERIFIED | `test/parity/web.mjs`. Sessions, cookies and the account lock are shared with Laravel both ways, in files and on a small Redis stand-in. No real Redis server was tried |
| Website two-step sign-in | TESTED | Code, reuse, recovery code, five tries a minute. Not comparable: Laravel skips the step (see below) |
| Roles, permissions and user-access screens | VERIFIED | `test/parity/web.mjs`: 4 kinds of user, 3 kinds of request, then every row both systems wrote |
| Branches API: list, create, update, delete | VERIFIED | `test/parity/branches.mjs`, 83 checks |
| Branches API: show one | BLOCKED | Returns custody totals. Moves with custody |
| Branches screens | VERIFIED | `test/parity/hr.mjs`: 9 kinds of user, then every row both systems wrote |
| Departments screens | VERIFIED | Same test, saving from the HR settings screen included |
| Employees screens: list, file, create, edit, delete, end and resume service | VERIFIED | Same test. Job titles, roles, shifts, work sites and notifications are compared row by row |
| Pay preview and employee statement | VERIFIED | Same test, for monthly, daily, hourly and custom pay, and once more with absence deduction, holidays and other insurance rates on. December 2026 only: other months were not run |
| Inertia responses and shared page data | VERIFIED | Pages, partial reloads, redirects, error screens, old-version reload. `test/parity/web.mjs` |
| Sales screens: deals, client overview, lists of choices, sales teams, handing out new clients, follow-up statuses, client form, journey stages | VERIFIED | `test/parity/crm.mjs`: up to 18 kinds of user, then every row both systems wrote |
| Client screens: list, file, create, edit, assign, qualify, follow-up, notes, journey steps, inspection card, portal password | VERIFIED | Same test |
| Client's bill of quantities and its columns | VERIFIED | Same test. Totals and column rights also in the unit tests |
| Inventory screens: overview, items, warehouses, movements, transfers, damage, yearly counts, returns, shortages, supply orders, suppliers and their payments, and the nine reports | VERIFIED | `test/parity/inventory.mjs`: up to 9 kinds of user, then every row both systems wrote, stock and ledger included. Two checks for NestJS alone: another company sees nothing, and five people taking the same stock at once never take more than there is |
| Ledger entries made by the stock and by supplier payments, with their reversal and the opening of a new year's periods | VERIFIED | Same test. Entries by hand are compared with the finance screens below |
| Finance overview and reports: trial balance, general ledger, balance sheet, income statement, cash flow, receivables, payables, client statement, expenses, project profitability, revenue, cost centers, analyses, branches, custom | VERIFIED | `test/parity/finance.mjs`: up to 9 kinds of user, ten spans of days, each branch, a user kept to one branch, one who may not see money, and another company |
| Chart of accounts with its analyses and log, entries by hand (write, approve, post, reverse), periods and closing a year, cost centers, budgets | VERIFIED | Same test: every form with good and bad input, then every row both systems wrote, balances and audit log included |
| Invoices (tax invoices too), payments, expenses, banks and treasuries, transfers between them, with their ledger entries, currency differences and the dashboard figures they feed | VERIFIED | Same test: up to 9 kinds of user, good and bad forms, foreign currency, advances, custodies, suppliers and closed periods, then every row both systems wrote. For NestJS alone: six payments at once never take more than the invoice has left, one form sent four times is one payment, and the money of each day on the dashboard follows the payments |
| Suppliers and their invoices, liabilities, cheques, bank instruments, client and subcontractor claims, vouchers | VERIFIED | Same test: up to 9 kinds of user, good and bad forms, then every row both systems wrote |
| Credit notes, price quotes with the redirects of old estimates and proposals, the accountant's queue, petty cash, government invoices, reconciliations with the bank's statement, settlement files with their invoices and payments | VERIFIED | Same test. For NestJS alone: another company's petty cash, government invoices, reconciliations and files are neither shown nor changed |
| Financial assistant (AI CFO) and its alerts | VERIFIED | Same test, with Laravel started on `test/parity/whole-months.php` (see below) |
| Attendance, corrections, live map, shifts, work sites | VERIFIED | `attendance.mjs`: 392 checks against Laravel, 0 differences |
| Leaves, overtime, permissions, short leaves | VERIFIED | `leaves.mjs`: 0 differences in 544 checks against Laravel |
| Salaries, salary adjustments, advances and their entries | VERIFIED | `salaries.mjs`: 0 differences in 728 checks against Laravel, entries, vouchers and bank balances included |
| Job titles with their roles, award types, awards, penalties, leave types, insurance and its plans, salary templates, training with its budget, recruitment, HR settings, the 20 HR reports, the HR overview | VERIFIED | `hr-rest.mjs`: 0 differences in 1,003 checks against Laravel, or only those listed below |
| Projects: the list, a project with its stages, design cards, contract, frozen estimate, costs, materials and subcontractors; status, stages, design cards, freezing and pricing the estimate, deleting; and the management screens (overview, phases, execution, costs, reports) | VERIFIED | `work.mjs`: 0 differences in 738 checks against Laravel, or only those listed below. The rows written, the logs, the notices and the dashboard's counters are compared too |
| Tasks: the list, the board, a task, create, edit, delete, finish all, subtasks, finishing a task or a file, comments without files | VERIFIED | Same test |
| Contracts: the list with the 3D tab, a contract, its log, the pages of the forms, activating, opening its project, the payment schedule with the invoice and collection it makes, deleting, the text of BOQ and cost plus contracts with the company's own template, starting one from the client's journey, and turning a price quote into a contract | VERIFIED | `test/parity/contracts.mjs`: 0 differences in 550 checks, 10 kinds of user, then every row both systems wrote, entries, projects, deals, journeys and counters included. The company's name in the text: `companies.mjs` |
| Timesheets: the list, a record, writing, changing, deleting, approving and rejecting | VERIFIED | `test/parity/hours.mjs`: 0 differences in 418 checks (with roadmaps), 9 kinds of user, then every row both systems wrote. Hours from attendance at a project's site stay as they were moved with attendance |
| Roadmaps: the list, a roadmap with its phases, tasks and milestones, and adding, changing and deleting each of them but milestones, with progress climbing to the phase and the roadmap, and the three notices | VERIFIED | Same test |
| The website's management screens: contact details and branches, services, the title of the articles, who asked from an article, visitors' messages, the map of the screens, the heading of "who trusts us", our numbers, the texts of the home page with its features and steps, the footer | VERIFIED | `test/parity/site.mjs`: 0 differences in 497 checks, 9 kinds of user, then every row both systems wrote |
| Website: the lists of articles and of partners, and their pages for adding and editing | VERIFIED | Same test |
| Website, what visitors open: home page, services, branches, a service in a branch, articles with their filters, `sitemap.xml`, `robots.txt` | VERIFIED | `test/parity/public.mjs`: 0 unexplained differences in 248 checks, as a visitor and signed in, on a full and on an empty website, page layout included. The differences below are meant and named in the test |
| Website, what visitors send: the contact form and asking from an article, with the client each becomes, its journey, log and notices | VERIFIED | Same test, then every row both systems wrote. The contact form was also sent from the browser |
| Notifications: the bell, the list with its filters, reading one or all, deleting | VERIFIED | `test/parity/desk.mjs`: 0 differences in 335 checks, 8 kinds of user, then every row both systems wrote |
| Support tickets: the list, a ticket, opening, editing, answering, status, who follows it, deleting | VERIFIED | Same test |
| Indicators (KPIs): the list with a chosen time, an indicator, its report, periods, measurements, tasks and calculating, all ten kinds of rule | VERIFIED | Same test |
| Custodies: the list, my own, one with its history, the form, both approvals, closing, settling with two signatures, renewing, editing and deciding on expenses, the file of an employee, with their entries and vouchers | VERIFIED | `test/parity/custodies.mjs`: 0 unexplained differences in 345 checks, 8 kinds of user, then every row both systems wrote, entries and vouchers included |
| Calendar: its four views, own events, days of leave, attendance, shifts, projects, tasks, roadmaps, contracts, invoices, payments, quotes and follow-ups, what comes first, advice, adding, changing and deleting | VERIFIED | `test/parity/calendar.mjs`, 9 kinds of user, then every row both systems wrote. A partner gets the empty calendar that Laravel gives them |
| Fixed assets: list, page, adding, changing, handing out, taking back, moving, deleting, terms of depreciation, additions, posting a month | TESTED | `npm run test:parity:assets` |
| System log, and the list of deleted records | TESTED | `npm run test:parity:assets`, parts `logs` and `trash` |
| Technical office: studies, overview, shortages, a client's materials, asking for a supply order, changing, cancelling and receiving it | TESTED | `npm run test:parity:office` |
| QR codes: list, each code, statistics, adding, changing, deleting, cleaning, meetings, the page a phone lands on, and the picture itself | TESTED | `npm run test:parity:qr` |
| Own account: settings, security log, profile with its four tabs, name and phone, notification choices, browser notifications (subscribing), password, second sign-in step | TESTED | `npm run test:parity:account`: 0 differences in 311 checks against Laravel. |
| Errors and alerts of the system, errors that browsers report, alerts of the assistant, invitations, pages of errors, health checks | TESTED | Same test. |
| A client's journey with files or money: finishing a stage, the fields of a stage, money received for a visit, a 3D design and a stage, documents, the inspection card and its PDF; deleting, restoring and wiping clients, one or many | TESTED | `npm run test:parity:journey`: 0 unexplained differences in 224 checks, then every row both systems wrote. The PDFs were compared by headers and size only, not by eye |
| Bringing back a deleted record, all 30 kinds, with its entries, balances, reservations and counters | TESTED | `npm run test:parity:trash`: 0 unexplained differences in 127 checks, then every row both systems wrote |
| System settings: the hub, a page for each of the modules with its picture, how files are numbered, the stages of projects, the form of projects | TESTED | `npm run test:parity:settings`: 0 unexplained differences in 206 checks, then every row both systems wrote |
| التقارير العامة `/reports` (الموظفين، المرتبات، الحضور، الإجازات، المشاريع، المهام، المخزون، الأصول، الفروع، العهد، الملخص المالي، والقوائم المالية) | TESTED | `npm run test:parity:reports` (doors 128، people 66، work 45، money 107، better 7) |
| لوحة المتابعة `/dashboard` بيومها الحالي وبأي يوم فات (`?date=`)، و`/dashboard/updates` | TESTED | `npm run test:parity:dashboard`: 24 kinds of user, today and earlier days. |
| Forgot and reset password, invites | VERIFIED | `test/parity/passwords.mjs`, 46 checks |
| Page layout: name, colours, scripts, safety headers, `route()` names | VERIFIED | `test/parity/web.mjs` compares the whole page. Built here, no longer read from Laravel |
| Token API: `/api/auth/*`, `/api/v1/*`, `/api/tasks/*`, sync, health | VERIFIED | `test/parity/api.mjs` |
| Exports: Excel, CSV, PDF and print of every list and report | VERIFIED | `test/parity/exports.mjs`, `tables.mjs`, `people-sheets.mjs`, `stock-sheets.mjs`, and the finance and HR suites |
| Imports from Excel and their templates | VERIFIED | `test/parity/imports.mjs`, `people-sheets.mjs`, `stock-sheets.mjs` |
| Projects and contracts: saving with files, chat, print, PDF, mail | VERIFIED | `test/parity/project-forms.mjs`, `contracts.mjs`. Mail went to a stand-in server only |
| Finance papers: print, PDF, attachments, receipts, bank statement, entries from papers | VERIFIED | `test/parity/finance.mjs` |
| Client papers, offers, files, import | VERIFIED | `test/parity/crm.mjs`, `journey.mjs` |
| HR: certificates, reading a CV, documents, attachments | VERIFIED | `test/parity/hr-rest.mjs`, `leaves.mjs`, `documents.mjs` |
| Inventory pictures, files and templates | VERIFIED | `test/parity/inventory.mjs` |
| Website articles and partners with pictures | VERIFIED | `test/parity/site.mjs` |
| Client portal, partners' calendar excepted | VERIFIED | `test/parity/portal.mjs` |
| Scheduled jobs, notifications, browser push, live updates | TESTED | `test/parity/jobs.mjs`. No real push service and no real Reverb server were tried, nor the timer over a whole day |
| AI brain and autonomous pages | TESTED | `test/parity/account.mjs`, part `brain`. What each server says of itself is not compared |
| Operator's panel, subscriptions, closed addresses, making a new company | VERIFIED | `test/parity/panel.mjs`, 203 checks: a company made by each side has the same tables and rows |
| Everything together | VERIFIED | 1 January 2027: every comparison suite in `test/parity` was run after the gateway and the page layout had moved. Suites that differed were corrected (rules of the comparison, and test data made before new permissions or before midnight) and run again: no difference is left that is not listed here |
| Security review | TESTED | By reading: a route without a permission is refused, names put into SQL come from fixed lists, programs are started without a shell. No outside test was made. `npm audit`: 4 high findings, all inside Prisma's own tools |
| Addresses under `/hr` that no screen calls: balances, calendars and statistics, pending lists, files, bulk actions, shift assignments, people's access | TESTED | `npm run test:parity:hr-answers`: 612 checks by nine kinds of user, then every row both systems wrote |
| The API from our own pages by session, old addresses with other verbs than GET | TESTED | Same test. Another site's page is refused |
| Salaries of a month and balances of a year by hand | TESTED | `npm run test:parity:jobs`. `npm run job -- salaries --year=2026 --month=12 --dry-run`, `npm run job -- leave-balances --year=2027` |
| NestJS without Laravel | TESTED | `npm run guard:alone`: every page without an id opens without a fault, unknown addresses are not found |
| Companies kept apart | TESTED | `npm run guard:isolation`, last on 2 January 2027 with the HR and finance data in one database: 655 pairs of requests answered as for a row that does not exist, 321 lists without the other company's rows, 1,409 forms that could not name them, 110 tables with a row of each company. The other 52 are empty in the trial data, so their rows were not tried |
| Many people at once | TESTED | `npm run guard:races`, 9 checks: numbers, payments, cash, stock, posting |
| Money against exact decimals | TESTED | `backend/test/access.test.ts`; see "Money" in `ARCHITECTURE_NESTJS.md` |
| Who may open each address | TESTED | `backend/test/access.test.ts`: an address without a permission has to be on `test/open-routes.json` |
| Posted entries balance, enforced by the database | TESTED | Migration `2027_01_01_100000`, PostgreSQL only. It adds 12 indexes as well and changes no row |
| Log with request ids, readiness check | TESTED | `backend/src/common/log.ts`, `/nest/health/ready` |
| API description | IMPLEMENTED | `backend/openapi.json`, made from the routes. What a body holds is not described |
| Backup restored | TESTED | `deploy/restore-check.sh`, trial data only |
| Service, nginx, CI job | IMPLEMENTED | `deploy/`, `.github/workflows/ci.yml`. The service and nginx run the live sites since 2 January 2027. The CI job was not seen running |
| Production data | VERIFIED | Live since 2 January 2027 |
| Many people over time | TESTED | `npm run guard:load`, 40 people, 25 seconds, on a Mac. See "Hardening, 2 January 2027" |
| Website changes in the system log | TESTED | `backend/test/access.test.ts`, and real requests on a trial server |
| Docker, real Redis | NOT STARTED | |

## Hardening, 1 January 2027

Read next: `ARCHITECTURE_NESTJS.md`, `LEGACY_AUDIT.md`, `DEPLOYMENT_NESTJS.md`.

Found by the new checks and put right in NestJS:

- An administrator could open and change the permissions of another company's user when both share a database. **Laravel still allows it** (`app/Http/Controllers/HR/UserAccessController.php`).
- Of 12 invoices made in the same instant 11 failed, as did expenses: they took the same number. They take turns now.
- `/leads` failed for a company without journey stages, and the board of tasks failed above about 30,000 tasks.

Speed, 254 pages, one person, 20,000 clients, 30,000 invoices, 50,000 payments, 110,000 entries, 40,000 tasks, on a Mac:

| | Before | After |
|---|---|---|
| Half of the pages under | 23 ms | 21 ms |
| 95% under | 551 ms | 370 ms |
| `/reports/projects/tasks` | 1,898 ms | 483 ms |
| `/reports/projects/performance` | 1,836 ms | 326 ms |
| `/projects/execution` | 1,770 ms | 625 ms |
| `/projects/overview` | 1,688 ms | 914 ms |
| `/projects/phases` | 1,687 ms | 366 ms |
| `/work/tasks/kanban` | failed | 1,533 ms, 42 MB |

The comparison with Laravel was run again after these changes, 240 parts. 218 were equal at once. The other 22 were run again and agree. The causes: a second passing between two answers, set-up rows that the new balance guard refused, a wrong trial database, the roles screen above, and lists for which Laravel asks no order. `LOOSE=1` lets the last kind through and prints where: the project reports, the tasks report, equal names on `/roles`. Laravel's list of contracts is cut into pages without any order, so what a page holds is chance there; NestJS orders it by number.

Run apart from those 240, and equal as well: the operator's panel with new companies (203 tests), signing in with roles (320), the timed jobs (15), several companies behind one server (91). In one of three runs of the sign-in suite Laravel once sent a signed-in visitor to `/login`; NestJS answered properly, the cause in Laravel was not looked for, and the other two runs were equal throughout.

After the last addresses moved, everything was compared again: 240 parts and the HR answers above, equal once rows that Laravel sends without a fixed order are matched by their id. Apart from those: sign-in 320, operator's panel 203, companies 91, timed jobs and hand-run commands 17, races 9. Keeping companies apart passed on two databases; on the HR data nothing leaked, but only 48 of its 161 addresses hold a row, under the 50 the check asks for, so it counts as not proven there.

## Hardening, 2 January 2027 (release 1.8.46)

- **The system log missed the changes made through the website.** Laravel writes a `web_request` row for each one; NestJS did so for sign-ins only. Every suite in `test/parity` leaves these rows out of its comparison, so none of them said so. The live log lacks them from the switch on 2 January until release 1.8.46; the service's own log still has the method, address, status and user of each request. Written now by `AuthGuard.logChange` with Laravel's own exceptions, refused requests included.
- **Saving an employee's form gave back the permissions blocked for that person**, in both systems. Blocks are kept now, and lifted only when the permission is newly picked. Blocks lost by earlier saves do not come back: look over the people who should have some.
- A changed role, state or own permission writes an `access_updated` row with what it was before, from the employee's form and from the access screen. NestJS only.
- `guard:isolation` needs `RESILIENCE_WEB_THROTTLE_USER_PER_MINUTE` and `RESILIENCE_WEB_THROTTLE_PER_MINUTE` raised far up, or it is held back and proves nothing.

Load, one NestJS process, 40 people with half a second between pages:

| Data | Pages a second | Half under | 95% under |
|---|---|---|---|
| Trial rows, about the size of the company today | 69 | 52 ms | 241 ms |
| `volume.sql`, years of work | 21, and 8 on a run while the computer was busier | 1.4 s | 3.0 s, and 9.1 s |

With years of data and 10 people, 95% came under 1.0 s. What fills up first is the one processor NestJS runs on. Before the company grows to that, move the limits and page layout to Redis and run more than one process. One person alone on the same data: 259 pages, half under 26 ms, 95% under 377 ms, the slowest 1.6 s.

The comparison with Laravel was not run again after these changes.

## Trial on the server with a copy of the company's data, 1 January 2027 (release 1.8.36)

Every page that is only read was opened as each of the 14 users on Laravel with MySQL and on NestJS with PostgreSQL. The live site stays on Laravel.

- Fixed: NestJS hid petty cashes, reconciliations, government invoices and clients that name no company. Laravel shows them in the finance screens.
- Fixed: the dashboard of somebody limited to their own clients counted too many new and late ones.
- Money reports were equal for the administrator. No other user of the company may open them, in either system.
- NestJS is stricter on purpose: `/api/v1/tasks` gives an employee only the tasks of their own projects, and somebody limited to a branch cannot name a client of another branch even if that client names no company.
- Laravel asks for no order in some lists (contracts, project and task reports, the people of a role), and PostgreSQL then returns them as it likes. `LOOSE=1` compares those without their order.
- Exported files, all 14 users and the second company: the Excel and CSV files hold the same cells, but for the time of attendance, where Laravel also writes the day the file was made. An item's price or rate of zero was left empty; it is written as 0 now. Three printed lists come from Chromium here and from DomPDF in Laravel. The amount in words is missing from Laravel's papers on this server, because its PHP has no `intl`.
- PDF files came out incomplete in both systems, about one print in four of a contract: Chromium printed before the fonts inside the page were ready, so words were missing or in another font. Both now pass `--virtual-time-budget=10000`; 60 prints of four pages, and 12 downloads of three papers from each system, all held every word.
- Scheduled jobs: 13 were run on both for both companies and wrote the same rows and notifications, each once. The backup was made, restored into an empty database, and no table differed in its number of rows. NestJS's own timer ran for six minutes and told each person once. Laravel's commands for the second company were pointed at its database by hand, so their links carry the main address.
- Mail: contracts, offers and the critical alert were sent by both to a mail box on the server itself. Same addressee, subject, words, files and pages. The sender's name came from the settings here and from the company's brand in Laravel; it is the brand now.
- Not tried: a real mail server, a real push (nobody has turned push on), Telegram, load, the timer over a whole day.

## Releases 1.8.30 to 1.8.33, moved on 1 January 2027

Laravel's `main` moved on while the work here went on. Its four releases are merged, and what they added is in NestJS:

- Refusing many requests at once: leaves, overtime, permissions, short leaves, salary adjustments, advances, attendance corrections, training.
- A leave asked for somebody else, by their manager or by whoever sees all leaves.
- An employee asks to put off an instalment and HR answers. Repaying may start in a later month.
- The work site of one day, and a place taken from a Google Maps link. Only Google's own hosts are asked, and no address inside the network.
- `hr/settings` and `finance/settings` as one page per module. Holders of `hr.settings.manage` may use the HR page, which NestJS used to refuse.
- Stock movements carry their project and cost centre, a supply order shows what was received, damage falls on the row of its own warehouse, and a product typed a little differently is the same product.
- Assets move the stock when added and removed. A broken or retired one is not handed out.
- Files that could be run are refused on every form (422). Laravel answers the website with its error page, NestJS with the same words as JSON.

Each has its comparison with Laravel: the parts `rejecting`, `forteam` (leaves), `putoff`, `refusing` (salaries), `places` (attendance), `charged` (inventory), `stock` (assets), and `training` (the rest of HR). They found three faults of the move, now fixed: the page for asking a leave failed for whoever may choose the employee, the salary list and the board of appreciations sent every employee's email and phone, and a day that passed got other words.

Everything was compared again on this code: 229 parts with Laravel (223 at once, the other 6 on a second run after the fixes; what was left was a second passing between two answers), mobile API 19, HR answers 6, sign-in 320, operator's panel 203, companies 91, timed jobs 17, many at once 9, NestJS alone 3, unit tests 78. Companies stay apart on two databases; on the HR data nothing leaked, but it holds too few rows to count as proof. In a browser, on NestJS alone: signing in, 78 screens of the menu without an error, asking a leave for somebody else, a work site from a map link, a PDF and a CSV.

The Chromium of the trial prints and then crashes while closing, so the trial read its files through a small script. The server's own Chromium was not tried.

Laravel faults seen on the way and not copied: letters in place of an employee's number on the day's work site, or of a cost centre in the filter of movements, give a server error.

## Different from Laravel on purpose

- The roles and access screens show and change only the people of one's own company.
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
- `/api/v1/branches/{not a number}` is not found. Laravel answers 500.
- The attendance calendar holds the day's record. Laravel always leaves it empty, as it looks the day up in another form. The day's total of overtime is the real one; Laravel gives 0.
- Closing several open attendance records counts the hours. In Laravel they stay 0.
- `hr/user/{id}/data`, `hr/shifts/{id}/assignments`, `hr/shifts/{id}/available-employees`, choosing a language, and calculating a salary that was approved already get a proper answer. Laravel answers 500 or 403 with a database error.
- People in these HR answers carry their id, name, code, department and designation only. Laravel sends every column.
- `hr/files` reaches the HR folders of one's own company only, and cleaning up keeps files that a record still uses. Laravel deletes those too.
- New leave balances carry their company. `salaries --force` leaves approved and paid salaries alone; Laravel turns them back to waiting.
- An assignment is changed only through its own shift.
- The API takes the session of a signed-in person from our own pages only, and signing out that way works. Laravel answers 500 to the second.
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
- The assistant counts every month once. On the 29th to the 31st Laravel skips the short months and counts others twice (`subMonths` in `AICfoService`), so its forecast, chart and "spending jumped" alert are wrong on those days.
- The assistant's figures are worked out on every visit and count one company's custodies. Laravel keeps one copy for five minutes for every company in the same database.
- A settlement file's page gets its entries and invoices once, with the names of who wrote them. Laravel sends them a second time with every column of those people. A reconciliation, in the same way, gets the name of its account and of who closed it.
- New petty expenses, government invoices, reconciliations, settlement files and their entries carry the company's id. Laravel leaves it empty.
- A government invoice numbered by hand does not start the numbers again. Laravel then gives out GOV-year-0001 a second time.
- The description of a settlement entry takes 255 letters, the size of its column. Laravel allows 500 and then answers 500. Amounts too large for their column are refused the same way.
- A payment on a settlement invoice that changed meanwhile is refused with a message, so two payments never take more than what is left.
- Attendance, corrections, shifts given to people, permissions, short leaves and salary advances show one company's own. Laravel keeps no company on them and does not look at it.
- A correction request for another person's attendance is refused. Laravel accepts it.
- The edit address of a leave that may not be edited goes to the leave it stands for. Laravel answers 500.
- An emptied amount on a salary counts as zero. Laravel says "فشل في إنشاء الراتب" with the database's own error in it.
- Generating a month's salaries takes months 1 to 12 of the years 2020 to 2030, as the other salary forms do. Laravel also makes salaries for month 0.
- Asking to work out a salary without a real employee, and a month in the address that is not a number, no longer give 500.
- An advance shows its person and reviewers by name and code. Laravel sends the browser every column of each.
- A voucher for a salary or an advance takes the company of whoever paid it, when the paper itself has none.
- Award screens and the answer to a saved award carry the name and code of the people in them. Laravel sends every column of their accounts.
- Awards, permissions, short leaves, advances and leave balances in the reports and the overview belong to the company of their employee. Laravel keeps no company on them. The insurance screen and the overview's numbers no longer count another company's people.
- A job title cannot be placed under itself, only under one of its own company. Laravel accepts both, and a title above itself never stops loading.
- A new title may be saved without naming a title above it. Laravel answers 500 when the field is missing altogether.
- The short name of a title's role leaves out letters that are neither Arabic nor Latin. Laravel writes those in Latin letters too.
- An emptied value on an award counts as zero. Laravel answers 500.
- A share above the cost of an insurance plan says so in words. Laravel shows `validation.lte.numeric`.
- Page links in the HR reports lead to the report with its filters. Laravel's lead to `/`.
- The HR overview is worked out on every visit. Laravel keeps it for a minute and a half.
- Rows of one month or one day in the HR reports come in a fixed order.
- A supplier invoice with an empty tax is saved with none. Laravel answers 500.

- The people to choose from for a project are the company's own. Laravel offers those of every company in the database.
- The assets to hand out and the items to issue on the execution screen are the company's own. Laravel offers every company's.
- The status of a project with fields of the company's own can be changed. Laravel answers 500 (`ProjectWorkCounterObserver` passes a text where a list is expected).
- A task cannot be moved to another company's project, nor take its tags. Laravel only checks that they exist.
- A project number in the filter of tasks that is not a number shows no tasks. Laravel empties the whole screen.
- A refusal on the page of a task sends the user back with the reason. Laravel shows a bare error page.
- A place outside the map is refused in a comment. Laravel stores it, or answers 500 when the number does not fit its column.

- A payment of a contract that is marked as paid stays where it was put in the schedule. Laravel moves it to the top (`validate` gives the rows back in the order of its rules).
- A section of a contract's text without a heading or a body, or a list sent in place of a field, is refused with a reason. Laravel answers 500.
- The people to name in a contract are the company's own. Laravel offers those of every company in the database.
- The list of contracts comes in the order they were made. Laravel gives it no order, so pages may repeat a row.
- The list of contracts gets three fields of each client. Laravel sends every column of the client. No screen reads the rest.
- Someone without the permission gets "not allowed" for a missing contract too. Laravel answers "not found".
- A roadmap is seen and changed by its own company only. Laravel writes no company on roadmaps and shows them all to every company in the database. New ones get their company here. Old ones without one belong to the company of their project, or else of who made them. One with neither is hidden: count those on the real data before the switch (`DATABASE_MIGRATION.md`).
- The people, project and task of a time record, and the project of a roadmap, are the company's own, and lists send their names only. Laravel accepts those of other companies and sends every column of the person.
- A start or end time that is no time is refused with a reason, and so is a person that is no number. A person named twice on a roadmap task is added once. An empty status, priority or order leaves what was there. Laravel answers 500 to each.
- A time record with neither hours nor an end says so in words. Laravel shows `validation.required_without`.
- Two decisions on one time record at once: the first stands. Changes to one roadmap at once wait for each other, so its progress is never an average of old numbers.
- Articles that are not published come last in their list, as on MySQL. Laravel on PostgreSQL puts them first.
- A place in the order above 32,767 is refused with a reason. A number, a feature or a step sent without an icon gets the usual one. Laravel answers 500 to each.
- The external link of the map takes `http` and `https` only. Laravel takes other kinds too, though its own message asks for https.
- The first look at a settings screen of the website makes row 1, whatever number is next in the table (see the fault below).
- Texts for search engines keep the whole name of an area. Laravel's `trim($area, '، ')` works on bytes, so "المعادي" becomes "لمعادي" there, and some names break in the middle of a letter.
- Data of a page opened by someone signed in is never marked for others to keep. Laravel sends it with `Cache-Control: public`, though it holds the person's name and permissions.
- A page of the website that does not exist shows the system's "not found" screen. For some of them Laravel shows a bare page of its own.
- A client made from the website is announced to the staff of that client's company only. Laravel tells the staff of every company in the same database.
- The two forms name the first rule a field breaks. Laravel names them all. After too many forms the wait is always given as a full minute.
- Someone whose account was closed is signed out on `sitemap.xml` and `robots.txt` too, not only on the pages.

Tickets, indicators and notifications:

- The number of a ticket is one series for the whole database, as its column is unique there. Laravel counts per company, so two companies in one database cannot both open a ticket on one day: the second gets an error.
- A ticket can be given only to someone of the same company. Laravel accepts anyone and offers the people of all companies.
- A period of an unknown kind is refused in words. Laravel lets PostgreSQL refuse it with an error page. The same for calculating with the period of another indicator, which Laravel accepts.
- The figures of the indicators' list are counted at every look, where Laravel keeps them for a minute.
- Whoever lacks the permission gets "not allowed" for a ticket or an indicator of another company too, where Laravel says "not found".

Custodies:

- Whoever may not see a custody gets "not allowed" with the reason. Laravel answers that the server failed (its page catches its own refusal).
- The counts above the list belong to the company that looks. Laravel keeps one copy for two minutes for every company in the same database.
- Employees, client files and expense accounts to choose from are those of the same company, and only its people can be given a custody. Laravel offers and accepts those of every company.
- A renewal is stored with its company. Laravel leaves it empty.
- A word in place of an employee's number in the address finds nothing. Laravel shows an error page.
- Calendar: roadmap days of another company are not shown, and nobody of another company can be invited. Guests or a color may be emptied, and an unknown guest is refused, where Laravel answers with an error 500.
- A database whose time zone is not UTC no longer moves the times that raw queries write or compare: every connection asks for UTC.
- Assets are those whose stock item belongs to the company. Laravel's assets have no company, so every company saw all of them.
- The system log leaves out rows that name nobody when there are two companies or more. Laravel shows every company's.
- The smallest-than rule on the scrap value has words. Laravel shows `validation.lt.numeric`.
- A person handed an asset must exist. Laravel fails with a server error on a value that is not a number.
- An order cannot be received twice, nor two orders take one number, when asked at the same moment.
- A supply order of a client the user may not see answers 404 in the technical office. Laravel fails with a server error.
- The unit of a material takes 30 letters, as its column does. Laravel's form allows 50 and then fails.
- QR codes belong to the company of whoever made them. Laravel shows, changes, deletes and cleans those of every company.
- The picture of a QR code holds the same address and has the same size and colours, but not the same squares: Laravel's library adds a mark for the encoding of the letters. Both were read back with a decoder. On a picture of 100 pixels a logo can hide too much of either.
- Changing a QR code without a size, colour or status keeps the one it has. Laravel fails with a server error when they are sent empty.
- Cleaning removes every code without a picture at once. Laravel skips some when there are more than a hundred.
- A missing code opens the not-found screen of the system. Laravel shows a plain page for the scan address.
- The profile page is read afresh each time. Laravel keeps it for ten minutes.
- Errors of the system belong to the company of the person they happened to. Laravel shows them to every company.
- In a colleague's list of shared tasks each task is named once. Laravel names it twice when the colleague both runs the project and is on its team.
- Reports of browser errors (30 a minute) and their logs (10 a minute) are counted apart. Laravel counts them together, so ten errors stop the logs.
- `/ok` and `/ping` open no session.
- A filter by day that is not a day limits nothing in the list of errors. Laravel stops with an error.
- The minute of a request limit begins with the first request, as in Laravel. It used to begin with the clock's minute.
- A wrong file among a client's documents is refused with its real reason (size or kind). Laravel says "attach a valid file" for all.
- Wiping a client that was brought back releases the stock held for it. Laravel leaves it held.
- A client's document is stored with the company of the client. Laravel leaves the company empty.
- The counts of the clients page are fresh after bringing one back; Laravel's come from a cache. People of sales are those of the same company only.
- An uploaded file is stored under the ending of its content, whatever its name says, so a page or a script never becomes one.
- A company other than the first is no longer shown the first company's name, phone and address as its defaults.
- The trash shows and brings back employees and accounts of the user's company only. Laravel lists those of all companies.
- A record brought back twice at once is brought back, and posted, once. Laravel posts it again.
- Bringing a task back is logged once. Laravel also logs it as "changed", in its deletion date.
- The row of the general settings is made once when it is missing. Laravel adds another each time it is read.
- A number of the settings written as `1e3` is refused as not a number. Laravel accepts it. For a value that is no number, only that is said; Laravel also compares its length with the limits.
التقارير: عدد كل مجموعة (قسم، مسمى، فرع، حالة…) بيتحسب بعدد صفوفها. Laravel بيعد على عمود `user_id` مش موجود في الجداول دي فبيطلع ١ دايماً.
تقرير العهد والفروع: آخر يوم في المدة داخل كله. Laravel بيقف عند أول ثانية فيه.
الملخص المالي: الفواتير المدفوعة وصافي الدخل محسوبين. Laravel بيرجع المدفوع صفر لأن `getPaidAmountAttribute` بيغطي على المجموع، فالصافي ناقص كل الإيراد.
أعمار الموردين والعملاء: يوم تغيير الساعة (٢٤ أبريل ٢٠٢٦) بيتحسب يوم كامل، وLaravel بينقصه.
تقرير الإجازات والحضور فيه موظف محذوف: الاسم «غير محدد»، وLaravel بيقع بخطأ ٥٠٠.
- The first page is counted when it is opened, never read from a snapshot, so a change shows at once. About thirty figures that Laravel sends and no part of the page reads are not sent.
- Page layout: the route names of the operator's panel are not told to the pages of a company. A change of name, colour or contact shows at once in the process that saved it, and within 30 seconds in others.
- `src/web/routes.json` lists the route names of the screens. Make it again when a name changes.
- Exports: Excel files are private to the reader, times of check-in hold no date of today, and text that starts with `=` stays text (Laravel runs it). An unknown order of invoices falls back to the date (Laravel: 500). PDFs are made by Chromium only. An unknown kind of report is a 404. A client's statement is refused to people who may not see money, as its screen is.
- Exports: the chart of accounts, items and assets of other companies are never in a file. Missing records show the system's page.
- Imports: formulas give the value Excel kept, more than 20 000 rows is said instead of cut, Persian digits are read in phones, a broken file gets a message (Laravel: 500).
- Without permission, a missing file of a client or employee answers 403 (Laravel: 404). The same holds for records of the API.
- Projects: changing the status of one with custom fields works (Laravel: 500). Nobody hears of a contract, or is offered in a list, outside their own company (Laravel: every company).
- Papers: an attachment is opened under its own name. QR pictures differ in bytes and say the same.
- HR: a request that was answered meanwhile is refused (Laravel overwrites the answer). Reading a CV stops after 15 seconds. An award is saved also for someone whose month has no company (Laravel: 500).
- Tasks, articles, partners: files are removed from the disk with their row, messages are Arabic, an article loses script attributes, and a drawing with a script is refused.
- `/user/{id}` and the employees of the API show the caller's own company only (Laravel: every company). The API names people by id, name and email unless the caller may see employees.
- Portal: internal notes of a ticket are not sent to the client (Laravel sends them).
- Passwords: only the office of the account hears of a request (Laravel: every company). A link works once, and a reset ends every token.
- Jobs: reminders and alerts count and reach one company (Laravel counts all of them for everyone), and a second run in a day repeats nothing. New permissions reach the super admin's role every five minutes, by the job.
- API: a closed account's token stops at once, a refresh token works once even for two calls at the same moment, and error details of the database are not told.
- Panel: a company that changed state meanwhile gets a message (Laravel: a bare 422), an id that is no number is a 404 (Laravel: 500).
- A new company is made from `backend/prisma/new-company.sql`, not by running every migration. Its roles hold what the seeder says whatever its modules are; Laravel leaves a role a few more permissions for modules that were not bought. The log of changes starts empty.
- Saving a timesheet without a change moves the time of its last change. In Laravel it stays.
- A client's account that opens the staff calendar is refused on the full page of the system (Laravel: the same refusal on a bare one).

## Laravel faults kept as they are

Fix each in both, so that the comparison still holds.

Stock:

- The transfers screen shows filters that do not filter.
- After a count is approved its screen keeps the approve button until it is opened again. That is in the page itself (`StockCounts/Show.vue`). A second approval is refused.

Finance:

- `finance.suppliers.edit` is not among the permissions that can be given, so only a super admin can edit a supplier from the finance screens.

Projects and tasks:

- The board of tasks is empty for whoever is neither an administrator nor limited to their own work.
- Finishing all tasks at once does not move the progress of their projects, the task's log or the dashboard's counters. Finishing the last subtask finishes the task, but is not logged or counted either.
- A task moved to another project leaves the old project's progress as it was.

Timesheets and roadmaps:

- Fixed in both systems: the pages of a roadmap and of a time record got their days as a time in UTC, so saving after a page was loaded whole (a link, a refresh) moved the days one back, and a roadmap task with dates refused a new status. They now get plain days. Rows moved before the fix are not put right.
- The edit form of an appreciation has the same fault with its award date (`AppreciationController::edit` sends the whole row); read from the code, not fixed.
- Someone limited to their own work sees only roadmaps with a task of theirs, but with the edit permission can open the form of any roadmap of the company and change it.
- Deleting a part of a roadmap task does not move the progress of the task it was part of. A part of a part moves only the one above it.
- A roadmap task with parts can be set back to "waiting" while all its parts are finished.

Website:

- The form of an article gets its publish time in UTC when its page is loaded whole (a link, a refresh), so saving it unchanged moves the time two or three hours back. Seen in the browser. Opened from the list, the form cuts the morning or evening letter off the time; read from the code. The list shows "Invalid Date" for every published article. Saving is Laravel's, and the form is shared.
- The settings of the website (home page texts, numbers, footer, articles) live in row 1. Where a table is empty but its next number is not 1, Laravel makes a new row at every look and never finds what was saved. NestJS makes row 1.
- The website's tables name no company. Companies that share one database share one website, and whoever has the permission in any of them changes it. What a visitor sends becomes a client of the company named `default`, or of the first one.
- A visitor's page is sent with `Cache-Control: public` together with that visitor's session cookie and form token. Browsers keep it safely, but a shared cache in front of the site must not store these pages, or visitors would share a session.
- Every look at an article moves its "last changed" time, which the site map and the search engines then read.
- The page of a service in a branch shows the tags of the service's description as text.

Tickets and indicators:

- The line of measurements in an indicator's report runs from the newest to the oldest day (`KPI::measurements` already sorts, and the second order never counts).
- Saving an indicator's periods makes them anew, so what was measured in the old ones stays without a period.
- Calendar: the message says that guests were notified, and no notice is sent: Laravel's own code for it looks for a class that does not exist.
- The table `qr_codes` refuses the type `location`, though the form offers it, so saving one fails in Laravel with a server error. NestJS answers that the type is not valid. The cure is a change to the table's check, which was not made.
- A colleague's role on the profile's connections tab is always the word for "user": Laravel forgets to read the role.
- Asking for a new second-step secret with `force` leaves the step confirmed, so the new secret counts before anyone tried it.
`ComprehensiveReportService`: `unique('user_id')->count()` على موظفين ومشاريع وأصناف وعهد.
`ComprehensiveReportService::getFinancialSummary`: `paid_amount` من الاستعلام المجمّع بيروح للـ accessor بتاع `Invoice`.
- The first page of an earlier day: Laravel stops putting the clients' stages back at the first logged change of a client the user does not see on that day, so the stages and the late follow-ups are partly today's. NestJS puts all of them back. Compared equal when the log has no such client (`ONLY=stages`).
- A QR code of the kind "location" cannot be saved: a check in the database (`qr_codes_type_check`) refuses it.
- The financial summary's net income, and the dashboard's figures of an earlier day, are wrong in Laravel and were kept so that both agree.
- Three edit pages that Laravel names do not exist in the front end: permission requests, short leaves and salary advances under `HR/`.
- `finance/reconciliations/{id}` has addresses for editing and deleting without code behind them: 500 in Laravel.
- Laravel gives two companies on one database the same expense number, and fails on the second. NestJS does not.
- On an empty website Laravel adds a row of settings for every visitor. NestJS adds one.
- A saved contract document without `sign_first` fails in Laravel. NestJS shows it.

## Known limits

- The board of tasks and the tasks report send every row, as in Laravel: 42 MB and 11 MB at 40,000 tasks. Cutting them into pages changes the screens.
- A list that names more than 32,767 different rows in one query fails.
- Whoever may change a client's data but not the portal password gets "not allowed" for sending a password after the other changes are saved, as in Laravel.
- Browser push notices are not sent for what is done on the moved screens. The notice inside the system is.

- The rate limit counts per process and apart from Laravel's.
- With `LEGACY_URL` set, sessions holding PHP objects go to Laravel, even on moved screens.
- Without `APP_KEY`, NestJS leaves every screen to Laravel. With it, `APP_KEY`, the storage folder, session, cookie, cache, Redis and login limit settings must be the same as Laravel's (`backend/.env.example`), and both must run as the same system user to share the storage folder.
- Role names and permissions are shared by everyone in one company database, as in Laravel. The roles and access screens show one company's people only.
- NestJS refuses to start if adaptive security, sliding tokens or token fingerprinting is on, because it does not support them yet. Its environment must match Laravel's.
- Laravel must list `127.0.0.1` in its trusted proxies, or it logs NestJS as the visitor's address.
- `npm audit` reports 4 high findings, all inside the Prisma 6 command-line tool (`deepmerge-ts`, `effect`). The fix is Prisma 8, outside the requested version.
- A closed month and a missing ledger account stop a stock movement or a payment, as in Laravel.
- The stock comparison ran on December 2026 data, with trial rows only.
- Closing a year is compared on two trial years only, 2025 and 2026. No real year was closed.
- The finance comparison ran on 31 December 2026 with trial rows only.
- Saving an invoice or a payment in NestJS does not tell open calendars and dashboards at once, nor prepare the dashboard's snapshots. They show it when opened or refreshed.
- Before commit `b635820`, NestJS gave no voucher to the client payments, expenses and supplier payments it saved. Now it does, and vouchers are compared. A database that ran an older copy of this branch lacks them.
- A renewal date saved on a settlement file reaches open calendars when they are refreshed.
- A payment form sent twice is not noted in Laravel's log file.

- The management screens of projects read all projects and cut them into pages after, as in Laravel.
- The comparison of projects and tasks ran on 31 December 2026 with trial rows only.
- The comparison of timesheets and roadmaps ran on 31 December 2026 with trial rows only. An open calendar shows a changed roadmap when it is refreshed.
- The comparison of the website's screens ran on 31 December 2026 with trial rows only. A change of the contact details made here shows on the moved screens at once; one made by another NestJS process shows within 30 seconds.
- The comparison of the visitors' pages ran on 31 December 2026 with trial rows only, and not under load. What search engines make of the pages was not checked.
- The comparison of tickets, indicators and notifications ran on 31 December 2026 with trial rows only.
- The comparison of custodies ran on 31 December 2026 with trial rows only, and the screens were not opened in a browser.
- The limit of ten forms a minute is counted apart from Laravel's, and per process. Every form a visitor sends reads the numbers of all clients, as in Laravel.
- The pages need the `SEO_*` settings of Laravel in `backend/.env` too, where Laravel has any.
- The comparison of contracts ran on 31 December 2026 with trial rows only. The hooks of a saved contract run here for what is done here; 
- The HR comparison ran on 31 December 2026 with trial rows only. A report reads all its rows before it cuts them into pages.
- Calendar: other open screens are not refreshed by a change made through NestJS, until real-time messages move.
- Calendar: a day is read as `2026-12-31` or a time of it. PHP also understands words such as `tomorrow`.
- When several assets are posted for a month at once, the numbers of their entries follow the order of the assets, which in Laravel follows the order the table keeps. The amounts are the same.
- `qrcode` and `sharp` were added for pictures, `jsqr` for the tests. `sharp` brings a ready-made binary for the server's system: install packages on the server, not by copying `node_modules`.
- Request times on the observability page are those of the pages Laravel still answers. NestJS does not count its own yet.
- PDFs need Chromium on the server (`EXPORT_CHROMIUM_BINARY`). Laravel falls back to DomPDF; here the request fails with a clear message.
- Two counters live in the process: requests a minute, and the page layout. Run one NestJS process, or move them to Redis first.
- `psql` and `pg_dump` must be on the path of the server, and Chromium for PDFs. `xlsx` is installed from cdn.sheetjs.com, so the build machine must reach it. `sharp` must be installed on the server's own system.
- `SCHEDULER=true` in one process only, and only after Laravel's cron was stopped: both running would send everything twice.

## Still in Laravel

No address is left that only Laravel answers. What it keeps:

- The migrations of the database.
- The self-healing agent. It is off by default and looks after Laravel's own queue, views and circuit breaker.
- The extended cycle of `erp-brain:run`. It writes `ErpBrainAuditRun` rows that nothing reads.
- Tools for developers and the server in `artisan` (`db:*`, `login:*`, load tests, SEO checks), `login-as-admin` and `dev/clear-storage`.
- Temporary and signed addresses of `/storage`. Nothing in the program makes one.

`LEGACY_URL` may be left empty. NestJS then answers every address itself, and an unknown one is not found (`npm run guard:alone`).

## Checks after each step

```bash
cd backend && npm run lint && npm test
```

The checks in `test/guard` need a server on a throwaway copy: `DEPLOYMENT_NESTJS.md`.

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

Attendance and leaves need `seed-hr-time.sql` after `seed-hr.sql`; salaries need `seed-hr-pay.sql` after that; the rest of HR needs `seed-hr-rest.sql` last. Each on two fresh copies, and each takes `ONLY`:

```bash
cd backend && ... npm run test:parity:hr-rest
```

Projects and tasks need `seed-work.sql` after `seed-finance.sql`:

```bash
cd backend && ... npm run test:parity:work
```

Timesheets and roadmaps need `seed-hours.sql` after `seed-work.sql`:

```bash
cd backend && ... npm run test:parity:hours
```

The website needs `seed-site.sql` after `seed-work.sql`:

```bash
cd backend && ... npm run test:parity:site
```

Tickets, indicators and notifications need `seed-desk.sql` after `seed-work.sql`; the part `better` runs alone:

```bash
cd backend && ... npm run test:parity:desk
```

Custodies need `seed-custodies.sql` after `seed-work.sql`; the part `better` runs alone:

```bash
cd backend && ... npm run test:parity:custodies
```

What visitors open and send needs `seed-public.sql` after `seed-site.sql`. The part `better` runs alone (`ONLY=better`), and so does `empty`, which empties the website:

```bash
cd backend && ... npm run test:parity:public
```

The `cfo` part, on the 29th to the 31st, needs the reference Laravel started on `test/parity/whole-months.php`: its first lines say how. Use a new storage folder for every run, as Laravel keeps cached lists there.
Calendar needs `seed-calendar.sql` after `seed-work.sql`:

```sh
npm run test:parity:calendar
```

Assets, the log and the trash need `seed-assets.sql` after `seed-work.sql`; the part `better` runs alone:

```sh
npm run test:parity:assets
```

The technical office needs `seed-office.sql` after `seed-work.sql`; the part `better` runs alone:

```sh
npm run test:parity:office
```

QR codes need `seed-qr.sql` after `seed-work.sql`; the part `better` runs alone:

```sh
npm run test:parity:qr
```

The client's journey needs `seed-journey.sql` after `seed-office.sql`, and the trash `seed-trash.sql` after that; the part `better` of each runs alone:

```bash
npm run test:parity:journey
npm run test:parity:trash
ONLY=better npm run test:parity:trash
```

The settings run on the same data as the client's journey: `npm run test:parity:settings`.
npm run test:parity:reports
npm run test:parity:dashboard   # on the data of the reports, with seed-dashboard.sql
