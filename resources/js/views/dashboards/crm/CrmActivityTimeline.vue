<script lang="ts" setup>
import { useI18n } from 'vue-i18n'

const props = withDefaults(
  defineProps<{
    activities?: Array<{
      type: string
      title: string
      description: string
      date: string
      date_raw: string
      status: string | null
      amount: number | null
    }>
    /** عند true يُعرض المحتوى فقط بدون كارد وعنوان (للدمج في صفحة الداشبورد) */
    embedded?: boolean
  }>(),
  { embedded: false },
)

const { t } = useI18n()

function getActivityIcon(type: string) {
  const iconMap: Record<string, string> = {
    invoice: 'tabler-file-invoice',
    payment: 'tabler-arrow-down-left',
    project: 'tabler-briefcase',
    task: 'tabler-checkbox',
  }
  return iconMap[type] || 'tabler-circle-check'
}

function getActivityColor(type: string) {
  const colorMap: Record<string, string> = {
    invoice: 'warning',
    payment: 'success',
    project: 'primary',
    task: 'info',
  }
  return colorMap[type] || 'secondary'
}

function formatCurrency(amount: number) {
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 0,
  }).format(amount)
}
</script>

<template>
  <!-- embedded: محتوى فقط للدمج داخل كارد الداشبورد -->
  <div v-if="props.embedded" class="activity-timeline-root embedded">
    <div class="flex-grow-1 overflow-auto custom-scrollbar">
      <VTimeline
        v-if="props.activities && props.activities.length > 0"
        side="end"
        align="start"
        line-inset="8"
        truncate-line="both"
        density="compact"
        class="enterprise-timeline"
      >
        <VTimelineItem
          v-for="(activity, index) in props.activities"
          :key="index"
          :dot-color="getActivityColor(activity.type)"
          size="x-small"
          fill-dot
        >
          <template #icon>
            <VIcon :icon="getActivityIcon(activity.type)" size="12" color="white" />
          </template>
          <div class="d-flex flex-column gap-1 mb-2">
            <div class="d-flex justify-space-between align-center">
              <span class="text-body-2 font-weight-bold text-high-emphasis">{{ activity.title }}</span>
              <span class="text-caption opacity-60 font-weight-medium">{{ activity.date }}</span>
            </div>
            <p class="text-caption text-medium-emphasis mb-0 opacity-80 line-height-1-4">
              {{ activity.description }}
            </p>
          </div>
          <div v-if="activity.amount" class="mt-2">
            <VChip size="x-small" :color="getActivityColor(activity.type)" variant="tonal" class="font-weight-bold px-2">
              {{ formatCurrency(activity.amount) }}
            </VChip>
          </div>
        </VTimelineItem>
      </VTimeline>
      <div v-else class="text-center py-8 d-flex flex-column align-center justify-center opacity-60">
        <VIcon icon="tabler-calendar-off" size="48" class="mb-3 text-medium-emphasis" />
        <p class="text-body-2 text-medium-emphasis mb-0">
          {{ t('dashboard.noActivities') }}
        </p>
      </div>
    </div>
  </div>

  <!-- standalone: كارد كامل مع عنوان -->
  <VCard v-else class="glass-morph h-100 d-flex flex-column overflow-hidden" elevation="4">
    <VCardTitle class="px-6 py-4 d-flex align-center gap-2">
      <VIcon icon="tabler-list-details" color="info" class="opacity-70" />
      <span class="font-weight-bold letter-spacing-tight">{{ t('dashboard.activityTimeline') }}</span>
      <VSpacer />
      <div class="me-n2">
        <VBtn icon variant="text" size="small" color="medium-emphasis" class="opacity-70">
          <VIcon icon="tabler-dots-vertical" />
        </VBtn>
      </div>
    </VCardTitle>
    <VDivider />
    <VCardText class="flex-grow-1 pa-6 overflow-auto custom-scrollbar">
      <VTimeline
        v-if="props.activities && props.activities.length > 0"
        side="end"
        align="start"
        line-inset="8"
        truncate-line="both"
        density="compact"
        class="enterprise-timeline"
      >
        <VTimelineItem
          v-for="(activity, index) in props.activities"
          :key="index"
          :dot-color="getActivityColor(activity.type)"
          size="x-small"
          fill-dot
        >
          <template #icon>
            <VIcon :icon="getActivityIcon(activity.type)" size="12" color="white" />
          </template>
          <div class="d-flex flex-column gap-1 mb-2">
            <div class="d-flex justify-space-between align-center">
              <span class="text-body-2 font-weight-bold text-high-emphasis">{{ activity.title }}</span>
              <span class="text-caption opacity-60 font-weight-medium">{{ activity.date }}</span>
            </div>
            <p class="text-caption text-medium-emphasis mb-0 opacity-80 line-height-1-4">
              {{ activity.description }}
            </p>
          </div>
          <div v-if="activity.amount" class="mt-2">
            <VChip size="x-small" :color="getActivityColor(activity.type)" variant="tonal" class="font-weight-bold px-2">
              {{ formatCurrency(activity.amount) }}
            </VChip>
          </div>
        </VTimelineItem>
      </VTimeline>
      <div v-else class="text-center py-12 d-flex flex-column align-center justify-center h-100 opacity-60">
        <VIcon icon="tabler-calendar-off" size="48" class="mb-3 text-medium-emphasis" />
        <p class="text-body-2 text-medium-emphasis mb-0">
          {{ t('dashboard.noActivities') }}
        </p>
      </div>
    </VCardText>
  </VCard>
</template>

<style lang="scss" scoped>
.glass-morph {
  background: rgb(var(--v-theme-surface)) !important;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.1) !important;
  border-radius: 16px !important;
}

.letter-spacing-tight {
  letter-spacing: -0.025em;
}

.line-height-1-4 {
  line-height: 1.4 !important;
}

.custom-scrollbar {
  &::-webkit-scrollbar {
    width: 4px;
  }
  &::-webkit-scrollbar-thumb {
    background: rgba(var(--v-theme-on-surface), 0.1);
    border-radius: 4px;
  }
}

.enterprise-timeline {
  :deep(.v-timeline-divider__dot) {
    box-shadow: 0 0 0 4px rgba(var(--v-theme-surface), 1);
  }

  :deep(.v-timeline-item__body) {
    padding-bottom: 24px !important;
    padding-inline-start: 20px !important;
  }

  :deep(.v-timeline-divider__line) {
    background: rgba(var(--v-theme-on-surface), 0.08);
  }
}

:deep(.v-timeline-item:last-child .v-timeline-item__body) {
  padding-bottom: 0 !important;
}
</style>
