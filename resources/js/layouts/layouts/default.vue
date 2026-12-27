<script lang="ts" setup>
import { computed, onMounted } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { initConfigStore, useConfigStore } from '@core/stores/config'
import { AppContentLayoutNav } from '@layouts/enums'
import { switchToVerticalNavOnLtOverlayNavBreakpoint } from '@layouts/utils'
import FlashToast from '@/components/FlashToast.vue'
import GlobalFormFeedback from '@/components/GlobalFormFeedback.vue'
import GlobalFinanceExportQueuedSnackbar from '@/components/GlobalFinanceExportQueuedSnackbar.vue'
import GlobalConfirmDialog from '@/components/GlobalConfirmDialog.vue'
import GlobalInfoDialog from '@/components/GlobalInfoDialog.vue'
import GlobalAlertSnackbar from '@/components/GlobalAlertSnackbar.vue'
import ExportFlashFeedback from '@/components/ExportFlashFeedback.vue'
import DefaultLayoutWithHorizontalNav from '@/layouts/layouts/components/DefaultLayoutWithHorizontalNav.vue'
import { useDialogStore } from '@/stores/dialogStore'

// Layout العمودي (Sidebar) — مسار مطلق لتجنب أخطاء الحل
import DefaultLayoutWithVerticalNav from '@/layouts/layouts/components/DefaultLayoutWithVerticalNav.vue'

defineOptions({ inheritAttrs: false })

const configStore = useConfigStore()

/**
 * جذر Inertia في main.js لا يمرّ عبر App.vue — يجب تركيب الحوارات العامة هنا داخل VApp
 * وإلا showConfirm / showAlert لا تظهر واجهة (مثلاً حذف الموظف يبدو «لا يعمل»).
 */
onMounted(() => {
  initConfigStore()
  const dialogStore = useDialogStore()
  window.alert = (message: string) => {
    dialogStore.showAlert(String(message), 'info')
  }
})

// ℹ️ This will switch to vertical nav when define breakpoint is reached when in horizontal nav layout
// Remove below composable usage if you are not using horizontal nav layout in your app
switchToVerticalNavOnLtOverlayNavBreakpoint()

const { layoutAttrs, injectSkinClasses } = useSkins()

injectSkinClasses()

// صفحات الإنشاء/التعديل تظهر كنافذة في منتصف الشاشة مثل «عميل جديد».
// المستثنى (Assets/Inventory/Warehouses) يستخدم FormDialogShell أصلاً.
const page = usePage()
const isFormPage = computed(() =>
  /\/(Create|Edit|Form|CreateCorrectionRequest)$/.test(page.component)
  && !/^(Assets|Inventory|Warehouses)\//.test(page.component))

const closeForm = () => window.history.length > 1 ? window.history.back() : router.visit('/dashboard')

// SECTION: Loading Indicator - Disabled for instant navigation
// const isFallbackStateActive = ref(false)
// const refLoadingIndicator = ref<any>(null)

// watching if the fallback state is active and the refLoadingIndicator component is available
// watch([isFallbackStateActive, refLoadingIndicator], () => {
//   if (isFallbackStateActive.value && refLoadingIndicator.value)
//     refLoadingIndicator.value.fallbackHandle()

//   if (!isFallbackStateActive.value && refLoadingIndicator.value)
//     refLoadingIndicator.value.resolveHandle()
// }, { immediate: true })
// !SECTION
</script>

<template>
  <!-- مطلوب: main.js لا يحمّل App.vue — جذر التطبيق هو Inertia فقط؛ VApp هنا يوفّر سياق Vuetify لمنطقة المحتوى -->
  <VApp>
    <Component
      v-bind="layoutAttrs"
      :is="configStore.appContentLayoutNav === AppContentLayoutNav.Vertical ? DefaultLayoutWithVerticalNav : DefaultLayoutWithHorizontalNav"
    >
      <template #prepend-main>
        <GlobalFormFeedback />
        <GlobalFinanceExportQueuedSnackbar />
      </template>
      <VDialog
        v-if="isFormPage"
        :model-value="true"
        max-width="960"
        persistent
        no-click-animation
        class="page-form-overlay"
      >
        <div class="page-form-dialog" dir="rtl">
          <div class="d-flex justify-end pa-2">
            <VBtn icon="tabler-x" variant="outlined" color="secondary" size="small" rounded="lg" aria-label="إغلاق" @click="closeForm" />
          </div>
          <slot />
        </div>
      </VDialog>
      <slot v-else />
    </Component>
    <FlashToast />
    <ExportFlashFeedback />
    <GlobalConfirmDialog />
    <GlobalInfoDialog />
    <GlobalAlertSnackbar />
  </VApp>
</template>

<style lang="scss">

// As we are using `layouts` plugin we need its styles to be imported
@use "@layouts/styles/default-layout";

.page-form-dialog {
  overflow-y: auto;
  border-radius: 12px;
  background: rgb(var(--v-theme-background));
  max-block-size: 100%;
  padding-block-end: 12px;
  padding-inline: 12px;
}

.page-form-overlay > .v-overlay__scrim {
  backdrop-filter: blur(6px);
}
</style>
