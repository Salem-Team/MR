# Mobile & product UX program — execution report (Dar El-Khebra CRM)

**Date:** 2026-03-21 (updated — HR: salaries list cards &lt;920px + `VPagination` aligned with 0-based table page)  
**Scope:** Live SaaS (Laravel + Inertia + Vue 3 + Vuetify), RTL Arabic, Egyptian business users.  
**Constraint:** No backend/business-logic changes; layout shell + selected list pages improved.

---

## 1) UX issues addressed (cumulative)

| Area | Issue | Mitigation |
|------|--------|------------|
| Mobile navigation | Deep sidebar only | **Bottom tab bar** (≤920px): 4 permission-aware tabs + **«المزيد»** |
| Vertical + horizontal layouts | Horizontal had no mobile shortcut chrome | **Same bottom bar** on horizontal layout; **«المزيد»** opens drawer with **flattened vertical nav** (same RBAC as sidebar) |
| Content vs. safe area | Overlap with fixed UI | **Padding** on main + footer (`--app-mobile-bottom-nav-height` + `safe-area-inset-bottom`) for vertical **and** horizontal wrappers |
| Attendance / Leaves / Tasks | Wide tables on phones | **Card lists** + **VPagination** below **920px** (قائمة الحضور + الإجازات); Tasks **920px** (`useBreakpoints`) |
| تصحيحات الحضور | جدول فقط | **بطاقات** + ترقيم &lt;920px؛ **موافقة/رفض** على البطاقة للمراجع (`canManageAll`) |
| قائمة المصروفات (Finance) | جدول على 600–919px | **بطاقات** + **VPagination** &lt;920px (عرض/تعديل/حذف كالجدول) |
| قائمة المدفوعات | جدول فقط على الشاشات الضيقة | **بطاقات** + ترقيم &lt;920px (نفس شروط التعديل/الحذف كالجدول) |
| قائمة قيود اليومية | جدول فقط | **بطاقات** + ترقيم &lt;920px (مدين/دائن + وصف مختصر) |
| إشعارات الائتمان / التقديرات / الحسابات البنكية | جداول على الشاشات الضيقة | **بطاقات** + **VPagination** &lt;920px (نفس شروط الجدول للتعديل/الحذف) |
| النثريات (Petty cash) / المقترحات | جداول على التابلت | **بطاقات** + ترقيم &lt;920px (تعديل/حذف للنثريات عند `pending` فقط كالجدول) |
| الفترات المالية / التسويات | جداول على الشاشات الضيقة | **بطاقات** + ترقيم &lt;920px (التسويات: عرض فقط كالجدول) |
| دليل الحسابات / فواتير حكومية / ملفات العملاء (تسويات) | جداول على التابلت والموبايل | **بطاقات** + **VPagination** &lt;920px (نفس شروط التعديل/الحذف كالجدول حيث ينطبق) |
| أقسام ومسميات وظيفية / ورديات / حوافز وتقدير / سجلات أوقات | جداول على التابلت والموبايل | **بطاقات** + ترقيم &lt;920px؛ **حوافز:** إصلاح `update:options` للجدول مع الخادم |
| عقود العمل / خرائط زمنية | جداول عريضة | **بطاقات** + ترقيم &lt;920px (صلاحيات كالجدول) |
| قائمة الرواتب (HR salaries) | جدول كثيف الأعمدة | **بطاقات** + ترقيم &lt;920px (عرض دائماً؛ تعديل عند `pending` كالجدول) |
| Projects / Clients / Tickets / Employees | فاصل `md` ≠ السايدبار | **920px** موحّد |
| إجازات قصيرة | جدول فقط | **بطاقات** &lt;920px؛ الموافقة من التفاصيل |
| رفع ملفات (نماذج) | حقول ضيقة | **عالمي** — `VFileInput` عرض كامل تحت 919px (`styles.scss`) |
| Notifications history | Cramped filters; prev/next only | **Responsive filter grid** (full-width on narrow screens); **VPagination** + total count |
| Permission requests / Salary advances | Wide server tables on phones | **Card lists** + **VPagination** &lt;920px; **موافقة/رفض** on permission cards for managers |
| Reports hub | Dense grid on narrow screens | **Horizontal padding**, **line-clamped** descriptions on xs, **keyboard** enter/space on cards, lighter tap feedback |
| Project chat (موبايل) | لا اختصار لآخر محادثة ملف | بعد فتح **ProjectChatPanel** يُحفظ `/work/projects/{id}` في **sessionStorage**؛ يظهر تبويب **«المحادثة»** بعد «الملفات» في الشريط السفلي (مسار مُتحقق منه) |
| Perceived speed | Unclear tap feedback | **Light `:active` scale** on buttons/list rows (global) |
| Perceived speed (navigation) | شريط Inertia فقط | **شريط علوي متحرك** بعد ~200ms من `router` start (يُلغى عند finish/error) |
| Quick search (موبايل) | حقل البحث في صف ثانٍ | **زر بحث** بجانب قائمة الهاتف يُركّز الحقل بنقرة واحدة |
| Finance invoices list | بطاقات عند `md` فقط | **بطاقات &lt;920px** مثل بقية التطبيق (`useBreakpoints`) |
| Profile (شريط سفلي) | الوصول عبر «المزيد» فقط | تبويب **«حسابي»** بعد «الرئيسية» (صلاحية فارغة = متاح لكل من لديه شريط) |
| Design consistency | One-off spacing | Shared **920px** breakpoint with sidebar overlay |

