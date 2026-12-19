<script setup lang="ts">
/**
 * Professional full-page error view — premium redesign with gradient header.
 * Used for 403, 404, 500 and client-side errors.
 */
import { computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ErrorPageContent from '@/components/ErrorPageContent.vue'
import type { ErrorType } from '@/offline/errorTypes'
import { ERROR_TYPES, getErrorMeta } from '@/offline/errorTypes'
import { useBranding } from '@/composables/useBranding'

const props = withDefaults(
  defineProps<{
    type?: string
    message?: string
    timestamp?: number | string
    operation?: string
    networkStatus?: string
    statusCode?: number
  }>(),
  { type: 'unexpected_system_error' },
)

definePage({
  meta: {
    layout: 'blank',
    public: true,
  },
})

const { displayName, logoUrl, primaryColor, secondaryColor } = useBranding()

const errorType = computed<ErrorType>(() => {
  const t = props.type as ErrorType
  return Object.values(ERROR_TYPES).includes(t) ? t : ERROR_TYPES.UNEXPECTED_SYSTEM_ERROR
})

const normalizedTimestamp = computed(() => {
  const ts = props.timestamp
  if (ts == null)
    return Date.now()
  const n = typeof ts === 'string' ? Number.parseInt(ts, 10) : ts
  return Number.isFinite(n) ? n : Date.now()
})

const meta = computed(() => getErrorMeta(errorType.value))

const headerGradient = computed(() => {
  const t = errorType.value
  if (t === 'unauthorized' || t === 'permission_denied')
    return 'linear-gradient(135deg, #b45309 0%, #d97706 100%)'
  if (t === 'resource_not_found')
    return 'linear-gradient(135deg, #0369a1 0%, #0ea5e9 100%)'
  if (t === 'offline_mode')
    return 'linear-gradient(135deg, #475569 0%, #64748b 100%)'
  return `linear-gradient(135deg, ${secondaryColor.value} 0%, ${primaryColor.value} 100%)`
})

const headerIcon = computed(() => meta.value?.icon ?? 'tabler-alert-circle')

const errorChipColor = computed(() => {
  const c = props.statusCode
  if (c == null)
    return 'warning'
  if (c === 404)
    return 'info'
  if (c === 503 || c === 429 || c === 401 || c === 403 || c === 419)
    return 'warning'
  if (c >= 500)
    return 'error'
  return 'warning'
})

const goBack = () => window.history.length > 1 ? window.history.back() : router.visit('/dashboard')

const pageTitle = computed(() => `${meta.value?.title ?? 'خطأ'} | ${displayName.value}`)
</script>

<template>
  <Head :title="pageTitle" />

  <!-- «غير مسموح» — تظهر داخل هيكل النظام للمستخدم المسجَّل -->
  <div v-if="errorType === 'permission_denied'" class="denied" dir="rtl">
    <VCard class="denied__card" elevation="2">
      <svg class="denied__art" viewBox="0 0 240 150" aria-hidden="true">
        <g fill="rgb(var(--v-theme-info))">
          <path d="M70 18c22-16 46-4 66-8s46 4 52 30 20 30 8 54-34 30-64 30-86 6-90-26 10-28 8-48 6-22 20-32Z" opacity=".10" />
          <path d="M42 134C22 118 14 92 22 76c14 8 20 22 20 34 2-16 12-24 20-24-2 22-6 38-14 48Z" opacity=".35" />
          <path d="M198 134c-8-12-10-28-6-42 6 6 9 14 9 22 3-10 9-16 17-16-1 18-8 30-20 36Z" opacity=".35" />
          <ellipse cx="120" cy="136" rx="96" ry="5" opacity=".15" />
        </g>
        <g fill="rgb(var(--v-theme-error))">
          <path d="M120 18c16 9 30 13 48 15v42c0 30-20 48-48 61-28-13-48-31-48-61V33c18-2 32-6 48-15Z" />
          <path d="m178 22 7-13m-1 24 14-9m-9 20 15 1" stroke="rgb(var(--v-theme-error))" stroke-width="3" stroke-linecap="round" />
        </g>
        <path d="M107 68V58a13 13 0 0 1 26 0v10" fill="none" stroke="#fff" stroke-width="7" />
        <rect x="99" y="66" width="42" height="34" rx="4" fill="#fff" />
        <path d="M120 75a5 5 0 0 1 2.5 9.3V91h-5v-6.7A5 5 0 0 1 120 75Z" fill="rgb(var(--v-theme-error))" />
        <circle cx="166" cy="102" r="22" fill="rgb(var(--v-theme-error))" stroke="rgb(var(--v-theme-surface))" stroke-width="4" />
        <rect x="154" y="99" width="24" height="6" rx="3" fill="#fff" />
      </svg>

      <h1 class="text-h4 font-weight-bold mb-3">عذراً، لا تملك صلاحية الوصول</h1>
      <p class="text-body-1 text-medium-emphasis mb-4">
        ليس لديك الأذونات اللازمة للوصول إلى هذه الصفحة أو تنفيذ هذا الإجراء.
      </p>
      <p v-if="props.message" class="text-body-2 mb-4">{{ props.message }}</p>
      <VChip color="error" variant="tonal" size="large" prepend-icon="tabler-alert-triangle" dir="ltr">
        Access Denied · 403
      </VChip>

      <VDivider class="my-6" />

      <VBtn variant="outlined" color="info" size="large" class="denied__back" append-icon="tabler-arrow-left" @click="goBack">
        العودة للصفحة السابقة
      </VBtn>
      <p class="text-body-2 text-medium-emphasis mt-4 mb-0">
        <VIcon icon="tabler-headset" size="18" class="me-1" />
        إذا كنت تعتقد أن هذا خطأ، يُرجى التواصل مع مسؤول النظام
      </p>
    </VCard>
  </div>

  <div v-else class="error-page auth-wrapper bg-surface" dir="rtl">
    <!-- Background orbs -->
    <div class="error-page__bg" aria-hidden="true">
      <div class="error-page__orb error-page__orb--1" />
      <div class="error-page__orb error-page__orb--2" />
    </div>

    <!-- Brand (ROOTK white-label) -->
    <Link href="/" class="error-page__brand">
      <img :src="logoUrl" :alt="displayName" class="error-page__brand-logo" width="40" height="40">
      <span class="error-page__brand-title">{{ displayName }}</span>
    </Link>

    <!-- Card -->
    <div class="error-page__card-wrap">
      <VCard class="error-page__card" max-width="540" elevation="0">
        <!-- Gradient Header -->
        <div
          class="error-page__header"
          :style="{ background: headerGradient }"
        >
          <div class="error-page__header-icon-wrap">
            <VIcon
              :icon="headerIcon"
              size="44"
              color="white"
              class="error-page__header-icon"
            />
          </div>
          <div class="error-page__header-text">
            <h1 class="error-page__header-title">
              {{ meta?.title ?? 'حدث خطأ' }}
            </h1>
            <p v-if="meta?.description" class="error-page__header-subtitle">
              {{ meta.description }}
            </p>
          </div>
          <VChip
            v-if="props.statusCode"
            :color="errorChipColor"
            variant="elevated"
            size="small"
            class="error-page__status-chip"
            elevation="1"
          >
            {{ props.statusCode }}
          </VChip>
        </div>

        <!-- Content -->
        <VCardText class="pa-5 pa-sm-6">
          <ErrorPageContent
            :error-type="errorType"
            :message="props.message"
            :timestamp="normalizedTimestamp"
            :operation="props.operation"
            :network-status="props.networkStatus"
            hide-title
          />
        </VCardText>
      </VCard>
    </div>

    <!-- Footer -->
    <p class="error-page__foot text-medium-emphasis text-caption mt-4">
      {{ displayName }}
    </p>
  </div>
</template>

<style scoped>
.denied {
  display: flex;
  justify-content: center;
  padding: 1.5rem 0.5rem;
}

.denied__card {
  width: 100%;
  max-width: 720px;
  padding: 2rem clamp(1rem, 6vw, 4rem);
  text-align: center;
}

.denied__art {
  width: min(280px, 80%);
  margin-bottom: 1rem;
}

.denied__back {
  min-width: min(320px, 100%);
}

.error-page {
  position: relative;
  min-height: 100dvh;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 2rem 1rem 3rem;
  overflow: hidden;
}

/* Background orbs */
.error-page__bg {
  position: fixed;
  inset: 0;
  pointer-events: none;
  z-index: 0;
  overflow: hidden;
}

.error-page__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(56px);
  opacity: 0.35;
}

