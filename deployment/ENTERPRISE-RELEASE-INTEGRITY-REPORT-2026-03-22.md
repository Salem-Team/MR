# Enterprise Release Integrity & Drift Remediation Report

**Program:** Dar-Elkhebra CRM  
**Repository:** `https://github.com/Salem-Team/dar-elkhebra`  
**Report date:** 2026-03-22  
**Classification:** Internal — Operations / Release Engineering  
**Author role:** Principal DevOps / SRE / Release Integrity (playbook)

---

## 0) Executive summary

This document defines an **enterprise-grade, zero-drift release model** where **GitHub `main` is the single source of truth** for application code and tracked configuration. It also records **operational constraints** for a **shared VPS** (multiple projects on the same host) and provides **phased procedures**, **validation gates**, and **performance smoke methodology** (k6).

**Agent execution note (2026-03-22):** Automated drift enumeration on **this workstation** could not run `git` (binary not available in the sandbox PATH). **No SSH session was opened to production** from the agent environment. **No secrets** (GitHub PAT, private SSH key material) were written into the repository or embedded in automation. **Fill Section 11** after you run the listed commands on your machine and VPS.

---

## 0.1) CRITICAL — Security incident (immediate action required)

**Credentials appeared in a chat channel.** Treat them as **compromised**.

| Asset | Required action |
|--------|------------------|
| GitHub Personal Access Token (`ghp_…`) | **Revoke immediately** in GitHub → Settings → Developer settings → Personal access tokens. **Issue a new token** with least privilege; store in **GitHub Actions secrets** or a **secrets manager**, never in chat or repo. |
| SSH private key reference | If the key path was disclosed alongside server access pattern, **assess rotation**: generate new key pair, add new public key to server, remove old, restrict `root` SSH if policy allows (prefer deploy user + `sudo`). |

**Non-negotiable:** Never commit `.env`, tokens, or private keys. Never paste PAT into URLs logged by CI or shell history.

---

## 1) Goals and success criteria

| Goal | Verification |
|------|----------------|
| **No configuration drift** (code) | Local `main` = `origin/main` = deployed commit on VPS app directory |
| **No uncommitted production changes** | `git status` clean on VPS **inside app path only** |
| **Reproducible build** | `composer install --no-dev`, `npm ci`, `npm run build` succeed from clean checkout |
| **Runtime caches** | `config:cache`, `route:cache`, `view:cache` after deploy |
| **Health** | `/health`, `/ok`, login smoke, critical business route smoke |
| **Load sanity** | k6 scenarios documented; error rate & latency thresholds recorded |

---

## 2) Architecture of truth (single source of truth)

| Layer | Source of truth | Drift risk |
|-------|-----------------|------------|
| Application code | **GitHub `main`** | Manual edits on server |
| PHP dependencies | **`composer.lock`** in repo | Running `composer update` on server |
| JS dependencies | **`package-lock.json`** in repo | Running `npm update` on server |
| Built frontend | **`public/build`** from `npm run build` in CI/CD or deploy script | Editing built files on server |
| Secrets & environment | **NOT in Git** — `.env` on server + secret store | Editing `.env` without backup/audit |
| User uploads / cache | **`storage/`**, `bootstrap/cache` | Wrong permissions, missing symlink |

**Rule:** Production filesystem for the app (except `.env` and `storage/app` user data) must match Git at the tagged commit.

---

## 3) Shared VPS constraint (other projects)

**Server:** `root@62.72.23.5` (example host from operator brief — verify in your inventory).

**Mandatory precautions:**

1. **Never** run `git reset --hard` from `/` or a parent directory that is not exclusively this app.
2. Identify **exact deploy path**, e.g. `/var/www/dar-elkhebra-crm` (placeholder — use your real path).
3. **Backup before reset:** `.env`, `storage/app`, `storage/logs` (if you retain logs), and any `storage/framework` state you must keep.
4. Reload **only** the PHP-FPM pool / site config that serves this app; avoid reloading unrelated pools if your orchestration allows scoped reload.

---

## 4) Phase 0 — Drift detection (mandatory checklist)

Run **locally** (developer workstation):

```bash
cd /path/to/dar-elkhebra-crm
git fetch origin
git status -sb
git log --oneline -5
git rev-parse HEAD
git rev-parse origin/main
# Ahead/behind:
git rev-list --left-right --count HEAD...origin/main
```

Run **on VPS** (app directory only):

```bash
cd /path/to/app
git fetch origin
git status -sb
git rev-parse HEAD
git rev-parse origin/main
git diff --stat
```

**Document:** every modified file, untracked artifact, and commit delta. **Do not deploy** if the tree is dirty without a conscious merge/commit plan.

---

## 5) Phase 1 — Local cleanup (GitHub must lead)

1. Review `git status` — either **commit** with clear message or **discard** intentional junk (never commit secrets).
2. Rebase/merge to align with team policy; push **`main`** (or your release branch).
3. Confirm: `git status` clean; `HEAD == origin/main`.

---

## 6) Phase 2 — VPS hard reset (app directory only)

**Pre-flight backup:**

