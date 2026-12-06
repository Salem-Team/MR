# World-class UX — Strategy, full-system audit & roadmap

**Product:** Dar El-Khebra CRM  
**Stack:** Laravel · Inertia.js · Vue 3 · Vuetify 3 · Enterprise design tokens (SCSS)  
**Document version:** 1.0  
**Date:** 2026-03-20  

**Scope note:** This pass follows the rule *understand workflows before changing UI*. Findings combine **architecture review** (navigation, roles, feedback, tokens, layout), **code inspection**, and the existing **system-wide responsive audit** ([`SYSTEM-WIDE-UI-UX-RESPONSIVE-AUDIT-REPORT-EN.md`](./SYSTEM-WIDE-UI-UX-RESPONSIVE-AUDIT-REPORT-EN.md)). A **full pixel audit of every screen** still requires a dedicated QA cycle on staging (hundreds of Vue pages under `resources/js/Pages/**`).

---

## Executive summary

The application already has a **serious UX foundation**: RTL-first layout, permission-aware sidebar, centralized design tokens (`enterprise-design-tokens.scss`), global responsive rules, flash toasts, global confirm/alert, offline banner, and breadcrumb labelling in the main shell. The largest gaps versus Stripe/Notion/Linear are **information architecture depth** (especially Finance), **consistency of page-level patterns** (headers, tables, empty states), and **unified loading perception** (global progress vs “instant” navigation).

This document delivers **Parts 1–10** as requested: audit, flow optimization principles, visual hierarchy, micro-interactions, safe refactoring rules, responsive strategy, consistency, performance guardrails, testing checklist, and a **before vs after** section (before = current state; after = target state + backlog).

---

## Part 0 — How the product is actually organized (required context)

### Primary shell

- **Layout:** `resources/js/layouts/layouts/default.vue` chooses vertical vs horizontal nav; production CRM uses **`DefaultLayoutWithVerticalNav.vue`** with **`Sidebar.vue`**.
- **Navigation source:** `resources/js/navigation/vertical/apps-and-pages.ts` — Arabic, grouped, **permission-tagged** items.
- **Filtering:** `resources/js/composables/useFilteredNavItems.ts`:
  - **Superadmin / admin:** full sidebar.
  - **Client:** compact “منطقة العميل” list (dashboard, profile optional, projects, contracts, invoices, statement, calendar, tickets, reports).
  - **Employee / staff:** same tree as admins but **pruned by `user.permissions`** (nested groups filtered).

### Design system (global)

- **Tokens:** `resources/assets/styles/enterprise-design-tokens.scss` — brand, semantic states, type scale, 8px spacing, radii, shadows, focus, sidebar (light/dark).
- **Global behavior:** `resources/js/App.vue` — theme sync, CASL/permissions, **`FlashToast`**, **`GlobalAlertSnackbar`**, **`GlobalConfirmDialog`**, **`OfflineBanner`**, `window.alert` routed to dialog store.

---

## Part 1 — UX audit (full system, architecture-level)

### User journeys (mapped to code)

#### A) Admin / superadmin

1. Land on `/` → redirect to **`/dashboard`** if authenticated (`routes/web.php`).
2. **Sidebar:** all groups visible (`useFilteredNavItems`).
3. Typical loops: **Clients → Projects → Tasks / Roadmap → Finance documents → Reports**; **HR** operational tasks; **Settings** for profile and account.

#### B) Staff (permission-based)

1. Same shell; **sidebar subset** only.
2. **Risk:** users with narrow permissions see **shallow** menus — good for focus; **risk** is discovering features that exist only as deep links or in-page buttons (mitigate with **in-app help / empty-state CTAs** on key index pages).

#### C) Client

1. **Fixed short nav:** dashboard, optional profile, projects, contracts, invoices, client statement (with `client_id` when known), calendar, tickets, reports (`getClientNavItems`).
2. **Strength:** clear “portal” mental model. **Gap:** ensure every client-facing page **states context** (which client, which project) in the header.

#### D) Employee

1. **HR + work** emphasis: profile, projects, tasks, attendance, leaves, permission requests, salary, appreciations, calendar, tickets, reports (`getEmployeeNavItems`).
2. **Alignment:** matches “I show up, I execute tasks” — good.

#### E) Project / work loop (cross-role)

