<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { useDisplay } from 'vuetify'
import { formatDate, formatDateTime } from '@/utils/date'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  activities: {
    data: Array<{
      id: number
      client_id: number
      client: { id: number; name: string; company: string | null } | null
      action: string
      description: string
      user: { id: number; name: string } | null
      subject_type: string | null
      subject_id: number | null
      created_at: string
    }>
    current_page: number
    last_page: number
    per_page: number
    total: number
    links: any[]
  }
  auditLogs: {
    data: Array<{
      id: number
      model_type: string
      model_id: number
      action: string
      description: string | null
      user_id: number | null
      user?: { id: number; name: string; email: string } | null
      created_at: string
    }>
    current_page: number
    last_page: number
    per_page: number
    total: number
    links: any[]
  }
  securityDashboard?: {
    adaptive_high_7d: number
    adaptive_medium_7d: number
    replay_7d: number
    fingerprint_mismatch_7d: number
  }
  authAuditLogs: {
    data: Array<{
      id: number
      user_id: number | null
      personal_access_token_id: number | null
      api_refresh_token_id: number | null
      action: string
      ip_address: string | null
      user_agent_excerpt: string | null
      metadata: Record<string, unknown> | null
      risk_level?: string | null
      risk_score?: number | null
      user?: { id: number; name: string; email: string } | null
      created_at: string
    }>
    current_page: number
    last_page: number
    per_page: number
    total: number
    links: any[]
  }
  clients: Array<{ id: number; name: string; company: string | null }>
  filters: {
    client_id?: number | null
    tab?: string
    audit_action?: string
    audit_model_type?: string
    auth_action?: string
  }
}>()

const { mdAndDown } = useDisplay()

const currentTab = ref(props.filters?.tab || 'activity')
const clientFilter = ref<number | string>(props.filters?.client_id ?? '')
const auditActionFilter = ref(props.filters?.audit_action || '')
const auditModelTypeFilter = ref(props.filters?.audit_model_type || '')
const authActionFilter = ref(props.filters?.auth_action || '')

watch(
  () => props.filters?.tab,
  (t) => {
    if (t)
      currentTab.value = t
  },
)

const activityActionLabels: Record<string, string> = {
  client_created: 'إنشاء عميل',
  client_portal_created: 'حساب دخول عميل',
  client_updated: 'تحديث عميل',
  client_deleted: 'حذف عميل',
  document_uploaded: 'رفع مستند',
  document_deleted: 'حذف مستند',
  contract_created: 'إنشاء عقد',
  contract_updated: 'تحديث عقد',
  contract_deleted: 'حذف عقد',
  task_created: 'إنشاء مهمة',
  task_updated: 'تحديث مهمة',
  task_deleted: 'حذف مهمة',
  project_created: 'إنشاء مشروع',
  project_updated: 'تحديث مشروع',
  project_deleted: 'حذف مشروع',
  invoice_created: 'إنشاء فاتورة',
  invoice_updated: 'تحديث فاتورة',
  invoice_deleted: 'حذف فاتورة',
  ticket_created: 'إنشاء تذكرة',
  custody_created: 'إنشاء عهدة',
  custody_updated: 'تحديث عهدة',
  client_file_created: 'إنشاء ملف عميل',
  client_file_updated: 'تحديث ملف عميل',
}

const authSecurityActionLabels: Record<string, string> = {
  login_success: 'تسجيل دخول ناجح (API)',
  logout: 'تسجيل خروج',
  fingerprint_mismatch: 'تنبيه: عدم تطابق الجهاز أو الشبكة',
  refresh_token_replay: 'إعادة استخدام رمز التحديث — إنهاء الجلسات',
  session_revoked_remote: 'إنهاء جلسة من الجهاز',
}

const auditActionLabels: Record<string, string> = {
  login: 'تسجيل دخول',
  login_failed: 'فشل تسجيل الدخول',
  logout: 'تسجيل خروج',
  created: 'إنشاء',
  updated: 'تحديث',
  deleted: 'حذف',
  http_post: 'طلب ويب — إرسال',
  http_put: 'طلب ويب — تحديث كامل',
  http_patch: 'طلب ويب — تعديل جزئي',
  http_delete: 'طلب ويب — حذف',
  role_assigned: 'تعيين دور',
  role_removed: 'إزالة دور',
  permission_granted: 'منح صلاحية',
  permission_revoked: 'إزالة صلاحية',
  permission_overrides_updated: 'تحديث صلاحيات مخصّصة',
}

