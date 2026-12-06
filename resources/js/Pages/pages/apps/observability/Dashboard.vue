<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import { ref, watch, computed } from 'vue'
import axios from 'axios'
import { formatDateTime } from '@/utils/date'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = withDefaults(
  defineProps<{
    unresolved_errors_count: number
    unacknowledged_alerts_count: number
    recent_errors: Array<{
      id: number
      error_type: string
      severity: string
      message: string
      route: string | null
      user_name?: string | null
      created_at: string
    }>
    recent_alerts: Array<{
      id: number
      type: string
      severity: string
      title: string
      message: string | null
      created_at: string
    }>
    recent_activity?: Array<{
      id: number
      action: string
      model_type: string
      description: string | null
      user_name: string | null
      created_at: string
    }>
    metrics: {
      memory_bytes: number
      memory_peak_bytes: number
    }
    request_metrics?: {
      requests: Record<string, { count: number; avg_ms: number; max_ms: number }>
      memory: number
      memory_peak: number
      window_minutes: number
    }
  }>(),
  { recent_activity: () => [], request_metrics: () => ({ requests: {}, memory: 0, memory_peak: 0, window_minutes: 5 }) },
)

const unresolved_errors_count = ref(props.unresolved_errors_count)
const unacknowledged_alerts_count = ref(props.unacknowledged_alerts_count)
const recent_errors = ref([...props.recent_errors])
const recent_alerts = ref([...props.recent_alerts])
const recent_activity = ref(props.recent_activity ? [...props.recent_activity] : [])
const metrics = ref({ ...props.metrics })
const request_metrics = ref({ ...props.request_metrics })
const refreshing = ref(false)
const refreshError = ref<string | null>(null)

const topRoutes = computed(() => {
  const entries = Object.entries(request_metrics.value?.requests ?? {})
  return entries
    .sort((a, b) => b[1].count - a[1].count)
    .slice(0, 10)
    .map(([key, stats]) => ({ key, ...stats }))
})

function applyServerProps() {
  unresolved_errors_count.value = props.unresolved_errors_count
  unacknowledged_alerts_count.value = props.unacknowledged_alerts_count
  recent_errors.value = [...props.recent_errors]
  recent_alerts.value = [...props.recent_alerts]
  recent_activity.value = props.recent_activity ? [...props.recent_activity] : []
  metrics.value = { ...props.metrics }
  if (props.request_metrics)
    request_metrics.value = { ...props.request_metrics }
}

watch(
  () => [
    props.unresolved_errors_count,
    props.unacknowledged_alerts_count,
    props.recent_errors,
    props.recent_alerts,
    props.recent_activity,
    props.metrics,
  ],
  () => applyServerProps(),
  { deep: true },
)