1. **Entry:** `/work/projects` (permission `work.projects.view`).
2. **Depth:** tasks (`/work/tasks`, Kanban), contracts, roadmaps (`/work/roadmap`), timesheets (routes in `web.php`), project chat (new module).
3. **Shell support:** breadcrumbs in `DefaultLayoutWithVerticalNav.vue` include segments like `work`, `projects`, `tasks`.

### Issue categories (problems found)

| ID | Area | Problem | Impact | Severity |
|----|------|---------|--------|----------|
| P1 | Navigation | **Finance** group is long (many siblings under one flyout) | Scanning cost, especially on first use | High |
| P2 | Navigation | **الرئيسية** mixes dashboard utilities with **site CMS** (contact, services, landing messages) | Conceptual blur for admins who care only about CRM vs marketing site | Medium |
| P3 | Navigation | Two audit concepts: **سجل النظام** vs **سجل التدقيق** | Users may not know which to open | Medium |
| P4 | Feedback | **Inertia loading indicator** is disabled in `default.vue` (commented) | No global “request in flight” signal; power users may double-submit | Medium |
| P5 | Consistency | Large **template/demo** tree under `resources/js/Pages/pages/**` coexists with CRM pages | Developer confusion; risk if any demo route is ever exposed | Low–Medium |
| P6 | Responsive | Some pages still use **inline min-width** on table/filter cells (per responsive audit) | Horizontal scroll or cramped mobile toolbars | Medium |
| P7 | Tables | Master lists on small viewports rely on **scroll** more than **card fallbacks** | Usable but not “Linear-level” density switching | Medium |
| P8 | Visual hierarchy | Tokens exist globally; **per-page** headings/actions still vary | Uneven “premium” feel module to module | Medium |
| P9 | Micro-interactions | Global hover/focus/skeleton styles exist; **not every list** uses skeletons during fetch | Perceived speed varies by page | Low–Medium |

### Friction / hesitation hotspots (predicted)

- **First-time finance user:** choosing between similar reports (trial balance vs GL vs balance sheet) without a one-line description in the nav.
- **Mobile admin:** deep menus in overlay drawer — mitigated by sidebar search, but **search must stay fast** (already limited to 8 results in header search).
- **Permission denial:** user must infer missing menu vs broken app — ensure **403 / not-authorized** pages are friendly (you have unified error pages; verify copy).

---

## Part 2 — UX flow optimization (principles & concrete targets)

### Principles

1. **Reduce depth for top tasks:** surface the **3–5 daily actions** per role at group level or pinned shortcuts (navbar shortcuts already exist — align with real usage metrics).
2. **Group by intent, not only by module:** e.g. “الموقع العام” sub-group under الرئيسية for site contact/services/landing messages.
3. **Keep one obvious path** to the same capability (avoid duplicate menu labels unless scopes differ clearly).
4. **In-page flows:** prefer **single-screen create** with progressive disclosure over long wizard unless compliance requires steps.

### Concrete targets (backlog)

- **Finance IA:** optional second-level grouping in UI copy only (محاسبة / فوترة / بنوك / عهد / تقارير) — either as **subsection headings inside the expanded menu** (component enhancement) or split parent groups (careful with permission parity).
- **Project loop:** from project show, ensure **primary actions** (tasks, chat, financial summary if allowed) are **visible above the fold** on desktop and **sticky action bar** on mobile.

---

## Part 3 — Visual hierarchy (critical)

### Already in place

- Typography and spacing tokens (`--app-font-*`, `--ds-space-*`).
- Semantic colors for success/warning/error/info.
- Sidebar contrast and active states.

### Gaps to close (incremental)

1. **Page title + primary action** pattern: one row, title left (RTL: right), **one** primary `VBtn` + overflow menu for secondary actions.
2. **Secondary actions:** `variant="text"` or `tonal` — avoid multiple filled primaries.
3. **Data density:** use **tabs or filters** instead of stacking many cards on dashboard-like pages.

---

## Part 4 — Micro-interactions (premium, lightweight)

### Recommended (low CPU, CSS-first)

- **Buttons:** keep subtle `transform` / opacity on press (already referenced in global styles per responsive audit).
- **Focus:** ensure `:focus-visible` rings use `--ds-*` focus token consistently on custom components.
- **Lists:** skeleton rows for **first paint** on heavy index pages (Inertia visits).
- **Transitions:** prefer **150–200ms** opacity/transform; avoid animating **layout-affecting** properties on large tables.

