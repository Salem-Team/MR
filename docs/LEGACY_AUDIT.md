# What still depends on Laravel

Counted on 1 January 2027 from `php artisan route:list` and `backend/src/legacy/gateway.ts`. NestJS answers every address people and programs use; `LEGACY_URL` may be left empty. **Nothing in Laravel has been removed, and nothing may be until the system has run on NestJS in production.** Until then Laravel is also the way back.

## Still required, for now

| What | Why | What frees it |
|---|---|---|
| Migrations, `migrations` table | Laravel owns the structure of the database | Move the history to SQL files run by NestJS, after the switch |
| Self-healing agent, `erp-brain:run` extended cycle, developer tools of `artisan` | They look after Laravel itself, or write what nothing reads | Go with Laravel |
| Queue worker | Only for work that Laravel itself starts | Goes with Laravel |
| Composer packages, PHP-FPM | Serve all of the above | Last |
| The Vue pages and Vite | The front end itself, kept as it is. The names of addresses it uses are in `backend/src/web/routes.json` | Nothing: they stay |
| The folder of Laravel (`LARAVEL_PATH`): `public/`, `storage/`, `config/` in the nightly copy | NestJS reads the built files and keeps uploads there | Move the folders when PHP goes |

## Replaced, kept as the way back

Controllers, requests, resources, services, observers, listeners and jobs behind the addresses NestJS owns: finance, HR, inventory, clients, sales, projects, tasks, contracts, custodies, assets, calendar, tickets, indicators, QR, reports, exports, imports, website, roles, settings, platform panel, timed jobs. Each was compared with Laravel (`MIGRATION_PROGRESS.md`).

To remove one: its address has been on NestJS in production for a closed month, its line in the log never says `"by":"laravel"`, and no command or job names the class.

## Safe to remove today

None. Every part above is either in use or the way back.

## Needs a decision

| What | Question |
|---|---|
| `login-as-admin`, `dev/clear-storage` | Development only. Confirm that production refuses them |
| `clean.sql`, a dump of a local MySQL database with a row in `users` | Still in the repository, so its password hash is readable by everyone who has the code. Delete it, and change that password wherever it is used |
| `scripts/_list-users.php`, `_rbac-debug.php`, `debug-prod-chunk-*`, `nuclear-cache-purge.ps1`, `force-full-reset.ps1` | Hand tools, called by no workflow, deploy script or `package.json`. Owner to say |
