# System-Wide UI/UX & Responsive Design — Audit Report (English)

**Product:** Dar El-Khebra CRM  
**Stack:** Laravel · Inertia.js · Vue 3 · **Vuetify 3** · SCSS (not Tailwind for app chrome)  
**Report version:** 1.1  
**Date:** 2026-03-20  

---

## Executive summary

This codebase already implements a **centralized enterprise design system** (brand colors, typography scale, spacing, light/dark tokens, sidebar, tables, forms, dialogs, pagination, safe-area, RTL). A full **pixel-by-pixel review of every screen** in one pass is not feasible without a dedicated QA cycle: there are **hundreds** of Vue pages under `resources/js/Pages/**` plus template/demo routes.

This report:

1. Documents **what is already enforced globally** (Parts 2–4, 7 in part, 9 in part).  
2. Records **audit methodology** and **remaining risk areas** (Parts 1, 8, 10).  
3. Lists **concrete changes applied in this session** (incremental hardening).

---

## Part 1 — Full UI/UX audit (critical)

### Reality check

| Area | Approximate scale |
|------|-------------------|
| Inertia/Vue pages | ~360+ under `resources/js/Pages/**/*.vue` |
| Shared components | Large tree under `resources/js/components`, `@core`, layouts |
| Template/demo pages | `resources/js/Pages/pages/**` (may not all be production routes) |

**Method used:** Architecture and **global stylesheet review** + **pattern grep** (e.g. inline `width` / `min-width` on pages) + **spot checks** against existing Arabic audit (`deployment/UI-UX-RESPONSIVE-AUDIT-REPORT.md`).

### Issue categories observed (system-level)

| Category | Typical cause | Global mitigation already in repo |
|----------|---------------|-----------------------------------|
| Horizontal scroll | Wide tables, flex `min-width`, long strings | `overflow-x: hidden` on `html`/`body`/`#app`; table wrappers scroll; `min-width: 0` on columns |
| Cramped mobile toolbar | Search + actions | Navbar rules ≤919px in `styles.scss` + layout component |
| Dialogs too small on phone | Fixed max-width | Full-viewport dialog ≤599px in `_responsive-pages.scss` |
| iOS input zoom | Font size &lt; 16px on fields | `font-size: 16px` on `.v-field__input` ≤599px |
| Inconsistent spacing | Ad-hoc margins | `--app-gutter-x` scale in `_responsive-layout.scss` |

### Page-level exceptions

Some pages still use **inline `min-width` / `max-width`** on table cells or filters (grep hits include Roadmaps, HR Board, observability demos). Prefer utilities in `_responsive-pages.scss` (e.g. `.text-truncate-max*`, `.col-min-*`) or responsive `min()` widths to avoid overflow on 320px viewports.

---

## Part 2 — Responsive design (high priority)

### Breakpoints in use

- **≤374px / ≤480px / ≤599px:** Touch targets, typography, padding tightening, dialogs.  
- **≤639px:** Avoid double horizontal padding with `.v3-main-frame`.  
- **≤919px:** Sidebar becomes overlay; main column full width (`DefaultLayoutWithVerticalNav.vue` + SCSS).  
- **768px / 1024px / 1280px:** `.app-grid` and dashboard layouts.

### Changes in this session

1. **Pagination (mobile):** `.v-pagination` now **wraps** and **centers** under 599px (`_responsive-pages.scss`) so controls do not force horizontal overflow on narrow devices.  
2. **Account settings — notification rows:** Replaced `style="min-width: 200px"` with **`.ds-pref-text`** (`min-width: 0`, `max-width: 100%`) so label blocks flex safely next to switches.  
3. **Long log/code content:** `pre` scrolls inside its container; inline `code` breaks long tokens (`styles.scss`).

---

## Part 3 — Design system enforcement

**Source of truth:** `resources/assets/styles/enterprise-design-tokens.scss`  

Covers: brand primary/secondary, semantic states, typography variables, 8px spacing scale, radii, shadows, transitions, focus ring, sidebar tokens for light/dark.

