# World-class UI — audit, design system map, and safe rollout plan

**Scope:** Laravel + Inertia + Vue 3 + Vuetify 3 + Tailwind 4 + SCSS (Vuexy-derived template).  
**Date:** 2026-03-20  
**Principle:** Improve consistency and polish **without** changing API contracts or business logic.

**Phase map (0–10):** For the structured “Principal Designer” program (Stripe/Notion/Linear-grade goals) mapped honestly to this repo, see **[`PREMIUM-UI-UX-PROGRAM-PHASES-0-10.md`](./PREMIUM-UI-UX-PROGRAM-PHASES-0-10.md)**.

**Full product program (15 phases — UI = 7–9, governance = 15):** [`MASTER-SAAS-PROGRAM-REPORT.md`](./MASTER-SAAS-PROGRAM-REPORT.md)

---

## Part 1 — Full UI audit (findings)

### Stack and entry points

| Layer | Location | Role |
|--------|----------|------|
| App shell | `resources/js/App.vue` | `VApp`, theme primary CSP variable, CASL, offline |
| Dashboard layout | `resources/js/layouts/layouts/default.vue` | Vertical / horizontal nav |
| Public / auth | `layout: 'blank'` pages | Login, landing, checkout, errors |
| Global styles | `resources/js/@core/scss/template/index.scss` | Imports `design-system` + layout |
| Vuetify theme | `resources/js/plugins/vuetify/theme.ts` | Light/dark semantic colors |
| Vuetify defaults | `resources/js/plugins/vuetify/defaults.ts` | Density, variants, RTL |

### What is already strong

- **Theming:** Light/dark palettes are intentional, with readable neutrals and adjusted shadow opacities in dark mode (`theme.ts`).
- **Design tokens:** `resources/js/@core/scss/template/_design-system.scss` defines typography, spacing, radius, shadows, transitions, semantic surfaces (`--ds-*`), plus utility classes (`.ds-page-title`, `.ds-empty-state`, etc.).
- **Premium touches:** Login (`Pages/Auth/Login.vue`) is a custom split layout with brand panel; landing (`Pages/pages/front-pages/landing-page/index.vue`) is large but purpose-built.
- **Vuetify defaults:** Forms use `outlined` + `comfortable`; tables RTL; chips/pagination tuned.

### Inconsistencies and risks

1. **Duplicate brand definitions**  
   Landing and some pages use local SCSS variables (`$primary`, `$secondary`, …) and hard-coded hex while the dashboard uses `theme.ts`. Values currently match, but **any future tweak can drift**.  
   **Mitigation (done in this pass):** `resources/js/constants/brandColors.ts` is the TypeScript source of truth; Vuetify theme imports it. CSS mirrors: `--ds-brand-*` in `_design-system.scss`. **Next step:** gradually replace landing SCSS `$primary` / literals with `var(--ds-brand-*)` or `BRAND_COLORS` in `<script>`.

2. **Low adoption of `.ds-*` utilities**  
   Only a handful of pages use `ds-page-title` / `ds-section-title`. Most CRUD screens rely on ad-hoc `text-h4`, `mb-*`, and inline structure → **uneven vertical rhythm**.

3. **Template demo surface area**  
   `resources/js/views/demos/**` and many `Pages/pages/**` demo routes inflate bundle surface. They are not all user-facing CRM routes but affect maintenance and perception of “one system.” **Recommendation:** treat demos as lower priority; gate or lazy-load if performance becomes an issue.

4. **Button color mental model**  
   `defaults.ts` sets `VBtn` default `color: 'secondary'`. In this theme, **secondary is the deep navy** used as the main CTA; `primary` is the brighter blue. This is **correct for the brand** but confusing for developers. Document in code/comments and in this report.

5. **Hard-coded colors in feature pages**  
   Examples: department/shift color fallbacks `#1C75BC`. Prefer `BRAND_COLORS.primary` or theme-driven defaults where TS is available.

6. **Public site vs dashboard**  
   Marketing pages do not inherit the same SCSS entry as the full template in all cases; visual language is close but not guaranteed identical spacing/shadows.

---

## Part 2 — Design system (authoritative map)

### Colors

| Token / source | Light | Dark (behavior) |
|----------------|-------|-------------------|
| Vuetify `primary` | `#1C75BC` | `#4AA3DF` (accent as primary for contrast) |
| Vuetify `secondary` | `#0B2A6F` | `#1C75BC` |
| Surfaces | `surface` / `background` from theme | Same keys, dark values |
| CSS marketing mirror | `--ds-brand-primary`, `--ds-brand-primary-dark`, `--ds-brand-accent`, `--ds-brand-bg-app` | Same hex (brand anchors) |

### Typography

- Scale in `--ds-font-*` and classes `.ds-page-title`, `.ds-section-title`, `.ds-card-title`, `.ds-body`, `.ds-label`, `.ds-caption`.
- Template also defines `$font-sizes` map in `@core/scss/template/_variables.scss` — prefer **one primary scale** for new work (`--ds-*`).

### Spacing

- `--ds-space-1` … `--ds-space-12` on a **4px grid** (documented in `_design-system.scss`).

### Components (Vuetify as system)

- **Buttons / inputs / cards / tables / modals:** Vuetify 3 + global defaults; cards extended in `@core/scss/template/libs/vuetify/components/_cards.scss` (now tied to `--ds-*` for radius, border, shadow, title size).
- **Badges / alerts:** Defaults in `defaults.ts`; refine per module as needed.

