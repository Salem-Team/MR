<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { useDebounceFn } from '@vueuse/core'
import AppPageHeader from '@/components/AppPageHeader.vue'
import {
  formatClockHMSFromSeconds,
  formatDate,
  formatDateTime,
  formatDurationFromSeconds,
  formatMinutesToHoursMinutes,
  formatTimeOnly,
  formatTimeOnlyWithSeconds,
  parseDate,
} from '@/utils/date'
import { usePermission } from '@/composables/usePermission'
import { useDialog } from '@/composables/useDialog'
import { type ListExportFormat, goListExport } from '@/utils/listExport'
import { type AccurateLocation, accuracyQualityLabel, geoFailureMessage, getAccuratePosition } from '@/utils/geolocation'

const props = withDefaults(
  defineProps<{
    attendances: any
    users: Array<{ id: number; name: string; employee_code?: string }>
    filters: { search?: string; status?: string; user_id?: string; date_from?: string; date_to?: string }
    todayStatus?: { can_check_in: boolean; can_check_out: boolean }
    todayWorkSite?: string | null
    todayLogs?: TodayLogItem[]
    errors?: Record<string, string>
    auth?: { user?: any }
    canManageAll?: boolean
    selfAttendanceOnly?: boolean
  }>(),
  {
    todayStatus: undefined,
    todayLogs: () => [],
    canManageAll: false,
    selfAttendanceOnly: false,
  },
)

const { hasPermission } = usePermission()

interface TodayLogItem {
  id: number
  check_in_at: string | null
  check_out_at: string | null
  check_in_lat: number | null
  check_in_lng: number | null
  check_out_lat: number | null
  check_out_lng: number | null
}

const headersFull = [
  { title: 'الكود', key: 'employee_code', sortable: false },
  { title: 'الموظف', key: 'user' },
  { title: 'الموبايل', key: 'phone', sortable: false },
  { title: 'التاريخ', key: 'date' },
  { title: 'وقت الحضور', key: 'check_in' },
  { title: 'وقت الانصراف', key: 'check_out' },
  { title: 'ساعات العمل', key: 'total_hours' },
  { title: 'الحالة', key: 'status' },
  { title: 'الموقع', key: 'location_approved', sortable: false },
  { title: 'الإجراءات', key: 'actions', sortable: false },
]

/** جدول الحضور: بدون عمود الموظف عند عرض «حضوري» فقط */
const headers = computed(() => {
  if (props.canManageAll)
    return headersFull
  return headersFull.filter(h => !['employee_code', 'user', 'phone'].includes(h.key))
})

/**
 * تحديد الموقع بدقة عالية: getAccuratePosition تجمع عدة قراءات GPS وتختار الأدق
 * (يجب استدعاؤها مباشرة من click handler حتى تظهر نافذة إذن المتصفح).
 */

const search = ref(props.filters?.search || '')
const selectedStatus = ref(props.filters?.status || '')
const selectedEmployee = ref(props.filters?.user_id || '')
const dateFrom = ref(props.filters?.date_from || '')
const dateTo = ref(props.filters?.date_to || '')
const itemsPerPage = ref(props.attendances?.per_page || 15)
const page = ref((props.attendances?.current_page || 1) - 1)

watch(() => props.attendances?.current_page, (newPage) => {
  if (newPage)
    page.value = newPage - 1
})

const attendancesList = computed(() => props.attendances?.data ?? [])
const totalAttendances = computed(() => props.attendances?.total ?? 0)

function applyFilters(opts?: { page?: number; per_page?: number }) {
  const p = opts?.page ?? page.value
  const per = opts?.per_page ?? itemsPerPage.value
  router.get('/hr/attendance', {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    user_id: selectedEmployee.value || undefined,
    date_from: dateFrom.value || undefined,
    date_to: dateTo.value || undefined,
    page: p + 1,
    per_page: per,
  }, { preserveState: true, preserveScroll: true })
}

const debouncedApplyFilters = useDebounceFn(applyFilters, 400)

function updateOptions(options: any) {
  page.value = options.page - 1
  itemsPerPage.value = options.itemsPerPage
  applyFilters({ page: options.page - 1, per_page: options.itemsPerPage })
}

watch([search, selectedStatus, selectedEmployee, dateFrom, dateTo], () => {
  page.value = 0
  debouncedApplyFilters({ page: 0, per_page: itemsPerPage.value })
}, { immediate: false })

const getStatusColor = (status: string) => ({ present: 'success', absent: 'error', late: 'warning', incomplete: 'info', on_leave: 'info' }[status] || 'secondary')
const getStatusLabel = (status: string) => ({ present: 'حاضر', absent: 'غائب', late: 'متأخر', incomplete: 'غير مكتمل', on_leave: 'في إجازة' }[status] || 'غير محدد')

function canTurnIntoLeave(item: any): boolean {
  return item.status === 'absent' && hasPermission('hr.leaves.create')
    && (hasPermission('hr.leaves.view_all') || item.user_id === (inertiaPage.props as any).auth?.user?.id)
}

function coordsMapUrl(lat: number | null, lng: number | null): string | null {
  if (lat == null || lng == null)
    return null
  return `https://www.google.com/maps?q=${encodeURIComponent(String(lat))},${encodeURIComponent(String(lng))}`
}

function locationMapUrl(location: string | null | undefined): string | null {
  if (!location?.trim())
    return null
  const m = location.trim().match(/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/)
  return m ? `https://www.google.com/maps?q=${encodeURIComponent(m[1])},${encodeURIComponent(m[2])}` : null
}

const nowLabel = ref('')
let nowInterval: ReturnType<typeof setInterval> | null = null
function updateNowLabel() {
  const d = new Date()
  nowLabel.value = d.toLocaleDateString('ar-EG', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true })
}
onMounted(() => { updateNowLabel(); nowInterval = setInterval(updateNowLabel, 1000) })
onUnmounted(() => {
  if (nowInterval)
    clearInterval(nowInterval)
  if (liveTimer)
    clearInterval(liveTimer)
})

const todayLogsList = computed(() => (props.todayLogs || []) as TodayLogItem[])

const attendanceTotalPages = computed(() => {
  const per = itemsPerPage.value || 15
  const total = totalAttendances.value || 0
  return Math.max(1, Math.ceil(total / per))
})

function setAttendancePageFromPagination(oneBased: number) {
  page.value = oneBased - 1
  applyFilters({ page: oneBased - 1, per_page: itemsPerPage.value })
}

const hasAttendanceFilters = computed(() =>
  !!(String(search.value || '').trim() || selectedStatus.value || selectedEmployee.value
    || dateFrom.value || dateTo.value),
)

function resetAttendanceFilters() {
  search.value = ''
  selectedStatus.value = ''
  selectedEmployee.value = ''
  dateFrom.value = ''
  dateTo.value = ''
  page.value = 0
  router.get('/hr/attendance', {
    page: 1,
    per_page: itemsPerPage.value,
  }, { preserveState: true, preserveScroll: true })
}

