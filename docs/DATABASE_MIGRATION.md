# Moving the data to PostgreSQL

State: the structure is ready and tested. **No production data has been moved.** `db:import-from-sqlite` reads SQLite and writes MySQL only, so a new import command is still needed.

## Rules

- Laravel's migrations own the structure until Laravel is removed. Prisma only reads it: run `npm run prisma:pull` and `npm run prisma:generate` after a new migration. Never run `prisma migrate` or `prisma db push`.
- The MySQL server stays untouched, read-only after the switch, until the owner accepts the result.

## Steps for each company database

1. Take a MySQL backup and restore it to a separate server. All rehearsals use that copy.
2. Create an empty PostgreSQL 16 database and run Laravel's migrations.
3. Empty the rows the migrations seeded, then copy table by table in foreign key order.
4. On the way: lowercase and trim user emails (stop if two become equal), turn `0000-00-00` dates into null, convert 0/1 to booleans.
5. Set every sequence to the highest id.
6. Validate, then compare Laravel's reports on both databases.
7. Repeat for the registry database.

## Validation: every line must match

- Row count of each table, including deleted rows.
- No foreign key without its parent, and no value outside a CHECK constraint.
- Sum of every money column, per table and per year.
- Trial balance, general ledger totals, client balances, bank balances, payroll totals per month.
- Rows per `tenant_id`, and rows where it is empty.
- Roadmaps that belong to no company, which would be hidden: `select id, name from roadmaps r where deleted_at is null and tenant_id is null and not exists (select 1 from projects p where p.id = r.project_id and p.tenant_id is not null) and not exists (select 1 from users u where u.id = r.created_by and u.tenant_id is not null)`.
- The website's settings are in row 1: `select 'about', id from landing_about_settings union all select 'numbers', id from landing_stat_section_settings union all select 'footer', id from landing_footer_settings union all select 'articles', id from blog_section_settings`. Any other number holds texts that no page shows.

## The file new companies are made from

`backend/prisma/new-company.sql` is a dump of a company that Laravel has just set up. NestJS refuses to make a company from a file that lacks a migration of its own database. After every new migration:

1. Create an empty database, and a row in a copy of the registry with every module, this database and any owner.
2. With `PLATFORM_TENANT` set to that row: `php artisan migrate --force`, then `php artisan tenants:setup`.
3. Delete the rows of `user_role`, `users`, `audit_logs` and `cache`, and set their sequences back to 1.
4. `pg_dump --no-owner --no-privileges`, without lines that begin with `\restrict` or `\unrestrict`.
5. `npm run test:parity:panel`.

## Going back

Until the switch: nothing to undo. After it: MySQL holds the data as of the switch, so work entered later would be lost by going back. Rehearse the switch, do it in a quiet period, and decide within hours, not days.

## Demo databases for the company test

`test/parity/companies.mjs` needs a registry with `acme` (active, named `ACME`, modules `crm`, `hr` and `work`, own database where branch `MAIN` is renamed to `ACME only`), `closed` (suspended) and `ended` (end date in the past), with `PLATFORM_APEX=rootk.test` and `PLATFORM_ADMIN_DOMAIN=admin.rootk.test`.
