<script setup lang="ts">
import { computed } from 'vue'
import RootkMarkIcon from '@/components/RootkMarkIcon.vue'
import { useBranding } from '@/composables/useBranding'

const currentYear = new Date().getFullYear()
const { displayName, logoUrl, releaseVersion } = useBranding()
const siteName = computed(() => displayName.value)
</script>

<template>
  <footer class="app-footer" role="contentinfo" aria-label="تذييل الصفحة">
    <div class="app-footer__brand">
      <div class="app-footer__inner">
        <div class="app-footer__top">
          <div class="app-footer__copy-wrap">
            <img :src="logoUrl" alt="" class="app-footer__logo" width="24" height="24" loading="lazy" decoding="async">
            <span class="app-footer__copy">
              &copy; {{ currentYear }}
              <span class="app-footer__name">{{ siteName }}</span>
              <span class="app-footer__version" dir="ltr">{{ releaseVersion }}</span>
            </span>
          </div>
          <a
            href="https://rootk-eg.com/"
            target="_blank"
            rel="noopener noreferrer"
            class="app-footer__powered app-footer__rootk"
            aria-label="ROOTK Systems — rootk-eg.com"
          >
            <span class="app-footer__rootk-desktop">
              <RootkMarkIcon class="app-footer__rootk-icon" />
              <span>Developed by ROOTK SYSTEMS</span>
            </span>
            <span class="app-footer__rootk-sticky" dir="rtl">
              <span class="app-footer__rootk-sticky-pre">تطوير بواسطة روتك سيستمز</span>
              <RootkMarkIcon class="app-footer__rootk-icon app-footer__rootk-icon--sticky" />
              <span class="app-footer__rootk-sticky-mark">روتك سيستمز</span>
            </span>
            <VIcon
              icon="tabler-external-link"
              size="14"
              class="app-footer__external-icon"
              aria-hidden="true"
            />
          </a>
        </div>
      </div>
    </div>
  </footer>
</template>

<style scoped lang="scss">
.app-footer {
  width: 100%;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity, 0.12));
  /* خلفية صلبة تماماً — بدون زجاج/شفافية */
  background-color: rgb(var(--v-theme-surface));
  background-image: none;
  backdrop-filter: none;
  -webkit-backdrop-filter: none;
  font-size: 0.875rem;
  line-height: 1.45;
  /* تباين أوضح للنص والرابط */
  color: rgba(var(--v-theme-on-surface), 0.72);
  direction: rtl;
}