const emptyAttendanceDescription = computed(() => {
  if (hasAttendanceFilters.value) {
    return 'لا توجد نتائج تطابق المرشحات الحالية. جرّب توسيع النطاق الزمني أو مسح المرشحات.'
  }
  if (!props.canManageAll) {
    return 'لم تُسجَّل لك أية أيام حضور بعد في هذا النطاق. استخدم أزرار تسجيل الحضور والانصراف أعلاه.'
  }
  return 'لم تُسجَّل أي حضور بعد في النظام. يمكنك إضافة سجل يدوياً عند توفر الصلاحية.'
})

const isPortalSelfOnly = computed(() => !props.canManageAll)
const pageHeadingTitle = computed(() =>
  isPortalSelfOnly.value ? 'حضوري وانصرافي' : 'الحضور والانصراف',
)
const pageHeadingSubtitle = computed(() =>
  isPortalSelfOnly.value
    ? 'تسجيل دقيق بالموقع (GPS)، ومتابعة جلسات اليوم وسجل أيامك — تظهر بياناتك أنت فقط.'
    : 'سجّل حضورك وانصرافك واطّلع على سجل اليوم والجدول الكامل',
)
const canSeeCompanyLiveMap = computed(() => hasPermission('hr.attendance.view_all'))

const snackbar = ref(false)
const snackbarMessage = ref('')
const snackbarColor = ref<'success' | 'error' | 'warning'>('success')
const checkInLoading = ref(false)
const checkOutLoading = ref(false)
const enableLocationLoading = ref(false)
const lastKnownLocation = ref<AccurateLocation | null>(null)
const canSelfCheckInOut = computed(() => hasPermission('hr.attendance.checkin') || hasPermission('hr.attendance.create'))
/** أي مستخدم يصل للصفحة لديه عادةً عرض الحضور — يظهر ملخص «وقت عملك اليوم» حتى بدون صلاحية تشيك إن */
const canViewAttendancePage = computed(() => hasPermission('hr.attendance.view'))

const inertiaPage = usePage()
const liveTick = ref(0)
let liveTimer: ReturnType<typeof setInterval> | null = null

const toMs = (value: string | null | undefined) => parseDate(value)?.getTime() ?? Number.NaN
const openTodayLog = computed(() => todayLogsList.value.find(l => l.check_in_at && !l.check_out_at) ?? null)

/** إجمالي ثواني العمل اليوم — يتحدّث كل ثانية عند وجود جلسة مفتوحة (من لحظة التشيك إن) */
const liveWorkedSecondsToday = computed(() => {
  void liveTick.value
  let sec = 0
  for (const log of todayLogsList.value) {
    if (!log.check_in_at)
      continue
    const start = toMs(log.check_in_at)
    if (Number.isNaN(start))
      continue
    const end = log.check_out_at ? toMs(log.check_out_at) : Date.now()
    sec += Math.max(0, (end - start) / 1000)
  }
  return Math.floor(sec)
})

watch(
  openTodayLog,
  (open) => {
    if (liveTimer) {
      clearInterval(liveTimer)
      liveTimer = null
    }
    if (open) {
      liveTimer = setInterval(() => {
        liveTick.value += 1
      }, 1000)
    }
  },
  { immediate: true },
)

const celebrationOpen = ref(false)
const celebrationPayload = ref<{ session_seconds: number; total_work_seconds_today: number } | null>(null)

watch(
  () => (inertiaPage.props as { flash?: { attendance_checkout_celebration?: unknown } }).flash?.attendance_checkout_celebration,
  (raw) => {
    if (raw && typeof raw === 'object' && 'session_seconds' in raw) {
      const o = raw as { session_seconds: number; total_work_seconds_today: number }
      celebrationPayload.value = {
        session_seconds: Number(o.session_seconds) || 0,
        total_work_seconds_today: Number(o.total_work_seconds_today) || 0,
      }
      celebrationOpen.value = true
    }
  },
  { immediate: true },
)

const firstCheckInLabel = computed(() => {
  const logs = todayLogsList.value.filter(l => l.check_in_at)
  if (!logs.length)
    return '—'
  const first = logs.reduce((a, b) =>
    toMs(a.check_in_at) <= toMs(b.check_in_at) ? a : b,
  )
  return formatTimeOnlyWithSeconds(first.check_in_at)
})

const lastCheckOutLabel = computed(() => {
  const closed = todayLogsList.value.filter(l => l.check_out_at)
  if (!closed.length)
    return '—'
  const last = closed.reduce((a, b) =>
    toMs(a.check_out_at) >= toMs(b.check_out_at) ? a : b,
  )
  return formatTimeOnlyWithSeconds(last.check_out_at)
})

function showSnackbar(message: string, color: 'success' | 'error' | 'warning' = 'success') {
  snackbarMessage.value = message
  snackbarColor.value = color
  snackbar.value = true
}

function enableLocation() {
  if (enableLocationLoading.value)
    return
  enableLocationLoading.value = true
  getAccuratePosition()
    .then((loc) => {
      lastKnownLocation.value = loc
      const quality = accuracyQualityLabel(loc.accuracy)
      showSnackbar(`تم تفعيل الموقع${quality ? ` — ${quality}` : ''}. يمكنك الآن تسجيل الحضور أو الانصراف.`, 'success')
    })
    .catch((err) => {
      showSnackbar(geoFailureMessage(err), 'error')
    })
    .finally(() => {
      enableLocationLoading.value = false
    })
}

function checkIn() {
  if (checkInLoading.value)
    return
  checkInLoading.value = true
  getAccuratePosition()
    .then((loc) => {
      lastKnownLocation.value = loc
      router.post('/hr/attendance/check-in', { location: loc.location, lat: loc.lat, lng: loc.lng, accuracy: loc.accuracy }, {
        preserveScroll: true,
        onSuccess: () => {
          liveTick.value += 1
        },
        onError: errors => showSnackbar(errors?.error ?? 'فشل تسجيل الحضور.', 'error'),
        onFinish: () => { checkInLoading.value = false },
      })
    })
    .catch((err) => {
      checkInLoading.value = false
      showSnackbar(geoFailureMessage(err), 'error')
    })
}

function checkOut() {
  if (checkOutLoading.value)
    return
  if (!(props.todayStatus?.can_check_out)) {
    showSnackbar('لا يوجد حضور مفتوح. سجّل الحضور أولاً ثم الانصراف.', 'warning')
    return
  }
  checkOutLoading.value = true
  getAccuratePosition()
    .then((loc) => {
      lastKnownLocation.value = loc
      router.post('/hr/attendance/check-out', { location: loc.location, lat: loc.lat, lng: loc.lng, accuracy: loc.accuracy }, {
        preserveScroll: true,
        onError: errors => showSnackbar(errors?.error ?? 'فشل تسجيل الانصراف.', 'error'),
        onFinish: () => { checkOutLoading.value = false },
      })
    })
    .catch((err) => {
      checkOutLoading.value = false
      showSnackbar(geoFailureMessage(err), 'error')
    })
}

