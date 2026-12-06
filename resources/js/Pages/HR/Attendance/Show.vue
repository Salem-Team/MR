<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { computed } from 'vue'
import { formatDate, formatMinutesToHoursMinutes, formatTimeOnlyWithSeconds } from '@/utils/date'
import DsEmptyState from '@/components/ds/DsEmptyState.vue'

const props = defineProps<{
  attendance: {
    id: number
    user: { id: number; name: string; employee_code?: string } | null
    date: string
    check_in: string | null
    check_out: string | null
    check_in_ip?: string | null
    check_out_ip?: string | null
    check_in_location?: string | null
    check_out_location?: string | null
    total_hours: number | null
    status: string
    work_from: string | null
    notes: string | null
    is_late: boolean
    late_minutes: number | null
    is_early_leave: boolean
    early_leave_minutes: number | null
    overtime_minutes: number | null
    created_at: string
  }
  canModify?: boolean
  canManage?: boolean
}>()

function locationMapUrl(location: string | null | undefined): string | null {
  if (!location || !location.trim())
    return null
  const match = location.trim().match(/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/)
  if (!match)
    return null
  return `https://www.google.com/maps?q=${encodeURIComponent(match[1])},${encodeURIComponent(match[2])}`
}

function getStatusColor(status: string) {
  const colors: Record<string, string> = {
    present: 'success',
    absent: 'error',
    late: 'warning',
    on_leave: 'info',
    incomplete: 'secondary',
  }
  return colors[status] || 'secondary'
}

function getStatusLabel(status: string) {
  const labels: Record<string, string> = {
    present: 'حاضر',
    absent: 'غائب',
    late: 'متأخر',
    on_leave: 'في إجازة',
    incomplete: 'غير مكتمل',
  }
  return labels[status] || 'غير محدد'
}

function getWorkFromLabel(workFrom: string | null) {
  const labels: Record<string, string> = {
    office: 'مكتب',
    remote: 'عن بُعد',
    hybrid: 'هجين',
    field: 'ميداني',
    home: 'منزل',
  }
  return workFrom ? labels[workFrom] || workFrom : '-'
}

function getWorkFromIcon(workFrom: string | null) {
  const icons: Record<string, string> = {
    office: 'tabler-building',
    remote: 'tabler-wifi',
    hybrid: 'tabler-device-laptop',
    field: 'tabler-map-pin',
    home: 'tabler-home',
  }
  return workFrom ? icons[workFrom] || 'tabler-map-pin' : 'tabler-map-pin'
}

/** ساعات العمل بدقة: X ساعة و Y دقيقة */
const formatTotalHoursLabel = computed(() =>
  formatMinutesToHoursMinutes(props.attendance.total_hours ?? 0),
)

/** الوقت الإضافي: X ساعة و Y دقيقة */
const formatOvertimeLabel = computed(() =>
  formatMinutesToHoursMinutes(props.attendance.overtime_minutes ?? 0),
)

/** انصراف مبكر: متبقي X ساعة و Y دقيقة */
const earlyLeaveRemainingLabel = computed(() => {
  const m = props.attendance.early_leave_minutes ?? 0
  if (m <= 0)
    return ''
  return formatMinutesToHoursMinutes(m)
})
</script>

