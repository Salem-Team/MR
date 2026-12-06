<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useBranding } from '@/composables/useBranding'

const props = defineProps<{
  shift: {
    id: number
    name: string
    name_ar: string | null
    shift_type: string
    start_time: string
    end_time: string
    duration_minutes: number | null
    break_start_time: string | null
    break_end_time: string | null
    break_duration_minutes: number | null
    working_days: string[] | null
    color: string | null
    description: string | null
    is_active: boolean
    employees_count: number
    created_at: string
  }
}>()

const { t } = useI18n()
const { primaryColor } = useBranding()

function getShiftTypeLabel(type: string) {
  const labels: Record<string, string> = {
    regular: t('hr.shifts.types.regular'),
    night: t('hr.shifts.types.night'),
    flexible: t('hr.shifts.types.flexible'),
    split: t('hr.shifts.types.split'),
  }
  return labels[type] || type
}

function getDayLabel(day: string) {
  const labels: Record<string, string> = {
    sunday: t('hr.shifts.days.sunday'),
    monday: t('hr.shifts.days.monday'),
    tuesday: t('hr.shifts.days.tuesday'),
    wednesday: t('hr.shifts.days.wednesday'),
    thursday: t('hr.shifts.days.thursday'),
    friday: t('hr.shifts.days.friday'),
    saturday: t('hr.shifts.days.saturday'),
  }
  return labels[day] || day
}
</script>

<template>
  <Head :title="shift.name_ar || shift.name" />

  <div class="enterprise-dashboard" dir="rtl">
    <AppPageHeader
      variant="gradient"
      class="mb-8 hr-shift-show-header"
      :title="shift.name_ar || shift.name"
      icon="tabler-clock"
    >
      <template #title-append>
        <VChip
          :color="shift.is_active ? 'success' : 'error'"
          size="small"
          variant="tonal"
          class="px-4 font-weight-medium"
        >
          {{ shift.is_active ? t('hr.shifts.status.active') : t('hr.shifts.status.inactive') }}
        </VChip>
      </template>
      <template #after>
        <div class="d-flex align-center gap-4 flex-wrap hr-shift-show-meta">
          <div class="d-flex align-center gap-2">
            <VIcon icon="tabler-category" size="18" class="hr-shift-show-meta-icon" />
            <span class="text-h6 font-weight-medium">{{ getShiftTypeLabel(shift.shift_type) }}</span>
          </div>
          <div class="d-flex align-center gap-2">
            <VIcon icon="tabler-users" size="18" class="hr-shift-show-meta-icon" />
            <span class="text-body-1">{{ shift.employees_count }} {{ t('hr.employees.title') }}</span>
          </div>
        </div>
      </template>
      <template #actions>
        <div class="d-flex flex-wrap gap-3">
          <VBtn
            variant="flat"
            size="large"
            class="hr-shift-show-glass"
            prepend-icon="tabler-arrow-narrow-right"
            @click="router.visit('/hr/shifts')"
          >
            {{ t('Back') }}
          </VBtn>
          <VBtn
            color="primary"
            prepend-icon="tabler-edit"
            size="large"
            class="hr-shift-show-primary"
            @click="router.visit(`/hr/shifts/${shift.id}/edit`)"
          >
            {{ t('EditData') }}
          </VBtn>
        </div>
      </template>
    </AppPageHeader>

    <VRow>
      <VCol cols="12" md="8">
        <!-- Shift Timing Details -->
        <VCard class="glass-morph mb-6 overflow-hidden" elevation="4">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-calendar-time" color="primary" class="opacity-70" />
            <span class="font-weight-bold">{{ t('hr.shifts.details') }}</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-6">
            <VRow>
              <VCol cols="12" sm="6">
                <div class="info-item">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ t('hr.shifts.startTime') }}</span>
                  <div class="d-flex align-center gap-3 mt-1">
                    <VIcon icon="tabler-login-2" size="20" color="success" />
                    <span class="text-h6">{{ shift.start_time }}</span>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="6">
                <div class="info-item">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ t('hr.shifts.endTime') }}</span>
                  <div class="d-flex align-center gap-3 mt-1">
                    <VIcon icon="tabler-logout-2" size="20" color="error" />
                    <span class="text-h6">{{ shift.end_time }}</span>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="6">
                <div class="info-item">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ t('hr.shifts.duration') }}</span>
                  <div class="d-flex align-center gap-3 mt-1">
                    <VIcon icon="tabler-hourglass" size="20" color="info" />
                    <span class="text-h6">
                      {{ shift.duration_minutes ? t('hr.shifts.hoursAndMinutes', { h: Math.floor(shift.duration_minutes / 60), m: shift.duration_minutes % 60 }) : '-' }}
                    </span>
                  </div>
                </div>
              </VCol>

              <VCol cols="12">
                <VDivider class="my-4" />
              </VCol>

              <VCol cols="12" sm="4">
                <div class="info-item">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ t('hr.shifts.breakStartTime') }}</span>
                  <div class="d-flex align-center gap-3 mt-1">
                    <VIcon icon="tabler-coffee" size="20" color="warning" />
                    <span class="text-h6">{{ shift.break_start_time || '—' }}</span>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="4">
                <div class="info-item">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ t('hr.shifts.breakEndTime') }}</span>
                  <div class="d-flex align-center gap-3 mt-1">
                    <VIcon icon="tabler-coffee-off" size="20" color="warning" />
                    <span class="text-h6">{{ shift.break_end_time || '—' }}</span>
                  </div>
                </div>
              </VCol>

              <VCol cols="12" sm="4">
                <div class="info-item">
                  <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60">{{ t('hr.shifts.breakDuration') }}</span>
                  <div class="d-flex align-center gap-3 mt-1">
                    <VIcon icon="tabler-clock-pause" size="20" color="warning" />
                    <span class="text-h6">{{ shift.break_duration_minutes ? `${shift.break_duration_minutes} ${t('hr.shifts.minutes')}` : '—' }}</span>
                  </div>
                </div>
              </VCol>
            </VRow>
          </VCardText>
        </VCard>

        <!-- Working Days Chips -->
        <VCard class="glass-morph mb-6" elevation="4">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-calendar-event" color="secondary" class="opacity-70" />
            <span class="font-weight-bold">{{ t('hr.shifts.workingDays') }}</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-6">
            <div class="d-flex gap-3 flex-wrap">
              <VChip
                v-for="day in shift.working_days"
                :key="day"
                variant="tonal"
                color="primary"
                class="px-5 font-weight-bold"
              >
                {{ getDayLabel(day) }}
              </VChip>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- Sidebar Info -->
      <VCol cols="12" md="4">
        <VCard class="glass-morph mb-6" elevation="4">
          <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
            <VIcon icon="tabler-info-circle" color="info" class="opacity-70" />
            <span class="font-weight-bold">{{ t('hr.shifts.additionalInfo') }}</span>
          </VCardTitle>
          <VDivider />
          <VCardText class="pa-6">
            <div class="info-block mb-6">
              <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-1">{{ t('hr.shifts.nameLabel') }}</span>
              <span class="text-body-1 font-weight-medium">{{ shift.name }}</span>
            </div>

            <div class="info-block mb-6">
              <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-1">{{ t('hr.shifts.nameArLabel') }}</span>
              <span class="text-body-1 font-weight-medium">{{ shift.name_ar || '—' }}</span>
            </div>

            <div v-if="shift.description" class="info-block mb-6">
              <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-1">{{ t('Description') }}</span>
              <span class="text-body-2">{{ shift.description }}</span>
            </div>

            <div class="info-block">
              <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis opacity-60 d-block mb-1">{{ t('hr.shifts.colorLabel') }}</span>
              <div class="d-flex align-center gap-2">
                <div class="color-swatch-sm" :style="{ background: shift.color || primaryColor }" />
                <span class="text-caption text-uppercase">{{ shift.color || primaryColor }}</span>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style lang="scss" scoped>
