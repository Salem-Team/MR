<script setup lang="ts">
/**
 * @deprecated لم يعد يُستخدم في التخطيط الافتراضي — رسائل session في FlashToast، وتحقق النماذج في FormFeedbackSummary/الحقول.
 * يُبقى للتوافق مع أي استيراد قديم.
 */
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'

const page = usePage()
const message = computed(() => {
  const f = page.props.flash as { error?: string | null } | undefined
  const e = f?.error
  return e && String(e).trim() !== '' ? String(e) : null
})
</script>

<template>
  <VAlert
    v-if="message"
    type="error"
    variant="tonal"
    prominent
    border="start"
    class="global-flash-error mx-4 mt-4"
    closable
    density="comfortable"
  >
    {{ message }}
  </VAlert>
</template>
