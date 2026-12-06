# Dashboard & Laravel: infra tuning (PHP-FPM, Redis, DB)

Use with full snapshot + multi-instance deployment. Targets: **&lt;50 ms** JSON time at edge (requires warm snapshots, Opcache, and enough workers).

## PHP-FPM

- **`pm`** = `dynamic` or `ondemand` for variable load; `static` only if load is flat.
- **`pm.max_children`**: start from `(available RAM for PHP) / ~128MB per worker` and tune from k6 / `php-fpm` slow log.
- **`pm.max_requests`**: `500–2000` to mitigate memory leaks in extensions.
- **`request_terminate_timeout`**: align with nginx `fastcgi_read_timeout` / `proxy_read_timeout`.
- Enable **Opcache** in `php.ini`: `opcache.enable=1`, `opcache.memory_consumption=256`, `opcache.validate_timestamps=0` in production after deploy discipline.

## Redis

- **Memory**: set `maxmemory` + policy (`allkeys-lru` or `volatile-lru` if you rely on TTLs).
- **Persistence**: AOF or RDB trade-off for session durability vs IOPS.
- **Separate DB indices** (already in `config/database.php`): cache DB ≠ queue DB ≠ session if you split connections.
- **TLS**: use `REDIS_URL` with `tls` when Redis is remote.

## MySQL / MariaDB

- **`max_connections`** ≥ `(PHP-FPM max_children × app nodes) + admin margin`.
- Prefer **connection pooling** (ProxySQL) or **sticky + sane pool** per node if many short-lived PHP workers.
- **Read replicas**: `DB_READ_HOSTS` for read-heavy dashboards (already supported).

## Queue workers

- Scale `numprocs` in Supervisor until Redis **LLEN** stays near zero under load.
- Match `queue:work --sleep` to acceptable job latency.

## Verification

- `curl -w "%{time_total}\n" -o /dev/null -s https://app/api/v1/crm/dashboard -H "Authorization: Bearer …"`
- k6: `deployment/k6/post-login-bottleneck-ramp.js` (200 → 500 → 1000 VUs).

## Report template (after load test)

| Metric | Value |
|--------|--------|
| p95 dashboard API | _ms_ |
| Error rate | _%_ |
| DB CPU | _%_ |
| Redis RSS | _MB_ |
| Bottleneck | _e.g. MySQL connections_ |
| Next step | _e.g. replica + more FPM_ |
