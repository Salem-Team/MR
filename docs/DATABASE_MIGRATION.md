# Moving the data to PostgreSQL

State: the structure and the copy are ready and tested on trial data: four trial databases went to MySQL 8.4 and back with every row the same. **The production data was moved on 2 January 2027**: three databases, 19,396 rows, no cell different. The MySQL databases `rootk_mr*` still hold the data of that moment.

## Rules

- Laravel's migrations own the structure until Laravel is removed. Prisma only reads it: run `npm run prisma:pull` and `npm run prisma:generate` after a new migration. Never run `prisma migrate` or `prisma db push`.
- The MySQL server stays untouched, read-only after the switch, until the owner accepts the result.

## Steps for each company database

1. Take a MySQL backup and restore it to a separate server. All rehearsals use that copy.
2. Create an empty PostgreSQL 16 database and run Laravel's migrations.
3. With `.env` still on MySQL: `COPY_TARGET_URL=postgresql://user:password@host/database php artisan db:copy-to-pgsql --force`, and `--source=` for another company's database. The PostgreSQL user must be a superuser, and PHP needs `pdo_pgsql`.
   It reads MySQL in one snapshot and changes nothing there. It lowercases and trims emails (two that become equal stop it), turns `0000-00-00` into empty, and sets every counter to the highest id.
4. It compares the rows, sums, filled cells and latest date of every column, and looks for rows whose parent is gone. Any difference undoes the whole copy and is printed.
5. Nobody may work in the system from the start of the copy until the switch.
6. Validate, then compare Laravel's reports on both databases.
7. Repeat for the registry database.

## Validation: every line must match

- Row count of each table, including deleted rows.
- No foreign key without its parent, and no value outside a CHECK constraint.
- Sum of every money column, per table and per year.
- Trial balance, general ledger totals, client balances, bank balances, payroll totals per month.
- Rows per `tenant_id`, and rows where it is empty.
  Laravel never writes the company of a petty cash, a reconciliation or a government invoice, and old clients, accounts, items and attendances name none either. Nothing has to be filled in: NestJS shows each of them where Laravel does (`unclaimed` in `test/parity/finance.mjs`). Filling in the clients would bring them into the sales lists, where both systems leave them out today.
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
