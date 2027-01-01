<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppPageHeader from '@/components/AppPageHeader.vue'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'
import { useBranding } from '@/composables/useBranding'

const { t } = useI18n()
const { primaryColor } = useBranding()

const form = useForm({
  name: '',
  name_ar: '',
  shift_type: 'regular',
  start_time: '08:00',
  end_time: '17:00',
  duration_minutes: 540,
  break_start_time: '12:00',
  break_end_time: '13:00',
  break_duration_minutes: 60,
  working_days: ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday'],
  color: primaryColor.value,
  description: '',
  is_active: true,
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
  form.post('/hr/shifts', {
    preserveScroll: true,
  })
}
</script>

<template>
  <Head :title="t('hr.shifts.add')" />

  <div class="enterprise-dashboard" dir="rtl">
    <AppPageHeader
      :title="t('hr.shifts.add')"
      icon="tabler-clock-plus"
    >
      <template #meta>
        <p>
          {{ t('hr.shifts.createSubtitle') }}
        </p>
      </template>
      <template #actions>
        <VBtn
          variant="tonal"
          color="secondary"
          prepend-icon="tabler-arrow-narrow-right"
          @click="router.visit('/hr/shifts')"
        >
          {{ t('CancelAndBack') }}
        </VBtn>
      </template>
    </AppPageHeader>

    <VForm @submit.prevent="submit">
      <FormFeedbackSummary :inertia-form="form" />

      <VRow>
        <VCol cols="12" lg="8">
          <!-- Basic Settings -->
          <VCard class="mb-6">
            <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
              <VIcon icon="tabler-settings-automation" color="primary" class="opacity-70" />
              <span class="font-weight-bold">{{ t('hr.shifts.settings') }}</span>
            </VCardTitle>
            <VDivider />
            <VCardText class="pa-6">
              <VRow>
                <VCol cols="12" md="6">
                  <AppTextField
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
                  <AppTextField
                    v-model="form.name_ar"
                    :label="t('hr.shifts.nameArLabel')"
                    variant="outlined"
                    density="comfortable"
                    :error-messages="form.errors.name_ar"
                    prepend-inner-icon="tabler-language-arabic"
                  />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect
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
                  <AppTextField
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
          <VCard class="mb-6">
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
                  <AppTextField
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
                  <AppTextField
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
          <VCard class="sticky-top">
            <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
              <VIcon icon="tabler-calendar-event" color="info" class="opacity-70" />
              <span class="font-weight-bold">{{ t('hr.shifts.workingDays') }}</span>
            </VCardTitle>
            <VDivider />
            <VCardText class="pa-6">
              <AppSelect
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

              <AppTextarea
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
                  color="primary"
                  type="submit"
                  :loading="form.processing"
                  prepend-icon="tabler-check"
                  class="elevation-4"
                >
                  {{ t('Save') }}
                </VBtn>
                <VBtn
                  block
                  size="large"
                  variant="tonal"
                  color="secondary"
                  @click="router.visit('/hr/shifts')"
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

  .sticky-top {
    position: sticky;
    top: 24px;
  }

}

:deep(.v-field) {
  border-radius: 12px !important;
}

@media (max-width: 960px) {
  .enterprise-dashboard {
    padding: 16px;

    .sticky-top {
      position: static;
    }
  }
}
</style>
