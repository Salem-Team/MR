<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps<{
  projectIntelligence: {
    backend: { version: string; env: string; debug: boolean; timezone: string; locale: string }
    routes: { total_named: number; by_prefix: Record<string, number> }
    database: { driver: string; tables: string[]; table_count: number }
    auth: { default_guard: string; fortify_enabled: boolean; sanctum_enabled: boolean }
    modules: Record<string, { controller?: string; models?: string[] }>
    captured_at: string
  }
  alertSummary: Record<string, number>
  unresolvedAlerts: Array<{
    id: number
    category: string
    severity: string
    title: string
    message: string | null
    source: string | null
    created_at: string
  }>
  lastRun: {
    health?: Record<string, unknown>
    module_audit?: { ok: boolean; issues?: unknown[] }
    accounting?: { ok: boolean; findings?: unknown[] }
    data_integrity?: { ok: boolean; findings?: unknown[] }
    alerts_created?: number
    ran_at?: string
  } | null
  recommendations: Array<{ type: string; text: string }>
}>()

const totalAlerts = computed(() => {
  const s = props.alertSummary
  return (s?.error ?? 0) + (s?.warning ?? 0) + (s?.critical ?? 0) + (s?.info ?? 0)
})

function runNow() {
  router.post('/ai-erp-brain/run', {}, { preserveScroll: true })
}

function severityColor(s: string) {
  switch (s) {
    case 'critical': return 'error'
    case 'error': return 'error'
    case 'warning': return 'warning'
    default: return 'info'
  }
}

const categoryLabel: Record<string, string> = {
  health: 'صحة النظام',
  accounting: 'محاسبة',
  module_audit: 'تدقيق الوحدات',
  data_integrity: 'سلامة البيانات',
  employee_activity: 'نشاط الموظفين',
  performance: 'أداء',
  security: 'أمان',
}
</script>