function exportAttendance(format: ListExportFormat) {
  goListExport('/hr/attendance/export', format, {
    search: search.value || undefined,
    status: selectedStatus.value || undefined,
    user_id: selectedEmployee.value || undefined,
    date_from: dateFrom.value || undefined,
    date_to: dateTo.value || undefined,
  })
}

const { showConfirmDelete } = useDialog()

function deleteAttendance(attendanceId: number) {
  showConfirmDelete('هل أنت متأكد من حذف هذا السجل؟').then((ok) => {
    if (ok)
      router.delete(`/hr/attendance/${attendanceId}`, { preserveScroll: true, onSuccess: () => router.reload() })
  })
}

function formatTotalHours(minutes: number | null) {
  if (!minutes || minutes === 0)
    return '—'
  return formatMinutesToHoursMinutes(minutes)
}

function sessionDurationSeconds(log: TodayLogItem): number | null {
  if (!log.check_in_at || !log.check_out_at)
    return null
  return Math.max(0, Math.floor((toMs(log.check_out_at) - toMs(log.check_in_at)) / 1000))
}
</script>

<template>
  <Head :title="pageHeadingTitle" />

  <div class="inertia-hr-page attendance-page" dir="rtl" :class="{ 'attendance-page--portal-self': isPortalSelfOnly }">
    <!-- عنوان الصفحة -->
    <AppPageHeader
      variant="gradient"
      :title="pageHeadingTitle"
      icon="tabler-clock"
      class="mb-4 mb-md-5"
    >
      <template #actions>
        <div class="d-flex flex-wrap gap-2 align-center">
          <VBtn
            v-if="canSeeCompanyLiveMap"
            variant="tonal"
            color="white"
            size="default"
            prepend-icon="tabler-map-pins"
            class="attend-header-btn"
            @click="router.visit('/hr/attendance/live-map')"
          >
            <span class="attend-header-btn__label">خريطة مباشرة</span>
          </VBtn>
          <VBtn
            v-if="hasPermission('hr.attendance.create')"
            color="white"
            size="default"
            prepend-icon="tabler-plus"
            class="attend-header-btn attend-header-btn--primary"
            @click="router.visit('/hr/attendance/create')"
          >
            <span class="attend-header-btn__label">إضافة سجل</span>
          </VBtn>
        </div>
      </template>
    </AppPageHeader>

    <!-- تنبيهات -->
    <VAlert v-if="$page.props.flash?.success" type="success" variant="tonal" closable class="mb-4">
      {{ $page.props.flash.success }}
    </VAlert>
    <VAlert v-if="$page.props.errors?.error" type="error" variant="tonal" closable class="mb-4">
      {{ $page.props.errors.error }}
    </VAlert>

    <VAlert v-if="todayWorkSite" type="info" variant="tonal" icon="tabler-map-pin" class="mb-4">
      لوكيشن اليوم: سجّل الحضور والانصراف من «{{ todayWorkSite }}» فقط.
    </VAlert>

    <!-- القسم الأول: الوقت + الموقع + أزرار التشيك إن/أوت -->
    <section class="attendance-hero">
      <div class="hero-time-block">
        <span class="hero-time-label">التاريخ والوقت الحالي</span>
        <p class="hero-time-value">
          {{ nowLabel }}
        </p>
      </div>
      <div class="hero-location-block">
        <span class="hero-location-label">الموقع الحالي</span>
        <template v-if="lastKnownLocation">
          <a
            :href="coordsMapUrl(lastKnownLocation.lat, lastKnownLocation.lng) ?? '#'"
            target="_blank"
            rel="noopener noreferrer"
            class="hero-location-link"
          >
            <VIcon icon="tabler-map-pin" size="20" />
            {{ lastKnownLocation.lat.toFixed(5) }}، {{ lastKnownLocation.lng.toFixed(5) }} — فتح الخريطة
          </a>
          <span v-if="lastKnownLocation.accuracy > 0" class="hero-location-accuracy">
            {{ accuracyQualityLabel(lastKnownLocation.accuracy) }}
          </span>
        </template>
        <span v-else class="hero-location-placeholder">تفعيل الموقع أو تسجيل حضور/انصراف لعرض الموقع</span>
      </div>
      <div class="hero-actions">
        <VBtn
          v-if="canSelfCheckInOut"
          color="secondary"
          variant="tonal"
          :loading="enableLocationLoading"
          prepend-icon="tabler-map-pin"
          class="hero-btn"
          @click="enableLocation"
        >
          تفعيل الموقع
        </VBtn>
        <VBtn
          v-if="canSelfCheckInOut"
          color="success"
          :loading="checkInLoading"
          :disabled="checkOutLoading"
          prepend-icon="tabler-login-2"
          class="hero-btn"
          @click="checkIn"
        >
          {{ todayLogsList.length ? 'حضور جديد (جلسة إضافية)' : 'تسجيل حضور' }}
        </VBtn>
        <VBtn
          v-if="canSelfCheckInOut"
          color="warning"
          :loading="checkOutLoading"
          :disabled="checkInLoading || (todayStatus && !todayStatus.can_check_out)"
          prepend-icon="tabler-logout-2"
          class="hero-btn"
          @click="checkOut"
        >
          تسجيل انصراف
        </VBtn>
      </div>
    </section>

    <!-- ملخص وقت العمل اليوم — يحدّث كل ثانية بعد التشيك إن (12 ساعة) -->
    <section v-if="canViewAttendancePage" class="work-today-summary">
      <VCard class="work-today-summary__card" rounded="xl" elevation="0" variant="flat">
        <VCardText class="pa-5">
          <div class="work-today-summary__head">
            <div>
              <h2 class="work-today-summary__title">
                <VIcon icon="tabler-hourglass-high" class="me-2" />
                وقت عملك اليوم
              </h2>
              <p class="work-today-summary__sub text-medium-emphasis mb-0">
                إجمالي وقت العمل محسوب من جلسات الحضور والانصراف — يبدأ العدّ فور التشيك إن.
              </p>
            </div>
            <VChip v-if="openTodayLog" color="success" variant="tonal" size="small" class="work-today-summary__live-chip">
              <span class="work-today-summary__pulse" />
              جلسة نشطة
            </VChip>
          </div>

          <div class="work-today-summary__clock-wrap">
            <div class="work-today-summary__clock" aria-live="polite">
              {{ formatClockHMSFromSeconds(liveWorkedSecondsToday) }}
            </div>
            <div class="work-today-summary__clock-caption text-medium-emphasis">
              {{ formatDurationFromSeconds(liveWorkedSecondsToday) }}
            </div>
            <DsEmptyState
              v-if="!todayLogsList.length"
              compact
              :premium="false"
              class="work-today-summary__empty-hint mt-2"
              title="لا جلسات حضور اليوم"
              description="يبدأ احتساب وقت العمل بعد أول تسجيل حضور."
              icon="tabler-clock"
            />
          </div>

          <VDivider class="my-4" />

          <div class="work-today-summary__grid">
            <div class="work-today-summary__stat">
              <span class="work-today-summary__stat-label">أول حضور</span>
              <span class="work-today-summary__stat-value">{{ firstCheckInLabel }}</span>
            </div>
            <div class="work-today-summary__stat">
              <span class="work-today-summary__stat-label">آخر انصراف</span>
              <span class="work-today-summary__stat-value">{{ lastCheckOutLabel }}</span>
            </div>
          </div>
        </VCardText>
      </VCard>
    </section>

    <!-- سجل حضور اليوم — تفاصيل كاملة: حضر إمتى، تشيك إن الساعة واللوكيشن، تشيك أوت الساعة واللوكيشن -->
    <section class="attendance-today-log">
      <h2 class="section-title">
        <VIcon icon="tabler-clock-record" size="24" />
        سجل حضور اليوم
      </h2>
      <p class="section-desc">
        كل جلسة حضور وانصراف مع الوقت والموقع.
        <template v-if="canSeeCompanyLiveMap">
          بعد تسجيل الانصراف لن يظهر موقفك على خريطة الحضور المباشر للإدارة.
        </template>
      </p>

      <div v-if="todayLogsList.length" class="sessions-cards">
        <VCard
          v-for="(log, idx) in todayLogsList"
          :key="log.id"
          class="session-card"
          :class="{ 'session-open': !log.check_out_at }"
          variant="outlined"
          elevation="0"
        >
          <VCardText class="session-card-body">
            <div class="session-header">
              <span class="session-num">الجلسة {{ idx + 1 }}</span>
              <VChip v-if="!log.check_out_at" color="warning" size="x-small" variant="tonal">
                جلسة مفتوحة
              </VChip>
              <VChip
                v-else-if="sessionDurationSeconds(log) != null"
                color="primary"
                size="x-small"
                variant="outlined"
                class="ms-1"
              >
                {{ formatDurationFromSeconds(sessionDurationSeconds(log)!) }}
              </VChip>
            </div>
            <div class="session-details">
              <div class="detail-row check-in-row">
                <div class="detail-label">
                  <VIcon icon="tabler-login-2" size="18" class="text-success" />
                  تشيك إن
                </div>
                <div class="detail-content">
                  <span v-if="log.check_in_at" class="detail-datetime">{{ formatDateTime(log.check_in_at) }}</span>
                  <span v-else class="detail-time">—</span>
                  <a
                    v-if="log.check_in_lat != null && log.check_in_lng != null"
                    :href="coordsMapUrl(log.check_in_lat, log.check_in_lng) ?? '#'"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="detail-map-link"
                  >
                    <VIcon icon="tabler-map-pin" size="16" />
                    موقع الحضور على الخريطة
                  </a>
                  <span v-else class="detail-no-loc">—</span>
                </div>
              </div>
              <div class="detail-row check-out-row">
                <div class="detail-label">
                  <VIcon icon="tabler-logout-2" size="18" class="text-warning" />
                  تشيك أوت
                </div>
                <div class="detail-content">
                  <template v-if="log.check_out_at">
                    <span class="detail-datetime">{{ formatDateTime(log.check_out_at) }}</span>
                    <a
                      v-if="log.check_out_lat != null && log.check_out_lng != null"
                      :href="coordsMapUrl(log.check_out_lat, log.check_out_lng) ?? '#'"
                      target="_blank"
                      rel="noopener noreferrer"
                      class="detail-map-link"
                    >
                      <VIcon icon="tabler-map-pin" size="16" />
                      موقع الانصراف على الخريطة
                    </a>
                    <span v-else class="detail-no-loc">—</span>
                  </template>
                  <span v-else class="detail-open">
                    لم يُسجّل انصراف بعد
                    <template v-if="canSeeCompanyLiveMap"> — يظهر على خريطة الحضور المباشر للإدارة حتى التشيك أوت</template>
                  </span>
                </div>
              </div>
            </div>
          </VCardText>
        </VCard>
      </div>
      <VCard v-else class="empty-sessions" variant="tonal" color="secondary">
        <VCardText class="py-6">
          <DsEmptyState
            compact
            :premium="false"
            title="لا جلسات لهذا اليوم"
            description="استخدم «تسجيل حضور» ثم «تسجيل انصراف» — يمكن تكرار ذلك أكثر من مرة في اليوم."
            icon="tabler-clock-record"
          />
        </VCardText>
      </VCard>

      <VBtn
        v-if="canSeeCompanyLiveMap"
        variant="tonal"
        color="primary"
        size="small"
        class="mt-4"
        @click="router.visit('/hr/attendance/live-map')"
      >
        <VIcon icon="tabler-map-pins" start size="18" />
        خريطة الحضور المباشر
      </VBtn>
    </section>

    <!-- جدول سجلات الحضور (مع الفلاتر) -->
    <section class="attendance-table-section">
      <VCard class="table-card">
        <VCardText class="table-toolbar">
          <h2 class="section-title-inline">
            {{ isPortalSelfOnly ? 'سجل أيام حضوري' : 'سجلات الحضور' }}
          </h2>
          <div class="toolbar-actions">
            <AppTextField
              v-model="search"
              placeholder="بحث..."
              density="compact"
              hide-details
              class="search-field"
              prepend-inner-icon="tabler-search"
            />
            <AppSelect
              v-if="canManageAll && users?.length"
              v-model="selectedEmployee"
              :items="[{ title: 'كل الموظفين', value: '' }, ...(users.map(u => ({ title: u.name + (u.employee_code ? ` (${u.employee_code})` : ''), value: String(u.id) })))]"
              density="compact"
              hide-details
              placeholder="الموظف"
              class="filter-select employee-select"
            />
            <AppDateTimePicker
              v-model="dateFrom"
              density="compact"
              hide-details
              placeholder="من تاريخ"
              class="filter-date"
            />
            <AppDateTimePicker
              v-model="dateTo"
              density="compact"
              hide-details
              placeholder="إلى تاريخ"
              class="filter-date"
            />
            <AppSelect
              v-model="selectedStatus"
              :items="[{ title: 'الكل', value: '' }, { title: 'حاضر', value: 'present' }, { title: 'غائب', value: 'absent' }, { title: 'متأخر', value: 'late' }]"
              density="compact"
              hide-details
              placeholder="الحالة"
              class="filter-select"
            />
            <VMenu v-if="!selfAttendanceOnly && hasPermission('hr.attendance.export')">
              <template #activator="{ props: menuProps }">
                <VBtn v-bind="menuProps" variant="tonal" color="secondary" size="small">
                  <VIcon icon="tabler-download" />
                  تصدير
                </VBtn>
              </template>
              <VList>
                <VListItem @click="exportAttendance('pdf')">
                  <VListItemTitle>PDF</VListItemTitle>
                </VListItem>
                <VListItem @click="exportAttendance('excel')">
                  <VListItemTitle>Excel</VListItemTitle>
                </VListItem>
                <VListItem @click="exportAttendance('csv')">
                  <VListItemTitle>CSV</VListItemTitle>
                </VListItem>
                <VListItem @click="exportAttendance('print')">
                  <VListItemTitle>طباعة</VListItemTitle>
                </VListItem>
              </VList>
            </VMenu>
            <VBtn
              v-if="hasPermission('hr.attendance.create')"
              prepend-icon="tabler-plus"
              size="small"
              @click="router.visit('/hr/attendance/create')"
            >
              إضافة سجل
            </VBtn>
          </div>
        </VCardText>
        <VDivider />

        <!-- موبايل: بطاقات بدل الجدول (920px وأقل — نفس breakpoint السايدبار) -->
        <div class="attendance-mobile-records pa-3">
          <template v-if="attendancesList.length">
            <VCard
              v-for="item in attendancesList"
              :key="item.id"
              variant="outlined"
              class="attendance-mobile-card mb-3"
              elevation="0"
            >
              <VCardText class="pa-3">
                <div class="d-flex align-center justify-space-between gap-2 mb-2">
                  <span v-if="canManageAll" class="text-body-2 font-weight-bold text-truncate">{{ item.user?.name || '—' }}<span v-if="item.user?.employee_code" class="text-caption text-disabled ms-2">{{ item.user.employee_code }}</span></span>
                  <span v-else class="text-body-2 font-weight-bold text-primary">يوم عملك</span>
                  <VChip :color="getStatusColor(item.status)" size="small" variant="tonal">
                    {{ getStatusLabel(item.status) }}
                  </VChip>
                </div>
                <div v-if="canManageAll && (item.user?.email || item.user?.phone)" class="d-flex flex-wrap gap-x-3 text-caption text-medium-emphasis mb-2">
                  <span v-if="item.user.email">{{ item.user.email }}</span>
                  <bdi v-if="item.user.phone" dir="ltr">{{ item.user.phone }}</bdi>
                </div>
                <div class="attendance-mobile-card__grid text-caption text-medium-emphasis">
                  <div><span class="font-weight-medium text-high-emphasis">التاريخ</span> {{ formatDate(item.date) }}</div>
                  <div><span class="font-weight-medium text-high-emphasis">الحضور</span> {{ formatTimeOnly(item.check_in) }}</div>
                  <div><span class="font-weight-medium text-high-emphasis">الانصراف</span> {{ formatTimeOnly(item.check_out) }}</div>
                  <div><span class="font-weight-medium text-high-emphasis">المدة</span> {{ formatTotalHours(item.total_hours) }}</div>
                </div>
                <div class="d-flex align-center justify-space-between mt-3 flex-wrap gap-2">
                  <a
                    v-if="locationMapUrl(item.check_in_location || item.check_out_location)"
                    :href="locationMapUrl(item.check_in_location || item.check_out_location) ?? '#'"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="text-primary text-decoration-none text-caption"
                  >
                    <VIcon icon="tabler-map-pin" size="18" class="me-1" />
                    الخريطة
                  </a>
                  <span v-else class="text-caption text-disabled">بدون موقع</span>
                  <div class="d-flex gap-1">
                    <VBtn v-if="canTurnIntoLeave(item)" size="small" variant="tonal" color="info" @click="router.visit(`/hr/leaves/create?attendance=${item.id}`)">
                      تحويل لإجازة
                    </VBtn>
                    <VBtn icon size="small" variant="tonal" color="primary" @click="router.visit(`/hr/attendance/${item.id}`)">
                      <VIcon size="20" icon="tabler-eye" />
                    </VBtn>
                    <VBtn v-if="hasPermission('hr.attendance.edit')" icon size="small" variant="tonal" @click="router.visit(`/hr/attendance/${item.id}/edit`)">
                      <VIcon size="20" icon="tabler-edit" />
                    </VBtn>
                    <VBtn v-if="hasPermission('hr.attendance.edit')" icon size="small" variant="tonal" color="error" @click="deleteAttendance(item.id)">
                      <VIcon size="20" icon="tabler-trash" />
                    </VBtn>
                  </div>
                </div>
              </VCardText>
            </VCard>
            <div v-if="attendanceTotalPages > 1" class="d-flex justify-center pb-2">
              <CrmPagination
                :model-value="page + 1"
                :length="attendanceTotalPages"
                @update:model-value="setAttendancePageFromPagination"
              />
            </div>
          </template>
          <DsEmptyState
            v-else
            compact
            title="لا توجد سجلات حضور"
            :description="emptyAttendanceDescription"
            icon="tabler-clock"
          >
            <VBtn
              v-if="hasAttendanceFilters"
              variant="tonal"
              color="secondary"
              @click="resetAttendanceFilters"
            >
              مسح المرشحات
            </VBtn>
            <VBtn
              v-else-if="hasPermission('hr.attendance.create')"
              color="primary"
              prepend-icon="tabler-plus"
              @click="router.visit('/hr/attendance/create')"
            >
              إضافة سجل
            </VBtn>
          </DsEmptyState>
        </div>

        <div class="attendance-desktop-table">
          <VDataTableServer
            v-model:items-per-page="itemsPerPage"
            :page="page + 1" @update:page="(v: number) => page = v - 1"
            :headers="headers"
            :items="attendancesList"
            :items-length="totalAttendances"
            item-value="id"
            class="attendance-datatable"
            @update:options="updateOptions"
          >
            <template #item.employee_code="{ item }">
              <span class="text-no-wrap">{{ item.user?.employee_code || '—' }}</span>
            </template>
            <template #item.user="{ item }">
              {{ item.user?.name || '—' }}
              <div v-if="item.user?.email" class="text-caption text-disabled">
                {{ item.user?.email }}
              </div>
            </template>
            <template #item.phone="{ item }">
              <bdi dir="ltr" class="text-no-wrap">{{ item.user?.phone || '—' }}</bdi>
            </template>
            <template #item.date="{ item }">
              {{ formatDate(item.date) }}
            </template>
            <template #item.check_in="{ item }">
              {{ formatTimeOnly(item.check_in) }}
            </template>
            <template #item.check_out="{ item }">
              {{ formatTimeOnly(item.check_out) }}
            </template>
            <template #item.total_hours="{ item }">
              {{ formatTotalHours(item.total_hours) }}
            </template>
            <template #item.status="{ item }">
              <VChip :color="getStatusColor(item.status)" size="small" variant="tonal">
                {{ getStatusLabel(item.status) }}
              </VChip>
            </template>
            <template #item.location_approved="{ item }">
              <a
                v-if="locationMapUrl(item.check_in_location || item.check_out_location)"
                :href="locationMapUrl(item.check_in_location || item.check_out_location) ?? '#'"
                target="_blank"
                rel="noopener noreferrer"
                class="location-cell-link"
              >
                <VIcon icon="tabler-map-pin" size="20" />
              </a>
              <VIcon v-else icon="tabler-map-pin-off" size="20" class="text-medium-emphasis" />
            </template>
            <template #item.actions="{ item }">
              <div class="actions-cell">
                <VBtn v-if="canTurnIntoLeave(item)" size="small" variant="tonal" color="info" @click="router.visit(`/hr/leaves/create?attendance=${item.id}`)">
                  تحويل لإجازة
                </VBtn>
                <VTooltip text="عرض" location="top">
                  <template #activator="{ props: tipProps }">
                    <VBtn v-bind="tipProps" icon size="small" variant="text" @click="router.visit(`/hr/attendance/${item.id}`)">
                      <VIcon size="20" icon="tabler-eye" />
                    </VBtn>
                  </template>
                </VTooltip>
                <VTooltip v-if="hasPermission('hr.attendance.edit')" text="تعديل" location="top">
                  <template #activator="{ props: tipProps }">
                    <VBtn v-bind="tipProps" icon size="small" variant="text" @click="router.visit(`/hr/attendance/${item.id}/edit`)">
                      <VIcon size="20" icon="tabler-edit" />
                    </VBtn>
                  </template>
                </VTooltip>
                <VTooltip v-if="hasPermission('hr.attendance.edit')" text="حذف" location="top">
                  <template #activator="{ props: tipProps }">
                    <VBtn v-bind="tipProps" icon size="small" color="error" variant="text" @click="deleteAttendance(item.id)">
                      <VIcon size="20" icon="tabler-trash" />
                    </VBtn>
                  </template>
                </VTooltip>
              </div>
            </template>

            <template #no-data>
              <DsEmptyState
                compact
                title="لا توجد سجلات حضور"
                :description="emptyAttendanceDescription"
                icon="tabler-clock"
              >
                <VBtn
                  v-if="hasAttendanceFilters"
                  variant="tonal"
                  color="secondary"
                  @click="resetAttendanceFilters"
                >
                  مسح المرشحات
                </VBtn>
                <VBtn
                  v-else-if="hasPermission('hr.attendance.create')"
                  color="primary"
                  prepend-icon="tabler-plus"
                  @click="router.visit('/hr/attendance/create')"
                >
                  إضافة سجل
                </VBtn>
              </DsEmptyState>
            </template>
          </VDataTableServer>
        </div>
      </VCard>
    </section>

    <!-- احتفال بعد الانصراف -->
    <VDialog v-model="celebrationOpen" max-width="440" persistent transition="dialog-bottom-transition">
      <VCard v-if="celebrationPayload" class="attendance-celebration-card overflow-hidden" rounded="xl">
        <div class="attendance-celebration-card__banner">
          <div class="attendance-celebration-card__confetti" aria-hidden="true" />
          <VIcon icon="tabler-rosette-discount-check" size="56" class="attendance-celebration-card__icon" />
        </div>
        <VCardText class="pt-6 pb-2 text-center">
          <h3 class="text-h6 font-weight-bold mb-2">
            أحسنت!
          </h3>
          <p class="text-body-2 text-medium-emphasis mb-4">
            أنهيت جلسة عمل بمدة
            <strong class="text-high-emphasis">{{ formatDurationFromSeconds(celebrationPayload.session_seconds) }}</strong>.
            إجمالي يومك حتى الآن:
            <strong class="text-primary">{{ formatDurationFromSeconds(celebrationPayload.total_work_seconds_today) }}</strong>.
          </p>
          <p class="text-caption text-medium-emphasis mb-0">
            شكراً لجهدك — راحة سعيدة!
          </p>
        </VCardText>
        <VCardActions class="justify-center pb-5">
          <VBtn color="primary" variant="flat" size="large" rounded="lg" @click="celebrationOpen = false">
            متابعة
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VSnackbar v-model="snackbar" :color="snackbarColor" location="top center" :timeout="4000">
      {{ snackbarMessage }}
    </VSnackbar>
  </div>