**Global application:** `resources/assets/styles/styles.scss` + `resources/js/@core/scss/template/_responsive-pages.scss` + `resources/js/styles/_responsive-layout.scss`.

**Convention for new UI:** Prefer `var(--ds-*)`, `var(--app-*)`, and Vuetify theme RGB (`rgb(var(--v-theme-*))`) instead of hard-coded hex in components.

---

## Part 4 — Dark & light mode

Dark tokens are defined under `.v-theme--dark` / `[data-theme="dark"]` in `enterprise-design-tokens.scss`, aligned with Vuetify’s theme surface/on-surface.  

**Residual risk:** Custom gradients or one-off `background:` in isolated pages may diverge from tokens — fix **per page** when discovered in QA.

---

## Part 5 — Component refactoring

**Not done as a big bang** (would be high churn). Recommended backlog:

- Extract repeated **page headers** / **filter bars** / **data table shells** into shared components once the top 10 routes are identified.  
- Replace inline table column widths with **shared utility classes** (several already exist in `_responsive-pages.scss`).

---

## Part 6 — UX improvements

Already present globally: card hover/focus, button active scale, list hover, snackbar typography, empty/error state classes (`.ds-empty-state`, `.ds-error-state`), skeleton styling, flash toasts (`App.vue`).

**Optional next steps:** Route-level loading overlays (Inertia `router.on('start')`) where not yet unified.

---

## Part 7 — Tables & data UI

**Strategy in repo:** Horizontal scroll inside `.v-table__wrapper` / `.table-responsive-wrap`, minimum table width on small viewports to preserve readability, RTL header alignment.

**Actions column (~<1300px and any horizontal scroll):** The **last column** of standard Vuetify `VDataTable` / `VTable` (structure: `v-table__wrapper > table`) is **sticky** with `inset-inline-end`, solid background, and edge shadow so action icons stay visible while scrolling. Global `.actions-cell` uses `flex-wrap: nowrap`. Opt out with root class `no-sticky-actions-col` when the last column is not actions (e.g. totals). Implemented in `resources/js/@core/scss/template/libs/vuetify/components/_table.scss`. **Applied in code** on report tables under `Pages/Reports/**` and `Pages/Finance/Reports/**`, plus read-only dashboards (e.g. UX intelligence, KPI measurements, ecommerce order line items, salaries inventory) and account/security **Recent devices** tables (`AccountSettingsSecurity.vue`, `CustomerTabSecurity.vue`, `UserTabSecurity.vue`). Template **VDataTable** demos under `resources/js/views/demos/forms/tables/data-table/` use `no-sticky-actions-col` when the last column is not an actions/tool column (demos with **ACTIONS** or **DELETE** as the last header keep default sticky). This avoids numeric/status columns being stuck as if they were action toolbars.

**Optional product enhancement:** Row-expansion or **card layout** for specific master-detail tables on mobile (requires design sign-off per module).

---

## Part 8 — Responsive testing (mandatory)

**Recommended matrix (per release):**

| Viewport | Width |
|----------|--------|
| Mobile | 375px (also 320px spot check) |
| Tablet | 768px |
| Laptop | 1024px |
| Desktop | 1280px+ |

**Critical paths:** Login, dashboard, clients list/detail, one finance report, attendance, one project/work screen, settings, notifications.

Automated visual regression (e.g. Playwright + screenshots) is **not** configured in this report’s scope; `package.json` includes `@playwright/test` for potential extension.

---

## Part 9 — Frontend performance

- **Route-level code splitting:** Inertia resolves pages via dynamic imports → async chunks per route (see comment in `vite.config.js`).  
- **Vendor chunking:** `manualChunks` splits Vuetify, Inertia, charts, FullCalendar, i18n, etc.  
- **CSS:** `cssCodeSplit: true`.

**Rendering:** Avoid unnecessary `computed` dependencies and large lists without virtualization where profiling shows jank (case-by-case).

---

## Part 10 — Final checklist

### UI issues found (representative, not exhaustive)

1. Scattered **inline dimensions** on some Pages (filters, table cells).  
2. **Template/demo** routes may not match product priorities.  
3. **Wide finance/report** views need manual pass when data volume is high.

