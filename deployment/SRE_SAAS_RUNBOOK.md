# SRE runbook: production SaaS (latency, scale, observability, zero downtime)

This complements existing docs: `scaling/MULTI_INSTANCE_VPS.md`, `DASHBOARD_INFRA_TUNING.md`, `scaling/nginx-lb-artisan-8001-8003.conf`.

---

## Architecture preserved

- O(1) counters, daily metrics, event feed, summary cache, **dashboard snapshots v2**, async live, hot users, multi-instance LB — **unchanged semantics**.
- New: **tiered snapshot read** = request memo → Redis (`dashboard_snapshot` store) → DB row → app cache → compute (last resort).

---

## Phase 1–2: Tiered cache + soft revalidate

| Layer | Purpose |
|--------|---------|
| Request attribute | Duplicate work avoidance within one HTTP request |
| `dashboard_snapshot` Redis store | Sub-ms hot path before DB round-trip |
| `dashboard_snapshots` table | Durable materialized JSON |
| Soft revalidate | `DASHBOARD_SNAPSHOT_SOFT_REVALIDATE_AFTER` — background `RevalidateDashboardSnapshotJob` after response when snapshot is “old” |

Env: `DASHBOARD_SNAPSHOT_TIER_ENABLED`, `DASHBOARD_SNAPSHOT_TIER_TTL`, `DASHBOARD_SNAPSHOT_SOFT_REVALIDATE_AFTER`.

---

## Phase 3: Redis role split

`config/database.php`:

- **Cache / sessions** (Redis A): `REDIS_CACHE_HOST`, `REDIS_SESSION_HOST` (optional `session` connection), logical DBs `REDIS_CACHE_DB`, `REDIS_SESSION_DB`.
- **Queues** (Redis B): `REDIS_QUEUE_HOST`, `REDIS_QUEUE_DB`, `QUEUE_CONNECTION=redis`.

Same host is OK for small installs; split hosts to remove contention at scale.

---

## Phase 4: Infra hardening (targets)

| Component | Setting |
|-----------|---------|
| PHP-FPM | `pm.max_children` from RAM ÷ ~128MB; `pm.max_requests` 500–2000 |
| MySQL | `max_connections` > sum of FPM children; `slow_query_log=ON`, `long_query_time` 1–2s |
| Redis (cache) | `maxmemory` + `volatile-lru` or `allkeys-lru` per workload |
| Redis (queue) | separate instance or DB index; monitor `LLEN queues:*` |

---

## Phase 5: Zero-downtime deploy

Script: `deployment/scripts/deploy-zero-downtime.sh`  
Order: `git pull` → `composer install --no-dev` → `migrate --force` → `config:cache` / `route:cache` → **`php-fpm reload`** → **`nginx reload`**.

- Running workers keep old OPcache until reload; new code loads on next request.
- **Cache inconsistency**: bump `CacheKeyRegistry::dashboardVersion()` on deploy if needed (optional artisan hook), or accept short TTL drift.

---

## Phase 6: Monitoring

- **Extended health**: `OBSERVABILITY_HEALTH_INDEX_EXTENDED=true` → `/api/health` adds `metrics.queue_depth`, `redis_used_memory_human`, `mysql_threads_connected` (MySQL/MariaDB only).
- **Existing**: slow request middleware, `observability.slow_query_threshold_ms`, structured logs to `storage/logs`.

---

## Phase 7: Alerting (definitions)

| Alert | Condition | Action |
|-------|-------------|--------|
| Latency | p95 > SLA (e.g. 500ms) 5m | Scale PHP / tune DB |
| Errors | HTTP 5xx rate > 1% 5m | Rollback / fix |
| Queue backlog | `queue_depth` > threshold | Add workers |
| DB connections | `Threads_connected` / `max_connections` > 0.85 | Raise max or pool |
| Redis memory | > maxmemory policy pressure | Evict / scale memory |

Wire via Prometheus/Grafana, CloudWatch, or Uptime Kuma hitting `/api/health` with extended flag from private network only.

**Prometheus rule skeleton:** `deployment/monitoring/prometheus-alerts.example.yml` (adjust `expr` to your metric names).

---

## Phase 8: Load test

```bash
BASE_URL=https://your-domain API_TOKEN=xxx k6 run deployment/k6/post-login-bottleneck-ramp.js
```

Stages include **200 → 500 → 1000** VUs.

**Scripted run + JSON summary + report template:** `deployment/load-test/run-bottleneck-with-report.sh` (Linux/VPS) or `run-bottleneck-with-report.ps1` (Windows), `collect-infra-metrics.sh` on the server during the test, and `VALIDATION_REPORT_TEMPLATE.md` to fill real numbers.

---

## Phase 9: Auto-scaling (design)

1. **App**: horizontal PHP-FPM nodes behind nginx (least_conn or round-robin).
2. **Redis**: single primary for cache+session; **separate** for queue; Sentinel/Cluster when HA required.
3. **MySQL**: primary + **read replicas** (`DB_READ_HOSTS`) for read-heavy dashboards.
4. **Workers**: Supervisor `numprocs` scales with queue depth metric.

---

## Phase 10: Final report template

| Section | Fill from measurements |
|---------|-------------------------|
| **System capacity** | Max sustainable RPS / concurrent users before errors |
| **Latency** | p50 / p95 / p99 (k6 `http_req_duration`) |
| **Bottleneck** | DB, Redis CPU, FPM pool, nginx — profile under 1000 VU |
| **Infra changes** | FPM max_children, Redis split, replica count |
| **Final state** | e.g. “production-ready with staged autoscale” |

---

## Loop

If bottleneck remains: profile → tune (infra only) → re-run k6 → repeat until SLA met or document hard limit (e.g. single-node MySQL write throughput).
