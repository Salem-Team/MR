# Premium UI/UX program — Phases 0–10 (mapped to this codebase)

**Role framing:** Principal Product Designer + UX Architect + Senior Frontend Engineer.  
**Reality check:** This CRM is **Laravel + Inertia + Vue 3 + Vuetify 3** with **~360** page files under `resources/js/Pages/**` plus template demos. A **full** Stripe/Notion/Linear-grade pass on **every** screen is a **multi-sprint program** with QA, not a single commit. This document **maps your phases to what exists**, what is **in progress**, and how to execute **without breaking APIs or logic**.

**Authoritative technical audits already in repo:**

| Document | Use for |
|----------|---------|
| [`WORLD-CLASS-UI-SYSTEM-AUDIT-REPORT.md`](./WORLD-CLASS-UI-SYSTEM-AUDIT-REPORT.md) | Design system map, inconsistencies, safe rollout, Part 10 delivery log |
| [`UI-UX-RESPONSIVE-AUDIT-REPORT.md`](./UI-UX-RESPONSIVE-AUDIT-REPORT.md) | Arabic methodology, P0–P3, responsive/global rules |
| [`SYSTEM-WIDE-UI-UX-RESPONSIVE-AUDIT-REPORT-EN.md`](./SYSTEM-WIDE-UI-UX-RESPONSIVE-AUDIT-REPORT-EN.md) | English audit + appendices |
| [`LIGHTHOUSE-LANDING-PERFORMANCE-ROADMAP.md`](./LIGHTHOUSE-LANDING-PERFORMANCE-ROADMAP.md) | Public landing performance (ties to Phase 9) |
| [`UX-INTELLIGENCE-PRODUCT-REPORT.md`](./UX-INTELLIGENCE-PRODUCT-REPORT.md) | First-party UX events, internal dashboard, onboarding hook, A/B scaffold, `ux-intelligence:prune` |
| [`MASTER-SAAS-PROGRAM-REPORT.md`](./MASTER-SAAS-PROGRAM-REPORT.md) | برنامج المنتج الكامل (**15 مرحلة**) — يضع UI/UX/التجاوب/التكيّف ضمن سياق RBAC والأداء والمراقبة والحوكمة |

---

## Phase 0 — Understanding (critical)

**System structure (high level)**

- **Shell:** `resources/js/App.vue`, `resources/js/layouts/layouts/default.vue` (vertical/horizontal).
- **Auth / public:** `layout: 'blank'` pages (login, landing, errors).
- **CRM modules:** `resources/js/Pages/**` (HR, Finance, Work, etc.).

**Roles**

- RBAC from DB + registry (`config/permissions_modules.php`, `PermissionRegistryService`). UI must respect `can:*` and props like `can` on Inertia pages — **do not bypass for “prettier” buttons**.

**Main workflows**

- Projects, tasks, timesheets, HR, finance — each module has its own list/detail patterns; **standardize chrome first** (headers, empty states), then deep UX per module.

**Design based on usage**

- Require **P0 route list** from product (10–15 URLs) or “next module name” per sprint; otherwise work follows **Part 3 order** in `WORLD-CLASS-UI-SYSTEM-AUDIT-REPORT.md`.

---

## Phase 1 — Full UI/UX audit

**Honest scope:** “Scan ALL pages” = **automated grep + spot checks + module-by-module QA**.  
Captured findings: **Part 1** of `WORLD-CLASS-UI-SYSTEM-AUDIT-REPORT.md` (duplicate brand vars, low `.ds-*` adoption, demos surface area, button color mental model, etc.).

**Add per sprint:** one module’s list/detail/forms screenshots + issues table in the same report (appendix).

---

## Phase 2 — Design system (foundation)

**Already created (not started from zero)**

- **Tokens:** `resources/assets/styles/enterprise-design-tokens.scss` (`--ds-*`, spacing grid, semantic colors).
- **Template layer:** `resources/js/@core/scss/template/_design-system.scss`, `theme.ts`, `defaults.ts`.
- **Brand TS:** `resources/js/constants/brandColors.ts` (canonical palette for Vuetify + marketing alignment).

**Ongoing work:** widen adoption of `.ds-page-title`, `.ds-section-title`, `.ds-empty-state`, and **`AppPageHeader.vue`** (see WORLD-CLASS report § “تحديث 2026-03-20”).

