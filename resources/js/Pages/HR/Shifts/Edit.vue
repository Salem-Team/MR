<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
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
  }
}>()

const { t } = useI18n()
const { primaryColor } = useBranding()

const form = useForm({
  name: props.shift.name,
  name_ar: props.shift.name_ar || '',
  shift_type: props.shift.shift_type,
  start_time: props.shift.start_time,
  end_time: props.shift.end_time,
  duration_minutes: props.shift.duration_minutes,
  break_start_time: props.shift.break_start_time || '',
  break_end_time: props.shift.break_end_time || '',
  break_duration_minutes: props.shift.break_duration_minutes,
  working_days: props.shift.working_days || [],
  color: props.shift.color || primaryColor.value,
  description: props.shift.description || '',
  is_active: props.shift.is_active,
})

const shiftTypeOptions = [
  { title: t('hr.shifts.types.regular'), value: 'regular' },
  { title: t('hr.shifts.types.night'), value: 'night' },
  { title: t('hr.shifts.types.flexible'), value: 'flexible' },
  { title: t('hr.shifts.types.split'), value: 'split' },
]

const dayOptions = [
  { title: t('hr.shifts.days.sunday'), value: 'sunday' },
  { title: t('hr.shifts.days.monday'), value: 'monday' },
  { title: t('hr.shifts.days.tuesday'), value: 'tuesday' },
  { title: t('hr.shifts.days.wednesday'), value: 'wednesday' },
  { title: t('hr.shifts.days.thursday'), value: 'thursday' },
  { title: t('hr.shifts.days.friday'), value: 'friday' },
  { title: t('hr.shifts.days.saturday'), value: 'saturday' },
]

