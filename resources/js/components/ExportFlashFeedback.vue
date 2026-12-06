<script setup lang="ts">
import { watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useDialogStore } from '@/stores/dialogStore'
import { playExportErrorSound } from '@/utils/exportFeedbackSound'
import { EXPORT_FAILED_MUTE_KEY, muteListFromPrefs } from '@/utils/notificationPreferences'

const page = usePage()
const dialogStore = useDialogStore()

watch(
  () => page.props.flash as {
    export_feedback?: boolean | null
    export_dialog_title?: string | null
    error?: string | null
  },
  (flash) => {
    if (!flash?.export_feedback || !flash?.error)
      return
    const user = (page.props as { auth?: { user?: { notification_preferences?: unknown } } }).auth?.user
    const soundOff = muteListFromPrefs(user?.notification_preferences).includes(EXPORT_FAILED_MUTE_KEY)
    if (!soundOff)
      playExportErrorSound()
    const title = typeof flash.export_dialog_title === 'string' && flash.export_dialog_title.trim() !== ''
      ? flash.export_dialog_title
      : 'فشل التصدير'
    dialogStore.showInfoDialog(title, String(flash.error))
  },
  { immediate: true, deep: true },
)
</script>

<template>
  <span class="export-flash-feedback-host" aria-hidden="true" />
</template>
