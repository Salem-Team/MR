<script setup lang="ts">
import { computed } from 'vue'
import { storeToRefs } from 'pinia'
import { useDialogStore } from '@/stores/dialogStore'

const store = useDialogStore()
const { alertState } = storeToRefs(store)

const snackbarColor = computed(() => {
  const t = alertState.value.type
  if (t === 'error')
    return 'error'
  if (t === 'success')
    return 'success'
  if (t === 'warning')
    return 'warning'
  return 'info'
})

const snackbarIcon = computed(() => {
  const t = alertState.value.type
  if (t === 'error')
    return 'tabler-alert-circle'
  if (t === 'success')
    return 'tabler-circle-check'
  if (t === 'warning')
    return 'tabler-alert-triangle'
  return 'tabler-info-circle'
})

function onClose() {
  store.closeAlert()
}
</script>

<template>
  <VSnackbar
    :model-value="alertState.visible"
    :color="snackbarColor"
    location="top center"
    variant="flat"
    :timeout="4500"
    transition="v-slide-y-transition"
    content-class="global-alert-snackbar"
    @update:model-value="(v: boolean) => !v && onClose()"
  >
    <div class="d-flex align-center gap-3 py-1">
      <VIcon :icon="snackbarIcon" size="24" />
      <span class="text-body-1">{{ alertState.message }}</span>
    </div>
    <template #actions>
      <VBtn
        icon
        variant="text"
        size="small"
        @click="onClose"
      >
        <VIcon icon="tabler-x" size="20" />
      </VBtn>
    </template>
  </VSnackbar>
</template>

<style scoped>
.global-alert-snackbar {
  direction: rtl;
}
</style>