**Pre-existing (verified):** enterprise tokens (`enterprise-design-tokens.scss`), Inertia **progress** bar in `main.js`, `useFilteredNavItems` for roles, Cairo-first Arabic stack.

---

## 2) Mobile improvements (Top 10 tasks — progress)

| Task | Status |
|------|--------|
| 1 Attendance | Done — cards &lt;920px |
| 2 Leave request | Done — list as cards &lt;920px; create flow unchanged |
| 3 Notifications | Done — filters + pagination UX |
| 4 Tasks | Done — cards below 920px (breakpoint unified) |
| 5 Chat | **Shortcut** — «المحادثة» = آخر ملف فُتحت محادثته (محلي فقط؛ لا API جديد) |
| 6 Approvals | **Stronger** — leave + permission + **تصحيح حضور** (موافقة/رفض على البطاقة) + salary advance؛ إجازة قصيرة من التفاصيل |
| 7 Quick reports | **Hub polished** — `/reports` cards tuned for 320–599px + a11y |
| 8 Profile actions | **Stronger** — تبويب **«حسابي»** في الشريط السفلي (عند توفر خانة) + مسارات `/pages/user-profile/*` نشطة |
| 9 Upload files | **Partial** — تحسين **عالمي** لـ `VFileInput` على الشاشات ≤919px (لم يُبنَ معالج رفع موحّد) |
| 10 Quick search | **زر تركيز** على الموبايل + بحث القوائم في الهيدر (تخطيط عمودي) |

---

## 3) UI upgrades (files)

- `MobileBottomNav.vue`, `useMobileBottomNavItems.ts`
- `DefaultLayoutWithVerticalNav.vue` — bottom bar + content padding
- `DefaultLayoutWithHorizontalNav.vue` — bottom bar + `VNavigationDrawer` full nav (from filtered vertical items)
- `HR/Attendance/Index.vue`, `HR/Attendance/CorrectionRequests.vue`, `HR/Leaves/Index.vue`, `HR/PermissionRequests/Index.vue`, `HR/SalaryAdvanceRequests/Index.vue`, `HR/ShortLeaveRequests/Index.vue`, `HR/Employees/Index.vue`, `HR/Departments/Index.vue`, `HR/Designations/Index.vue`, `HR/Shifts/Index.vue`, `HR/Appreciations/Index.vue`, `HR/Salaries/Index.vue`, `Work/Tasks/Index.vue`, `Work/Projects/Index.vue`, `Work/Timesheets/Index.vue`, `Work/Contracts/Index.vue`, `Work/Roadmaps/Index.vue`, `Clients/Index.vue`, `Tickets/Index.vue`, `Finance/Invoices/Index.vue`, `Finance/Expenses/Index.vue`, `Finance/Payments/Index.vue`, `Finance/JournalEntries/Index.vue`, `Finance/CreditNotes/Index.vue`, `Finance/Estimates/Index.vue`, `Finance/BankAccounts/Index.vue`, `Finance/PettyCash/Index.vue`, `Finance/Proposals/Index.vue`, `Finance/FiscalPeriods/Index.vue`, `Finance/Reconciliations/Index.vue`, `Finance/ChartOfAccounts/Index.vue`, `Finance/GovernmentInvoices/Index.vue`, `Finance/ClientFiles/Index.vue`, `Notifications/Index.vue`, `Reports/Index.vue`
- `App.vue` — شريط تنقل خفيف (`inertia-route-skeleton`)
- `utils/lastProjectChatStorage.ts`, `composables/useMobileBottomNavItems.ts`, `components/work/ProjectChatPanel.vue`
- `enterprise-design-tokens.scss`, `styles.scss` (micro-interactions + horizontal layout padding + `VFileInput` موبايل)

