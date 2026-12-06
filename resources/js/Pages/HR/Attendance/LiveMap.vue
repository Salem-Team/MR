<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import L from 'leaflet'
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import axios from 'axios'

const props = defineProps<{
  liveMapScope?: 'all' | 'self'
  mapboxToken?: string
}>()

/** عرض كل الموظفين (صلاحية view_all) أو موقع المستخدم فقط */
const mapScope = ref<'all' | 'self'>(props.liveMapScope === 'all' ? 'all' : 'self')

interface LiveMapUser {
  id: number
  name: string
  lat: number
  lng: number
  check_in_at: string
  accuracy?: number | null
  work_from?: string | null
}

const mapContainer = ref<HTMLDivElement | null>(null)
const mapWrapper = ref<HTMLDivElement | null>(null)
const map = ref<L.Map | null>(null)
const markers = ref<L.Marker[]>([])
const accuracyCircles = ref<L.Circle[]>([])
const markerByUserId = new Map<number, L.Marker>()
const users = ref<LiveMapUser[]>([])
const loading = ref(true)
const refreshing = ref(false)
const error = ref('')
const noPermission = ref(false)
const lastUpdatedAt = ref<Date | null>(null)
const pollPausedReason = ref<'hidden' | 'offscreen' | null>(null)

const isSelfOnlyMap = computed(() => mapScope.value === 'self')

const DEFAULT_CENTER: [number, number] = [29.9, 31.2]
const DEFAULT_ZOOM = 6

/** عند التفاعل مع الخريطة: تحديث أسرع (وسط نطاق 5–10 دقائق) */
const INTERVAL_ACTIVE_MS = 7 * 60 * 1000
/** الوضع الافتراضي عند ظهور الخريطة دون تفاعل حديث: تحديث كل ساعة */
const INTERVAL_IDLE_MS = 60 * 60 * 1000
/** بعد تحريك/تكبير الخريطة أو «تحديث يدوي» يبقى الوضع «نشط» لهذه المدة */
const ENGAGEMENT_TTL_MS = 25 * 60 * 1000
/** منع تكرار الطلبات المتزامنة أو المتتالية السريعة جداً */
const MIN_AUTO_FETCH_GAP_MS = 3000

const defaultIcon = L.icon({
  iconUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon.png',
  iconRetinaUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon-2x.png',
  shadowUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-shadow.png',
  iconSize: [25, 41],
  iconAnchor: [12, 41],
  popupAnchor: [1, -34],
  shadowSize: [41, 41],
})
L.Marker.prototype.options.icon = defaultIcon

let abortController: AbortController | null = null
let pollTimer: ReturnType<typeof setTimeout> | null = null
let inFlight = false
let lastFetchCompletedAt = 0
let engagementUntil = 0
let intersectionObserver: IntersectionObserver | null = null
let tabVisible = true
let mapInView = false
let hasInitialFit = false

function isPollingAllowed() {
  return tabVisible && mapInView
}

function currentIntervalMs() {
  return Date.now() < engagementUntil ? INTERVAL_ACTIVE_MS : INTERVAL_IDLE_MS
}

function markEngaged() {
  engagementUntil = Date.now() + ENGAGEMENT_TTL_MS
}

function clearPollTimer() {
  if (pollTimer !== null) {
    clearTimeout(pollTimer)
    pollTimer = null
  }
}

function updatePausedReason() {
  if (!tabVisible) {
    pollPausedReason.value = 'hidden'
    return
  }
  if (!mapInView) {
    pollPausedReason.value = 'offscreen'
    return
  }
  pollPausedReason.value = null
}

function scheduleNextPoll() {
  clearPollTimer()
  if (!isPollingAllowed()) {
    updatePausedReason()
    return
  }
  updatePausedReason()
  const delay = currentIntervalMs()
  pollTimer = setTimeout(() => {
    pollTimer = null
    void fetchLiveData({ scheduled: true })
  }, delay)
}

/**
 * جلب البيانات — يمنع التكرار، ويحدّ الجدولة بعد النجاح.
 * - manual: دائماً (تحديث يدوي) مع تفعيل وضع التحديث الأسرع.
 * - scheduled: من المؤقّت فقط — يتطلب تبويباً نشطاً والخريطة ظاهرة.
 * - بدون الأعلام: تحميل أولي أو عند عودة التبويب — يكفي التبويب النشط.
 */
