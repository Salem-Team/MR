<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { useDisplay } from 'vuetify'
import { useDialog } from '@/composables/useDialog'
import { visitNotificationActionUrl } from '@/utils/notificationNavigation'
import { jsonInertiaFetchHeaders } from '@/utils/xsrfHeaders'

export interface NotificationItem {
  id: string
  type: 'success' | 'info' | 'warning' | 'error' | 'activity' | 'system' | 'security'
  title: string
  message: string
  action_url?: string | null
  action_label?: string | null
  read: boolean
  created_at: string
  time_ago: string
  priority?: 'low' | 'normal' | 'high' | 'critical'
  icon?: string | null
  meta?: Record<string, unknown> | null
}

const props = defineProps<{
  items: NotificationItem[]
  unreadCount: number
  pagination: {
    current_page: number
    last_page: number
    per_page: number
    total: number
  }
}>()

const { showConfirmDelete, showAlert } = useDialog()
const { smAndDown } = useDisplay()

const paginationTotalVisible = computed(() => (smAndDown.value ? 5 : 9))

const typeConfig: Record<string, { icon: string; color: string; label: string }> = {
  success: { icon: 'tabler-circle-check', color: 'success', label: 'نجاح' },
  info: { icon: 'tabler-info-circle', color: 'info', label: 'معلومات' },
  warning: { icon: 'tabler-alert-triangle', color: 'warning', label: 'تحذير' },
  error: { icon: 'tabler-alert-circle', color: 'error', label: 'خطأ' },
  activity: { icon: 'tabler-activity', color: 'primary', label: 'نشاط' },
  system: { icon: 'tabler-device-desktop', color: 'info', label: 'نظام' },
  security: { icon: 'tabler-shield-exclamation', color: 'error', label: 'أمان' },
}

function getTypeConfig(item: NotificationItem) {
  const config = typeConfig[item.type] ?? typeConfig.activity
  const icon = item.icon && typeof item.icon === 'string' ? item.icon : config.icon
  return { ...config, icon }
}

const priorityLabel: Record<string, string> = {
  low: 'منخفض',
  normal: 'عادي',
  high: 'مرتفع',
  critical: 'حرج',
}

function formatShortDate(iso: string | null | undefined): string {
  if (!iso)
    return ''
  try {
    const d = new Date(iso)
    if (Number.isNaN(d.getTime()))
      return ''
    return new Intl.DateTimeFormat('ar-SA-u-ca-gregory', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    }).format(d)
  }
  catch {
    return ''
  }
}

function itemHasAction(item: NotificationItem): boolean {
  return typeof item.action_url === 'string' && item.action_url.trim() !== ''
}

const markAllLoading = ref(false)
const filterType = ref('')
const filterDateFrom = ref('')
const filterDateTo = ref('')

async function markAllAsRead() {
  try {
    markAllLoading.value = true
    const res = await fetch('/notifications/read-all', {
      method: 'POST',
      headers: jsonInertiaFetchHeaders(),
      credentials: 'same-origin',
      body: JSON.stringify({}),
    })
    if (res.ok)
      router.reload({ only: ['items', 'unreadCount', 'pagination', 'notifications'] })

    else
      showAlert(res.status === 429 ? 'طلبات كثيرة. انتظر قليلاً ثم أعد المحاولة.' : 'تعذر تحديد الكل كمقروء. حاول مرة أخرى.', 'error')
  }
  catch {
    showAlert('تعذر تحديد الكل كمقروء. تحقق من الاتصال.', 'error')
  }
  finally {
    markAllLoading.value = false
  }
}

function goTo(item: NotificationItem) {
  if (item.action_url)
    visitNotificationActionUrl(item.action_url, item.meta)
}

function onRowActivate(item: NotificationItem) {
  if (itemHasAction(item))
    goTo(item)
}

function applyFilters() {
  const q: Record<string, string | number> = { per_page: pagination.value.per_page }
  if (filterType.value)
    q.type = filterType.value
  if (filterDateFrom.value)
    q.date_from = filterDateFrom.value
  if (filterDateTo.value)
    q.date_to = filterDateTo.value
  router.get('/notifications/history', q, { preserveState: true })
}

function clearFilters() {
  filterType.value = ''
  filterDateFrom.value = ''
  filterDateTo.value = ''
  router.get('/notifications/history', { per_page: pagination.value.per_page }, { preserveState: true })
}