async function refreshData() {
  refreshing.value = true
  refreshError.value = null
  try {
    const { data } = await axios.get('/observability/api/dashboard', {
      headers: {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
    })
    unresolved_errors_count.value = data.unresolved_errors_count ?? 0
    unacknowledged_alerts_count.value = data.unacknowledged_alerts_count ?? 0
    recent_errors.value = data.recent_errors ?? []
    recent_alerts.value = data.recent_alerts ?? []
    recent_activity.value = data.recent_activity ?? []
    if (data.metrics)
      metrics.value = data.metrics
    if (data.request_metrics)
      request_metrics.value = data.request_metrics
  }
  catch (e: unknown) {
    let msg = 'تعذّر تحديث البيانات. تحقق من الاتصال أو أعد تحميل الصفحة.'
    if (axios.isAxiosError(e) && (e.response?.status === 401 || e.response?.status === 403))
      msg = 'لا تملك صلاحية التحديث أو انتهت الجلسة. سجّل الدخول مجدداً إن لزم.'
    refreshError.value = msg
  }
  finally {
    refreshing.value = false
  }
}
</script>

<template>
  <Head title="مراقبة النظام — Observability" />
  <div class="observability-dashboard pa-3 pa-sm-4 pa-md-6">
    <VCard class="obs-main-card" rounded="lg" elevation="1">
      <div class="obs-card-head pa-4 pa-sm-5">
        <div class="d-flex flex-column flex-lg-row align-stretch align-lg-start gap-4 w-100">
          <div class="d-flex gap-3 min-w-0 flex-grow-1">
            <VAvatar color="primary" variant="tonal" size="48" rounded="lg" class="flex-shrink-0">
              <VIcon icon="tabler-chart-dots" size="28" />
            </VAvatar>
            <div class="min-w-0">
              <h2 class="text-h6 text-sm-h5 font-weight-bold text-high-emphasis mb-1">
                لوحة المراقبة
              </h2>
              <p class="text-body-2 text-medium-emphasis mb-0 text-wrap">
                أخطاء مركزية، تنبيهات، وذاكرة العملية — التحميل الأول من الخادم؛ زر التحديث يستدعي
                <code class="text-caption">/observability/api/dashboard</code>
              </p>
            </div>
          </div>
          <div class="obs-toolbar-actions flex-shrink-0">
            <VBtn
              variant="tonal"
              color="primary"
              href="/observability/errors"
              prepend-icon="tabler-alert-triangle"
              class="obs-toolbar-btn text-none"
            >
              سجل الأخطاء
            </VBtn>
            <VBtn
              variant="tonal"
              color="warning"
              href="/observability/alerts"
              prepend-icon="tabler-bell"
              class="obs-toolbar-btn text-none"
            >
              التنبيهات
            </VBtn>
            <VBtn
              variant="elevated"
              color="primary"
              icon="tabler-refresh"
              class="obs-refresh-fab"
              :loading="refreshing"
              title="تحديث من الخادم"
              aria-label="تحديث البيانات"
              @click="refreshData"
            />
          </div>
        </div>
      </div>

      <VDivider />

      <VCardText class="pa-4 pa-sm-5">
        <VAlert
          v-if="refreshError"
          type="warning"
          variant="tonal"
          class="mb-4"
          closable
          @click:close="refreshError = null"
        >
          {{ refreshError }}
        </VAlert>

        <VRow dense class="obs-stat-row">
          <VCol cols="6" sm="6" md="3">
            <VCard variant="tonal" color="error" class="obs-stat-tile h-100" rounded="lg">
              <VCardText class="pa-3 pa-sm-4">
                <div class="text-h5 text-sm-h4 font-weight-bold mb-1">
                  {{ unresolved_errors_count }}
                </div>
                <div class="text-caption text-medium-emphasis">
                  أخطاء غير محلولة (7 أيام)
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol cols="6" sm="6" md="3">
            <VCard variant="tonal" color="warning" class="obs-stat-tile h-100" rounded="lg">
              <VCardText class="pa-3 pa-sm-4">
                <div class="text-h5 text-sm-h4 font-weight-bold mb-1">
                  {{ unacknowledged_alerts_count }}
                </div>
                <div class="text-caption text-medium-emphasis">
                  تنبيهات غير مقروءة
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol cols="6" sm="6" md="3">
            <VCard variant="tonal" color="info" class="obs-stat-tile h-100" rounded="lg">
              <VCardText class="pa-3 pa-sm-4">
                <div class="text-h5 text-sm-h4 font-weight-bold mb-1">
                  {{ (metrics.memory_bytes / 1024 / 1024).toFixed(1) }} MB
                </div>
                <div class="text-caption text-medium-emphasis">
                  ذاكرة الطلب الحالية
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol cols="6" sm="6" md="3">
            <VCard variant="tonal" color="success" class="obs-stat-tile h-100" rounded="lg">
              <VCardText class="pa-3 pa-sm-4">
                <div class="text-h5 text-sm-h4 font-weight-bold mb-1">
                  {{ (metrics.memory_peak_bytes / 1024 / 1024).toFixed(1) }} MB
                </div>
                <div class="text-caption text-medium-emphasis">
                  ذروة الذاكرة
                </div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>

        <VRow class="mt-4 mt-sm-6 obs-panels-row" dense>
          <VCol cols="12" lg="6">
            <VCard
              class="obs-panel-card"
              variant="flat"
              rounded="xl"
            >
              <VCardItem class="obs-panel-head pb-2">
                <template #prepend>
                  <VAvatar color="error" variant="tonal" size="40" rounded="lg">
                    <VIcon icon="tabler-alert-circle" size="22" />
                  </VAvatar>
                </template>
                <VCardTitle class="text-subtitle-1 text-sm-h6 ps-2">
                  أحدث الأخطاء
                </VCardTitle>
              </VCardItem>
              <VCardText class="obs-panel-body pt-0">
                <template v-if="recent_errors?.length">
                  <div class="obs-table-wrap">
                    <VTable density="comfortable" class="obs-table obs-table--errors">
                      <thead>
                        <tr>
                          <th class="obs-col-sev text-no-wrap">
                            الخطورة
                          </th>
                          <th class="obs-col-msg">
                            الرسالة
                          </th>
                          <th class="text-no-wrap d-none d-sm-table-cell obs-col-user">
                            المستخدم
                          </th>
                          <th class="text-no-wrap obs-col-time">
                            الوقت
                          </th>
                          <th class="text-center text-no-wrap obs-col-action" />
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-for="e in recent_errors" :key="e.id">
                          <td>
                            <VChip
                              size="x-small"
                              :color="e.severity === 'critical' ? 'error' : 'warning'"
                            >
                              {{ e.severity }}
                            </VChip>
                          </td>
                          <td class="obs-cell-msg">
                            <span class="obs-msg-clip">{{ e.message }}</span>
                          </td>
                          <td class="d-none d-sm-table-cell text-caption">
                            {{ e.user_name ?? '—' }}
                          </td>
                          <td class="text-caption text-no-wrap">
                            {{ formatDateTime(e.created_at) }}
                          </td>
                          <td class="text-center">
                            <VBtn
                              size="small"
                              variant="text"
                              color="primary"
                              class="text-none"
                              :href="`/observability/errors/${e.id}`"
                            >
                              عرض
                            </VBtn>
                          </td>
                        </tr>
                      </tbody>
                    </VTable>
                  </div>
                </template>
                <div v-else class="obs-empty-in-panel">
                  <DsEmptyState
                    compact
                    title="لا أخطاء حديثة في المعاينة"
                    description="لم تُعرض أخطاء في هذه القائمة — استخدم «تحديث» أعلاه أو انتقل إلى صفحة الأخطاء للبحث الكامل."
                    icon="tabler-alert-triangle"
                  />
                </div>
              </VCardText>
            </VCard>
          </VCol>
          <VCol cols="12" lg="6">
            <VCard
              class="obs-panel-card"
              variant="flat"
              rounded="xl"
            >
              <VCardItem class="obs-panel-head pb-2">
                <template #prepend>
                  <VAvatar color="warning" variant="tonal" size="40" rounded="lg">
                    <VIcon icon="tabler-bell-ringing" size="22" />
                  </VAvatar>
                </template>
                <VCardTitle class="text-subtitle-1 text-sm-h6 ps-2">
                  أحدث التنبيهات
                </VCardTitle>
              </VCardItem>
              <VCardText class="obs-panel-body pt-0">
                <template v-if="recent_alerts?.length">
                  <div class="obs-table-wrap">
                    <VTable density="comfortable" class="obs-table obs-table--alerts">
                      <thead>
                        <tr>
                          <th class="obs-col-sev text-no-wrap">
                            الخطورة
                          </th>
                          <th class="obs-col-msg">
                            العنوان
                          </th>
                          <th class="text-no-wrap obs-col-time">
                            الوقت
                          </th>
                          <th class="text-center text-no-wrap obs-col-action" />
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-for="a in recent_alerts" :key="a.id">
                          <td>
                            <VChip
                              size="x-small"
                              :color="a.severity === 'critical' ? 'error' : a.severity === 'warning' ? 'warning' : 'info'"
                            >
                              {{ a.severity }}
                            </VChip>
                          </td>
                          <td class="obs-cell-msg">
                            <span class="obs-msg-clip">{{ a.title }}</span>
                          </td>
                          <td class="text-caption text-no-wrap">
                            {{ formatDateTime(a.created_at) }}
                          </td>
                          <td class="text-center">
                            <VBtn
                              size="small"
                              variant="text"
                              color="primary"
                              href="/observability/alerts"
                              class="text-none"
                            >
                              القائمة
                            </VBtn>
                          </td>
                        </tr>
                      </tbody>
                    </VTable>
                  </div>
                </template>
                <div v-else class="obs-empty-in-panel">
                  <DsEmptyState
                    compact
                    title="لا تنبيهات حديثة"
                    description="لا تنبيهات في هذه المعاينة — راجع صفحة التنبيهات للقائمة الكاملة."
                    icon="tabler-bell"
                  />
                </div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>

        <VRow v-if="topRoutes.length" class="mt-4 mt-sm-6" dense>
          <VCol cols="12">
            <VCard class="obs-panel-card" variant="flat" rounded="xl">
              <VCardItem class="obs-panel-head pb-2">
                <template #prepend>
                  <VAvatar color="info" variant="tonal" size="40" rounded="lg">
                    <VIcon icon="tabler-route" size="22" />
                  </VAvatar>
                </template>
                <VCardTitle class="text-subtitle-1 text-sm-h6 ps-2">
                  أكثر المسارات نشاطاً
                  <span class="text-caption text-medium-emphasis ms-2">(آخر {{ request_metrics?.window_minutes ?? 5 }} دقائق)</span>
                </VCardTitle>
              </VCardItem>
              <VCardText class="obs-panel-body pt-0">
                <div class="obs-table-wrap">
                  <VTable density="comfortable" class="obs-table obs-table--routes">
                    <thead>
                      <tr>
                        <th class="obs-col-route">
                          المسار
                        </th>
                        <th class="text-end obs-col-num">
                          طلبات
                        </th>
                        <th class="text-end obs-col-num">
                          متوسط (ms)
                        </th>
                        <th class="text-end obs-col-num">
                          أعلى (ms)
                        </th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="r in topRoutes" :key="r.key">
                        <td class="obs-cell-msg">
                          <span class="obs-msg-clip text-caption font-weight-medium">{{ r.key }}</span>
                        </td>
                        <td class="text-end text-caption">
                          {{ r.count }}
                        </td>
                        <td class="text-end text-caption">
                          <span :class="r.avg_ms >= 2000 ? 'text-warning' : ''">{{ r.avg_ms }}</span>
                        </td>
                        <td class="text-end text-caption">
                          <span :class="r.max_ms >= 5000 ? 'text-error font-weight-bold' : r.max_ms >= 2000 ? 'text-warning' : ''">{{ r.max_ms }}</span>
                        </td>
                      </tr>
                    </tbody>
                  </VTable>
                </div>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>

        <VRow v-if="recent_activity?.length" class="mt-4 mt-sm-6" dense>
          <VCol cols="12">
            <VCard class="obs-panel-card" variant="flat" rounded="xl">
              <VCardItem class="obs-panel-head pb-2">
                <template #prepend>
                  <VAvatar color="primary" variant="tonal" size="40" rounded="lg">
                    <VIcon icon="tabler-history" size="22" />
                  </VAvatar>
                </template>
                <VCardTitle class="text-subtitle-1 text-sm-h6 ps-2">
                  آخر النشاط (سجل التدقيق)
                </VCardTitle>
              </VCardItem>
              <VCardText class="obs-panel-body pt-0">
                <div class="obs-table-wrap">
                  <VTable density="comfortable" class="obs-table obs-table--activity">
                    <thead>
                      <tr>
                        <th class="obs-col-action-name">
                          الإجراء
                        </th>
                        <th class="d-none d-sm-table-cell obs-col-type">
                          النوع
                        </th>
                        <th class="obs-col-msg">
                          الوصف
                        </th>
                        <th class="d-none d-md-table-cell obs-col-user">
                          المستخدم
                        </th>
                        <th class="text-no-wrap obs-col-time">
                          الوقت
                        </th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="a in recent_activity" :key="a.id">
                        <td class="text-caption font-weight-medium">
                          {{ a.action }}
                        </td>
                        <td class="d-none d-sm-table-cell text-caption">
                          {{ a.model_type }}
                        </td>
                        <td class="obs-cell-msg">
                          <span class="obs-msg-clip">{{ a.description ?? '—' }}</span>
                        </td>
                        <td class="d-none d-md-table-cell text-caption">
                          {{ a.user_name ?? '—' }}
                        </td>
                        <td class="text-caption text-no-wrap">
                          {{ formatDateTime(a.created_at) }}
                        </td>
                      </tr>
                    </tbody>
                  </VTable>
                </div>
                <VBtn variant="tonal" color="primary" href="/audit-logs" class="mt-4 text-none">
                  سجل التدقيق الكامل
                </VBtn>
              </VCardText>
            </VCard>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped lang="scss">
.observability-dashboard {
  inline-size: 100%;
}

.obs-main-card {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.obs-toolbar-actions {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  width: 100%;

  @media (min-width: 1280px) {
    flex-direction: row;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    width: auto;
    max-width: min(100%, 520px);
  }
}

.obs-toolbar-btn {
  min-height: 44px;

  @media (min-width: 960px) {
    min-height: 40px;
  }
}

.obs-refresh-fab {
  align-self: stretch;

  @media (min-width: 960px) {
    align-self: center;
  }
}

/* Panels: بدون overflow-x افتراضي — يمنع شريطين تمرير (الصفحة + الحاوية) */
.obs-panels-row {
  min-width: 0;
}

.obs-panel-card {
  border: 1px solid rgba(var(--v-border-color), 0.14);
  background: rgba(var(--v-theme-surface), 1);
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
  min-width: 0;
}

.obs-panel-head :deep(.v-card-item__prepend) {
  align-self: flex-start;
}

.obs-panel-body {
  min-width: 0;
}

.obs-empty-in-panel {
  padding-block: 0.5rem 1rem;
  padding-inline: 0.25rem;
}

.obs-table-wrap {
  width: 100%;
  min-width: 0;
  overflow-x: visible;
}

/* على الشاشات الضيقة جداً فقط: تمرير أفقي عند الحاجة */
@media (max-width: 599px) {
  .obs-table-wrap {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    /* يمنع ظهور شريط أفقي فارغ عندما المحتوى يتسع */
    scrollbar-gutter: auto;
  }
}

.obs-table {
  width: 100%;
  table-layout: fixed;

  th,
  td {
    vertical-align: middle;
  }
}

/* أعمدة نسبية — الجدول يملأ العرض بدون min-width إجباري */
.obs-table--errors {
  .obs-col-sev {
    width: 11%;
  }

  .obs-col-msg {
    width: auto;
  }

  .obs-col-user {
    width: 14%;
  }

  .obs-col-time {
    width: 22%;
  }

  .obs-col-action {
    width: 4.5rem;
  }
}

.obs-table--alerts {
  .obs-col-sev {
    width: 12%;
  }

  .obs-col-msg {
    width: auto;
  }

  .obs-col-time {
    width: 24%;
  }

  .obs-col-action {
    width: 4.5rem;
  }
}

.obs-table--activity {
  .obs-col-action-name {
    width: 14%;
  }

  .obs-col-type {
    width: 12%;
  }

  .obs-col-msg {
    width: auto;
  }

  .obs-col-user {
    width: 14%;
  }

  .obs-col-time {
    width: 22%;
  }
}

.obs-table--routes {
  .obs-col-route {
    width: auto;
  }

  .obs-col-num {
    width: 7rem;
  }
}

.obs-cell-msg {
  max-width: 0;
}

.obs-msg-clip {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  word-break: break-word;
  line-height: 1.35;
}

.obs-stat-tile {
  transition:
    transform 0.15s ease,
    box-shadow 0.15s ease;
  box-shadow: 0 1px 0 rgba(0, 0, 0, 0.03);

  &:active {
    transform: scale(0.98);
  }
}
</style>
