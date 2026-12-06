<script setup lang="ts">
/**
 * Professional error content — matches system design (Vuetify, RTL, theme).
 * Clear hierarchy, soft icon background, actionable steps, primary CTA.
 */
import { computed } from 'vue'
import { router } from '@inertiajs/vue3'
import type { ErrorAction, ErrorType } from '@/offline/errorTypes'
import { getErrorMeta } from '@/offline/errorTypes'
import { useErrorStore } from '@/stores/errorStore'
import { useNetworkStore } from '@/offline/networkStore'

const props = withDefaults(
  defineProps<{
    errorType: ErrorType
    message?: string
    timestamp?: number
    operation?: string
    networkStatus?: string
    details?: Record<string, unknown>
    hideTitle?: boolean
  }>(),
  { timestamp: () => Date.now(), hideTitle: false },
)

const errorStore = useErrorStore()
const networkStore = useNetworkStore()

const meta = computed(() => getErrorMeta(props.errorType))
const sortedSteps = computed(() => [...(meta.value?.steps ?? [])].sort((a, b) => a.order - b.order))
const contextLines = computed(() => {
  const lines: string[] = []
  if (props.timestamp) {
    const d = new Date(props.timestamp)
    lines.push(`الوقت: ${d.toLocaleString('ar-SA')}`)
  }
  if (props.operation)
    lines.push(`العملية: ${props.operation}`)
  if (props.networkStatus !== undefined) {
    const status = props.networkStatus || networkStore.status
    lines.push(`حالة الشبكة: ${status === 'online' ? 'متصل' : status === 'offline' ? 'غير متصل' : 'غير مستقرة'}`)
  }
  return lines
})

const iconColor = computed(() => {
  const t = props.errorType
  if (t === 'unauthorized' || t === 'permission_denied')
    return 'warning'
  if (t === 'resource_not_found')
    return 'info'
  if (t === 'offline_mode')
    return 'secondary'
  return 'error'
})

function runAction(action: ErrorAction) {
  switch (action.action) {
    case 'retry':
      errorStore.clearError()
      router.reload()
      break
    case 'reload':
      window.location.reload()
      break
    case 'dashboard':
      errorStore.clearError()
      router.visit('/dashboard', { onError: () => router.visit('/login') })
      break
    case 'back':
      errorStore.clearError()
      window.history.back()
      break
    case 'status':
      router.visit('/dashboard', { onError: () => router.visit('/login') })
      break
    case 'login':
      router.visit('/login')
      break
    default:
      errorStore.clearError()
  }
}
</script>

<template>
  <div class="error-content">
    <div v-if="meta" class="error-content__inner">
      <template v-if="!hideTitle">
        <div class="error-content__icon-wrap" :class="`error-content__icon-wrap--${iconColor}`">
          <VIcon :icon="meta.icon" size="48" class="error-content__icon" />
        </div>
        <h1 class="error-content__title text-h4">
          {{ meta.title }}
        </h1>
        <p class="error-content__description text-body-1">
          {{ message || meta.description }}
        </p>
      </template>
      <template v-else>
        <p v-if="message" class="error-content__description text-body-1 mt-0 mb-4">
          {{ message }}
        </p>
      </template>

      <div v-if="sortedSteps.length > 0" class="error-content__steps-card rounded-lg">
        <p class="error-content__steps-heading text-subtitle-1 font-weight-semibold">
          ما الذي يمكنك فعله
        </p>
        <ol class="error-content__steps-list">
          <li v-for="step in sortedSteps" :key="step.order" class="error-content__steps-item">
            <VIcon icon="tabler-chevron-left" size="18" class="error-content__steps-bullet" />
            <span>{{ step.text }}</span>
          </li>
        </ol>
      </div>

      <div v-if="contextLines.length > 0" class="error-content__context">
        <div v-for="(line, i) in contextLines" :key="i" class="error-content__context-line">
          {{ line }}
        </div>
      </div>

      <div class="error-content__actions">
        <VBtn
          v-for="btn in meta.actions"
          :key="btn.action"
          :color="btn.primary ? 'primary' : undefined"
          :variant="btn.primary ? 'flat' : 'tonal'"
          :size="btn.primary ? 'large' : 'default'"
          class="error-content__btn"
          @click="runAction(btn)"
        >
          <VIcon
            v-if="btn.action === 'retry' || btn.action === 'reload'"
            icon="tabler-refresh"
            start
          />
          <VIcon
            v-else-if="btn.action === 'dashboard'"
            icon="tabler-layout-dashboard"
            start
          />
          <VIcon
            v-else-if="btn.action === 'back'"
            icon="tabler-arrow-right"
            start
          />
          <VIcon
            v-else-if="btn.action === 'login'"
            icon="tabler-login"
            start
          />
          {{ btn.label }}
        </VBtn>
      </div>
    </div>
  </div>
</template>

<style scoped>
.error-content {
  padding: 0.5rem 0;
  max-width: 520px;
  margin: 0 auto;
}

.error-content__inner {
  text-align: center;
}

.error-content__icon-wrap {
  width: 96px;
  height: 96px;
  margin: 0 auto 1.5rem;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
}

.error-content__icon-wrap--error {
  background: rgba(var(--v-theme-error), 0.12);
  color: rgb(var(--v-theme-error));
}

.error-content__icon-wrap--warning {
  background: rgba(var(--v-theme-warning), 0.12);
  color: rgb(var(--v-theme-warning));
}

.error-content__icon-wrap--info {
  background: rgba(var(--v-theme-info), 0.12);
  color: rgb(var(--v-theme-info));
}

.error-content__icon-wrap--secondary {
  background: rgba(var(--v-theme-on-surface), 0.08);
  color: rgba(var(--v-theme-on-surface), 0.7);
}

.error-content__icon {
  opacity: 1;
}

.error-content__title {
  font-weight: 700;
  line-height: 1.35;
  color: rgb(var(--v-theme-on-surface));
  margin: 0 0 0.75rem;
  letter-spacing: -0.01em;
}

.error-content__description {
  line-height: 1.6;
  color: rgba(var(--v-theme-on-surface), 0.78);
  margin: 0 0 1.5rem;
}

.error-content__steps-card {
  text-align: start;
  background: rgba(var(--v-theme-surface-variant), 0.4);
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 12px;
  padding: 1rem 1.25rem;
  margin-bottom: 1.5rem;
}

.error-content__steps-heading {
  font-size: 0.875rem;
  font-weight: 600;
  color: rgb(var(--v-theme-on-surface));
  margin: 0 0 0.75rem;
}

.error-content__steps-list {
  margin: 0;
  padding-inline-start: 1.25rem;
  list-style: none;
}

.error-content__steps-item {
  display: flex;
  align-items: flex-start;
  gap: 0.5rem;
  margin-bottom: 0.5rem;
  font-size: 0.9375rem;
  line-height: 1.5;
  color: rgba(var(--v-theme-on-surface), 0.85);
}

.error-content__steps-item:last-child {
  margin-bottom: 0;
}

.error-content__steps-bullet {
  flex-shrink: 0;
  margin-top: 0.15rem;
  opacity: 0.7;
}

.error-content__context {
  font-size: 0.8125rem;
  color: rgba(var(--v-theme-on-surface), 0.55);
  margin-bottom: 1.5rem;
  line-height: 1.6;
}

.error-content__context-line {
  margin-bottom: 0.25rem;
}

.error-content__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  justify-content: center;
}

.error-content__btn {
  text-transform: none;
  font-weight: 600;
  letter-spacing: 0;
}
</style>
