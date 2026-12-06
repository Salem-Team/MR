# UX Intelligence & product experience — delivery report (2026-03-20)

**Scope:** First-party, lightweight UX signals + internal analytics + onboarding hook + A/B scaffolding.  
**Constraints:** No third-party trackers, bounded batch + throttle, no change to business APIs.

---

## 1) UX intelligence added

| Piece | Location |
|--------|-----------|
| Event store | `ux_product_events` migration |
| Ingest API | `POST /ux-intelligence/events` (`UxIntelligenceController@ingest`), `throttle:120,1` |
| Client batching | `resources/js/composables/useUxIntelligence.ts` — `page_view`, `time_on_page`, `trackUxAction()` |
| Wiring | `resources/js/App.vue` calls `useUxIntelligence()` once |
| Config | `config/ux_intelligence.php` + `.env.example` keys |

Optional: `UX_INTELLIGENCE_SAMPLE_RATE` & disable via `UX_INTELLIGENCE_ENABLED=false`.

---

## 2) User behavior insights (expected)

After traffic accumulates, admins can infer:

- **Top paths** — where people actually work.
- **Event mix** — `page_view` vs `time_on_page` vs `click` (from `trackUxAction`).
- **Daily volume** — growth or anomalies.

**Not claimed:** funnel “drop-off” modeling beyond time-on-page between navigations (can be extended later).

---

## 3) UX improvements applied (this delivery)

| Item | Detail |
|------|--------|
| **Internal dashboard** | `GET /ux-intelligence` — `can:audit_logs.view`, Inertia `ux-intelligence/Dashboard.vue` |
| **Onboarding** | `users.ux_onboarding_completed_at` + dismiss `POST /ux-intelligence/onboarding/dismiss` + `UxOnboardingBanner.vue` (skippable) |
| **A/B scaffolding** | `config('ux_intelligence.experiments')` + deterministic variant in `HandleInertiaRequests` → `props.ux_intelligence.experiments` (empty by default) |
| **App entry fix** | `resources/js/app.js` imports `./App.vue` (path corrected) |

---

## 4) Engagement improvements (expected)

- Slightly **higher completion** for new users if onboarding reduces “where do I go?” friction.
- **Data-informed** iteration: which modules to polish first from path counts.

---

## 5) Remaining UX risks

| Risk | Mitigation |
|------|------------|
| **Privacy / notice** | Document in internal policy; events tied to authenticated users. |
| **Storage growth** | Mitigated by `ux-intelligence:prune` (weekly schedule); tune `--days` if needed. |
| **PII in `meta`** | Discourage sending free text; validate if you extend schema. |
| **Double counting** | Single `useUxIntelligence()` in `App.vue`; use exported `trackUxAction()` elsewhere. |

---

## 6) Recommendations for scaling

1. **Retention:** `php artisan ux-intelligence:prune --days=90` (scheduled weekly Sundays 04:15 in `routes/console.php`). Adjust `--days` or disable the schedule if you need longer retention.  
2. **Aggregation table** (optional) for faster dashboards on very large datasets.  
3. **Funnel definitions** in config (ordered paths) for drop-off metrics.  
4. **Playwright** smoke on P0 routes after UI experiments.  
5. **Wire `trackUxAction`** on high-value CTAs (create project, submit leave, etc.) incrementally.

---

## Navigation

- Sidebar: **تحليلات تجربة المستخدم** (same permission as observability: `audit_logs.view`).

---

*Related docs:* [`PREMIUM-UI-UX-PROGRAM-PHASES-0-10.md`](./PREMIUM-UI-UX-PROGRAM-PHASES-0-10.md) · [`ADAPTIVE-UX-SMART-PRODUCT-REPORT.md`](./ADAPTIVE-UX-SMART-PRODUCT-REPORT.md) (consumes these events) · [`MASTER-SAAS-PROGRAM-REPORT.md`](./MASTER-SAAS-PROGRAM-REPORT.md) (**Phases 10–12**: telemetry → adaptive → self-validation/CI)