<template>
  <Head :title="`سجل حضور - ${attendance.user?.name || ''}`" />

  <div class="attendance-show attendance-show--rtl" dir="rtl">
    <!-- Hero header -->
    <div class="attendance-show__hero">
      <div class="attendance-show__hero-inner">
        <div class="attendance-show__hero-left">
          <div
            class="attendance-show__avatar"
            :class="`attendance-show__avatar--${getStatusColor(attendance.status)}`"
          >
            <VIcon icon="tabler-calendar-check" size="32" />
          </div>
          <div class="attendance-show__hero-text">
            <h1 class="attendance-show__title">
              {{ attendance.user?.name || '—' }}
            </h1>
            <p class="attendance-show__subtitle">
              <VIcon icon="tabler-calendar" size="18" class="me-1" />
              {{ formatDate(attendance.date) }}
            </p>
            <div v-if="attendance.user?.employee_code" class="attendance-show__code text-body-2 text-medium-emphasis">
              كود الموظف: {{ attendance.user.employee_code }}
            </div>
          </div>
        </div>
        <div class="attendance-show__hero-actions">
          <VBtn
            v-if="canModify !== false && canManage !== false"
            color="primary"
            variant="flat"
            prepend-icon="tabler-edit"
            size="large"
            class="attendance-show__btn-edit"
            @click="router.visit(`/hr/attendance/${attendance.id}/edit`)"
          >
            تعديل
          </VBtn>
          <VBtn
            variant="tonal"
            prepend-icon="tabler-arrow-right"
            size="large"
            @click="router.visit('/hr/attendance')"
          >
            رجوع
          </VBtn>
        </div>
      </div>
    </div>

    <!-- KPI strip: responsive grid -->
    <div class="attendance-show__kpi-strip">
      <div class="attendance-show__kpi-grid">
        <div class="attendance-show__kpi-card">
          <div class="attendance-show__kpi-icon" :class="`attendance-show__kpi-icon--${getStatusColor(attendance.status)}`">
            <VIcon
              :icon="attendance.status === 'present' ? 'tabler-check' : attendance.status === 'absent' ? 'tabler-x' : 'tabler-clock'"
              size="24"
            />
          </div>
          <div class="attendance-show__kpi-content">
            <span class="attendance-show__kpi-label">الحالة</span>
            <span class="attendance-show__kpi-value">
              <VChip :color="getStatusColor(attendance.status)" size="small" variant="tonal" class="font-weight-semibold">
                {{ getStatusLabel(attendance.status) }}
              </VChip>
            </span>
          </div>
        </div>

        <div class="attendance-show__kpi-card">
          <div class="attendance-show__kpi-icon attendance-show__kpi-icon--primary">
            <VIcon :icon="getWorkFromIcon(attendance.work_from)" size="24" />
          </div>
          <div class="attendance-show__kpi-content">
            <span class="attendance-show__kpi-label">مكان العمل</span>
            <span class="attendance-show__kpi-value">{{ getWorkFromLabel(attendance.work_from) }}</span>
          </div>
        </div>

        <div class="attendance-show__kpi-card">
          <div class="attendance-show__kpi-icon attendance-show__kpi-icon--info">
            <VIcon icon="tabler-clock-hour-4" size="24" />
          </div>
          <div class="attendance-show__kpi-content">
            <span class="attendance-show__kpi-label">ساعات العمل</span>
            <span class="attendance-show__kpi-value attendance-show__kpi-value--time">
              {{ attendance.total_hours != null && attendance.total_hours > 0 ? formatTotalHoursLabel : '—' }}
            </span>
          </div>
        </div>

        <div class="attendance-show__kpi-card">
          <div
            class="attendance-show__kpi-icon"
            :class="attendance.overtime_minutes ? 'attendance-show__kpi-icon--success' : 'attendance-show__kpi-icon--secondary'"
          >
            <VIcon icon="tabler-clock-plus" size="24" />
          </div>
          <div class="attendance-show__kpi-content">
            <span class="attendance-show__kpi-label">وقت إضافي</span>
            <span class="attendance-show__kpi-value attendance-show__kpi-value--time">
              {{ attendance.overtime_minutes ? formatOvertimeLabel : '—' }}
            </span>
          </div>
        </div>
      </div>
    </div>

    <!-- Main content: times + alerts -->
    <div class="attendance-show__main">
      <div class="attendance-show__main-grid">
        <!-- تفاصيل الأوقات -->
        <div class="attendance-show__card attendance-show__card--times">
          <div class="attendance-show__card-head">
            <VIcon icon="tabler-timeline" size="22" />
            <span>تفاصيل الأوقات</span>
          </div>
          <div class="attendance-show__card-body">
            <div class="attendance-show__time-cards">
              <div class="attendance-show__time-card attendance-show__time-card--in">
                <div class="attendance-show__time-card-icon">
                  <VIcon icon="tabler-login" size="28" />
                </div>
                <div class="attendance-show__time-card-body">
                  <span class="attendance-show__time-card-label">وقت الحضور</span>
                  <span class="attendance-show__time-card-value">
                    {{ formatTimeOnlyWithSeconds(attendance.check_in) }}
                  </span>
                  <div v-if="attendance.check_in_location || attendance.check_in" class="attendance-show__time-card-meta">
                    <template v-if="attendance.check_in_location">
                      <a
                        v-if="locationMapUrl(attendance.check_in_location)"
                        :href="locationMapUrl(attendance.check_in_location) ?? '#'"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="attendance-show__link"
                      >
                        <VIcon icon="tabler-map-pin" size="14" />
                        إحداثيات الموقع
                        <VIcon icon="tabler-external-link" size="12" />
                      </a>
                      <span v-if="attendance.check_in_ip" class="text-caption text-medium-emphasis ms-2">
                        {{ attendance.check_in_ip }}
                      </span>
                    </template>
                    <span v-else-if="attendance.check_in" class="text-warning text-caption">
                      <VIcon icon="tabler-map-pin-off" size="14" class="me-1" />
                      لم يوافق على الموقع
                    </span>
                  </div>
                </div>
              </div>

              <div class="attendance-show__time-card attendance-show__time-card--out">
                <div class="attendance-show__time-card-icon attendance-show__time-card-icon--out">
                  <VIcon icon="tabler-logout" size="28" />
                </div>
                <div class="attendance-show__time-card-body">
                  <span class="attendance-show__time-card-label">وقت الانصراف</span>
                  <span class="attendance-show__time-card-value">
                    {{ attendance.check_out ? formatTimeOnlyWithSeconds(attendance.check_out) : '—' }}
                  </span>
                  <div v-if="attendance.check_out_location || attendance.check_out" class="attendance-show__time-card-meta">
                    <template v-if="attendance.check_out_location">
                      <a
                        v-if="locationMapUrl(attendance.check_out_location)"
                        :href="locationMapUrl(attendance.check_out_location) ?? '#'"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="attendance-show__link"
                      >
                        <VIcon icon="tabler-map-pin" size="14" />
                        إحداثيات الموقع
                        <VIcon icon="tabler-external-link" size="12" />
                      </a>
                      <span v-if="attendance.check_out_ip" class="text-caption text-medium-emphasis ms-2">
                        {{ attendance.check_out_ip }}
                      </span>
                    </template>
                    <span v-else-if="attendance.check_out" class="text-warning text-caption">
                      <VIcon icon="tabler-map-pin-off" size="14" class="me-1" />
                      لم يوافق على الموقع
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- التنبيهات + انصراف مبكر: متبقي X ساعة و Y دقيقة -->
        <div class="attendance-show__card attendance-show__card--alerts">
          <div class="attendance-show__card-head">
            <VIcon icon="tabler-alert-triangle" size="22" />
            <span>التنبيهات</span>
          </div>
          <div class="attendance-show__card-body">
            <div v-if="attendance.is_late" class="attendance-show__alert attendance-show__alert--late">
              <VIcon icon="tabler-clock-exclamation" color="warning" size="24" />
              <div>
                <span class="attendance-show__alert-label">تأخير</span>
                <span class="attendance-show__alert-value">{{ formatMinutesToHoursMinutes(attendance.late_minutes ?? 0) }}</span>
              </div>
            </div>

            <div v-if="attendance.is_early_leave" class="attendance-show__alert attendance-show__alert--early">
              <VIcon icon="tabler-clock-minus" color="warning" size="24" />
              <div>
                <span class="attendance-show__alert-label">انصراف مبكر</span>
                <span class="attendance-show__alert-value">
                  متبقي {{ earlyLeaveRemainingLabel }}
                </span>
              </div>
            </div>

            <div
              v-if="!attendance.is_late && !attendance.is_early_leave"
              class="attendance-show__alert attendance-show__alert--ok"
            >
              <DsEmptyState
                compact
                :premium="false"
                title="لا تنبيهات انضباطية"
                description="لا تأخير ولا انصراف مبكر مسجّل على هذا السجل."
                icon="tabler-circle-check"
              />
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ملاحظات -->
    <div v-if="attendance.notes" class="attendance-show__card attendance-show__card--notes">
      <div class="attendance-show__card-head">
        <VIcon icon="tabler-notes" size="22" />
        <span>ملاحظات</span>
      </div>
      <div class="attendance-show__card-body">
        <p class="attendance-show__notes-text">
          {{ attendance.notes }}
        </p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.attendance-show {
  padding: 1rem;
  max-width: min(1300px, var(--app-content-max-width, 100%));
  width: 100%;
  margin: 0 auto;
  min-height: 100%;
  box-sizing: border-box;
}

