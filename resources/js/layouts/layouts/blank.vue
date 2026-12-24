<script lang="ts" setup>
import { computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { usePage } from '@inertiajs/vue3'
import { initConfigStore } from '@core/stores/config'
import GlobalFormFeedback from '@/components/GlobalFormFeedback.vue'
import { useBranding } from '@/composables/useBranding'

defineOptions({ inheritAttrs: false })

const { injectSkinClasses } = useSkins()
injectSkinClasses()

onMounted(() => { initConfigStore() })

const route = useRoute()
const page = usePage()
const { displayName, releaseVersion } = useBranding()

// Hide the built-in blank footer on Public/* pages (they have their own PublicSiteFooter).
// The mock router always returns meta:{} so we also check the Inertia page component name.
const showLayoutFooter = computed(() => {
  const component = (page.component as string) || ''
  if (component.startsWith('Public/') || component.startsWith('Portal/') || component.startsWith('Platform/'))
    return false
  return !route.meta.hideBlankFooter
})
</script>

<template>
  <div class="layout-wrapper layout-blank">
    <GlobalFormFeedback />
    <slot />
    <footer v-if="showLayoutFooter" class="blank-layout-footer">
      <span class="blank-layout-footer__link">
        &copy; {{ new Date().getFullYear() }} {{ displayName }}
        <span class="blank-layout-footer__version" dir="ltr">{{ releaseVersion }}</span>
      </span>
    </footer>
  </div>
</template>

<style scoped>
.layout-wrapper.layout-blank {
  flex-direction: column;
  min-height: 100vh;
  min-height: 100dvh;
  max-width: 100vw;
  overflow-x: hidden;
  box-sizing: border-box;
}
.blank-layout-footer {
  margin-top: auto;
  padding: 20px max(20px, env(safe-area-inset-left, 0px), env(safe-area-inset-right, 0px));
  padding-bottom: max(20px, env(safe-area-inset-bottom, 0px));
  text-align: center;
  font-size: 0.9375rem;
  color: rgba(var(--v-theme-on-surface), 0.65);
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity, 0.12));
  background: rgba(var(--v-theme-on-surface), 0.03);
}
.blank-layout-footer__link {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  color: rgba(var(--v-theme-on-surface), 0.72);
  text-decoration: none;
  padding: 10px 16px;
  border-radius: 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity, 0.14));
  background: rgba(var(--v-theme-on-surface), 0.04);
  transition: color 0.2s ease, border-color 0.2s ease, background 0.2s ease;
}
.blank-layout-footer__link:hover {
  color: rgb(var(--v-theme-primary));
  border-color: rgba(var(--v-theme-primary), 0.35);
  background: rgba(var(--v-theme-primary), 0.06);
}
.blank-layout-footer__mark {
  width: 1.35rem;
  height: 1.35rem;
  flex-shrink: 0;
  color: currentColor;
}
.blank-layout-footer__text {
  display: inline-flex;
  align-items: baseline;
  gap: 6px;
  flex-wrap: wrap;
}
.blank-layout-footer__brand {
  font-weight: 700;
  letter-spacing: 0.02em;
}
.blank-layout-footer__muted {
  font-weight: 500;
  opacity: 0.75;
}
.blank-layout-footer__version {
  margin-inline-start: 4px;
  padding: 1px 7px;
  border-radius: 999px;
  font-size: 0.6875rem;
  font-weight: 700;
  letter-spacing: 0.02em;
  color: rgba(var(--v-theme-on-surface), 0.6);
  background: rgba(var(--v-theme-on-surface), 0.06);
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity, 0.14));
}
</style>

<style>
html.v-theme--dark .blank-layout-footer,
html[data-theme='dark'] .blank-layout-footer {
  background: linear-gradient(180deg, rgba(15, 23, 42, 0.45) 0%, rgba(8, 13, 24, 0.92) 100%);
  border-top-color: rgba(148, 163, 184, 0.2);
  color: rgba(226, 232, 240, 0.78);
}

html.v-theme--dark .blank-layout-footer__link,
html[data-theme='dark'] .blank-layout-footer__link {
  color: rgba(226, 232, 240, 0.88);
  border-color: rgba(148, 163, 184, 0.2);
  background: rgba(15, 23, 42, 0.35);
}

html.v-theme--dark .blank-layout-footer__link:hover,
html[data-theme='dark'] .blank-layout-footer__link:hover {
  color: rgb(var(--v-theme-primary));
  border-color: rgba(var(--v-theme-primary), 0.45);
  background: rgba(var(--v-theme-primary), 0.1);
}
</style>