### Responsive fixes (this session)

| Item | File(s) |
|------|---------|
| Pagination wrap/center on small screens | `_responsive-pages.scss` |
| Settings preference rows without forced 200px min-width | `Settings.vue`, `.ds-pref-text` in `_responsive-pages.scss` |
| `pre` / `code` overflow behavior | `styles.scss` |

### Components refactored

- **Settings.vue:** Inline styles → design-system-aligned class.

### UX improvements added

- Better **pagination ergonomics** on narrow viewports.  
- **Safer** settings layout next to switches.  
- **Readable** monospace content without breaking the page width.

### Before vs after (targeted)

| Before | After |
|--------|--------|
| Preference text column `min-width: 200px` could compete with switch on ~320px | Flex child `min-width: 0` + full max-width containment |
| Long `pre`/`code` could widen layout | Scroll / wrap contained to content area |
| Pagination row could overflow | Wrapped, centered row |

### Remaining weak areas

1. **Per-module table** mobile strategies (cards vs scroll) where product requires it.  
2. **Grep-driven cleanup** of remaining inline widths across Pages.  
3. **Formal visual regression** pipeline for releases.  
4. **Demo/template** pages: confirm which are shipped to users and either align or exclude from nav.

---

## Related internal documents

- `deployment/UI-UX-RESPONSIVE-AUDIT-REPORT.md` — Arabic audit + methodology (v1.0).  
- `deployment/LIGHTHOUSE-LANDING-PERFORMANCE-ROADMAP.md` — public landing performance.  
- `deployment/WORLD-CLASS-UI-SYSTEM-AUDIT-REPORT.md` — design system map, rollout plan, delivery log.  
- `deployment/PREMIUM-UI-UX-PROGRAM-PHASES-0-10.md` — phases 0–10 mapped to this repo (program entry).  
- `deployment/FINAL-PERFORMANCE-CERTIFICATION.md` — server `wrk` certification + `deployment/` doc index (§15).  
- `deployment/PERFORMANCE-FIRST-SRE-CHARTER.md` — performance-first SRE rules + consolidated report (edge vs app, queues, cache).  
- `deployment/RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md` — DB circuit breaker, health endpoints, graceful degradation, failure map.  
- `deployment/UX-INTELLIGENCE-PRODUCT-REPORT.md` — lightweight first-party UX analytics + internal dashboard + `php artisan ux-intelligence:prune`.  
- `resources/assets/styles/enterprise-design-tokens.scss` — design tokens.  

---

## Appendix A — Continuation (2026-03-20)

**Goal:** Remove inline `width` / `min-width` / `max-width` (px) from high-traffic pages; use shared utilities in `_responsive-pages.scss`.

**New utility classes:** `text-truncate-max-md`, `text-truncate-max-xl`, `text-max-400`, `input-cap-*`, `filter-min-*`, `filter-field-120-160`, `filter-field-180-220`, `progress-cap-140`, `progress-range-80-120`, `select-min-130`, `select-range-110-120`, `col-label-140`, `color-swatch-sm`, `stat-icon-80`, plus `col-min-160` / `180` / `220`.

**Pages updated:** `Work/Roadmaps/Index.vue`, `Work/Roadmaps/Show.vue`, `HR/Appreciations/Board.vue`, `HR/Dashboard.vue`, `HR/Shifts/Show.vue`, `Notifications/Index.vue`, `SiteServices/Index.vue`, `Clients/Index.vue`, `pages/apps/system-log/Index.vue`, `pages/apps/observability/{Errors,Dashboard,Alerts,ErrorShow}.vue`.

---

## Appendix B — Continuation (same day, product routes)

**New utilities:** `filter-inline-12` … `filter-inline-20`, `filter-inline-15`, `filter-inline-14`, `auth-illustration-padding`, `auth-illustration-padding--compact`, `color-swatch-md`.

**Pages updated:** `Auth/{ForgotPassword,Register,ResetPassword}.vue`, `Warehouses/{Index,Movements}.vue`, `Inventory/Index.vue`, `Assets/Index.vue`, `Finance/Invoices/Show.vue` (preview dialog classes + scoped CSS), `HR/Departments/Show.vue` (swatch + valid color fallback), `system-log` scoped filter max-width uses `min(280px, 100%)`.