.app-footer__brand {
  padding: 12px max(var(--app-gutter-x, 24px), env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  padding-bottom: max(12px, env(safe-area-inset-bottom, 0px));
  min-height: 52px;
  box-sizing: border-box;
  display: flex;
  align-items: center;
}

@media (max-width: 599px) {
  .app-footer__brand {
    padding: 10px max(var(--app-gutter-x, 16px), env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
    padding-bottom: max(10px, env(safe-area-inset-bottom, 0px));
    font-size: 0.8125rem;
    min-height: 48px;
  }
}

.app-footer__inner {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 0;
  max-width: 1400px;
  margin: 0 auto;
}

.app-footer__top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  flex-wrap: wrap;
  min-height: 36px;
}

@media (max-width: 599px) {
  .app-footer__top {
    justify-content: center;
    gap: 6px;
  }
}

.app-footer__copy-wrap {
  display: flex;
  align-items: center;
  gap: 8px;
}

.app-footer__logo {
  width: 24px;
  height: 24px;
  object-fit: contain;
  border-radius: 4px;
  opacity: 0.95;
  flex-shrink: 0;
}

.app-footer__copy {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  white-space: nowrap;
}

.app-footer__name {
  font-weight: 600;
  color: rgba(var(--v-theme-on-surface), 0.78);
}

.app-footer__version {
  margin-inline-start: 6px;
  padding: 1px 7px;
  border-radius: 999px;
  font-size: 0.6875rem;
  font-weight: 700;
  letter-spacing: 0.02em;
  color: rgba(var(--v-theme-on-surface), 0.55);
  background: rgba(var(--v-theme-on-surface), 0.06);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}

.app-footer__powered.app-footer__rootk {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.app-footer__rootk-desktop {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
}

.app-footer__rootk-sticky {
  display: none;
  align-items: center;
  gap: 6px;
  min-width: 0;
  font-size: 0.8125rem;
  font-weight: 500;
  letter-spacing: 0.01em;
}

.app-footer__rootk-sticky-pre {
  color: rgba(var(--v-theme-on-surface), 0.52);
  font-weight: 500;
}

.app-footer__rootk-sticky-mark {
  font-weight: 700;
  color: rgba(var(--v-theme-on-surface), 0.72);
}

.app-footer__rootk-icon {
  flex-shrink: 0;
  width: 1.375rem;
  height: 1.375rem;
  display: block;
  color: currentColor;
}

.app-footer__rootk-icon--sticky {
  width: 1.125rem;
  height: 1.125rem;
}

@media (min-width: 600px) {
  .app-footer__rootk-icon {
    width: 1.5rem;
    height: 1.5rem;
  }
}

.app-footer__external-icon {
  flex-shrink: 0;
  opacity: 0.62;
  transition: opacity 0.2s ease, color 0.2s ease;
}

.app-footer__powered {
  color: rgba(var(--v-theme-on-surface), 0.82);
  text-decoration: none;
  transition: background-color 0.2s ease, color 0.2s ease, box-shadow 0.2s ease;
  font-weight: 600;
  white-space: nowrap;
  /* منطقة ضغط أوضح (لمس وسطح مكتب) */
  cursor: pointer;
  -webkit-tap-highlight-color: rgba(var(--v-theme-primary), 0.15);
  touch-action: manipulation;
  min-height: 44px;
  padding: 8px 14px;
  margin: -4px -6px;
  border-radius: 10px;
  align-self: center;
  box-sizing: border-box;
}

.app-footer__powered:focus-visible {
  outline: 2px solid rgba(var(--v-theme-primary), 0.55);
  outline-offset: 2px;
}

.app-footer__powered:hover {
  color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.08);
}

.app-footer__powered:active {
  background: rgba(var(--v-theme-primary), 0.12);
}

.app-footer__powered:hover .app-footer__rootk-icon {
  color: rgb(var(--v-theme-primary));
}

.app-footer__powered:hover .app-footer__external-icon {
  opacity: 0.95;
  color: rgb(var(--v-theme-primary));
}

.app-footer__powered:hover .app-footer__rootk-sticky-pre,
.app-footer__powered:hover .app-footer__rootk-sticky-mark {
  color: rgb(var(--v-theme-primary));
}

/* شاشات أقل من 1200px: خط ومسافات أصغر قليلاً مع إبقاء الرابط سهل اللمس */
@media (max-width: 1199px) {
  .app-footer {
    font-size: 0.8125rem;
  }

  .app-footer__brand {
    padding-block: 10px;
    min-height: 48px;
  }

  .app-footer__top {
    gap: 10px;
  }

  .app-footer__copy-wrap {
    gap: 6px;
  }

  .app-footer__logo {
    width: 20px;
    height: 20px;
  }

  .app-footer__rootk-desktop {
    gap: 6px;
  }

  .app-footer__rootk-icon {
    width: 1.3rem;
    height: 1.3rem;
  }

  .app-footer__powered {
    min-height: 40px;
    padding: 6px 12px;
    margin: -2px -4px;
    border-radius: 8px;
    font-size: 0.8125rem;
  }
}
</style>

<!-- فوتر أوضح في الوضع الداكن: تباين وحجم مقروء -->
<style lang="scss">
html.v-theme--dark .app-footer,
html[data-theme='dark'] .app-footer {
  background-color: rgb(var(--v-theme-surface));
  background-image: none;
  backdrop-filter: none;
  -webkit-backdrop-filter: none;
  border-top-color: rgba(148, 163, 184, 0.22);
  box-shadow: 0 -1px 0 rgba(0, 0, 0, 0.35);
  color: rgba(226, 232, 240, 0.72);
}

html.v-theme--dark .app-footer .app-footer__name,
html[data-theme='dark'] .app-footer .app-footer__name {
  color: rgba(241, 245, 249, 0.88);
}

html.v-theme--dark .app-footer .app-footer__rootk-sticky-pre,
html[data-theme='dark'] .app-footer .app-footer__rootk-sticky-pre {
  color: rgba(226, 232, 240, 0.55);
}

html.v-theme--dark .app-footer .app-footer__rootk-sticky-mark,
html[data-theme='dark'] .app-footer .app-footer__rootk-sticky-mark {
  color: rgba(241, 245, 249, 0.88);
}

html.v-theme--dark .app-footer .app-footer__powered,
html[data-theme='dark'] .app-footer .app-footer__powered {
  color: rgba(226, 232, 240, 0.88);
}

html.v-theme--dark .app-footer .app-footer__powered:hover,
html[data-theme='dark'] .app-footer .app-footer__powered:hover {
  background: rgba(var(--brand-primary-rgb), 0.12);
}
</style>
