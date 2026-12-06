# Scaling, high availability, and load balancing

This document describes a **target architecture** and **operational steps** for moving from a single VPS to a horizontally scaled, fault-tolerant layout. Application code in this repo is already aligned with **stateless PHP workers** when you use **Redis** for session, cache, and queue (see `deployment/.env.production.example`).

## 1. Target topology

```
                    ┌─────────────────┐
                    │  L7 Load Balancer│  (NGINX / HAProxy / cloud ALB)
                    │  + TLS + health  │
                    └────────┬────────┘
              ┌───────────────┼───────────────┐
              ▼               ▼               ▼
        ┌──────────┐   ┌──────────┐   ┌──────────┐
        │ App +    │   │ App +    │   │ App +    │   identical code + .env
        │ PHP-FPM  │   │ PHP-FPM  │   │ PHP-FPM  │
        └────┬─────┘   └────┬─────┘   └────┬─────┘
             │              │              │
             └──────────────┼──────────────┘
                            ▼
              ┌─────────────────────────────┐
              │ Redis (cache/session/queue) │  prefer Sentinel or managed Redis for HA
              └─────────────┬───────────────┘
                            ▼
              ┌─────────────────────────────┐
              │ MySQL primary + replicas    │  reads via DB_READ_HOSTS (Laravel)
              └─────────────────────────────┘
```

## 2. Stateless application checklist

| Requirement | Environment |
|-------------|-------------|
| Session not on disk/file on a single node | `SESSION_DRIVER=redis` |
| Shared cache across nodes | `CACHE_STORE=redis` |
| Queue workers on dedicated processes | `QUEUE_CONNECTION=redis` + Supervisor per node or central worker fleet |
| Same `APP_KEY` on all nodes | Single secret |
| Trust proxy / real client IP | Already: `TrustProxies` in `bootstrap/app.php` |
| Uploads | Use `s3` or NFS/Object storage — not local-only disk |

## 3. Load balancer (NGINX)

- Example passive HA upstream: `deployment/nginx/l7-load-balancer.example.conf` (round-robin default; example uses `least_conn`).
- Health: point external monitors or cloud LB health checks to `GET /api/health` (returns JSON; 503 when DB/disk critical per `HealthController`).
- **NGINX open source** does not include active HTTP health checks; use **max_fails / fail_timeout** on upstream servers, or **HAProxy** `option httpchk`, or **managed LB**.

## 4. MySQL read replicas and pooling

- **Read replicas:** set comma-separated hosts:

  `DB_READ_HOSTS=replica1.internal,replica2.internal`

  Laravel merges them into the `mysql` connection (`config/database.php`). Writes still use `DB_HOST`.

- **Connection pooling:** PHP-FPM does not pool DB connections across requests. For high concurrency use **ProxySQL**, **RDS Proxy**, **PgBouncer** (PostgreSQL), or **max_connections** tuning on DB + more app nodes with shorter-lived connections.

- **Eliminating single DB:** requires **managed Multi-AZ**, **Galera Cluster**, **InnoDB Cluster**, or cloud **RDS Multi-AZ** — outside this repo; plan failover and backup with your provider.

## 5. Redis centralization and HA

- Single `REDIS_HOST` is a single point of failure. For production HA use:
  - **Managed Redis** (replication + automatic failover), or
  - **Redis Sentinel** / **Redis Cluster** (requires client and Laravel config compatible with your setup; often use a **VIP** or **DNS** that follows the primary).
- Keep **separate logical DB indexes** for cache vs queue if you already do (`REDIS_CACHE_DB`, queue config) to reduce contention.

## 6. Auto scaling

- **VPS:** snapshot + duplicate nodes behind LB; no built-in CPU autoscaler — use **cloud ASG** (AWS/GCP/Azure), **Kubernetes HPA**, or **Nomad**.
- Scale **horizontally** (more PHP-FPM workers / nodes) before chasing unlimited vertical CPU on one box.

## 7. Load testing (k6)

- Script: `deployment/k6/scaling-ramp.js` — ramps toward 100 → 500 → 1000 VUs (adjust `stages` for your SLO).
- Run only against **staging** or with explicit approval on production.

## 8. Failure injection (chaos)

| Failure | Expected behavior |
|---------|-------------------|
| One app node down | LB marks upstream bad after `fail_timeout`; others serve traffic |
| Redis down | Sessions/cache/queue break — **must** have Redis HA or maintenance window |
| Primary DB down | Writes fail; replicas alone cannot replace primary without promotion procedure |
| Split-brain | Avoid multi-primary without proper clustering; use provider failover |

## 9. Metrics

- App: `/api/health`, observability tables, Telegram/email alerts (`ObservabilityService`).
- Infra: CPU/RAM/disk/PHP-FPM **active processes** — Netdata, Prometheus node_exporter + Grafana, or cloud monitoring.
- Golden signals: **RPS, error rate, latency p95/p99**, queue depth, DB replication lag.

## 10. Realistic scale expectations

Reaching **1M active users** depends on **read/write ratio**, **caching**, **CDN** for assets, **DB size**, and **async jobs** — not on Laravel alone. This architecture is the **standard path**; capacity numbers require load tests and profiling on your data shape.
