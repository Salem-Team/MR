# UI world-class upgrade — audit, design system, and safe changes

**Date:** 2026-03-22  
**Scope:** Laravel + Vue 3 + Inertia + Vuetify 3 + global SCSS (`resources/assets/styles/`, `resources/js/@core/scss/template/`).

---

## Part 1 — Full UI audit (summary)

### Architecture

| Layer | Role |
|--------|------|
| `enterprise-design-tokens.scss` | Primary CSS variables: brand, semantic colors, sidebar, spacing (px grid), radius, shadows, typography app scale |
| `_design-system.scss` | Extra tokens, typography utility classes (`.ds-page-title`, …), empty state, layout primitives |
| `styles.scss` | Global Vuetify overrides: cards, tables, fields, menus, RTL, responsive gutters |
| `plugins/vuetify/theme.ts` + `defaults.ts` | Theme colors and component defaults |
| `AppPageHeader.vue` | Shared page chrome |

### Issues identified

1. **Token collision (critical):** `--ds-font-body` was defined as a **font stack** in `enterprise-design-tokens.scss` and as **font size** (0.9375rem) in `_design-system.scss`. Load order meant the stack overwrote the size, breaking `font-size: var(--ds-font-body)` and `.ds-body` semantics.
2. **Dual naming:** `--app-font-*` and `--ds-font-*` overlap; only some pages used `.ds-*` utilities — inconsistent adoption, not a runtime bug once collision is fixed.
3. **Scale / surface:** 1400+ Vue files include many **demo/template** routes (`views/demos`, `Pages/pages/...`) alongside **Inertia CRM** pages; not all screens use the same layout primitives.
4. **Cards:** Global `.v-card` hover used a stronger shadow and primary-tinted border; reads slightly heavy versus Linear/Stripe-style restraint.
5. **Cascade:** `enterprise-design-tokens.scss` applied `box-shadow` on `.v-card` with `!important`, so non-`!important` hover shadows in `styles.scss` could not win until hover rules were aligned (fixed in this pass).
6. **Neutral palette:** Greys existed inside Vuetify theme; non-Vuetify/marketing code had no single `--ds-neutral-*` scale in tokens.

### Strengths already in place

- WCAG-oriented light/dark themes in `theme.ts`
- Table, field, chip, alert, dialog, and menu styling in `styles.scss`
- RTL-aware rules and mobile touch targets
- Brand-driven landing page using `--ds-brand-*` and RGB helpers

---

## Part 2 — Design system (single source of truth)

**Authoritative tokens:** `resources/assets/styles/enterprise-design-tokens.scss`

- **Colors:** Brand (`--ds-primary`, …), semantic states (`--ds-success`, …), sidebar tokens, dark overrides under `.v-theme--dark`
- **Typography:** Heading/body **families** (`--ds-font-heading`, `--ds-font-family-body`, `--ds-font-arabic`), app scale (`--app-font-display`, …), card title size
- **Spacing:** 4/8/12/16/20/24/32/40/48/64/80px via `--ds-space-*` and `--app-space-*`
- **New:** `--ds-neutral-50` … `--ds-neutral-950` for neutral surfaces outside Vuetify
- **New:** `--ds-font-page-title`, `--ds-font-section-title`, `--ds-letter-spacing-tight` aligned with app scale

**Utilities:** `resources/js/@core/scss/template/_design-system.scss`

- Typography: `.ds-page-title`, `.ds-section-title`, `.ds-card-title`, `.ds-body`, `.ds-caption`, …
- Layout: `.ds-stack`, `.ds-stack--sm`, `.ds-stack--lg`, `.ds-cluster`, `.ds-cluster--end`

**Script constants:** `resources/js/constants/brandColors.ts` (imported by `theme.ts`)

---

## Part 3 — Components

| Item | Purpose |
|------|---------|
| `resources/js/components/ds/DsEmptyState.vue` | Reusable empty state (auto-imported from `components/`) using `.ds-empty-state` styles |

**Adoption (incremental):**

- `resources/js/Pages/Notifications/Index.vue` — empty list
- `resources/js/Pages/HR/Appreciations/Board.vue` — empty grid
- `resources/js/Pages/HR/Shifts/Index.vue` — mobile empty + `VDataTableServer` `#no-data`
- `resources/js/Pages/Work/Projects/Index.vue` — mobile empty + table `#no-data` (removed local `.empty-icon-box` / `.empty-state` scoped styles)

All changes are template-only; permissions, navigation, and data flow are unchanged.

Existing shared UI: `AppPageHeader.vue`, `NotificationPanel.vue`, layouts (`DefaultLayoutWithVerticalNav.vue`, …).

---

## Part 4 — Visual polish (implemented)

- **Cards:** Softer hover elevation and neutral border tint; dark theme-specific hover shadow in `styles.scss`
- **VCard defaults:** `rounded: 'lg'`, `variant: 'flat'` so elevation comes from the unified CSS layer unless a page sets `elevation` explicitly

---

## Part 5 — Dark / light

No theme color matrix changes in this pass (already tuned in `theme.ts`). Card hover now has explicit `.v-theme--dark` handling for contrast.

---

## Part 6 — Safety

- No API, route, or controller changes
- No new heavy dependencies
- VCard `elevation` / `variant` on individual pages still override defaults

---

## Part 7 — Responsive

No regression intended; existing breakpoints and `.v3-main-frame` rules unchanged.

---

## Part 8 — Performance

- CSS-only refinements and one small presentational component
- No extra global JS bundles beyond optional `DsEmptyState` when imported

---

## Part 9 — Validation

Run locally:

- `npm run build`
- `npm run verify-frontend` (if configured)
- Smoke: dashboard, one finance index, one form, landing (light/dark)

---

## Part 10 — Before vs after

| Area | Before | After |
|------|--------|--------|
| `--ds-font-body` | Ambiguous (family overwrote size) | Family: `--ds-font-family-body`; size: `--ds-font-body` from design-system |
| Neutrals | Implicit / Vuetify only | Explicit `--ds-neutral-*` scale |
| Card hover | Stronger shadow + primary border | Softer shadow + surface-based border; dark variant adjusted |
| VCard default | Implicit platform default | `flat` + `lg` radius aligned with global card CSS |
| Empty states | Markup duplicated | Optional `DsEmptyState` component |
| Layout gaps | Ad hoc margins | Optional `.ds-stack` / `.ds-cluster` |

---

## Remaining inconsistencies (recommended follow-ups)

1. Gradually replace ad-hoc page titles with `AppPageHeader` or `.ds-page-title` + `.ds-stack` for consistent rhythm
2. Audit **demo** pages vs **Inertia** product routes; consider excluding demos from production build if unused
3. Optional: document tokens in an internal Storybook or `/design-system` dev-only page (not added here)
4. Migrate high-traffic empty states to `DsEmptyState` incrementally

---

## Files touched in this upgrade

- `resources/assets/styles/enterprise-design-tokens.scss`
- `resources/assets/styles/styles.scss`
- `resources/js/plugins/vuetify/defaults.ts`
- `resources/js/@core/scss/template/_design-system.scss`
- `resources/js/components/ds/DsEmptyState.vue` (new)
- `resources/js/constants/brandColors.ts` (comment only)
