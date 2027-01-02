# Running NestJS in production

State: **live since 2 January 2027** for mr.rootk-eg.com, elmady.rootk-eg.com and adminconstruction.rootk-eg.com. Laravel answers no request any more; it still owns the migrations and a few commands.

| On the server | Where |
|---|---|
| NestJS | `mr-nest.service`, 127.0.0.1:3101, releases in `/srv/mr-nest/<commit>`, `current` points at the one that runs |
| PostgreSQL | a cluster of its own, `16/mr`, 127.0.0.1:55433 |
| Settings | `/etc/mr-nest/production.env` (root only). `/var/www/mr/.env` points Laravel's commands at the same databases |
| Laravel's commands | `mr-php artisan ...` as `www-data`. Plain `php` has no PostgreSQL module |
| Sites | `/etc/nginx/snippets/mr-nest.conf`, from `deploy/nginx-mr-nest.conf` |
| Each release | `bash /var/www/mr/deploy/nest-deploy.sh`. `/root/mr-deploy.sh` was for Laravel on MySQL: do not use it |
| The way back | `/root/mr-switch/rollback.sh`: Laravel on MySQL with the data of the switch. **What was entered since is lost** |

Laravel's cron and the supervisor program `mr-worker` are off: with them on, everything would be sent twice.

The rest of this page was written before the switch. Where a path or a port differs, the table is right.

```
browser ── HTTPS ── nginx ─┬─ built files of public/
                           └─ NestJS 127.0.0.1:3001 ─┬─ PostgreSQL (one database per company, one registry)
                                                     ├─ Redis (sessions and cache, shared with Laravel)
                                                     └─ Laravel 127.0.0.1:8000, what NestJS does not own yet
```

## Three separate environments

| | Development | Staging | Production |
|---|---|---|---|
| Folder, system user | the developer's | its own | `/var/www/dar-elkhebra`, `www-data` |
| Settings | `backend/.env` | `/etc/mr-nest/staging.env` | `/etc/mr-nest/production.env`, readable by root only |
| Database and its user | local | its own | its own |
| `APP_KEY`, Redis database, `CACHE_PREFIX` | its own | its own | its own |
| Port | 3001 | 3002 | 3001 |
| `SCHEDULER` | false | false | true, once Laravel's cron is off |
| Data | trial rows | a copy with names, phones, emails, salaries and passwords replaced | real |

Every name is in `backend/.env.example`. No secret belongs in the repository or in a log.

## The server needs

Node 22, PostgreSQL 16 with `psql` and `pg_dump` on the path, Redis 7, Chromium for PDFs (`EXPORT_CHROMIUM_BINARY`), PHP while Laravel remains. Files: `deploy/nestjs.service.example`, `deploy/nginx-nestjs.conf.example`.

Run **one** NestJS process. Requests a minute and the page layout are counted inside the process; a second one needs those moved to Redis first.

## Each release

1. `php artisan deploy:backup-database`, for every company's database and the registry. Stop if it fails.
2. In the new release: `cd backend && npm ci && npm run build && npm test`. The build needs about 2.5 GB of free memory (`NODE_OPTIONS=--max-old-space-size=3500`; with 1500 it failed). On a server that is short of it, build elsewhere from the same commit and copy `backend/dist`.
3. `php artisan migrate --force` and `php artisan tenants:update` if there are migrations. They only add; one that removes needs the owner's approval and a release of its own.
4. Move `current`, then `sudo systemctl restart mr-nest`.
5. Wait for `curl -fsS http://127.0.0.1:3001/nest/health/ready`. It answers 503 until the database and the cache both take writes.
6. Sign in, open the dashboard, an invoice and a stock movement.

## Going back

- **One screen is wrong:** with `LEGACY_URL` set, remove its line in `backend/src/legacy/gateway.ts`, build, restart. Laravel answers it again, on the same data.
- **The release is wrong:** `deployment/rollback-release.sh <commit>`, then `sudo systemctl restart mr-nest`. Migrations that only add can stay. The balance guard of posted entries can be taken off with `php artisan migrate:rollback --step=1`.
- **NestJS is wrong:** in nginx pass `@nestjs` to `http://127.0.0.1:8000`, reload, turn Laravel's cron on and `SCHEDULER` off.
- **Back to MySQL after the switch:** what was entered since is lost. See `DATABASE_MIGRATION.md`.

## Backups

- `SCHEDULER=true` copies every company's database each night at 01:00 and keeps `BACKUP_RETAIN_DAYS` (14). By hand: `npm run job -- backup`.
- They lie on the same disk as the database. **Copy them to another place each night**; where to is the owner's decision and is not set up.
- The most that can be lost is a day. For less, PostgreSQL's WAL archiving has to be set up.
- A backup counts once it was restored. Each month: `deploy/restore-check.sh <file>`. It uses a database of its own, checks the books and drops it. Rehearsed with a trial company of 110,000 ledger entries: 11 seconds.

## Watching

- `GET /nest/health` says that the process lives. `GET /nest/health/ready` says that it can work. Point an uptime monitor at the second.
- `LOG_FORMAT=json` writes one object a line: method, path without its query, status, time, company, user, and whether Laravel answered. Never bodies, cookies or tokens; tokens inside an address are replaced by `***`.
- Every answer carries `X-Request-Id`. The same id is in nginx's log, in every NestJS line and in the request passed to Laravel.
- Answers of 500 and above, and those over 2 seconds, are warnings: alert on `level` = `warn` or `error` with `context` = `Request`.
- Faults are also kept on the screen `/observability`. There is no outside error tracker; it needs an account of the owner's.
- Weekly, and after any restore: `npm run check:data`. It changes nothing and fails on entries that do not balance, invoices paid twice, stock that does not add up and links between companies.

## Checks that need a database

On a copy made for it, never on a real one, with `NEST_URL`, `NEST_DB` and `WEB_PASSWORD`:

```bash
npm run guard:isolation
```

```bash
npm run guard:races
```

```bash
npm run guard:speed
```

```bash
PEOPLE=40 SECONDS=25 npm run guard:load
```

With a server started without `LEGACY_URL`:

```bash
npm run guard:alone
```
