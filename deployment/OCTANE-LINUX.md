# Laravel Octane on Linux (RoadRunner / Swoole)

Octane is listed in `composer.json` as `laravel/octane`. The **built-in PHP server** (`php artisan serve`) is single-request oriented; Octane keeps workers alive for lower latency under load.

## When to use Octane vs Docker PHP-FPM

| Approach | Best for |
|----------|-----------|
| **Nginx + PHP-FPM** (see `deployment/performance/docker-compose.yml`) | Production parity, no extra PHP extensions, predictable ops. |
| **Octane + RoadRunner** | Long-lived workers, high RPS on a single node when RR/Swoole stack is acceptable. |

## Linux prerequisites (RoadRunner)

1. **PHP extensions** (Debian/Ubuntu examples):

   ```bash
   sudo apt install -y php8.2-cli php8.2-mysql php8.2-xml php8.2-mbstring php8.2-curl php8.2-zip php8.2-intl php8.2-bcmath php8.2-redis
   ```

2. **`ext-sockets`** — required by RoadRunner worker packages:

   ```bash
   php -m | grep -i sockets || echo "enable extension=sockets in php.ini"
   ```

   In `php.ini` (CLI): uncomment or add `extension=sockets`.

3. **Install RoadRunner binaries** (once per project, from repo root):

   ```bash
   composer run octane:install
   ```

   If Composer refuses packages due to **security advisories** on pinned RR versions, resolve by upgrading `laravel/octane` / lockfile when upstream fixes land, or (staging only) review `composer config --list | grep audit` and Composer documentation for `audit.ignore` / `block-insecure` — do not disable audits lightly in production pipelines.

## Start Octane (RoadRunner)

From repo root (after `octane:install` succeeded):

```bash
composer run octane:start
```

Override workers/host/port via `config/octane.php` and env (`OCTANE_SERVER`, etc.) or CLI flags:

```bash
php artisan octane:start --server=roadrunner --host=0.0.0.0 --port=8000 --workers=16
```

## Swoole (optional)

If you use `php artisan octane:install --server=swoole`, install the **swoole** PECL extension on Linux; not supported on typical Windows PHP builds.

## Environment

- Use **MySQL** (or PostgreSQL) for load testing — not SQLite.
- Prefer **Redis** for `CACHE_STORE` / `SESSION_DRIVER` under concurrency (see `deployment/performance/docker-compose.yml` for a reference stack).

## Composer shortcuts

| Command | Purpose |
|---------|---------|
| `composer run octane:install` | Publish RR deps + download RoadRunner (Linux + sockets). |
| `composer run octane:start` | Start Octane (RoadRunner) on `127.0.0.1:8000`. |
| `composer run performance:docker:up` | MySQL + Redis + Nginx/FPM stack for certification-style runs. |
| `composer run smoke` | Fast PHPUnit smoke (`Smoke` testsuite). |
