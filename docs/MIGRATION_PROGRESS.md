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
| Company by host | VERIFIED | `test/parity/companies.mjs`, 6 checks |
| API token check | VERIFIED | Valid, expired, wrong, malformed and missing tokens |
| Permission check | VERIFIED | 10 kinds of user on the branches routes |
| Sign-in, refresh, two-factor, sessions | NOT STARTED | Laravel still does this |
| Branches API: list, create, update, delete | VERIFIED | `test/parity/branches.mjs`, 83 checks |
| Branches API: show one | BLOCKED | Returns custody totals. Moves with custody |
| Branches screens | NOT STARTED | Need Inertia responses |
| Inertia responses | NOT STARTED | |
| CRM, Inventory, Finance, HR, Work, Site, other modules | NOT STARTED | |
| Jobs, schedule, real time, exports | NOT STARTED | |
| Swagger and `API_DOCUMENTATION.md` | NOT STARTED | `API_INVENTORY.md` lists the current routes |
| Security review, load test, Docker, restore test | NOT STARTED | |

## Different from Laravel on purpose

- A terminated, suspended or inactive user's token stops working (401 instead of 200).
- A user without a tenant is refused unless super admin.
- A manager from another tenant is refused when saving a branch.
- `/api/v1/branches/{not a number}` still goes to Laravel, which answers 500.

## Known limits

- The rate limit counts per process and apart from Laravel's.
- Requests signed in by browser session go to Laravel even on finished routes.
- NestJS refuses to start if adaptive security, sliding tokens or token fingerprinting is on, because it does not support them yet. Its environment must match Laravel's.
- Laravel must list `127.0.0.1` in its trusted proxies, or it logs NestJS as the visitor's address.
- `npm audit` reports 4 high findings, all inside the Prisma 6 command-line tool (`deepmerge-ts`, `effect`). The fix is Prisma 8, outside the requested version.

## Checks after each step

```bash
cd backend && npm run lint && npm test
```

The comparison needs both systems on one throwaway database filled by `test/parity/seed.php`:

```bash
cd backend && LARAVEL_URL=http://127.0.0.1:8000 NEST_URL=http://127.0.0.1:3001 PARITY_FILE=parity.json npm run test:parity
```