@media (min-width: 600px) {
  .attendance-show { padding: 1.25rem; }
}

@media (min-width: 960px) {
  .attendance-show { padding: 1.5rem; }
}

@media (min-width: 1280px) {
  .attendance-show { padding: 2rem; }
}

/* Hero */
.attendance-show__hero {
  background: linear-gradient(135deg, rgb(var(--v-theme-primary)) 0%, rgba(var(--v-theme-primary), 0.85) 100%);
  color: rgb(var(--v-theme-on-primary));
  border-radius: 16px;
  padding: 1.5rem 1.25rem;
  margin-bottom: 1.5rem;
  box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
}

@media (min-width: 600px) {
  .attendance-show__hero { padding: 1.75rem 1.5rem; }
}

@media (min-width: 960px) {
  .attendance-show__hero { padding: 2rem 2rem; margin-bottom: 1.75rem; }
}

.attendance-show__hero-inner {
  display: flex;
  flex-direction: column;
  gap: 1.25rem;
  align-items: flex-start;
}

@media (min-width: 960px) {
  .attendance-show__hero-inner {
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
  }
}

.attendance-show__hero-left {
  display: flex;
  align-items: center;
  gap: 1rem;
}

@media (min-width: 600px) {
  .attendance-show__hero-left { gap: 1.25rem; }
}

