<script setup lang="ts">
import { storeToRefs } from 'pinia'
import { useDialogStore } from '@/stores/dialogStore'

const store = useDialogStore()
const { infoDialogState } = storeToRefs(store)

function onOk() {
  store.closeInfoDialog()
}
</script>

<template>
  <VDialog
    :model-value="infoDialogState.visible"
    max-width="440"
    content-class="global-info-dialog"
    transition="dialog-transition"
    role="alertdialog"
    aria-modal="true"
    @update:model-value="(v: boolean) => !v && store.closeInfoDialog()"
  >
    <VCard class="overflow-hidden rounded-lg">
      <div class="info-dialog-content pa-6">
        <div class="d-flex align-center gap-4 mb-4">
          <VAvatar
            color="error"
            variant="tonal"
            size="56"
            rounded
            aria-hidden="true"
          >
            <VIcon icon="tabler-alert-circle" size="28" />
          </VAvatar>
          <div class="flex-grow-1 text-start">
            <h3 class="text-h6 font-weight-semibold mb-1">
              {{ infoDialogState.title }}
            </h3>
            <p class="text-body-2 text-medium-emphasis mb-0">
              {{ infoDialogState.message }}
            </p>
          </div>
        </div>
        <div class="d-flex justify-end pt-2">
          <VBtn
            color="primary"
            variant="flat"
            @click="onOk"
          >
            حسناً
          </VBtn>
        </div>
      </div>
    </VCard>
  </VDialog>
</template>

<style scoped>
.info-dialog-content {
  direction: rtl;
}
</style>