async function deleteNotification(id: string, e: Event) {
  e.stopPropagation()
  const confirmed = await showConfirmDelete('هل أنت متأكد من حذف هذا الإشعار؟ لا يمكن التراجع عن هذا الإجراء.')
  if (!confirmed)
    return
  try {
    const res = await fetch(`/notifications/${id}`, {
      method: 'DELETE',
      headers: jsonInertiaFetchHeaders(),
      credentials: 'same-origin',
    })
    if (res.ok) {
      router.reload({ only: ['items', 'unreadCount', 'pagination', 'notifications'] })
    }
    else {
      showAlert(
        res.status === 429
          ? 'طلبات كثيرة. انتظر قليلاً ثم أعد المحاولة.'
          : res.status === 422
            ? 'معرّف الإشعار غير صالح.'
            : 'تعذر حذف الإشعار. حاول مرة أخرى.',
        'error',
      )
    }
  }
  catch {
    showAlert('تعذر حذف الإشعار. تحقق من الاتصال.', 'error')
  }
}

const hasUnread = computed(() => (props.unreadCount ?? 0) > 0)
const empty = computed(() => !props.items?.length)
const pagination = computed(() => props.pagination ?? { current_page: 1, last_page: 1, per_page: 20, total: 0 })

const hasActiveFilters = computed(
  () => !!(filterType.value || filterDateFrom.value || filterDateTo.value),
)

const totalLabel = computed(() => {
  const t = pagination.value.total ?? 0
  if (t === 0)
    return 'لا إشعارات'
  if (t === 1)
    return 'إشعار واحد'
  if (t === 2)
    return 'إشعاران'
  if (t >= 3 && t <= 10)
    return `${t} إشعارات`
  return `${t} إشعار`
})

const pageSubtitle = computed(() => {
  const parts = [totalLabel.value]
  if (hasUnread.value)
    parts.push(`${props.unreadCount} غير مقروء`)
  return parts.join(' · ')
})

function loadPage(page: number) {
  const q: Record<string, string | number> = { page, per_page: pagination.value.per_page }
  if (filterType.value)
    q.type = filterType.value
  if (filterDateFrom.value)
    q.date_from = filterDateFrom.value
  if (filterDateTo.value)
    q.date_to = filterDateTo.value
  router.get('/notifications/history', q, { preserveState: true })
}

const typeOptions = [
  { value: '', title: 'كل الأنواع' },
  { value: 'success', title: 'نجاح' },
  { value: 'info', title: 'معلومات' },
  { value: 'warning', title: 'تحذير' },
  { value: 'error', title: 'خطأ' },
  { value: 'activity', title: 'نشاط' },
  { value: 'system', title: 'نظام' },
  { value: 'security', title: 'أمان' },
]

onMounted(() => {
  const url = typeof window !== 'undefined' ? new URL(window.location.href) : null
  if (url?.searchParams) {
    if (url.searchParams.get('type'))
      filterType.value = url.searchParams.get('type')!
    if (url.searchParams.get('date_from'))
      filterDateFrom.value = url.searchParams.get('date_from')!
    if (url.searchParams.get('date_to'))
      filterDateTo.value = url.searchParams.get('date_to')!
  }
})
</script>

