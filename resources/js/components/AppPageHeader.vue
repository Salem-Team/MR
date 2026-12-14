<script setup lang="ts">
import { computed } from 'vue'

/**
 * رأس صفحة موحّد — مستوى SaaS احترافي، RTL، فاتح/داكن.
 * `gradient`: بطاقة علوية بعلامة تجارية (مثل الفروع / المشاريع / الرواتب).
 */
const props = withDefaults(
  defineProps<{
    title: string
    subtitle?: string
    icon?: string
    iconColor?: string
    variant?: 'default' | 'gradient' | 'ink'
  }>(),
  {
    iconColor: 'primary',
    variant: 'default',
  },
)

const resolvedIconColor = computed(() =>
  props.variant === 'gradient' || props.variant === 'ink' ? 'white' : props.iconColor,
)

const rootClass = computed(() => [
  'app-page-header',
  props.variant === 'gradient' && 'app-page-header--gradient',
  props.variant === 'ink' && 'app-page-header--ink',
])
</script>

<template>
  <header :class="rootClass">
    <div class="app-page-header__inner">
      <div class="app-page-header__lead">
        <div
          v-if="icon || $slots.icon"
          class="app-page-header__icon-wrap"
          aria-hidden="true"
        >
          <slot name="icon">
            <VIcon
              :icon="icon"
              size="32"
              :color="resolvedIconColor"
            />
          </slot>
        </div>
        <div class="app-page-header__titles">
          <slot name="eyebrow" />
          <div class="app-page-header__title-row">
            <h1 class="app-page-header__title">
              {{ title }}
            </h1>
            <slot name="title-append" />
          </div>
          <p
            v-if="subtitle"
            class="app-page-header__subtitle"
          >
            {{ subtitle }}
          </p>
          <slot name="meta" />
        </div>
      </div>
      <div
        v-if="$slots.actions"
        class="app-page-header__actions"
      >
        <slot name="actions" />
      </div>
    </div>
    <div
      v-if="$slots.after"
      class="app-page-header__after"
    >
      <slot name="after" />
    </div>
  </header>
</template>

<style scoped lang="scss">
.app-page-header__inner {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--ds-space-6, 1.5rem);
}

.app-page-header {
  margin-bottom: var(--ds-space-6, 1.5rem);
  padding-bottom: var(--ds-space-4, 1rem);
  border-bottom: 1px solid var(--ds-card-border);
}

.app-page-header__lead {
  display: flex;
  align-items: flex-start;
  gap: var(--ds-space-4, 1rem);
  flex: 1;
  min-width: min(100%, 17.5rem);
}

.app-page-header__icon-wrap {
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  width: 3rem;
  height: 3rem;
  border-radius: var(--ds-radius-md, 12px);
  background: rgba(var(--v-theme-primary), 0.08);
  border: 1px solid rgba(var(--v-theme-primary), 0.12);
}

.v-theme--dark .app-page-header:not(.app-page-header--gradient) .app-page-header__icon-wrap {
  background: rgba(var(--v-theme-primary), 0.12);
  border-color: rgba(var(--v-theme-primary), 0.2);
}

.app-page-header__titles {
  min-width: 0;
}

.app-page-header__title-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: var(--ds-space-3, 0.75rem);
}

.app-page-header__title {
  margin: 0;
  font-size: var(--ds-font-page-title, 1.5rem);
  font-weight: 700;
  line-height: var(--ds-line-height-tight, 1.25);
  letter-spacing: var(--ds-letter-spacing-tight, -0.02em);
  color: rgb(var(--v-theme-on-surface));
}

.app-page-header__subtitle {
  margin: var(--ds-space-2, 0.5rem) 0 0;
  font-size: var(--ds-font-body, 0.9375rem);
  line-height: var(--ds-line-height-relaxed, 1.6);
  color: rgba(var(--v-theme-on-surface), 0.68);
  max-width: 40rem;
}

.app-page-header__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ds-space-3, 0.75rem);
}

/* ─── Ink: white bordered box. Title on the start side, actions on the far
   opposite side, then tabs / search / filters in the `after` slot (inventory) ─── */