---

## Part 3 — Component refactoring (recommended order)

1. **Page chrome:** Standardize list/detail headers using `.ds-page-header` + `.ds-page-title` / `.ds-section-title`.
2. **Empty states:** Replace one-off “no data” blocks with `.ds-empty-state` pattern.
3. **Landing:** Replace duplicated SCSS color vars with `var(--ds-brand-*)` (section by section).
4. **Extract small wrappers only where repetition is high** (e.g. shared `PageHeader.vue`) — avoid wrapping every Vuetify component.

Each step should be **one module or route group** per PR to limit regression risk.

---

## Part 4 — Visual polish (non-breaking)

- Prefer **soft elevation** (`--ds-shadow-sm` / `--ds-shadow-md`) over heavy borders.
- Use **card hover** from tokens (`--ds-shadow-card-hover`) for interactive lists.
- Keep **8–12px** radius on cards/buttons (already aligned with `--ds-radius-card` / `--ds-radius-button`).

---

## Part 5 — Dark / light

- Theme variables in `theme.ts` already tune hover, scrim, and shadow opacities for dark.
- `--ds-*` overrides under `.v-theme--dark` adjust borders and shadows — keep new tokens in sync when adding surfaces.

---

## Part 6 — Safe refactor rules

- Do **not** change Inertia props, controller responses, or route names for UI work.
- Prefer **CSS and presentational components** over logic edits.
- **Test:** smoke critical flows (login, one CRUD index, one form, landing) after each batch.

---

## Part 7 — Responsive

- Template includes `responsive-layout`, `responsive-pages`, and layout breakpoint helpers (`layouts/config.ts`).
- **Known class of issues:** wide tables on mobile — use horizontal scroll containers already used in some modules; extend where missing.

---

## Part 8 — Performance-safe UI

- Avoid new heavy dependencies; leverage Vuetify + existing charts.
- For large demo or admin sections, prefer **route-level code splitting** (already common with Vite + dynamic imports) over global registration.
- Do not add watchers or computed chains for purely cosmetic state.

---

## Part 9 — Validation checklist

- [ ] Login + dashboard load with no console SCSS/Vite errors  
- [ ] Toggle light/dark: cards, inputs, tables readable  
- [ ] Keyboard: focus visible on primary actions  
- [ ] RTL: tables and forms still align correctly  
- [ ] Landing: hero, CTA, footer contrast acceptable  

---

## Part 10 — This delivery summary

| Item | Status |
|------|--------|
| UI issues found | Documented in Part 1 |
| Components improved | Global `VCard` styling aligned to design tokens; typography token for card titles |
| Design system | Clarified spacing grid; added `--ds-brand-*`; TS canonical `BRAND_COLORS` |
| Before vs after | Cards use shared `--ds-*` (easier dark/light + one place to tune elevation) |
| Remaining inconsistencies | Landing SCSS vs theme; sparse `.ds-*` usage on CRUD pages; demo bundle |

---

## Files touched in this pass

- `resources/js/constants/brandColors.ts` — canonical palette  
- `resources/js/plugins/vuetify/theme.ts` — imports `BRAND_COLORS`  
- `resources/js/@core/scss/template/_design-system.scss` — brand CSS vars + spacing comment  
- `resources/js/@core/scss/template/libs/vuetify/components/_cards.scss` — token-based card chrome  

---

---

## تحديث 2026-03-20 — تنفيذ احترافي (مرحلة تنفيذ)

| البند | التفاصيل |
|--------|-----------|
| **رموز الألوان** | إضافة `--ds-brand-*-rgb` و `--ds-brand-text` / `--ds-brand-text-muted` و `--ds-brand-surface-muted` في `_design-system.scss`؛ توسيع `BRAND_COLORS` في TS. |
| **صفحة الهبوط** | إزالة متغيرات SCSS المعزولة للألوان؛ الاعتماد على `var(--ds-brand-*)` + `color-mix` للتدرجات والـ hover؛ إصلاح `rgba` للنص الثانوي عبر `--ds-brand-text-muted-rgb`. |
| **مكوّن موحّد** | `AppPageHeader.vue` — عنوان، وصف اختياري، أيقونة، شريط إجراءات؛ متوافق مع الثيم الداكن/الفاتح وـ RTL. |
| **صفحات مطبّقة** | `HR/Departments/Index`, `HR/Employees/Index`, `HR/Designations/Index` — استبدال الـ hero المكرر بالمكوّن + حذف CSS غير المستخدم. |

**توسعة 2 (2026-03-20):** `AppPageHeader` يدعم `variant="gradient"` + شق `title-append`. طُبّق على: الفروع، العملاء، المشاريع، الخرائط الزمنية، سجلات الأوقات، الرواتب (مع شارة «نشط»)، إعدادات سكيما المرتبات، ورديات HR، والحوافز.

**توسعة 3 (2026-03-20):** `Custodies/Index` و`Finance/ClientFiles/Index` برأس **`gradient`** وأزرار متباينة على التدرج؛ `pages/apps/system-log/Index` برأس **`default`** (أهدأ لأداة الإدارة).

**متبقٍ لاحقاً:** لوحات `Finance/Dashboard` و`AICfoDashboard` (هيرو مخصص مع شارات)، وباقي صفحات العرض/الإنشاء إن رغبت بنفس أسلوب الهيدر.

---

*End of report.*