/** ترجمة نوع السجل (نص خام من قاعدة البيانات) للعرض بالعربية */
const modelTypeLabels: Record<string, string> = {
  'web_request': 'طلب ويب',
  'auth': 'الدخول والخروج',
  'user': 'مستخدم',
  'role': 'دور',
  'permission': 'صلاحية',
  'role_permission': 'ربط دور وصلاحية',
  'App\\Models\\Finance\\JournalEntry': 'قيد محاسبي',
  'App\\Models\\Finance\\ChartOfAccount': 'حساب في دليل الحسابات',
  'App\\Models\\Finance\\FiscalPeriod': 'فترة مالية',
}

const modelBasenameLabels: Record<string, string> = {
  JournalEntry: 'قيد محاسبي',
  ChartOfAccount: 'حساب محاسبي',
  FiscalPeriod: 'فترة مالية',
  Invoice: 'فاتورة',
  Client: 'عميل',
  User: 'مستخدم',
  Project: 'مشروع',
  Task: 'مهمة',
  Contract: 'عقد',
  Ticket: 'تذكرة',
}

function displayModelType(raw: string): string {
  if (!raw)
    return '—'
  if (modelTypeLabels[raw])
    return modelTypeLabels[raw]
  if (raw.includes('\\')) {
    const base = raw.split('\\').pop() ?? raw
    return modelBasenameLabels[base] ?? `سجل: ${base}`
  }
  return modelBasenameLabels[raw] ?? raw
}

/** توحيد وصف طلب الويب وغيره إلى نص أوضح بالعربية */
function localizeAuditDescription(desc: string | null | undefined): string {
  if (desc == null || !String(desc).trim())
    return '—'
  let s = String(desc).trim()
  const methodReplacements: Array<[RegExp, string]> = [
    [/\(POST\)/g, '(إرسال)'],
    [/\(PUT\)/g, '(تحديث)'],
    [/\(PATCH\)/g, '(تعديل جزئي)'],
    [/\(DELETE\)/g, '(حذف)'],
  ]
  for (const [re, rep] of methodReplacements) s = s.replace(re, rep)
  s = s.replace(/^طلب ويب:\s*/i, 'طلب على النظام: ')
  return s
}

const auditActionFilterItems = computed(() => {
  const entries = Object.entries(auditActionLabels).map(([value, title]) => ({ title, value }))
  entries.sort((a, b) => a.title.localeCompare(b.title, 'ar'))
  return [{ title: 'كل الإجراءات', value: '' }, ...entries]
})

const authActionFilterItems = computed(() => {
  const entries = Object.entries(authSecurityActionLabels).map(([value, title]) => ({ title, value }))
  entries.sort((a, b) => a.title.localeCompare(b.title, 'ar'))
  return [{ title: 'كل أحداث المصادقة', value: '' }, ...entries]
})

const clientOptions = computed(() => [
  { title: 'كل العملاء', value: '' },
  ...props.clients.map(c => ({
    title: c.company ? `${c.name} (${c.company})` : c.name,
    value: c.id,
  })),
])

function activityActionLabel(action: string) {
  return activityActionLabels[action] ?? action.replace(/_/g, ' ')
}

function auditActionLabel(action: string) {
  return auditActionLabels[action] ?? action.replace(/_/g, ' ')
}

function authSecurityActionLabel(action: string) {
  return authSecurityActionLabels[action] ?? action.replace(/_/g, ' ')
}

const authRiskBandLabels: Record<string, string> = {
  low: 'منخفض',
  medium: 'متوسط',
  high: 'مرتفع',
}

function authRiskBandLabel(level: string | null | undefined): string {
  if (level == null || !String(level).trim())
    return '—'
  const k = String(level).toLowerCase()
  return authRiskBandLabels[k] ?? level
}

function authRiskBandColor(level: string | null | undefined): string {
  if (level == null || !String(level).trim())
    return 'default'
  const k = String(level).toLowerCase()
  if (k === 'high')
    return 'error'
  if (k === 'medium')
    return 'warning'
  if (k === 'low')
    return 'success'
  return 'secondary'
}

function formatAuthMetadata(meta: Record<string, unknown> | null | undefined): string {
  if (meta == null || typeof meta !== 'object' || Object.keys(meta).length === 0)
    return '—'
  try {
    return JSON.stringify(meta, null, 2)
  }
  catch {
    return '—'
  }
}

function applyActivityFilter() {
  router.get('/system-log', {
    tab: 'activity',
    client_id: clientFilter.value || undefined,
    activity_page: 1,
  }, { preserveState: true })
}