function submit() {
  form.put(`/hr/shifts/${props.shift.id}`, {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('hr.shifts.editTitle')" />

  <div class="enterprise-dashboard" dir="rtl">
    <!-- Hero Header -->
    <div class="dashboard-hero mb-8">
      <div class="hero-content d-flex align-center justify-space-between flex-wrap gap-6">
        <div class="greeting-zone">
          <div class="d-flex align-center gap-4 mb-2">
            <div class="brand-logo">
              <VIcon icon="tabler-edit" size="32" color="primary" />
            </div>
            <h1 class="text-h4 font-weight-bold letter-spacing-tight mb-0">
              {{ t('hr.shifts.editTitle') }}
            </h1>
          </div>
          <p class="text-body-1 text-medium-emphasis opacity-80 mb-0">
            {{ t('hr.shifts.updateSubtitle') }} {{ form.name_ar || form.name }}
          </p>
        </div>

        <div class="quick-access">
          <VBtn
            variant="tonal"
            color="secondary"
            size="large"
            class="glass-btn-compact"
            prepend-icon="tabler-arrow-narrow-right"
            @click="router.visit(`/hr/shifts/${shift.id}`)"
          >
            {{ t('CancelAndBack') }}
          </VBtn>
        </div>
      </div>
    </div>

    <VForm @submit.prevent="submit">
      <FormFeedbackSummary :inertia-form="form" />

      <VRow>
        <VCol cols="12" lg="8">
          <!-- Basic Settings -->
          <VCard class="glass-morph mb-6" elevation="4">
            <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
              <VIcon icon="tabler-settings-automation" color="primary" class="opacity-70" />
              <span class="font-weight-bold">{{ t('hr.shifts.settings') }}</span>
            </VCardTitle>
            <VDivider />
            <VCardText class="pa-6">
              <VRow>
                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.name"
                    :label="`${t('hr.shifts.nameLabel')} *`"
                    variant="outlined"
                    density="comfortable"
                    required
                    :error-messages="form.errors.name"
                    prepend-inner-icon="tabler-language"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.name_ar"
                    :label="t('hr.shifts.nameArLabel')"
                    variant="outlined"
                    density="comfortable"
                    :error-messages="form.errors.name_ar"
                    prepend-inner-icon="tabler-language-arabic"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <VSelect
                    v-model="form.shift_type"
                    :items="shiftTypeOptions"
                    :label="`${t('hr.shifts.typeLabel')} *`"
                    variant="outlined"
                    density="comfortable"
                    required
                    :error-messages="form.errors.shift_type"
                    prepend-inner-icon="tabler-category"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <VTextField
                    v-model="form.color"
                    :label="t('hr.shifts.colorLabel')"
                    type="color"
                    variant="outlined"
                    density="comfortable"
                    :error-messages="form.errors.color"
                    prepend-inner-icon="tabler-palette"
                  />
                </VCol>
              </VRow>
            </VCardText>
          </VCard>

          <!-- Working & Break Hours -->
          <VCard class="glass-morph mb-6" elevation="4">
            <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
              <VIcon icon="tabler-calendar-time" color="secondary" class="opacity-70" />
              <span class="font-weight-bold">{{ t('hr.shifts.details') }}</span>
            </VCardTitle>
            <VDivider />
            <VCardText class="pa-6">
              <VRow>
                <VCol cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.start_time"
                    :config="{ enableTime: true, noCalendar: true }"
                    :label="`${t('hr.shifts.startTime')} *`"
                    variant="outlined"
                    density="comfortable"
                    required
                    :error-messages="form.errors.start_time"
                    prepend-inner-icon="tabler-login-2"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.end_time"
                    :config="{ enableTime: true, noCalendar: true }"
                    :label="`${t('hr.shifts.endTime')} *`"
                    variant="outlined"
                    density="comfortable"
                    required
                    :error-messages="form.errors.end_time"
                    prepend-inner-icon="tabler-logout-2"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <VTextField
                    v-model.number="form.duration_minutes"
                    :label="t('hr.shifts.duration')"
                    type="number"
                    variant="outlined"
                    density="comfortable"
                    :suffix="t('hr.shifts.minutes')"
                    :error-messages="form.errors.duration_minutes"
                    prepend-inner-icon="tabler-hourglass"
                  />
                </VCol>
                <VCol cols="12">
                  <VDivider class="my-2" />
                </VCol>
                <VCol cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.break_start_time"
                    :config="{ enableTime: true, noCalendar: true }"
                    :label="t('hr.shifts.breakStartTime')"
                    variant="outlined"
                    density="comfortable"
                    :error-messages="form.errors.break_start_time"
                    prepend-inner-icon="tabler-coffee"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppDateTimePicker
                    v-model="form.break_end_time"
                    :config="{ enableTime: true, noCalendar: true }"
                    :label="t('hr.shifts.breakEndTime')"
                    variant="outlined"
                    density="comfortable"
                    :error-messages="form.errors.break_end_time"
                    prepend-inner-icon="tabler-coffee-off"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <VTextField
                    v-model.number="form.break_duration_minutes"
                    :label="t('hr.shifts.breakDuration')"
                    type="number"
                    variant="outlined"
                    density="comfortable"
                    :suffix="t('hr.shifts.minutes')"
                    :error-messages="form.errors.break_duration_minutes"
                    prepend-inner-icon="tabler-clock-pause"
                  />
                </VCol>
              </VRow>
            </VCardText>
          </VCard>
        </VCol>

        <VCol cols="12" lg="4">
          <VCard class="glass-morph sticky-top" elevation="4">
            <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
              <VIcon icon="tabler-calendar-event" color="info" class="opacity-70" />
              <span class="font-weight-bold">{{ t('hr.shifts.workingDays') }}</span>
            </VCardTitle>
            <VDivider />
            <VCardText class="pa-6">
              <VSelect
                v-model="form.working_days"
                :items="dayOptions"
                :label="t('hr.shifts.workingDays')"
                variant="outlined"
                density="comfortable"
                multiple
                chips
                :error-messages="form.errors.working_days"
                prepend-inner-icon="tabler-calendar-repeat"
                class="mb-6"
              />

              <VTextarea
                v-model="form.description"
                :label="t('Description')"
                variant="outlined"
                density="comfortable"
                rows="3"
                :error-messages="form.errors.description"
                prepend-inner-icon="tabler-notes"
                class="mb-6"
              />

              <VCheckbox
                v-model="form.is_active"
                :label="t('hr.shifts.status.active')"
                color="primary"
                class="mb-6"
              />

              <VDivider class="mb-6" />

              <div class="d-flex flex-column gap-3">
                <VBtn
                  block
                  size="large"
                  color="warning"
                  type="submit"
                  :loading="form.processing"
                  prepend-icon="tabler-device-floppy"
                  class="elevation-4"
                >
                  {{ t('SaveChanges') }}
                </VBtn>
                <VBtn
                  block
                  size="large"
                  variant="tonal"
                  color="secondary"
                  @click="router.visit(`/hr/shifts/${shift.id}`)"
                >
                  {{ t('Cancel') }}
                </VBtn>
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>
    </VForm>
  </div>
</template>

<style lang="scss" scoped>
.enterprise-dashboard {
  padding: 24px;
  background: transparent;
  min-height: 100vh;

  .dashboard-hero {
    background: linear-gradient(135deg, rgba(var(--v-theme-primary), 0.15) 0%, rgba(var(--v-theme-surface), 0.05) 100%);
    backdrop-filter: blur(10px);
    border: 1px solid var(--ds-overlay-light-strong);
    border-radius: 24px;
    padding: 32px;
    position: relative;
    overflow: hidden;

    &::before {
      content: '';
      position: absolute;
      top: -50%;
      right: -10%;
      width: min(400px, 90vmin);
      height: min(400px, 90vmin);
      max-width: 100%;
      background: radial-gradient(circle, rgba(var(--v-theme-primary), 0.1) 0%, transparent 70%);
      pointer-events: none;
    }
  }

  .brand-logo {
    width: 64px;
    min-width: 48px;
    height: 64px;
    background: rgb(var(--v-theme-surface));
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
    transition: transform 0.3s ease;
  }

  .glass-morph {
    background: rgba(var(--v-theme-surface), 0.8) !important;
    backdrop-filter: blur(12px) !important;
    border: 1px solid var(--ds-overlay-light-strong) !important;
    border-radius: 20px !important;
  }

  .sticky-top {
    position: sticky;
    top: 24px;
  }

  .letter-spacing-tight {
    letter-spacing: -0.025em;
  }

  .glass-btn-compact {
    backdrop-filter: blur(4px);
    border: 1px solid var(--ds-overlay-light-strong);
    background: var(--ds-overlay-light);
  }
}

:deep(.v-field) {
  border-radius: 12px !important;
}

@media (max-width: 960px) {
  .enterprise-dashboard {
    padding: 16px;

    .dashboard-hero {
      padding: 24px;
    }

    .sticky-top {
      position: static;
    }
  }
}
</style>
