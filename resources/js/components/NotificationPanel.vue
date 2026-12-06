<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { resumeNotificationAudio } from '@/utils/exportFeedbackSound'
import { playInAppNotificationSound } from '@/utils/inAppNotificationSound'
import { useDialog } from '@/composables/useDialog'
import { visitNotificationActionUrl } from '@/utils/notificationNavigation'
import {
  sanitizeBroadcastIcon,
  sanitizeBroadcastNotificationPriority,
  sanitizeBroadcastNotificationType,
  sanitizeNotificationActionUrl,
  sanitizeNotificationPlainText,
} from '@/utils/notificationSanitize'
import { isPersistedNotificationId } from '@/utils/notificationIds'
import { jsonInertiaFetchHeaders } from '@/utils/xsrfHeaders'
import { createProjectChatEcho } from '@/projectChatEcho'
import { useNetworkStore } from '@/offline/networkStore'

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

const page = usePage()
const networkStore = useNetworkStore()
const { showAlert } = useDialog()
/** بدون Reverb/WS: استطلاع احتياطي قريب من الحقيقي (15 ث) مع حماية debounce داخل fetch. */
const FALLBACK_POLL_MS = 15000

const showPanel = ref(false)
const notifications = ref<NotificationItem[]>([])
const unreadCount = ref(0)
const loading = ref(false)
const markAllLoading = ref(false)

function onPanelModelUpdate(next: boolean) {
  showPanel.value = !!next
}

const exportSoundSeeded = ref(false)
const seenNotificationIdsForSound = ref<Set<string>>(new Set())

const notificationPrefs = computed(
  () => (page.props as { auth?: { user?: { notification_preferences?: unknown } } }).auth?.user?.notification_preferences,
)

function seedExportSoundBaseline(ids: string[]) {
  seenNotificationIdsForSound.value = new Set(ids)
  exportSoundSeeded.value = true
}

function itemFromBroadcast(data: Record<string, unknown>): NotificationItem {
  const idRaw = data.id
  const id = idRaw != null && String(idRaw) !== '' ? String(idRaw) : `rt-${Date.now()}`
  const nowIso = new Date().toISOString()
  const type = sanitizeBroadcastNotificationType(data.type) as NotificationItem['type']
  const actionLabelClean = sanitizeNotificationPlainText(data.action_label, 160)
  return {
    id,
    type,
    title: sanitizeNotificationPlainText(data.title, 500),
    message: sanitizeNotificationPlainText(data.message, 2000),
    action_url: sanitizeNotificationActionUrl(data.action_url),
    action_label: actionLabelClean === '' ? null : actionLabelClean,
    read: false,
    created_at: nowIso,
    time_ago: 'الآن',
    priority: sanitizeBroadcastNotificationPriority(data.priority) as NotificationItem['priority'],
    icon: sanitizeBroadcastIcon(data.icon),
    meta: data.meta && typeof data.meta === 'object' ? data.meta as Record<string, unknown> : null,
  }
}

function prependBroadcastNotification(data: Record<string, unknown>) {
  const item = itemFromBroadcast(data)
  if (notifications.value.some(n => n.id === item.id))
    return
  if (!exportSoundSeeded.value) {
    seedExportSoundBaseline(
      notifications.value.map(n => String(n.id)).filter(Boolean),
    )
  }
  notifications.value = [item, ...notifications.value].slice(0, 50)
  if (!item.read)
    unreadCount.value += 1
  const sid = String(item.id)
  if (!seenNotificationIdsForSound.value.has(sid)) {
    seenNotificationIdsForSound.value.add(sid)
    playInAppNotificationSound(item, notificationPrefs.value)
  }
  processListForNewNotificationSounds(notifications.value)
}

function processListForNewNotificationSounds(list: NotificationItem[]) {
  if (!exportSoundSeeded.value)
    return
  for (const item of list) {
    const id = item.id != null ? String(item.id) : ''
    if (!id || item.read)
      continue
    if (seenNotificationIdsForSound.value.has(id))
      continue
    seenNotificationIdsForSound.value.add(id)
    playInAppNotificationSound(item, notificationPrefs.value)
  }
}

