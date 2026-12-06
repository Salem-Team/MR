<script setup lang="ts">
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import FormFeedbackSummary from '@/components/FormFeedbackSummary.vue'

const page = usePage()

/**
 * عند وجود أخطاء تحقق في Inertia (props.errors) نخفي الملخص العام —
 * تُعرض عبر FormFeedbackSummary داخل النموذج و/أو رسائل الحقول، فلا تتكرر 3 مرات مع FlashToast.
 */
const hasSharedValidationErrors = computed(() => {
  try {
    const p = page.props as { errors?: Record<string, unknown> } | undefined
    const e = p?.errors ?? {}

    return Object.keys(e).length > 0
  }
  catch {
    return false
  }
})
</script>

<template>
  <!-- بدون div غلاف: كان الـ div الفارغ أول ابن لـ .v3-main-frame فيمتص flex-grow ويُظهر منطقة بيضاء فوق الصفحة -->
  <FormFeedbackSummary
    v-if="!hasSharedValidationErrors"
    class="mx-4 mt-4"
  />
</template>
