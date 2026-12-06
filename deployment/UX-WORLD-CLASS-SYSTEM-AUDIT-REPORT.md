# UX system audit — before vs after (Dar El-Khebra CRM)

**Scope:** Full product surface (Inertia + Vue 3 + Vuetify), with emphasis on real operational flows rather than demo-only pages.  
**Date:** 2026-03-22  
**Constraint:** No breaking API or business logic; performance neutral or better.

---

## 1) User journeys mapped (foundation for UX)

### Admin / governance

- **Roles & permissions:** `/roles`, `/permissions`, matrices and dashboards — heavy information density; users need clear hierarchy and safe destructive affordances.
- **Audit & observability:** `/system-log`, `/audit-logs`, `/observability` — scanning and trust; tables, filters, and export feedback matter.
- **Site management:** Landing content, trust section, visitor messages — infrequent but high visibility.

### Day-to-day staff

- **Dashboard:** `/dashboard` — KPIs, charts, shortcuts; already uses lazy charts + skeletons (`crm.vue`).
- **Work:** Projects, tasks, Kanban, roadmaps, contracts — repeat visits; mobile table → card patterns exist on several list pages (e.g. tasks).
- **Apps:** Calendar, tickets, QR — secondary tools; discoverability via sidebar + mobile bottom nav.

### Finance / compliance

- **Finance hub + GL + documents + AR/AP + reports** — long sidebar subtree in `resources/js/navigation/vertical/apps-and-pages.ts`; risk of “too many clicks” is mitigated by **command search** in the header and **section labels** inside groups.
- **Custodies / expenses / client files** — workflow pages; validation and save feedback must stay consistent (GlobalAlertSnackbar, dialogs).

### HR

- Employees, attendance (including live map), leaves, salaries, requests — mix of forms and lists; RTL and touch targets are already considered in layout (e.g. 44px controls).

---

## 2) Problems found (audit summary)

| Area | Issue | Severity |
|------|--------|----------|
| **Information architecture** | Very deep nav for Finance and HR (many children under one group) | Medium — mitigated by search, still a cognitive load for new users |
| **Surface area** | Large `Pages/` tree includes template/demo routes alongside CRM; risk of inconsistent patterns if teams copy demo UI | Medium (governance) |
| **Navigation feedback** | Inertia top progress bar used a **non-brand** purple (`#9155FD`), inconsistent with design tokens | Low (polish) |
| **Keyboard / a11y** | Command palette results are keyboard-operable but lacked a visible **focus** state matching hover | Medium |
| **Breadcrumbs** | Links had no `:focus-visible` ring | Low |
| **Main content** | Inertia `<a>` links in page body had no shared focus ring (browser default only) | Low–Medium |
| **Motion** | Route skeleton animation and mobile nav press scale had no **prefers-reduced-motion** handling | Low (a11y + perceived performance) |
| **Positive findings** | Enterprise tokens (`enterprise-design-tokens.scss`), sidebar search, prefetch on nav links, delayed route skeleton (`App.vue` ~200ms), lazy dashboard charts | — |

---

## 3) UX improvements applied (this pass)

| Change | File(s) | Rationale |
|--------|---------|-----------|
| Brand-aligned Inertia progress + delayed show + no spinner | `resources/js/app.js` | Aligns with Stripe/Linear-style “subtle system chrome”; avoids double-busy signal with custom skeleton |
| Page content link `:focus-visible` using DS tokens | `resources/assets/styles/enterprise-design-tokens.scss` | Predictable keyboard navigation in `.layout-page-content` / `.v3-main-frame` |
| Shorter transition tokens when `prefers-reduced-motion: reduce` | `enterprise-design-tokens.scss` | Respects user/OS preference without nuking all motion globally |
| Route skeleton: static bar under reduced motion | `resources/js/App.vue` | Removes infinite animation for sensitive users |
| Breadcrumb link `:focus-visible` | `DefaultLayoutWithVerticalNav.vue` | Clear focus in header |
| Command search results `:focus-visible` (ring + same arrow treatment as hover) | `DefaultLayoutWithVerticalNav.vue` | Keyboard parity with mouse |
| Mobile bottom nav `:focus-visible` + reduced-motion on `:active` scale | `MobileBottomNav.vue` | Touch + keyboard clarity; less jarring motion |

**Not changed (intentionally):** Business components, APIs, permissions, or heavy refactors across 377+ pages — that belongs in phased epics with QA per module.

### Wave 2 (follow-up, same constraints)

| Change | File(s) | Rationale |
|--------|---------|-----------|
| `.v-btn:focus-visible` ring (disabled excluded) | `enterprise-design-tokens.scss` | Consistent keyboard affordance on primary/secondary actions app-wide |
| `prefers-reduced-motion`: disable Vuetify button `:active` scale | `enterprise-design-tokens.scss` | Matches mobile nav / route skeleton policy; avoids “jumpy” press feedback |

---

## 4) Flow improvements (recommended next — not all implemented here)

1. **Progressive disclosure in Finance nav:** Optional “favorites” or “recent modules” row on `/finance` dashboard to shorten paths for power users.
2. **Empty states:** Standardize one empty-state component (icon + one sentence + primary CTA) across index pages that still use ad-hoc markup.
3. **Table → card:** Audit remaining list pages above 920px breakpoint that still horizontal-scroll on small phones.
4. **Demo page policy:** Route guard or internal flag so demo `pages/*` never becomes the accidental template for new CRM screens.

---

## 5) Performance impact

| Item | Assessment |
|------|------------|
| CSS-only focus and reduced-motion rules | **Neutral** — no extra JS, no layout thrash |
| Inertia `progress.delay` | **Neutral or slightly better** — fewer NProgress repaints on fast visits |
| Removed purple / added brand color | **Neutral** |
| Wave 2 focus ring + reduced-motion on `.v-btn:active` | **Neutral** — CSS only, no extra JS |

---

## 6) Remaining UX risks

- **Depth of finance/HR menus** still requires training or search habit; consider onboarding tooltips or role-based “starter” links.
- **Mixed UI heritage** (template + custom CRM) can drift; enforce reuse of `app-page-title`, cards, and snackbar patterns in code review.
- **Validation copy** may still vary by page; centralize error strings where possible.
- **E2E UX tests** (Playwright/Cypress) for “complete task” flows are recommended; not part of this pass.

---

## 7) Suggested verification (manual)

1. Tab through header: breadcrumbs → search → first result (Enter) → confirm focus ring visible.
2. Tab mobile bottom nav (or emulator): focus ring on each item.
3. Enable “Reduce motion” in OS settings: confirm route skeleton does not animate infinitely.
4. Navigate between two fast-loading pages: progress bar should appear only after ~220ms and match brand blue.

---

*Prepared as a living document; extend section 3 after each UX epic.*
