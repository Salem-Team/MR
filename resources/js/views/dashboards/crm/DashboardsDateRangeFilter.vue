<script setup lang="ts">
import AppDateTimePicker from '@core/components/app-form-elements/AppDateTimePicker.vue'
import { onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { Options } from 'flatpickr/dist/types/options'
import { useDashboardStore } from '@/stores/dashboardStore'

const { t } = useI18n()
const dashboardStore = useDashboardStore()

const dateRange = ref('')
const selectedPreset = ref('last_30_days')

const presets = [
  { title: 'last_7_days', value: 'last_7_days', icon: 'tabler-calendar-week' },
  { title: 'last_30_days', value: 'last_30_days', icon: 'tabler-calendar-month' },
  { title: 'last_month', value: 'last_month', icon: 'tabler-calendar-event' },
  { title: 'custom_range', value: 'custom', icon: 'tabler-calendar-search' },
]

const flatpickrConfig: Options = {
  mode: 'range',
  dateFormat: 'Y-m-d',
  allowInput: true,
  monthSelectorType: 'static',
}

/** فاصل النطاق في اللوكيل العربي للـ flatpickr (مع دعم القيم القديمة بـ to) */
const RANGE_SEPARATOR = ' إلى '
const RANGE_SEPARATOR_RE = /\s+(?:to|إلى)\s+/u

function formatDate(date: Date) {
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

function updateDateFromPreset(preset: string) {
  const today = new Date()
  let start = new Date()
  let end = new Date()

  switch (preset) {
    case 'last_7_days':
      // Inclusive 7-day window: today and the 6 previous days
      start = new Date(today.getTime() - 6 * 24 * 60 * 60 * 1000)
      end = new Date()
      break
    case 'last_30_days':
      start = new Date(today.getTime() - 30 * 24 * 60 * 60 * 1000)
      end = new Date()
      break
    case 'last_month':
      start = new Date(today.getFullYear(), today.getMonth() - 1, 1)
      end = new Date(today.getFullYear(), today.getMonth(), 0)
      break
    case 'custom':
      return
  }

  const startStr = formatDate(start)
  const endStr = formatDate(end)
  dateRange.value = startStr === endStr ? startStr : `${startStr}${RANGE_SEPARATOR}${endStr}`

  dashboardStore.updatePeriod(startStr, endStr, t(`filters.${preset}`))
}

onMounted(() => {
  // Use store preference if exists, otherwise default to last 30 days
  if (!dashboardStore.startDate) {
    updateDateFromPreset('last_30_days')
  }
  else {
    // Sync UI with current store state
    const start = dashboardStore.startDate
    const end = dashboardStore.endDate
    dateRange.value = start === end ? start : `${start}${RANGE_SEPARATOR}${end}`

    // Reverse map preset if possible
    const foundPreset = presets.find(p => t(`filters.${p.value}`) === dashboardStore.periodLabel)
    if (foundPreset)
      selectedPreset.value = foundPreset.value
  }
})

watch(dateRange, (val) => {
  if (!val)
    return
  const parts = val.split(RANGE_SEPARATOR_RE)
  if (parts.length === 2) {
    const [start, end] = parts
    dashboardStore.updatePeriod(start, end, `${start} - ${end}`)
    selectedPreset.value = 'custom'
  }
  else {
    dashboardStore.updatePeriod(val, val, val)
    selectedPreset.value = 'custom'
  }
})
</script>

<template>
  <div class="header-date-filter">
    <VMenu :close-on-content-click="false" transition="scroll-y-transition" origin="top right">
      <template #activator="{ props }">
        <div class="date-trigger-pill ripple-effect" v-bind="props" role="button" aria-haspopup="dialog" aria-expanded="false">
          <div class="icon-orb">
            <VIcon icon="tabler-calendar-bolt" size="20" />
          </div>
          <div class="date-info">
            <span class="label text-uppercase">{{ t('filters.select_range') }}</span>
            <span class="value">{{ dashboardStore.periodLabel }}</span>
          </div>
          <VIcon icon="tabler-chevron-down" size="16" class="chevron" />
        </div>
      </template>

      <VCard class="date-picker-dropdown glass-card mt-2">
        <div class="d-flex">
          <!-- Sidebar Presets -->
          <div class="presets-nav pa-2">
            <div
              v-for="p in presets"
              :key="p.value"
              class="preset-btn"
              :class="{ 'is-active': selectedPreset === p.value }"
              @click="updateDateFromPreset(p.value); selectedPreset = p.value"
            >
              <VIcon :icon="p.icon" size="16" class="mr-2" />
              <span>{{ t(`filters.${p.title}`) }}</span>
              <VIcon v-if="selectedPreset === p.value" icon="tabler-check" size="14" class="ml-auto text-primary" />
            </div>
          </div>

          <!-- Calendar Custom Body -->
          <div class="calendar-body pa-4">
            <div class="section-title d-flex align-center mb-4">
              <VIcon icon="tabler-settings-automation" size="18" class="mr-2 text-primary" />
              <span class="text-overline">{{ t('filters.custom_range') }}</span>
            </div>

            <AppDateTimePicker
              v-model="dateRange"
              :config="flatpickrConfig"
              variant="filled"
              density="compact"
              hide-details
              class="modern-flatpickr"
            />

            <div class="quick-info mt-4 pa-3 rounded bg-surface-variant-lighten-4 opacity-70">
              <div class="d-flex align-center text-caption">
                <VIcon icon="tabler-info-circle" size="14" class="mr-1" />
                <span>{{ t('filters.select_range') }}: {{ dashboardStore.startDate }} → {{ dashboardStore.endDate }}</span>
              </div>
            </div>
          </div>
        </div>
      </VCard>
    </VMenu>
  </div>
</template>

<style lang="scss" scoped>
.header-date-filter {
  --filter-surface: rgb(var(--v-theme-surface));
  --filter-on: rgb(var(--v-theme-on-surface));
  --filter-border: rgba(var(--v-theme-on-surface), 0.1);

  .date-trigger-pill {
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: 40px;
    padding: 8px 12px 8px 10px;
    background: var(--filter-surface);
    border: 1px solid var(--filter-border);
    border-radius: 10px;
    cursor: pointer;
    transition: border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;

    &:hover {
      border-color: rgba(var(--v-theme-primary), 0.35);
      background: rgba(var(--v-theme-on-surface), 0.03);
      box-shadow: 0 2px 12px rgba(var(--v-theme-primary), 0.08);

      .icon-orb {
        background: rgba(var(--v-theme-primary), 0.15);
        color: rgb(var(--v-theme-primary));
      }
      .chevron {
        opacity: 0.9;
      }
    }

    .icon-orb {
      width: 32px;
      height: 32px;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      background: rgba(var(--v-theme-primary), 0.1);
      color: rgb(var(--v-theme-primary));
      border-radius: 8px;
      transition: background 0.2s ease, color 0.2s ease;
    }

    .date-info {
      display: flex;
      flex-direction: column;
      line-height: 1.25;
      min-width: 0;

      .label {
        font-size: 0.625rem;
        font-weight: 600;
        letter-spacing: 0.04em;
        color: var(--filter-on);
        opacity: 0.65;
      }

      .value {
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--filter-on);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
      }
    }

    .chevron {
      flex-shrink: 0;
      opacity: 0.65;
      transition: opacity 0.2s ease;
    }

    &:focus-visible {
      outline: 2px solid rgb(var(--v-theme-primary));
      outline-offset: 2px;
    }
  }

  @media (max-width: 919px) {
    .date-trigger-pill {
      padding-inline: 10px;
      gap: 8px;
      .date-info .value {
        font-size: 0.75rem;
      }
      .date-info .label {
        font-size: 0.6rem;
      }
    }
  }

  @media (max-width: 600px) {
    .date-trigger-pill {
      padding-inline: 8px;
      gap: 8px;
      .icon-orb {
        width: 28px;
        height: 28px;
      }
      .date-info .value {
        max-width: 88px;
      }
    }
  }

  @media (max-width: 380px) {
    .date-trigger-pill {
      padding: 8px;
      gap: 0;
      .date-info,
      .chevron {
        display: none;
      }
      .icon-orb {
        width: 40px;
        height: 40px;
      }
    }
  }
}

.date-picker-dropdown {
  background: rgb(var(--v-theme-surface)) !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12) !important;
  border-radius: 16px !important;
  box-shadow: 0 16px 48px rgba(0, 0, 0, 0.15) !important;
  overflow: hidden;
  animation: dropdownAppear 0.3s ease-out;

  .presets-nav {
    width: 170px;
    background: rgba(var(--v-theme-on-surface), 0.03);
    border-right: 1px solid rgba(var(--v-theme-on-surface), 0.08);

    .preset-btn {
      display: flex;
      align-items: center;
      padding: 10px 14px;
      border-radius: 10px;
      cursor: pointer;
      font-size: 0.8125rem;
      font-weight: 500;
      color: rgb(var(--v-theme-on-surface));
      opacity: 0.8;
      transition: all 0.2s;
      margin-bottom: 4px;

      &:hover {
        background: rgba(var(--v-theme-on-surface), 0.06);
        opacity: 1;
      }

      &.is-active {
        background: rgba(var(--v-theme-primary), 0.12);
        color: rgb(var(--v-theme-primary));
        font-weight: 600;
        opacity: 1;
      }
    }
  }

  .calendar-body {
    min-width: 280px;
  }
}

