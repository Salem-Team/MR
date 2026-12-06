<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  health: {
    database_ok: boolean
    critical_errors_last_hour?: number
    frontend_errors_last_hour?: number
    open_alerts: number
    critical_alerts: number
    status: 'healthy' | 'warning' | 'critical'
  }
  alerts: Array<{
    id: number
    severity: string
    category: string
    title: string
    description: string | null
    context: Record<string, unknown> | null
    status: string
    created_at: string
  }>
  insights: Array<{
    id: number
    type: string
    module: string | null
    title: string
    summary: string | null
    data: Record<string, unknown> | null
    priority: string
    generated_at: string
  }>
  lastRunAt: string | null
  repairLogs: Array<{
    id: number
    action: string
    target_type: string | null
    description: string | null
    success: boolean
    created_at: string
  }>
  recentMetrics?: Array<{
    category: string
    name: string
    value: number
    measured_at: string
  }>
}>()
const runTests = ref(false)
const mockData = ref(false)

const page = usePage()
const flashSuccess = computed(() => (page.props.flash as { success?: string })?.success)

const statusColor = computed(() => {
  switch (props.health?.status) {
    case 'critical': return 'error'
    case 'warning': return 'warning'
    default: return 'success'
  }
})

const statusLabel = computed(() => {
  switch (props.health?.status) {
    case 'critical': return 'حرج'
    case 'warning': return 'تحذير'
    default: return 'سليم'
  }
})

function severityColor(s: string) {
  switch (s) {
    case 'critical': return 'error'
    case 'warning': return 'warning'
    default: return 'info'
  }
}

const categoryLabel: Record<string, string> = {
  error_detection: 'اكتشاف أخطاء',
  security: 'أمان',
  accounting: 'محاسبة',
  performance: 'أداء',
}

// استخدام مسار نسبي دائماً لتجنب CORS (localhost ↔ 127.0.0.1)
function runNow() {
  router.post('/autonomous-system/run', {
    run_tests: runTests.value,
    mock_data: mockData.value,
  }, { preserveScroll: true })
}

function resolveAlert(id: number) {
  router.post(`/autonomous-system/alerts/${id}/resolve`, {}, { preserveScroll: true })
}
</script>