.enterprise-dashboard {
  padding: 24px;
  background: transparent;
  min-height: 100vh;

  :deep(.hr-shift-show-header .hr-shift-show-meta) {
    color: rgba(255, 255, 255, 0.92);
  }

  :deep(.hr-shift-show-header .hr-shift-show-meta-icon) {
    color: rgba(255, 255, 255, 0.88) !important;
  }

  :deep(.hr-shift-show-header .hr-shift-show-glass) {
    background: rgba(255, 255, 255, 0.18) !important;
    border: 1px solid rgba(255, 255, 255, 0.28);
    color: #fff !important;
    font-weight: 600;
  }

  :deep(.hr-shift-show-header .hr-shift-show-primary) {
    background: rgba(255, 255, 255, 0.95) !important;
    color: rgb(var(--v-theme-primary)) !important;
    font-weight: 700;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
  }

  .glass-morph {
    background: rgba(var(--v-theme-surface), 0.8) !important;
    backdrop-filter: blur(12px) !important;
    border: 1px solid rgba(255, 255, 255, 0.08) !important;
    border-radius: 20px !important;
  }

  .letter-spacing-tight {
    letter-spacing: -0.025em;
  }

  .info-item {
    transition: transform 0.2s ease;
    &:hover {
      transform: translateX(-4px);
    }
  }
}

@media (max-width: 960px) {
  .enterprise-dashboard {
    padding: 16px;
  }
}
</style>