</template>

<style lang="scss" scoped>
// —— متغيرات التصميم ——
$radius-sm: 10px;
$radius-md: 14px;
$radius-lg: 18px;
$radius-xl: 22px;
$shadow-card: 0 2px 8px rgba(0, 0, 0, 0.06);
$shadow-card-hover: 0 4px 16px rgba(0, 0, 0, 0.08);

.attendance-page {
  padding: 0.5rem;
  padding-bottom: 2rem;
  width: 100%;
  max-width: 100%;
  min-height: 100%;
  box-sizing: border-box;
  min-width: 0;

  @media (min-width: 360px) { padding: 0.75rem; padding-bottom: 2rem; }
  @media (min-width: 480px) { padding: 1rem; padding-bottom: 2.5rem; }
  @media (min-width: 600px) { padding: 1.25rem; }
  @media (min-width: 768px) { padding: 1.5rem; }
  @media (min-width: 960px) { padding: 1.5rem 1.75rem; }
  @media (min-width: 1280px) { padding: 1.75rem 2rem; }
  @media (min-width: 1300px) { padding: 2rem 2.5rem; }
}

/** وضع الموظف/مدير الفرع: حضور ذاتي فقط — تمييز بصري خفيف للهيرو */
.attendance-page--portal-self .attendance-hero {
  border-width: 2px;
  border-color: rgba(var(--v-theme-primary), 0.28);
  box-shadow: 0 4px 20px rgba(var(--v-theme-primary), 0.08);
}