const typeConfig: Record<string, { icon: string; color: string; bgClass: string }> = {
  success: { icon: 'tabler-circle-check', color: 'success', bgClass: 'notification-panel__icon--success' },
  info: { icon: 'tabler-info-circle', color: 'info', bgClass: 'notification-panel__icon--info' },
  warning: { icon: 'tabler-alert-triangle', color: 'warning', bgClass: 'notification-panel__icon--warning' },
  error: { icon: 'tabler-alert-circle', color: 'error', bgClass: 'notification-panel__icon--error' },
  activity: { icon: 'tabler-activity', color: 'primary', bgClass: 'notification-panel__icon--activity' },
  system: { icon: 'tabler-device-desktop', color: 'info', bgClass: 'notification-panel__icon--info' },
  security: { icon: 'tabler-shield-exclamation', color: 'error', bgClass: 'notification-panel__icon--error' },
}

function getTypeConfig(item: NotificationItem) {
  const type = item.type ?? 'activity'
  const config = typeConfig[type] ?? typeConfig.activity
  const icon = item.icon && typeof item.icon === 'string' ? item.icon : config.icon
  return { ...config, icon }
}

let fetchInFlight = false
/** يمنع طلبين لـ GET /notifications خلال أجزاء من الثانية (توفير VPS)؛ الطارئ يمرّ بـ force=true */
let lastNotificationsFetchAt = 0
const NOTIFICATIONS_FETCH_DEBOUNCE_MS = 4500

async function fetchNotifications(force = false) {
  if (typeof document !== 'undefined' && document.visibilityState === 'hidden')
    return
  if (typeof navigator !== 'undefined' && !navigator.onLine)
    return
  if (networkStore.status !== 'online')
    return
  if (fetchInFlight)
    return
  if (!force && Date.now() - lastNotificationsFetchAt < NOTIFICATIONS_FETCH_DEBOUNCE_MS)
    return
  fetchInFlight = true
  try {
    loading.value = true
    const res = await fetch('/notifications?per_page=20', {
      method: 'GET',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    })
    if (res.status === 429)
      return
    if (!res.ok)
      return
    const data = await res.json()
    const next = (data.notifications ?? []) as NotificationItem[]
    if (!exportSoundSeeded.value) {
      notifications.value = next
      unreadCount.value = data.unread_count ?? 0
      seedExportSoundBaseline(next.map(n => String(n.id)).filter(Boolean))
    }
    else {
      notifications.value = next
      unreadCount.value = data.unread_count ?? 0
      processListForNewNotificationSounds(next)
    }
  }
  catch {
    //
  }
  finally {
    loading.value = false
    fetchInFlight = false
    lastNotificationsFetchAt = Date.now()
  }
}

async function markAsRead(id: string) {
  if (!isPersistedNotificationId(id)) {
    const n = notifications.value.find(nn => nn.id === id)
    if (n && !n.read) {
      n.read = true
      if (unreadCount.value > 0)
        unreadCount.value -= 1
    }
    return
  }
  try {
    const res = await fetch(`/notifications/${id}/read`, {
      method: 'POST',
      headers: headers(),
      credentials: 'same-origin',
      body: JSON.stringify({}),
    })
    if (!res.ok) {
      if (res.status === 422)
        showAlert('لا يمكن مزامنة القراءة لهذا الإشعار (قد يكون مؤقتاً من البث المباشر).', 'warning')
      else if (res.status === 419)
        showAlert('انتهت الجلسة. حدّث الصفحة ثم أعد المحاولة.', 'warning')
      else if (res.status === 429)
        showAlert('طلبات كثيرة. انتظر قليلاً ثم أعد المحاولة.', 'warning')
      return
    }
    const data = await res.json()
    unreadCount.value = data.unread_count ?? unreadCount.value
    const n = notifications.value.find(nn => nn.id === id)
    if (n)
      n.read = true
  }
  catch {
    //
  }
}

async function markAllAsRead() {
  try {
    markAllLoading.value = true
    const res = await fetch('/notifications/read-all', {
      method: 'POST',
      headers: headers(),
      credentials: 'same-origin',
      body: JSON.stringify({}),
    })
    if (!res.ok) {
      showAlert(res.status === 429 ? 'طلبات كثيرة. انتظر قليلاً ثم أعد المحاولة.' : 'تعذر تحديد الكل كمقروء. حاول مرة أخرى.', 'error')
      return
    }
    unreadCount.value = 0
    notifications.value.forEach((n) => { n.read = true })
  }
  catch {
    showAlert('تعذر تحديد الكل كمقروء. تحقق من الاتصال.', 'error')
  }
  finally {
    markAllLoading.value = false
  }
}