<template>
  <Head title="لوحة الذكاء الاصطناعي — AI ERP Brain" />
  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center flex-wrap gap-2">
          <VIcon icon="tabler-brain" size="28" class="me-2" />
          <span>لوحة الذكاء العام (AI ERP Brain)</span>
          <VSpacer />
          <div class="d-flex flex-wrap gap-1 align-center">
            <VChip size="small" variant="flat" color="primary">
              الذكاء العام
            </VChip>
            <VChip size="small" variant="tonal" href="/autonomous-system">
              المنصة المستقلة
            </VChip>
            <VChip size="small" variant="tonal" href="/finance/ai-cfo">
              الذكاء المالي
            </VChip>
          </div>
          <VBtn
            color="primary"
            variant="tonal"
            :loading="false"
            @click="runNow"
          >
            تشغيل الفحص الآن
          </VBtn>
          <VBtn
            variant="tonal"
            to="/ai-erp-brain/alerts"
          >
            كل التنبيهات
          </VBtn>
        </VCardTitle>
        <VCardText>
          <p class="text-body-2 text-medium-emphasis mb-4">
            مراقبة شاملة للنظام: صحة النظام، المحاسبة، سلامة البيانات، وتدقيق الوحدات. يتم تشغيل الفحص تلقائياً على فترات أو يدوياً من هنا.
          </p>

          <!-- Recommendations -->
          <VAlert
            v-for="(rec, i) in recommendations"
            :key="i"
            :type="rec.type === 'urgent' ? 'error' : rec.type === 'warning' ? 'warning' : 'success'"
            variant="tonal"
            class="mb-3"
            density="compact"
          >
            {{ rec.text }}
          </VAlert>

          <!-- Summary stats -->
          <VRow class="mb-4">
            <VCol cols="12" sm="6" md="3">
              <VCard variant="tonal" color="primary">
                <VCardText>
                  <div class="text-h6">
                    {{ projectIntelligence?.database?.table_count ?? 0 }}
                  </div>
                  <div class="text-caption">
                    جدول في قاعدة البيانات
                  </div>
                </VCardText>
              </VCard>
            </VCol>
            <VCol cols="12" sm="6" md="3">
              <VCard variant="tonal" color="secondary">
                <VCardText>
                  <div class="text-h6">
                    {{ projectIntelligence?.routes?.total_named ?? 0 }}
                  </div>
                  <div class="text-caption">
                    مسار مسجّل
                  </div>
                </VCardText>
              </VCard>
            </VCol>
            <VCol cols="12" sm="6" md="3">
              <VCard variant="tonal" :color="totalAlerts > 0 ? 'warning' : 'success'">
                <VCardText>
                  <div class="text-h6">
                    {{ totalAlerts }}
                  </div>
                  <div class="text-caption">
                    تنبيه غير محلول
                  </div>
                </VCardText>
              </VCard>
            </VCol>
            <VCol cols="12" sm="6" md="3">
              <VCard variant="tonal" color="info">
                <VCardText>
                  <div class="text-caption">
                    آخر تشغيل
                  </div>
                  <div class="text-body-2">
                    {{ lastRun?.ran_at ? new Date(lastRun.ran_at).toLocaleString('ar') : '—' }}
                  </div>
                </VCardText>
              </VCard>
            </VCol>
          </VRow>

          <!-- Health (from last run) -->
          <VCard v-if="lastRun?.health" variant="outlined" class="mb-4">
            <VCardTitle class="text-body-1">
              صحة النظام
            </VCardTitle>
            <VCardText>
              <div class="d-flex flex-wrap gap-3">
                <VChip
                  :color="lastRun.health?.database?.ok ? 'success' : 'error'"
                  size="small"
                >
                  قاعدة البيانات: {{ lastRun.health?.database?.ok ? 'سليم' : 'خطأ' }}
                </VChip>
                <VChip
                  :color="lastRun.health?.cache?.ok ? 'success' : 'warning'"
                  size="small"
                >
                  الكاش: {{ lastRun.health?.cache?.ok ? 'سليم' : 'تحذير' }}
                </VChip>
                <VChip
                  :color="lastRun.health?.storage?.writable ? 'success' : 'warning'"
                  size="small"
                >
                  التخزين: {{ lastRun.health?.storage?.writable ? 'قابل للكتابة' : 'تحذير' }}
                </VChip>
              </div>
            </VCardText>
          </VCard>

          <!-- Unresolved alerts list -->
          <VCard variant="outlined">
            <VCardTitle class="text-body-1">
              أحدث التنبيهات غير المحلولة
            </VCardTitle>
            <VCardText>
              <div v-if="unresolvedAlerts?.length" class="d-flex flex-column gap-2">
                <VAlert
                  v-for="a in unresolvedAlerts.slice(0, 10)"
                  :key="a.id"
                  :type="severityColor(a.severity)"
                  variant="tonal"
                  density="compact"
                  class="text-start"
                >
                  <div class="d-flex align-center justify-space-between flex-wrap gap-2">
                    <div>
                      <strong>{{ categoryLabel[a.category] || a.category }}</strong> — {{ a.title }}
                      <div v-if="a.message" class="text-caption mt-1">
                        {{ a.message }}
                      </div>
                    </div>
                    <VBtn
                      size="x-small"
                      variant="flat"
                      href="/ai-erp-brain/alerts"
                    >
                      عرض الكل
                    </VBtn>
                  </div>
                </VAlert>
              </div>
              <p v-else class="text-medium-emphasis text-center py-4">
                لا توجد تنبيهات غير محلولة.
              </p>
            </VCardText>
          </VCard>

          <!-- Backend info (collapsible) -->
          <VExpansionPanels class="mt-4">
            <VExpansionPanel>
              <VExpansionPanelTitle>معلومات المشروع (ذكاء النظام)</VExpansionPanelTitle>
              <VExpansionPanelText>
                <pre class="text-body-2 pa-2 bg-surface-variant rounded">{{ JSON.stringify(projectIntelligence, null, 2) }}</pre>
              </VExpansionPanelText>
            </VExpansionPanel>
          </VExpansionPanels>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>