// عنوان الصفحة — replaced with AppPageHeader
.attend-header-btn {
  border-radius: 10px;
  min-height: 44px;
  transition: transform 0.15s ease, box-shadow 0.2s ease;
  &:active { transform: scale(0.98); }
  @media (max-width: 374px) {
    .attend-header-btn__label { display: none; }
    padding-inline: 12px;
  }
}

.attend-header-btn--primary {
  font-weight: 600;
  color: rgb(var(--v-theme-primary)) !important;
}

// تنبيهات
.attendance-page :deep(.mb-4) {
  border-radius: $radius-md;
}

// —— ملخص وقت العمل اليوم ——
.work-today-summary {
  margin-bottom: 1.5rem;
}
.work-today-summary__card {
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-primary), 0.08) 0%,
    rgba(var(--v-theme-surface), 1) 45%,
    rgba(var(--v-theme-success), 0.06) 100%
  );
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  box-shadow: $shadow-card;
}
.work-today-summary__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 1rem;
  flex-wrap: wrap;
}
.work-today-summary__title {
  font-size: 1.1rem;
  font-weight: 700;
  margin: 0 0 0.35rem 0;
  display: flex;
  align-items: center;
}
.work-today-summary__sub {
  font-size: 0.85rem;
  line-height: 1.45;
}
.work-today-summary__live-chip {
  align-self: center;
}
.work-today-summary__pulse {
  display: inline-block;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: rgb(var(--v-theme-success));
  margin-inline-end: 6px;
  animation: attendance-pulse 1.2s ease-in-out infinite;
}
@keyframes attendance-pulse {
  0%,
  100% {
    opacity: 1;
    transform: scale(1);
  }
  50% {
    opacity: 0.5;
    transform: scale(1.15);
  }
}
.work-today-summary__clock-wrap {
  text-align: center;
  margin-top: 1rem;
}
.work-today-summary__clock {
  font-size: clamp(2rem, 6vw, 3rem);
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  letter-spacing: 0.04em;
  color: rgb(var(--v-theme-primary));
  line-height: 1.1;
}
.work-today-summary__clock-caption {
  font-size: 0.95rem;
  margin-top: 0.35rem;
}
.work-today-summary__grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 1rem;
}
@media (max-width: 400px) {
  .work-today-summary__grid {
    grid-template-columns: 1fr;
  }
}
.work-today-summary__stat {
  padding: 0.75rem 1rem;
  border-radius: $radius-md;
  background: rgba(var(--v-theme-surface-variant), 0.35);
}
.work-today-summary__stat-label {
  display: block;
  font-size: 0.72rem;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: rgba(var(--v-theme-on-surface), 0.6);
  margin-bottom: 0.25rem;
  font-weight: 600;
}
.work-today-summary__stat-value {
  font-size: 1rem;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.detail-datetime {
  display: block;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
  color: rgb(var(--v-theme-on-surface));
}

// احتفال الانصراف
.attendance-celebration-card__banner {
  position: relative;
  padding: 2rem 1rem 1.25rem;
  background: linear-gradient(145deg, rgb(var(--v-theme-primary)) 0%, rgb(var(--v-theme-success)) 100%);
  text-align: center;
  overflow: hidden;
}
.attendance-celebration-card__icon {
  color: #fff;
  filter: drop-shadow(0 4px 12px rgba(0, 0, 0, 0.2));
  animation: celebration-pop 0.6s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
@keyframes celebration-pop {
  from {
    transform: scale(0.3) rotate(-12deg);
    opacity: 0;
  }
  to {
    transform: scale(1) rotate(0);
    opacity: 1;
  }
}
.attendance-celebration-card__confetti {
  position: absolute;
  inset: 0;
  background-image:
    radial-gradient(circle at 20% 30%, rgba(255, 255, 255, 0.35) 0 2px, transparent 3px),
    radial-gradient(circle at 80% 20%, rgba(255, 255, 255, 0.25) 0 2px, transparent 3px),
    radial-gradient(circle at 50% 80%, rgba(255, 255, 255, 0.2) 0 2px, transparent 3px);
  animation: confetti-drift 4s linear infinite;
  pointer-events: none;
}
@keyframes confetti-drift {
  from {
    transform: translateY(0);
  }
  to {
    transform: translateY(-8px);
  }
}

// —— الهيرو (الوقت + الموقع + أزرار) ——
.attendance-hero {
  display: grid;
  gap: 1rem;
  padding: 1rem;
  border-radius: $radius-lg;
  background: rgb(var(--v-theme-surface));
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  margin-bottom: 1.5rem;
  box-shadow: $shadow-card;
  grid-template-columns: 1fr;
  grid-template-rows: auto auto auto;

  @media (min-width: 360px) { padding: 1.15rem; }
  @media (min-width: 480px) { padding: 1.25rem; gap: 1.1rem; }
  @media (min-width: 600px) {
    grid-template-columns: 1fr 1fr;
    grid-template-rows: auto auto;
    padding: 1.35rem;
    gap: 1.25rem;
    .hero-actions { grid-column: 1 / -1; }
  }
  @media (min-width: 960px) {
    grid-template-columns: minmax(200px, 1fr) minmax(220px, 1.2fr) auto;
    grid-template-rows: 1fr;
    align-items: center;
    gap: 1.5rem;
    padding: 1.5rem 1.75rem;
    .hero-actions { grid-column: auto; }
  }
  @media (min-width: 1300px) {
    padding: 1.75rem 2rem;
    gap: 2rem;
  }

  .hero-time-label,
  .hero-location-label {
    font-size: 0.7rem;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: rgba(var(--v-theme-on-surface), 0.65);
    display: block;
    margin-bottom: 0.3rem;
    font-weight: 600;
  }
  @media (min-width: 480px) {
    .hero-time-label, .hero-location-label { font-size: 0.75rem; }
  }

  .hero-time-value {
    font-size: 0.95rem;
    font-weight: 700;
    margin: 0;
    color: rgb(var(--v-theme-primary));
    font-variant-numeric: tabular-nums;
    line-height: 1.35;
    word-break: break-word;
  }
  @media (min-width: 480px) { .hero-time-value { font-size: 1.05rem; } }
  @media (min-width: 600px) { .hero-time-value { font-size: 1.1rem; } }
  @media (min-width: 960px) { .hero-time-value { font-size: 1.15rem; } }

  .hero-location-link {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    color: rgb(var(--v-theme-success));
    text-decoration: none;
    font-size: 0.8rem;
    word-break: normal;
    overflow-wrap: anywhere;
    padding: 0.2rem 0;
    &:hover { text-decoration: underline; opacity: 0.9; }
  }
  @media (min-width: 480px) { .hero-location-link { font-size: 0.875rem; word-break: normal; } }

  .hero-location-accuracy {
    display: block;
    font-size: 0.72rem;
    color: rgba(var(--v-theme-on-surface), 0.6);
    line-height: 1.4;
  }

  .hero-location-placeholder {
    font-size: 0.8rem;
    color: rgba(var(--v-theme-on-surface), 0.55);
    line-height: 1.4;
  }
  @media (min-width: 480px) { .hero-location-placeholder { font-size: 0.875rem; } }

  .hero-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    align-items: stretch;
  }
  .hero-btn {
    min-height: 44px; // هدف لمس مريح على الموبايل
    min-width: 0;
    flex: 1 1 auto;
    @media (max-width: 599px) {
      flex: 1 1 100%;
      min-width: 0;
    }
    @media (min-width: 600px) {
      min-width: 140px;
      flex: 0 1 auto;
    }
    @media (min-width: 960px) {
      min-width: 150px;
    }
  }
}

// —— سجل حضور اليوم ——
.attendance-today-log {
  margin-bottom: 1.75rem;
  .section-title {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 1rem;
    font-weight: 700;
    margin: 0 0 0.35rem 0;
    color: rgb(var(--v-theme-on-surface));
  }
  @media (min-width: 480px) { .section-title { font-size: 1.1rem; } }
  @media (min-width: 768px) { .section-title { font-size: 1.2rem; } }

  .section-desc {
    font-size: 0.78rem;
    color: rgba(var(--v-theme-on-surface), 0.7);
    margin: 0 0 1rem 0;
    line-height: 1.5;
  }
  @media (min-width: 480px) { .section-desc { font-size: 0.8rem; } }
}

.sessions-cards {
  display: flex;
  flex-direction: column;
  gap: 0.85rem;
}
@media (min-width: 600px) { .sessions-cards { gap: 1rem; } }

.session-card {
  border-radius: $radius-md;
  overflow: hidden;
  transition: box-shadow 0.2s ease, border-color 0.2s ease;
  &.session-open {
    border-color: rgba(var(--v-theme-warning), 0.5);
    background: rgba(var(--v-theme-warning), 0.05);
    box-shadow: 0 0 0 1px rgba(var(--v-theme-warning), 0.15);
  }
  .session-card-body { padding: 1rem; }
  @media (min-width: 480px) { .session-card-body { padding: 1.15rem; } }
  @media (min-width: 768px) { .session-card-body { padding: 1.25rem; } }

  .session-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 0.85rem;
    padding-bottom: 0.6rem;
    border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  }
  .session-num { font-weight: 600; font-size: 0.88rem; }
  @media (min-width: 480px) { .session-num { font-size: 0.9rem; } }

  .session-details { display: flex; flex-direction: column; gap: 0.85rem; }
  .detail-row {
    display: grid;
    gap: 0.5rem;
    grid-template-columns: 1fr;
    @media (min-width: 400px) { grid-template-columns: 110px 1fr; align-items: start; }
    @media (min-width: 480px) { grid-template-columns: 120px 1fr; }
  }
  .detail-label {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.78rem;
    font-weight: 600;
    color: rgba(var(--v-theme-on-surface), 0.85);
  }
  @media (min-width: 480px) { .detail-label { font-size: 0.8rem; } }

  .detail-content {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    font-size: 0.85rem;
  }
  @media (min-width: 480px) { .detail-content { font-size: 0.875rem; } }

  .detail-time { font-weight: 700; font-variant-numeric: tabular-nums; }
  .detail-date { color: rgba(var(--v-theme-on-surface), 0.7); font-size: 0.78rem; }
  .detail-map-link {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    color: rgb(var(--v-theme-primary));
    text-decoration: none;
    font-size: 0.78rem;
    padding: 0.15rem 0;
    &:hover { text-decoration: underline; }
  }
  @media (min-width: 480px) { .detail-map-link { font-size: 0.8rem; } }
  .detail-no-loc { color: rgba(var(--v-theme-on-surface), 0.5); }
  .detail-open { color: rgb(var(--v-theme-warning)); font-size: 0.78rem; line-height: 1.4; }
}