function goToAction(item: NotificationItem) {
  if (item.action_url) {
    showPanel.value = false
    if (!item.read)
      void markAsRead(item.id)
    visitNotificationActionUrl(item.action_url, item.meta)
    return
  }
  if (!item.read)
    void markAsRead(item.id)
}

function initFromSharedProps() {
  const shared = (page.props as { notifications?: { notifications?: NotificationItem[]; unread_count?: number } }).notifications
  if (shared != null && Array.isArray(shared.notifications)) {
    notifications.value = shared.notifications
    unreadCount.value = shared.unread_count ?? 0
  }
}

let pollTimer: ReturnType<typeof setInterval> | null = null
let notifEcho: ReturnType<typeof createProjectChatEcho> = null
let notifEchoUserId: number | null = null
let notificationRealtimeKick: ReturnType<typeof setTimeout> | null = null
let notificationRealtimeActive = false

function clearNotificationRealtimeKick() {
  if (notificationRealtimeKick) {
    clearTimeout(notificationRealtimeKick)
    notificationRealtimeKick = null
  }
}

function teardownNotificationRealtime() {
  clearNotificationRealtimeKick()
  notificationRealtimeActive = false
  if (notifEcho) {
    try {
      if (notifEchoUserId != null)
        notifEcho.leave(`App.Models.User.${notifEchoUserId}`)
      notifEcho.disconnect()
    }
    catch {
      //
    }
    notifEcho = null
    notifEchoUserId = null
  }
}

function setupNotificationRealtime() {
  teardownNotificationRealtime()
  const u = (page.props as { auth?: { user?: { id?: number } } }).auth?.user
  const uid = u?.id != null ? Number(u.id) : null
  if (uid == null || Number.isNaN(uid))
    return

  notifEcho = createProjectChatEcho()
  if (!notifEcho) {
    if (typeof document === 'undefined' || document.visibilityState !== 'hidden')
      startNotificationPolling()
    return
  }

  notifEchoUserId = uid
  const channel = notifEcho.private(`App.Models.User.${uid}`)
  channel.listen('.notification.new', (data: Record<string, unknown>) => {
    prependBroadcastNotification(data)
  })
  channel.subscribed(() => {
    notificationRealtimeActive = true
    clearNotificationRealtimeKick()
    stopNotificationPolling()
  })
  notificationRealtimeKick = setTimeout(() => {
    notificationRealtimeKick = null
    if (!notificationRealtimeActive)
      startNotificationPolling()
  }, 8000)
}

function stopNotificationPolling() {
  if (pollTimer) {
    clearInterval(pollTimer)
    pollTimer = null
  }
}

function startNotificationPolling() {
  if (pollTimer || notificationRealtimeActive)
    return
  if (typeof document !== 'undefined' && document.visibilityState === 'hidden')
    return
  if (typeof navigator !== 'undefined' && !navigator.onLine)
    return
  if (networkStore.status !== 'online')
    return
  pollTimer = setInterval(() => void fetchNotifications(), FALLBACK_POLL_MS)
}

function onDocumentVisibility() {
  if (!isAuthenticated.value)
    return
  if (typeof document === 'undefined')
    return
  if (document.visibilityState === 'hidden') {
    stopNotificationPolling()
  }
  else {
    void fetchNotifications(true)
    startNotificationPolling()
  }
}

const isAuthenticated = computed(() => !!(page.props as { auth?: { user?: unknown } }).auth?.user)

onMounted(() => {
  initFromSharedProps()
  queueMicrotask(() => {
    if (!exportSoundSeeded.value) {
      seedExportSoundBaseline(
        notifications.value.map(n => String(n.id)).filter(Boolean),
      )
    }
  })
  if (typeof document !== 'undefined')
    document.addEventListener('visibilitychange', onDocumentVisibility)
})

onUnmounted(() => {
  teardownNotificationRealtime()
  stopNotificationPolling()
  if (typeof document !== 'undefined')
    document.removeEventListener('visibilitychange', onDocumentVisibility)
})