.attendance-show__avatar {
  width: 56px;
  height: 56px;
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  background: rgba(255, 255, 255, 0.2);
}

@media (min-width: 600px) {
  .attendance-show__avatar { width: 64px; height: 64px; border-radius: 16px; }
}

.attendance-show__avatar--success { background: rgba(76, 175, 80, 0.3); }
.attendance-show__avatar--error { background: rgba(244, 67, 54, 0.3); }
.attendance-show__avatar--warning { background: rgba(255, 152, 0, 0.3); }
.attendance-show__avatar--info { background: rgba(33, 150, 243, 0.3); }
.attendance-show__avatar--secondary { background: rgba(158, 158, 158, 0.3); }

.attendance-show__title {
  font-size: 1.35rem;
  font-weight: 700;
  margin: 0 0 0.25rem 0;
  line-height: 1.3;
}

@media (min-width: 600px) {
  .attendance-show__title { font-size: 1.5rem; }
}

@media (min-width: 960px) {
  .attendance-show__title { font-size: 1.75rem; }
}

.attendance-show__subtitle {
  font-size: 0.95rem;
  opacity: 0.95;
  margin: 0;
  display: flex;
  align-items: center;
}

.attendance-show__code {
  margin-top: 0.35rem;
  opacity: 0.85;
}

.attendance-show__hero-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  width: 100%;
}

@media (min-width: 960px) {
  .attendance-show__hero-actions { width: auto; }
}

.attendance-show__hero-actions .v-btn {
  flex: 1;
  min-width: 120px;
}

@media (min-width: 960px) {
  .attendance-show__hero-actions .v-btn { flex: none; }
}

.attendance-show__hero-actions .v-btn:deep(.v-btn__content) {
  color: inherit;
}

/* KPI strip */
.attendance-show__kpi-strip {
  margin-bottom: 1.5rem;
}

.attendance-show__kpi-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 0.75rem;
}

@media (min-width: 600px) {
  .attendance-show__kpi-grid { grid-template-columns: repeat(2, 1fr); gap: 1rem; }
}

@media (min-width: 960px) {
  .attendance-show__kpi-grid { grid-template-columns: repeat(4, 1fr); }
}

.attendance-show__kpi-card {
  background: rgb(var(--v-theme-surface));
  border-radius: 12px;
  padding: 1rem 1.25rem;
  display: flex;
  align-items: center;
  gap: 1rem;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
}

.attendance-show__kpi-icon {
  width: 44px;
  height: 44px;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.attendance-show__kpi-icon--success { background: rgba(var(--v-theme-success), 0.12); color: rgb(var(--v-theme-success)); }
.attendance-show__kpi-icon--error { background: rgba(var(--v-theme-error), 0.12); color: rgb(var(--v-theme-error)); }
.attendance-show__kpi-icon--warning { background: rgba(var(--v-theme-warning), 0.12); color: rgb(var(--v-theme-warning)); }
.attendance-show__kpi-icon--info { background: rgba(var(--v-theme-info), 0.12); color: rgb(var(--v-theme-info)); }
.attendance-show__kpi-icon--primary { background: rgba(var(--v-theme-primary), 0.12); color: rgb(var(--v-theme-primary)); }
.attendance-show__kpi-icon--secondary { background: rgba(var(--v-theme-secondary), 0.12); color: rgb(var(--v-theme-secondary)); }

.attendance-show__kpi-content {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
  min-width: 0;
}

.attendance-show__kpi-label {
  font-size: 0.75rem;
  color: rgba(var(--v-theme-on-surface), 0.6);
  font-weight: 500;
}

.attendance-show__kpi-value {
  font-size: 1rem;
  font-weight: 600;
  color: rgb(var(--v-theme-on-surface));
}

.attendance-show__kpi-value--time {
  font-variant-numeric: tabular-nums;
}

/* Main grid */
.attendance-show__main {
  margin-bottom: 1.5rem;
}

.attendance-show__main-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 1rem;
}