### Optional (Inertia)

- Re-enable a **thin top progress bar** on `router.on('start')` / `finish` with debounce to avoid flicker on fast responses — **tradeoff** with current “instant navigation” comment in `default.vue`; A/B on staging.

---

## Part 5 — Safe refactoring (no breaking)

Rules aligned with your constraints:

1. **Do not change API contracts** or controller response shapes for UX-only work.
2. **Prefer:** shared presentational components, SCSS utilities, Vuetify props — not business logic moves.
3. **Component-by-component:** start with **top-traffic** routes (dashboard, projects index, tasks, attendance, invoices index).
4. **Feature flags:** use `config/features.php` if a UX change is broad (you already have features config in repo).

---

## Part 6 — Responsive UX (advanced)

### Already documented

See [`SYSTEM-WIDE-UI-UX-RESPONSIVE-AUDIT-REPORT-EN.md`](./SYSTEM-WIDE-UI-UX-RESPONSIVE-AUDIT-REPORT-EN.md): breakpoints (≤374 / 480 / 599 / 639 / 919px), sidebar overlay, dialogs full-screen on small phones, iOS 16px input rule, pagination wrap.

### Product-level next steps

- **Mobile tables:** for 3–5 highest-traffic tables, add **card rows** or **expandable rows** (module-specific).
- **Prioritize actions:** collapse filter bars into **single “تصفية”** button with badge count.

---

## Part 7 — Design consistency

### Unified systems (already)

- **Flash:** `FlashToast.vue` for server `flash.success` / `flash.error`.
- **Alerts/confirms:** `GlobalConfirmDialog` + dialog store (including `alert` shim).
- **Theme:** Vuetify + config store + `enterprise-design-tokens.scss`.

### Enforcement checklist for new UI

- Use **`var(--ds-*)` / `var(--app-*)`** instead of raw hex.
- Use **existing** `VBtn` patterns; centralize custom buttons in **`AppButton.vue`** where possible (`resources/js/components/AppButton.vue`).
- Validation: prefer **consistent** `VAlert` + field `error-messages` from Inertia errors (same copy tone: short Arabic, actionable).

---

## Part 8 — Performance-safe UX

Guardrails:

- **No heavy computed chains** on large tables without pagination/virtualization.
- **Lazy load** rare dialogs and heavy charts (`defineAsyncComponent` where already a pattern).
- **Memoize** filtered lists when datasets are client-side and &gt; ~200 rows.
- **Avoid** layout thrashing: don’t animate `width`/`height` on tables; use `opacity`/`transform`.

**UX must not slow the system:** prefer CSS and small composables over new global watchers.

---

## Part 9 — UX testing (critical)

### Task-based tests (staging)

| Persona | Task | Success criteria |
|---------|------|------------------|
| Admin | Create client → create project → add task | No dead ends; flash confirms; breadcrumbs make sense |
| Staff | Log attendance / request leave | Obvious entry from sidebar; mobile usable |
| Client | Open statement for self | Correct client context; PDF/download if applicable |
| Finance | Post journal → run trial balance | Menus discoverable; errors explain fix |

### Technical checks

- No **CLS** on nav open (sidebar overlay).
- No **double scrollbars** on tables (wrapper discipline).
- **Keyboard:** focus trap in dialogs; skip links if you add dense admin tables.

---

## Part 10 — Before vs after

### 1) Problems found (summary)

- Deep finance navigation; mild conceptual mixing in “الرئيسية”; possible confusion between audit logs; global loading feedback disabled; residual inline layout on some pages; table-first mobile experience on some modules; page-level inconsistency despite strong tokens.

### 2) UX improvements applied (code — 2026-03-20 follow-up)

