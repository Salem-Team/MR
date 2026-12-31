<script setup lang="ts">
import { computed, watch } from 'vue'
import { Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'

export interface ShiftOption {
  id: number
  name: string
  name_ar: string | null
  start_time: string
  end_time: string
  working_days?: string[] | null
}

const props = withDefaults(
  defineProps<{
    shifts: ShiftOption[]
    joiningDate: string
    errors?: Record<string, string | string[] | undefined>
    /** داخل بطاقة أكبر (نموذج إنشاء/تعديل): بدون ظل ثقيل */
    embedded?: boolean
  }>(),
  { errors: () => ({}), embedded: false },
)

const shiftId = defineModel<number | null>('shiftId', { default: null })
const shiftEffectiveFrom = defineModel<string>('shiftEffectiveFrom', { default: '' })

const { t } = useI18n()

function fmtTime(s: string) {
  if (!s)
    return '—'
  return s.slice(0, 5)
}

const selectItems = computed(() =>
  props.shifts.map((s) => {
    const shiftName = s.name_ar || s.name
    const timeRange = `${fmtTime(s.start_time)} – ${fmtTime(s.end_time)}`
    return {
      title: `${shiftName} · ${timeRange}`,
      value: s.id,
      shiftName,
      timeRange,
    }
  }),
)

watch(
  () => props.joiningDate,
  (d) => {
    if (d && !shiftEffectiveFrom.value)
      shiftEffectiveFrom.value = d
  },
  { immediate: true },
)

const errShift = computed(() => {
  const e = props.errors?.shift_id
  return Array.isArray(e) ? e[0] : e
})
const errFrom = computed(() => {
  const e = props.errors?.shift_effective_from
  return Array.isArray(e) ? e[0] : e
})
</script>

<template>
  <VCard
    class="employee-shift-card glass-morph"
    :class="{ 'employee-shift-card--embedded mb-4': embedded, 'mb-6': !embedded }"
    :elevation="embedded ? 0 : 4"
    :variant="embedded ? 'outlined' : 'elevated'"
    rounded="xl"
  >
    <VCardTitle class="employee-shift-card__title px-4 px-sm-6 py-4 d-flex flex-column flex-sm-row flex-wrap align-sm-center gap-3 gap-sm-4">
      <div class="d-flex align-center gap-3 min-width-0">
        <div class="employee-shift-card__icon-wrap" aria-hidden="true">
          <VIcon icon="tabler-clock-hour-4" size="26" color="primary" />
        </div>
        <div class="min-width-0 employee-shift-card__title-text">
          <span class="text-h6 font-weight-bold d-block text-wrap text-break">{{ t('hr.employees.shiftCardTitle') }}</span>
          <span class="text-body-2 text-medium-emphasis d-block employee-shift-card__subtitle">{{ t('hr.employees.shiftCardSubtitle') }}</span>
        </div>
      </div>
      <Link
        v-if="shifts.length > 0"
        href="/hr/shifts"
        class="employee-shift-card__manage-link align-self-stretch align-sm-center flex-shrink-0 text-decoration-none d-block d-sm-inline-block w-sm-auto"
      >
        <VBtn
          variant="tonal"
          color="secondary"
          size="small"
          class="employee-shift-card__manage w-100 w-sm-auto"
          prepend-icon="tabler-settings"
        >
          {{ t('hr.employees.shiftManageLink') }}
        </VBtn>
      </Link>
    </VCardTitle>
    <VDivider />
    <VCardText class="pa-4 pa-sm-6">
      <VAlert
        v-if="shifts.length === 0"
        type="info"
        variant="tonal"
        density="comfortable"
        class="mb-0"
        rounded="lg"
      >
        <div class="d-flex flex-column gap-2">
          <span class="text-body-2">{{ t('hr.employees.shiftEmptyHint') }}</span>
          <Link
            href="/hr/shifts"
            class="text-primary text-decoration-none font-weight-medium d-inline-flex align-center gap-1"
          >
            <VIcon icon="tabler-arrow-left" size="18" />
            {{ t('hr.employees.shiftGoDefine') }}
          </Link>
        </div>
      </VAlert>

      <template v-else>
        <p class="text-body-2 text-medium-emphasis mb-4 employee-shift-card__intro">
          {{ t('hr.employees.shiftIntro') }}
        </p>
        <!-- تحت lg: عمود كامل لكل حقل — يمنع ضغط التسميات والحقل في عمود ضيق بجانب المرتب -->
        <VRow class="employee-shift-card__grid">
          <VCol cols="12" class="employee-shift-card__col employee-shift-card__col--shift">
            <AppSelect
              v-model="shiftId"
              :items="selectItems"
              item-title="title"
              item-value="value"
              :label="`${t('hr.employees.shiftSelectLabel')} *`"
              variant="outlined"
              density="comfortable"
              clearable
              hide-details="auto"
              :error-messages="errShift"
              prepend-inner-icon="tabler-calendar-time"
              class="employee-shift-card__field"
              :menu-props="{ maxWidth: 520, maxHeight: 360 }"
            >
              <template #selection="{ item }">
                <div v-if="item" class="employee-shift-card__selection min-w-0 py-1">
                  <span class="employee-shift-card__selection-name">{{ item.raw?.shiftName ?? item.title }}</span>
                  <span
                    v-if="item.raw?.timeRange"
                    class="employee-shift-card__selection-time text-medium-emphasis"
                  >{{ item.raw.timeRange }}</span>
                </div>
              </template>
            </AppSelect>
          </VCol>
          <VCol cols="12" class="employee-shift-card__col employee-shift-card__col--from">
            <AppDateTimePicker
              v-model="shiftEffectiveFrom"
              :label="shiftId ? `${t('hr.employees.shiftEffectiveFrom')} *` : t('hr.employees.shiftEffectiveFrom')"
              :hint="t('hr.employees.shiftEffectiveFromHint')"
              persistent-hint
              prepend-inner-icon="tabler-calendar-event"
              :error-messages="errFrom"
              class="employee-shift-card__field"
            />
          </VCol>
        </VRow>
        <div class="employee-shift-card__chips mt-4" role="list" :aria-label="t('hr.employees.shiftLinkedModulesAria')">
          <span class="text-caption text-medium-emphasis d-block mb-2 text-wrap text-break">{{ t('hr.employees.shiftLinkedLabel') }}</span>
          <div class="employee-shift-card__chips-inner d-flex flex-wrap gap-2">
            <VChip size="small" variant="tonal" color="primary" prepend-icon="tabler-calendar-check" role="listitem">
              {{ t('hr.employees.shiftLinkAttendance') }}
            </VChip>
            <VChip size="small" variant="tonal" color="secondary" prepend-icon="tabler-user-off" role="listitem">
              {{ t('hr.employees.shiftLinkAbsence') }}
            </VChip>
            <VChip size="small" variant="tonal" color="info" prepend-icon="tabler-beach" role="listitem">
              {{ t('hr.employees.shiftLinkLeaves') }}
            </VChip>
            <VChip size="small" variant="tonal" color="warning" prepend-icon="tabler-clock-pause" role="listitem">
              {{ t('hr.employees.shiftLinkPermissions') }}
            </VChip>
            <VChip size="small" variant="tonal" color="success" prepend-icon="tabler-currency-dollar" role="listitem">
              {{ t('hr.employees.shiftLinkAdvances') }}
            </VChip>
            <VChip size="small" variant="tonal" color="deep-purple" prepend-icon="tabler-wallet" role="listitem">
              {{ t('hr.employees.shiftLinkPayroll') }}
            </VChip>
          </div>
        </div>
      </template>
    </VCardText>
  </VCard>
</template>

<style scoped lang="scss">
.employee-shift-card {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  overflow-x: hidden;
  overflow-y: visible;
  width: 100%;
  max-width: 100%;
  min-width: 0;
  box-sizing: border-box;
}

/* نص البطاقة: لا يقص التلميحات/الرسائل عمودياً */
.employee-shift-card :deep(.v-card-text) {
  overflow-x: hidden;
  overflow-y: visible;
}

.employee-shift-card--embedded {
  background: rgb(var(--v-theme-surface)) !important;
  border-color: rgba(var(--v-theme-on-surface), 0.12) !important;
  box-shadow: inset 0 1px 0 rgba(var(--v-theme-on-surface), 0.04);
}

.employee-shift-card__icon-wrap {
  width: 48px;
  height: 48px;
  min-width: 48px;
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(var(--v-theme-primary), 0.1);
}

.employee-shift-card__title {
  background: linear-gradient(
    135deg,
    rgba(var(--v-theme-primary), 0.06) 0%,
    transparent 55%
  );
}

.employee-shift-card__intro {
  line-height: 1.65;
  overflow-wrap: anywhere;
  word-break: break-word;
}

.employee-shift-card__subtitle {
  line-height: 1.55;
  overflow-wrap: anywhere;
  word-break: break-word;
  color: rgba(var(--v-theme-on-surface), 0.78) !important;
  opacity: 1 !important;
}

.employee-shift-card__grid {
  margin-inline: 0 !important;
}

.employee-shift-card__col {
  flex: 0 0 100%;
  max-width: 100%;
  min-width: 0;
}

@media (min-width: 1400px) {
  .employee-shift-card__grid > .employee-shift-card__col--shift {
    flex: 0 0 58.333333%;
    max-width: 58.333333%;
  }

  .employee-shift-card__grid > .employee-shift-card__col--from {
    flex: 0 0 41.666667%;
    max-width: 41.666667%;
  }
}

.employee-shift-card__field {
  width: 100%;
  max-width: 100%;
}

.employee-shift-card__field :deep(.v-field),
.employee-shift-card__field :deep(.app-text-field) {
  max-width: 100%;
}

.employee-shift-card__field :deep(.v-field__input) {
  flex-wrap: wrap;
  align-items: flex-start;
  align-self: stretch;
  min-width: 0;
  min-height: 2.75rem;
  padding-block: 6px;
}

/* اختيار الوردية متعدد الأسطر دون قص */
.employee-shift-card__field :deep(.v-field--variant-outlined .v-field__outline) {
  align-items: stretch;
}

.employee-shift-card__field :deep(.v-messages) {
  overflow: visible;
  word-break: break-word;
  overflow-wrap: anywhere;
}

.employee-shift-card__selection {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 2px;
  max-width: 100%;
  text-align: start;
}

.employee-shift-card__selection-name {
  font-size: 0.9375rem;
  line-height: 1.35;
  overflow-wrap: anywhere;
  word-break: break-word;
}

.employee-shift-card__selection-time {
  font-size: 0.75rem;
  line-height: 1.3;
  overflow-wrap: anywhere;
}

.employee-shift-card__chips-inner {
  width: 100%;
  max-width: 100%;
  box-sizing: border-box;
  overflow-x: auto;
  overflow-y: visible;
  padding-bottom: 4px;
  -webkit-overflow-scrolling: touch;
  justify-content: flex-start;
}

.employee-shift-card__chips-inner :deep(.v-chip) {
  max-width: 100%;
}

.employee-shift-card__chips-inner :deep(.v-chip__content) {
  white-space: normal;
  text-align: center;
  line-height: 1.25;
  overflow-wrap: anywhere;
}

.employee-shift-card__field :deep(.v-select .v-field) {
  min-height: 56px;
}

@media (max-width: 599px) {
  .employee-shift-card__title {
    padding-inline: 16px !important;
    padding-block: 16px !important;
  }

  .employee-shift-card__manage {
    width: 100%;
    justify-content: center;
  }

  :deep(.employee-shift-card__field .v-field) {
    font-size: 1rem;
  }
}
</style>