**Note:** Appendix C below covers cleanup of those template routes.

---

## Appendix C — Template & demo pages (`Pages/pages/**`)

**New / extended utilities:** `auth-illustration-padding--loose`, `auth-form-window-max`, `flex-min-inline-150`, `filter-inline-200-cap`, `filter-inline-7-5rem`, `filter-inline-6-25rem`, `filter-inline-15-625rem`, `filter-inline-5-5rem`, `filter-inline-200px-block`, `max-inline-360` / `350` / `300` / `185`, `demo-table-col-280` / `100`, `text-balance-ch-40`.

**Updated:** `pages/login.vue`, `pages/register.vue`, `pages/forgot-password.vue`, `pages/pages/authentication/*` (forgot/reset/two-steps/verify/register v2 + register-multi-steps), `pages/apps/ecommerce/*` (manage-review, category-list, customer list, product add/list, order list, referrals), `pages/apps/invoice/list`, `pages/apps/academy/dashboard`, `pages/apps/academy/my-course`, `pages/apps/chat.vue`, `pages/apps/user/list`.

**Grep check:** no remaining `style="…padding-inline|inline-size|max-inline|min-inline…"` under `resources/js/Pages/**/*.vue`.

---

## Appendix D — Shared components & CRM dashboard

- **`views/pages/user-profile/profile/index.vue`:** notification switch rows use `.ds-pref-text` (same flex fix as account Settings).
- **`components/work/ProjectChatPanel.vue`:** pending-upload video uses existing `.chat-video` (`max-height: min(42vh, 240px)`).
- **`Pages/pages/dashboards/crm.vue`:** mini-bar container height and activity timeline `max-height: min(400px, 55dvh)` moved into scoped SCSS.
- **`components/components/dialogs/UserAccessDialog.vue`:** dialog body uses `.user-access-dialog-body` (`min(65vh, 75dvh)` + caps); stat `VDivider`s use `.user-access-stat-divider`.

---

## Appendix E — CRM widgets, profile project list, calendar, email, fleet

- **Globals:** `.lh-22`, `.lh-1375` in `_responsive-pages.scss` for table/link line-height.
- **`views/dashboards/crm/CrmSalesByCountries.vue`:** list min-height → `.crm-sales-region-list` with `min(200px, 35vh)`.
- **`components/dashboards/crm/CrmActiveProject.vue` (demo):** progress column → `.crm-demo-progress-wrap` (`min(4.875rem, 22vw)`).
- **`views/pages/user-profile/profile/ProjectList.vue`:** search field wrapper → `.project-list-search-wrap` (`max-inline-size: min(272px, 100%)`).
- **`pages/apps/calendar.vue`:** drawer button margin → Vuetify `ma-6`.
- **`pages/apps/email/index.vue`:** `VLayout` fill + z-index merged into `.email-app-layout` SCSS.
- **`pages/apps/logistics/fleet.vue`:** `PerfectScrollbar` → `.fleet-sidebar-scroll`.
- **Ecommerce demo:** `customer/list`, `order/list`, `manage-review` use `.lh-1375` / `.lh-22` (merged `class` on `RouterLink` where needed).

---

## Appendix F — Shell components (notifications, command search)

- **`@core/components/Notifications.vue`:** scroll area `.notification-scroll` (`min(23.75rem, 55dvh)`), subtitle/time `.notification-meta-text`, empty row `.notification-empty-hint`.
- **`@core/components/AppBarSearch.vue`:** header padding → `.app-bar-search-card-head` inside `.app-bar-search-dialog`.
- **`layouts/.../NavSearchBar.vue`** (both copies): suggestion group title → `.app-bar-search-group-label`.
- **`components/.../CrmRecentTransactions.vue` (demo table):** `padding-inline-end` → Vuetify **`pe-6`** on cells.
- **`views/apps/ecommerce/ECommerceAddCustomerDrawer.vue`:** form area `.ecommerce-drawer-form-scroll` with `min(calc(100vh - 5rem), 90dvh)`.
- **`views/pages/cards/card-advance/CardAdvanceActiveProject.vue`:** progress column `.crm-demo-progress-wrap` (aligned with demo `CrmActiveProject`).