@media (min-width: 960px) {
  .attendance-show__main-grid {
    grid-template-columns: 1fr 340px;
    gap: 1.25rem;
  }
}

@media (min-width: 1280px) {
  .attendance-show__main-grid { grid-template-columns: 1fr 380px; gap: 1.5rem; }
}

.attendance-show__card {
  background: rgb(var(--v-theme-surface));
  border-radius: 14px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.04);
  overflow: hidden;
}

.attendance-show__card-head {
  padding: 1rem 1.25rem;
  font-weight: 600;
  font-size: 1rem;
  display: flex;
  align-items: center;
  gap: 0.5rem;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgba(var(--v-theme-surface), 0.6);
}

.attendance-show__card-body {
  padding: 1.25rem;
}

@media (min-width: 600px) {
  .attendance-show__card-body { padding: 1.5rem; }
}

.attendance-show__time-cards {
  display: grid;
  grid-template-columns: 1fr;
  gap: 1rem;
}

@media (min-width: 600px) {
  .attendance-show__time-cards { grid-template-columns: 1fr 1fr; gap: 1.25rem; }
}

.attendance-show__time-card {
  display: flex;
  align-items: flex-start;
  gap: 1rem;
  padding: 1rem;
  border-radius: 12px;
  background: rgba(var(--v-theme-surface), 0.8);
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.attendance-show__time-card-icon {
  width: 48px;
  height: 48px;
  border-radius: 12px;
  background: rgba(var(--v-theme-success), 0.12);
  color: rgb(var(--v-theme-success));
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.attendance-show__time-card-icon--out {
  background: rgba(var(--v-theme-error), 0.12);
  color: rgb(var(--v-theme-error));
}

.attendance-show__time-card-body {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  min-width: 0;
}

.attendance-show__time-card-label {
  font-size: 0.8rem;
  color: rgba(var(--v-theme-on-surface), 0.65);
  font-weight: 500;
}

.attendance-show__time-card-value {
  font-size: 1.15rem;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  letter-spacing: 0.02em;
}

.attendance-show__time-card-meta {
  margin-top: 0.25rem;
}

.attendance-show__link {
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
  font-size: 0.8rem;
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
}

.attendance-show__link:hover {
  text-decoration: underline;
}

/* Alerts */
.attendance-show__alert {
  display: flex;
  align-items: center;
  gap: 1rem;
  padding: 1rem 1.25rem;
  border-radius: 12px;
  margin-bottom: 0.75rem;
}

.attendance-show__alert:last-child {
  margin-bottom: 0;
}

.attendance-show__alert--late,
.attendance-show__alert--early {
  background: rgba(var(--v-theme-warning), 0.1);
  border: 1px solid rgba(var(--v-theme-warning), 0.25);
}

.attendance-show__alert--late div,
.attendance-show__alert--early div {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
}

.attendance-show__alert-label {
  font-size: 0.8rem;
  color: rgba(var(--v-theme-on-surface), 0.7);
}

.attendance-show__alert-value {
  font-weight: 600;
  font-size: 1rem;
  color: rgb(var(--v-theme-warning));
}

.attendance-show__alert--ok {
  justify-content: center;
  padding: 1.5rem;
  color: rgb(var(--v-theme-success));
  background: rgba(var(--v-theme-success), 0.08);
  border-radius: 12px;
}

/* Notes */
.attendance-show__card--notes {
  margin-bottom: 0;
}

.attendance-show__notes-text {
  margin: 0;
  font-size: 0.95rem;
  line-height: 1.6;
  color: rgba(var(--v-theme-on-surface), 0.9);
}

/* RTL */
.attendance-show--rtl .attendance-show__hero-actions .v-btn[data-variant="flat"]:deep(.v-btn__content) {
  color: rgb(var(--v-theme-on-primary));
}
</style>