.error-page__orb--1 {
  width: 320px;
  height: 320px;
  top: 5%;
  left: 8%;
  background: rgba(var(--brand-secondary-rgb), 0.22);
}

.error-page__orb--2 {
  width: 240px;
  height: 240px;
  bottom: 12%;
  right: 6%;
  background: rgba(59, 130, 246, 0.16);
}

/* Brand */
.error-page__brand {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  gap: 0.75rem;
  text-decoration: none;
  color: rgb(var(--v-theme-on-surface));
  margin-bottom: 1.75rem;
  transition: opacity 0.2s ease;
}

.error-page__brand:hover {
  opacity: 0.82;
}

.error-page__brand :deep(.app-logo-img),
.error-page__brand-logo {
  height: 40px;
  width: auto;
  max-width: 120px;
  object-fit: contain;
}

.error-page__brand-title {
  font-size: 1.2rem;
  font-weight: 700;
  letter-spacing: -0.02em;
}

/* Card wrap */
.error-page__card-wrap {
  position: relative;
  z-index: 1;
  width: 100%;
  max-width: 540px;
  flex: 1;
  display: flex;
  align-items: flex-start;
  justify-content: center;
}

/* Card */
.error-page__card {
  width: 100%;
  border-radius: 20px !important;
  overflow: hidden;
  border: 1px solid rgba(var(--v-border-color), 0.08);
  box-shadow:
    0 4px 24px rgba(var(--brand-secondary-rgb), 0.1),
    0 1px 4px rgba(15, 23, 42, 0.06);
  transition: box-shadow 0.25s ease;
  animation: card-in 0.45s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}