.empty-sessions {
  border-radius: $radius-md;
  text-align: center;
  padding: 1.25rem 1rem;
  color: rgba(var(--v-theme-on-surface), 0.8);
  font-size: 0.85rem;
  line-height: 1.5;
}
@media (min-width: 480px) { .empty-sessions { padding: 1.5rem; font-size: 0.9rem; } }

.attendance-today-log .mt-4 {
  min-height: 40px;
}

// —— جدول سجلات الحضور ——
.attendance-table-section {
  .table-card {
    border-radius: $radius-lg;
    overflow: hidden;
    box-shadow: $shadow-card;
    border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  }

  .table-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
    padding: 1rem;
  }
  @media (min-width: 480px) { .table-toolbar { padding: 1.1rem; gap: 0.85rem; } }
  @media (min-width: 768px) { .table-toolbar { padding: 1.25rem; gap: 1rem; } }

  .section-title-inline {
    font-size: 0.95rem;
    font-weight: 700;
    margin: 0;
    flex: 1 1 100%;
    width: 100%;
  }
  @media (min-width: 600px) {
    .section-title-inline { font-size: 1rem; flex: 1 1 auto; width: auto; }
  }

  .toolbar-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    width: 100%;
  }
  @media (min-width: 600px) { .toolbar-actions { width: auto; } }

  .search-field {
    flex: 1 1 100%;
    min-width: 0;
    max-width: none;
  }
  @media (min-width: 480px) {
    .search-field { flex: 0 1 auto; max-width: 200px; min-width: 130px; }
  }
  @media (min-width: 768px) { .search-field { max-width: 220px; } }

  .filter-select, .filter-date {
    flex: 1 1 calc(50% - 0.25rem);
    min-width: 0;
    max-width: none;
  }
  @media (min-width: 480px) {
    .filter-select { flex: 0 1 auto; max-width: 160px; min-width: 100px; }
    .filter-date { flex: 0 1 auto; max-width: 150px; min-width: 120px; }
  }

  @media (max-width: 599px) {
    .table-toolbar { flex-direction: column; align-items: stretch; }
    .toolbar-actions {
      flex-direction: row;
      flex-wrap: wrap;
    }
    .toolbar-actions .v-btn { flex: 1 1 auto; min-width: 0; }
  }

  .location-cell-link {
    color: rgb(var(--v-theme-success));
    text-decoration: none;
    display: inline-flex;
    padding: 0.25rem;
  }
  .actions-cell {
    display: flex;
    gap: 0.2rem;
    flex-wrap: wrap;
  }
  .actions-cell .v-btn {
    min-width: 36px;
    min-height: 36px;
  }
}