function applyAuditFilter() {
  router.get('/system-log', {
    tab: 'audit',
    audit_action: auditActionFilter.value || undefined,
    audit_model_type: auditModelTypeFilter.value || undefined,
    audit_page: 1,
  }, { preserveState: true })
}

function applyAuthFilter() {
  router.get('/system-log', {
    tab: 'auth',
    auth_action: authActionFilter.value || undefined,
    auth_page: 1,
  }, { preserveState: true })
}

function goToActivityPage(page: number) {
  if (page < 1 || page > props.activities.last_page)
    return
  router.get('/system-log', {
    tab: 'activity',
    client_id: clientFilter.value || undefined,
    activity_page: page,
    per_page: props.activities.per_page,
  }, { preserveState: true })
}

function goToAuditPage(page: number) {
  if (page < 1 || page > props.auditLogs.last_page)
    return
  router.get('/system-log', {
    tab: 'audit',
    audit_action: auditActionFilter.value || undefined,
    audit_model_type: auditModelTypeFilter.value || undefined,
    audit_page: page,
    per_page: props.auditLogs.per_page,
  }, { preserveState: true })
}

function goToAuthPage(page: number) {
  if (page < 1 || page > props.authAuditLogs.last_page)
    return
  router.get('/system-log', {
    tab: 'auth',
    auth_action: authActionFilter.value || undefined,
    auth_page: page,
    per_page: props.authAuditLogs.per_page,
  }, { preserveState: true })
}

function switchTab(tab: string) {
  currentTab.value = tab
  router.get('/system-log', {
    tab,
    client_id: tab === 'activity' ? (clientFilter.value || undefined) : undefined,
    audit_action: tab === 'audit' ? (auditActionFilter.value || undefined) : undefined,
    audit_model_type: tab === 'audit' ? (auditModelTypeFilter.value || undefined) : undefined,
    auth_action: tab === 'auth' ? (authActionFilter.value || undefined) : undefined,
    activity_page: 1,
    audit_page: 1,
    auth_page: 1,
  }, { preserveState: true })
}
</script>

