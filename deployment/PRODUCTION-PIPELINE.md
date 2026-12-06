# Production pipeline (single source of truth)

## Automated path (required)

1. Push to **`main`** → GitHub Actions **`Deploy production`** runs.
2. Stages: Composer audit → npm audit (high+) → PHP tests + migrations → integration smoke → **Vite build** → **manifest verification** → SCP `public/build` tarball → **`./deploy.sh`** on VPS (atomic release).
3. On the server, `deployment/deploy-atomic.sh` runs: `composer install`, extract/build assets, `migrate`, `permissions:sync`, Laravel caches, **`production:verify`**, symlink `current`, **queue restart**, PHP-FPM/nginx reload, **`/api/health`** when `DEPLOY_STRICT_HEALTH=1`.

## Git parity (local = GitHub)

```bash
bash scripts/git-sync-check.sh
# Windows: .\scripts\git-sync-check.ps1
```

## Secrets / variables (repository)

- **Secrets:** `SSH_PRIVATE_KEY`, `VPS_HOST`, `VPS_USER` (or legacy `REMOTE_*`).
- **Variables:** `DEPLOY_PATH` (default `/var/www/dar-elkhebra`), **`HEALTHCHECK_URL`** (public base URL for post-deploy HTTP smoke from the runner).

## Manual SSH tar deploy

`deploy-update.sh` is **legacy**; use Actions unless debugging the VPS.

## Production readiness score (manual)

| Check | Weight |
|-------|--------|
| Last Actions run on `main` green | required |
| `HEALTHCHECK_URL` set + smoke step green | required |
| `bash scripts/git-sync-check.sh` locally | required before push |
| `npm run verify:vite-manifest` after `npm run build` | recommended |