@media (max-width: 600px) {
  .date-picker-dropdown {
    flex-direction: column;
    max-width: 100vw;
    .presets-nav {
      width: 100%;
      border-right: none;
      border-bottom: 1px solid rgba(var(--v-theme-on-surface), 0.08);
    }
  }
}

.modern-flatpickr :deep(.v-field) {
  border-radius: 12px !important;
  background: rgba(var(--v-theme-on-surface), 0.04) !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12) !important;

  &:hover {
    border-color: rgba(var(--v-theme-primary), 0.3) !important;
  }
}

@keyframes dropdownAppear {
  from { opacity: 0; transform: translateY(-10px) scale(0.98); }
  to { opacity: 1; transform: translateY(0) scale(1); }
}

.ripple-effect {
  position: relative;
  overflow: hidden;
  transform: translate3d(0, 0, 0);

  &:after {
    content: "";
    display: block;
    position: absolute;
    width: 100%;
    height: 100%;
    top: 0;
    left: 0;
    pointer-events: none;
    background-image: radial-gradient(circle, #fff 10%, transparent 10.01%);
    background-repeat: no-repeat;
    background-position: 50%;
    transform: scale(10, 10);
    opacity: 0;
    transition: transform .5s, opacity 1s;
  }

  &:active:after {
    transform: scale(0, 0);
    opacity: .3;
    transition: 0s;
  }
}
</style>