---

## 4) Before vs. after (summary)

| Before | After |
|--------|--------|
| Horizontal layout: no mobile tab pattern | Same **4+1** tabs; drawer = full allowed menu |
| Leaves: table scroll on phone | **Cards** + pagination, approve/reject/edit on card when pending |
| Tasks: cards at `md` (960px) only | Cards **&lt;920px** aligned with rest of app |
| Notifications: text pager | **Numbered pagination** + clearer filters |
| Invoices: cards breakpoint ≠920px | **920px** موحّد مع السايدبار |
| Profile: لا اختصار في الشريط السفلي | **حسابي** + تطابق مسار الملف الشخصي |
| تصحيح حضور: جدول على تابلت ضيق | **بطاقات** + موافقة/رفض بنص واضح |
| مصروفات: لا بطاقات | **بطاقات** + ترقيم مثل الفواتير |
| مدفوعات / قيود يومية: جدول على التابلت | **بطاقات** + ترقيم &lt;920px |
| ائتمان / تقدير / بنك: جداول فقط | **بطاقات** + ترقيم &lt;920px |
| نثريات / مقترحات / فترات / تسويات | جداول على التابلت | **بطاقات** + ترقيم &lt;920px |
| إشعار ائتمان: `showMobileCards` بدون تعريف | **إصلاح** — ربط `useBreakpoints` بالقالب |
| قيود يومية: دوال ترقيم بلا بطاقات في القالب | **إصلاح** — إعادة كتلة البطاقات |
| دليل حسابات / فواتير حكومية / ملفات تسوية عملاء | جداول على التابلت والموبايل | **بطاقات** + ترقيم &lt;920px |
| أقسام / مسميات وظيفية / سجلات أوقات | جداول على التابلت | **بطاقات** + ترقيم &lt;920px |
| ورديات / حوافز وتقدير / عقود / خرائط زمنية | جداول على التابلت والموبايل | **بطاقات** + ترقيم &lt;920px |
| قائمة الرواتب | جدول على الموبايل | **بطاقات** + ترقيم &lt;920px |

---

## 5) Remaining issues

1. **Project chat** — اختياري: تعدد «آخر محادثات» أو ربط من الإشعارات (يتطلب منتج/خادم).  
2. **قوائم تشغيل أخرى** — عهدة، مخازن، نقل، KPIs، فروع، … — نمط البطاقات &lt;920px حيث ما زال الجدول أساسياً على الشاشات الضيقة.  
3. **Finance (باقي القوائم النادرة إن وُجدت) & لوحات Dashboard** — card mode + skeleton للمحتوى حيث يلزم.  
4. **Horizontal top nav** on very small screens — may still wrap; consider hiding bar in favor of bottom nav + drawer only (product decision).  
5. **Device QA** — iOS Safari, Chrome Android, 768–919px tablet.

---

## 6) Testing checklist (manual)

- [ ] 320px / 375px / 414px: bottom nav, no horizontal page overflow  
- [ ] Leaves: pending row — approve/reject from **card** (manager)  
- [ ] Tasks: pagination on mobile cards vs desktop table  
- [ ] Notifications: filters + page change  
- [ ] Switch theme to **horizontal** in app settings: drawer + bottom bar  
- [ ] Short leave requests: cards + pagination @ 375px; جدول @ ≥920px  
- [ ] Projects / clients / tickets / employees: بطاقات بين 600–919px (ليس فقط &lt;600)  
- [ ] تصحيحات الحضور: موافقة/رفض من البطاقة (مدير)  
- [ ] المصروفات: بطاقات + ترقيم تحت 920px  
- [ ] المدفوعات وقيود اليومية: بطاقات + ترقيم تحت 920px  
- [ ] إشعار ائتمان / تقدير / حساب بنكي: بطاقات + ترقيم تحت 920px  
- [ ] نثريات ومقترحات: بطاقات + ترقيم تحت 920px  
- [ ] فترات مالية وتسويات: بطاقات + ترقيم تحت 920px  
- [ ] دليل الحسابات / فواتير حكومية / ملفات العملاء: بطاقات + ترقيم تحت 920px  
- [ ] أقسام HR / مسميات وظيفية / سجلات أوقات: بطاقات + ترقيم تحت 920px  
- [ ] ورديات / حوافز وتقدير / عقود / خرائط زمنية: بطاقات + ترقيم تحت 920px  
- [ ] قائمة الرواتب: بطاقات + ترقيم تحت 920px  

---

*Incremental program: each sprint adds **one** consistent pattern (920px, cards, RBAC-aware nav) without changing server contracts.*
