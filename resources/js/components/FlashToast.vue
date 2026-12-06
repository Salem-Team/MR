<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import { ref, watch } from 'vue'

const page = usePage()
const show = ref(false)
const message = ref('')
const isError = ref(false)

let lastFlashFingerprint = ''
let lastFlashAt = 0
const FLASH_DEDUPE_MS = 2500

watch(
  () => page.props.flash as { success?: string; error?: string; export_feedback?: boolean | null },
  (flash) => {
    // تصدير: يُعرض حوار + صوت في ExportFlashFeedback؛ نتجنب ازدواجية مع الـ snackbar
    if (flash?.export_feedback && flash?.error) {
      show.value = false
      return
    }
    const val = flash?.success ?? flash?.error
    if (val) {
      const text = String(val).trim()
      const kind = flash?.error ? 'e' : 's'
      const fp = `${kind}:${text}`
      const now = Date.now()
      if (fp === lastFlashFingerprint && now - lastFlashAt < FLASH_DEDUPE_MS)
        return
      lastFlashFingerprint = fp
      lastFlashAt = now
      message.value = text
      isError.value = !!flash?.error
      show.value = true
    }
    else {
      show.value = false
    }
  },
  { immediate: true, deep: true },
)

watch(show, (visible) => {
  if (visible) {
    const t = setTimeout(() => {
      show.value = false
    }, 4500)
    return () => clearTimeout(t)
  }
})
</script>

<template>
  <VSnackbar
    v-model="show"
    :color="isError ? 'error' : 'success'"
    location="top center"
    variant="flat"
    :timeout="4500"
    transition="v-slide-y-transition"
    content-class="flash-toast-snackbar"
  >
    <div class="d-flex align-center gap-2">
      <VIcon :icon="isError ? 'tabler-alert-circle' : 'tabler-circle-check'" size="24" />
      <span>{{ message }}</span>
    </div>
  </VSnackbar>
</template>