watch(isAuthenticated, (ok) => {
  if (ok) {
    initFromSharedProps()
    setupNotificationRealtime()
    void fetchNotifications(true)
  }
  else {
    teardownNotificationRealtime()
    stopNotificationPolling()
    notifications.value = []
    unreadCount.value = 0
  }
}, { immediate: true })

watch(
  () => networkStore.status,
  (s) => {
    if (!isAuthenticated.value)
      return
    if (s !== 'online') {
      stopNotificationPolling()
      return
    }
    if (typeof document !== 'undefined' && document.visibilityState === 'hidden')
      return
    void fetchNotifications(true)
    startNotificationPolling()
  },
)

watch(showPanel, (open) => {
  if (open && isAuthenticated.value)
    void fetchNotifications(true)
})

watch(() => (page.props as { notifications?: { notifications?: NotificationItem[]; unread_count?: number } }).notifications, (val) => {
  if (val != null && Array.isArray(val.notifications)) {
    const next = val.notifications
    notifications.value = next
    unreadCount.value = val.unread_count ?? 0
    if (!exportSoundSeeded.value)
      seedExportSoundBaseline(next.map(n => String(n.id)).filter(Boolean))

    else
      processListForNewNotificationSounds(next)
  }
}, { deep: true })

const hasUnread = computed(() => unreadCount.value > 0)
const empty = computed(() => notifications.value.length === 0)

function headers(): Record<string, string> {
  const fallback = (page.props as { csrf_token?: string }).csrf_token ?? ''

  return jsonInertiaFetchHeaders(fallback)
}
</script>

<template>
  <VMenu
    :model-value="showPanel"
    location="bottom end"
    offset="8"
    :close-on-content-click="false"
    content-class="notification-panel-menu"
    transition="scale-transition"
    @update:model-value="onPanelModelUpdate"
  >
    <template #activator="{ props: menuProps }">
      <VBtn
        v-bind="menuProps"
        icon
        variant="text"
        size="small"
        class="navbar-notification-btn"
        aria-label="الإشعارات"
        :aria-expanded="showPanel"
        @click="resumeNotificationAudio"
      >
        <VBadge
          :content="hasUnread ? (unreadCount > 99 ? '99+' : unreadCount) : null"
          :model-value="hasUnread"
          color="error"
          location="top end"
          offset-x="2"
          offset-y="2"
          bordered
          class="navbar-notification-badge-wrap"
        >
          <VIcon icon="tabler-bell" size="20" class="navbar-notification-icon" />
        </VBadge>
      </VBtn>
    </template>
    <VCard
      min-width="0"
      max-width="min(380px, calc(100vw - 20px))"
      max-height="85dvh"
      class="notification-panel__card"
      elevation="8"
      role="dialog"
      aria-label="قائمة الإشعارات"
    >
      <VCardItem class="notification-panel__header">
        <h6 class="notification-panel__title">
          الإشعارات
        </h6>
        <div class="notification-panel__header-actions">
          <VBtn
            size="x-small"
            variant="text"
            color="primary"
            class="font-weight-medium"
            @click="onPanelModelUpdate(false); router.visit('/notifications/history')"
          >
            عرض الكل
          </VBtn>
          <VBtn
            v-if="hasUnread"
            size="x-small"
            variant="tonal"
            color="primary"
            :loading="markAllLoading"
            class="font-weight-medium"
            @click="markAllAsRead"
          >
            تحديد الكل كمقروء
          </VBtn>
        </div>
      </VCardItem>
      <VDivider class="my-0" />
      <div class="notification-panel__list">
        <VProgressLinear
          v-if="loading && notifications.length === 0"
          indeterminate
          color="primary"
          class="ma-0"
        />
        <template v-else-if="empty && !loading">
          <div class="notification-panel__empty">
            <VIcon icon="tabler-bell-off" size="40" class="notification-panel__empty-icon" />
            <span class="notification-panel__empty-text">لا توجد إشعارات</span>
          </div>
        </template>
        <VList v-else class="notification-panel__vlist py-0" max-height="min(400px, 60vh)">
          <VListItem
            v-for="item in notifications"
            :key="item.id"
            :class="{ 'notification-panel__item--unread': !item.read, 'notification-panel__item--critical': item.priority === 'critical' }"
            class="notification-panel__item"
            @click="goToAction(item)"
          >
            <template #prepend>
              <VAvatar
                size="40"
                :color="getTypeConfig(item).color"
                variant="tonal"
                class="notification-panel__icon" :class="[getTypeConfig(item).bgClass]"
              >
                <VIcon :icon="getTypeConfig(item).icon" size="20" />
              </VAvatar>
            </template>
            <VListItemTitle class="notification-panel__item-title">
              {{ item.title }}
              <VChip v-if="item.priority === 'critical'" size="x-small" color="error" class="ms-1">
                مهم
              </VChip>
            </VListItemTitle>
            <VListItemSubtitle class="notification-panel__item-message">
              {{ item.message }}
            </VListItemSubtitle>
            <template #append>
              <span class="notification-panel__time">{{ item.time_ago }}</span>
            </template>
          </VListItem>
        </VList>
      </div>
    </VCard>
  </VMenu>
