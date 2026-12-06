# Production VPS Server Setup — High-Performance Checklist

This document turns your VPS into a **production-grade environment** that handles thousands of concurrent users by fixing **limits and configuration**, not hardware.

---

## 1. System limits (critical — prevents "Too many open files")

```bash
# Option A: append to main limits file
sudo bash -c 'cat deployment/limits.conf.snippet >> /etc/security/limits.conf'

# Option B (recommended): drop-in file so upgrades don't overwrite
sudo cp deployment/limits.conf.snippet /etc/security/limits.d/99-nofile.conf
```

**Apply:** New login sessions get the limit. For services already running, reboot or re-login:

```bash
sudo reboot
# Or without reboot: log out and log back in; then restart nginx, php-fpm, mysql.
```

**Verify after reboot:**

```bash
ulimit -n
# Expect: 65535
```

---

## 2. Systemd default limit

```bash
# Backup
sudo cp /etc/systemd/system.conf /etc/systemd/system.conf.bak

# Add under [Manager] (or create [Manager] and add):
# DefaultLimitNOFILE=65535
sudo sed -i '/^\[Manager\]/a DefaultLimitNOFILE=65535' /etc/systemd/system.conf
# If [Manager] doesn't exist, append:
echo -e "\n[Manager]\nDefaultLimitNOFILE=65535" | sudo tee -a /etc/systemd/system.conf
```

```bash
sudo systemctl daemon-reexec
sudo reboot
```

---

## 3. Nginx optimization

```bash
sudo cp /etc/nginx/nginx.conf /etc/nginx/nginx.conf.bak
sudo cp deployment/nginx.conf.production /etc/nginx/nginx.conf
# If you use sites: copy deployment/nginx-site-laravel.conf.example to sites-available and enable it
sudo nginx -t && sudo systemctl reload nginx
```

**Check:** `worker_processes auto`, `worker_rlimit_nofile 65535`, `worker_connections 4096`, `keepalive_timeout 65`, `sendfile on`, `tcp_nopush on`, `tcp_nodelay on`.

---

## 4. PHP-FPM optimization

```bash
# PHP 8.3 path; adjust if you use 8.2 or 8.4
POOL_DIR=/etc/php/8.3/fpm/pool.d
sudo cp $POOL_DIR/www.conf $POOL_DIR/www.conf.bak
sudo cp deployment/www.conf.production $POOL_DIR/www.conf
# If RAM allows (e.g. 4GB+ free): edit www.conf and set pm.max_children=100
sudo systemctl restart php8.3-fpm
```

**Verify:** `rlimit_files = 65535`, `pm = dynamic`, `pm.max_children = 50` (or 100).

---

## 5. OPcache (PHP)

```bash
# Locate php.ini for FPM
PHP_INI=$(php8.3-fpm -i 2>/dev/null | grep "Loaded Configuration File" | awk '{print $5}')
# Or: /etc/php/8.3/fpm/php.ini
sudo nano $PHP_INI
# Add or merge contents from deployment/php-opcache.ini.snippet
```

Ensure: `opcache.enable=1`, `opcache.memory_consumption=256`, `opcache.max_accelerated_files=20000`, `opcache.validate_timestamps=0`.

```bash
sudo systemctl restart php8.3-fpm
```

**After each deploy:** `php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache`

---

## 6. Laravel application

On the server (in your app directory):

```bash
cd /var/www/dar-elkhebra-crm  # or your path
php artisan config:cache
php artisan route:cache
php artisan view:cache
# Optional: php artisan event:cache
```

Use **Redis** for cache, session, and queue (see section 9). No file-based cache/session in production for high concurrency.

---

## 7. MySQL tuning

```bash
sudo cp /etc/mysql/mysql.conf.d/mysqld.cnf /etc/mysql/mysql.conf.d/mysqld.cnf.bak
# Add under [mysqld] the content from deployment/mysqld.cnf.snippet (at least max_connections = 300)
sudo nano /etc/mysql/mysql.conf.d/mysqld.cnf
sudo systemctl restart mysql
```

**Verify:** `SHOW VARIABLES LIKE 'max_connections';` → 300.

---

## 8. Queue system (Supervisor)

Heavy work (notifications, broadcasts, jobs) must run via Redis queue and workers.

```bash
sudo apt install supervisor -y
# Copy config and set correct directory and user
sudo sed "s|/var/www/dar-elkhebra-crm|$(pwd)|g" deployment/supervisor-laravel-worker.conf | sudo tee /etc/supervisor/conf.d/laravel-worker.conf
# If app is not in current dir, edit: directory= and user=
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start laravel-worker:*
sudo supervisorctl status
```