:deep(.attendance-datatable) {
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  border-radius: 0 0 $radius-lg $radius-lg;

  .v-data-table__wrapper {
    overflow-x: auto;
    min-height: 200px;
  }
  table {
    min-width: 700px;
    border-collapse: collapse;
  }
  @media (max-width: 767px) {
    table { min-width: 680px; font-size: 0.875rem; }
    .v-data-table-header__content { font-size: 0.8rem; }
  }
  @media (min-width: 960px) {
    table { min-width: 720px; }
  }
  // تحسين ظهور الصفوف على الموبايل
  .v-data-table__tr {
    min-height: 48px;
  }
}

.attendance-mobile-records {
  display: none;
  @media (max-width: 919px) {
    display: block;
  }
}

.attendance-desktop-table {
  @media (max-width: 919px) {
    display: none !important;
  }
}

.attendance-mobile-card {
  border-radius: $radius-md !important;
  transition: box-shadow var(--ds-transition-base, 200ms ease);
  &:active {
    box-shadow: $shadow-card-hover;
  }
}

.attendance-mobile-card__grid {
  display: grid;
  gap: 0.35rem 0.75rem;
  grid-template-columns: 1fr 1fr;
  @media (max-width: 360px) {
    grid-template-columns: 1fr;
  }
}
</style>