</template>

<style lang="scss" scoped>
.navbar-notification-btn {
  min-width: 40px !important;
  width: 40px !important;
  height: 40px !important;
  color: rgba(var(--v-theme-on-surface), 0.85);
  transition: color 0.2s ease, background-color 0.2s ease;
  &:hover {
    color: rgb(var(--v-theme-primary));
    background: rgba(var(--v-theme-primary), 0.08);
  }
}

.navbar-notification-badge-wrap :deep(.v-badge__badge) {
  font-size: 0.6875rem;
  font-weight: 700;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
}

.navbar-notification-icon {
  opacity: 0.95;
}

.notification-panel__card {
  border-radius: var(--ds-radius-card, 12px);
  border: 1px solid var(--ds-card-border);
  overflow: hidden;
  /* لا يتجاوز عرض الشاشة حتى مع min-width الافتراضي من Vuetify */
  width: min(380px, calc(100vw - 20px));
  max-width: min(380px, calc(100vw - 20px)) !important;
  min-width: 0 !important;
  box-sizing: border-box;
}

.notification-panel__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
  padding: 14px 16px !important;
}

.notification-panel__title {
  font-size: 0.9375rem;
  font-weight: 600;
  color: var(--ds-text-primary);
  margin: 0;
}

.notification-panel__header-actions {
  display: flex;
  align-items: center;
  gap: 6px;
}

.notification-panel__list {
  min-height: 120px;
  overflow: hidden;
}

.notification-panel__empty {
  padding: 32px 24px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 10px;
}

.notification-panel__empty-icon {
  color: var(--ds-text-secondary);
  opacity: 0.8;
}

.notification-panel__empty-text {
  font-size: 0.875rem;
  color: var(--ds-text-secondary);
}

.notification-panel__vlist {
  padding-block: 4px;
}

.notification-panel__item {
  cursor: pointer;
  padding-inline: 16px !important;
  padding-block: 12px !important;
  transition: background-color 0.2s ease;
  border-block-end: 1px solid var(--ds-border);
  min-height: 72px;
}

.notification-panel__item:hover {
  background: var(--ds-hover-bg);
}

.notification-panel__item--unread {
  background: rgba(var(--v-theme-primary), 0.04);
}

.notification-panel__item--unread:hover {
  background: rgba(var(--v-theme-primary), 0.08);
}

.notification-panel__item-title {
  font-size: 0.875rem !important;
  font-weight: 600 !important;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.notification-panel__item-message {
  margin-top: 2px;
  -webkit-line-clamp: 2;
  display: -webkit-box;
  -webkit-box-orient: vertical;
  overflow: hidden;
  font-size: 0.8125rem !important;
}

.notification-panel__time {
  flex-shrink: 0;
  font-size: 0.75rem;
  color: var(--ds-text-secondary);
  white-space: nowrap;
}

.notification-panel__icon--success,
.notification-panel__icon--info,
.notification-panel__icon--warning,
.notification-panel__icon--error,
.notification-panel__icon--activity {
  flex-shrink: 0;
}

.notification-panel__item--critical {
  border-inline-start: 3px solid rgb(var(--v-theme-error));
  background: rgba(var(--v-theme-error), 0.04);
}

@media (max-width: 599px) {
  .notification-panel__card {
    width: min(100vw - 16px, 380px);
    max-width: min(100vw - 16px, 380px) !important;
    max-height: 80dvh;
  }
}
</style>
