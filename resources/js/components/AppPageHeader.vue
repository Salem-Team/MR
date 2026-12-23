<script setup lang="ts">
/**
 * رأس صفحة موحّد: شريط أسود بأزرار بيضاء في كل الصفحات.
 * `variant` و`iconColor` متروكة للتوافق مع الصفحات القديمة ولا تغيّر الشكل.
 * محتوى `after` (بحث/فلاتر/تبويبات) يظهر تحت الشريط في بطاقة فاتحة.
 */
defineProps<{
  title: string
  icon?: string
  iconColor?: string
  variant?: 'default' | 'gradient' | 'ink'
}>()
</script>

<template>
  <header class="app-page-header">
    <div class="app-page-header__bar">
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
                color="white"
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
.app-page-header {
  margin-bottom: var(--ds-space-6, 1.5rem);
}

.app-page-header__bar {
  position: relative;
  /* clip لا hidden: دائرة الزينة تخرج عن الحافة، ومع hidden يتزحلق المحتوى عند التركيز */
  overflow: clip;
  padding: clamp(1rem, 2.5vw, 2rem);
  border-radius: var(--ds-radius-lg, 16px);
  border: 1px solid rgba(255, 255, 255, 0.14);
  box-shadow: 0 10px 32px rgba(0, 0, 0, 0.26);
  /* tenants set --brand-panel-color; without it the bar stays black */
  background: linear-gradient(135deg, color-mix(in srgb, var(--brand-panel-color, #050505) 91%, #fff) 0%, var(--brand-panel-color, #050505) 55%);
}

.app-page-header__bar::before {
  content: '';
  position: absolute;
  inset: 0;
  background: radial-gradient(at 0% 0%, rgba(255, 255, 255, 0.16) 0%, transparent 55%);
  pointer-events: none;
  border-radius: inherit;
}

.app-page-header__bar::after {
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

.app-page-header__inner {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--ds-space-6, 1.5rem);
}

.app-page-header__lead {
  display: flex;
  align-items: center;
  gap: var(--ds-space-4, 1rem);
  flex: 1;
  min-width: min(100%, 17.5rem);
}

.app-page-header__icon-wrap {
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  width: 3.5rem;
  height: 3.5rem;
  border-radius: var(--ds-radius-md, 12px);
  background: rgba(255, 255, 255, 0.18);
  border: 1px solid rgba(255, 255, 255, 0.28);
  backdrop-filter: blur(8px);
}

.app-page-header__titles {
  min-width: 0;
}

.app-page-header__titles :deep(p) {
  margin: 0.25rem 0 0;
  color: rgba(255, 255, 255, 0.82);
}

.app-page-header__title-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: var(--ds-space-3, 0.75rem);
}

.app-page-header__title {
  margin: 0;
  font-weight: 700;
  line-height: var(--ds-line-height-tight, 1.25);
  letter-spacing: var(--ds-letter-spacing-tight, -0.02em);
  color: #fff;
  font-size: clamp(1.2rem, 2.2vw, 1.65rem);
}

.app-page-header__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ds-space-3, 0.75rem);
}

/* الأزرار: داكنة شفافة افتراضياً، والزر الرئيسي أبيض */
.app-page-header__actions :deep(.v-btn) {
  background: rgba(255, 255, 255, 0.14) !important;
  color: #fff !important;
  border: 1px solid rgba(255, 255, 255, 0.18);
  box-shadow: none;
}

.app-page-header__actions :deep(.v-btn.bg-white),
.app-page-header__actions :deep(.v-btn.bg-primary),
.app-page-header__actions :deep(.v-btn.primary-btn-light),
.app-page-header__actions :deep(.v-btn.inv-primary-btn) {
  background: #fff !important;
  color: #0b0b0c !important;
}

/* the dark theme paints every icon white, which disappears on a white button */
.app-page-header__actions :deep(:is(.v-btn.bg-white, .v-btn.bg-primary, .v-btn.primary-btn-light, .v-btn.inv-primary-btn) .v-icon) {
  color: inherit !important;
}

/* تكرار .v-btn لرفع الأولوية فوق قاعدة التغميق عند التمرير في _button.scss (وإلا الزر الأبيض يصير أسود بنص أسود) */
.app-page-header__actions :deep(.v-btn.v-btn.v-btn.v-btn:is(:hover, :focus, :active)) {
  background: rgba(255, 255, 255, 0.22) !important;
}

.app-page-header__actions :deep(.v-btn.v-btn.v-btn:is(.bg-white, .bg-primary, .primary-btn-light, .inv-primary-btn):is(:hover, :focus, :active)) {
  background: #e4e4e7 !important;
}

.app-page-header__after {
  margin-top: var(--ds-space-4, 1rem);
  padding: var(--ds-space-4, 1rem);
  background: rgb(var(--v-theme-surface));
  border: 1px solid var(--ds-card-border);
  border-radius: var(--ds-radius-lg, 16px);
}

/* الموبايل: رأس مضغوط */
@media (max-width: 599px) {
  .app-page-header {
    margin-bottom: 0.75rem;
  }

  .app-page-header__bar {
    padding: 0.875rem;
  }

  .app-page-header__inner {
    gap: 0.75rem;
  }

  .app-page-header__icon-wrap {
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