---

## Appendix G — Kanban, analytics table, academy, roles user list, misc demos

**New utilities in `_responsive-pages.scss`:** `.lh-15`, `.max-inline-250`, `.max-inline-275`, `.max-inline-310`, `.max-inline-5rem`, `.filter-inline-10`, `.filter-inline-18`, `.filter-inline-pagination-5-8`, `.kanban-drawer-scroll`, `.analytics-project-cell-pad`, `.min-inline-90`, `.review-logo-img-h`.

**Updated files:** `KanbanBoard.vue`, `KanbanBoardEditDrawer.vue`, `AnalyticsProjectTable.vue`, `UserInvoiceTable.vue`, `BillingHistoryTable.vue`, `DemoDataTableExternalPagination.vue`, `DemoSliderAppendTextField.vue`, `DemoSliderMinAndMax.vue`, `landing-page/features.vue`, `landing-page/customers-review.vue`, `apps/roles/UserList.vue`, `AcademyCourseTable.vue`, `CardWidgetsTopicsInterested.vue`, `AppCardCode.vue`, `AppPricing.vue`.

---

## Appendix H — Invoice, roles layout, checkout wizard, role chip (2026-03-20)

- **`views/apps/invoice/InvoiceEditable.vue`:** label columns and field wrappers use scoped classes (`.invoice-label-col`, `.invoice-field-inline-95`, `.invoice-field-min-95`, `.invoice-client-select`, `.invoice-salesperson-field`) with `min(..., 100%)` caps for narrow viewports.
- **`views/apps/kanban/KanbanBoardEditDrawer.vue`:** remaining “Assigned” label uses global `.lh-15` instead of inline `line-height`.
- **`Pages/pages/apps/roles/index.vue`:** desktop sidebar width toggles via `.roles-sidebar--collapsed` / `.roles-sidebar--expanded` (no inline `:style` width).
- **`views/apps/roles/RoleListSidebar.vue`:** system-role chip uses `.role-chip-system` (`block-size` + font size) instead of inline styles.
- **`views/wizard-examples/checkout/Cart.vue`:** quantity field, wishlist promo row border, and promo code field use scoped checkout classes.

---

## Appendix I — Theme customizer shell (`TheCustomizer.vue`, 2026-03-20)

- **Static layout/visual rules** moved into the existing non-scoped SCSS block under `.app-customizer`: primary color row gap/margin, `.primary-color-wrapper` outline/padding/radius, `.primary-color-swatch` dimensions, `.customizer-color-picker-btn` radius, `.customizer-skins-icon-wrapper--fill` (`min-inline-size: 100%`).
- **Floating toggler:** `z-index: 1001` on `.app-customizer-toggler` (replaces inline `style` on `VBtn`).
- **Preserved:** `:style` bindings that depend on the selected primary color (`outline-color`, `backgroundColor`, CSS variable `--v-color`).

---

## Appendix J — Production text/layout utilities & dialog/shell cleanup (2026-03-20)

**New global utilities** (`_responsive-pages.scss`): `.lh-18`, `.lh-16`, `.ws-pre-wrap`, `.ws-pre-line`, `.w-fit`.

**Pages / views:**

- **`Pages/Clients/Show.vue`:** mobile invoice/contract status chips use `.w-fit` instead of inline `width: fit-content`.
- **`Pages/HR/PermissionRequests/Show.vue`:** request description uses `.lh-18` + `.ws-pre-wrap`.
- **`Pages/HR/Salaries/Show.vue`:** notes paragraph uses `.lh-16`.
- **`Pages/Work/Projects/Show.vue`:** project description uses `.ws-pre-line`.
- **`views/pages/account-settings/AccountSettingsSecurity.vue`:** API key illustration uses scoped `.security-api-illustration-col` / `.security-api-illustration` with breakpoints aligned to Vuetify `md` (960px), replacing responsive `:style` on `VImg`.

**Components:**