async function fetchLiveData(opts: { manual?: boolean; scheduled?: boolean; signal?: AbortSignal } = {}) {
  const manual = opts.manual === true
  const scheduled = opts.scheduled === true

  if (inFlight)
    return

  if (manual) {
    /* always allow manual */
  }
  else if (scheduled) {
    if (!isPollingAllowed()) {
      scheduleNextPoll()
      return
    }
    const now = Date.now()
    if (now - lastFetchCompletedAt < MIN_AUTO_FETCH_GAP_MS && lastFetchCompletedAt > 0) {
      scheduleNextPoll()
      return
    }
  }
  else if (!tabVisible) {
    return
  }

  inFlight = true
  if (manual) {
    refreshing.value = true
    markEngaged()
  }

  const signal = opts.signal ?? abortController?.signal
  try {
    const res = await axios.get('/hr/attendance/live-map-data', {
      params: manual ? { t: Date.now(), refresh: 1 } : undefined,
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      signal,
    })
    users.value = res.data.users || []
    noPermission.value = !!res.data.no_permission
    if (res.data.scope === 'all' || res.data.scope === 'self')
      mapScope.value = res.data.scope
    error.value = ''
    lastUpdatedAt.value = new Date()
    lastFetchCompletedAt = Date.now()
  }
  catch (err: unknown) {
    const e = err as { code?: string; name?: string; message?: string }
    if (e?.code === 'ERR_CANCELED' || e?.name === 'Canceled' || e?.message?.toLowerCase?.().includes('aborted'))
      return

    error.value = 'تعذر تحميل بيانات الموظفين.'
  }
  finally {
    inFlight = false
    loading.value = false
    refreshing.value = false
    if (isPollingAllowed())
      scheduleNextPoll()
  }
}

function manualRefresh() {
  void fetchLiveData({ manual: true })
}

const MARKER_PALETTE = ['#7367f0', '#00bad1', '#28c76f', '#ff9f43', '#ea5455', '#9c8cfc', '#1e9ff2']

function markerColor(userId: number): string {
  return MARKER_PALETTE[Math.abs(userId) % MARKER_PALETTE.length]
}

function userInitials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean)
  if (parts.length === 0)
    return '؟'
  if (parts.length === 1)
    return parts[0].slice(0, 2)
  return `${parts[0].charAt(0)}${parts[1].charAt(0)}`
}

const WORK_FROM_LABELS: Record<string, string> = {
  office: 'من المكتب',
  home: 'من المنزل',
  field: 'عمل ميداني',
}

function elapsedSince(iso: string): string {
  try {
    const mins = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 60000))
    const h = Math.floor(mins / 60)
    const m = mins % 60
    if (h <= 0)
      return `${m} دقيقة`
    return `${h} ساعة${m > 0 ? ` و${m} دقيقة` : ''}`
  }
  catch {
    return '—'
  }
}

function buildPopupHtml(u: LiveMapUser): string {
  const color = markerColor(u.id)
  const workFrom = u.work_from ? (WORK_FROM_LABELS[u.work_from] ?? u.work_from) : null
  const accuracy = u.accuracy && u.accuracy > 0 ? `دقة الموقع: ±${u.accuracy}م` : null
  return `
    <div class="live-map-popup">
      <div class="live-map-popup__head">
        <span class="live-map-popup__avatar" style="background:${color}">${escapeHtml(userInitials(u.name))}</span>
        <strong>${escapeHtml(u.name)}</strong>
      </div>
      <div class="live-map-popup__row">🕐 حضور: ${formatTime(u.check_in_at)} <small>(منذ ${elapsedSince(u.check_in_at)})</small></div>
      ${workFrom ? `<div class="live-map-popup__row">💼 ${escapeHtml(workFrom)}</div>` : ''}
      ${accuracy ? `<div class="live-map-popup__row">🎯 ${escapeHtml(accuracy)}</div>` : ''}
      <a class="live-map-popup__link" href="https://www.google.com/maps?q=${u.lat},${u.lng}" target="_blank" rel="noopener noreferrer">فتح في خرائط Google</a>
    </div>`
}

