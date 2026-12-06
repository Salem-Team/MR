# Atomic deploy runbook

## Layout

- `DEPLOY_ROOT` (e.g. `/var/www/dar-elkhebra`): git repo, `releases/<sha>/`, `shared/.env`, `shared/storage/`, `current` → active release
- Nginx `root` must be `…/current/public` (see `nginx-atomic-current-root.snippet`).
- CI uploads `public/build` as a tarball; the server sets `BUILD_ARCHIVE` and skips `npm run build` when present.

## One-time migration from legacy single-tree install

1. Ensure `deploy.sh` and `deployment/deploy-atomic.sh` are present and executable.
2. Run a normal deploy via GitHub Actions (or manually with `DEPLOY_ATOMIC=1`). The script bootstraps `shared/` from existing `.env` and `storage/`.
3. Update Nginx to use `current/public` and reload.
4. Update Supervisor `directory=` to `DEPLOY_ROOT/current` and `stdout_logfile` under `shared/storage/logs/worker.log`.

## Rollback

```bash
sudo -u deploy DEPLOY_ROOT=/var/www/dar-elkhebra bash deployment/rollback-release.sh <previous_full_sha>
```

## Restore MySQL from pre-migrate backup

Backups live in `shared/storage/app/backups/pre-migrate-*.sql.gz` (from `php artisan deploy:backup-database`).

```bash
gunzip -c shared/storage/app/backups/pre-migrate-YYYYMMDD-HHMMSS.sql.gz | mysql -h … -u … -p … your_database
```

## Deployment drift check

Set `DEPLOY_INFO_TOKEN` in `.env` (long random). Call:

`GET /api/deployment/manifest` with header `X-Deploy-Info-Token: <token>`.

## Platform tuning (checklist)

1. **PHP-FPM**: merge `php-fpm-www.conf.snippet` (or `php-fpm-www-extreme.conf`); align `pm.max_children` with RAM and MySQL `max_connections`.
2. **Nginx**: merge `nginx-http-events-tuning.conf.snippet` and SSL snippet; set `fastcgi_read_timeout` ≥ PHP `request_terminate_timeout`.
3. **OPcache**: apply `php-opcache-production.ini.snippet`.
4. **ulimits**: apply `limits.conf.snippet` for `nofile`.
5. **Redis**: persistence and `maxmemory` policy per `redis-production.conf` if used.

## Stress tests

```bash
BASE_URL=https://your-domain.com deployment/scripts/record-k6-stress.sh
```

Artifacts: `deployment/k6/results/*.json`.