- **Sidebar — أقسام بصرية داخل القوائم المنسدلة:** دعم `isSection` في `SidebarDropdown.vue` + إزالة أقسام فارغة بعد فلترة الصلاحيات (`pruneNavSections` في `useFilteredNavItems.ts`).
- **هيكلة القائمة:** إعادة ترتيب وتقسيم `navigation/vertical/apps-and-pages.ts` (الرئيسية، الأدوار، الإدارة، HR، المالية مع عناوين فرعية واضحة، تسميات أوضح لسجلات التدقيق).
- **تغذية راجعة التنقل:** لون شريط Inertia/NProgress متوافق مع `--ds-primary` + `delay` 160ms في `main.js`؛ تنسيق `#nprogress` في `styles.scss`.
- **Flash toast RTL-aware:** `location="top end"` في `FlashToast.vue`.
- **قائمة الملفات (موبايل/تابلت):** صفحة `Work/Projects/Index.vue` تعرض **بطاقات** بدل `VDataTableServer` عند `mdAndDown`، مع **ترقيم خادمي** (`goToPage` + `VPagination`) وعدم تحميل الجدول الثقيل على الشاشات الضيقة.
- **العملاء والمهام:** نفس النمط في `Clients/Index.vue` (ترقيم API من 1 مع `page` داخلي 0 للجدول) و`Work/Tasks/Index.vue` (صفحة المهام 1-based + `goToTasksPage`).
- **الفواتير:** `Finance/Invoices/Index.vue` — بطاقات عند `mdAndDown` + `goToInvoicesPage` / `VPagination` مع نفس الفرز والمرشحات.
- **الشكاوي:** `Tickets/Index.vue` — بطاقات عند `mdAndDown`؛ **ترقيم الصفحات** عبر `goToTicketsPage` + `ticketsQuery` ليحافظ على **كل مرشحات البحث** (إصلاح سلوك سابق كان يمرّر `page` فقط).
- **الموظفون (HR):** `HR/Employees/Index.vue` — بطاقات عند `mdAndDown` + `VPagination` مع `refresh()`؛ إصلاح **`updatePerPage`** لاستدعاء `refresh()` بعد تغيير حجم الصفحة (كان يحدّث القيم دون طلب خادم).
- **فئات SCSS موحّدة:** `@core/scss/template/_responsive-pages.scss` — `.ds-mobile-list-wrap`، `.ds-mobile-list-card`، `.ds-mobile-list-card__actions`، `.ds-mobile-list-card__title` لإعادة استخدام نفس المظهر عبر الصفحات.
- **Prior work** (responsive audit): انظر [`SYSTEM-WIDE-UI-UX-RESPONSIVE-AUDIT-REPORT-EN.md`](./SYSTEM-WIDE-UI-UX-RESPONSIVE-AUDIT-REPORT-EN.md).

### 3) Flow improvements (target / recommended)

- Regroup “site” items under a clear sub-mental-model; add optional finance sub-group labels; strengthen project **hub** pages; clarify audit log naming in UI copy.

### 4) Performance impact

- **Neutral أو أفضل بصرياً دون تكلفة JS إضافية:** منطق الأقسام في السايدبار = `computed` خفيف؛ شريط NProgress موجود أصلاً في Inertia (ضبط لون/تأخير فقط)؛ تنسيق CSS للشريط خفيف جداً.
- تم إصلاح صفحات قالب (Vue مكرر `class`) كانت تكسر `npm run build` — لا تأثير على وقت التشغيل، فقط جودة البناء.

### 5) Remaining UX risks

- **Admin cognitive load** on first week.
- **Permission-pruned menus** hiding features that are still linked from emails or bookmarks → need clear **403** messaging.
- **Regression risk** if demo/template pages are wired to production routes.

---

## Recommended implementation order (next sprints)

1. **Top 10 routes** quantitative list from analytics (or server logs) → align **headers + primary actions**.
2. **Finance nav** — copy/structure pass (low risk) → optional component for **grouped submenu labels**.
3. **Global loading** — staging experiment with Inertia progress + 100ms debounce.
4. **Mobile** — card layouts for **one** high-traffic table as a pattern, then replicate.

---

## References (code)

- Sidebar nav: `resources/js/navigation/vertical/apps-and-pages.ts`
- Nav filtering: `resources/js/composables/useFilteredNavItems.ts`
- Shell: `resources/js/layouts/layouts/components/DefaultLayoutWithVerticalNav.vue`
- Tokens: `resources/assets/styles/enterprise-design-tokens.scss`
- Global feedback: `resources/js/App.vue`, `resources/js/components/FlashToast.vue`
- Prior audit: `deployment/SYSTEM-WIDE-UI-UX-RESPONSIVE-AUDIT-REPORT-EN.md`

---

*End of document.*