.app-page-header--ink {
  padding: 1rem 1.25rem;
  background: rgb(var(--v-theme-surface));
  border: 1px solid var(--inv-line, #e7e8ec);
  border-radius: 16px;
}

.app-page-header--ink .app-page-header__inner {
  align-items: center;
}

.app-page-header--ink .app-page-header__actions {
  margin-inline-start: auto;
}

.app-page-header--ink .app-page-header__after {
  border-top: 1px solid var(--inv-line, #e7e8ec);
  margin-top: 1rem;
  padding-top: 1rem;
}

.app-page-header--ink .app-page-header__icon-wrap {
  width: 2.75rem;
  height: 2.75rem;
  border-radius: 12px;
  background: #0b0b0c;
  border: none;
}

.v-theme--dark .app-page-header--ink .app-page-header__icon-wrap {
  background: #fff;
}

.v-theme--dark .app-page-header--ink .app-page-header__icon-wrap .v-icon {
  color: #0b0b0c !important;
}

/* ─── Gradient (علامة تجارية) ─── */
.app-page-header--gradient {
  position: relative;
  /* clip لا hidden: دائرة الزينة تخرج عن الحافة، ومع hidden يتزحلق المحتوى عند التركيز */
  overflow: clip;
  padding: clamp(1rem, 2.5vw, 2rem);
  padding-bottom: clamp(1rem, 2.5vw, 2rem);
  border-bottom: none;
  border-radius: var(--ds-radius-lg, 16px);
  border: 1px solid rgba(var(--v-theme-on-primary), 0.14);
  box-shadow: 0 10px 32px rgba(var(--v-theme-primary), 0.26);
  background: linear-gradient(
    135deg,
    rgb(var(--v-theme-primary)) 0%,
    rgb(var(--v-theme-primary-darken-1)) 100%
  );
}

.app-page-header--gradient::before {
  content: '';
  position: absolute;
  inset: 0;
  background: radial-gradient(at 0% 0%, rgba(255, 255, 255, 0.16) 0%, transparent 55%);
  pointer-events: none;
  border-radius: inherit;
}

.app-page-header--gradient::after {
  content: '';
  position: absolute;
  top: -2.5rem;
  inset-inline-end: -2.5rem;
  width: min(12rem, 45vmin);
  height: min(12rem, 45vmin);
  background: rgba(255, 255, 255, 0.08);
  border-radius: 50%;
  pointer-events: none;
}

.app-page-header--gradient .app-page-header__inner {
  position: relative;
  z-index: 1;
}

.app-page-header--gradient .app-page-header__icon-wrap {
  width: 3.5rem;
  height: 3.5rem;
  background: rgba(255, 255, 255, 0.18);
  border: 1px solid rgba(255, 255, 255, 0.28);
  backdrop-filter: blur(8px);
}

.app-page-header--gradient .app-page-header__title {
  color: rgb(var(--v-theme-on-primary));
  font-size: clamp(1.2rem, 2.2vw, 1.65rem);
}

.app-page-header--gradient .app-page-header__subtitle {
  color: rgba(var(--v-theme-on-primary), 0.88);
}

.app-page-header__after {
  margin-top: var(--ds-space-4, 1rem);
  padding-top: var(--ds-space-4, 1rem);
  border-top: 1px solid var(--ds-card-border);
  position: relative;
  z-index: 1;
}

.app-page-header--gradient .app-page-header__after {
  border-top-color: rgba(var(--v-theme-on-primary), 0.18);
}

/* الموبايل: رأس مضغوط */
@media (max-width: 599px) {
  .app-page-header {
    margin-bottom: 0.75rem;
    padding-bottom: 0.75rem;
  }

  .app-page-header--gradient {
    padding: 0.875rem;
  }

  .app-page-header__inner {
    gap: 0.75rem;
  }

  .app-page-header__icon-wrap,
  .app-page-header__subtitle {
    display: none;
  }

  .app-page-header__title {
    font-size: 1.125rem !important;
  }

  .app-page-header__actions {
    width: 100%;
    gap: 0.5rem;
  }

  /* !important: صفحات وقواعد عامة تفرض زراً بعرض كامل */
  .app-page-header__actions :deep(.v-btn) {
    flex: 1 1 auto !important;
    width: auto !important;
    padding-inline: 0.625rem;
    font-size: 0.8125rem;
  }
}
</style>

<!-- بدون scoped: يطابق html.v-theme--dark / data-theme — يمنع نصاً غير مرئي على التدرج إذا تأخّر حقن قنوات Vuetify -->
<style lang="scss">
html.v-theme--dark .app-page-header--gradient .app-page-header__title,
html[data-theme='dark'] .app-page-header--gradient .app-page-header__title,
html.dark .app-page-header--gradient .app-page-header__title {
  color: #ffffff !important;
}

html.v-theme--dark .app-page-header--gradient .app-page-header__subtitle,
html[data-theme='dark'] .app-page-header--gradient .app-page-header__subtitle,
html.dark .app-page-header--gradient .app-page-header__subtitle {
  color: rgba(255, 255, 255, 0.92) !important;
}

html.v-theme--dark .app-page-header--gradient .app-page-header__icon-wrap .v-icon,
html[data-theme='dark'] .app-page-header--gradient .app-page-header__icon-wrap .v-icon,
html.dark .app-page-header--gradient .app-page-header__icon-wrap .v-icon {
  color: #ffffff !important;
  opacity: 1 !important;
}

/* تدرج الهيرو: ظل أهدأ على الخلفية الداكنة
   + primary في الدارك لون فاتح جداً، فنمزج منه نسبة صغيرة فقط ليبقى النص الأبيض واضحاً */
html.v-theme--dark .app-page-header--gradient,
html[data-theme='dark'] .app-page-header--gradient,
html.dark .app-page-header--gradient {
  box-shadow:
    0 12px 40px rgba(0, 0, 0, 0.38),
    0 0 0 1px rgba(255, 255, 255, 0.06) inset;
  border-color: rgba(255, 255, 255, 0.1) !important;
  background: linear-gradient(
    135deg,
    color-mix(in srgb, rgb(var(--v-theme-primary)) 18%, #0f172a) 0%,
    color-mix(in srgb, rgb(var(--v-theme-primary)) 6%, #0f172a) 100%
  ) !important;
}
</style>