function updateMarkers() {
  markers.value.forEach(m => m.remove())
  markers.value = []
  accuracyCircles.value.forEach(c => c.remove())
  accuracyCircles.value = []
  markerByUserId.clear()
  if (!map.value)
    return
  users.value.forEach((u) => {
    const color = markerColor(u.id)

    // دائرة دقة الموقع حول العلامة (نصف قطر الخطأ بالمتر)
    if (u.accuracy && u.accuracy > 0 && u.accuracy <= 2000) {
      const circle = L.circle([u.lat, u.lng], {
        radius: u.accuracy,
        color,
        weight: 1,
        opacity: 0.45,
        fillColor: color,
        fillOpacity: 0.08,
        interactive: false,
      }).addTo(map.value!)
      accuracyCircles.value.push(circle)
    }

    const marker = L.marker([u.lat, u.lng], {
      icon: L.divIcon({
        html: `
          <div class="live-map-marker">
            <span class="marker-pulse" style="--marker-color:${color}"></span>
            <span class="marker-avatar" style="--marker-color:${color}">${escapeHtml(userInitials(u.name))}</span>
            <span class="marker-label">${escapeHtml(u.name)}</span>
          </div>`,
        className: 'live-map-div-icon',
        iconSize: [120, 64],
        iconAnchor: [60, 40],
      }),
    })
      .addTo(map.value!)
      .bindPopup(buildPopupHtml(u), { offset: [0, -26], maxWidth: 280 })
    markers.value.push(marker)
    markerByUserId.set(u.id, marker)
  })
}

/** ضبط الخريطة لتشمل كل العلامات الحالية */
function fitToMarkers(animate = true) {
  if (!map.value || users.value.length === 0)
    return
  if (users.value.length === 1) {
    map.value.flyTo([users.value[0].lat, users.value[0].lng], 15, { animate })
    return
  }
  const bounds = L.latLngBounds(users.value.map(u => [u.lat, u.lng] as [number, number]))
  map.value.flyToBounds(bounds, { padding: [60, 60], maxZoom: 15, animate })
}

/** تركيز الخريطة على موظف من القائمة الجانبية */
function focusUser(u: LiveMapUser) {
  if (!map.value)
    return
  markEngaged()
  map.value.flyTo([u.lat, u.lng], 16)
  markerByUserId.get(u.id)?.openPopup()
}

function escapeHtml(s: string) {
  const div = document.createElement('div')
  div.textContent = s
  return div.innerHTML
}

function formatTime(iso: string) {
  try {
    const d = new Date(iso)
    return d.toLocaleTimeString('ar-EG', { hour: '2-digit', minute: '2-digit', hour12: true })
  }
  catch {
    return iso
  }
}

function formatRelativeUpdate() {
  if (!lastUpdatedAt.value)
    return '—'
  try {
    return lastUpdatedAt.value.toLocaleString('ar-EG', {
      dateStyle: 'short',
      timeStyle: 'short',
    })
  }
  catch {
    return '—'
  }
}

function onTabVisibility() {
  tabVisible = typeof document !== 'undefined' && document.visibilityState === 'visible'
  if (tabVisible) {
    abortController = new AbortController()
    void fetchLiveData({})
  }
  else {
    clearPollTimer()
    abortController?.abort()
  }
  updatePausedReason()
}

function attachMapEngagementListeners() {
  const m = map.value
  if (!m)
    return
  const onEngage = () => {
    markEngaged()
    if (isPollingAllowed()) {
      clearPollTimer()
      scheduleNextPoll()
    }
  }
  m.on('moveend', onEngage)
  m.on('zoomend', onEngage)
  m.on('click', onEngage)
}