- **`components/dialogs/ConfirmDialog.vue`:** icon buttons use `.confirm-dialog-icon-btn` (scoped).
- **`components/AppLoadingIndicator.vue`:** top overlay uses `.app-loading-indicator-overlay` (scoped).
- **`components/dashboards/crm/CrmEarningReportsYearlyOverview.vue`:** slide tiles use `.crm-earning-slide-tile` (scoped); dynamic border color `:style` kept for selection state.

---

## Appendix K — Invoice/date row fix, CRM widget parity, shell polish (2026-03-20)

- **`views/apps/invoice/InvoiceEditable.vue`:** “Date Issued” row now uses `.invoice-label-col` / `.invoice-field-inline-95` (was still inline after the first invoice pass).
- **`views/wizard-examples/checkout/Cart.vue`:** wishlist row re-attached `checkout-wishlist-banner` (border in scoped SCSS).
- **`views/dashboards/crm/CrmEarningReportsYearlyOverview.vue`** & **`views/pages/cards/card-widgets/CardWidgetsEarningReportsYearlyOverview.vue`:** same `.crm-earning-slide-tile` pattern as the components copy; selection `:style` unchanged where present.
- **`views/apps/kanban/KanbanCard.vue`:** menu icon anchor inset moved to `.kanban-card-more-anchor` (scoped).
- **`@core/components/app-form-elements/AppSelect.vue`:** label uses global `.lh-15`.
- **`views/apps/roles/RoleDetailView.vue`:** header `z-index` in scoped `.role-detail-header`.
- **`@core/components/ScrollToTop.vue`:** `transform-origin` on `.scroll-to-top` (no inline style on `VScaleTransition`).
- **`layouts/**/NavSearchBar.vue` (both copies):** `user-select: none` → global `.ds-user-select-none` in `_responsive-pages.scss`.
- **`Pages/pages/apps/calendar.vue`:** `VLayout` uses scoped `.calendar-app-layout-z` instead of inline `z-index`.
- **`Pages/pages/apps/chat.vue`:** `z-index: 0` on `.chat-app-layout` SCSS; **`views/apps/chat/ChatLog.vue`:** incoming bubble background on `.chat-content.chat-left` only (removes incorrect global surface inline on all bubbles).

---

## Appendix L — Logistics/ecommerce utilities, stepper, footer lists (2026-03-20)

**New globals** (`_responsive-pages.scss`): `.min-inline-220`, `.min-inline-240`, `.min-inline-260`, `.max-inline-600`, `.inline-200-fixed`, `.list-unstyled`, `.bg-surface-hover-tint`.

**Logistics & vehicle widgets:** `LogisticsVehicleOverview.vue` and `CardWidgetVehicleOverview.vue` — segmented bar widths and first table cell padding in scoped SCSS (`.vehicle-bar-seg--*`, `.vehicle-overview-first-td`). `LogisticsOverviewTable.vue` — progress cell wrapper uses `.min-inline-240`.

**Ecommerce / academy / user:** `SettingsPayment.vue` — PayPal image `.settings-payment-logo-img`; labels `.min-inline-220`. `CustomerOrderTable.vue` — search field `.inline-200-fixed`. `AcademyMyCourses.vue` / `AcademyTopicYouAreInterested.vue` — `.min-inline-260` / `.min-inline-90`. `UserTabAccount.vue` — search wrappers `.max-inline-250`.

**Wizards:** `checkout/Payment.vue` — `VWindow` `.max-inline-600`. `DealReviewComplete.vue` — `.deal-review-label-col` (scoped).

**Core:** `AppStepper.vue` — active step number `text-white`; completed step `text-primary`. `AppCardActions.vue` — chevron transition on `.app-card-actions-chevron`.

**Front / help:** `Pages/pages/front-pages/help-center/index.vue` — title `text-primary`. `views/front-pages/front-page-footer.vue` — `list-unstyled` on link lists. `Pages/pages/front-pages/pricing.vue` — FAQ/footer bands `.bg-surface-hover-tint`; Pro star avatar `.pricing-pro-star-avatar` (scoped).

---

*End of report.*