<template>
  <Head title="سجل النظام والمراجعة" />

  <div class="premium-page-container system-log-page" dir="rtl">
    <div class="page-header-wrapper mb-2">
      <AppPageHeader
        title="سجل النظام والمراجعة"
        subtitle="متابعة نشاط العملاء وسجل المراجعة، وسجل المصادقة (تفاصيل تسجيل الدخول عبر API: عنوان IP، المتصفح، الجلسات، والتنبيهات الأمنية)."
        icon="tabler-history"
      />
    </div>

    <VCard class="glass-card system-log-card" rounded="lg">
      <VTabs
        v-model="currentTab"
        class="premium-tabs system-log-tabs"
        slider-color="primary"
        :height="mdAndDown ? 48 : 56"
        :show-arrows="mdAndDown"
        align-tabs="start"
        @update:model-value="switchTab"
      >
        <VTab value="activity" class="premium-tab text-none" :class="{ 'px-3': mdAndDown }">
          <VIcon icon="tabler-activity" class="me-2" :size="mdAndDown ? 18 : 20" />
          <span class="system-log-tab-label">نشاط العملاء</span>
        </VTab>
        <VTab value="audit" class="premium-tab text-none" :class="{ 'px-3': mdAndDown }">
          <VIcon icon="tabler-file-report" class="me-2" :size="mdAndDown ? 18 : 20" />
          <span class="system-log-tab-label">سجل المراجعة</span>
        </VTab>
        <VTab value="auth" class="premium-tab text-none" :class="{ 'px-3': mdAndDown }">
          <VIcon icon="tabler-shield-lock" class="me-2" :size="mdAndDown ? 18 : 20" />
          <span class="system-log-tab-label">سجل الدخول والمصادقة</span>
        </VTab>
      </VTabs>

      <VDivider />

      <VWindow v-model="currentTab">
        <!-- سجل نشاط العملاء -->
        <VWindowItem value="activity">
          <VCardText :class="mdAndDown ? 'pa-4' : 'pa-6'">
            <div class="system-log-filters">
              <VSelect
                v-model="clientFilter"
                :items="clientOptions"
                item-title="title"
                item-value="value"
                label="تصفية حسب العميل"
                density="comfortable"
                variant="outlined"
                hide-details
                class="system-log-filter-field"
              />
              <VBtn
                color="primary"
                :size="mdAndDown ? 'default' : 'small'"
                class="system-log-apply-btn"
                prepend-icon="tabler-filter"
                @click="applyActivityFilter"
              >
                تطبيق التصفية
              </VBtn>
              <p class="system-log-count text-body-2 text-medium-emphasis mb-0">
                عرض {{ activities.data.length }} من أصل {{ activities.total }} حدثاً
              </p>
            </div>

            <!-- موبايل: بطاقات -->
            <div v-if="mdAndDown" class="system-log-cards">
              <VCard
                v-for="a in activities.data"
                :key="a.id"
                variant="outlined"
                class="system-log-row-card mb-3"
                rounded="lg"
              >
                <VCardText class="pa-4">
                  <div class="system-log-kv">
                    <span class="system-log-k">التاريخ والوقت</span>
                    <span class="system-log-v text-body-2">{{ formatDateTime(a.created_at) }}</span>
                  </div>
                  <div class="system-log-kv">
                    <span class="system-log-k">العميل</span>
                    <span class="system-log-v">
                      <template v-if="a.client">
                        <a :href="`/clients/${a.client.id}`" class="text-primary text-decoration-none font-weight-medium">
                          {{ a.client.name }}
                        </a>
                        <span v-if="a.client.company" class="text-caption d-block opacity-70">{{ a.client.company }}</span>
                      </template>
                      <span v-else class="text-disabled">غير مرتبط بعميل</span>
                    </span>
                  </div>
                  <div class="system-log-kv">
                    <span class="system-log-k">الإجراء</span>
                    <span class="system-log-v">
                      <VChip size="small" color="primary" variant="tonal" class="font-weight-medium">
                        {{ activityActionLabel(a.action) }}
                      </VChip>
                    </span>
                  </div>
                  <div class="system-log-kv system-log-kv--block">
                    <span class="system-log-k">التفاصيل</span>
                    <p class="system-log-v text-body-2 system-log-desc mb-0">
                      {{ a.description || '—' }}
                    </p>
                  </div>
                  <div class="system-log-kv">
                    <span class="system-log-k">المستخدم</span>
                    <span class="system-log-v text-body-2">{{ a.user?.name ?? 'النظام' }}</span>
                  </div>
                </VCardText>
              </VCard>
              <DsEmptyState
                v-if="!activities.data.length"
                compact
                title="لا توجد أحداث"
                description="لا توجد أحداث في سجل النشاط لهذا العرض. جرّب تغيير العميل أو التبويب."
                icon="tabler-history-off"
              />
            </div>

            <!-- سطح المكتب: جدول -->
            <div v-else class="table-responsive system-log-table-wrap">
              <table class="v-table premium-data-table">
                <thead>
                  <tr>
                    <th class="text-start">
                      التاريخ والوقت
                    </th>
                    <th class="text-start">
                      العميل
                    </th>
                    <th class="text-start">
                      الإجراء
                    </th>
                    <th class="text-start">
                      التفاصيل
                    </th>
                    <th class="text-start">
                      المستخدم
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="a in activities.data" :key="a.id">
                    <td class="text-nowrap">
                      {{ formatDateTime(a.created_at) }}
                    </td>
                    <td>
                      <template v-if="a.client">
                        <a :href="`/clients/${a.client.id}`" class="text-primary text-decoration-none font-weight-medium">
                          {{ a.client.name }}
                        </a>
                        <span v-if="a.client.company" class="text-caption d-block opacity-70">{{ a.client.company }}</span>
                      </template>
                      <span v-else class="text-disabled">—</span>
                    </td>
                    <td>
                      <VChip size="x-small" color="primary" variant="tonal">
                        {{ activityActionLabel(a.action) }}
                      </VChip>
                    </td>
                    <td class="text-wrap system-log-desc">
                      {{ a.description }}
                    </td>
                    <td>{{ a.user?.name ?? 'النظام' }}</td>
                  </tr>
                  <tr v-if="!activities.data.length">
                    <td colspan="5" class="pa-0">
                      <DsEmptyState
                        compact
                        title="لا توجد أحداث"
                        description="لا توجد أحداث في سجل النشاط. جرّب توسيع معايير العرض."
                        icon="tabler-history-off"
                      />
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div
              v-if="activities.last_page > 1"
              class="system-log-pagination d-flex flex-column flex-sm-row align-stretch align-sm-center justify-space-between gap-3 mt-4"
            >
              <span class="text-body-2 text-center text-sm-start">
                صفحة {{ activities.current_page }} من {{ activities.last_page }}
              </span>
              <div class="d-flex gap-2 justify-center">
                <VBtn
                  variant="tonal"
                  :disabled="activities.current_page <= 1"
                  prepend-icon="tabler-chevron-right"
                  @click="goToActivityPage(activities.current_page - 1)"
                >
                  السابق
                </VBtn>
                <VBtn
                  variant="tonal"
                  :disabled="activities.current_page >= activities.last_page"
                  append-icon="tabler-chevron-left"
                  @click="goToActivityPage(activities.current_page + 1)"
                >
                  التالي
                </VBtn>
              </div>
            </div>
          </VCardText>
        </VWindowItem>

        <!-- سجل المراجعة -->
        <VWindowItem value="audit">
          <VCardText :class="mdAndDown ? 'pa-4' : 'pa-6'">
            <div class="system-log-filters system-log-filters--audit">
              <VSelect
                v-model="auditActionFilter"
                :items="auditActionFilterItems"
                item-title="title"
                item-value="value"
                label="نوع الإجراء"
                density="comfortable"
                variant="outlined"
                hide-details
                class="system-log-filter-field"
              />
              <VTextField
                v-model="auditModelTypeFilter"
                label="تصفية نوع السجل"
                density="comfortable"
                variant="outlined"
                placeholder="مثال: طلب ويب، auth، أو جزء من اسم النموذج"
                hide-details
                clearable
                class="system-log-filter-field"
              />
              <VBtn
                color="primary"
                :size="mdAndDown ? 'default' : 'small'"
                class="system-log-apply-btn"
                prepend-icon="tabler-filter"
                @click="applyAuditFilter"
              >
                تطبيق التصفية
              </VBtn>
              <p class="system-log-count text-body-2 text-medium-emphasis mb-0">
                عرض {{ auditLogs.data.length }} من أصل {{ auditLogs.total }} سجلاً
              </p>
            </div>

            <div v-if="mdAndDown" class="system-log-cards">
              <VCard
                v-for="log in auditLogs.data"
                :key="log.id"
                variant="outlined"
                class="system-log-row-card mb-3"
                rounded="lg"
              >
                <VCardText class="pa-4">
                  <div class="system-log-kv">
                    <span class="system-log-k">التاريخ والوقت</span>
                    <span class="system-log-v text-body-2">{{ formatDateTime(log.created_at) }}</span>
                  </div>
                  <div class="system-log-kv">
                    <span class="system-log-k">المستخدم</span>
                    <span class="system-log-v text-body-2">{{ log.user?.name ?? log.user_name ?? 'غير معروف' }}</span>
                  </div>
                  <div class="system-log-kv">
                    <span class="system-log-k">الإجراء</span>
                    <span class="system-log-v">
                      <VChip size="small" color="secondary" variant="tonal" class="font-weight-medium">
                        {{ auditActionLabel(log.action) }}
                      </VChip>
                    </span>
                  </div>
                  <div class="system-log-kv system-log-kv--block">
                    <span class="system-log-k">نوع السجل</span>
                    <span class="system-log-v text-body-2">{{ displayModelType(log.model_type) }}</span>
                  </div>
                  <div class="system-log-kv system-log-kv--block">
                    <span class="system-log-k">الوصف</span>
                    <p class="system-log-v text-body-2 system-log-desc mb-0">
                      {{ localizeAuditDescription(log.description) }}
                    </p>
                  </div>
                </VCardText>
              </VCard>
              <DsEmptyState
                v-if="!auditLogs.data.length"
                compact
                title="لا توجد سجلات مراجعة"
                description="لا توجد سجلات مراجعة تطابق التصفية الحالية. جرّب مسح نوع الإجراء أو نوع السجل."
                icon="tabler-shield-off"
              />
            </div>

            <div v-else class="table-responsive system-log-table-wrap">
              <table class="v-table premium-data-table">
                <thead>
                  <tr>
                    <th class="text-start">
                      التاريخ والوقت
                    </th>
                    <th class="text-start">
                      المستخدم
                    </th>
                    <th class="text-start">
                      الإجراء
                    </th>
                    <th class="text-start">
                      نوع السجل
                    </th>
                    <th class="text-start">
                      الوصف
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="log in auditLogs.data" :key="log.id">
                    <td class="text-nowrap">
                      {{ formatDateTime(log.created_at) }}
                    </td>
                    <td>{{ log.user?.name ?? log.user_name ?? '—' }}</td>
                    <td>
                      <VChip size="x-small" color="secondary" variant="tonal">
                        {{ auditActionLabel(log.action) }}
                      </VChip>
                    </td>
                    <td class="text-medium-emphasis">
                      {{ displayModelType(log.model_type) }}
                    </td>
                    <td class="text-wrap system-log-desc">
                      {{ localizeAuditDescription(log.description) }}
                    </td>
                  </tr>
                  <tr v-if="!auditLogs.data.length">
                    <td colspan="5" class="pa-0">
                      <DsEmptyState
                        compact
                        title="لا توجد سجلات مراجعة"
                        description="جرّب تعديل مرشحات سجل المراجعة أو التحقق لاحقاً."
                        icon="tabler-shield-off"
                      />
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div
              v-if="auditLogs.last_page > 1"
              class="system-log-pagination d-flex flex-column flex-sm-row align-stretch align-sm-center justify-space-between gap-3 mt-4"
            >
              <span class="text-body-2 text-center text-sm-start">
                صفحة {{ auditLogs.current_page }} من {{ auditLogs.last_page }}
              </span>
              <div class="d-flex gap-2 justify-center">
                <VBtn
                  variant="tonal"
                  :disabled="auditLogs.current_page <= 1"
                  prepend-icon="tabler-chevron-right"
                  @click="goToAuditPage(auditLogs.current_page - 1)"
                >
                  السابق
                </VBtn>
                <VBtn
                  variant="tonal"
                  :disabled="auditLogs.current_page >= auditLogs.last_page"
                  append-icon="tabler-chevron-left"
                  @click="goToAuditPage(auditLogs.current_page + 1)"
                >
                  التالي
                </VBtn>
              </div>
            </div>
          </VCardText>
        </VWindowItem>

        <!-- سجل المصادقة وتفاصيل تسجيل الدخول -->
        <VWindowItem value="auth">
          <VCardText :class="mdAndDown ? 'pa-4' : 'pa-6'">
            <div
              v-if="securityDashboard"
              class="d-flex flex-column flex-md-row flex-wrap gap-3 mb-6"
            >
              <VCard variant="tonal" color="error" class="flex-grow-1" rounded="lg">
                <VCardText class="py-3">
                  <div class="text-caption text-medium-emphasis mb-1">
                    مخاطر عالية (7 أيام)
                  </div>
                  <div class="text-h5 font-weight-bold">
                    {{ securityDashboard.adaptive_high_7d }}
                  </div>
                </VCardText>
              </VCard>
              <VCard variant="tonal" color="warning" class="flex-grow-1" rounded="lg">
                <VCardText class="py-3">
                  <div class="text-caption text-medium-emphasis mb-1">
                    مخاطر متوسطة (7 أيام)
                  </div>
                  <div class="text-h5 font-weight-bold">
                    {{ securityDashboard.adaptive_medium_7d }}
                  </div>
                </VCardText>
              </VCard>
              <VCard variant="tonal" color="secondary" class="flex-grow-1" rounded="lg">
                <VCardText class="py-3">
                  <div class="text-caption text-medium-emphasis mb-1">
                    إعادة استخدام refresh
                  </div>
                  <div class="text-h5 font-weight-bold">
                    {{ securityDashboard.replay_7d }}
                  </div>
                </VCardText>
              </VCard>
              <VCard variant="tonal" color="info" class="flex-grow-1" rounded="lg">
                <VCardText class="py-3">
                  <div class="text-caption text-medium-emphasis mb-1">
                    عدم تطابق بصمة (تسجيل)
                  </div>
                  <div class="text-h5 font-weight-bold">
                    {{ securityDashboard.fingerprint_mismatch_7d }}
                  </div>
                </VCardText>
              </VCard>
            </div>
            <div class="system-log-filters system-log-filters--audit">
              <VSelect
                v-model="authActionFilter"
                :items="authActionFilterItems"
                item-title="title"
                item-value="value"
                label="نوع الحدث"
                density="comfortable"
                variant="outlined"
                hide-details
                class="system-log-filter-field"
              />
              <VBtn
                color="primary"
                :size="mdAndDown ? 'default' : 'small'"
                class="system-log-apply-btn"
                prepend-icon="tabler-filter"
                @click="applyAuthFilter"
              >
                تطبيق التصفية
              </VBtn>
              <p class="system-log-count text-body-2 text-medium-emphasis mb-0">
                عرض {{ authAuditLogs.data.length }} من أصل {{ authAuditLogs.total }} حدثاً
              </p>
            </div>

            <div v-if="mdAndDown" class="system-log-cards">
              <VCard
                v-for="log in authAuditLogs.data"
                :key="log.id"
                variant="outlined"
                class="system-log-row-card mb-3"
                rounded="lg"
              >
                <VCardText class="pa-4">
                  <div class="system-log-kv">
                    <span class="system-log-k">التاريخ والوقت</span>
                    <span class="system-log-v text-body-2">{{ formatDateTime(log.created_at) }}</span>
                  </div>
                  <div class="system-log-kv">
                    <span class="system-log-k">المستخدم</span>
                    <span class="system-log-v text-body-2">
                      {{ log.user?.name ?? '—' }}
                      <span v-if="log.user?.email" class="text-caption d-block opacity-70">{{ log.user.email }}</span>
                    </span>
                  </div>
                  <div class="system-log-kv">
                    <span class="system-log-k">الإجراء</span>
                    <span class="system-log-v">
                      <VChip size="small" color="warning" variant="tonal" class="font-weight-medium">
                        {{ authSecurityActionLabel(log.action) }}
                      </VChip>
                    </span>
                  </div>
                  <div
                    v-if="log.risk_level != null || log.risk_score != null"
                    class="system-log-kv"
                  >
                    <span class="system-log-k">المخاطر</span>
                    <span class="system-log-v d-flex align-center flex-wrap gap-1">
                      <VChip
                        v-if="log.risk_level"
                        size="x-small"
                        :color="authRiskBandColor(log.risk_level)"
                        variant="tonal"
                      >
                        {{ authRiskBandLabel(log.risk_level) }}
                      </VChip>
                      <span
                        v-if="log.risk_score != null"
                        class="text-caption text-medium-emphasis"
                      >
                        {{ log.risk_score }}
                      </span>
                    </span>
                  </div>
                  <div class="system-log-kv system-log-kv--block">
                    <span class="system-log-k">عنوان IP</span>
                    <span class="system-log-v text-body-2">{{ log.ip_address ?? '—' }}</span>
                  </div>
                  <div class="system-log-kv system-log-kv--block">
                    <span class="system-log-k">المتصفح / الوكيل</span>
                    <p class="system-log-v text-body-2 system-log-desc mb-0">
                      {{ log.user_agent_excerpt ?? '—' }}
                    </p>
                  </div>
                  <div class="system-log-kv system-log-kv--block">
                    <span class="system-log-k">معرّفات الجلسة</span>
                    <p class="system-log-v text-caption mb-0 opacity-90">
                      token: {{ log.personal_access_token_id ?? '—' }}
                      · refresh: {{ log.api_refresh_token_id ?? '—' }}
                    </p>
                  </div>
                  <div class="system-log-kv system-log-kv--block">
                    <span class="system-log-k">تفاصيل إضافية (JSON)</span>
                    <pre class="system-log-v text-body-2 system-log-desc mb-0 text-start" style="white-space: pre-wrap; font-size: 0.75rem;">{{ formatAuthMetadata(log.metadata ?? null) }}</pre>
                  </div>
                </VCardText>
              </VCard>
              <DsEmptyState
                v-if="!authAuditLogs.data.length"
                compact
                title="لا توجد أحداث مصادقة"
                description="سيظهر هنا تسجيل الدخول عبر API، تسجيل الخروج، وتنبيهات الأمان عند تفعيل السجلات."
                icon="tabler-shield-off"
              />
            </div>

            <div v-else class="table-responsive system-log-table-wrap">
              <table class="v-table premium-data-table">
                <thead>
                  <tr>
                    <th class="text-start">
                      التاريخ والوقت
                    </th>
                    <th class="text-start">
                      المستخدم
                    </th>
                    <th class="text-start">
                      الإجراء
                    </th>
                    <th class="text-start">
                      المخاطر
                    </th>
                    <th class="text-start">
                      عنوان IP
                    </th>
                    <th class="text-start">
                      المتصفح / الوكيل
                    </th>
                    <th class="text-start">
                      تفاصيل
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="log in authAuditLogs.data" :key="log.id">
                    <td class="text-nowrap">
                      {{ formatDateTime(log.created_at) }}
                    </td>
                    <td>
                      <span class="d-block">{{ log.user?.name ?? '—' }}</span>
                      <span v-if="log.user?.email" class="text-caption text-medium-emphasis">{{ log.user.email }}</span>
                    </td>
                    <td>
                      <VChip size="x-small" color="warning" variant="tonal">
                        {{ authSecurityActionLabel(log.action) }}
                      </VChip>
                    </td>
                    <td class="text-nowrap">
                      <span v-if="log.risk_level == null && log.risk_score == null">—</span>
                      <span v-else class="d-inline-flex align-center flex-wrap gap-1">
                        <VChip
                          v-if="log.risk_level"
                          size="x-small"
                          :color="authRiskBandColor(log.risk_level)"
                          variant="tonal"
                        >
                          {{ authRiskBandLabel(log.risk_level) }}
                        </VChip>
                        <span
                          v-if="log.risk_score != null"
                          class="text-caption"
                        >{{ log.risk_score }}</span>
                      </span>
                    </td>
                    <td class="text-nowrap">
                      {{ log.ip_address ?? '—' }}
                    </td>
                    <td class="text-wrap system-log-desc" style="max-width: 14rem;">
                      {{ log.user_agent_excerpt ?? '—' }}
                    </td>
                    <td class="text-wrap system-log-desc text-caption">
                      <span class="d-block">token: {{ log.personal_access_token_id ?? '—' }}</span>
                      <pre class="mb-0 mt-1 text-start" style="white-space: pre-wrap; font-size: 0.7rem; max-width: 18rem;">{{ formatAuthMetadata(log.metadata ?? null) }}</pre>
                    </td>
                  </tr>
                  <tr v-if="!authAuditLogs.data.length">
                    <td colspan="7" class="pa-0">
                      <DsEmptyState
                        compact
                        title="لا توجد أحداث مصادقة"
                        description="جرّب تعديل التصفية أو التحقق بعد تسجيل الدخول عبر واجهة API."
                        icon="tabler-shield-off"
                      />
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div
              v-if="authAuditLogs.last_page > 1"
              class="system-log-pagination d-flex flex-column flex-sm-row align-stretch align-sm-center justify-space-between gap-3 mt-4"
            >
              <span class="text-body-2 text-center text-sm-start">
                صفحة {{ authAuditLogs.current_page }} من {{ authAuditLogs.last_page }}
              </span>
              <div class="d-flex gap-2 justify-center">
                <VBtn
                  variant="tonal"
                  :disabled="authAuditLogs.current_page <= 1"
                  prepend-icon="tabler-chevron-right"
                  @click="goToAuthPage(authAuditLogs.current_page - 1)"
                >
                  السابق
                </VBtn>
                <VBtn
                  variant="tonal"
                  :disabled="authAuditLogs.current_page >= authAuditLogs.last_page"
                  append-icon="tabler-chevron-left"
                  @click="goToAuthPage(authAuditLogs.current_page + 1)"
                >
                  التالي
                </VBtn>
              </div>
            </div>
          </VCardText>
        </VWindowItem>
      </VWindow>
    </VCard>
  </div>
