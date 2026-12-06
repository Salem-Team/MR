# تقرير نظام محادثة المشروع (Project Chat) — مرجع معماري

**النطاق:** محادثة داخل صفحة المشروع (Inertia + API JSON + اختياري Laravel Echo/Reverb).  
**مرتبط بشهادة الأداء:** `deployment/FINAL-PERFORMANCE-CERTIFICATION.md` (§10).

---

## 1) مكوّنات رئيسية

| الطبقة | الملفات / المسارات |
|--------|---------------------|
| **HTTP API** | `app/Http/Controllers/Work/ProjectChatController.php` |
| **صلاحية الوصول** | `app/Services/ProjectChatAuthorizationService.php` (نفس منطق عرض المشروع: أدوار مقيّدة، عميل = مشاريعه فقط) |
| **نماذج** | `ProjectChatMessage`, `ProjectChatParticipantState` (+ علاقات المستخدم/المشروع) |
| **بث فوري** | `App\Events\ProjectChatRoomUpdated`، قناة خاصة `project-chat.{projectId}` في `routes/channels.php` |
| **واجهة** | `resources/js/components/work/ProjectChatPanel.vue`، `resources/js/projectChatEcho.ts` |
| **اختبارات** | `tests/Feature/ProjectChatTest.php`, `ProjectChatBroadcastingTest.php`, `ProjectChatNotificationPreferenceTest.php` |

---

## 4) الواجهة والعميل — خفة على الشبكة والجهاز

- **Polling احتياطي:** فاصل يتكيّف مع **Network Information** (اتصال أبطأ → تكرار أقل).
- **مع Echo/Reverb:** زيادة فاصل الـ polling (~×2.8 حتى سقف ~20s) مع الإبقاء على الـ polling كاحتياط عند انقطاع البث.
- **تبويب مخفي:** إيقاف/تخفيف المؤقت عند `document.visibilityState` حتى لا يُستهلك الخلفية.
- **طلبات الرسائل:** تناوب `skip_typing` لتقليل حجم/عمل الاستجابة عند الاستطلاع الدوري.
- **وسائط:** صور المحادثة مع `loading="lazy"` حيث ينطبق؛ قائمة مرفقات مناسبة للمس على الشاشات الضيقة.
- **تخطيط:** `clamp` / `vh` و`safe-area` في منطقة الإدخال؛ RTL للفقاعات.

---

## 4b) الخادم والبيانات — كفاءة الاستعلام والبث

- **استعلام الرسائل:** `select` على أعمدة محدودة؛ تحميل المستخدم المرتبط بأعمدة ضيقة (`id`, `name`, `profile_picture`).
- **Participant states:** تحميل/تحديث عند الحاجة (إيصالات القراءة/التسليم) وليس مع كل طلب عام.
- **إشعارات المشاركين:** استعلامات مجمّعة (`whereIn`) مع اختيار أعمدة مستخدم محدودة حيث ينطبق.
- **فهارس:** `project_chat_messages`: `(project_id, id)` و`(project_id, created_at)`؛ `project_chat_participant_states`: فريد `(project_id, user_id)` (انظر `2026_03_20_120000_create_project_chat_tables.php`).
- **بث القناة:** التحقق من المستأجر (`tenant`) ومطابقة المشروع؛ تفويض عبر `ProjectChatAuthorizationService::canAccessProject`.
- **حدود الحمولة:** سقف لطول النص وحجم الرفع وأنواع MIME في المتحكم.

---

## مراجع ذات صلة

- تفضيلات الإشعارات والدردشة: `deployment/PHASE-2-NOTIFICATIONS-EXECUTION-REPORT.md`  
- إعدادات المستخدم: `notify_project_chat` / مفاتيح الإشعارات في الإعدادات والملف الشخصي.
- موضع الدردشة ضمن برنامج المنتج (**المرحلة 4**): [`MASTER-SAAS-PROGRAM-REPORT.md`](./MASTER-SAAS-PROGRAM-REPORT.md)
