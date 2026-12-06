<script setup lang="ts">
import { computed } from 'vue'
import { inertiaFormErrorsToBag, useFormFeedback } from '@/composables/useFormFeedback'

const props = withDefaults(defineProps<{
  title?: string
  localErrors?: Record<string, string | string[] | undefined>
  /** useForm() من Inertia — دمج form.errors في الملخص */
  inertiaForm?: { errors: Record<string, unknown> }
  maxItems?: number
  /**
   * عند true: يعرض فقط أخطاء النموذج/المحلي دون دمج Inertia page.props.errors أو flash
   * (يمنع ظهور تنبيه أحمر خاطئ داخل النوافذ المنبثقة).
   */
  formScoped?: boolean
  /** أيقونة بادئة (Tabler) */
  prependIcon?: string
  /** طبقات إضافية على حاوية الملخص — مثلاً ظلال داخل النوافذ المنبثقة */
  alertClass?: string
}>(), {
  title: 'يرجى مراجعة البيانات التالية:',
  localErrors: () => ({}),
  maxItems: 6,
  formScoped: false,
  prependIcon: 'tabler-alert-circle',
  alertClass: '',
})

const mergedLocal = computed(() => ({
  ...props.localErrors,
  ...inertiaFormErrorsToBag(props.inertiaForm?.errors),
}))

const scopeOptions = computed(() => ({ formScoped: props.formScoped }))
const { summaryMessages, hasFeedback } = useFormFeedback(mergedLocal, scopeOptions)
const visibleMessages = computed(() => summaryMessages.value.slice(0, props.maxItems))
/** أطوال الملخص في السكربت فقط — تجنّب الوصول إلى ‎.length على ref داخل القالب (كان يسبب TypeError). */
const summaryCount = computed(() => summaryMessages.value.length)
const hasMoreMessages = computed(() => summaryCount.value > props.maxItems)
const extraMessageCount = computed(() => Math.max(0, summaryCount.value - props.maxItems))
</script>

<template>
  <!-- بدون VAlert/VIcon: لا mergeProps؛ نصوص بألوان صريحة للوضع الفاتح/الداكن -->
  <div
    v-if="hasFeedback"
    role="alert"
    class="form-feedback-summary mb-4 rounded-lg pa-4 d-flex gap-3"
    :class="alertClass"
  >
    <i
      class="form-feedback-summary__icon flex-shrink-0 notranslate"
      :class="prependIcon"
      aria-hidden="true"
    />
    <div class="flex-grow-1 form-feedback-summary__body">
      <div class="text-subtitle-1 font-weight-bold mb-2">
        {{ title }}
        <span v-if="hasMoreMessages" class="text-caption d-block mt-1 form-feedback-summary__more">
          (+{{ extraMessageCount }} إضافية)
        </span>
      </div>
      <ul class="form-feedback-summary__list ps-5 mb-0 text-body-2">
        <li v-for="(message, idx) in visibleMessages" :key="idx" class="mb-1">
          {{ String(message) }}
        </li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.form-feedback-summary {
  border-inline-start: 4px solid rgb(var(--v-theme-error));
  background-color: rgba(var(--v-theme-error), 0.12);
  color: rgb(var(--v-theme-on-surface));
}
.form-feedback-summary__body {
  color: rgb(var(--v-theme-on-surface));
}
.form-feedback-summary__more {
  color: rgba(var(--v-theme-on-surface), 0.72);
  font-weight: 500;
}
.form-feedback-summary__icon {
  font-size: 1.75rem;
  line-height: 1;
  margin-top: 2px;
  align-self: flex-start;
  color: rgb(var(--v-theme-error));
}
.form-feedback-summary__list li {
  line-height: 1.5;
  color: rgba(var(--v-theme-on-surface), 0.92);
}
</style>