<template>
  <div class="inertia-hr-page">
    <Head title="سجل الإشعارات" />

    <div class="enterprise-dashboard notifications-dashboard" dir="rtl">
      <AppPageHeader
        variant="gradient"
        title="سجل الإشعارات"
        :subtitle="pageSubtitle"
        icon="tabler-bell"
      >
        <template #actions>
          <div class="d-flex flex-wrap gap-2 justify-end">
            <VBtn
              v-if="hasUnread"
              variant="flat"
              class="notifications-header-btn"
              :loading="markAllLoading"
              prepend-icon="tabler-checks"
              @click="markAllAsRead"
            >
              تحديد الكل كمقروء
            </VBtn>
          </div>
        </template>
      </AppPageHeader>

      <VCard class="notifications-shell glass-morph" elevation="0" rounded="lg">
        <VCardText class="notifications-filters pa-4 pa-md-5 pb-2">
          <div class="d-flex align-center justify-space-between flex-wrap gap-2 mb-4">
            <div class="d-flex align-center gap-2">
              <VIcon icon="tabler-filter" size="20" class="text-medium-emphasis" />
              <span class="text-subtitle-1 font-weight-bold">تصفية النتائج</span>
            </div>
            <VBtn
              v-if="hasActiveFilters"
              variant="tonal"
              color="secondary"
              size="small"
              class="text-none"
              prepend-icon="tabler-filter-off"
              @click="clearFilters"
            >
              إعادة التعيين
            </VBtn>
          </div>
          <VRow dense class="notifications-filter-grid">
            <VCol cols="12" sm="6" lg="4">
              <VSelect
                v-model="filterType"
                :items="typeOptions"
                item-title="title"
                item-value="value"
                density="comfortable"
                variant="outlined"
                label="نوع الإشعار"
                hide-details="auto"
                class="w-100"
              />
            </VCol>
            <VCol cols="12" sm="6" lg="3">
              <AppDateTimePicker
                v-model="filterDateFrom"
                density="comfortable"
                variant="outlined"
                label="من تاريخ"
                hide-details="auto"
                class="w-100"
              />
            </VCol>
            <VCol cols="12" sm="6" lg="3">
              <AppDateTimePicker
                v-model="filterDateTo"
                density="comfortable"
                variant="outlined"
                label="إلى تاريخ"
                hide-details="auto"
                class="w-100"
              />
            </VCol>
            <VCol cols="12" sm="6" lg="2" class="d-flex align-stretch">
              <VBtn
                color="primary"
                variant="flat"
                block
                height="48"
                class="text-none align-self-stretch"
                prepend-icon="tabler-filter"
                @click="applyFilters"
              >
                تطبيق
              </VBtn>
            </VCol>
          </VRow>
        </VCardText>

        <VDivider class="opacity-25" />

        <div v-if="empty" class="notifications-empty-wrap pa-6 pa-sm-10">
          <DsEmptyState
            title="لا توجد إشعارات"
            description="ستظهر هنا التنبيهات والأنشطة المرتبطة بحسابك. جرّب تغيير التصفية أو العودة لاحقاً."
            icon="tabler-bell-off"
          />
        </div>

        <div v-else class="notifications-feed pa-4 pa-md-5 pt-4">
          <div
            v-for="item in items"
            :key="item.id"
            class="notification-row"
            :class="{
              'notification-row--unread': !item.read,
              'notification-row--critical': item.priority === 'critical',
              'notification-row--actionable': itemHasAction(item),
            }"
            role="button"
            :tabindex="itemHasAction(item) ? 0 : -1"
            @click="onRowActivate(item)"
            @keydown.enter.prevent="onRowActivate(item)"
            @keydown.space.prevent="onRowActivate(item)"
          >
            <div class="notification-row__main">
              <VAvatar
                :color="getTypeConfig(item).color"
                variant="tonal"
                size="46"
                rounded="lg"
                class="notification-row__avatar flex-shrink-0"
              >
                <VIcon :icon="getTypeConfig(item).icon" size="23" />
              </VAvatar>
              <div class="notification-row__body min-w-0">
                <div class="d-flex align-start flex-wrap gap-2 mb-1">
                  <span
                    v-if="!item.read"
                    class="notification-row__dot flex-shrink-0"
                    aria-hidden="true"
                  />
                  <span class="notification-row__title text-body-1 font-weight-semibold text-high-emphasis">
                    {{ item.title }}
                  </span>
                  <VChip size="x-small" variant="outlined" class="text-caption flex-shrink-0">
                    {{ getTypeConfig(item).label }}
                  </VChip>
                  <VChip
                    v-if="item.priority && item.priority !== 'normal'"
                    size="x-small"
                    :color="item.priority === 'critical' || item.priority === 'high' ? 'error' : 'default'"
                    variant="tonal"
                    class="flex-shrink-0"
                  >
                    {{ priorityLabel[item.priority] ?? item.priority }}
                  </VChip>
                </div>
                <p v-if="item.message" class="notification-row__message text-body-2 text-medium-emphasis mb-2 mb-sm-3">
                  {{ item.message }}
                </p>
                <div class="notification-row__meta d-flex flex-wrap align-center gap-2 gap-sm-3">
                  <span class="text-caption text-medium-emphasis">{{ item.time_ago }}</span>
                  <span v-if="formatShortDate(item.created_at)" class="text-caption text-disabled">· {{ formatShortDate(item.created_at) }}</span>
                  <VBtn
                    v-if="itemHasAction(item) && item.action_label"
                    size="small"
                    variant="tonal"
                    color="primary"
                    class="text-none notification-row__cta"
                    prepend-icon="tabler-arrow-left"
                    @click.stop="goTo(item)"
                  >
                    {{ item.action_label }}
                  </VBtn>
                  <VBtn
                    v-else-if="itemHasAction(item)"
                    size="small"
                    variant="tonal"
                    color="primary"
                    class="text-none notification-row__cta"
                    prepend-icon="tabler-arrow-left"
                    @click.stop="goTo(item)"
                  >
                    عرض التفاصيل
                  </VBtn>
                </div>
              </div>
            </div>
            <div class="notification-row__side d-flex flex-column align-end gap-1 flex-shrink-0">
              <VBtn
                icon
                variant="text"
                size="small"
                color="error"
                class="notification-delete-btn"
                aria-label="حذف الإشعار"
                @click="deleteNotification(item.id, $event)"
              >
                <VIcon icon="tabler-trash" size="20" />
              </VBtn>
            </div>
          </div>
        </div>

        <template v-if="!empty && pagination.last_page > 1">
          <VDivider class="opacity-25" />
          <VCardActions class="notifications-pagination justify-center pa-4 flex-wrap">
            <VPagination
              :model-value="pagination.current_page"
              :length="pagination.last_page"
              :total-visible="paginationTotalVisible"
              rounded="circle"
              @update:model-value="loadPage"
            />
            <div class="text-caption text-medium-emphasis text-center w-100 mt-1">
              الصفحة {{ pagination.current_page }} من {{ pagination.last_page }} — إجمالي {{ pagination.total }}
            </div>
          </VCardActions>
        </template>
      </VCard>
    </div>
  </div>