onMounted(() => {
  if (typeof document !== 'undefined' && !document.getElementById('leaflet-css')) {
    const link = document.createElement('link')
    link.id = 'leaflet-css'
    link.rel = 'stylesheet'
    link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css'
    document.head.appendChild(link)
  }

  tabVisible = typeof document === 'undefined' || document.visibilityState !== 'hidden'
  document.addEventListener('visibilitychange', onTabVisibility)

  abortController = new AbortController()
  void fetchLiveData({ signal: abortController.signal })

  if (mapWrapper.value && typeof IntersectionObserver !== 'undefined') {
    intersectionObserver = new IntersectionObserver(
      (entries) => {
        const e = entries[0]
        mapInView = !!(e && e.isIntersecting && e.intersectionRatio >= 0.12)
        if (mapInView && tabVisible)
          scheduleNextPoll()
        else clearPollTimer()
        updatePausedReason()
      },
      { threshold: [0, 0.12, 0.25] },
    )
    intersectionObserver.observe(mapWrapper.value)
  }
  else {
    mapInView = true
  }

  if (!mapContainer.value)
    return

  map.value = L.map(mapContainer.value).setView(DEFAULT_CENTER, DEFAULT_ZOOM)
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
  }).addTo(map.value)
  map.value.addControl(L.control.zoom({ position: 'topright' }))
  attachMapEngagementListeners()
  void nextTick(() => {
    if (!map.value)
      return
    updateMarkers()
    if (users.value.length > 0 && !hasInitialFit) {
      hasInitialFit = true
      fitToMarkers(false)
    }
  })
})

watch(users, () => {
  if (!map.value)
    return
  updateMarkers()
  if (users.value.length > 0 && !hasInitialFit) {
    hasInitialFit = true
    fitToMarkers()
  }
}, { flush: 'post' })

onUnmounted(() => {
  document.removeEventListener('visibilitychange', onTabVisibility)
  intersectionObserver?.disconnect()
  intersectionObserver = null
  clearPollTimer()
  if (abortController) {
    abortController.abort()
    abortController = null
  }
  markers.value.forEach(m => m.remove())
  accuracyCircles.value.forEach(c => c.remove())
  markerByUserId.clear()
  map.value?.remove()
  map.value = null
})
</script>