---

## Phase 3 — Component rebuild

**Rule:** Do **not** rewrite “all components” globally — **Vuetify is the system**. Rebuild means:

- Shared wrappers only where repetition is high (**`AppPageHeader`**, future small primitives).
- Global SCSS for cards/tables/dialogs in `@core/scss/template/libs/vuetify/**` and `_responsive-pages.scss`.

**Order:** Same as WORLD-CLASS **Part 3** (page chrome → empty states → landing tokens → optional wrappers).

---

## Phase 4 — Premium polish

**Non-breaking levers:** elevation tokens, radius, card hover, consistent page rhythm — see WORLD-CLASS **Part 4** and token file.

---

## Phase 5 — UX improvement

**Priorities**

- Empty states, loading/skeleton consistency, form error clarity (Vuetify + existing patterns).
- Reduce steps only where **product** agrees (otherwise risk breaking workflows).

**No API contract changes** for purely UX experiments.

---

## Phase 6 — Responsive

**Global:** `_responsive-pages.scss`, `_responsive-layout.scss`, layout nav/sidebar (see Arabic audit §3).  
**Per page:** wide tables → horizontal scroll wrappers; fix as you touch each module.

---

## Phase 7 — Dark & light

**Sources:** `resources/js/plugins/vuetify/theme.ts`, `.v-theme--dark` overrides in tokens / design-system SCSS.  
**Checklist:** WORLD-CLASS **Part 5** + Arabic audit.

---

## Phase 8 — Safe implementation

**Hard rules**

- No changes to Inertia props contracts, route names, or controller JSON **for cosmetic refactors**.
- One **module or route group** per PR; smoke: login, one CRUD index, one form, landing.

---

## Phase 9 — Performance-safe design

- No heavy new UI libraries; prefer existing Vuetify + code-splitting.
- Landing: follow [`LIGHTHOUSE-LANDING-PERFORMANCE-ROADMAP.md`](./LIGHTHOUSE-LANDING-PERFORMANCE-ROADMAP.md).
- Avoid cosmetic watchers/computed chains.

---

## Phase 10 — Validation

**Realistic validation**

- Automated: ESLint/Vue, `php artisan test` smoke, build `npm run build`.
- Manual: checklist WORLD-CLASS **Part 9** + RTL + mobile spot checks on **P0 routes**.
- **Playwright / visual regression:** recommended for true “all pages” claims — not bundled in repo by default.

---

# FINAL REPORT (template — honest snapshot at program start)

| # | Item | Status |
|---|------|--------|
| 1 | **UI issues found** | Documented in `WORLD-CLASS-UI-SYSTEM-AUDIT-REPORT.md` Part 1 + responsive audit; demos/CRUD inconsistency called out |
| 2 | **UX problems fixed** | Partial — header unification (`AppPageHeader`) on listed HR/Work/Finance index pages; ongoing per module |
| 3 | **Components rebuilt** | Incremental — global card styling to tokens; `AppPageHeader`; **not** every Vuetify primitive |
| 4 | **Design system created** | **Yes** at token + Vuetify theme level; **adoption** is the remaining work |
| 5 | **Before vs after** | Cards/brand/titles closer to one system; landing colors aligned to `--ds-brand-*` where updated |
| 6 | **Remaining weak points** | Sparse `.ds-*` on many CRUD screens; Finance dashboards with custom heroes; full demo tree; true end-user testing not exhaustive |

---

## Strict rules (your list — enforced in this program)

| Rule | How we comply |
|------|----------------|
| No blind redesign | P0 routes / module-per-PR + audits above |
| No breaking system | Presentational/CSS-first; no API churn for polish |
| No ignoring performance | Lighthouse roadmap + avoid heavy deps / useless reactivity |

---

**Next actionable step for stakeholders:** Send **P0 URLs** (or next module name, e.g. “Tickets + Tasks only”) so implementation work is **sequenced and measurable** instead of open-ended “entire system.”

**See also (cross-program):** [`MASTER-SAAS-PROGRAM-REPORT.md`](./MASTER-SAAS-PROGRAM-REPORT.md) · [`deployment/README.md`](./README.md)
