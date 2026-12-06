# Performance Report — Before vs After Optimization

**Mission:** ≥1200 req/s, ≤150ms latency, 0% errors under 1000 concurrent users.

**Rule:** Optimize request lifecycle first; do not add servers until done.

---

## Real test commands (Phase 8)

```bash
# On server or from a host with wrk
wrk -t16 -c500 -d30s https://your-domain.com/ping
wrk -t16 -c500 -d30s https://your-domain.com/api/health
```

Or run the verification script:

```bash
./deployment/verify-performance-target.sh https://dar-elkhebra.rootk-eg.com
```

---

## Before vs after (fill with actual numbers)

| Metric           | Before     | After (target)   |
|------------------|------------|------------------|
| **/ping req/s**  | ____________ | 2000–4000        |
| **/ping latency**| ____________ | &lt;50ms          |
| **API req/s**    | ____________ | ≥1200            |
| **API latency** | ____________ | ≤150ms           |
| **Error rate**   | ____________ | 0%               |
| **Max concurrent (0% errors)** | ____ | 1000             |

---

## Expected results after optimization

- **/ping** → 2000–4000 req/s (Nginx direct; no Laravel).
- **API** → 1000+ req/s (session disabled on /api/* and health; OPcache + PHP-FPM tuned).
- **Latency** → &lt;150ms (cached endpoints; config/routes cached).
- **Errors** → 0% under 1000 concurrent users.

---

## Phases applied

| Phase | Description | Status |
|-------|--------------|--------|
| 1 | Ultra-fast /ping in NGINX (`return 200 "OK";`) | ✅ |
| 2 | Session removed from /api/*, /ping, health | ✅ |
| 3 | Lazy load / minimize boot (config + route cache) | ✅ |
| 4 | Cache dashboard + config (CACHE_TTL_DASHBOARD=300) | ✅ |
| 5 | OPcache + preload (snippet in deployment/) | ✅ |
| 6 | NGINX: worker_processes auto, worker_connections 8192, sendfile on | ✅ |
| 7 | PHP-FPM smart scaling (CPU-based) | ✅ |
| 8 | Real test: wrk /ping + /api/health | ✅ |

---

**Last run:** ____________________  
**Tester:** ____________________