<template>
  <Head title="خريطة الحضور المباشر" />

  <div class="live-map-page" dir="rtl">
    <div class="d-flex align-center justify-space-between flex-wrap gap-3 mb-4">
      <div class="d-flex align-center gap-2">
        <VIcon icon="tabler-map-pins" size="28" color="primary" />
        <h1 class="text-h4 font-weight-bold">
          خريطة الحضور المباشر
        </h1>
      </div>
      <div class="d-flex flex-wrap gap-2 align-center">
        <VChip
          v-if="!loading && !noPermission"
          color="success"
          variant="tonal"
          prepend-icon="tabler-users"
          class="font-weight-medium"
        >
          {{ isSelfOnlyMap ? (users.length ? 'جلسة حضور نشطة' : 'لا توجد جلسة نشطة') : `${users.length} موظف داخل الدوام` }}
        </VChip>
        <VBtn
          v-if="users.length > 0"
          variant="tonal"
          color="primary"
          prepend-icon="tabler-focus-2"
          class="text-none"
          @click="markEngaged(); fitToMarkers()"
        >
          عرض الكل
        </VBtn>
        <VBtn
          color="primary"
          variant="elevated"
          prepend-icon="tabler-refresh"
          :loading="refreshing"
          :disabled="loading || noPermission"
          class="text-none"
          @click="manualRefresh"
        >
          تحديث الآن
        </VBtn>
        <VBtn
          variant="tonal"
          color="secondary"
          prepend-icon="tabler-arrow-right"
          class="text-none"
          @click="router.visit('/hr/attendance')"
        >
          العودة للحضور
        </VBtn>
      </div>
    </div>

    <VAlert
      v-if="error"
      type="error"
      variant="tonal"
      closable
      class="mb-4"
    >
      {{ error }}
    </VAlert>

    <VAlert
      v-if="noPermission"
      type="warning"
      variant="tonal"
      class="mb-4"
    >
      لا يمكن عرض الخريطة — تحقق من صلاحية الحضور أو تواصل مع المدير.
    </VAlert>

    <VAlert
      v-else-if="pollPausedReason === 'hidden'"
      type="info"
      variant="tonal"
      density="compact"
      class="mb-3"
    >
      التحديث التلقائي متوقف لأن التبويب غير نشط — عُد للتبويب لاستئناف التحديث الذكي.
    </VAlert>
    <VAlert
      v-else-if="pollPausedReason === 'offscreen'"
      type="info"
      variant="tonal"
      density="compact"
      class="mb-3"
    >
      التحديث التلقائي متوقف لأن الخريطة غير ظاهرة في الشاشة — مرّر للخريطة أو استخدم «تحديث الآن».
    </VAlert>

    <VAlert
      v-else-if="!error && !loading && users.length === 0"
      type="info"
      variant="tonal"
      class="mb-4"
    >
      <template v-if="isSelfOnlyMap">
        لا يظهر موقعك على الخريطة إلا أثناء جلسة حضور مفتوحة (بعد «تشيك إن» وقبل «تشيك أوت») وبعد السماح بالموقع. إذا أنهيت الانصراف أو لم تُفعّل الموقع، لن يُعرض علامة.
      </template>
      <template v-else>
        لا يوجد موظفين حالياً في حالة حضور (تشيك إن) بدون انصراف. الموظف يظهر على الخريطة فقط أثناء وجوده في حالة «حضور»؛ بعد تسجيل الانصراف يختفي موقعه من الخريطة.
      </template>
    </VAlert>

    <VCard class="overflow-hidden">
      <div class="live-map-layout">
        <div ref="mapWrapper" class="live-map-wrapper">
          <div
            v-show="loading"
            class="live-map-overlay"
          >
            <VProgressCircular indeterminate color="primary" size="48" />
            <span class="text-body-1 ms-2">جاري تحميل المواقع...</span>
          </div>
          <div
            ref="mapContainer"
            class="live-map-container"
          />
        </div>

        <div v-if="!isSelfOnlyMap && users.length > 0" class="live-map-sidebar">
          <div class="live-map-sidebar__title">
            <VIcon icon="tabler-users" size="18" color="primary" />
            <span>الموظفون الحاضرون ({{ users.length }})</span>
          </div>
          <div class="live-map-sidebar__list">
            <button
              v-for="u in users"
              :key="u.id"
              type="button"
              class="live-map-sidebar__item"
              @click="focusUser(u)"
            >
              <span class="live-map-sidebar__avatar" :style="{ background: markerColor(u.id) }">{{ userInitials(u.name) }}</span>
              <span class="live-map-sidebar__info">
                <span class="live-map-sidebar__name">{{ u.name }}</span>
                <span class="live-map-sidebar__meta">
                  حضور {{ formatTime(u.check_in_at) }}
                  <template v-if="u.work_from"> · {{ WORK_FROM_LABELS[u.work_from] ?? u.work_from }}</template>
                </span>
              </span>
              <VIcon icon="tabler-map-pin" size="16" class="live-map-sidebar__pin" />
            </button>
          </div>
        </div>
      </div>
      <VCardText class="pt-3 d-flex flex-column flex-sm-row flex-wrap gap-2 align-sm-center justify-space-between">
        <span v-if="users.length" class="text-caption opacity-90">
          <template v-if="isSelfOnlyMap">موقعك الحالي على الخريطة (جلسة حضور نشطة).</template>
          <template v-else>عدد الموظفين الحاليين (داخل الدوام فقط): <strong>{{ users.length }}</strong></template>
        </span>
        <span class="text-caption opacity-75">
          آخر تحديث للبيانات: {{ formatRelativeUpdate() }}
          — تلقائياً كل
          {{ Math.round(INTERVAL_IDLE_MS / 60000) }} دقيقة في وضع الخمول، أو كل
          {{ Math.round(INTERVAL_ACTIVE_MS / 60000) }} دقائق بعد تفاعلك مع الخريطة أو «تحديث الآن».
          الخريطة الأساسية: OpenStreetMap.
        </span>
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped>
.live-map-page {
  padding: 1rem;
  max-width: min(1600px, var(--app-content-max-width, 100%));
  width: 100%;
  margin: 0 auto;
  box-sizing: border-box;
}

.live-map-layout {
  display: flex;
  flex-direction: row;
  align-items: stretch;
}