<template>
  <Head title="المنصة المستقلة — مراقبة ذاتية واختبار وإصلاح" />
  <VRow>
    <VCol cols="12">
      <VCard>
        <VCardTitle class="d-flex align-center flex-wrap gap-2">
          <VIcon icon="tabler-robot" size="28" class="me-2" />
          <span>المنصة المستقلة (مراقبة وإصلاح ذاتي)</span>
          <VSpacer />
          <div class="d-flex flex-wrap gap-1 align-center">
            <VChip size="small" variant="tonal" href="/ai-erp-brain">
              الذكاء العام
            </VChip>
            <VChip size="small" variant="flat" color="primary">
              المنصة المستقلة
            </VChip>
            <VChip size="small" variant="tonal" href="/finance/ai-cfo">
              الذكاء المالي
            </VChip>
          </div>
          <VBtn
            color="primary"
            variant="tonal"
            @click="runNow"
          >
            تشغيل الدورة الكاملة الآن
          </VBtn>
        </VCardTitle>
        <VCardText>
          <VAlert v-if="flashSuccess" type="success" variant="tonal" class="mb-4" closable>
            {{ flashSuccess }}
          </VAlert>
          <div class="d-flex flex-wrap gap-3 align-center mb-4">
            <VCheckbox v-model="runTests" label="تشغيل اختبارات دخول (Smoke tests)" hide-details density="compact" />
            <VCheckbox v-model="mockData" label="توليد بيانات وهمية (غير الإنتاج فقط)" hide-details density="compact" />
          </div>
          <p class="text-body-2 text-medium-emphasis mb-4">
            مراقبة ذاتية، اختبار تلقائي، اكتشاف أخطاء، إصلاح آمن، وتحسين أداء. يعمل الوكيل بشكل دوري أو يدوياً من هنا.
          </p>

          <!-- Health summary -->
          <VRow class="mb-4">
            <VCol cols="12" sm="6" md="3">
              <VCard variant="tonal" :color="statusColor">
                <VCardText>
                  <div class="text-h6">
                    {{ statusLabel }}
                  </div>
                  <div class="text-caption">
                    حالة النظام
                  </div>
                </VCardText>
              </VCard>
            </VCol>
            <VCol cols="12" sm="6" md="3">
              <VCard variant="tonal" :color="health?.database_ok ? 'success' : 'error'">
                <VCardText>
                  <div class="text-h6">
                    {{ health?.database_ok ? 'متصل' : 'غير متصل' }}
                  </div>
                  <div class="text-caption">
                    قاعدة البيانات
                  </div>
                </VCardText>
              </VCard>
            </VCol>
            <VCol cols="12" sm="6" md="3">
              <VCard variant="tonal" color="secondary">
                <VCardText>
                  <div class="text-h6">
                    {{ health?.open_alerts ?? 0 }}
                  </div>
                  <div class="text-caption">
                    تنبيهات مفتوحة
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
                    {{ lastRunAt ? new Date(lastRunAt).toLocaleString('ar') : '—' }}
                  </div>
                </VCardText>
              </VCard>
            </VCol>
          </VRow>

          <!-- Alerts -->
          <VCard variant="outlined" class="mb-4">
            <VCardTitle class="text-body-1">
              التنبيهات المفتوحة
            </VCardTitle>
            <VCardText>
              <div v-if="alerts?.length" class="d-flex flex-column gap-2">
                <VAlert
                  v-for="a in alerts"
                  :key="a.id"
                  :type="severityColor(a.severity)"
                  variant="tonal"
                  density="compact"
                  class="text-start"
                >
                  <div class="d-flex align-center justify-space-between flex-wrap gap-2">
                    <div>
                      <strong>{{ categoryLabel[a.category] || a.category }}</strong> — {{ a.title }}
                      <div v-if="a.description" class="text-caption mt-1">
                        {{ a.description }}
                      </div>
                    </div>
                    <VBtn
                      size="x-small"
                      variant="flat"
                      @click="resolveAlert(a.id)"
                    >
                      حل التنبيه
                    </VBtn>
                  </div>
                </VAlert>
              </div>
              <DsEmptyState
                v-else
                compact
                title="لا توجد تنبيهات مفتوحة"
                description="عند ظهور تنبيهات من النظام المستقل ستُعرض هنا مع إمكانية حلّها."
                icon="tabler-bell-off"
              />
            </VCardText>
          </VCard>

          <!-- Insights -->
          <VCard variant="outlined" class="mb-4">
            <VCardTitle class="text-body-1">
              التوصيات والرؤى
            </VCardTitle>
            <VCardText>
              <div v-if="insights?.length" class="d-flex flex-column gap-2">
                <VAlert
                  v-for="i in insights"
                  :key="i.id"
                  type="info"
                  variant="tonal"
                  density="compact"
                  class="text-start"
                >
                  <strong>{{ i.title }}</strong>
                  <div v-if="i.summary" class="text-caption mt-1">
                    {{ i.summary }}
                  </div>
                  <div class="text-caption text-medium-emphasis mt-1">
                    {{ new Date(i.generated_at).toLocaleString('ar') }}
                  </div>
                </VAlert>
              </div>
              <DsEmptyState
                v-else
                compact
                title="لا توجد رؤى حديثة"
                description="شغّل الدورة الكاملة للنظام المستقل لتوليد التوصيات والرؤى تلقائياً."
                icon="tabler-bulb"
              />
            </VCardText>
          </VCard>

          <!-- Recent metrics -->
          <VCard v-if="recentMetrics?.length" variant="outlined" class="mb-4">
            <VCardTitle class="text-body-1">
              أحدث المقاييس
            </VCardTitle>
            <VCardText>
              <div class="d-flex flex-wrap gap-2">
                <VChip
                  v-for="(m, i) in recentMetrics"
                  :key="i"
                  size="small"
                  variant="tonal"
                  color="primary"
                >
                  {{ m.category }}: {{ m.name }} = {{ typeof m.value === 'number' && m.value > 1000 ? `${(m.value / 1024).toFixed(1)} KB` : m.value }}
                </VChip>
              </div>
            </VCardText>
          </VCard>

          <!-- Repair logs -->
          <VCard variant="outlined">
            <VCardTitle class="text-body-1">
              سجل الإصلاحات التلقائية
            </VCardTitle>
            <VCardText>
              <div v-if="repairLogs?.length" class="d-flex flex-column gap-2">
                <div
                  v-for="r in repairLogs"
                  :key="r.id"
                  class="d-flex align-center gap-2 py-2 border-b"
                >
                  <VChip :color="r.success ? 'success' : 'error'" size="x-small">
                    {{ r.success ? 'نجح' : 'فشل' }}
                  </VChip>
                  <span class="text-body-2">{{ r.target_type }} — {{ r.description || '—' }}</span>
                  <span class="text-caption text-medium-emphasis">{{ new Date(r.created_at).toLocaleString('ar') }}</span>
                </div>
              </div>
              <DsEmptyState
                v-else
                compact
                title="لا توجد إصلاحات مسجّلة"
                description="يُسجّل هنا نتيجة محاولات الإصلاح التلقائي عند تشغيلها."
                icon="tabler-tool"
              />
            </VCardText>
          </VCard>
        </VCardText>
      </VCard>
    </VCol>
  </VRow>
</template>