.error-page__card:hover {
  box-shadow:
    0 8px 40px rgba(var(--brand-secondary-rgb), 0.14),
    0 2px 8px rgba(15, 23, 42, 0.06);
}

/* Gradient header */
.error-page__header {
  padding: 1.75rem 1.5rem 1.5rem;
  display: flex;
  align-items: flex-start;
  gap: 1.1rem;
  position: relative;
}

.error-page__header-icon-wrap {
  flex-shrink: 0;
  width: 56px;
  height: 56px;
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.18);
  backdrop-filter: blur(8px);
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.12);
  animation: icon-pulse 2.5s ease-in-out infinite;
}

.error-page__header-text {
  flex: 1;
  min-width: 0;
}

.error-page__header-title {
  font-size: 1.15rem;
  font-weight: 700;
  line-height: 1.4;
  color: #fff;
  margin: 0 0 0.4rem;
  letter-spacing: -0.01em;
}

@media (min-width: 480px) {
  .error-page__header-title {
    font-size: 1.3rem;
  }
}

.error-page__header-subtitle {
  font-size: 0.875rem;
  color: rgba(255, 255, 255, 0.82);
  margin: 0;
  line-height: 1.55;
}

.error-page__status-chip {
  position: absolute;
  top: 1.1rem;
  left: 1.1rem;
  font-weight: 700;
  font-size: 0.8rem;
  letter-spacing: 0.03em;
}

.error-page__foot {
  position: relative;
  z-index: 1;
}

/* Animations */
@keyframes card-in {
  from {
    opacity: 0;
    transform: translateY(28px) scale(0.97);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

@keyframes icon-pulse {
  0%, 100% {
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.12);
  }
  50% {
    box-shadow: 0 2px 16px rgba(255, 255, 255, 0.25);
  }
}

@media (prefers-reduced-motion: reduce) {
  .error-page__card {
    animation: none;
  }

  .error-page__header-icon-wrap {
    animation: none;
  }
}
</style>