```bash
cp -a .env .env.bak.$(date +%Y%m%d%H%M)
tar czf ~/storage-backup-dar-elkhebra-$(date +%Y%m%d%H%M).tgz storage/ || true
```

**Hard reset to GitHub:**

```bash
git fetch origin
git checkout main   # or master — align with repo default
git reset --hard origin/main
git clean -fd       # CAREFUL: removes untracked files — confirm no local-only assets needed
git status
```

**Forbidden:** manual “hot patches” on server outside Git. If emergency patch is required, it must be **committed and pushed**, then redeployed.

---

## 7) Phase 3 — Storage handling (no data loss)

- **Keep:** `storage/app` (uploads), important logs if policy requires.
- **Regenerate safely:** `storage/framework/cache`, `sessions` (if file), `views` — after deploy commands.
- **Laravel:** confirm `php artisan storage:link` if public disk URLs are used.
- **`.gitignore`:** ensure `storage/*.key`, logs, and local overrides are ignored; **never** track `.env`.

---

## 8) Phase 4 — Production build (deterministic)

```bash
composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Optional hardening:

```bash
php artisan event:cache
```

---

## 9) Phase 5 — Environment configuration (conceptual)

**Align with your actual `.env` (not committed):**

- **Redis:** `REDIS_CLIENT`, `REDIS_HOST`, cache/queue/session drivers as designed.
- **Sessions in Redis:** `SESSION_DRIVER=redis` (and correct `SESSION_CONNECTION` if custom).
- **Trusted proxies / IPs:** `TrustProxies` / `APP_URL` / `ASSET_URL` consistent with HTTPS termination at nginx.
- **Queue workers:** restart **supervisor** workers for this app after code deploy.

**Drift guard:** Document expected keys in `.env.example` only; production values live in secrets.

---

## 10) Phase 6 — Safe reload (low blast radius)

Examples (adjust to your distro):

```bash
nginx -t && systemctl reload nginx
systemctl reload php8.2-fpm   # or php8.3-fpm — match installed version
```

Use **reload** rather than **restart** where possible to reduce connection drops. Validate other sites on the same host after reload.

---

## 11) Phase 7 — Real server tests (k6)

**Principle:** Run k6 **from the VPS** against **loopback** or **public URL** to measure the full stack; start with **low VUs** on shared production.

Example (adjust script path and thresholds):

```bash
# 50 virtual users — use project script if present:
./deployment/k6/run-e2e-sweeps.sh   # if maintained
# or:
k6 run --vus 50 --duration 2m deployment/k6/real-user-crm.js
k6 run --vus 75 --duration 2m deployment/k6/real-user-crm.js
```

**Record:** http_req_failed rate, p95 latency, iteration rate, and any 5xx spikes.

**Enterprise gate (example):**

- http_req_failed **&lt; 5%** for sustained smoke (tune per endpoint mix).
- No worker crash loop / PHP-FPM OOM during test window.

---

## 12) Phase 8 — Application validation (beyond k6)

| Check | Expected |
|-------|----------|
| `GET /ok` or `/health` | 200, fast |
| Login flow | 200/302 sane, no 419 loop |
| Dashboard / one critical module | 200 for authorized user |
| Queue | Failed jobs not spiking post-deploy |

Run **automated tests** in CI on every merge to `main` where possible (`php artisan test` with appropriate suites).

---

## 13) Phase 9 — Final sign-off table (fill after execution)

| Item | Local | GitHub `origin/main` | VPS (app dir) |
|------|-------|----------------------|---------------|
| **Commit SHA** | `________________` | `________________` | `________________` |
| **`git status`** | clean / dirty | N/A | clean / dirty |
| **Build** | pass / fail | N/A | pass / fail |
| **Caches** | N/A | N/A | applied Y/N |
| **k6 50 VU** | N/A | N/A | fail rate ___%, p95 ___ ms |
| **k6 75 VU** | N/A | N/A | fail rate ___%, p95 ___ ms |

**Drift eliminated:** ☐ Yes — all three SHAs match and VPS tree clean.  
**Production-ready:** ☐ Yes — health, smoke, and load gates passed.

---

## 14) Capacity & performance narrative (template)

After k6 runs, summarize:

1. **Sustainable concurrency** (approximate) before error rate exceeds threshold.
2. **Bottleneck hypothesis** (DB, Redis, PHP-FPM `pm.max_children`, nginx, disk I/O).
3. **Next tuning** (opcode cache already on, Redis session size, query indexes, horizon workers).

---

## 15) Operator runbook — GitHub authentication (no secrets in repo)

- Prefer **SSH deploy keys** (read-only) or **fine-scoped PAT** in **GitHub Actions** / **Deploy hooks**.
- On VPS: `git remote -v` should use SSH or HTTPS with **credential helper**, not embedded tokens in URLs in shared history.

---

## 16) Conclusion

This report establishes **release integrity**: **GitHub is canonical**, the **VPS app directory is a disposable checkout** except for `.env` and `storage` data, and **validation combines health checks, functional smoke, and k6 load evidence**. **Immediate next step:** revoke exposed GitHub token, rotate if needed, then execute Phases 0–9 and complete Section 13.

---

*End of report.*