</template>

<style scoped lang="scss">
.notifications-dashboard {
  width: 100%;
  max-width: 100%;
  min-width: 0;
  box-sizing: border-box;
  padding-inline: clamp(0.75rem, 2.5vw, 1.5rem);
  padding-block: clamp(0.5rem, 1.5vw, 1.25rem);
}

.notifications-header-btn {
  font-weight: 600;
  background: rgba(255, 255, 255, 0.2) !important;
  color: #fff !important;
  border: 1px solid rgba(255, 255, 255, 0.35) !important;
  backdrop-filter: blur(6px);
}

.glass-morph {
  background: linear-gradient(
    145deg,
    rgba(var(--v-theme-surface), 0.94) 0%,
    rgba(var(--v-theme-surface), 0.82) 100%
  );
  backdrop-filter: blur(12px);
  border: 1px solid rgba(var(--v-border-color), 0.35) !important;
}

.v-theme--dark .glass-morph {
  background: linear-gradient(
    145deg,
    rgba(var(--v-theme-surface), 0.72) 0%,
    rgba(var(--v-theme-surface), 0.52) 100%
  );
}

.notifications-shell {
  overflow: hidden;
  width: 100%;
  max-width: 100%;
  min-width: 0;
}

.notifications-filter-grid :deep(.v-col) {
  min-width: 0;
}

.notifications-filters {
  background: rgba(var(--v-theme-on-surface), 0.02);
}

.notifications-empty-wrap {
  min-height: min(52vh, 420px);
  display: flex;
  align-items: center;
  justify-content: center;
}

.notifications-feed {
  display: flex;
  flex-direction: column;
  gap: 12px;
  width: 100%;
  max-width: 100%;
}

.notification-row {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  padding: 14px 16px;
  border-radius: 14px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgb(var(--v-theme-surface));
  transition:
    border-color 0.2s ease,
    box-shadow 0.2s ease,
    background-color 0.2s ease;
}

.notification-row--unread {
  background: rgba(var(--v-theme-primary), 0.07);
  border-color: rgba(var(--v-theme-primary), 0.22);
}

.notification-row--critical {
  border-inline-start: 4px solid rgb(var(--v-theme-error));
}

.notification-row--actionable {
  cursor: pointer;
}

.notification-row--actionable:hover {
  border-color: rgba(var(--v-theme-primary), 0.38);
  box-shadow: 0 4px 18px rgba(var(--v-shadow-key-umbra-color), 0.1);
}

.notification-row--actionable:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
}

.notification-row__main {
  display: flex;
  align-items: flex-start;
  gap: 14px;
  flex: 1;
  min-width: 0;
}

.notification-row__avatar {
  border: 1px solid rgba(var(--v-border-color), 0.2);
}

.notification-row__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: rgb(var(--v-theme-primary));
  margin-top: 0.45rem;
}

.notification-row__message {
  line-height: 1.55;
  display: -webkit-box;
  -webkit-line-clamp: 5;
  line-clamp: 5;
  -webkit-box-orient: vertical;
  overflow: hidden;
  word-break: break-word;
}

.notification-delete-btn {
  min-width: 44px;
  min-height: 44px;
}

.notifications-pagination :deep(.v-pagination) {
  flex-wrap: wrap;
  justify-content: center;
}

@media (max-width: 599px) {
  .notifications-header-btn {
    width: 100%;
  }
}
</style>