.live-map-wrapper {
  position: relative;
  min-height: 520px;
  flex: 1 1 auto;
  min-width: 0;
}

.live-map-container {
  width: 100%;
  height: 100%;
  min-height: 520px;
  background: #e8e8e8;
}

.live-map-sidebar {
  flex: 0 0 280px;
  max-width: 280px;
  border-inline-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  display: flex;
  flex-direction: column;
  max-height: 520px;
}

.live-map-sidebar__title {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 12px 16px;
  font-weight: 700;
  font-size: 0.875rem;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.live-map-sidebar__list {
  flex: 1;
  overflow-y: auto;
  padding: 6px;
}

.live-map-sidebar__item {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  text-align: start;
  padding: 8px 10px;
  border-radius: 10px;
  background: transparent;
  border: none;
  cursor: pointer;
  transition: background 0.15s ease;
}

.live-map-sidebar__item:hover {
  background: rgba(var(--v-theme-primary), 0.06);
}

.live-map-sidebar__avatar {
  width: 34px;
  height: 34px;
  border-radius: 50%;
  color: #fff;
  font-size: 12px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.live-map-sidebar__info {
  display: flex;
  flex-direction: column;
  min-width: 0;
  flex: 1;
}

.live-map-sidebar__name {
  font-size: 0.82rem;
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.live-map-sidebar__meta {
  font-size: 0.7rem;
  color: rgba(var(--v-theme-on-surface), 0.6);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.live-map-sidebar__pin {
  color: rgba(var(--v-theme-on-surface), 0.4);
  flex-shrink: 0;
}

@media (max-width: 959.98px) {
  .live-map-layout {
    flex-direction: column;
  }

  .live-map-sidebar {
    flex: 1 1 auto;
    max-width: 100%;
    max-height: 220px;
    border-inline-start: none;
    border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  }

  .live-map-wrapper,
  .live-map-container {
    min-height: 420px;
  }
}

.live-map-overlay {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(255, 255, 255, 0.85);
  z-index: 2;
}

:deep(.live-map-div-icon) {
  background: none !important;
  border: none !important;
}

:deep(.live-map-marker) {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  cursor: pointer;
}

:deep(.marker-pulse) {
  position: absolute;
  top: -4px;
  width: 40px;
  height: 40px;
  border-radius: 50%;
  background: var(--marker-color, rgb(var(--v-theme-primary)));
  opacity: 0.35;
  animation: live-map-pulse 2s ease-out infinite;
  pointer-events: none;
}

@keyframes live-map-pulse {
  0% {
    transform: scale(0.6);
    opacity: 0.45;
  }
  70% {
    transform: scale(1.6);
    opacity: 0;
  }
  100% {
    transform: scale(1.6);
    opacity: 0;
  }
}

:deep(.marker-avatar) {
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: var(--marker-color, rgb(var(--v-theme-primary)));
  color: #fff;
  font-size: 12px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 3px solid #fff;
  box-shadow: 0 3px 10px rgba(0, 0, 0, 0.35);
  z-index: 1;
}

:deep(.marker-label) {
  font-size: 11px;
  font-weight: 600;
  color: #333;
  background: rgba(255, 255, 255, 0.95);
  padding: 2px 8px;
  border-radius: 999px;
  margin-top: 4px;
  white-space: nowrap;
  max-width: 130px;
  overflow: hidden;
  text-overflow: ellipsis;
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.25);
  z-index: 1;
}

:deep(.live-map-popup) {
  direction: rtl;
  text-align: right;
  padding: 4px 0;
  min-width: min(180px, 100%);
  max-width: 100%;
  font-family: inherit;
}

:deep(.live-map-popup__head) {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 6px;
}

:deep(.live-map-popup__avatar) {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  color: #fff;
  font-size: 11px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

:deep(.live-map-popup__row) {
  font-size: 12px;
  margin-bottom: 3px;
  color: #444;
}

:deep(.live-map-popup__link) {
  display: inline-block;
  margin-top: 4px;
  font-size: 12px;
  font-weight: 600;
  color: #7367f0;
  text-decoration: none;
}

:deep(.live-map-popup__link:hover) {
  text-decoration: underline;
}
</style>
