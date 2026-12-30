# Migration audit: Laravel to NestJS and PostgreSQL

Measured on 2026-12-30 from `main` (`fb91da0`) plus the `postgres-compat` branch. Uncommitted accounting work on `main` that day is not included.

## 1. Current architecture

| Part | What it is |
|---|---|
| Backend | Laravel 12, PHP 8.3: 794 files, 130,000 lines in `app/` |
| Frontend | Vue 3, Vuetify and Inertia 2: 1,555 script and component files, 348,000 lines |
| Link between them | Inertia. 399 `Inertia::render` calls send page data straight from PHP. There is no REST API behind most screens |
| Routes | 1,182 (83 under `/api`). Full list in `API_INVENTORY.md` |
| Database | MySQL in production, SQLite in tests. 208 tables, 2,923 columns, 434 foreign keys, 857 indexes |
| Companies | One database per company, chosen by host (`platform_tenants` in a separate registry database). Inside each database, 144 tables also have `tenant_id` |
| Sign-in | Fortify session for the web, Sanctum tokens for the API, optional two-factor |
| Permissions | Roles, per-user overrides, an old JSON list on the user, and modules the company bought |
| Real time | Reverb (Pusher protocol): notifications, dashboard, calendar, project chat |
| Jobs | 13 queued jobs, 20 scheduled commands, 68 console command files |
| Files | Local disk per company, PDF (dompdf), Excel, QR, CV parsing |
| Tests | 1,980 PHP tests |

## 2. Modules

| Module | PHP files | Lines | Main dependencies |
|---|---|---|---|
| Finance (accounts, journals, invoices, payments, custody, banks, reports) | 151 | 29,000 | CRM, HR (salaries), Work |
| HR (employees, attendance, payroll, leaves, recruitment, KPIs) | 105 | 21,900 | Users, Finance |
| Dashboards, AI insights, monitoring | 111 | 13,400 | Everything |
| Work (projects, tasks, contracts, technical office) | 71 | 12,900 | CRM, Finance, Inventory |
| CRM (leads, clients, client files, BOQ) | 54 | 9,700 | Users, Branches |
| Sign-in, roles, users, notifications | 74 | 9,400 | none |
| Transport, QR, tickets, calendar | 29 | 6,100 | Users, CRM |
| Inventory (items, warehouses, assets, suppliers) | 34 | 5,400 | Finance |
| Public site | 35 | 4,700 | none |
| Company platform | 33 | 3,400 | none |
| Shared code | 97 | 14,100 | none |

Files were sorted by name, so the split is approximate. The totals are exact.

Integrations found: SMTP mail, web push, Mapbox, IP geolocation, Slack or webhook alerts, and an internal sync endpoint.

## 3. How the frontend is tied to the backend

- 411 frontend files use Inertia forms or navigation. 98 lines use axios, fetch or `$api`.
- `HandleInertiaRequests` (946 lines) adds shared data to every page: user, permissions, branding, notifications, flash messages.
- Validation errors, redirects and flash messages follow Laravel's behaviour, and the forms depend on it.
- URLs are built in the browser from Laravel route names (Ziggy).

**Decision:** NestJS will speak the Inertia protocol and return the same page name and props. The pages then stay as they are. Turning every screen into a REST client would mean rewriting data loading in several hundred files, which the "do not redesign the frontend" rule excludes.

## 4. Security findings in the current system

| # | Finding | Evidence | State |
|---|---|---|---|
| 1 | A terminated or inactive employee's API token keeps working. `/api` routes never check account status | Token of a `terminated` user got 200 from `/api/v1/branches` | Closed on routes NestJS owns. **Open in Laravel** |
| 2 | 60 models have `tenant_id` but no automatic tenant filter (`ChartOfAccount`, `Estimate`, `PettyCash`, `User` and others) | Model scan | Matters only if one database holds several tenants. NestJS filters all of them |
| 3 | A user without `tenant_id` gets unfiltered queries | `BelongsToTenant::currentTenantId` | NestJS refuses unless super admin |
| 4 | `GET /api/v1/branches/{id}` returns the manager's full profile (address, birth date, emergency contact) to anyone with `branches.view` | Recorded response | Open. To fix when that route moves |
| 5 | 82 signed-in routes have no permission at route level | `API_INVENTORY.md` | Check each controller as it moves |
| 6 | `clean.sql` in the repository contains a `users` insert | File scan | Owner to review |
| 7 | 54 unique rules on tenant tables ignore the tenant | Constraint scan | Must be decided before two tenants share a database |

Not done yet: a full security review (phase 8). These came up while reading the code.

## 5. Performance findings

- 187 foreign keys have no index that starts with their column. PostgreSQL does not create one, while MySQL does.
- Largest files: `ClientController` (1,929 lines), `ReportService` (1,727), `TaskController` (1,637).
- No load test or slow query log was examined.

## 6. Migration risks

| Risk | Answer |
|---|---|
| Money results change | PHP rounds half away from zero, JavaScript does not, and 429 lines round. Use Decimal and compare every report with Laravel on the same data |
| Rows with an empty `tenant_id` disappear (134 nullable columns) | Count them per module on real data before moving it |
| Side effects are missed: 152 model hooks plus observers write journals, counters and logs | List the hooks of a table before NestJS writes to it |
| Two backends write the same table | One owner per route, one shared database, and hooks moved together with the route |
| Laravel keeps changing during the migration | Freeze a module while it moves, or repeat its comparison before switching |
| Times shift by the zone offset | Columns hold Cairo wall-clock time without a zone. `src/common/dates.ts` keeps that |
| Arabic PDFs and Excel files look different | Compare the files page by page when exports move |

## 7. Strategy

NestJS sits in front of Laravel. It answers the routes it owns and streams the rest to Laravel untouched. The system works at every step, and undoing a step means removing one line in `src/legacy/gateway.ts`.

| Phase | Content |
|---|---|
| 0 | Audit |
| 1 | PostgreSQL in production with Laravel still in charge |
| 2 | NestJS foundation: gateway, companies, tokens, permissions, first module |
| 3 | Session sign-in, two-factor, user and role management, Inertia responses |
| 4 | Branches, departments, employees |
| 5 | CRM |
| 6 | Inventory |
| 7 | Finance |
| 8 | HR and payroll |
| 9 | Work and technical office |
| 10 | Site, tickets, calendar, QR, transport, dashboards |
| 11 | Jobs, schedule, real time, exports |
| 12 | Security review, load test, removal of Laravel |

## 8. Effort

Assumes Claude does the work. `app/` is 5.2 MB of source and the tests 2.7 MB. Rewriting that volume is about 5 hours of generation. Reading, comparing with Laravel and fixing usually take several times more, so expect **15 to 25 hours of working time over many sessions**. Finance and HR are about 40% of it.

Added on top, and not in Claude's hands: a copy of production data, business review of the results, a staging server, and a period with both systems running.

## 9. Folder structure

```
backend/
  prisma/schema.prisma      208 models read from the real database
  src/
    config/                 environment, checked at start
    common/                 context, validation, errors, dates, pagination
    prisma/                 one client per company, automatic tenant filter
    tenancy/                company by host, modules bought
    auth/                   tokens, permissions, rate limit
    legacy/                 gateway to Laravel and the list of finished routes
    modules/<module>/       controller, service, dto
  test/                     unit tests
  test/parity/              the same request to both systems, answers compared
```

## 10. Row-Level Security

Useful as a second barrier only where several tenants share one database. Each company already has its own. It needs a separate database role and a setting per transaction. Decide in phase 12.