</template>

<style scoped>
.system-log-card {
  overflow: hidden;
}

.system-log-tabs :deep(.v-tab) {
  font-weight: 600;
  letter-spacing: normal;
}

.system-log-tab-label {
  white-space: normal;
  line-height: 1.35;
  text-align: right;
}

.system-log-filters {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin-bottom: 1.25rem;
}

@media (min-width: 960px) {
  .system-log-filters {
    flex-direction: row;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 12px 16px;
  }

  .system-log-filters--audit .system-log-filter-field:nth-child(1) {
    flex: 0 1 220px;
    min-width: 200px;
  }

  .system-log-filters--audit .system-log-filter-field:nth-child(2) {
    flex: 1 1 240px;
    min-width: 200px;
  }
}

.system-log-filter-field {
  width: 100%;
}

@media (min-width: 960px) {
  .system-log-filter-field {
    width: auto;
    max-width: min(320px, 100%);
    flex: 0 1 auto;
  }

  .system-log-filters .system-log-filter-field:first-child {
    max-width: min(340px, 100%);
  }
}

.system-log-apply-btn {
  align-self: stretch;
}

@media (min-width: 600px) {
  .system-log-apply-btn {
    align-self: center;
  }
}

.system-log-count {
  width: 100%;
}

@media (min-width: 960px) {
  .system-log-count {
    width: auto;
    flex: 1 1 auto;
    align-self: center;
    margin-inline-start: auto;
    text-align: end;
  }
}

.system-log-table-wrap {
  border-radius: 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  overflow: auto;
  -webkit-overflow-scrolling: touch;
}

.system-log-desc {
  overflow-wrap: anywhere;
  word-break: break-word;
  max-width: min(420px, 100%);
}

.system-log-kv {
  display: grid;
  grid-template-columns: 100px 1fr;
  gap: 8px 12px;
  align-items: start;
  margin-bottom: 10px;
}

.system-log-kv:last-child {
  margin-bottom: 0;
}

.system-log-kv--block {
  grid-template-columns: 1fr;
}

.system-log-kv--block .system-log-k {
  margin-bottom: 4px;
}

.system-log-k {
  font-size: 0.75rem;
  font-weight: 600;
  color: rgba(var(--v-theme-on-surface), 0.55);
  text-transform: none;
}

.system-log-v {
  min-width: 0;
}

.system-log-row-card {
  border-color: rgba(var(--v-border-color), var(--v-high-emphasis-opacity)) !important;
}
</style>
