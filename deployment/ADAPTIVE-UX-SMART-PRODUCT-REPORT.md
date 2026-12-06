# Adaptive UX — Smart Product Layer (Rule-Based, No AI)

**Scope:** Logic-only personalization on top of existing **UX Intelligence** (`ux_product_events`, batched ingest, `/ux-intelligence`).  
**Constraints:** No external AI APIs, no ML models, no heavy per-request computation.

---

## 1) Adaptive features implemented

| Area | Implementation |
|------|------------------|
| **Context** | `new` \| `regular` \| `power` from account age + event volume (90d) — `AdaptiveUxService::resolveContext()` |
| **Shortcuts** | Top 5 paths by `page_view` count (30d), labeled via `config/adaptive_ux.php` → `path_labels` |
| **Recent (power users)** | Last distinct paths by latest visit; surfaced in UI when `context === 'power'` |
| **Suggestions** | Rule-based: onboarding hint for new users; open assigned tasks → link to `/work/tasks` |
| **Friction** | Paths with ≥ N `page_view` in 24h (default 5) → warning-style messages |
| **Role + rules** | `role_path_boost` in `config/adaptive_ux.php`: permission-checked score boosts per `users.role` so shortcuts/nav favor relevant modules (cold-start + tie-breaking with telemetry) |
| **UI density hint** | `ui_mode`: `guided` (new) / `standard` / `dense` (power) — exposed on `adaptive_ux` and `data-adaptive-ui-mode` for styling or future layout tweaks |
| **Delivery** | Shared Inertia prop `adaptive_ux` from `HandleInertiaRequests`; `AdaptiveInsightsBar.vue` in `App.vue`; **sidebar** block «وصول سريع» (`Sidebar.vue`, top 4 shortcuts) |
| **Cache invalidation** | After UX ingest (`UxIntelligenceController`); plus **`HandleInertiaRequests::forgetAuthUserCache`** (تحديث مستخدم/صلاحيات) يُبطّل أيضاً كاش `adaptive_ux` حتى تنعكس مسارات الدور والصلاحيات فوراً |

---

## 2) Behavior tracking added (or reused)

Tracking is **not duplicated**: the adaptive layer **consumes** the same pipeline documented in **`deployment/UX-INTELLIGENCE-PRODUCT-REPORT.md`**:

- Page views, clicks, navigation (client batch → server throttle → `ux_product_events`).
- Adaptive aggregates are **read-only summaries** (counts, grouped paths) with bounded queries and TTL cache.

---

## 3) UX improvements achieved

- **Personalized shortcuts** reduce time-to-common-destinations for repeat workflows.
- **Context-aware copy** (more guidance for new users; denser shortcuts for power users).
- **Proactive nudges** (incomplete tasks) without guessing — straight CRM state.
- **Friction visibility** flags repeated returns to the same page (possible confusion or missing affordance).

---

## 4) Performance impact (minimal by design)

| Mechanism | Effect |
|-----------|--------|
| Per-user cache key `adaptive_ux:v2:user:{id}` | One aggregate build per TTL (default **600s**), not per click |
| Bounded SQL | Limited windows (24h / 30d / 90d), `LIMIT` on groups |
| Guest / disabled | `guestPayload()` — no DB |
| Ingest path | Cache bust only when new batch is stored |

**Net:** Shared prop cost is dominated by existing Inertia + auth; adaptive adds **cached** array payload.

---

## 5) System “intelligence” level (honest framing)

**Level:** **Deterministic, explainable personalization** — not inference.

- Strengths: transparent rules, ops-tunable thresholds, no vendor lock-in, no model drift.
- Limits: no semantic understanding; labels and thresholds must be maintained in `config/adaptive_ux.php`.

---

## 6) Self-optimization loop (operational)

1. **Track** — UX intelligence + optional review of `/ux-intelligence`.
2. **Detect** — friction alerts in the bar + SQL/dashboards on `ux_product_events`.
3. **Tune** — adjust `thresholds`, `friction.repeat_page_views_24h`, and `path_labels`; deploy config.
4. **Monitor** — user feedback, support tickets, repeat friction IDs.

This loop is **human-in-the-loop configuration**, not auto-rewriting UI code.

---

## 7) Configuration (env)

See **`.env.example`** — `ADAPTIVE_UX_ENABLED`, `ADAPTIVE_UX_CACHE_TTL`.  
Full labels and thresholds: **`config/adaptive_ux.php`**.

---

## 8) Tests

`tests/Feature/AdaptiveUxTest.php` — Inertia shared `adaptive_ux` shape + shortcuts from seeded events.

---

## 9) See also

- [`MASTER-SAAS-PROGRAM-REPORT.md`](./MASTER-SAAS-PROGRAM-REPORT.md) — **المرحلة 10** (تكيّف منطقي) ضمن برنامج الـ 15 مرحلة.
- [`deployment/README.md`](./README.md) — فهرس وثائق `deployment/`.
- [`PERFORMANCE-FIRST-SRE-CHARTER.md`](./PERFORMANCE-FIRST-SRE-CHARTER.md) · [`RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md`](./RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md) — لا تضع تتبعاً ثقيلاً يخالف دورة الطلب الآمنة.