**Alternative (single process, no Supervisor):**  
`php artisan queue:work redis --queue=notifications,broadcasts,default,low --tries=3` — run inside `screen` or `tmux` for persistence.

### Laravel scheduler (`schedule:run`)

Registered tasks live in `routes/console.php` (e.g. backups, observability scans, autonomous agent, optional **`self-healing:run`** when `SELF_HEALING_ENABLED=true`). **Without cron, none of these run.**

Add for the **deploy user** (adjust path):

```cron
* * * * * cd /var/www/dar-elkhebra-crm && php artisan schedule:run >> /dev/null 2>&1
```

**Docs:** [`PERFORMANCE-DEPLOYMENT-MASTER.md`](./PERFORMANCE-DEPLOYMENT-MASTER.md) (Phase 5 — queue + cron) · optional self-healing: [`SELF-HEALING-SYSTEM-REPORT.md`](./SELF-HEALING-SYSTEM-REPORT.md). **Multi-server:** run scheduler on **one** app node only — [`distributed/README-DISTRIBUTED.md`](./distributed/README-DISTRIBUTED.md).

---

## 9. Redis (critical)

```bash
sudo apt update && sudo apt install redis-server php-redis -y
sudo systemctl enable redis-server
sudo systemctl start redis-server
```

**.env (production):**

```env
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
REDIS_CACHE_DB=1
REDIS_QUEUE_DB=2
REDIS_QUEUE_RETRY_AFTER=900
REDIS_QUEUE_BLOCK_FOR=5
```

Restart PHP-FPM and queue workers after changing .env; then `php artisan config:cache`.

---

## 10. Validation checklist

**Automated (mandatory):**

- **On VPS:** `sudo bash deployment/verify-production.sh` — must exit 0. Sets APP_DIR if app is not in `/var/www/dar-elkhebra-crm`.
- **In app:** `php artisan production:verify` — must pass. Use `--strict-drivers` in production to enforce Redis for cache/session/queue.

| Check | Command / Action |
|-------|-------------------|
| File limit | `ulimit -n` → 65535 (after re-login/reboot) |
| Nginx | `curl -I https://your-domain/` → 200 |
| PHP-FPM | `php -r "echo 'OK';"` and hit a Laravel page |
| Redis | `redis-cli ping` → PONG |
| Queue workers | `sudo supervisorctl status` → RUNNING |
| No file cache in prod | `.env`: CACHE_STORE=redis, SESSION_DRIVER=redis, QUEUE_CONNECTION=redis |
| Laravel caches | `php artisan config:cache` and route/view cache applied; `php artisan production:verify` |
| MySQL connections | `SHOW VARIABLES LIKE 'max_connections';` → 300 |

See **deployment/VALIDATION-CHECKLIST.md** for the full confirmation checklist and exact values.

---

## 11. Summary of optimizations

| Layer | Applied change |
|-------|----------------|
| OS | `nofile` 65535 (limits.conf + limits.d) |
| Systemd | DefaultLimitNOFILE=65535 |
| Nginx | worker_rlimit_nofile 65535, worker_connections 4096, sendfile/tcp_* |
| PHP-FPM | pm dynamic, max_children 50 (or 100), rlimit_files 65535 |
| OPcache | 256MB, 20k files, validate_timestamps=0 |
| Laravel | config/route/view cache; Redis for cache, session, queue |
| MySQL | max_connections=300 |
| Queues | Redis + Supervisor (queue:work) |
| Scheduler | Cron: `php artisan schedule:run` every minute |
| Redis | Installed; used for cache, session, queue |

---

## 12. Expected improvements

- **No "Too many open files"** — limits raised and applied to Nginx, PHP-FPM, and shell.
- **Higher concurrency** — Nginx and PHP-FPM can handle thousands of connections.
- **Lower latency** — OPcache, Redis cache/session, and keepalive/tcp_* tuning.
- **Stability** — Background jobs in Redis + Supervisor; no blocking on heavy tasks.

---

## 13. Additional recommendations

- **Monitoring:** Use Laravel Telescope (dev/staging only) or logging + APM for production.
- **Rate limiting:** Nginx `limit_req_zone` and Laravel throttle middleware (already in nginx.conf.production).
- **Backups:** Automated DB and `.env`/storage backups; test restore.
- **SSL:** Use Let's Encrypt (certbot) and redirect HTTP → HTTPS in Nginx.
- **Deploy script:** After each deploy run `php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache` and `sudo supervisorctl restart laravel-worker:*`.

---

**Result:** A production-ready VPS that can serve thousands of concurrent users with stability, low latency, and no file-limit crashes.
